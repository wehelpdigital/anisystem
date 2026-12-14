<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No free plan (2026-12-15), the pages the JSON sync cannot reach. The news roundups, the Ask Anee question pages and
 * a few older pages live only in the database, and their calls still said "Try it for free", "Start free" or "Start
 * free with Libre". Every call's label that says free becomes "Start now", and the free-plan sentences in a call's
 * text go. The pages built from database/site-pages were fixed in their files and the sync ran them (migration
 * 2026_12_15_200000), so this one walks only what is left. A page the owner edited in the builder is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_site_pages')) {
            return;
        }
        $text = [
            'Start free with Libre and see ' => 'See ',
            ' Free on the Libre plan.' => '',
            'Free on the Libre plan.' => '',
            'Free advice from Anee' => 'Advice from Anee',
        ];
        DB::table('as_site_pages')->whereNull('editedAt')
            ->where(fn ($q) => $q->where('blocks', 'like', '%free%')->orWhere('blocks', 'like', '%Libre%'))
            ->orderBy('id')->select(['id', 'blocks'])
            ->chunkById(200, function ($rows) use ($text) {
                foreach ($rows as $row) {
                    $blocks = json_decode((string) $row->blocks, true);
                    if (! is_array($blocks)) {
                        continue;
                    }
                    $changed = false;
                    foreach ($blocks as $i => $b) {
                        if (! is_array($b) || ($b['type'] ?? '') !== 'cta') {
                            continue;
                        }
                        $label = trim((string) ($b['label'] ?? ''));
                        if ($label !== '' && preg_match('/\b(free|libre(ng)?)\b/i', $label)) {
                            $b['label'] = 'Start now';
                        }
                        if (isset($b['text']) && is_string($b['text'])) {
                            $t = strtr($b['text'], $text);
                            $t = (string) preg_replace('/^Try it for free\.\n/', "Plan it on anee.io.\n", $t);
                            $b['text'] = $t;
                        }
                        if (isset($b['title']) && is_string($b['title'])) {
                            // The house rule: never "stop guessing".
                            $b['title'] = (string) preg_replace('/^Stop Guessing /', 'Know ', $b['title']);
                        }
                        if ($b !== $blocks[$i]) {
                            $blocks[$i] = $b;
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        DB::table('as_site_pages')->where('id', $row->id)
                            ->update(['blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                    }
                }
            });
        SitePages::sync();
        SitePages::forgetCaches();
    }

    public function down(): void
    {
        // The pages stay.
    }
};
