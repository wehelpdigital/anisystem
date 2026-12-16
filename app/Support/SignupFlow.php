<?php

namespace App\Support;

use App\Http\Controllers\Auth\WelcomeController;
use App\Models\AsOrder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The order of a signup (2026-12-15, the owner: "we want the user to go with the payment first to upload the payment
 * and the reference # then once done, last step is to confirm email so that user pays first before registration").
 *
 *   1. the plan (the wizard), 2. the details (the account is made 'pending' and signed in), 3. the payment (the
 *   checkout: the receipt and its reference number), 4. the 3 digit code mailed to the address (EmailConfirm).
 *
 * The registration is finished only when both are true: a plan order was sent (being checked or approved) and the
 * address is proven (the code, Google, or an old emailed link). Until then a pending account reaches nothing of the
 * app but the checkout, the plans and the code page (EnsureEmailConfirmed).
 */
final class SignupFlow
{
    /** Whether this account has paid for a plan: a receipt sent and being checked, an approved order, or a plan running. */
    public static function paid(User $user): bool
    {
        return Tier::paid($user) || AsOrder::where('userId', $user->id)->where('kind', 'plan')
            ->whereIn('status', [AsOrder::REVIEW, AsOrder::APPROVED])->exists();
    }

    /** The plan chosen on the signup, if it is one on sale. */
    public static function plan(User $user, Request $request): ?string
    {
        $after = Cache::get('signup.after.' . $user->id);
        $plan = Plans::alias((string) ($request->session()->get('signup.plan') ?: (is_array($after) ? ($after['plan'] ?? '') : '')));

        return in_array($plan, Plans::ladder(), true) ? $plan : null;
    }

    /** Where an unfinished account goes next: the payment, then the code. */
    public static function next(User $user, Request $request): string
    {
        if ($user->status === 'pending' && ! self::paid($user)) {
            $plan = self::plan($user, $request);

            return $plan ? route('checkout', ['item' => $plan . ':month']) : route('plans.choose');
        }

        return route('verify.notice');
    }

    /** Paid and proven: the account becomes a member. Says so to the ads on the next page. */
    public static function complete(User $user, Request $request, string $via = 'email'): void
    {
        if ($user->status !== 'pending') {
            return;
        }
        NewMemberWelcome::activate($user);
        SiteAnalytics::confirmed((int) $user->id, $request, $via);
        MetaAds::registered($user, $request);
        VisitorJourney::confirmed((int) $user->id);
        // The registration is finished here, not at the form (2026-11-19): the next page tells the ads so.
        $request->session()->flash('signup.done', true);
    }

    /** A payment just sent by an account whose address was proven before (Google, an old link): it is finished now. */
    public static function afterPayment(User $user, Request $request): void
    {
        $user->refresh();
        if ($user->status === 'pending' && ! empty($user->emailVerifiedAt) && self::paid($user)) {
            self::complete($user, $request, 'email');
        }
    }

    /** The page after the registration is finished (or an older account confirmed its address). */
    public static function landing(User $user, Request $request, bool $fresh = true): RedirectResponse
    {
        // The guide they left, kept with the account at signup (Auth\WelcomeController).
        WelcomeController::restore((int) $user->id, $request);
        $request->session()->forget(['signup.email', 'signup.plan']);
        $done = $fresh ? 'Your registration is complete. Welcome to anee.io!' : 'Email confirmed. Thank you!';

        if (! Tier::paid($user)) {
            // The receipt is being checked: its order page says where it stands and turns on by itself.
            $order = AsOrder::where('userId', $user->id)->where('kind', 'plan')->where('status', AsOrder::REVIEW)->latest('id')->first();
            if ($order) {
                return redirect()->route('checkout', ['order' => $order->orderNumber])
                    ->with('success', $done . ' We are checking your payment, and your farm opens as soon as it is approved.');
            }

            return redirect()->route('plans.choose')->with('success', $done);
        }
        if (ContentGate::waiting()) {
            if ($fresh) {
                return redirect()->route('signup.welcome')->with('success', $done);
            }
            $w = ContentGate::waiting();
            $request->session()->forget('gate.read');

            return redirect()->to($w['url'])->with('success', $done);
        }

        return redirect()->route('app.dashboard')->with('success', $done);
    }
}
