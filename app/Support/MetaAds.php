<?php

namespace App\Support;

use App\Models\AsOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Meta (Facebook and Instagram ads) learns who bought (2026-12-16, the owner: "for the purchase process can you make
 * sure it is connected to Meta so that when I launch an ad in Meta, Meta knows who purchased so for learning of the ad").
 *
 * Two halves, one dataset (the Pixel id the owner sets in the mother app, AniSystem > Landing page > tracking):
 *
 * - The browser Pixel (partials.meta-pixel) on the public pages: a PageView everywhere, so Meta sees the visit an ad
 *   brought, and its _fbp / _fbc cookies tie that browser to the ad click. Live hosts only, never on a token address
 *   (SiteAnalytics::SHUT), never for staff. Behind the login only on the one page after a signup step.
 * - The Conversions API from the server (send()): the steps of the sale happen behind the login or later, and a
 *   purchase is approved by the team from another browser, so the server tells Meta:
 *     Lead                  the account form was sent                        signedUp()
 *     CompleteRegistration  the account is finished (paid and proven)        registered()
 *     InitiateCheckout      an order was opened                              orderOpened()
 *     AddPaymentInfo        the receipt or payment was sent                  orderPaid()
 *     Purchase              the payment was approved: plan or credits on     purchased()
 *   Each carries the buyer, hashed the way Meta asks (email, phone, name, place, our id) and the browser they used
 *   (IP, user agent, _fbp, _fbc), kept on the order (as_orders.metaClient) when the order is opened, because the
 *   approval comes later from someone else's browser. The browser's own Lead and CompleteRegistration carry the same
 *   event ids, so Meta counts each once.
 *
 * The server half does nothing until META_CAPI_TOKEN is set (the live server only; Events Manager > the dataset >
 * Settings > Conversions API > Generate access token). META_TEST_EVENT_CODE sends everything to Test events instead.
 * No team or test account is ever reported: their clicks would teach the ads the wrong people.
 */
final class MetaAds
{
    /** The dataset (Pixel) id: META_PIXEL_ID when a server sets one, else the mother's Landing page settings, or ''. */
    public static function pixel(): string
    {
        $env = (string) config('services.meta.pixel');
        if (preg_match('/^\d{5,20}$/', $env)) {
            return $env;
        }

        return rescue(fn () => AdTags::ids()['metaPixel'], '', false);
    }

    /** The Conversions API can speak: a Pixel and a token. */
    public static function serverOn(): bool
    {
        return self::pixel() !== '' && filled(config('services.meta.capi_token'));
    }

    /** This request is on the live site (never local, never a test server). */
    public static function liveHost(Request $request): bool
    {
        return in_array($request->getHost(), (array) config('services.analytics.hosts'), true);
    }

    /**
     * The browser Pixel belongs on this page. $inApp: a page behind the login that asks anyway, the one page after a
     * signup step (the layout only asks there). Never throws: layouts call it.
     */
    public static function browserOn(bool $inApp = false): bool
    {
        try {
            $request = request();

            return self::pixel() !== '' && self::liveHost($request) && ! SiteAnalytics::internal()
                && ($inApp || ! $request->is(...SiteAnalytics::SHUT));
        } catch (\Throwable) {
            return false;
        }
    }

    /** The browser events this page owes the ads, [name, eventId], from the signup steps' one page flashes. */
    public static function flashEvents(): array
    {
        $id = (int) (auth()->id() ?? 0);
        if ($id === 0) {
            return [];
        }
        $out = [];
        if (session('signup.fresh')) {
            $out[] = ['Lead', 'lead.' . $id];
        }
        if (session('signup.done')) {
            $out[] = ['CompleteRegistration', 'reg.' . $id];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // The moments
    // ------------------------------------------------------------------

    /** The account form was sent (email) or Google made the account. */
    public static function signedUp(User $user, Request $request): void
    {
        self::send('Lead', 'lead.' . $user->id, $user, self::visitor($request), []);
    }

    /** The account is finished: paid and its email proven (or Google vouched for it). */
    public static function registered(User $user, Request $request): void
    {
        self::send('CompleteRegistration', 'reg.' . $user->id, $user, self::visitor($request), ['status' => 'complete']);
    }

    /** An order was opened in the buyer's browser: that browser is kept on it, for the purchase that comes later. */
    public static function orderOpened(AsOrder $order, Request $request): void
    {
        if (! $order->wasRecentlyCreated) {
            return;
        }
        $client = self::keep($order, $request);
        self::send('InitiateCheckout', 'checkout.' . $order->orderNumber, self::buyer($order), $client, self::orderData($order));
    }

    /** The receipt (or PayPal) was sent: the buyer's browser again, the newest look at it. */
    public static function orderPaid(AsOrder $order, Request $request): void
    {
        $client = self::keep($order, $request);
        self::send('AddPaymentInfo', 'payinfo.' . $order->orderNumber, self::buyer($order), $client, self::orderData($order));
    }

    /** The payment was approved, by Anee, PayPal or the team: told with the BUYER's browser, never the approver's. */
    public static function purchased(AsOrder $order): void
    {
        $client = json_decode((string) $order->metaClient, true);
        self::send('Purchase', 'order.' . $order->orderNumber, self::buyer($order), is_array($client) ? $client : [],
            self::orderData($order) + ['order_id' => (string) $order->orderNumber]);
    }

    // ------------------------------------------------------------------
    // The parts
    // ------------------------------------------------------------------

    /**
     * The browser in Meta's terms: its _fbp and _fbc cookies (read off the raw header, as the cookie middleware empties
     * cookies it did not seal), a click id in this very address, its IP and user agent, and the page.
     */
    public static function visitor(Request $request): array
    {
        $fbp = self::rawCookie($request, '_fbp');
        $fbc = self::rawCookie($request, '_fbc');
        $click = $request->query('fbclid');
        if ($fbc === '' && is_string($click) && self::clickId($click)) {
            $fbc = 'fb.1.' . (int) floor(microtime(true) * 1000) . '.' . $click;
        }
        // An order is opened by a call from the checkout page: that page is the one the event happened on.
        $page = (string) $request->headers->get('referer');
        if (! str_starts_with($page, $request->getSchemeAndHttpHost() . '/')) {
            $page = $request->fullUrl();
        }

        return array_filter([
            'fbp' => preg_match('/^fb\.\d\.\d+\.\d+$/', $fbp) ? $fbp : '',
            'fbc' => preg_match('/^fb\.\d\.\d+\.[A-Za-z0-9_\-.]+$/', $fbc) ? substr($fbc, 0, 600) : '',
            'ip' => (string) $request->ip(),
            'ua' => mb_substr((string) $request->userAgent(), 0, 500),
            'url' => mb_substr(preg_replace('/([?&])email=[^&]*/', '$1', $page), 0, 800),
        ], fn ($v) => $v !== '');
    }

    /** A Facebook click id as it comes in an ad's address. */
    public static function clickId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_\-.]{10,500}$/', $id);
    }

    public static function rawCookie(Request $request, string $name): string
    {
        foreach (explode(';', (string) $request->headers->get('cookie')) as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($k === $name) {
                return urldecode($v);
            }
        }

        return '';
    }

    /** Keep this browser on the order (merged over what was kept, so a cookie seen once is not lost). */
    private static function keep(AsOrder $order, Request $request): array
    {
        $client = self::visitor($request);
        $had = json_decode((string) $order->metaClient, true);
        $client = $client + (is_array($had) ? $had : []);
        rescue(fn () => $order->forceFill(['metaClient' => json_encode($client, JSON_UNESCAPED_SLASHES)])->saveQuietly(), null, false);

        return $client;
    }

    private static function buyer(AsOrder $order): ?User
    {
        return rescue(fn () => User::find($order->userId), null, false);
    }

    /** What was bought, in Meta's words. The total is what SalesLedger and Google Analytics count, so all three agree. */
    private static function orderData(AsOrder $order): array
    {
        $id = (string) ($order->itemKey ?: $order->kind);

        return [
            'value' => round((float) $order->total, 2),
            'currency' => strtoupper((string) ($order->currency ?: 'PHP')),
            'content_type' => 'product',
            'content_ids' => [$id],
            'content_name' => $order->shownName(),
            'content_category' => (string) $order->kind,
            'contents' => [['id' => $id, 'quantity' => 1, 'item_price' => round((float) $order->total, 2)]],
            'num_items' => 1,
        ];
    }

    /** Our team and our test accounts: never taught to the ads. */
    public static function isTeam(User $user): bool
    {
        return $user->isSuperAdmin()
            || (bool) preg_match('/@(anisystem\.test|anee-probe\.example)$|@example\.|@anee\.io$/i', (string) $user->email);
    }

    /** The buyer, normalized and hashed the way Meta's Conversions API asks (SHA-256 of the cleaned value). */
    public static function userData(User $user, array $client): array
    {
        $h = fn (?string $v) => ($v = trim((string) $v)) !== '' ? [hash('sha256', $v)] : null;
        $word = fn ($v) => mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $v));
        // Names: lowercase letters, no punctuation (Dela Cruz stays two words).
        $name = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\s]+/u', '', (string) $v))));
        $country = strtolower(trim((string) $user->country));

        return array_filter([
            'em' => $h(mb_strtolower(trim((string) $user->email))),
            'ph' => $h(self::phone((string) $user->phone, $country)),
            'fn' => $h($name($user->firstName)),
            'ln' => $h($name($user->lastName)),
            'ct' => $h($word($user->city)),
            'st' => $h($word($user->province)),
            'country' => $h(preg_match('/^[a-z]{2}$/', $country) ? $country : ''),
            'external_id' => $h((string) $user->id),
            'client_ip_address' => $client['ip'] ?? null,
            'client_user_agent' => $client['ua'] ?? null,
            'fbp' => $client['fbp'] ?? null,
            'fbc' => $client['fbc'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Digits with the country code, no plus: 09171234567 in the Philippines is 639171234567. */
    public static function phone(string $raw, string $country): string
    {
        $d = preg_replace('/\D/', '', $raw);
        if ($d === '' || strlen($d) < 7) {
            return '';
        }
        if ($country === 'ph' || $country === '') {
            if (strlen($d) === 11 && str_starts_with($d, '09')) {
                return '63' . substr($d, 1);
            }
            if (strlen($d) === 10 && str_starts_with($d, '9')) {
                return '63' . $d;
            }
        }
        if ($country === 'us' && strlen($d) === 10) {
            return '1' . $d;
        }

        return ltrim($d, '0');
    }

    /** The event as Meta reads it. */
    public static function event(string $name, string $eventId, User $user, array $client, array $custom): array
    {
        $web = ! empty($client['ua']);

        return array_filter([
            'event_name' => $name,
            'event_time' => time(),
            'event_id' => $eventId,
            // A website event must carry the browser; an old order opened before this was kept has none.
            'action_source' => $web ? 'website' : 'system_generated',
            'event_source_url' => $web ? ($client['url'] ?? url('/')) : null,
            'user_data' => self::userData($user, $client),
            'custom_data' => $custom ?: null,
        ], fn ($v) => $v !== null);
    }

    /** One event to the Conversions API, after the answer has gone, and never a failure of its own. */
    public static function send(string $name, string $eventId, ?User $user, array $client, array $custom): void
    {
        if (! $user || ! self::serverOn() || self::isTeam($user)) {
            return;
        }
        $event = self::event($name, $eventId, $user, $client, $custom);
        $url = 'https://graph.facebook.com/' . config('services.meta.graph', 'v26.0') . '/' . self::pixel() . '/events';
        $body = array_filter([
            'data' => json_encode([$event], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'access_token' => (string) config('services.meta.capi_token'),
            'test_event_code' => (string) config('services.meta.test_code'),
        ], fn ($v) => $v !== '');
        app()->terminating(fn () => rescue(function () use ($url, $body, $name) {
            $r = Http::asForm()->timeout(4)->post($url, $body);
            if (! $r->successful()) {
                logger()->warning('Meta Conversions API refused ' . $name . ': ' . mb_substr($r->body(), 0, 400));
            }
        }, null, false));
    }
}
