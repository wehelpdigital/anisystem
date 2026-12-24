<?php

namespace App\Support;

use App\Models\AsSiteSetting;

/**
 * The analytics ids and the search engines' ownership codes on the public site, set in the mother app (2026-12-24,
 * the owner: "the setting should be in the seo manager settings in the mother app for the analytics and others like
 * search console"). The mother's SEO Manager > Settings > Analytics and search verification writes them under
 * `site.tags`:
 *
 *   {"analytics": true, "container": "GTM-...", "measurement": "G-...",
 *    "verify": {"google": "code, code", "bing": "...", "yandex": "...", "pinterest": "...", "facebook": "...",
 *               "other": "<meta name=... content=...> lines"}}
 *
 * Until the mother saves it once, the code's own values hold (config services.analytics, and the Facebook code
 * below), so nothing changes on the day this arrives. Once saved, the saved values rule, blanks included: a cleared box
 * means none. Anything without the provider's shape is left out here too.
 *
 * The Meta Pixel and the Google Ads ids stay under `landing.tracking` (AdTags); the mother edits them in the same card.
 * Secrets (the Measurement Protocol secret, Meta's token) stay in this server's environment, never on the shelf.
 */
final class SiteTags
{
    public const KEY = 'site.tags';

    /** box => the meta name the search engine reads */
    public const VERIFY = [
        'google' => 'google-site-verification',
        'bing' => 'msvalidate.01',
        'yandex' => 'yandex-verification',
        'pinterest' => 'p:domain_verify',
        'facebook' => 'facebook-domain-verification',
    ];

    /** The Facebook domain verification the code carried before the mother held it. */
    public const FACEBOOK = 'x56ropjnzahu3j2kt9usfjx9s9l3vu';

    /** @var array{0: ?array}|null what stored() found, kept for the request (no Octane here, so a static is one request) */
    private static ?array $memo = null;

    /**
     * What the mother saved, or null when it never has. Never throws, and asks the database once: the error pages ask
     * too, maybe because the database is gone, and a failed read must not be tried again for every id on the page.
     */
    public static function stored(): ?array
    {
        if (self::$memo === null) {
            $s = json_decode((string) rescue(fn () => AsSiteSetting::get(self::KEY, ''), '', false), true);
            self::$memo = [is_array($s) ? $s : null];
        }

        return self::$memo[0];
    }

    /** Read the shelf again (tests, and a long script that saved in between). */
    public static function forget(): void
    {
        self::$memo = null;
    }

    /**
     * For the error pages (partials.site-analytics with $bare), before anything asks: they may be drawing because the
     * database is gone, and a new connection to a dead server can hang for a minute. So the shelf is read only through
     * a connection this request already opened, straight on it (no reconnect, no retry). Without one, the code's own
     * values hold, as the error pages had before the mother kept these.
     */
    public static function onlyIfConnected(): void
    {
        if (self::$memo !== null) {
            return;
        }
        self::$memo = [null];
        try {
            $pdo = \Illuminate\Support\Facades\DB::connection()->getRawPdo();
            if ($pdo instanceof \PDO) {
                $q = $pdo->prepare('select `value` from `as_site_settings` where `key` = ? limit 1');
                $q->execute([self::KEY]);
                $s = json_decode((string) $q->fetchColumn(), true);
                self::$memo = [is_array($s) ? $s : null];
            }
        } catch (\Throwable) {
            // the code's own values
        }
    }

    /** The mother's switch: off, no tag loads and nothing is told to Google Analytics from the server either. */
    public static function analyticsOn(): bool
    {
        $s = self::stored();

        return $s === null || ! array_key_exists('analytics', $s) || filter_var($s['analytics'], FILTER_VALIDATE_BOOLEAN);
    }

    /** The Google tag container (GTM-... or GT-...), or ''. */
    public static function container(): string
    {
        $s = self::stored();
        $v = strtoupper(trim($s === null ? (string) config('services.analytics.container') : (string) ($s['container'] ?? '')));

        return preg_match('/^(GTM|GT)-[A-Z0-9]{4,12}$/', $v) ? $v : '';
    }

    /** The GA4 measurement id (G-...), or ''. The server's events go to it, and its cookie is named after it. */
    public static function measurement(): string
    {
        $s = self::stored();
        $v = strtoupper(trim($s === null ? (string) config('services.analytics.measurement') : (string) ($s['measurement'] ?? '')));

        return preg_match('/^G-[A-Z0-9]{4,20}$/', $v) ? $v : '';
    }

    /**
     * The ownership tags for the <head>, each [attribute, its value, content].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function verification(): array
    {
        $s = self::stored();
        if ($s === null) {
            return [['name', self::VERIFY['facebook'], self::FACEBOOK]];
        }
        $v = is_array($s['verify'] ?? null) ? $s['verify'] : [];
        $out = [];
        foreach (self::VERIFY as $box => $name) {
            foreach (self::codes((string) ($v[$box] ?? '')) as $code) {
                $out[$name . '|' . $code] = ['name', $name, $code];
            }
        }
        foreach (self::otherTags((string) ($v['other'] ?? '')) as $tag) {
            $out[implode('|', $tag)] = $tag;
        }

        return array_values($out);
    }

    /** Codes from a box that holds one code, several (commas or spaces), or pasted <meta> tags. */
    public static function codes(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        if (stripos($raw, '<meta') !== false) {
            preg_match_all('~\bcontent\s*=\s*(["\'])(.*?)\1~is', $raw, $m);
            $parts = $m[2];
        } else {
            $parts = preg_split('~[\s,;]+~', $raw);
        }
        $out = [];
        foreach ($parts as $p) {
            $p = trim(html_entity_decode((string) $p, ENT_QUOTES));
            if (preg_match('~^[A-Za-z0-9_\-+/=.:]{4,200}$~', $p)) {
                $out[$p] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Names an "other" tag may never carry: they change how the page is indexed, shown or shared (a pasted
     * robots noindex would take the whole site out of Google). The pages set these themselves. The mother refuses
     * them too.
     */
    public const NOT_OTHER = '~^(robots|[a-z]*bot|slurp|viewport|referrer|description|keywords|author|title|theme-color|color-scheme|format-detection|csrf-token|og:.*|twitter:.*|fb:.*|article:.*)$~i';

    /**
     * Other pasted <meta> tags: only name or property and content are kept, and drawn escaped.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function otherTags(string $raw): array
    {
        if (! preg_match_all('~<meta\b[^>]*>~i', $raw, $tags)) {
            return [];
        }
        $out = [];
        foreach ($tags[0] as $tag) {
            preg_match_all('~\b(name|property|content)\s*=\s*(["\'])(.*?)\2~is', $tag, $m, PREG_SET_ORDER);
            $a = [];
            foreach ($m as $x) {
                $a[strtolower($x[1])] = trim(html_entity_decode($x[3], ENT_QUOTES));
            }
            $attr = isset($a['name']) ? 'name' : (isset($a['property']) ? 'property' : null);
            if ($attr === null || ! preg_match('~^[A-Za-z0-9_.:\-]{1,60}$~', $a[$attr]) || preg_match(self::NOT_OTHER, $a[$attr])
                || ($a['content'] ?? '') === '' || strlen($a['content']) > 300) {
                continue;
            }
            $out[] = [$attr, $a[$attr], $a['content']];
        }

        return $out;
    }
}
