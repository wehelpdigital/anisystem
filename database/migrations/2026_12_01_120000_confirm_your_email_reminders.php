<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Three "confirm your email" reminders (2026-12-01, the owner: "emailed when failed to or did not confirm email, up
 * to 3 times, with fomo like last chance mo na in the third"): confirm_reminder_1..3, listed in the mother app's
 * email templates with the rest. Sent by App\Support\ConfirmReminders (verify:remind, hourly). The seeder only
 * replaces a body nobody has edited in the mother app.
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
        // The templates stay: the mother app may have edited them.
    }
};
