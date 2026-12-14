<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ONBOARD AN OLD LIST (2026-12-14, the owner: "i have an old email list of
 * farmers, that i want them to be onboard ... we can't blast them an email all
 * at once since this is a new email account ... can we have a separate flow
 * feature that sends it slowly?").
 *
 *   as_nl_onboard_people  everyone imported from the old list: where they are in the
 *                         short onboarding sequence, and why they stopped
 *   as_nl_onboard_steps   the sequence: which email, how many days after the one before
 *   as_nl_onboard_sends   every email that went (or failed): opens, clicks, bounces
 *
 * The emails themselves are ordinary newsletter emails (as_nl_emails) with the
 * priority "onboard", so the same builder edits them; they are never queued,
 * so the daily broadcast never sends them (Planner). Its settings are one JSON
 * row of as_site_settings (onboard.settings). Nothing is sent until it is
 * started in the mother app (App\Support\Newsletter\Onboard).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_nl_onboard_people')) {
            Schema::create('as_nl_onboard_people', function (Blueprint $t) {
                $t->id();
                $t->string('email', 190)->unique();
                $t->string('name', 190)->nullable();
                $t->string('farm', 190)->nullable();
                $t->string('crop', 120)->nullable();
                $t->string('location', 190)->nullable();
                // waiting, active, done, joined, replied, unsubscribed, bounced, complained, stopped, skipped
                $t->string('status', 20)->default('waiting')->index();
                $t->string('reason', 300)->nullable();              // why they stopped or were skipped, in words
                $t->unsignedInteger('position')->default(0);        // the order they are started in (import order)
                $t->unsignedBigInteger('lastStepId')->nullable();
                $t->unsignedInteger('stepsDone')->default(0);
                $t->dateTime('nextAt')->nullable()->index();        // when their next email may go
                $t->dateTime('lastSentAt')->nullable();
                $t->unsignedInteger('sentCount')->default(0);
                $t->dateTime('openedAt')->nullable();
                $t->dateTime('clickedAt')->nullable();
                $t->dateTime('repliedAt')->nullable();
                $t->dateTime('unsubscribedAt')->nullable();
                $t->dateTime('bouncedAt')->nullable();
                $t->dateTime('joinedAt')->nullable();               // moved into the main newsletter
                $t->string('batch', 40)->nullable()->index();       // which import brought them
                $t->string('checkNote', 300)->nullable();           // what the address check said
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('as_nl_onboard_steps')) {
            Schema::create('as_nl_onboard_steps', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('emailId')->index();         // as_nl_emails, priority onboard
                $t->unsignedInteger('waitDays')->default(0);        // days after the email before it
                $t->integer('position')->default(0);
                $t->boolean('active')->default(true);
                $t->string('createdBy', 120)->nullable();
                $t->string('updatedBy', 120)->nullable();
                $t->tinyInteger('deleteStatus')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('as_nl_onboard_sends')) {
            Schema::create('as_nl_onboard_sends', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('personId')->index();
                $t->unsignedBigInteger('stepId')->index();
                $t->unsignedBigInteger('emailId')->index();
                $t->string('email', 190);
                $t->string('token', 40)->unique();                  // the open pixel, the links, the unsubscribe
                $t->string('subject', 250)->nullable();
                $t->string('status', 20)->default('sent')->index(); // sending, sent, failed, test
                $t->string('error', 600)->nullable();
                $t->string('resendId', 80)->nullable();
                $t->string('lastEvent', 30)->nullable();            // Resend's: delivered, bounced, complained ...
                $t->dateTime('eventsAt')->nullable();               // when Resend was last asked
                $t->text('links')->nullable();                      // JSON list of the addresses the email links to
                $t->dateTime('sentAt')->nullable()->index();
                $t->dateTime('openedAt')->nullable();
                $t->unsignedInteger('opens')->default(0);
                $t->dateTime('clickedAt')->nullable();
                $t->unsignedInteger('clicks')->default(0);
                $t->dateTime('unsubscribedAt')->nullable();
                $t->dateTime('bouncedAt')->nullable();
                $t->dateTime('complainedAt')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['as_nl_onboard_sends', 'as_nl_onboard_steps', 'as_nl_onboard_people'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
