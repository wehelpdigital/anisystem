<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The four plans as a farmer meets them (2026-12-15, the owner): no free plan, Binhi from PHP 195 a month, and each
 * plan above it offered as an upgrade on the way to paying. config/tiers.php keeps the prices and the gates; this
 * class says what each plan brings, in words, and what a purchase costs.
 *
 * Words follow the site's rules: plain, no dashes, "smart farm technician", the farmer's goal (a bigger harvest, a
 * better income, a disaster avoided) first.
 */
final class Plans
{
    /**
     * The tools each plan adds to the one below it, in the owner's order: [key, name, what it does for the farmer].
     * The key is AneePitch's where it has the tool (for the link), else the tier key.
     */
    public const ADDS = [
        'binhi' => [
            ['howToPlant', 'How to Plant Library', 'Every crop planted step by step: the spacing, the seed rate and each day\'s work from land prep to harvest.'],
            ['pestFinder', 'Pest Finder', 'Pick your crop and where the damage shows, and see the pests that cause it and the registered products that stop each one.'],
            ['diseaseFinder', 'Disease Finder', 'Pick the spots or signs you see and find the disease, with the products and the steps that stop it.'],
            ['nutrientFinder', 'Nutrient Deficiency Finder', 'Yellow, purple or burnt leaves? Find the missing nutrient and the fertilizer that fixes it.'],
            ['weedHelper', 'Weed Helper', 'Name the weeds in your field and get what controls them in your crop, at the right stage.'],
            ['news', 'Latest in Agriculture', 'The farm news, prices and weather that matter to your crop, summed up every few days, with what each means for you.'],
            ['varietyFinder', 'Variety Finder', 'Compare the varieties of your crop before you buy seed: days to harvest, yield and what each one resists.'],
        ],
        'punla' => [
            ['what', 'What to Plant Analysis', 'Anee compares the crops that fit your land, water, season and market, so you plant the one that pays.'],
            ['when', 'When to Plant Analysis', 'Twenty years of your town\'s weather and the El Nino or La Nina outlook pick your safest planting week, so flowering misses the heat and harvest misses the typhoons.'],
            ['market', 'Market Price Forecast', 'See where the price of your crop is heading, so you sell in the best month.'],
            ['variety', 'Variety Ranking Analysis', 'Anee ranks the varieties for your own lot by yield, pests, weather and days to harvest.'],
            ['lcc', 'LCC Checker', 'Read your palay\'s leaf color with the chart or a photo and know the week it needs nitrogen.'],
            ['nutrientGuides', 'Nutrient Guides', 'What each nutrient does, when your crop needs it most and how to feed it right.'],
        ],
        'uhay' => [
            ['maps', 'Maps', 'Map and measure every field from the satellite view, and see all your lots in one place.'],
            ['draw', 'Draw', 'Draw your lots, canals and paths on the map and plan the layout of the farm.'],
            ['bilad', 'Benta o Bilad Calculator', 'Sell your palay wet now or dry it first? See which one pays you more, in pesos.'],
            ['hatian', 'Hatian Calculator', 'Work out the fair share of the owner and the farm manager from the whole harvest.'],
            ['builder', 'Protocol Builder', 'Build your own crop program by days after planting, and reuse it every season.'],
            ['landprep', 'Land Prep Planner', 'Plans the plowing, harrowing and leveling for your soil and the weather, dated back from your planting day.'],
            ['satellite', 'Satellite Analysis', 'See from space which part of your field falls behind, even through clouds, before it shows on the ground.'],
            ['heatMap', 'Heat Map Forecast', 'Shows the hot days and the best hours to spray and fertilize, from the forecast and twenty years of weather.'],
            ['compat', 'Spray Compatibility Checker', 'Check which fertilizers and sprays can share one tank before you mix them.'],
        ],
        'ani' => [
            ['workerLogins', 'Worker Logins', 'Give your workers and katiwala their own logins, with what each one may see and do.'],
            ['npk', 'NPK Plus Calculator', 'Counts every bag each lot needs for its target yield, split by growth stage, so no sack is wasted.'],
            ['rangeEffect', 'Coverage Planner', 'Shows how many days each spray and fertilizer keeps working, so nothing goes on too early or too late.'],
            ['seedCount', 'Seed Count and Distance Calculator', 'Says how much seed to buy and how far apart to plant for the right number of plants.'],
            ['skyWeather', 'Satellite Weather', 'Rain radar, clouds and typhoons near your lots on a live map, and what they mean for the work.'],
            ['chat', 'Chat with Anee', 'Ask your smart farm technician anything, in Tagalog or English, and show her a photo of the problem.'],
            ['laborReport', 'Labor Report', 'Every worker\'s days and pay for the season, lot by lot.'],
            ['expensesReport', 'Expenses Report', 'Every peso spent per lot and per stage, so you know where the money went.'],
            ['profitReport', 'Profit Report', 'Income less costs for each lot, so you see what really paid.'],
            ['seasonReport', 'Anee Season Report', 'Anee reads your finished season and says what went well, what to fix next time and a score out of 100.'],
            ['soFar', 'Analyze So Far', 'Anee checks your season while it runs and tells you what to fix now, while there is still time.'],
        ],
    ];

