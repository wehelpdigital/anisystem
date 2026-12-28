<?php

namespace App\Http\Middleware;

use App\Support\Mobile\Mobile;
use App\Support\Mobile\MobileToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * The phone app comes through the same doors as the website, with a token in place of the cookie.
 *
 * It runs before the web group: the member is known, and the session lives in memory for this one request (no row per
 * call, and no fight with the browser over the account's single session). Every gate behind it (plan, confirmed email,
 * worker rights, hidden days, the diary) then runs exactly as it does for the website. MobileFarm adds the chosen farm
 * once the session has started.
 */
class MobileSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token || ! $request->headers->has('X-Anee-App')) {
            return $next($request);
        }
        $found = MobileToken::read($token);
        if (! $found) {
            return response()->json(['success' => false, 'signedOut' => true, 'message' => 'Please log in again.'], 401);
        }
        [$user, $made] = $found;
        config(['session.driver' => 'array']);
        $request->headers->set('Accept', 'application/json');
        $request->attributes->set(Mobile::FLAG, $user);
        // Here, not in the web group: the router runs the auth check ahead of the group's own additions.
        Auth::guard('web')->setUser($user);

        // A save names itself (X-Anee-Once), so one whose answer was lost on the way can be sent again and is not done twice.
        $once = $request->isMethodSafe() ? '' : (string) $request->headers->get('X-Anee-Once', '');
        $key = $once === '' ? null : 'mobile.once.' . sha1($user->id . '|' . $once);
        if ($key && ($said = Cache::get($key))) {
            return response()->json($said);
        }
        if ($key && ! Cache::add($key . '.now', 1, 180)) {
            return response()->json(['success' => false, 'message' => 'This is still being saved.'], 503);
        }

        try {
            $response = $next($request);
            if ($key && $response instanceof JsonResponse && $response->isSuccessful()) {
                Cache::put($key, $response->getData(true), now()->addDays(3));
            }
        } finally {
            if ($key) {
                Cache::forget($key . '.now');
            }
        }
        // A day old: a fresh one goes back, so a phone in use never signs itself out.
        if ($made < now()->subDay()->getTimestamp() && $response->getStatusCode() < 400) {
            $response->headers->set('X-Anee-Token', MobileToken::make($user));
        }

        return $response;
    }
}
