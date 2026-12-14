<?php

namespace Tests\Feature\Newsletter;

use App\Models\AsNlEmail;
use App\Support\Newsletter\Flow;
use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\Planner;
use Illuminate\Support\Facades\DB;

/**
 * Editing through the same door the kit uses (the mother app's server, with the token):
 * a sequence's emails in the funnel, and the old list's emails and steps.
 */
class NewsletterEditingTest extends NewsletterTestCase
{
    private function email(string $title, string $priority = 'regular'): AsNlEmail
    {
        return AsNlEmail::create(['priority' => $priority, 'position' => 10, 'kind' => 'builder', 'title' => $title, 'subject' => $title,
            'blocks' => ['blocks' => [['type' => 'text', 'html' => '<p>Hello</p>']]], 'status' => 'draft', 'deleteStatus' => 1]);
    }

    public function test_a_sequence_email_opens_in_the_builder_and_saves_back_to_its_step(): void
    {
        $a = $this->email('Day one');
        $b = $this->email('Day three');
        $c = $this->email('Day seven');
        Flow::saveDraft(['nodes' => [
            ['id' => 'start', 'type' => 'start', 'x' => 0, 'y' => 0],
            ['id' => 'seq', 'type' => 'sequence', 'x' => 300, 'y' => 0, 'items' => [
                ['id' => 'i1', 'emailId' => $a->id, 'day' => 0], ['id' => 'i2', 'emailId' => $b->id, 'day' => 3], ['id' => 'i3', 'emailId' => $c->id, 'day' => 7],
            ]],
        ], 'edges' => [['from' => 'start', 'to' => 'seq']]], 'Test');

        // The builder opens the step's email by its id, with its blocks ...
        $one = $this->api('GET', 'email/' . $b->id)->assertOk()->json('data.email');
        $this->assertSame('Day three', $one['title']);
        $this->assertSame('<p>Hello</p>', $one['content']['blocks'][0]['html']);

        // ... and saves the edit back to the same email, which the step still points at.
        $one['subject'] = 'Day three, rewritten';
        $one['content']['blocks'][] = ['type' => 'button', 'label' => 'Buksan', 'url' => 'https://anee.io/'];
        $saved = $this->api('POST', 'email', ['email' => $one])->assertOk()->json('data.email');
        $this->assertSame($b->id, $saved['id']);
        $this->assertSame('Day three, rewritten', AsNlEmail::find($b->id)->subject);
        $this->assertCount(2, AsNlEmail::find($b->id)->blocks['blocks']);
        $this->assertSame([$a->id, $b->id, $c->id], array_column(Flow::draft()['nodes'][1]['items'], 'emailId'));

        // Reordered in the panel: the emails trade places, the days stay in order.
        $this->api('POST', 'funnel/flow', ['graph' => ['nodes' => [
            ['id' => 'start', 'type' => 'start'],
            ['id' => 'seq', 'type' => 'sequence', 'items' => [
                ['id' => 'i3', 'emailId' => $c->id, 'day' => 0], ['id' => 'i1', 'emailId' => $a->id, 'day' => 3], ['id' => 'i2', 'emailId' => $b->id, 'day' => 7],
            ]],
        ], 'edges' => [['from' => 'start', 'to' => 'seq']]]])->assertOk();
        $items = Flow::draft()['nodes'][1]['items'];
        $this->assertSame([$c->id, $a->id, $b->id], array_column($items, 'emailId'));
        $this->assertSame([0, 3, 7], array_column($items, 'day'));
    }

    public function test_the_old_lists_emails_stay_drafts_of_their_own_and_never_join_the_broadcast(): void
    {
        $this->readyToSend();
        $page = $this->api('GET', 'onboard')->assertOk()->json('data');
        $this->assertCount(3, $page['steps']);
        $this->assertSame([0, 4, 10], array_column($page['steps'], 'day'));
        $id = $page['steps'][0]['emailId'];

        $one = $this->api('GET', 'email/' . $id)->json('data.email');
        $this->assertSame(Onboard::PRIORITY, $one['priority']);
        $one['subject'] = 'Bagong subject';
        $one['status'] = 'queued';          // asked to join the line: refused quietly, it stays a draft
        $one['priority'] = 'high';           // and it stays the old list's
        $this->api('POST', 'email', ['email' => $one])->assertOk()->assertJson(['message' => 'Saved.']);
        $e = AsNlEmail::find($id);
        $this->assertSame(['onboard', 'draft', 'Bagong subject'], [$e->priority, $e->status, $e->subject]);

        $this->api('POST', 'email/' . $id . '/move', ['priority' => 'high'])->assertStatus(422);
        $this->api('POST', 'email/' . $id . '/duplicate')->assertStatus(422);

        // Even forced into the line by hand, the broadcast skips it.
        DB::table('as_nl_emails')->where('id', $id)->update(['status' => 'queued']);
        $this->assertFalse(Planner::line(Planner::now())->contains('id', $id));
        // A new email written for the old list is the old list's too.
        $made = $this->api('POST', 'email', ['email' => ['priority' => 'onboard', 'title' => 'Extra', 'subject' => 'Extra', 'content' => ['blocks' => []]]])->json('data.email');
        $this->assertSame('onboard', $made['priority']);
        // And the newsletter's lists never show them.
        $this->assertSame([], $this->api('GET', 'emails', ['priority' => 'regular'])->json('data.rows'));
    }

