<?php

namespace Tests\Feature\Site;

use App\Http\Controllers\MotherWriterController;
use App\Services\PageWriter;
use App\Support\Offer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026-12-23, the owner: pages lead to anee.io and give no ready answer ("How many bags of 16-20-0
 * per hectare do I need for corn?" says the soil type matters and the nitrogen is worked out first,
 * then recommends the NPK calculator with a call to action), and the offer clock rests one day after
 * it runs out, then starts again.
 *
 * On SQLite in memory only. Run it with the config that forces that (never the default phpunit.xml):
 *   vendor/bin/phpunit -c phpunit.newsletter.xml tests/Feature/Site/AneeAnswerTest.php
 */
class AneeAnswerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'), 'Run it with -c phpunit.newsletter.xml (SQLite in memory).');
        $this->assertSame(':memory:', DB::connection()->getConfig('database'));
        Schema::create('as_site_pages', function (Blueprint $t) {
            $t->id();
            $t->string('section');
            $t->string('slug');
            $t->string('status')->default('published');
            $t->integer('deleteStatus')->default(1);
            $t->string('showIn')->nullable();
        });
        DB::table('as_site_pages')->insert(['section' => 'features', 'slug' => 'npk-plus-calculator']);
        Offer::forget();
    }

    protected function tearDown(): void
    {
        Offer::forget();
        parent::tearDown();
    }

    // ---- the offer clock ----

    public function test_the_clock_is_three_hours_then_up_to_the_next_whole_hour(): void
    {
        $at = fn (string $t) => strtotime('2026-12-23 ' . $t . ' UTC');
        $this->assertSame($at('14:00:00'), Offer::deadlineFrom($at('10:20:00')));
        $this->assertSame($at('13:00:00'), Offer::deadlineFrom($at('10:00:00')));
    }

    public function test_the_cookie_lasts_until_a_day_after_the_clock_runs_out(): void
    {
        $now = time();
        $this->assertSame((3 * 3600 + 86400) / 60, Offer::minutes($now + 3 * 3600, $now));
        $this->assertSame(0, Offer::minutes($now - 2 * 86400, $now));

        // a first visit: a fresh clock, kept in a cookie that lives a day past it
        $end = Offer::endsAt(Request::create('/pricing'));
        $this->assertSame(Offer::deadlineFrom($now), $end);
        $queued = cookie()->queued(Offer::COOKIE);
        $this->assertNotNull($queued);
        $this->assertSame((string) $end, $queued->getValue());
        $this->assertEqualsWithDelta($end + 86400, $queued->getExpiresTime(), 120);
    }

    public function test_one_day_of_the_regular_price_then_the_offer_again(): void
    {
        $visit = fn (int $deadline) => Request::create('/pricing', 'GET', [], [Offer::COOKIE => (string) $deadline]);

        // the clock still runs
        $this->assertTrue(Offer::active($visit(time() + 3600)));
        Offer::forget();
        // it ran out 2 hours ago: the regular price, no new clock
        $this->assertFalse(Offer::active($visit(time() - 7200)));
        $this->assertNull(cookie()->queued(Offer::COOKIE));
        Offer::forget();
        // it ran out a day and an hour ago (an old 30-day cookie, or a visitor back later): the offer again
        $this->assertTrue(Offer::active($visit(time() - 86400 - 3600)));
        $this->assertNotNull(cookie()->queued(Offer::COOKIE));
    }

    // ---- anee.io is the answer ----

    public function test_the_rule_names_the_tools_with_their_pages(): void
    {
        $npk = collect(PageWriter::tools())->firstWhere('key', 'npk');
        $this->assertSame('NPK Plus Calculator', $npk['name']);
        $this->assertSame('/features/npk-plus-calculator', $npk['path']);
        $this->assertContains('npk plus', PageWriter::toolNames());
        $rules = PageWriter::solutionRules();
        $this->assertStringContainsString('anee.io is the answer', $rules);
        $this->assertStringContainsString('- NPK Plus Calculator (/features/npk-plus-calculator):', $rules);
    }

    public function test_a_page_with_a_ready_answer_and_no_tool_is_sent_back(): void
    {
        $page = $this->page(
            'Use 6 bags of 16-20-0 per hectare for corn, then 2 bags of urea at 30 days.',
            ['type' => 'cta', 'title' => 'Plan your season', 'text' => 'Sign up today.', 'label' => 'Start now', 'url' => '/signup'],
        );
        $problems = implode("\n", PageWriter::audit($page));
        $this->assertStringContainsString('never names the anee.io tool', $problems);
        $this->assertStringContainsString('Link the page of the anee.io tool', $problems);
        $this->assertStringContainsString('The cta block must name the anee.io tool', $problems);
    }

    public function test_a_page_that_leads_to_the_tool_passes_those_checks(): void
    {
        $page = $this->page(
            'How many bags you need depends on your soil type, a soil test and your target yield, so the nitrogen is worked out first. '
            . 'The [NPK Plus Calculator](/features/npk-plus-calculator) counts every bag for your own lot.',
            ['type' => 'cta', 'title' => 'Count your corn fertilizer with NPK Plus', 'text' => "No sack wasted.\nThe right amount for your soil.", 'label' => 'Start now', 'url' => '/signup'],
        );
        $problems = implode("\n", PageWriter::audit($page));
        $this->assertStringNotContainsString('never names the anee.io tool', $problems);
        $this->assertStringNotContainsString('Link the page of the anee.io tool', $problems);
        $this->assertStringNotContainsString('The cta block must name the anee.io tool', $problems);
    }

    public function test_the_mother_app_reads_the_rule_and_the_tools_with_the_token(): void
    {
        config(['mother.media_token' => 'test-token']);
        $refused = app(MotherWriterController::class)->pitch(Request::create('/mother-api/pitch'));
        $this->assertSame(403, $refused->getStatusCode());

        $r = Request::create('/mother-api/pitch');
        $r->headers->set('X-Anee-Token', 'test-token');
        $data = app(MotherWriterController::class)->pitch($r)->getData(true)['data'];
        $this->assertStringContainsString('anee.io is the answer', $data['rules']);
        $this->assertSame('/features/npk-plus-calculator', collect($data['tools'])->firstWhere('key', 'npk')['path']);
        $this->assertContains('npk plus', $data['names']);
    }

    private function page(string $words, array $cta): array
    {
        return [
            'title' => 'Bags of 16-20-0 per hectare for corn', 'metaTitle' => 'Bags of 16-20-0 per hectare for corn: how to work it out',
            'metaDescription' => str_repeat('Bags of 16-20-0 per hectare for corn depend on your soil. ', 3), 'focusKeyword' => 'bags of 16-20-0 per hectare',
            'excerpt' => 'Bags of 16-20-0 per hectare depend on your soil.', 'mainKeywords' => ['16-20-0'],
            'blocks' => [['type' => 'text', 'text' => $words], $cta],
        ];
    }
}
