<?php

namespace App\Http\Middleware;

use App\Support\EmailConfirm;
use App\Support\SignupFlow;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A signed in account that is not finished goes no further than its next step.
 *
 * Two kinds: a signup still 'pending' (2026-12-15, the owner: the payment first, then the email, "so that user pays
 * first before registration"), which reaches the checkout, the plans and the code page; and an older active account
 * whose email was never confirmed (App\Support\EmailConfirm::needed, 2026-11-19, the owner: "they should be verified
 * first"), which reaches the code page. Every other page of the app sends them to that step; the public site stays
 * open. An admin looking through a client's eyes (impersonation) is never stopped.
 */
class EnsureEmailConfirmed
{
    /** The way out, and the code page with its buttons and the old emailed link. */
    private const OPEN = ['logout', 'admin.return', 'verify.*'];

    /** What a pending signup may also reach: paying, choosing the plan, and the app page's own housekeeping calls. */
    private const PAYING = [
        'checkout', 'checkout.*', 'plans.choose', 'pageviews.seen', 'track',
        'notifications.count', 'notifications.seen', 'tutorial.dismiss', 'review.dismiss',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || ! $request->hasSession() || $request->session()->has('admin_impersonator')) {
            return $next($request);
        }
        $pending = $user->status === 'pending';
        if (! $pending && ! EmailConfirm::needed($user)) {
            return $next($request);
        }
        $door = (string) optional($request->route())->getName();
        if (($door !== '' && Str::is(self::OPEN, $door)) || ($pending && $door !== '' && Str::is(self::PAYING, $door))
            || ! $this->membersOnly($request)) {
            return $next($request);
        }

        $to = SignupFlow::next($user, $request);
        $say = $pending && $to !== route('verify.notice')
            ? 'Your registration is not complete yet. Pay for your plan, then verify your account.'
            : 'Please confirm your email first. Type the 3 digit code we send to your inbox.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $say, 'needConfirm' => true, 'url' => $to],
                // The app reads a 401 as "log in again"; 428 is "finish this first".
                \App\Support\Mobile\Mobile::on($request) ? 428 : 401);
        }

        return redirect()->to($to)->with('error', $say);
    }

    /** Whether the page is the app's (behind the login), not the public site's. */
    private function membersOnly(Request $request): bool
    {
        $route = $request->route();
        if (! $route) {
            return false;
        }
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:'))) {
                return true;
            }
        }

        return false;
    }
}