    public function test_the_steps_add_reorder_wait_switch_and_remove(): void
    {
        $this->readyToSend();
        $steps = Onboard::steps();
        $added = $this->api('POST', 'onboard/step', ['waitDays' => 2])->assertOk()->json('data');
        $this->assertSame('onboard', AsNlEmail::find($added['emailId'])->priority);

        $order = [$steps[2]['id'], $steps[0]['id'], $steps[1]['id'], $added['stepId']];
        $this->api('POST', 'onboard/steps', ['steps' => [
            ['id' => $order[0], 'waitDays' => 9], ['id' => $order[1], 'waitDays' => 5], ['id' => $order[2], 'waitDays' => 2, 'active' => false], ['id' => $order[3], 'waitDays' => 3],
        ]])->assertOk();
        $now = Onboard::steps();
        $this->assertSame($order, array_column($now, 'id'));
        $this->assertSame([0, 5, 2, 3], array_column($now, 'waitDays'), 'the first never waits');
        $this->assertSame([true, true, false, true], array_column($now, 'active'));
        $this->assertSame([0, 5, 5, 8], array_column($now, 'day'));

        $this->api('POST', 'onboard/step/' . $order[0] . '/delete')->assertOk();
        $this->assertSame(0, (int) AsNlEmail::find($steps[2]['emailId'])->deleteStatus, 'its email goes with it');
        $this->assertSame(0, Onboard::steps()[0]['waitDays']);
    }

    public function test_preview_spam_check_and_test_use_the_old_lists_sender_and_footer(): void
    {
        $this->readyToSend();
        $id = Onboard::steps()[0]['emailId'];
        $e = AsNlEmail::find($id);
        $body = ['email' => ['subject' => $e->subject, 'preheader' => $e->preheader, 'content' => $e->blocks], 'context' => 'onboard'];

        $html = $this->api('POST', 'preview', $body)->assertOk()->json('data.html');
        $this->assertStringContainsString('dati naming listahan', $html);
        $this->assertStringContainsString('Nueva Ecija 3100', $html);

        $report = $this->api('POST', 'spamcheck', $body)->assertOk()->json('data.report');
        $this->assertSame('Anee of anee.io <' . self::FROM . '>', $report['from']);
        $rows = collect($report['content'])->keyBy('key');
        $this->assertSame('ok', $rows['unsubscribe']['status']);
        $this->assertSame('ok', $rows['shorteners']['status']);
        $this->assertSame('ok', collect($report['sender'])->firstWhere('key', 'address')['status']);

        $this->api('POST', 'email/' . $id . '/test', ['to' => 'me@anee.test'])->assertOk();
        $m = end($this->mail->sent);
        $this->assertSame('me@anee.test', $m['to']);
        $this->assertStringStartsWith('[Test] ', $m['subject']);
        $this->assertSame('Anee of anee.io <' . self::FROM . '>', $m['opts']['from']);
        $this->assertSame(0, Onboard::totals()['sent'], 'tests are not counted');
    }

    public function test_the_page_import_settings_start_pause_and_replies_through_the_door(): void
    {
        $this->api('GET', 'boot')->assertOk()->assertJsonPath('data.onboard.enabled', false);
        $this->api('POST', 'onboard/templates')->assertOk();
        $this->api('POST', 'onboard/settings', ['settings' => ['fromEmail' => 'not an email']])->assertStatus(422);
        $this->api('POST', 'onboard/settings', ['settings' => ['fromEmail' => self::FROM, 'address' => 'Brgy. Sto. Nino, Gapan City, Nueva Ecija 3105', 'startPerDay' => 10, 'dailyCap' => 80]])->assertOk();
        $imp = $this->api('POST', 'onboard/import', ['text' => "email,name\njuan@gmail.com,Juan\ninfo@coop.ph,Office"])->assertOk()->json('data.import');
        $this->assertSame([1, 1], [$imp['added'], $imp['skipped']]);

        $this->at('2026-12-15 07:00:00');
        $this->api('POST', 'onboard/start')->assertOk()->assertJsonPath('data.dashboard.state', 'on');
        $d = $this->api('GET', 'onboard')->json('data');
        $this->assertSame(10, $d['today']['quota']);
        $this->assertSame(3, $d['left']);
        $this->assertNotNull($d['finish']);
        $this->assertSame(1, $this->api('GET', 'onboard/people', ['status' => 'skipped'])->json('data.total'));

        $this->api('POST', 'onboard/replied', ['text' => 'juan@gmail.com'])->assertOk();
        $this->assertSame('replied', DB::table('as_nl_onboard_people')->where('email', 'juan@gmail.com')->value('status'));
        $this->api('POST', 'onboard/pause')->assertOk()->assertJsonPath('data.dashboard.state', 'off');
        $this->api('POST', 'onboard/remove', ['which' => 'skipped'])->assertOk();
        $this->assertSame(1, DB::table('as_nl_onboard_people')->count());
    }
}
