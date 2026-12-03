<?php

use App\Support\Newsletter\Flow;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * THE FUNNEL AS A FLOW (2026-12-03, the owner: "in the nurture funnel i want
 * it to be like keap or infusion where you can create drag drop with arrows
 * and connect them").
 *
 *   as_nl_flows          the funnel's drawing: a draft the screen edits, the live copy people walk
 *   as_nl_funnel_moves   every arrow someone passed, for the counts on the arrows
 *   people: nodeId, nodeState, nodeAt   where each person stands in the flow
 *   sends:  nodeId, itemId              which block (and which email of a sequence) sent it
 *
 * The flow starts as the step list it replaces (the archive's 329 emails on
 * their days), cut into sequences by stage and chained Start > Week 1 > ... > End,
 * published as version 1, so the funnel keeps its schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_nl_flows')) {
            Schema::create('as_nl_flows', function (Blueprint $t) {
                $t->id();
                $t->string('funnel', 40)->unique();
                $t->longText('draft')->nullable();
                $t->longText('live')->nullable();
                $t->unsignedInteger('version')->default(0);
                $t->dateTime('publishedAt')->nullable();
                $t->string('publishedBy', 120)->nullable();
                $t->string('updatedBy', 120)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('as_nl_funnel_moves')) {
            Schema::create('as_nl_funnel_moves', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('personId')->index();
                $t->string('fromNode', 40)->nullable();
                $t->string('port', 10)->default('out');
                $t->string('toNode', 40)->nullable();
                $t->dateTime('at')->index();
                $t->index(['fromNode', 'port']);
            });
        }
        if (Schema::hasTable('as_nl_funnel_people') && ! Schema::hasColumn('as_nl_funnel_people', 'nodeId')) {
            Schema::table('as_nl_funnel_people', function (Blueprint $t) {
                $t->string('nodeId', 40)->nullable()->index()->after('status');
                $t->text('nodeState')->nullable()->after('nodeId');
                $t->dateTime('nodeAt')->nullable()->after('nodeState');
            });
        }
        if (Schema::hasTable('as_nl_funnel_sends') && ! Schema::hasColumn('as_nl_funnel_sends', 'nodeId')) {
            Schema::table('as_nl_funnel_sends', function (Blueprint $t) {
                $t->string('nodeId', 40)->nullable()->index()->after('emailId');
                $t->string('itemId', 40)->nullable()->index()->after('nodeId');
            });
        }
        if (! DB::table('as_nl_flows')->where('funnel', 'general')->exists()) {
            $g = Flow::fromSteps();
            $json = json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            DB::table('as_nl_flows')->insert([
                'funnel' => 'general', 'draft' => $json, 'live' => $json, 'version' => 1, 'publishedAt' => now(),
                'publishedBy' => 'The archive sequence', 'updatedBy' => 'The archive sequence', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('as_nl_funnel_moves');
        Schema::dropIfExists('as_nl_flows');
    }
};
