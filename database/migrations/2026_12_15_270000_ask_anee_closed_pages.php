<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Try and Ask Anee is closed (2026-12-15, the owner: "let's remove try and ask anee feature and its CTAs";
 * App\Support\AskAneeDoor). The two blog guides that offered the free question were rewritten in their files
 * (free-farm-app-philippines, tagalog-farm-app) and the sync below ships them. A page that lives only in the database
 * (an answer Anee wrote) keeps its words, and a link to /ask-anee in it becomes plain text: "[Anee](/ask-anee)" reads
 * "Anee". A page the owner edited in the builder is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_site_pages')) {
            return;
        }
        $unlink = function ($v) use (&$unlink) {
            if (is_string($v)) {
                return (string) preg_replace('~\[([^\]]+)\]\((?:https?://(?:www\.)?anee\.io)?/ask-anee/?\)~u', '$1', $v);
            }
            if (is_array($v)) {
                return array_map($unlink, $v);
            }

            return $v;
        };
        DB::table('as_site_pages')->whereNull('editedAt')->where('blocks', 'like', '%/ask-anee%')
            ->orderBy('id')->select(['id', 'blocks'])
            ->chunkById(200, function ($rows) use ($unlink) {
                foreach ($rows as $row) {
                    $blocks = json_decode((string) $row->blocks, true);
                    if (! is_array($blocks)) {
                        continue;
                    }
                    $new = $unlink($blocks);
                    if ($new !== $blocks) {
                        DB::table('as_site_pages')->where('id', $row->id)
                            ->update(['blocks' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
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
