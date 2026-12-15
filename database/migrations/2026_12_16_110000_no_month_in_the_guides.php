<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * No month in the guides (2026-12-16, the owner: "clear them all except the pricing page and plan picker"). The farm
 * software cost guide's table no longer calls anee.io "by the month only", the expense guide prices a plan per crop
 * rather than per month, and the labor, planning and community guides drop "monthly plan" and "monthly fee". The
 * sync below ships the files and clears the page caches. A page the owner edited in the builder is left alone.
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
