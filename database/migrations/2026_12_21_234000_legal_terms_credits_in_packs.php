<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Terms of Service, section 6: credits are sold in packs (2026-12-21, the owner's yes to these words). No plan
 * and no sign up gives credits since 2026-12-15.
 *
 * The line changes only where its old words still stand exactly once, so anything the owner wrote in the mother app
 * stays. resources/views/legal/defaults/terms.html says the same.
 */
return new class extends Migration
{
    private const OLD = 'Credits come with some plans and when you join, and you can buy more in packs.';

    private const NEW = 'Credits are sold in packs, separate from your plan.';

    /** The page with the line changed, or null when its old words are no longer there as they were. */
    public static function apply(string $body): ?string
    {
        return substr_count($body, self::OLD) === 1 ? str_replace(self::OLD, self::NEW, $body) : null;
    }

    public function up(): void
    {
        if (! Schema::hasTable('as_legal_pages')) {
            return;
        }
        $row = DB::table('as_legal_pages')->where('slug', 'terms')->first();
        $body = $row ? self::apply((string) $row->body) : null;
        if ($body !== null) {
            DB::table('as_legal_pages')->where('id', $row->id)->update(['body' => $body, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The words stay: the row may hold the owner's own words by now.
    }
};
