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
 */
final class Offer
{
    public const COOKIE = 'anee_offer';

    /** How long the cookie keeps the finished clock, so a visitor who comes back sees the offer as ended. */
    private const KEEP_DAYS = 30;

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
        $kept = (int) $request->cookie(self::COOKIE, 0);
        if ($kept > 1_700_000_000) {
            return max($kept, self::graceEnd() ?? 0);
        }
        if (self::$fresh === null) {
            self::$fresh = self::deadlineFrom(time());
            // Queued, so every response of this request carries it (the middleware also adds it).
            cookie()->queue(cookie(self::COOKIE, (string) self::$fresh, self::KEEP_DAYS * 24 * 60));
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
