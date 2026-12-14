<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Paid plans only (2026-12-15, the owner: no free plan, monthly only, four paid plans). Every public page now says
 * only "Plans start at PHP 195 a month, down from PHP 500 for a limited time." (App\Support\Plans::line()): no pricing
 * tables, no price per plan, no plan comparison, no plan names, no yearly prices, and anee.io is never called free.
 * The one free thing left is Try and Ask Anee, one question a week at /ask-anee. Calls to action read "Start now" or
 * "Get started". The plan tables on the blog became plain text, /blog/free-farm-app-philippines was rewritten
 * honestly (the free rice tools stay, anee.io is a paid app), the How to Stop sections were rebuilt by
 * how_to_stop.py, and the anee.io tools sections follow the new anee_tools.py text. Crop Protocol Analysis, Compare
 * Reports, the Collab Room and View as Protocol rest for now: their own feature pages stay, every link and claim to
 * them elsewhere is gone (the Protocol Builder stays).
 * Blog, features, crops, nutrients, land preparation, pest, disease, weed, deficiency, How to Plant and variety pages.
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
