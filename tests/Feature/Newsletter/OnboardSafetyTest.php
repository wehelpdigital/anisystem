<?php

namespace Tests\Feature\Newsletter;

use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\OnboardImport;
use Illuminate\Support\Facades\DB;

/** When it stops by itself: bounces, spam complaints, unsubscribes, refusals; and what it will not start without. */
class OnboardSafetyTest extends NewsletterTestCase
{
    public function test_the_limits_in_numbers(): void
    {
        $s = Onboard::defaults();   // bounces 3%, complaints 0.1%, unsubscribes 5%
        $t = ['sent' => 100, 'bounced' => 0, 'complained' => 0, 'unsub' => 0];

        $this->assertNull(Onboard::verdict($t, $s));
        $this->assertNull(Onboard::verdict(['bounced' => 3] + $t, $s), '3% is the limit, not over it');
        $this->assertStringContainsString('4 of 100 emails bounced (4%)', Onboard::verdict(['bounced' => 4] + $t, $s));
        $this->assertNull(Onboard::verdict(['sent' => 10, 'bounced' => 2] + $t, $s), 'two bounces are not yet a pattern');
        $this->assertStringContainsString('marked an email as spam', Onboard::verdict(['complained' => 1] + $t, $s));
        $this->assertNull(Onboard::verdict(['sent' => 2000, 'complained' => 1] + $t, $s), '1 in 2000 is under 0.1%');
        $this->assertStringContainsString('6 of 100 unsubscribed', Onboard::verdict(['unsub' => 6] + $t, $s));

        // Seen and accepted when it was started again: only a NEW one stops it.
        $s['acked'] = ['bounced' => 4, 'complained' => 0, 'unsub' => 0];
        $this->assertNull(Onboard::verdict(['bounced' => 4] + $t, $s));
        $this->assertNotNull(Onboard::verdict(['bounced' => 5] + $t, $s));
    }

    public function test_it_will_not_start_without_a_sender_an_address_and_an_email(): void
    {
        $p = Onboard::problems();
        $this->assertStringContainsString('Set the address these emails come from', implode(' ', $p));
        $this->assertStringContainsString('postal address', implode(' ', $p));
        $this->assertStringContainsString('no emails to send', implode(' ', $p));
        try {
            Onboard::start();
            $this->fail('It started with nothing set.');
        } catch (\RuntimeException $e) {
            $this->assertFalse(Onboard::settings()['enabled']);
        }

        Onboard::saveSettings(['fromEmail' => 'someone@gmail.com']);
        $this->assertStringContainsString('free mailbox', implode(' ', Onboard::problems()));

        $this->readyToSend();
        $this->assertSame([], Onboard::problems());
        Onboard::start();
        $this->assertTrue(Onboard::settings()['enabled']);
    }

    public function test_bounces_read_back_from_resend_stop_the_person_and_pause_it(): void
    {
        $this->readyToSend(['startPerDay' => 30, 'dailyCap' => 30]);
        OnboardImport::run(implode("\n", array_map(fn ($i) => "farmer{$i}@gmail.com", range(1, 40))));
        $this->at('2026-12-15 07:00:00');
        Onboard::start();
        $this->at('2026-12-15 16:59:00');
        Onboard::run(50);
        $this->assertCount(30, $this->mail->sent);

        // Resend says four of them bounced: over 3% of 30.
        foreach (array_slice($this->mail->sent, 0, 4) as $m) {
            $this->mail->events[$m['id']] = 'bounced';
        }
        $this->at('2026-12-15 17:30:00');
        $r = Onboard::run(50);

        $this->assertSame(4, $r['events']);
        $this->assertSame('paused', $r['status']);
        $s = Onboard::settings();
        $this->assertFalse($s['enabled']);
        $this->assertStringContainsString('4 of 30 emails bounced', $s['pausedReason']);
        $bounced = $this->mail->sent[0]['to'];
        $this->assertSame('bounced', DB::table('as_nl_onboard_people')->where('email', $bounced)->value('status'));
        // Final for every anee.io email.
        $this->assertSame(1, (int) DB::table('as_nl_audience')->where('email', $bounced)->value('unsubscribed'));

        // Started again by the owner: the bounces seen are accepted, the pass sends on.
        $this->at('2026-12-16 07:00:00');
        Onboard::start();
        $this->at('2026-12-16 12:00:00');
        $this->assertSame('done', Onboard::run(50)['status']);
        $this->assertTrue(Onboard::settings()['enabled']);
    }

    public function test_three_refusals_in_a_row_pause_it_and_say_why(): void
    {
        $this->readyToSend();
        OnboardImport::run("a@gmail.com\nb@gmail.com\nc@gmail.com\nd@gmail.com");
        $this->at('2026-12-15 07:00:00');
        Onboard::start();
        $this->mail->refuse = true;
        $this->at('2026-12-15 16:59:00');
        $r = Onboard::run(50);

        $this->assertSame('paused', $r['status']);
        $this->assertSame(3, $r['failed']);
        $this->assertStringContainsString('refused 3 emails in a row', Onboard::settings()['pausedReason']);
        $this->assertStringContainsString('not verified', Onboard::settings()['pausedReason']);
        $this->assertSame(0, DB::table('as_nl_onboard_sends')->where('status', 'sent')->count());
    }
}
