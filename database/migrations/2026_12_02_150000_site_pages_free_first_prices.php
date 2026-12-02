<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Free first (2026-12-02, the owner: "search engines and ai seems like focusing on the Php600 price instead of the free
 * tier which can scare prospects. please look for pages that might affect these and fix"). The 22 blog pages that
 * quoted the team plan's price now say what that plan adds and leave its price to the pricing page; their summaries
 * lead with the free plan and Anee with every farm tool at PHP 100 a month.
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
