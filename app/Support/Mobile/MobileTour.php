<?php

namespace App\Support\Mobile;

use App\Support\BayaniAlbum;
use App\Support\Community;
use App\Support\HowItWorks;
use App\Support\Plans;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * How anee.io works, and the album, for the phone app: what app.how-tour and partials.bayani-album draw, as data. The
 * steps, the tools and the plans come from the same HowItWorks list; the few words the view itself holds (the day, the
 * doors) are said here again, so change both.
 */
final class MobileTour
{
    private static function send(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => $data]);
    }

    /** Where a tool opens: an address the app knows, or the seasons when it lives inside one. */
    private static function door(array $it): ?string
    {
        [$r, $param] = array_pad(explode(':', (string) ($it['app'] ?? ''), 2), 2, null);
        if ($r && Route::has($r)) {
            return $r === 'sm.index' ? 'seasons' : ($param ? route($r, explode(',', $param), false) : route($r, [], false));
        }

        return null;
    }

    public static function tour(): JsonResponse
    {
        $stages = array_map(fn ($st) => array_replace($st, ['items' => array_values(array_filter($st['items'],
            fn ($it) => $it && ($it['key'] !== 'community' || Community::open())))]), HowItWorks::stages());
        $first = Plans::ladder()[0] ?? 'binhi';
        $tools = [];
        $own = [];
        foreach ($stages as $st) {
            foreach ($st['items'] as $it) {
                $tools[$it['key']] = ['key' => $it['key'], 'name' => $it['name'], 'short' => HowItWorks::plain($it['short']), 'what' => HowItWorks::plain($it['what']),
                    'gets' => array_map([HowItWorks::class, 'plain'], $it['gets']), 'helps' => HowItWorks::helps($it['key']),
                    'anee' => (bool) $it['anee'], 'icon' => asset('images/' . $it['icon']), 'shot' => HowItWorks::shot($it['key'])[0] ?? null,
                    'plan' => (string) ($it['plan']['name'] ?? ''), 'says' => (string) ($it['plan']['says'] ?? ''), 'more' => $it['plan']['more'] ?? null, 'door' => self::door($it)];
                $own[$it['plan']['tier'] ?? $first][] = $it['key'];
            }
        }
        $sum = 0;
        $plans = [];
        foreach (Plans::ladder() as $k) {
            $sum += count($own[$k] ?? []);
            $plans[] = ['name' => Plans::name($k), 'n' => $sum, 'keys' => $own[$k] ?? []];
        }
        $facts = Cache::remember('how-tour-facts:v1', 86400, function () {
            $n = function (string $table, int $fallback) {
                try {
                    return Schema::hasTable($table) ? (DB::table($table)->count() ?: $fallback) : $fallback;
                } catch (\Throwable $e) {
                    return $fallback;
                }
            };

            return ['problems' => $n('as_crop_problems', 229), 'weeds' => $n('as_weeds', 113), 'towns' => $n('as_hazard_towns', 1648), 'products' => $n('as_products', 7346),
                'prices' => $n('as_market_series', 7638)];
        });

        return self::send([
            'steps' => HowItWorks::stepWord(true),
            'stages' => array_map(fn ($s) => ['key' => $s['key'], 'word' => $s['word'], 'when' => $s['when'], 'title' => $s['title'], 'lede' => HowItWorks::plain($s['lede']),
                'glyph' => $s['glyph'], 'face' => $s['face'] ?? 'happy', 'tools' => array_column($s['items'], 'key')], $stages),
            'tools' => array_values($tools),
            'plans' => $plans,
            'facts' => [
                ['icon' => '🌀', 'n' => 20, 'says' => 'years of storms, floods, dry spells and rain for each place'],
                ['icon' => '🏘️', 'n' => (int) $facts['towns'], 'says' => 'towns with their own hazard history'],
                ['icon' => '🐛', 'n' => (int) $facts['problems'], 'says' => 'pests and diseases, each with its signs, prevention and cure'],
                ['icon' => '🌿', 'n' => (int) $facts['weeds'], 'says' => 'weeds, with the active ingredients that control them'],
                ['icon' => '🧴', 'n' => (int) $facts['products'], 'says' => 'registered farm products, Philippine companies first'],
                ['icon' => '💰', 'n' => (int) $facts['prices'], 'says' => 'farmgate price records, to time the harvest and the sale'],
            ],
            'day' => [
                ['icon' => '🌅', 'when' => 'Early morning', 'title' => "Today's plan arrives", 'line' => "Each lot's work for the day, the weather and the cash to prepare, in the app and by email to you and your workers.", 'face' => 'wave'],
                ['icon' => '✅', 'when' => 'In the field', 'title' => 'Tick the work done', 'line' => 'Your crew sees their own tasks. Tick one done and the fertilizer or seed it used comes off the stock by itself.', 'face' => 'thumbsup'],
                ['icon' => '🌧️', 'when' => 'When the weather turns', 'title' => 'The plan moves with it', 'line' => 'Rain on a spray day? Realign by Anee moves the work to the next good day, and the days after it follow.', 'face' => 'thinking'],
                ['icon' => '📸', 'when' => 'Something looks wrong', 'title' => 'A photo, then an answer', 'line' => 'Send Anee a photo of the leaf. She knows the lot, its stage and its weather, and says what it is and what to do.', 'face' => 'concerned'],
                ['icon' => '🌙', 'when' => 'Evening', 'title' => 'The season adds itself up', 'line' => 'Notes, costs and harvests fill the reports on their own: what it cost, what it made and what to do better.', 'face' => 'delighted'],
            ],
            // Anee Auto's own door joins them when Anee Auto is in the app.
            'starts' => array_values(array_filter([
                isset($tools['globalLots']) ? ['tool' => 'globalLots', 'icon' => '📍', 'title' => 'Add your first lot', 'line' => 'Its place, soil and water, once. Every analysis reads it.'] : null,
                isset($tools['when']) ? ['tool' => 'when', 'icon' => '🗓️', 'title' => 'Find your best planting week', 'line' => "Twenty years of your town's weather, read for your crop."] : null,
            ])),
        ]);
    }

    public static function album(): JsonResponse
    {
        $a = BayaniAlbum::class;

        return self::send([
            'title' => $a::TITLE, 'alt' => $a::ALT, 'cover' => asset($a::COVER . '-1200.webp'), 'wash' => asset($a::COVER . '-bg.webp'), 'art' => asset($a::COVER . '-480.webp'),
            'tracks' => $a::tracks(),
            'listen' => array_map(fn ($s) => ['name' => $s[0], 'url' => $s[1], 'color' => $s[2], 'path' => $s[3]], array_values($a::LISTEN)),
        ]);
    }
}
