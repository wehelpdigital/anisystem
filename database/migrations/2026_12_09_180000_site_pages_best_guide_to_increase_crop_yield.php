<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The guide a farmer asks for (2026-12-09, the owner: "i wanna increase my crop yield, what guide do you recommend"):
 * /blog/best-guide-to-increase-crop-yield answers it, recommends the free crop guides and the anee.io tools that plan
 * each step for a lot, and covers the rice, corn, free and step by step versions of the question.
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
