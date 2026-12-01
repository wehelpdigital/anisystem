<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The team's "someone new signed up" note (2026-12-01, the owner): team_new_signup, listed in the mother app's
 * email templates with the rest. Sent by App\Support\SignupAlert to the settings shelf's alerts.signupTo. The
 * seeder only replaces a body nobody has edited in the mother app.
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
        // The template stays: the mother app may have edited it.
    }
};
