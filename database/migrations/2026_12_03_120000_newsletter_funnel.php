<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE NURTURE FUNNEL (2026-12-03, the owner: "all new subscribers will undergo
 * a general nurture funnel which will be edited and updated in the mother
 * app ... showing how many per email step and who are the users who got the
 * email, open rate").
 *
 *   as_nl_funnel_steps   the funnel: which email goes on which day after a person joins
 *   as_nl_funnel_people  everyone in it, where they are and when their next email is due
 *   as_nl_funnel_sends   every email that went (or failed): the person, the step, opens, clicks
 *   as_nl_funnel_clicks  each click, for "who clicked what"
 *
 * The funnel starts with the archive's own sequence (the owner's 330 emails
 * were written as a year long drip, each with its day: "anee-S015-d014-..."),
 * so the owner edits a working funnel instead of an empty one. It sends
 * nothing until it is switched on in the mother app (funnel.enabled).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_nl_funnel_steps')) {
            Schema::create('as_nl_funnel_steps', function (Blueprint $t) {
                $t->id();
                $t->string('funnel', 40)->default('general')->index();
                $t->unsignedBigInteger('emailId')->index();      // as_nl_emails
                $t->unsignedInteger('day')->default(0);          // days after the person joined
                $t->integer('position')->default(0);              // order among the steps of one day
                $t->boolean('active')->default(true);
                $t->boolean('withNews')->default(true);           // the "Latest in Agriculture" card at the bottom
                $t->string('createdBy', 120)->nullable();
                $t->string('updatedBy', 120)->nullable();
                $t->tinyInteger('deleteStatus')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('as_nl_funnel_people')) {
            Schema::create('as_nl_funnel_people', function (Blueprint $t) {
                $t->id();
                $t->string('funnel', 40)->default('general');
                $t->string('email', 190);
                $t->unsignedBigInteger('userId')->nullable()->index();
                $t->string('name', 190)->nullable();
                $t->dateTime('joinedAt');                          // day 0 of their funnel
                $t->string('source', 40)->default('new');          // new: subscribed after the funnel began; existing: put in by hand
                $t->string('status', 20)->default('active')->index(); // active, done, unsubscribed, stopped
                $t->integer('lastDay')->default(-1);               // the day of the last step they got
                $t->integer('lastPosition')->default(-1);
                $t->unsignedBigInteger('lastStepId')->nullable();
                $t->unsignedBigInteger('nextStepId')->nullable()->index();
                $t->dateTime('nextAt')->nullable()->index();
                $t->dateTime('lastSentAt')->nullable();
                $t->unsignedInteger('sentCount')->default(0);
                $t->unsignedInteger('openCount')->default(0);
                $t->unsignedInteger('clickCount')->default(0);
                $t->string('note', 300)->nullable();
                $t->timestamps();
                $t->unique(['funnel', 'email']);
            });
        }
        if (! Schema::hasTable('as_nl_funnel_sends')) {
            Schema::create('as_nl_funnel_sends', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('personId')->index();
                $t->unsignedBigInteger('stepId')->index();
                $t->unsignedBigInteger('emailId')->index();
                $t->string('email', 190);
                $t->string('token', 40)->unique();                 // the open pixel, the links, the unsubscribe
                $t->string('subject', 250)->nullable();
                $t->string('status', 20)->default('sent');          // sent, failed, test
                $t->string('error', 600)->nullable();
                $t->string('resendId', 80)->nullable();
                $t->text('links')->nullable();                     // JSON list of the addresses the email links to
                $t->unsignedBigInteger('newsPageId')->nullable();  // the roundup its news card showed
                $t->dateTime('sentAt')->nullable()->index();
                $t->dateTime('openedAt')->nullable()->index();
                $t->unsignedInteger('opens')->default(0);
                $t->dateTime('clickedAt')->nullable()->index();
                $t->unsignedInteger('clicks')->default(0);
                $t->dateTime('unsubscribedAt')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('as_nl_funnel_clicks')) {
            Schema::create('as_nl_funnel_clicks', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('sendId')->index();
                $t->unsignedInteger('n')->default(0);               // which link of the email
                $t->string('url', 1000);
                $t->string('ua', 300)->nullable();
                $t->dateTime('at')->index();
            });
        }

        $this->seed();
    }

    /** The archive's sequence, each email on its own day ("anee-S015-d014-..." is day 14). */
    private function seed(): void
    {
        if (! Schema::hasTable('as_nl_emails') || DB::table('as_nl_funnel_steps')->exists()) {
            return;
        }
        $rows = DB::table('as_nl_emails')->where('deleteStatus', 1)->where('priority', 'regular')->whereNull('sendOn')
            ->orderBy('position')->orderBy('id')->get(['id', 'meta']);
        $now = now();
        $steps = [];
        foreach ($rows as $r) {
            $meta = json_decode((string) $r->meta, true) ?: [];
            if (! preg_match('~-S(\d{3})-d(\d{3})-~', (string) ($meta['acumbaName'] ?? ''), $m)) {
                continue;
            }
            $steps[] = ['funnel' => 'general', 'emailId' => $r->id, 'day' => (int) $m[2], 'position' => (int) $m[1],
                'active' => 1, 'withNews' => 1, 'createdBy' => 'The archive sequence', 'deleteStatus' => 1,
                'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($steps, 100) as $chunk) {
            DB::table('as_nl_funnel_steps')->insert($chunk);
        }
    }

    public function down(): void
    {
        foreach (['as_nl_funnel_clicks', 'as_nl_funnel_sends', 'as_nl_funnel_people', 'as_nl_funnel_steps'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
