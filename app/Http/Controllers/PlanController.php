<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Services\OrderService;
use App\Support\Plans;
use App\Support\Tier;
use Illuminate\Http\Request;

/**
 * Choosing a plan (2026-12-15, the owner): no free plan, so this page is where a member without one lands from
 * every door of the app, and where a member with one comes to upgrade. One plan at a time with the tools it opens,
 * each plan above offered once, then the payment (CheckoutController). A guest is sent to the signup, which is the
 * same choice with the account in between.
 */
class PlanController extends Controller
{
    public function choose(Request $request, OrderService $orders)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('signup', array_filter(['to' => $request->query('to'), 'read' => $request->query('read')]));
        }

        $ladder = Plans::ladder();
        $now = Tier::of($user);
        $sub = $user->activeSubscription();
        $grace = $sub && str_starts_with((string) $sub->planKey, 'grace-') ? $sub : null;
        // The free week is Binhi unpaid: its member is offered Binhi itself first, then the plans above it.
        $rank = $grace ? 0 : (in_array($now, $ladder, true) ? array_search($now, $ladder, true) + 1 : 0);
        $to = Plans::alias((string) $request->query('to', ''));
        $start = in_array($to, $ladder, true) && array_search($to, $ladder, true) + 1 > $rank ? $to : ($ladder[$rank] ?? null);
        if ($start === null) {
            if (\App\Support\Mobile\Mobile::on($request)) {
                return \App\Support\Mobile\MobileAccount::said('Your plan already has every tool.', ['mode' => 'top', 'steps' => []]);
            }

            return redirect()->route('account.subscription')->with('success', 'Your plan already has every tool.');
        }

        $view = [
            'start' => $start,
            'now' => $grace ? 'none' : $now,
            'nowName' => ! $grace && in_array($now, $ladder, true) ? Plans::name($now) : null,
            // A plan already paid for and waiting for its check: say so first.
            'waiting' => $orders->inReview($user, 'plan'),
            // The free week the old free plan's members were given (database/migrations/..._the_free_plan_ends).
            'grace' => $grace,
            'ended' => $now === 'none' && Subscription::where('userId', $user->id)->where('deleteStatus', 1)->exists(),
        ];

        return \App\Support\Mobile\Mobile::on($request) ? \App\Support\Mobile\MobileAccount::plans($view, $user) : view('plans.choose', $view);
    }

    /** A worker whose farm's plan has ended: only the farm owner can open it again. */
    public function ended(Request $request)
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileAccount::farmEnded((string) (\App\Support\WorkerContext::activeGrant()?->boss?->full_name ?? ''));
        }

        return view('plans.ended', [
            'farm' => \App\Support\WorkerContext::inWorkerContext() ? (string) (\App\Support\WorkerContext::activeGrant()?->boss?->name ?? '') : '',
        ]);
    }
}
