<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The tools first sweep (2026-12-07, the owner: "we want all content that can be crawled by SEO to not only feature anee
 * as a farm management for labors, expenses, inventory but also for its high level analysis features, calculators, and
 * such"). /blog/farm-management-app-philippines and the other pages that talked about anee.io only as workers, stock,
 * money, tasks or a calendar now lead with the analyses and calculators that fit each page (When to Plant, Variety
 * Ranking, NPK Plus, the LCC Checker, the finders, Satellite Analysis and Weather, the Market Price Forecast, Chat with
 * Anee), the records after, free first. Blog, features, nutrients, land preparation, crop, pest, disease, weed and
 * variety pages (the two variety generators rebuilt). Realign by Anee is said to read records, notes and weather, never
 * a photo.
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
