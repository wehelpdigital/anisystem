<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Four emails catch up (2026-12-21).
 *   registration_welcome   the chat is on Success Leader (it still said "Ani plan"), no month words, and the line about
 *                          choosing a plan also fits a member who paid before confirming (pay first since 2026-12-15)
 *   ask_anee_answer, signup_pay_reminder_2   no month words
 *   worker_welcome         no Community, which is closed
 * The seeder only replaces a body nobody has edited in the mother app's email editor.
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
        // The words stay.
    }
};