    /**
     * The tools whose result runs on AI credits (AiPricing kinds). A plan's list that has one says CREDITS_NOTE once
     * under it, with no tag on each tool (2026-12-15, the owner: "just say some of these tools uses AI credits, ai
     * credits sold separately ... remove those taglike texts"). The Protocol Builder and NPK Plus are left out: they work
     * without credits, only their Anee extras cost. No plan comes with credits (the owner: "remove all free credits just
     * ask the user to pay"): the member buys packs when they want to run one.
     */
    public const CREDIT_TOOLS = ['what', 'when', 'variety', 'lcc', 'landprep', 'satellite', 'compat', 'rangeEffect', 'skyWeather', 'chat', 'seasonReport', 'soFar'];

    /** The one line the plan cards and pages say about credits. */
    public const CREDITS_NOTE = 'Some of these tools use AI credits. AI credits are sold separately.';

    /** Each tool's picture on the plan cards (public/images). */
    public const ICONS = [
        'howToPlant' => 'icons/how-to-plant.svg', 'pestFinder' => 'icons/pest.svg', 'diseaseFinder' => 'icons/disease.svg',
        'nutrientFinder' => 'icons/nutrient.svg', 'weedHelper' => 'icons/weed.svg', 'news' => 'newspaper.png',
        'varietyFinder' => 'icons/rice-variety.svg', 'what' => 'plant.png', 'when' => 'icons/calendar.png',
        'market' => 'icons/market-forecast.svg', 'variety' => 'rank-medal.png', 'lcc' => 'icons/leaf-color.svg',
        'nutrientGuides' => 'icons/fertilizer.png', 'maps' => 'location-marker.png', 'draw' => 'pencil.png',
        'bilad' => 'icons/benta-bilad.svg', 'hatian' => 'icons/hatian.svg', 'builder' => 'icons/checklist.png',
        'landprep' => 'icons/land-prep.svg', 'satellite' => 'icons/satellite.svg', 'heatMap' => 'icons/heat-map.svg',
        'compat' => 'icons/compat.svg', 'workerLogins' => 'friends.png', 'npk' => 'icons/npk.svg',
        'rangeEffect' => 'icons/range-effect.svg', 'seedCount' => 'icons/seed-count.svg', 'skyWeather' => 'icons/storm.svg',
        'chat' => 'icons/chat.png', 'laborReport' => 'gardener.png', 'expensesReport' => 'icons/cash.svg',
        'profitReport' => 'icons/profit.png', 'seasonReport' => 'pie-chart.png', 'soFar' => 'icons/daycount.svg',
    ];

    /**
     * What every plan has, as cards for the plan wizard's slider (2026-12-15, the owner: "in And what every plan has,
     * make it a slider as well to look good and just say how many tools and features it includes"). The same ground as
     * BASIC, one card a feature: [key, name, line, icon under public/images].
     */
    public const BASIC_CARDS = [
        // The owner, 2026-12-15: "add in the feature of binhi the exclusive fb group" (App\Support\GroupInvite).
        ['group', 'Level Up Farmers group', 'Our exclusive Facebook group, where members ask, share and learn with other farmers.', 'united.png'],
        ['schedule', 'Cropping schedules', 'Every season and lot, each task dated from the lot\'s own planting day.', 'icons/calendar.png'],
        ['lots', 'Lots', 'Each field with its own crop, variety and day count.', 'treasure-map.png'],
        ['today', 'Today\'s work', 'What each lot needs today, with its growth stage.', 'icons/soil-restoration.png'],
        ['weather', 'Weather for your farm', 'The forecast where your field is, before you spray or fertilize.', 'weather.png'],
        ['notes', 'Notes from the field', 'Activities, notes, photos and voice notes, in Tagalog or English.', 'voice-recorder.png'],
        ['workers', 'Workers and payroll', 'Rates, attendance and pay days, with the labor cost added up.', 'tractor.png'],
        ['inventory', 'Materials and inventory', 'What is in the bodega, and what to buy before you need it.', 'sack.png'],
        ['expenses', 'Expenses', 'Every peso spent on the season, lot by lot.', 'icons/cash.svg'],
        ['observations', 'Observations and harvest', 'Problems, moisture, yield and price, and the harvest itself.', 'pencil.png'],
        ['tags', 'Tags and documents', 'Tie tasks, notes and contacts together, and keep the receipts.', 'label.png'],
        ['realign', 'Realign by Anee', 'The true growth stage of a lot when it runs ahead or behind.', 'user-refresh.png'],
        ['offline', 'Works without signal', 'Keep recording at the far lot, and it syncs when you are back.', 'icons/offline.png'],
    ];

