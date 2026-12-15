<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The signup's own questions (2026-12-15, the owner): the farm's province, hectares and crops, a student's purpose,
 * anyone else's reason for joining, and where they heard of anee.io (App\Support\SignupAnswers). And the emails of a
 * signup left before the end: three to finish the payment (signup_pay_reminder_1..3) and the confirm reminders
 * rewritten for the 3 digit code, all listed in the mother app's email templates (the seeder adds new keys and only
 * replaces a body nobody has edited).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_signup_answers')) {
            Schema::create('as_signup_answers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('userId')->unique();
                $t->string('occupation', 20)->nullable();
                $t->string('farmProvince', 60)->nullable();
                $t->decimal('farmHectares', 10, 2)->nullable();
                $t->string('crops', 60)->nullable();
                $t->string('purpose', 20)->nullable();
                $t->string('purposeText', 300)->nullable();
                $t->string('heardFrom', 20)->nullable();
                $t->string('heardText', 150)->nullable();
                $t->timestamps();
                $t->index('heardFrom');
            });
        }
        if (Schema::hasTable('as_email_templates')) {
            (new \Database\Seeders\AniSystemEmailTemplateSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('as_signup_answers');
    }
};
