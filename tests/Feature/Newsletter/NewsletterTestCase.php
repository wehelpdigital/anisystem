<?php

namespace Tests\Feature\Newsletter;

use App\Models\AsSiteSetting;
use App\Services\ResendMailer;
use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\OnboardImport;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The newsletter's tests, on SQLite in memory only (phpunit.newsletter.xml).
 * Refuses to start on anything else, builds just the tables the newsletter
 * needs, sends no mail (a fake Resend), asks no outside service (stray HTTP
 * is an error; SpamAssassin's checker is faked; the DNS answers are kept
 * ready in the cache) and turns the pauses between sends off.
 */
abstract class NewsletterTestCase extends TestCase
{
    protected FakeResend $mail;

    protected const FROM = 'hello@old.anee.test';

    protected function setUp(): void
    {
        parent::setUp();
        // Never on a real database: the connection must be SQLite in memory before anything is built.
        $this->assertSame('sqlite', config('database.default'), 'The newsletter tests run on SQLite only (phpunit.newsletter.xml).');
        $this->assertSame(':memory:', DB::connection()->getConfig('database'), 'The newsletter tests run in memory only.');
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        config(['services.resend.key' => '', 'acumbamail.token' => '', 'services.reoon.key' => '', 'mother.media_token' => 'test-token', 'app.url' => 'https://anee.test']);

        Http::preventStrayRequests();
        Http::fake(['spamcheck.postmarkapp.com/*' => Http::response(['success' => true, 'score' => '0.1', 'report' => ''], 200)]);
        foreach (['nl:spam:dns:anee.io', 'nl:spam:dns:resend:old.anee.test', 'nl:spam:dns:old.anee.test'] as $k) {
            Cache::forever($k, []);
        }

        $this->mail = new FakeResend();
        $this->app->instance(ResendMailer::class, $this->mail);
        Onboard::$quiet = true;
        OnboardImport::$resolver = fn (string $domain) => ! str_contains($domain, 'nomail');
        $memo = new \ReflectionProperty(AsSiteSetting::class, 'memo');
        $memo->setValue(null, []);

        foreach ([
            '2026_09_15_000003_the_site_keeps_a_few_switches.php',
            '2026_10_17_120000_newsletter_module.php',
            '2026_12_03_120000_newsletter_funnel.php',
            '2026_12_03_180000_newsletter_flow.php',
            '2026_12_14_190000_newsletter_old_list_onboarding.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        // Just the columns of the members' table that the newsletter reads.
        Schema::create('anisystem_users', function (Blueprint $t) {
            $t->id();
            $t->string('firstName', 100)->default('');
            $t->string('lastName', 100)->default('');
            $t->string('email', 255);
            $t->string('status', 20)->default('active');
            $t->integer('deleteStatus')->default(1);
            $t->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        OnboardImport::$resolver = null;
        parent::tearDown();
    }

    /** A Manila moment, as the clock would see it. */
    protected function at(string $when): Carbon
    {
        $t = Carbon::parse($when, 'Asia/Manila');
        Carbon::setTestNow($t);

        return $t;
    }

    /** The onboarding ready to send: a sender, an address, the starter emails. */
    protected function readyToSend(array $more = []): void
    {
        Onboard::saveSettings($more + [
            'fromEmail' => self::FROM, 'fromName' => 'Anee of anee.io', 'address' => 'Blk 1 Lot 2, Brgy. San Isidro, Cabanatuan City, Nueva Ecija 3100, Philippines',
        ]);
        \App\Support\Newsletter\OnboardTemplates::add('Test');
    }

    /** As the mother app calls it: its server, with the shared token. */
    protected function api(string $method, string $path, array $body = [])
    {
        $h = ['X-Anee-Token' => 'test-token', 'X-Anee-Actor' => 'Juan Tester', 'X-Anee-Actor-Email' => 'juan@anee.test', 'Accept' => 'application/json'];

        return $method === 'GET' ? $this->withHeaders($h)->getJson('/mother-api/newsletter/' . $path . ($body ? '?' . http_build_query($body) : ''))
            : $this->withHeaders($h)->postJson('/mother-api/newsletter/' . $path, $body);
    }
}

/** Resend, faked: keeps what would have gone, and answers events as told. */
class FakeResend extends ResendMailer
{
    public array $sent = [];

    public array $events = [];

    public bool $refuse = false;

    private ?string $err = null;

    public function configured(): bool
    {
        return true;
    }

    public function lastError(): ?string
    {
        return $this->err;
    }

    public function send(string $toEmail, string $toName, string $subject, string $html, array $opts = []): ?string
    {
        if ($this->refuse) {
            $this->err = 'validation_error: The from address is not verified.';

            return null;
        }
        $this->err = null;
        $id = 're_' . str_pad((string) (count($this->sent) + 1), 10, '0', STR_PAD_LEFT);
        $this->sent[] = ['to' => $toEmail, 'name' => $toName, 'subject' => $subject, 'html' => $html, 'opts' => $opts, 'id' => $id];

        return $id;
    }

    public function lastEvent(string $id): ?string
    {
        return $this->events[$id] ?? 'delivered';
    }
}
