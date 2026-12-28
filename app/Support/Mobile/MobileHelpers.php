<?php

namespace App\Support\Mobile;

use App\Support\DeficiencyCatalogue;
use App\Support\FieldCatalogue;
use App\Support\SitePages;
use App\Support\WeedControl;
use Illuminate\Http\JsonResponse;

/** The field helpers as data for the phone app, out of the same books the pages in field-helpers/partials draw from. */
final class MobileHelpers
{
    /** What is a list of names to something, and must stay one when it is empty. */
    private const MAPS = ['aiBy', 'ranks', 'ai_by', 'cards', 'ip', 'pi', 'pp', 'wp', 'nc', 'resist', 'on', 'only', 'critical', 'classes', 'herb', 'tr'];

    private static function maps(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $a[$k] = $v === [] && in_array($k, self::MAPS, true) ? (object) [] : self::maps($v);
            }
        }

        return $a;
    }

    private static function send(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => self::maps($data)], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The crops in the order of their shelves, each with how many entries it has. */
    private static function crops(array $crops): array
    {
        return array_map(fn ($c, $k) => ['k' => (string) $k, 'local' => (string) $c[0], 'en' => (string) $c[1], 'icon' => (string) $c[2], 'shelf' => (string) ($c[3] ?? ''), 'n' => $c[4] ?? null], array_values($crops), array_keys($crops));
    }

    private static function facets(array $facets): array
    {
        return array_map(fn ($f) => ['k' => (string) $f[0], 'name' => (string) $f[1], 'icon' => $f[2] ?? null, 'n' => (int) $f[3]], $facets);
    }

    /** Pests or diseases. */
    public static function problems(array $b, ?string $crop): JsonResponse
    {
        $w = $b['words'];
        $crop = FieldCatalogue::cropKey($crop);

        return self::send([
            'entries' => array_map(fn ($e) => ['vec' => array_map(fn ($v) => ['ai' => (object) $v['ai']] + $v, $e['vec'])] + $e + self::photo($e, $e['photo'] ? FieldCatalogue::photo($b['section'], $e['k']) : null, true), $b['entries']),
            'crops' => self::crops($b['crops']),
            'crop' => isset($b['crops'][$crop]) ? $crop : array_key_first($b['crops']),
            'where' => $b['askOpts'], 'ask' => $w['askWhere'], 'parts' => $b['parts'], 'signs' => $b['signs'],
            'facets' => self::facets($b['facets']), 'noun' => $w['noun'], 'nouns' => $w['nouns'], 'pests' => $b['isPests'],
            'products' => $b['products'], 'mobility' => $b['mobility'] ?? null, 'resist' => (array) ($b['resist'] ?? []),
        ]);
    }

    public static function deficiencies(array $b, ?string $crop): JsonResponse
    {
        $crop = FieldCatalogue::cropKey($crop);

        return self::send([
            'entries' => array_map(fn ($e) => ['prevent' => array_values(array_filter([(string) $e['prevent']]))] + $e + self::photo($e, $e['photo'] ? DeficiencyCatalogue::photo($e['k'], $e['n']) : null, false), $b['entries']),
            'crops' => self::crops($b['crops']),
            'crop' => isset($b['crops'][$crop]) ? $crop : array_key_first($b['crops']),
            'where' => $b['where'], 'signs' => $b['signs'], 'facets' => self::facets($b['facets']), 'nutrients' => $b['nutrients'], 'products' => $b['products'],
        ]);
    }

    /** The weed helper: every crop's plans, and the weeds themselves. */
    public static function weeds(array $b, ?string $asked): JsonResponse
    {
        $plans = FieldCatalogue::weedPlans();
        $of = [];
        foreach ($plans as $k => $p) {
            foreach ($p['crops'] as $c) {
                $of[$c][] = $k;
            }
        }
        $crops = array_filter(FieldCatalogue::crops(), fn ($k) => isset($of[$k]), ARRAY_FILTER_USE_KEY);
        $asked = strtolower((string) $asked);
        $crop = FieldCatalogue::cropKey($asked);
        $crop = isset($crops[$crop]) ? $crop : (isset($crops['rice']) ? 'rice' : array_key_first($crops));

        return self::send([
            'entries' => array_map(fn ($e) => $e + self::photo($e, $e['photo'] ? FieldCatalogue::photo('weeds', $e['k']) : null, true), $b['entries']),
            'crops' => self::crops($b['crops']),
            'planned' => array_map(fn ($c) => $c + ['word' => FieldCatalogue::cropWord($c['k']), 'plans' => $of[$c['k']]], self::crops(array_map(fn ($c) => array_slice($c, 0, 4), $crops))),
            'crop' => $crop,
            'plan' => str_starts_with($asked, 'rice_dsr') && isset($plans['rice_direct']) ? 'rice_direct' : ($of[$crop][0] ?? array_key_first($plans)),
            'plans' => array_map(fn ($p) => ['label' => $p['label'], 'local' => $p['local'], 'after' => $p['after'], 'prevent' => $p['prevent'] ?? [], 'critical' => (array) ($p['critical'] ?? []),
                'sources' => array_values(array_filter($p['sources'], fn ($s) => ! empty($s['label']))),
                'windows' => array_map(fn ($w, $k) => ['k' => (string) $k] + $w, array_values($p['windows']), array_keys($p['windows']))], $plans),
            'groups' => array_map(fn ($g, $k) => ['k' => $k, 'name' => $g['label'], 'hint' => $g['hint']], array_values(WeedControl::GROUPS), array_keys(WeedControl::GROUPS)),
            'ingredients' => (object) FieldCatalogue::ingredients(),
            'modes' => (object) WeedControl::MODES,
            'facets' => self::facets($b['facets']), 'products' => $b['products'], 'mobility' => $b['mobility'] ?? null,
        ]);
    }

    /** One crop's varieties, and every crop that has some. */
    public static function varieties(array $b, array $crops): JsonResponse
    {
        return self::send($b + ['crops' => self::crops($crops)]);
    }

    /** The Compatibility Checker's page: its crops, its words, how much the book holds and the farmer's own products. */
    public static function compat(array $b, ?string $asked): JsonResponse
    {
        $n = $b['counts'];
        $of = fn (string $shelf) => array_sum(array_intersect_key($n, array_flip(\App\Support\ProductLibrary::SHELVES[$shelf])));
        $crop = FieldCatalogue::cropKey(strtolower((string) $asked));

        return self::send([
            'crops' => self::crops($b['crops']), 'crop' => isset($b['crops'][$crop]) ? $crop : $b['crop'],
            'sprays' => $of('sprays'), 'ferts' => $of('fertilizers'), 'all' => array_sum($n),
            'types' => (object) $b['types'], 'typesOwn' => $b['typesOwn'], 'formsOwn' => $b['formsOwn'], 'ingredients' => array_values($b['ingredients']),
            'mine' => $b['mine'], 'jar' => \App\Support\CompatBook::rules()['jar'] ?? [], 'face' => \App\Models\AiSetting::current()->faceUrl(),
        ]);
    }

    /** Every variety's names, for the search across crops. */
    public static function varietyNames(array $items): JsonResponse
    {
        return self::send(['items' => array_map(fn ($r) => array_map('strval', $r), $items)]);
    }

    /** The page and the licence of a photo, for the credit under it: known for the catalogue's own photos, not for a page's own picture. */
    private static function photo(array $e, ?array $ph, bool $same): array
    {
        return $ph && (! $same || SitePages::img($ph['src']) === $e['photo']) ? ['pg' => (string) ($ph['page'] ?? ''), 'lic' => (string) ($ph['license'] ?? '')] : [];
    }
}
