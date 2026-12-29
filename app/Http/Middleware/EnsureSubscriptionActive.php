<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use App\Support\WorkerContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subscription doorman — reshaped for the tier ladder (2026-09-08), and since 2026-12-15 the door itself again:
 * with the free plan gone, a member with no paid plan reaches nothing in the app but the plans (see handle()).
 *
 * The history:
 *
 * There is no locked-out state any more: a member with no active
 * subscription IS a tier — Libre, the free floor — and walks in with
 * Libre's limits. This middleware now only (a) requires login, and
 * (b) keeps the member's subscription rows synced so a payment the
 * admin just verified upgrades their tier on the very next request.
 * What each tier may actually do is asked feature-by-feature through
 * App\Support\Tier at the gates themselves.
 */
class EnsureSubscriptionActive
{
    public function __construct(private SubscriptionService $subscriptions)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Super admins hold no subscription rows to sync.
        if (! $user->isSuperAdmin()) {
            // Throttled sync so admin verifications unlock access quickly.
            $this->subscriptions->syncUser($user);
        }

        /* No paid plan, no farm (2026-12-15, the owner: no free plan, and "when subscription is not paid, make sure
         * you lock even those saved created by clients or users"). Their seasons and records are kept, shut, until
         * they pay; every page of the app sends them to the plans. A worker rides the farm's plan: standing in a
         * farm that pays, they work as before; in one that does not, they are told the owner's plan has ended. */
        if (! \App\Support\Tier::paid($user) && ! $this->farmPays() && ! $this->open($request)) {
            $worker = WorkerContext::inWorkerContext();
            $to = $worker ? route('plans.ended') : route('plans.choose');
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'paywall' => true,
                    'message' => $worker ? 'This farm\'s plan has ended. Only the farm owner can open it again.' : 'Choose a plan to open your farm again. Everything you saved is kept.',
                    'url' => $to,
                    // The phone app's door says who can open it.
                    'data' => ['worker' => $worker],
                ], 402);
            }

            return redirect()->to($to);
        }

        return $next($request);
    }

    /**
     * The doors that stay open with no plan: the account itself, buying a plan, support, and the page's own
     * housekeeping calls. Everything else under the 'subscription' gate is the farm, and waits for a plan.
     */
    private const OPEN = [
        'account.*', 'checkout', 'checkout.*', 'purchase.*', 'plans.*', 'pageviews.seen', 'track', 'worker.switch',
        'support.*', 'notifications.count', 'notifications.seen', 'tutorial.dismiss', 'review.dismiss', 'admin.return',
    ];

    private function open(Request $request): bool
    {
        $name = (string) optional($request->route())->getName();

        return $name !== '' && \Illuminate\Support\Str::is(self::OPEN, $name);
    }

    /** Whether the farm a worker is standing in has a paid plan. */
    private function farmPays(): bool
    {
        return WorkerContext::inWorkerContext() && \App\Support\Tier::ofFarm() !== 'none';
    }
}
