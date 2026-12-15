<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Keyword density (2026-12-15, the owner's SEO checker flagged over-optimization). Ten guides said their main word too
 * often (corn, crop, rice, bags, notes, fertilizer, app, bug, anee), mostly where the tools section repeated it in
 * every line. The files now use "it", "the grain", "mais", "the pest" and the like, so each main word sits near or
 * under three percent of the words, and every focus keyphrase stays. The sync below ships them. A page the owner
 * edited in the builder is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_site_pages')) {
            return;
        }
        SitePages::sync();
        SitePages::forgetCaches();
    }

    public function down(): void
    {
        // The pages stay.
    }
};
