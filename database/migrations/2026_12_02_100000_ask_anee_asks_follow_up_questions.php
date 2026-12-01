<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Try and Ask Anee asks before she answers (2026-12-02, the owner: "have a series of questions to make it clear ...
 * the coffee harvest in gia lai is not clear answer because the info are not complete"). A question too thin for a
 * clear answer gets two to four quick questions back, each with answers to tap; what she asked and what the farmer
 * picked are kept here and handed to the writer.
 *
 *   followUps  {"asked": [{"q": "...", "choices": ["...", ...]}, ...], "answers": [{"q": "...", "a": "..."}, ...] | null}
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('as_ask_questions') && ! Schema::hasColumn('as_ask_questions', 'followUps')) {
            Schema::table('as_ask_questions', function (Blueprint $t) {
                $t->json('followUps')->nullable()->after('question');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('as_ask_questions', 'followUps')) {
            Schema::table('as_ask_questions', fn (Blueprint $t) => $t->dropColumn('followUps'));
        }
    }
};
