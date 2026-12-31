<?php

namespace Tests\Feature\Site;

use App\Http\Controllers\Admin\AdminSupportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 2026-12-31, the owner: Admin > Support closes a ticket from its row, or the tickets ticked on the
 * list in one go, and the Open count drops with them. A client who writes again opens theirs again.
 *
 * On SQLite in memory only. Run it with the config that forces that (never the default phpunit.xml):
 *   vendor/bin/phpunit -c phpunit.newsletter.xml tests/Feature/Site/SupportCloseTest.php
 */
class SupportCloseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'), 'Run it with -c phpunit.newsletter.xml (SQLite in memory).');
        $this->assertSame(':memory:', DB::connection()->getConfig('database'));
        Schema::create('as_support_tickets', function (Blueprint $t) {
            $t->id();
            $t->string('ticketNumber');
            $t->unsignedBigInteger('userId');
            $t->string('subject');
            $t->string('category')->default('general');
            $t->string('status')->default('open');
            $t->dateTime('lastReplyAt')->nullable();
            $t->integer('deleteStatus')->default(1);
            $t->timestamps();
        });
    }

    private function ticket(string $status, int $deleteStatus = 1): int
    {
        static $n = 0;
        $n++;

        return (int) DB::table('as_support_tickets')->insertGetId([
            'ticketNumber' => sprintf('AS-2026-%04d', $n), 'userId' => 7, 'subject' => 'Help ' . $n,
            'status' => $status, 'deleteStatus' => $deleteStatus,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function close(array $ids)
    {
        return app(AdminSupportController::class)->closeMany(Request::create('/admin/tickets/close', 'POST', ['ids' => $ids]));
    }

    private function openCount(): int
    {
        return DB::table('as_support_tickets')->where('deleteStatus', 1)->where('status', 'open')->count();
    }

    public function test_ticked_tickets_close_together_and_leave_the_open_count(): void
    {
        $a = $this->ticket('open');
        $b = $this->ticket('answered');
        $c = $this->ticket('closed');
        $kept = $this->ticket('open');
        $gone = $this->ticket('open', 0);
        $this->assertSame(2, $this->openCount());

        $res = $this->close([$a, $b, $c, $gone, $a]);
        $this->assertSame(200, $res->getStatusCode());
        $body = $res->getData(true);
        $this->assertTrue($body['success']);
        $this->assertSame('2 tickets closed. 1 was closed already.', $body['message']);
        $this->assertSame([$a, $b], $body['data']['ids']);

        $status = fn (int $id) => DB::table('as_support_tickets')->where('id', $id)->value('status');
        $this->assertSame('closed', $status($a));
        $this->assertSame('closed', $status($b));
        $this->assertSame('open', $status($kept), 'A ticket not ticked stays open.');
        $this->assertSame('open', $status($gone), 'A deleted ticket is never touched.');
        $this->assertSame(1, $this->openCount());

        $this->assertTrue(app('router')->has('admin.tickets.close'));
    }

    public function test_one_ticket_from_its_row_and_nothing_left_to_close(): void
    {
        $a = $this->ticket('open');

        $res = $this->close([$a]);
        $this->assertSame('1 ticket closed.', $res->getData(true)['message']);
        $this->assertSame(0, $this->openCount());

        $again = $this->close([$a]);
        $this->assertSame(409, $again->getStatusCode());
        $this->assertSame('That ticket is closed already.', $again->getData(true)['message']);

        $missing = $this->close([99999]);
        $this->assertSame(409, $missing->getStatusCode());
        $this->assertStringContainsString('not found', $missing->getData(true)['message']);
    }

    public function test_nothing_ticked_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->close([]);
    }
}
