<?php

namespace Tests\Feature\Newsletter;

use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\OnboardImport;
use Illuminate\Support\Facades\DB;

/** How slowly the old list goes: the ramp, the day's moments, weekends, and the finish date. */
class OnboardPaceTest extends NewsletterTestCase
{
    public function test_the_ramp_starts_small_grows_by_the_percent_and_stops_at_the_cap(): void
    {
        $s = Onboard::defaults();
        $s['startPerDay'] = 15;
        $s['growPct'] = 15;
        $s['dailyCap'] = 40;

        $this->assertSame(15, Onboard::quotaFor(1, $s));
        $this->assertSame(17, Onboard::quotaFor(2, $s));   // 15 x 1.15 = 17.25
        $this->assertSame(20, Onboard::quotaFor(3, $s));   // 19.84
        $this->assertSame(23, Onboard::quotaFor(4, $s));   // 22.81
        $this->assertSame(40, Onboard::quotaFor(30, $s));  // never over the cap
        $s['growPct'] = 0;
        $this->assertSame(15, Onboard::quotaFor(10, $s));
    }

    public function test_a_days_moments_are_spread_over_the_sending_hours_and_the_same_each_time(): void
    {
        $s = Onboard::defaults();
        $a = Onboard::slots('2026-12-15', 15, $s);
        $b = Onboard::slots('2026-12-15', 15, $s);

        $this->assertCount(15, $a);
        $this->assertEquals(array_map(fn ($t) => $t->format('H:i:s'), $a), array_map(fn ($t) => $t->format('H:i:s'), $b));
        foreach ($a as $i => $t) {
            $this->assertTrue($t->gte('2026-12-15 08:00:00') && $t->lt('2026-12-15 17:00:00'), 'inside 8 AM to 5 PM');
            if ($i > 0) {
                $this->assertTrue($t->gt($a[$i - 1]), 'in order, no two at once');
            }
        }
        // Spread across the day, not bunched in the morning.
        $this->assertTrue($a[0]->lt('2026-12-15 08:40:00'));
        $this->assertTrue(end($a)->gt('2026-12-15 16:00:00'));
        // Another day, other moments.
        $this->assertNotEquals($a[3]->format('H:i:s'), Onboard::slots('2026-12-16', 15, $s)[3]->format('H:i:s'));
    }

    public function test_today_sends_only_the_moments_that_passed_and_never_on_a_weekend(): void
    {
        $this->readyToSend();
        OnboardImport::run(implode("\n", array_map(fn ($i) => "farmer{$i}@gmail.com", range(1, 40))));
        $this->at('2026-12-15 07:00:00');   // a Tuesday, before the hours
        Onboard::start();

        $t = Onboard::today();
        $this->assertSame(15, $t['quota']);
        $this->assertSame(0, $t['due']);
        $this->assertSame('nothing due', Onboard::run()['status']);

        $this->at('2026-12-15 12:30:00');
        $due = Onboard::today()['due'];
        $this->assertGreaterThan(3, $due);
        $this->assertLessThan(12, $due);
        $r = Onboard::run(50);
        $this->assertSame($due, $r['sent']);
        $this->assertCount($due, $this->mail->sent);
        $this->assertSame(0, Onboard::today()['due']);

        $this->at('2026-12-15 16:59:59');
        Onboard::run(50);
        $this->assertSame(15, DB::table('as_nl_onboard_sends')->where('status', 'sent')->count(), 'the whole first day, no more');

        // Saturday: nothing at all with weekdays only.
        $this->at('2026-12-19 12:00:00');
        $this->assertFalse(Onboard::today()['sendDay']);
        $this->assertSame('nothing due', Onboard::run(50)['status']);

        // The next sending day is ramp day 2: 15% more.
        $this->at('2026-12-21 16:59:00');
        $this->assertSame(2, Onboard::rampDay());
        $this->assertSame(17, Onboard::today()['quota']);
    }

    public function test_started_in_the_afternoon_it_sends_only_the_share_of_the_hours_left(): void
    {
        $this->readyToSend();
        OnboardImport::run(implode("\n", array_map(fn ($i) => "farmer{$i}@gmail.com", range(1, 40))));
        $this->at('2026-12-15 14:00:00');   // 3 of the 9 hours left
        Onboard::start();

        $this->assertSame(5, Onboard::today()['quota']);
        $this->at('2026-12-15 16:59:00');
        Onboard::run(50);
        $this->assertSame(5, count($this->mail->sent));
    }

    public function test_the_finish_date_counts_the_ramp_the_weekends_and_the_sequence_waits(): void
    {
        $s = Onboard::defaults();
        $s['startPerDay'] = 10;
        $s['growPct'] = 0;
        $s['dailyCap'] = 10;
        $now = $this->at('2026-12-14 18:00:00');   // a Monday evening: today is over
        // 50 emails at 10 a day on weekdays: Tue to Fri is 40, the next Monday the last 10; then 10 days of waits.
        $end = Onboard::finishEstimate(50, $s, $now, 10);

        $this->assertSame('2026-12-31', $end->toDateString());
        $this->assertNull(Onboard::finishEstimate(0, $s, $now, 10));
    }
}
