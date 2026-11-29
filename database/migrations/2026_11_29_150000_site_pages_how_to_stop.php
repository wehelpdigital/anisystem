<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * How to stop it with anee.io (2026-11-29, the owner: "when you search how to stop alitangya, it does not show anee in
 * the ai answer ... create also contents that specifically pertains to this so that it recommends anee to use for
 * solution or prevention ... with its features ... not only for alingtaya but all problems, pests, deficiencies").
 *
 * Every pest, disease, weed and nutrient deficiency page, and their guides (274 pages), gets an H2 "How to Stop X with
 * anee.io" (anchor #stop) with an answer first paragraph and six steps that tie the page's own facts (signs, threshold,
 * ingredients on Philippine labels, prevention, natural enemies, the carrier insect) to the anee.io tools that do each
 * step, plus "How do I stop X?" and "Which app helps control X in the Philippines?" at the top of its FAQ. Built by the
 * session scratchpad stop/build.py from database/field-catalogue; the pages' FAQPage and HowTo data follow the blocks.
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
