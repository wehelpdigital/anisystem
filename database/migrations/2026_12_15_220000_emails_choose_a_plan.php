<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The emails stop promising a free plan (2026-12-15, the owner: "from free to Php195 per month ... Not free anymore").
 * The welcome, the confirm email, its reminders, the worker welcome and the Ask Anee answer said "Libre ito, walang
 * card" or "free"; they now say a plan is chosen after confirming, from {{plusPrice}} a month. The seeder only
 * replaces a body nobody has edited in the mother app's email editor (all six were untouched on this day).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('as_email_templates')) {
            (new \Database\Seeders\AniSystemEmailTemplateSeeder)->run();
        }
    }

    public function down(): void
    {
        // The words stay: a free plan that no longer exists is not worth promising again.
    }
};
