<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The SEO checker fixes (2026-12-15, the owner ran the site through an SEO checker). The seed files changed and the
 * sync below ships them:
 *  - the nutrient deficiency pages repeated "How to tell it apart" under every nutrient; each one now reads
 *    "Is it really low {nutrient}?", and six pages had "a abaca", "a avocado" and the like corrected to "an";
 *  - titles that repeated their own words (the two dragon fruit varieties, lima patani, the corn kernel guide);
 *  - the Tagalog farm words guide names its sections the way people search them;
 *  - the notes guide's "Quick" heading says what the three ways in are.
 * A page the owner edited in the builder is left alone.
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
