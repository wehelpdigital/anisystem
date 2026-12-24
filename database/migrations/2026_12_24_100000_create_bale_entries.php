<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Bale Record (salary advance), App\Support\Bale.
 *
 * The owner, 2026-12-24: "add a feature called Bale Record (salary advance) to record the cash advances of your
 * workers ... how much per cropping season is usually being advanced and add how much is paid ... an option to
 * upload images for evidences", and "in creating tasks or irrigation or anything where a worker is paid ... if a part
 * of the payment goes to the payment of bale record".
 *
 * One row per money movement, filed under a season and a person. kind 'advance' is money the farm lent, kind 'payment'
 * is money paid back. source 'hand' rows are written in the Bale Record; source 'wage' rows are what a task, an
 * irrigation or a payroll day takes from the worker's pay (activityId), rewritten whenever that activity is saved and
 * counted only once the activity is marked done. What a person still owes is read, never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('as_bale_entries')) {
            return;
        }
        Schema::create('as_bale_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('userId');
            $table->unsignedBigInteger('croppingScheduleId');
            $table->unsignedBigInteger('scheduleWorkerId')->nullable();
            $table->unsignedBigInteger('globalWorkerId')->nullable();
            $table->string('kind', 16);
            $table->string('source', 16)->default('hand');
            $table->unsignedBigInteger('activityId')->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('entryDate');
            $table->string('method', 24)->nullable();
            $table->text('note')->nullable();
            $table->json('images')->nullable();
            $table->unsignedBigInteger('createdBy')->nullable();
            $table->tinyInteger('deleteStatus')->default(1);
            $table->timestamps();
            $table->index(['userId', 'deleteStatus'], 'as_bale_user');
            $table->index('croppingScheduleId', 'as_bale_season');
            $table->index('globalWorkerId', 'as_bale_person');
            $table->index('scheduleWorkerId', 'as_bale_card');
            $table->index('activityId', 'as_bale_activity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('as_bale_entries');
    }
};
