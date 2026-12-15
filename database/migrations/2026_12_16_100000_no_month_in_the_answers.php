<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * No "a month" in the answers (2026-12-16, the owner: "do not mention a month or by the month", then "remove it from
 * the FAQ answers too"). Five guides said "paid by the month" or "plans run by the month" in their own words; the
 * files now say how to pay without it, and the stored price line loses "a month" as it is shown (SitePages::priced,
 * Plans::line). The sync below ships the files and clears the page caches. A page the owner edited in the builder is
 * left alone.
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
