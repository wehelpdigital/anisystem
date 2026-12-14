<?php

namespace Tests\Feature\Newsletter;

use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\OnboardImport;
use Illuminate\Support\Facades\DB;

/** What a person gets, and what stops it: a click (joins the newsletter), an account, a reply, an unsubscribe. */
class OnboardPeopleTest extends NewsletterTestCase
{
    private function firstDay(string $list = "Juan Cruz <juan@gmail.com>\nmaria@gmail.com\npedro@gmail.com"): void
    {
        $this->readyToSend();
        OnboardImport::run($list);
        $this->at('2026-12-15 07:00:00');
        Onboard::start();
        $this->at('2026-12-15 16:59:00');
        Onboard::run(50);
    }

    /** The number of the email's counted link that starts so, and where it goes. */
    private function link(object $send, string $start): array
    {
        foreach (json_decode($send->links, true) as $n => $url) {
            if (str_starts_with($url, $start)) {
                return [$n, $url];
            }
        }
        $this->fail('No link to ' . $start);
    }

    private function sendTo(string $email): object
    {
        return DB::table('as_nl_onboard_sends')->where('email', $email)->where('status', 'sent')->orderByDesc('id')->first();
    }

    public function test_each_email_goes_alone_from_its_own_sender_with_a_way_out_and_its_footer(): void
    {
        $this->firstDay();
        $m = collect($this->mail->sent)->firstWhere('to', 'juan@gmail.com');
        $token = $this->sendTo('juan@gmail.com')->token;

        $this->assertSame('Anee of anee.io <' . self::FROM . '>', $m['opts']['from']);
        $this->assertSame(self::FROM, $m['opts']['replyTo']);
        $this->assertSame('<https://anee.test/nl/u/' . $token . '>', $m['opts']['headers']['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $m['opts']['headers']['List-Unsubscribe-Post']);
        $this->assertSame('Isang libreng farm app, para sa bukid mo', $m['subject']);
        $this->assertStringContainsString('Kumusta, Juan?', $m['html']);
        $this->assertStringContainsString('https://anee.test/nl/u/' . $token, $m['html']);
        $this->assertStringContainsString('dati naming listahan', $m['html'], 'why they got it');
        $this->assertStringContainsString('Cabanatuan City, Nueva Ecija 3100', $m['html'], 'the postal address');
        $this->assertStringContainsString('isasama ka namin sa libreng anee.io newsletter', $m['html'], 'the consent line');
        $this->assertStringContainsString('/nl/o/' . $token . '.gif', $m['html']);
        $this->assertStringNotContainsString('href="https://anee.io/signup', $m['html'], 'links are counted through /nl/c/');
        // The plain text twin the mail service sends with it carries the way out too.
        $this->assertStringContainsString('/nl/u/' . $token, \App\Support\Newsletter\Renderer::text($m['html']));
        $this->assertSame('kaibigan', \App\Support\Newsletter\Funnel::sample((object) ['name' => '', 'email' => 'x@y.z'])['GREET']);
        $this->assertSame('active', DB::table('as_nl_onboard_people')->where('email', 'juan@gmail.com')->value('status'));
    }

    public function test_a_click_joins_the_newsletter_and_stops_the_sequence(): void
    {
        $this->firstDay();
        $send = $this->sendTo('juan@gmail.com');
        [$n, $url] = $this->link($send, 'https://anee.io/signup');

        $this->get('/nl/c/' . $send->token . '/' . $n)->assertRedirect($url);

        $p = DB::table('as_nl_onboard_people')->where('email', 'juan@gmail.com')->first();
        $this->assertSame('joined', $p->status);
        $this->assertNotNull($p->joinedAt);
        $this->assertNull($p->nextAt);
        $aud = DB::table('as_nl_audience')->where('email', 'juan@gmail.com')->first();
        $this->assertNotNull($aud, 'added to the newsletter\'s audience');
        $this->assertSame(0, (int) $aud->unsubscribed);
        $this->assertSame('Juan Cruz', $aud->name);

        // Four days on, the others get email 2; Juan gets nothing more.
        $this->at('2026-12-21 16:59:00');
        $before = count($this->mail->sent);
        Onboard::run(50);
        $to = array_column(array_slice($this->mail->sent, $before), 'to');
        $this->assertContains('maria@gmail.com', $to);
        $this->assertNotContains('juan@gmail.com', $to);
        $this->assertSame('Basa o tuyo: alin ang mas kikita?', $this->mail->sent[$before]['subject']);
    }

    public function test_the_privacy_link_is_only_a_look_and_never_engaged_people_are_not_added(): void
    {
        $this->firstDay();
        $send = $this->sendTo('maria@gmail.com');
        [$n, $url] = $this->link($send, 'https://anee.io/legal/privacy');
        $this->get('/nl/c/' . $send->token . '/' . $n)->assertRedirect($url);
        $this->assertSame('active', DB::table('as_nl_onboard_people')->where('email', 'maria@gmail.com')->value('status'));

        // The whole sequence with no click: done, and never on the newsletter.
        foreach (['2026-12-21 16:59:00', '2026-12-28 16:59:00', '2027-01-05 16:59:00'] as $day) {
            $this->at($day);
            Onboard::run(50);
        }
        $this->assertSame(3, DB::table('as_nl_onboard_sends')->where('email', 'maria@gmail.com')->where('status', 'sent')->count());
        $this->assertSame('done', DB::table('as_nl_onboard_people')->where('email', 'maria@gmail.com')->value('status'));
        $this->assertFalse(DB::table('as_nl_audience')->where('email', 'maria@gmail.com')->exists());
    }

    public function test_an_account_or_a_reply_stops_the_emails(): void
    {
        $this->firstDay();
        DB::table('anisystem_users')->insert(['email' => 'Pedro@gmail.com', 'deleteStatus' => 1]);
        $this->assertSame(1, Onboard::markReplied([], "Re: hello\nFrom: Maria <maria@gmail.com>"));

        $this->at('2026-12-21 16:59:00');
        $before = count($this->mail->sent);
        Onboard::run(50);
        $to = array_column(array_slice($this->mail->sent, $before), 'to');

        $this->assertSame(['juan@gmail.com'], $to);
        $this->assertSame('joined', DB::table('as_nl_onboard_people')->where('email', 'pedro@gmail.com')->value('status'));
        $this->assertSame('replied', DB::table('as_nl_onboard_people')->where('email', 'maria@gmail.com')->value('status'));
    }

    public function test_unsubscribe_from_the_page_and_the_inbox_button_is_final(): void
    {
        $this->firstDay();
        $juan = $this->sendTo('juan@gmail.com');
        $maria = $this->sendTo('maria@gmail.com');

        $this->get('/nl/u/' . $juan->token)->assertOk()->assertSee('hindi ka na makakatanggap ng kahit anong email mula sa anee.io', false)
            ->assertDontSee('Hindi nito binubura ang account mo');
        $this->post('/nl/u/' . $juan->token)->assertOk()->assertSee('juan@gmail.com')->assertDontSee('Nandiyan pa rin ang account mo');
        // The inbox's own one-click button.
        $this->post('/nl/u/' . $maria->token, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertJson(['ok' => true]);

        foreach (['juan@gmail.com', 'maria@gmail.com'] as $e) {
            $this->assertSame('unsubscribed', DB::table('as_nl_onboard_people')->where('email', $e)->value('status'));
            $this->assertSame(1, (int) DB::table('as_nl_audience')->where('email', $e)->value('unsubscribed'));
        }
        // No more emails, and never imported again.
        $this->at('2026-12-21 16:59:00');
        $before = count($this->mail->sent);
        Onboard::run(50);
        $this->assertSame(['pedro@gmail.com'], array_column(array_slice($this->mail->sent, $before), 'to'));
        $again = OnboardImport::run("juan@gmail.com\nsomeone.new@gmail.com");
        $this->assertSame(1, $again['already']);
        $this->assertSame(1, $again['added']);
        // A click after leaving does not put them on the newsletter.
        [$n] = $this->link($juan, 'https://anee.io/signup');
        $this->get('/nl/c/' . $juan->token . '/' . $n);
        $this->assertSame('unsubscribed', DB::table('as_nl_onboard_people')->where('email', 'juan@gmail.com')->value('status'));
        $this->assertSame(1, (int) DB::table('as_nl_audience')->where('email', 'juan@gmail.com')->value('unsubscribed'));
    }

    public function test_the_open_pixel_counts_and_the_web_view_shows_the_email(): void
    {
        $this->firstDay();
        $send = $this->sendTo('juan@gmail.com');
        $this->get('/nl/o/' . $send->token . '.gif')->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertNotNull(DB::table('as_nl_onboard_sends')->where('id', $send->id)->value('openedAt'));
        $this->get('/nl/v/' . $send->token)->assertOk()->assertSee('Kumusta, Juan?', false);
        $this->assertSame(1, Onboard::totals()['opened']);
    }
}