    /** BASIC_CARDS in the shape adds() gives (Realign runs on credits). */
    public static function basics(): array
    {
        return array_map(fn ($t) => [
            'key' => $t[0], 'name' => $t[1], 'line' => $t[2], 'credits' => $t[0] === 'realign', 'icon' => asset('images/' . $t[3]),
        ], self::BASIC_CARDS);
    }

    /** What every plan has (the basic). */
    public const BASIC = [
        'Cropping schedules for every season and lot, each task dated from the lot\'s own planting day',
        'Today\'s work for every lot, with the growth stage and the weather forecast',
        'Activities, notes, photos and voice notes, tags and documents',
        'Workers and pay, inventory and expenses, observations and the harvest',
        'Realign by Anee: the true growth stage of a lot, on credits sold separately',
        'Works offline, on any phone',
        'Level Up Farmers, our exclusive Facebook group',
    ];

    /** The old plans' keys, read as the plan that has what they had (Libre's price is Binhi's now). */
    public const ALIAS = ['libre' => 'binhi', 'libreAnee' => 'binhi', 'solo' => 'uhay', 'owner' => 'ani'];

    public static function alias(string $tier): string
    {
        return self::ALIAS[$tier] ?? $tier;
    }

    /** The plans from the lowest up. */
    public static function ladder(): array
    {
        return Tier::ladder();
    }

    /** One plan's config row. */
    public static function row(string $tier): array
    {
        return (array) config('tiers.' . $tier, []);
    }

    public static function name(string $tier): string
    {
        return (string) (self::row($tier)['name'] ?? ucfirst($tier));
    }

    /** The plans' names until 2026-12-16, still written in older subscription and order rows. */
    public const OLD_NAMES = ['binhi' => 'Binhi', 'punla' => 'Punla', 'uhay' => 'Uhay', 'ani' => 'Ani'];

    /**
     * A stored plan or order name as a member reads it today (2026-12-16, the owner renamed the plans and wants no
     * month named): "Binhi (free week)" reads "Success Starter (free week)", "Uhay (monthly)" reads "Successful Farmer plan".
     */
    public static function shownName(?string $stored): string
    {
        $s = (string) preg_replace('/ \((?:monthly|yearly)\)$/', ' plan', (string) $stored);
        foreach (self::OLD_NAMES as $tier => $old) {
            $s = (string) preg_replace('/\b' . $old . '\b/', self::name($tier), $s);
        }

        return $s;
    }

    /** The regular price, before the offer. */
    public static function was(string $tier): int
    {
        return (int) (self::row($tier)['was'] ?? self::row($tier)['price'] ?? 0);
    }

    /** The offer price. */
    public static function offer(string $tier): int
    {
        return (int) (self::row($tier)['price'] ?? 0);
    }

    /** The lowest plan's offer price: "plans start at PHP 195". */
    public static function startsAt(): int
    {
        return self::offer(self::ladder()[0] ?? 'binhi');
    }

