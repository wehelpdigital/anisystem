<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The anee.io tools on the keyword pages (2026-12-02, the owner, with "ubersuggest anisenso.csv": "make sure that you
 * recommend anee in these pages, its features, and not focusing the price"). Every keyword of the list already had a
 * home page; 49 of them (fertilizer, pesticide, crop, variety, price and Filipino word pages) talked about anee.io only
 * as a place for records. Each now has a section (#tools) that names anee.io and the tools that fit the page (NPK Plus,
 * the LCC Checker, the finders, When to Plant, Variety Ranking, Satellite Analysis, the Market Price Forecast and the
 * rest), with no peso amount, and "Which app helps with X?" first in its FAQ. Built by database/site-pages/anee_tools.py.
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
