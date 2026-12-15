<?php

use App\Support\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No free credits (2026-12-15, the owner: "remove all free credits just ask the user to pay", then "just add credits
 * sold separately note"). No plan comes with credits any more (config/tiers.php: Uhay's 30 and Ani's 100 a month are
 * gone), and a new member gets no welcome credits (NewMemberWelcome). The mother's "free credits on sign up" setting
 * is set to 0 so its screen says what the app does. Credits a member already holds stay theirs. Seven pages that said
 * "the higher plans add credits at each renewal" now say credits are sold separately, and the sync carries them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('anisystem_ai_settings') && Schema::hasColumn('anisystem_ai_settings', 'freeCreditsOnSignup')) {
            DB::table('anisystem_ai_settings')->update(['freeCreditsOnSignup' => 0]);
        }
        if (Schema::hasTable('as_site_pages')) {
            SitePages::sync();
            SitePages::forgetCaches();
        }
    }

    public function down(): void
    {
        // The credits stay off.
    }
};
