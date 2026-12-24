<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A picture's shape, written on every public page's pictures that carry no size (2026-12-24, the owner's SEO action
 * plan: "pictures without a size" on the home page, 142 of 301, mostly the tools' icons). The page keeps the
 * picture's room while it loads, so nothing jumps.
 *
 * The shape goes in as a style, aspect-ratio W/H, not as width and height: a picture whose stylesheet sets only its
 * width (an icon set by its box, a photo at 100%) would be stretched by a height attribute, while a ratio equal to its
 * own changes nothing it shows. Only pictures on our own address are measured (from the file, never fetched); the
 * sizes are kept in one cache entry, read once a page.
 */
final class ImageSizes
{
    private const KEY = 'img-shapes:v1';

    private array $known;

    private bool $changed = false;

    private array $hosts;

    public function __construct(Request $request)
    {
        $this->known = (array) Cache::get(self::KEY, []);
        $this->hosts = array_unique(array_filter([strtolower($request->getHost()), strtolower((string) parse_url(url('/'), PHP_URL_HOST)), 'anee.io', 'www.anee.io']));
    }

    /** An <img>'s attributes, with its shape added when it has no size of its own. */
    public function fit(string $tag): string
    {
        $style = preg_match('#\bstyle\s*=\s*"([^"]*)"#i', $tag, $st) ? strtolower($st[1]) : '';
        if ((preg_match('#\bwidth\s*=#i', $tag) && preg_match('#\bheight\s*=#i', $tag))
            || str_contains($style, 'aspect-ratio') || (str_contains($style, 'width') && str_contains($style, 'height'))
            || ! preg_match('#\bsrc\s*=\s*"([^"]+)"#i', $tag, $s) || ! ($wh = $this->shape(html_entity_decode($s[1], ENT_QUOTES)))) {
            return $tag;
        }
        $ratio = 'aspect-ratio:' . $wh[0] . '/' . $wh[1];
        if ($st) {
            return str_replace($st[0], 'style="' . rtrim(trim($st[1]), ';') . ($st[1] !== '' ? ';' : '') . $ratio . '"', $tag);
        }

        return $tag . ' style="' . $ratio . '"';
    }

    /** Remember what was measured this page, for the next. */
    public function keep(): void
    {
        if ($this->changed) {
            try {
                Cache::put(self::KEY, array_slice($this->known, -2000, null, true), 86400 * 7);
            } catch (\Throwable) {
                // only a saving
            }
        }
    }

    /** [width, height] of a picture on our own address, or null. */
    private function shape(string $src): ?array
    {
        $u = parse_url($src);
        if ($u === false || isset($u['scheme']) && ! in_array(strtolower($u['scheme']), ['http', 'https'], true)) {
            return null;
        }
        if (isset($u['host']) && ! in_array(strtolower($u['host']), $this->hosts, true)) {
            return null;
        }
        $path = rawurldecode((string) ($u['path'] ?? ''));
        if ($path === '' || str_contains($path, '..') || ! preg_match('#\.(svg|png|jpe?g|webp|gif|avif)$#i', $path)) {
            return null;
        }
        if (array_key_exists($path, $this->known)) {
            return $this->known[$path] ?: null;
        }
        $file = public_path(ltrim($path, '/'));
        $wh = is_file($file) ? self::measure($file) : null;
        $this->known[$path] = $wh ?: 0;
        $this->changed = true;

        return $wh;
    }

    private static function measure(string $file): ?array
    {
        if (preg_match('#\.svg$#i', $file)) {
            $head = (string) @file_get_contents($file, false, null, 0, 4096);
            if (! preg_match('#<svg\b[^>]*>#is', $head, $svg)) {
                return null;
            }
            $num = fn (string $a) => preg_match('#\b' . $a . '\s*=\s*["\']\s*([\d.]+)\s*(px)?\s*["\']#i', $svg[0], $m) ? (float) $m[1] : 0.0;
            [$w, $h] = [$num('width'), $num('height')];
            if (($w <= 0 || $h <= 0) && preg_match('#\bviewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)#i', $svg[0], $vb)) {
                [$w, $h] = [(float) $vb[1], (float) $vb[2]];
            }

            return $w > 0 && $h > 0 ? self::small($w, $h) : null;
        }
        $size = @getimagesize($file);

        return $size && $size[0] > 0 && $size[1] > 0 ? [(int) $size[0], (int) $size[1]] : null;
    }

    /** An SVG's ratio in whole numbers (24/24, 1200/630), so the style stays short. */
    private static function small(float $w, float $h): array
    {
        if (floor($w) == $w && floor($h) == $h) {
            return [(int) $w, (int) $h];
        }

        return [(int) round($w * 100), (int) round($h * 100)];
    }
}
