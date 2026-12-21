<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Terms of Service, section 5, without the retired free plan (2026-12-21, the owner's yes to these words).
 *
 * Both lines change together, and only where their old words still stand exactly once, so anything the owner wrote in
 * the mother app stays. resources/views/legal/defaults/terms.html says the same.
 */
return new class extends Migration
{
    /** [[old words, new words], ...] */
    public static function changes(): array
    {
        return [
            ['anee.io has a free plan (Libre) and paid plans (Libre + Anee, Solo Farmer and Farm Owner).',
                'anee.io has four paid plans and no free plan.'],
            ['your account returns to the free Libre plan. Your records are kept, and the features and limits beyond Libre lock until you renew. If you have more than Libre allows (for example more seasons or storage), you may need to upgrade or remove some before you can add more.',
                'your account stays open and your records are kept, but they are locked until you renew.'],
        ];
    }

    /** The page with both changes made, or null when one of its old lines is no longer there as it was. */
    public static function apply(string $body): ?string
    {
        foreach (self::changes() as [$old, $new]) {
            if (substr_count($body, $old) !== 1) {
                return null;
            }
            $body = str_replace($old, $new, $body);
        }

        return $body;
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
