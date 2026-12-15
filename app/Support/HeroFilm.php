<?php

namespace App\Support;

/**
 * The film at the top of the homepage (2026-12-06, the owner: "on top instead of the phone feature animated part, put
 * this video ... make sure it looks good even on mobile", then "make sure the video has SEO tags in it and highly
 * crawlable"): "anee.io, Every Tool for Your Farm". Since 2026-12-07 the 3 minute cut (the owner: "make it really short by
 * not describing all the features one by one ... let's make the video just 3 minutes"), film L07; the 14:40 cut (L06)
 * stays in the films folder.
 *
 * The files live in public/videos/site/ under one name: .mp4 (720x1280, faststart), .webp (the page's poster), .jpg and
 * -16x9.jpg (the thumbnails search engines take), .vtt (the captions). Its chapters and every spoken line come from the
 * film's own timeline (database/films/every-tool-for-your-farm.json), so the captions, the VideoObject with its
 * transcript and key moments, the video sitemap and llms.txt all say exactly what the film says. The transcript is not
 * shown on the page (2026-12-06, the owner): it is the video's own data, never text hidden with CSS.
 */
final class HeroFilm
{
    private const DATA = 'films/every-tool-for-your-farm.json';

    private const DIR = 'videos/site/';

    private static ?array $data = null;

    public static function data(): array
    {
        if (self::$data === null) {
            $raw = @file_get_contents(database_path(self::DATA));
            self::$data = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        }

        return self::$data;
    }

    /**
     * Whether the homepage shows the film (2026-12-15, the owner: "for the video on the homepage hero, just make it a
     * slider for now of the features and its benefits"). Off: the hero shows the tools in slides, and the film's
     * VideoObject, og:video, video sitemap entry and llms lines go with it, since a film that is not on the page must
     * not be offered as being there. Turn it back on to bring the film back.
     */
    public const ON_HOME = false;

    /** The film is on the homepage: switched on and its file is there. */
    public static function shown(): bool
    {
        return self::ON_HOME && self::ready();
    }

    public static function ready(): bool
    {
        $d = self::data();

        return ! empty($d['key']) && is_file(public_path(self::DIR . $d['key'] . '.mp4'));
    }

    public static function name(): string
    {
        return (string) (self::data()['name'] ?? 'anee.io, Every Tool for Your Farm');
    }

    /** What the film shows, said the way the site says it: the tools first, then the safety, then the price line. */
    public static function description(): string
    {
        return 'Every tool in anee.io, the smart farm app for Filipino farmers, in one film. Plan the season with the When to '
            . 'Plant Analysis, the Variety Ranking Analysis, the NPK Plus Calculator and the Market Price Forecast. Watch the '
            . 'crop with Satellite Analysis, Satellite Weather and the pest, disease and weed finders. Run every task on the '
            . 'Cropping Schedule, sell right with the Benta o Bilad and Harvest Share calculators, and ask Anee, your smart '
            . 'farm technician, anything about your own lot. Grow a bigger harvest and keep it safe from pests, drought, '
            . 'floods, typhoons and lodging. ' . Plans::line();
    }

    /** A file's public address, with its own version so a new cut is never served from an old cache. */
    private static function file(string $suffix, bool $versioned = true): string
    {
        $path = self::DIR . (self::data()['key'] ?? 'anee-io-every-tool-for-your-farm') . $suffix;
        $url = asset($path);

        return $versioned ? $url . '?v=' . (@filemtime(public_path($path)) ?: 1) : $url;
    }

    public static function src(): string { return self::file('.mp4'); }

    public static function poster(): string { return self::file('.webp'); }

    public static function captions(): string { return self::file('.vtt'); }

    /** The address search engines keep: no query string, so it stays the same from one cut to the next. */
    public static function contentUrl(): string { return self::file('.mp4', false); }

    /** @return string[] the portrait thumbnail and the wide one */
    public static function thumbnails(): array
    {
        return [self::file('.jpg', false), self::file('-16x9.jpg', false)];
    }

