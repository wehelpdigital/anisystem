<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * The moment an address is proven real — by the emailed link or by Google
 * vouching for it — the account crosses from 'pending' to member: status
 * flips and the welcome mail goes out. One door for
 * both paths so the two can never drift on what "joining" means.
 */
class NewMemberWelcome
{
    public static function activate(User $user): void
    {
        $user->forceFill([
            'status' => 'active',
            'emailVerifiedAt' => now(),
        ])->save();

        // No welcome credits (2026-12-15, the owner: "remove all free credits just ask the user to pay"). A new member
        // buys credit packs when they want Anee to answer or analyze. The mother's "free credits on sign up" setting
        // (anisystem_ai_settings.freeCreditsOnSignup) is set to 0 and is no longer read here.

        try {
            app(\App\Services\MailService::class)->sendTemplateToUser('registration_welcome', $user, [
                // "Kasama ako sa Libre + Anee, ₱100 lang kada buwan": the price as it is today, in their money.
                'plusPrice' => self::plusPrice($user),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Welcome email failed for user '.$user->id.': '.$e->getMessage());
        }

        /* THE MAILING LIST LEARNS ABOUT THEM HERE, AND NOT A STEP EARLIER.
         *
         * This runs at the moment an address is PROVED — the click on the
         * emailed link, or Google vouching for it — which is why the welcome
         * credits and the welcome email are granted from here too. Pushing at
         * the point the form is submitted would fill the list with addresses
         * nobody has confirmed, including every robot that ever finds the
         * signup page, and a marketing list full of unproven addresses is a
         * sender reputation spent on nothing.
         *
         * Everyone arrives free: paying is a later, separate act, and the
         * upgrade is what should move them out of that segment.
         *
         * Since 2026-10-17 the newsletter's Audience decides the lists (all
         * subscribers and Libre here, and off "not members yet" if they
         * asked Anee before joining); it syncs after the response.
         *
         * Wrapped like its neighbours. A third party being down is not a
         * reason to refuse somebody the account they just confirmed. */
        try {
            \App\Support\Newsletter\Audience::touchUser((int) $user->id);
        } catch (\Throwable $e) {
            Log::warning('Newsletter signup sync failed for user '.$user->id.': '.$e->getMessage());
        }
    }

    /** Libre + Anee's monthly price for the welcome email ("₱100"), or plain words when it cannot be read. */
    public static function plusPrice(User $user): string
    {
        try {
            $item = \App\Support\ManualPay::item(\App\Support\ContentGate::PLUS_PLAN . ':month');
            if ($item && (float) $item['price'] > 0) {
                return \App\Support\Region::as(\App\Support\Region::of($user), fn () => \App\Support\Region::money($item['price'], 0));
            }
        } catch (\Throwable $e) {
            // The words below say it well enough.
        }

        return 'maliit na halaga';
    }
}
