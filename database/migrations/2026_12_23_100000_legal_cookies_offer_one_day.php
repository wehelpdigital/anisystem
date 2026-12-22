<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Cookie page says how long anee_offer lasts now (2026-12-23, App\Support\Offer): until a day after the offer's
 * clock runs out, then a fresh clock. Only where the old words still stand exactly once, so the owner's own words stay.
 * resources/views/legal/defaults/cookies.html says the same.
 */
return new class extends Migration
{
    public const OLD = 'remembers when your introductory price ends, so the clock shows the same time on every page. It lasts 30 days.';

    public const NEW = 'remembers when your introductory price ends, so the clock shows the same time on every page. It lasts until a day after the clock runs out.';

    public function up(): void
    {
        if (! Schema::hasTable('as_legal_pages')) {
            return;
        }
        $row = DB::table('as_legal_pages')->where('slug', 'cookies')->first();
        if ($row && substr_count((string) $row->body, self::OLD) === 1) {
            DB::table('as_legal_pages')->where('id', $row->id)->update(['body' => str_replace(self::OLD, self::NEW, (string) $row->body), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The words stay: the row may hold the owner's own words by now.
    }
};
