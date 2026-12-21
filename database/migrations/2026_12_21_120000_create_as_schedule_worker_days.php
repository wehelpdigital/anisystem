<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which days of a season the workers may see (App\Support\WorkerDays).
 *
 * The owner, 2026-12-21: "for each date, have an easy toggle switch to show or
 * hide the day activities or everything by all workers so that you can easily
 * show only days that are complete in planning and hide those are not yet done".
 *
 * Two kinds of row. kind 'from' (one per season at most): every day on or after
 * dayDate is hidden from workers, days not planned yet included. kind 'day': one
 * day's own answer (hidden 1 or 0), which wins over the 'from' line either way.
 * No row at all: workers see the day.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('as_schedule_worker_days')) {
            return;
        }
        Schema::create('as_schedule_worker_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('croppingScheduleId');
            $table->string('kind', 8)->default('day');
            $table->date('dayDate');
            $table->boolean('hidden')->default(true);
            $table->unsignedBigInteger('byUserId')->nullable();
            $table->timestamps();
            $table->unique(['croppingScheduleId', 'kind', 'dayDate'], 'as_swd_schedule_kind_day');
            $table->index('croppingScheduleId', 'as_swd_schedule');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('as_schedule_worker_days');
    }
};