    /**
     * How long the film runs on the site. `until` in its data cuts it short (2026-12-15: the cut's last 36 seconds still
     * sell the free plan, so the page stops it after "So, is it worth it? Yes." until a new cut replaces it).
     */
    public static function seconds(): int
    {
        return (int) round(self::until());
    }

    /** Where the site's film ends, in seconds: the cut, or the whole film. */
    public static function until(): float
    {
        $d = self::data();

        return (float) ($d['until'] ?? $d['seconds'] ?? 0);
    }

    /** The spoken lines inside the part the site plays. */
    private static function lines(): array
    {
        return array_values(array_filter(self::data()['lines'] ?? [], fn ($l) => (float) ($l['t'] ?? 0) < self::until()));
    }

    /** 880 -> PT14M40S */
    public static function iso(?int $s = null): string
    {
        $s ??= self::seconds();
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        $r = $s % 60;

        return 'PT' . ($h ? $h . 'H' : '') . ($m ? $m . 'M' : '') . ($r || (! $h && ! $m) ? $r . 'S' : '');
    }

    /** 151.1 -> 2:31 */
    public static function clock(float $s): string
    {
        $s = (int) floor($s);

        return intdiv($s, 60) . ':' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The chapters, each with where it ends and what is said in it.
     *
     * @return array<int, array{t: float, end: float, name: string, lines: string[]}>
     */
    public static function chapters(): array
    {
        $d = self::data();
        $chapters = array_values($d['chapters'] ?? []);
        $out = [];
        foreach ($chapters as $i => $c) {
            $out[$i] = ['t' => (float) $c['t'], 'end' => (float) ($chapters[$i + 1]['t'] ?? self::seconds()), 'name' => (string) $c['name'], 'lines' => []];
        }
        foreach (self::lines() as $l) {
            $i = (int) ($l['c'] ?? 0);
            if (isset($out[$i])) {
                $out[$i]['lines'][] = (string) $l['text'];
            }
        }

        return $out;
    }

    public static function transcript(): string
    {
        return implode(' ', array_map(fn ($l) => (string) $l['text'], self::lines()));
    }

    /** The homepage at a moment of the film: the page starts the film there (?t=). */
    public static function at(float $s): string
    {
        return rtrim(url('/'), '/') . '/?t=' . (int) floor($s) . '#film';
    }

    /** The VideoObject, with every chapter as a key moment and the whole transcript. */
    public static function schema(): array
    {
        $root = rtrim(url('/'), '/');

        return [
            '@type' => 'VideoObject',
            '@id' => $root . '/#film',
            'name' => self::name(),
            'description' => self::description(),
            'thumbnailUrl' => self::thumbnails(),
            'uploadDate' => (string) (self::data()['uploaded'] ?? now()->toAtomString()),
            'duration' => self::iso(),
            'contentUrl' => self::contentUrl(),
            'url' => $root . '/#film',
            'inLanguage' => 'en-PH',
            'isFamilyFriendly' => true,
            'keywords' => 'farm app Philippines, smart farm app, farm management app, increase rice yield, palay, mais, smart farm technician, precision agriculture',
            'publisher' => ['@id' => $root . '/#org'],
            'creator' => ['@id' => $root . '/#org'],
            'transcript' => self::transcript(),
            'hasPart' => array_map(fn ($c) => [
                '@type' => 'Clip',
                'name' => $c['name'],
                'startOffset' => (int) floor($c['t']),
                'endOffset' => (int) floor($c['end']),
                'url' => self::at($c['t']),
            ], self::chapters()),
        ];
    }

    /** The homepage's entry in the video sitemap. */
    public static function sitemap(): array
    {
        return [
            'thumbnail' => self::thumbnails()[0],
            'title' => self::name(),
            'description' => self::description(),
            'content' => self::contentUrl(),
            'duration' => self::seconds(),
            'published' => (string) (self::data()['uploaded'] ?? ''),
        ];
    }
}
