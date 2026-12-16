<?php

namespace App\Http\Middleware;

use App\Support\MetaAds;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * An ad click keeps its id (2026-12-16, App\Support\MetaAds). A Facebook or Instagram ad opens the site with ?fbclid=...;
 * Meta's Pixel would turn it into the _fbc cookie, but the Pixel loads a moment after the page and an ad blocker may stop
 * it, and the next click leaves the address behind. So the server writes _fbc itself, in Meta's own format, the first
 * time it sees the click. The purchase reported later carries it, and Meta credits the ad.
 *
 * Global (outside the web group), so the cookie goes out plain, the way the Pixel writes and reads it; it is also on
 * the encryptCookies exceptions. Only when a Pixel is set, only on the live site.
 */
class KeepMetaClick
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $click = $request->query('fbclid');
        if (! $request->isMethod('GET') || ! is_string($click) || ! MetaAds::clickId($click)) {
            return $response;
        }
        try {
            if (! MetaAds::liveHost($request) || MetaAds::pixel() === '') {
                return $response;
            }
            // The same click already kept (a reload): leave its first time alone.
            if (str_ends_with(MetaAds::rawCookie($request, '_fbc'), '.' . $click)) {
                return $response;
            }
            $value = 'fb.1.' . (int) floor(microtime(true) * 1000) . '.' . $click;
            $response->headers->setCookie(Cookie::create('_fbc', $value, time() + 90 * 86400, '/', null, $request->isSecure(), false, true, Cookie::SAMESITE_LAX));
        } catch (\Throwable) {
            // Never a page lost to the ads' bookkeeping.
        }

        return $response;
    }
}
