<?php

namespace App\Http\Controllers;

use App\Support\Newsletter\Funnel;
use App\Support\Newsletter\Onboard;
use App\Support\Newsletter\Tracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The funnel email's own doors (2026-12-03): the open pixel, the counted
 * links, the unsubscribe page (and the inbox's one click unsubscribe), and
 * the email in the browser. Each answers to the email's token only.
 *
 * The old list's onboarding emails (Onboard, 2026-12-14) use the same doors:
 * a token the funnel does not know is looked up there.
 */
class NlTrackController extends Controller
{
    public function open(string $token)
    {
        try {
            if (! Onboard::owns($token)) {
                Funnel::opened($token);
            } else {
                Onboard::opened($token);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response(Tracker::gif(), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0', 'Pragma' => 'no-cache']);
    }

    public function click(Request $request, string $token, int $n)
    {
        $url = null;
        try {
            $url = Funnel::clicked($token, $n, (string) $request->userAgent()) ?? Onboard::clicked($token, $n, (string) $request->userAgent());
        } catch (\Throwable $e) {
            report($e);
        }
        if (! $url) {
            return redirect()->away('https://anee.io');
        }
        // The news card opens the article inside the app: someone not logged in logs in first and then
        // lands on that article, not the dashboard (LoginController reads nl.return).
        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $ours = $host === strtolower((string) parse_url(Tracker::base(), PHP_URL_HOST)) || $host === 'anee.io' || $host === 'www.anee.io';
        if ($ours && str_starts_with($path, '/app/community/blog') && ! Auth::check()) {
            $request->session()->put('nl.return', $path);
        }

        return redirect()->away($url);
    }

    public function unsubscribePage(string $token)
    {
        $cold = false;
        try {
            $cold = Onboard::owns($token);
        } catch (\Throwable $e) {
            report($e);
        }

        return view('newsletter.unsubscribe', ['token' => $token, 'done' => null, 'cold' => $cold]);
    }

    /** The button on the page, and the inbox's own one click (List-Unsubscribe-Post). */
    public function unsubscribe(Request $request, string $token)
    {
        $r = null;
        try {
            $r = Funnel::unsubscribe($token) ?? Onboard::unsubscribe($token);
        } catch (\Throwable $e) {
            report($e);
        }
        if ($request->expectsJson() || $request->input('List-Unsubscribe') === 'One-Click') {
            return response()->json(['ok' => (bool) $r]);
        }

        return view('newsletter.unsubscribe', ['token' => $token, 'done' => $r ?: false, 'cold' => (bool) ($r['cold'] ?? false)]);
    }

    public function web(string $token)
    {
        $html = null;
        try {
            $html = Funnel::webView($token) ?? Onboard::webView($token);
        } catch (\Throwable $e) {
            report($e);
        }
        abort_unless($html, 404);

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