    /**
     * Where the plans start for this visitor now (2026-12-16, the owner: "price in header is wrong once the cookie removes
     * the discount"): the offer price while the visitor's clock runs or a member keeps it, the regular price after. What
     * a page says the plans start at; startsAt() is the offer price itself.
     */
    public static function startsFor(): int
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return self::priceFor(self::ladder()[0] ?? 'binhi', $user instanceof User ? $user : null);
    }

    /** The same in Tagalog, the way Plans::line() says it in English. */
    public static function lineTl(bool $plain = true): string
    {
        $now = self::startsFor();
        if ($now >= self::startsWas()) {
            return 'Nagsisimula ang mga plan sa ' . self::money($now, $plain) . '.';
        }

        return 'Nagsisimula ang mga plan sa ' . self::money($now, $plain) . ', mula sa ' . self::money(self::startsWas(), $plain) . ', sa limitadong panahon lamang.';
    }

    /** The lowest plan's regular price. */
    public static function startsWas(): int
    {
        return self::was(self::ladder()[0] ?? 'binhi');
    }

    /**
     * What a purchase of a plan costs this buyer now: the offer price while the offer's clock runs, or when the
     * member already pays the offer price for this plan (a renewal keeps it); the regular price after.
     */
    public static function priceFor(string $tier, ?User $user = null, ?Request $request = null): int
    {
        if (! in_array($tier, self::ladder(), true)) {
            return 0;
        }
        if (Offer::active($request) || ($user && self::keepsOffer($user, $tier))) {
            return self::offer($tier);
        }

        return self::was($tier);
    }

    /** Whether a member has paid the offer price for this plan before (their renewals keep it). */
    public static function keepsOffer(User $user, string $tier): bool
    {
        try {
            return \App\Models\AsOrder::query()
                ->where('userId', $user->id)
                ->where('kind', 'plan')
                ->where('tier', $tier)
                ->where('status', 'approved')
                ->where('price', '<=', self::offer($tier))
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The tools a plan adds, each with its link. */
    public static function adds(string $tier): array
    {
        return array_map(fn ($t) => [
            'key' => $t[0], 'name' => $t[1], 'line' => $t[2], 'url' => self::url($t[0]), 'credits' => in_array($t[0], self::CREDIT_TOOLS, true),
            'icon' => asset('images/' . (self::ICONS[$t[0]] ?? 'icons/tool-box.png')),
        ], self::ADDS[$tier] ?? []);
    }

    /** Every tool a plan has, its own and those of the plans below it. */
    public static function tools(string $tier): array
    {
        $out = [];
        foreach (self::ladder() as $t) {
            $out = array_merge($out, self::adds($t));
            if ($t === $tier) {
                break;
            }
        }

        return $out;
    }

    /** The plan above, or null at the top. */
    public static function next(string $tier): ?string
    {
        $l = self::ladder();
        $i = array_search($tier, $l, true);

        return $i === false ? ($l[0] ?? null) : ($l[$i + 1] ?? null);
    }

    /** A tool's public page. */
    public static function url(string $key): string
    {
        $own = [
            'news' => '/blog', 'varietyFinder' => '/crop-varieties', 'nutrientGuides' => '/nutrients', 'maps' => '/features/farm-maps',
            'draw' => '/features/farm-drawing', 'builder' => '/features/protocol-builder', 'workerLogins' => '/features/team-logins',
            'laborReport' => '/features/labor-report', 'expensesReport' => '/features/expenses-report', 'profitReport' => '/features/profit-report',
            'seasonReport' => '/features/anee-season-report', 'soFar' => '/features/analyze-so-far', 'howToPlant' => '/how-to-plant',
        ];
        if (isset($own[$key])) {
            return url($own[$key]);
        }
        try {
            return AneePitch::url($key);
        } catch (\Throwable $e) {
            return url('/features');
        }
    }

    /** "PHP 195" (plain, for text a crawler reads) or the face's money. */
    public static function money(int $n, bool $plain = false): string
    {
        return ($plain ? 'PHP ' : '₱') . number_format($n);
    }

    /**
     * The one line every public page says about the price. Once this visitor's clock has run out it says the regular
     * price, the one checkout would charge (a crawler, with no cookie, always meets a fresh clock). No "a month" or
     * "by the month" in it since 2026-12-16 (the owner: "do not mention a month or by the month", then "remove it from
     * the FAQ answers too"); the pricing page and the plan picker still say how often a plan is paid.
     */
    public static function line(bool $plain = true): string
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $first = self::ladder()[0] ?? 'binhi';
        if (! Offer::active() && ! ($user && self::keepsOffer($user, $first))) {
            return 'Plans start at ' . self::money(self::startsWas(), $plain) . '.';
        }

        return 'Plans start at ' . self::money(self::startsAt(), $plain) . ', down from ' . self::money(self::startsWas(), $plain) . ' for a limited time.';
    }
}
