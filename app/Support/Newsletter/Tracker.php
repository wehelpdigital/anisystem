<?php

namespace App\Support\Newsletter;

use Illuminate\Support\Str;

/**
 * Opens and clicks of the funnel's emails (2026-12-03), counted by anee.io
 * itself: every funnel email carries its own token, a one pixel picture that
 * says it was opened, and its links rewritten through /nl/c/{token}/{n}, which
 * counts the click and sends the reader on. The unsubscribe and "open in the
 * browser" links are the token's own pages and are never rewritten.
 *
 * An open is a hint, not proof: some inboxes load every picture (Apple Mail's
 * privacy setting), some load none. Clicks are real.
 */
final class Tracker
{
    public static function token(): string
    {
        return Str::random(32);
    }

    /** Where the links point: the app's public address (https), anee.io otherwise. */
    public static function base(): string
    {
        $u = rtrim((string) config('app.url'), '/');

        return str_starts_with($u, 'https://') ? $u : 'https://anee.io';
    }

    public static function unsubUrl(string $token): string
    {
        return self::base() . '/nl/u/' . $token;
    }

    public static function webUrl(string $token): string
    {
        return self::base() . '/nl/v/' . $token;
    }

    /**
     * The email with its links counted and its pixel in.
     *
     * @return array{html: string, links: list<string>}
     */
    public static function wrap(string $html, string $token): array
    {
        $links = [];
        $own = [self::unsubUrl($token), self::webUrl($token)];
        $html = preg_replace_callback('~(<a\b[^>]*?\bhref=")(https?://[^"]+)(")~i', function ($m) use (&$links, $own, $token) {
            $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5);
            if (in_array($url, $own, true)) {
                return $m[0];
            }
            $n = array_search($url, $links, true);
            if ($n === false) {
                $links[] = $url;
                $n = count($links) - 1;
            }

            return $m[1] . e(self::base() . '/nl/c/' . $token . '/' . $n) . $m[3];
        }, $html) ?? $html;
        $pixel = '<img src="' . e(self::base() . '/nl/o/' . $token . '.gif') . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;opacity:0;">';
        $html = preg_match('~</body>~i', $html) ? preg_replace('~</body>~i', $pixel . '</body>', $html, 1) : $html . $pixel;

        return ['html' => (string) $html, 'links' => $links];
    }

    /** The 43 byte transparent GIF. */
    public static function gif(): string
    {
        return base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    }
}
