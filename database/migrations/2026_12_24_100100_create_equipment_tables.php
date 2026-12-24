<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment (App\Http\Controllers\EquipmentController), the farm's own things above the seasons.
 *
 * The owner, 2026-12-24: "equipment inventory (this is for your farm or account as a whole) where you can put what are
 * your equipments like hose, pumps, etc. (have predefined types), vehicles like tractors, gallons, drums and more so
 * that you can easily check if something was stolen or count the inventory every cropping. also ... assign these
 * equipments to your workers so that they are responsible to it (have a logger when it was given, and option that it
 * is returned, etc)."
 *
 * as_equipment               one thing or a group of the same thing (12 drums), its type from App\Support\EquipmentTypes
 * as_equipment_assignments   given to a person on Global Workers, until it is returned
 * as_equipment_logs          everything that happened to a thing, in order: the logger
 * as_equipment_counts        a count of everything, ideally once a cropping (optionally named for a season)
 * as_equipment_count_lines   what each thing was expected to be, and what was found
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_equipment')) {
            Schema::create('as_equipment', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('userId');
                $table->string('type', 40);
                $table->string('name', 160);
                $table->unsignedInteger('qty')->default(1);
                $table->string('unit', 24)->default('piece');
                $table->string('brand', 120)->nullable();
                $table->string('model', 120)->nullable();
                $table->string('serialNo', 120)->nullable();
                $table->string('spec', 160)->nullable();
                $table->string('keptAt', 160)->nullable();
                $table->date('boughtOn')->nullable();
                $table->decimal('price', 12, 2)->nullable();
                $table->string('condition', 16)->default('good');
                $table->json('images')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('createdBy')->nullable();
                $table->tinyInteger('deleteStatus')->default(1);
                $table->timestamps();
                $table->index(['userId', 'deleteStatus'], 'as_eq_user');
            });
        }

        if (! Schema::hasTable('as_equipment_assignments')) {
            Schema::create('as_equipment_assignments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('userId');
                $table->unsignedBigInteger('equipmentId');
                $table->unsignedBigInteger('globalWorkerId');
                $table->unsignedInteger('qty')->default(1);
                $table->dateTime('givenOn');
                $table->date('dueOn')->nullable();
                $table->text('givenNote')->nullable();
                $table->dateTime('returnedOn')->nullable();
                $table->unsignedInteger('returnedQty')->nullable();
                $table->string('returnState', 16)->nullable();
                $table->text('returnNote')->nullable();
                $table->json('images')->nullable();
                $table->unsignedBigInteger('givenBy')->nullable();
                $table->unsignedBigInteger('returnedBy')->nullable();
                $table->tinyInteger('deleteStatus')->default(1);
                $table->timestamps();
                $table->index(['userId', 'deleteStatus'], 'as_eqa_user');
                $table->index('equipmentId', 'as_eqa_item');
                $table->index('globalWorkerId', 'as_eqa_person');
            });
        }

        if (! Schema::hasTable('as_equipment_logs')) {
            Schema::create('as_equipment_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('userId');
                $table->unsignedBigInteger('equipmentId');
                $table->string('action', 24);
                $table->integer('qty')->nullable();
                $table->unsignedBigInteger('globalWorkerId')->nullable();
                $table->unsignedBigInteger('assignmentId')->nullable();
                $table->unsignedBigInteger('countId')->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('byUserId')->nullable();
                $table->dateTime('happenedAt');
                $table->timestamps();
                $table->index(['userId', 'happenedAt'], 'as_eql_user');
                $table->index('equipmentId', 'as_eql_item');
            });
        }

        if (! Schema::hasTable('as_equipment_counts')) {
            Schema::create('as_equipment_counts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('userId');
                $table->unsignedBigInteger('croppingScheduleId')->nullable();
                $table->string('title', 160)->nullable();
                $table->date('countedOn');
                $table->string('status', 16)->default('open');
                $table->text('note')->nullable();
                $table->json('summary')->nullable();
                $table->unsignedBigInteger('createdBy')->nullable();
                $table->dateTime('finishedAt')->nullable();
                $table->tinyInteger('deleteStatus')->default(1);
                $table->timestamps();
                $table->index(['userId', 'deleteStatus'], 'as_eqc_user');
            });
        }

        if (! Schema::hasTable('as_equipment_count_lines')) {
            Schema::create('as_equipment_count_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('countId');
                $table->unsignedBigInteger('equipmentId');
                $table->unsignedInteger('expectedQty')->default(0);
                $table->unsignedInteger('outQty')->default(0);
                $table->unsignedInteger('foundQty')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();
                $table->unique(['countId', 'equipmentId'], 'as_eqcl_count_item');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('as_equipment_count_lines');
        Schema::dropIfExists('as_equipment_counts');
        Schema::dropIfExists('as_equipment_logs');
        Schema::dropIfExists('as_equipment_assignments');
        Schema::dropIfExists('as_equipment');
    }
};
