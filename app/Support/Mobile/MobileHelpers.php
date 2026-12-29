<?php

namespace App\Support\Mobile;

use App\Support\CropCatalog;
use App\Support\DeficiencyCatalogue;
use App\Support\FieldCatalogue;
use App\Support\HowToPlant;
use App\Support\SitePages;
use App\Support\Tier;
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

    /** How to Plant: every crop that has a guide, and the one asked for, with every word already said. */
    public static function howTo(array $crops, ?array $guide, ?string $way): JsonResponse
    {
        return self::send(['crops' => self::crops($crops), 'crop' => $guide['crop'] ?? null, 'way' => $way, 'guide' => $guide ? self::guide($guide) : null]);
    }

    /** One guide as how-to-plant/partials/guide draws it. */
    private static function guide(array $g): array
    {
        $crop = (string) $g['crop'];
        $name = (string) $g['name'];
        $local = trim((string) ($g['local'] ?? '')) ?: $name;
        $low = fn (string $x) => mb_strtolower($x);
        $months = HowToPlant::perennial($crop);
        $video = $g['video'] ?? null;
        $langs = ['fil' => 'Tagalog', 'en' => 'English', 'ceb' => 'Bisaya', 'ilo' => 'Ilocano', 'hil' => 'Hiligaynon', 'bik' => 'Bikol', 'war' => 'Waray'];
        $tools = HowToPlant::tools($g);
        $has = fn ($x) => trim((string) $x) !== '';

        return [
            'crop' => $crop, 'name' => $name, 'local' => $local, 'icon' => CropCatalog::CROPS[$crop]['icon'] ?? '🌱',
            'word' => $low($local) === $low($name) ? $low($name) : $low(mb_substr($local, 0, 1)) . mb_substr($local, 1),
            'also' => array_slice(array_values(array_filter((array) ($g['aka'] ?? []), fn ($a) => $low($a) !== $low($local) && $low($a) !== $low($name))), 0, 4),
            'summary' => (string) ($g['summary'] ?? ''), 'season' => (string) ($g['season'] ?? ''), 'material' => (string) ($g['material'] ?? ''),
            'video' => $video ? ['film' => $video['youtubeId'], 'title' => (string) $video['title'], 'minutes' => (int) ($video['minutes'] ?? 0), 'why' => (string) ($video['why'] ?? ''),
                'by' => $video['channel'] . (isset($langs[$video['lang'] ?? '']) ? ' · ' . $langs[$video['lang']] : '')] : null,
            'ways' => array_map(function (array $w) use ($g, $months) {
                $harvest = (string) HowToPlant::harvestWords($w, $months);
                $water = HowToPlant::watering($g, $w);
                $nursery = HowToPlant::nurseryWay($w);
                $phases = [];
                foreach (HowToPlant::PHASES as $k => [$label, $tl]) {
                    $steps = array_values(array_filter($w['steps'], fn ($s) => $s['phase'] === $k));
                    if ($steps) {
                        $phases[] = ['key' => $k, 'name' => $label, 'tl' => $tl, 'steps' => array_map(function (array $s) use ($w, $months, $water, $nursery) {
                            $at = $water ? HowToPlant::stageAt($water, (int) $s['day'], (string) $s['phase'], $nursery) : null;
                            $says = $at ? (trim((string) ($at[1]['often'] ?? '')) ?: trim((string) ($at[1]['amount'] ?? ''))) : '';

                            return ['when' => HowToPlant::when((int) $s['day'], $w, $months), 'kind' => HowToPlant::TASKS[$s['task']][0] ?? 'Farm work', 'title' => (string) $s['title'], 'how' => (string) $s['how'], 'tip' => (string) ($s['tip'] ?? ''),
                                'parts' => array_map(fn ($p) => ['title' => (string) $p['title'], 'time' => (string) ($p['time'] ?? ''), 'how' => (string) $p['how'], 'tip' => (string) ($p['tip'] ?? '')], array_values((array) ($s['parts'] ?? []))),
                                'water' => $says, 'stage' => $says !== '' ? (int) $at[0] : null];
                        }, $steps)];
                    }
                }

                return ['key' => (string) $w['key'], 'short' => HowToPlant::wayShort($w), 'small' => (string) preg_replace('/^About /', '', $harvest), 'label' => (string) $w['label'], 'harvest' => $harvest, 'note' => (string) ($w['note'] ?? ''),
                    'phases' => $phases, 'water' => $water ? self::watering($water, $w, $months) : null];
            }, array_values((array) $g['ways'])),
            'details' => array_values(array_filter(array_map(fn ($d) => ['key' => $d[0], 'name' => $d[1], 'says' => trim((string) ($g[$d[0]] ?? ''))],
                [['spacing', 'Spacing'], ['water', 'Water'], ['fertilizer', 'Fertilizer'], ['care', 'Care'], ['harvest', 'Harvest']]), fn ($d) => $d['says'] !== '')),
            'mistakes' => array_values(array_filter((array) ($g['mistakes'] ?? []), $has)),
            'better' => array_map(fn ($b, $i) => ['says' => (string) $b, 'tools' => array_map(function ($t) {
                $locked = $t[2] && ! Tier::farmCan($t[2]);

                return ['name' => $t[0], 'url' => $t[1], 'lock' => $locked ? $t[0] . ' comes with ' . Tier::withPlan(Tier::farmUnlocksAt($t[2])) . '.' : ''];
            }, $tools[$i] ?? [])], array_values((array) ($g['better'] ?? [])), array_keys((array) ($g['better'] ?? []))),
        ];
    }

    /** A way's watering, as how-to-plant/partials/watering draws it. The stages keep the schedule's own places: the steps point at them. */
    private static function watering(array $w, array $way, bool $months): array
    {
        $say = fn ($k) => trim((string) ($w[$k] ?? ''));

        return [
            'usual' => $say('traditional'), 'method' => $say('method'),
            'critical' => array_values(array_filter((array) ($w['critical'] ?? []), fn ($c) => trim((string) $c) !== '')),
            'stages' => array_map(fn ($s) => ['name' => (string) $s['stage'], 'range' => HowToPlant::spanWords((int) $s['from'], (int) $s['to'], $way, $months), 'critical' => HowToPlant::critical($w, $s),
                'often' => (string) ($s['often'] ?? ''), 'amount' => (string) ($s['amount'] ?? ''), 'why' => (string) ($s['why'] ?? '')], array_values(array_filter((array) ($w['schedule'] ?? []), 'is_array'))),
            'seasons' => array_values(array_filter([['key' => 'rainfed', 'name' => 'Without irrigation', 'says' => $say('rainfed')], ['key' => 'dryseason', 'name' => 'In the dry season', 'says' => $say('dryseason')], ['key' => 'wet', 'name' => 'In the rainy season', 'says' => $say('wet')]], fn ($x) => $x['says'] !== '')),
            'dry' => trim((string) ($w['signs']['dry'] ?? '')), 'wet' => trim((string) ($w['signs']['wet'] ?? '')),
            'better' => array_values((array) ($w['better'] ?? [])),
        ];
    }
}
