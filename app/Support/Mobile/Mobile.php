<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;

/** Whether this request is the phone app's, set by the MobileSignIn middleware once the token is proven. */
final class Mobile
{
    public const FLAG = 'mobile.user';

    public static function on(?Request $request = null): bool
    {
        return (bool) ($request ?? request())->attributes->get(self::FLAG);
    }

    /** Under what a save that named itself (X-Anee-Once) is remembered; null when it did not. */
    public static function onceKey($user, string $once): ?string
    {
        return $once === '' ? null : 'mobile.once.' . sha1($user->id . '|' . $once);
    }

    /** The answer to a named save, given again if the same save comes back because its answer was lost on the way. */
    public static function remember(string $key, \Illuminate\Http\JsonResponse $said): void
    {
        \Illuminate\Support\Facades\Cache::put($key, $said->getData(true), now()->addDays(3));
    }

    /** For an answer that is sent and then ends the request, so the sign in never sees it go by (AiController::ask). */
    public static function sentEarly(Request $request, \Illuminate\Http\JsonResponse $said): void
    {
        if (self::on($request) && ($key = self::onceKey(\Illuminate\Support\Facades\Auth::user(), (string) $request->headers->get('X-Anee-Once', '')))) {
            self::remember($key, $said);
            \Illuminate\Support\Facades\Cache::forget($key . '.now');
        }
    }
}
