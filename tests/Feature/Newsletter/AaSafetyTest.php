<?php

namespace Tests\Feature\Newsletter;

use Tests\TestCase;

/**
 * Runs first (by name) and touches no database: proves that
 * phpunit.newsletter.xml really points the app at SQLite in memory and has
 * blanked every key that could send mail or reach a paid service.
 */
class AaSafetyTest extends TestCase
{
    public function test_the_app_is_on_sqlite_in_memory_and_sends_nothing(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('127.0.0.254', config('database.connections.mysql.host'));
        $this->assertSame('nobody', config('database.connections.mysql.username'));
        $this->assertEmpty(config('services.resend.key'));
        $this->assertEmpty(config('acumbamail.token'));
        $this->assertEmpty(config('services.reoon.key'));
        $this->assertEmpty(config('mother.media_token'));
        $this->assertSame('array', config('mail.default'));
    }
}
