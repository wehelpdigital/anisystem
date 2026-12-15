<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The 3 digit code email (2026-12-15, the owner: "user pays first before registration ... have a code entered in the
 * verification, not link"): email_code, listed in the mother app's email templates with the rest. Sent by
 * App\Support\EmailConfirm::sendCode. The seeder adds new keys and only replaces a body nobody has edited.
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
