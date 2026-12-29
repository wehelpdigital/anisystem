<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The launch offer's clock (2026-12-15, the owner): every plan is sold at its offer price, PHP 195 for Binhi where
 * the regular price is PHP 500, until a clock that starts on the visitor's first visit runs out.
 *
 * "a cookie based timer that will end like the current time and date of the first visit + 3 hours and the remaining
 * minutes to make it 4 hours": a first visit at 10:20 ends at 14:00, three hours on and then up to the next whole
 * hour, so the clock always shows between three and four hours at the start.
 *
 * The clock is real: when it runs out the regular prices show and are what checkout charges (Plans::priceFor), so
 * "was PHP 500" is never a price nobody pays. A member keeps the price they first paid for a plan on every renewal
 * of that plan. The cookie is encrypted with the rest (EncryptCookies), so its time cannot be edited by hand.
 *
 * One day of the regular price, then the offer again (2026-12-23, the owner: "make the expiration of the cookie for the
 * pricing just one day ... if you did not purchase, and it went back to 500 pricing, after 1 day, it goes back and
 * show again the discount, and so on"): the cookie lasts until a day after its clock ran out, and a visitor who comes
 * back after that day (with the cookie or without it) gets a fresh clock, as on a first visit.
 */
final class Offer
{
    public const COOKIE = 'anee_offer';

    /** How long the regular price shows after the clock ran out, before a fresh clock starts. */
    public const REST_SECONDS = 86400;

    /** The deadline set for this request, when the cookie had none. */
    private static ?int $fresh = null;

    /** The end of the signed in member's free week, read once a request (false: not read yet). */
    private static int|false|null $grace = false;

    /**
     * When this visitor's offer ends (a unix time), starting the clock on the first visit. A member on the free week
     * that ended the free plan (database/migrations/2026_12_15_210000_the_free_plan_ends) keeps the offer until that
     * week is over, so the farmers who were here first never meet a regular price before their free week ends.
     */
    public static function endsAt(?Request $request = null): int
    {
        $request ??= request();
        // The phone app carries no cookies: its member's clock is kept here, under the same rules (fresh a day after it ran out).
        if (Mobile\Mobile::on($request) && ($id = (int) \Illuminate\Support\Facades\Auth::id())) {
            $kept = (int) \Illuminate\Support\Facades\Cache::get('offer.app.' . $id, 0);
            if ($kept === 0 || time() >= $kept + self::REST_SECONDS) {
                $kept = self::deadlineFrom(time());
                \Illuminate\Support\Facades\Cache::put('offer.app.' . $id, $kept, $kept + self::REST_SECONDS - time());
            }

            return max($kept, self::graceEnd() ?? 0);
        }
        // The app before anyone signed in: the clock of this phone.
        if ($key = Mobile\MobileSignup::clockKey($request)) {
            $kept = (int) \Illuminate\Support\Facades\Cache::get($key, 0);
            if ($kept === 0 || time() >= $kept + self::REST_SECONDS) {
                $kept = self::deadlineFrom(time());
                \Illuminate\Support\Facades\Cache::put($key, $kept, $kept + self::REST_SECONDS - time());
            }

            return $kept;
        }
        $kept = (int) $request->cookie(self::COOKIE, 0);
        // a cookie from before 2026-12-23 lived 30 days: its clock counts only until a day after it ran out
        if ($kept > 1_700_000_000 && time() < $kept + self::REST_SECONDS) {
            return max($kept, self::graceEnd() ?? 0);
        }
        if (self::$fresh === null) {
            self::$fresh = self::deadlineFrom(time());
            // Queued, so every response of this request carries it (AddQueuedCookiesToResponse).
            cookie()->queue(cookie(self::COOKIE, (string) self::$fresh, self::minutes(self::$fresh, time())));
        }

        return max(self::$fresh, self::graceEnd() ?? 0);
    }

    /** When the signed in member's free week ends, or null. */
    private static function graceEnd(): ?int
    {
        if (self::$grace === false) {
            self::$grace = null;
            try {
                $sub = \Illuminate\Support\Facades\Auth::user()?->activeSubscription();
                if ($sub && str_starts_with((string) $sub->planKey, 'grace-') && $sub->expiresAt) {
                    self::$grace = $sub->expiresAt->getTimestamp();
                }
            } catch (\Throwable $e) {
                self::$grace = null;
            }
        }

        return self::$grace;
    }

    /** The cookie's life in minutes: until a day after the clock runs out. */
    public static function minutes(int $deadline, int $now): int
    {
        return (int) ceil(max(0, $deadline + self::REST_SECONDS - $now) / 60);
    }

    /** Forget the clock made in this request (a test, or a long-running worker between visitors). */
    public static function forget(): void
    {
        self::$fresh = null;
        self::$grace = false;
    }

    /** Three hours on, then up to the next whole hour. */
    public static function deadlineFrom(int $start): int
    {
        $t = $start + 3 * 3600;

        return $t % 3600 === 0 ? $t : $t - ($t % 3600) + 3600;
    }

    /** Whether the offer prices hold for this visitor right now. */
    public static function active(?Request $request = null): bool
    {
        return time() < self::endsAt($request);
    }

    /** Seconds left on the clock (0 once it has run out). */
    public static function left(?Request $request = null): int
    {
        return max(0, self::endsAt($request) - time());
    }
}
