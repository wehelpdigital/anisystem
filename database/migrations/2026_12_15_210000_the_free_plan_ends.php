<?php

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The free plan ends (2026-12-15, the owner: no free plan, Binhi from PHP 195 a month; for the members who had the
 * free Libre plan, "7 days free, then pay"). Every active account with no paid plan in force gets Binhi for seven
 * days, a zero price row the app reads like any plan (planKey 'grace-binhi', which User::tierForPlan reads as
 * Binhi). The app counts the days down on every page and sends them to the plans page when the week is over; their
 * seasons and records are kept, shut, until they pay. Accounts with a plan keep it. Runs once: an account that
 * already had its free week is not given another.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('anisystem_subscriptions') || ! Schema::hasTable('anisystem_users')) {
            return;
        }
        $now = now('Asia/Manila');
        $ends = $now->copy()->addDays((int) config('plans.graceDays', 7))->endOfDay();

        User::active()->where('status', 'active')->chunkById(200, function ($users) use ($now, $ends) {
            foreach ($users as $u) {
                if ($u->isSuperAdmin() || $u->activeSubscription()) {
                    continue;
                }
                $had = Subscription::where('userId', $u->id)->where('planKey', 'grace-binhi')->exists();
                if ($had) {
                    continue;
                }
                Subscription::create([
                    'userId' => $u->id,
                    'planKey' => 'grace-binhi',
                    'planName' => 'Binhi (free week)',
                    'price' => 0,
                    'durationDays' => (int) $now->diffInDays($ends) + 1,
                    'status' => Subscription::STATUS_ACTIVE,
                    'startsAt' => $now,
                    'expiresAt' => $ends,
                    'verifiedAt' => $now,
                    'notes' => 'The free week when the free plan ended (2026-12-15).',
                    'deleteStatus' => 1,
                ]);
            }
        });
    }

    public function down(): void
    {
        // The rows stay: they are the record of the free week.
    }
};
