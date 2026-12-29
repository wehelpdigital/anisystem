<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Support\AiPrices;
use App\Support\AiPricing;
use App\Support\AiUsage;
use App\Models\User;
use App\Services\AiClient;
use App\Services\AiCreditService;
use App\Support\FieldProfile;
use App\Support\Tier;
use App\Support\WorkerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

/**
 * What to Plant — the sister of When to Plant, asked the other way round.
 *
 * The farmer answers a wizard about the ground itself (place, soil, water,
 * troubles, when they want to start, what the harvest is for) and the model
 * is asked WHICH crops suit that ground best — ranked across the families a
 * Philippine farm actually weighs: grains, vegetables, root crops, legumes,
 * fruit trees. Same shelf, same job walk, same honest ledger as its sister:
 * the price is said before anything is spent and charged exactly as said.
 */
class WhatToPlantController extends Controller
{
    /** The house's flat price for one analysis, in credits. */
    public const PRICE = AiPrices::DEFAULTS['what'];

    /** The most crops one run can name (8 picks plus the farmer's own words): the one price the page shows is the engine's quote at this size. */
    private const PRICE_CROPS = 16;

    public const SOILS = [
        'clay' => 'Heavy clay — sticky wet, cracks dry',
        'loam' => 'Loam — dark, crumbly, holds water well',
        'sandy' => 'Sandy — light, drains fast',
        'silty' => 'Silty — fine, smooth, floodplain soil',
        'rocky' => 'Rocky / shallow soil',
        'unsure' => 'Not sure — it grows weeds fine',
    ];

    public const WATERS = [
        'irrigated' => 'Reliable irrigation all season',
        'limited' => 'Some irrigation, but limited',
        'rainfed' => 'Rain only',
    ];

    public const AIMS = [
        'sell' => 'To sell at the market',
        'family' => 'To feed the family',
        'both' => 'Both — eat some, sell the rest',
    ];

    /**
     * The extra signals (2026-09-17): each optional, each a fact a farmer
     * can read off the field without a laboratory, each one that moves the
     * ranking. "Not sure" is always the first answer and costs nothing.
     */
    public const PH_LEVELS = [
        'unsure' => 'Not sure / never tested',
        'acidic' => 'Acidic — below 6 (moss, ferns, poor legumes)',
        'neutral' => 'Around neutral — 6 to 7.5',
        'alkaline' => 'Alkaline — above 7.5 (white crust, yellowing young leaves)',
    ];

    /* The soil's other chemistry (2026-09-29): sodium, salt and acid sulfate
       ride with any pH, so they are their own pick-many question beside the
       pH one. Words shared with every analysis (App\Support\SoilConditions). */
    public const SOIL_EXTRAS = [
        'unsure' => 'None of these / not sure',
        'sodic' => \App\Support\SoilConditions::OPTIONS['sodic'],
        'saline' => \App\Support\SoilConditions::OPTIONS['saline'],
        'acid_sulfate' => \App\Support\SoilConditions::OPTIONS['acid_sulfate'],
    ];

    public const WATER_LOOKS = [
        'unsure' => 'Not sure / no irrigation water',
        'clear' => 'Clear and clean',
        'muddy' => 'Muddy or brown — carries silt',
        'gray' => 'Grayish — fine silt, fine sand or volcanic ash',
        'milky' => 'Cloudy white or milky',
        'green' => 'Greenish — algae in it',
        'salty' => 'Tastes salty or leaves a white crust',
        'smelly' => 'Smells bad, oily film or foam',
    ];

    public const LAYS = [
        'flat' => 'Flat',
        'gentle' => 'Gently sloping',
        'steep' => 'Steep — water runs off fast',
        'low' => 'Low ground — water collects',
    ];

    public const ELEVATIONS = [
        'lowland' => 'Lowland — near sea level, warm',
        'upland' => 'Upland / hilly — rolling ground',
        'highland' => 'Highland — cool, cloudy mornings',
    ];

    public const SUNS = [
        'full' => 'Full sun all day',
        'part' => 'Shaded part of the day (trees, buildings)',
        'shade' => 'Mostly shaded',
    ];

    public const LABORS = [
        'hand' => 'Mostly by hand, family labor',
        'some' => 'Some hired help or a small machine',
        'mech' => 'Machinery and a crew when needed',
    ];

    public const BUDGETS = [
        'tight' => 'Tight — seeds and little else',
        'moderate' => 'Moderate — the usual inputs',
        'invest' => 'Can invest — irrigation, good seed, protection',
    ];

    public const MARKETS = [
        'farm' => 'Buyers come to the farm',
        'town' => 'The nearby town market',
        'city' => 'A city market or trader, hours away',
        'contract' => 'A contract or cooperative buyer',
    ];

    /**
     * What the farmer is after, ranked by them in the wizard: the top one
     * weighs most in every crop's score. The order below is the default.
     */
    public const PRIORITIES = [
        'profit' => 'Profit — the best money for this ground',
        'survival' => 'Survivability — stands up to the weather, pests and disease',
        'ease' => 'Low cost and easy management — few inputs, little labor',
        'speed' => 'Quick harvest — money or food sooner',
        'market' => 'A sure market — easy to sell where I am',
        'food' => 'Food for the family — what we actually eat',
    ];

    /**
     * The five crop families the ranking speaks in — and the ones a farmer
     * may leave out of it. Never all five: the server refuses that.
     */
    public const FAMILIES = [
        'grain' => 'Grains — rice, corn, sorghum',
        'vegetable' => 'Vegetables — leafy, fruiting, bulbs, gourds',
        'root' => 'Root crops — sweet potato, cassava, taro, ube',
        'legume' => 'Legumes — mungbean, peanut, soybean, beans',
        'tree' => 'Fruit and tree crops — banana, mango, calamansi, coconut',
    ];

    /** The family key → the category word the report uses. */
    public const FAMILY_CATEGORY = [
        'grain' => 'Grain', 'vegetable' => 'Vegetable', 'root' => 'Root crop', 'legume' => 'Legume', 'tree' => 'Fruit / tree',
    ];

    /** The ground's troubles — the sister module's list, minus the two the
     *  soil question already answers. */
    public const PROBLEMS = [
        'floods' => 'Floods / standing water after rain',
        'water_source' => 'Limited irrigation water source',
        'river' => 'Beside a river (overflow reaches the field)',
        'sea' => 'Near the sea (salt spray / brackish water)',
        'wind' => 'Strong winds pass through (typhoon corridor)',
        'pests' => 'Pests have been heavy in past seasons',
        'weeds' => 'Weed pressure is heavy',
        'drainage' => 'Poor drainage',
        'shade' => 'Part of the field is shaded',
        'slope' => 'Sloping / hilly ground',
    ];

    public function __construct(private AiCreditService $credits, private AiClient $ai)
    {
    }

    /** The tier wall: the analyses are Anee's, and Anee comes with Libre + Anee and up. */
    private function guardTier(): void
    {
        if (! \App\Support\Tier::farmCan('aiAnalyses')) {
            \App\Support\Tier::farmDenyFor('aiAnalyses', 'The What to Plant analysis comes with {plan}, and with every plan above it.');
        }
    }

    public function page()
    {
        $this->guardTier();
        return view('what-to-plant.index');
    }

    /** Everything the wizard needs, plus the standing price. */
    public function options()
    {
        $farmerCountry = \App\Support\Region::code();
        $payer = $this->payer();
        $settings = AiSetting::current();
        $canUse = $payer->canUseAi() && $settings->isUsable();

        // The next twelve months, so "when do you want to start" is a tap.
        $months = [];
        $cursor = now('Asia/Manila')->startOfMonth();
        for ($i = 0; $i < 12; $i++) {
            $months[] = ['key' => $cursor->format('Y-m'), 'label' => $cursor->format('F Y')];
            $cursor = $cursor->addMonth();
        }

        return response()->json(['success' => true, 'message' => 'ok', 'data' => [
            'soils' => self::SOILS,
            'phLevels' => self::PH_LEVELS,
            'waterLooks' => self::WATER_LOOKS,
            'soilExtras' => self::SOIL_EXTRAS,
            'lays' => self::LAYS,
            'elevations' => self::ELEVATIONS,
            'suns' => self::SUNS,
            'labors' => self::LABORS,
            'budgets' => self::BUDGETS,
            'markets' => self::MARKETS,
            'priorities' => self::PRIORITIES,
            'families' => self::FAMILIES,
            // The whole crop book, in the farmer's words; the page hides the
            // temperate ones (`intl`) while the FIELD is in the Philippines.
            'crops' => collect(\App\Support\CropCatalog::CROPS)->map(fn ($c, $key) => [
                'key' => $key,
                'label' => \App\Support\CropCatalog::label($key),
                'icon' => $c['icon'] ?? '🌱',
                'group' => $c['group'] ?? 'Other',
                'maturity' => $c['maturity'] ?? null,
                'perennial' => \App\Support\CropCatalog::isPerennial($key),
                'intl' => ! empty($c['intl']),
            ])->values(),
            'waters' => self::WATERS,
            'aims' => self::AIMS,
            'problems' => self::PROBLEMS,
            'months' => $months,
            'country' => $farmerCountry,
            // One price for any number of crops named (App\Support\AiPricing): the engine's quote at the most a run can name.
            'quote' => $canUse ? (float) AiPricing::credits('what', ['crops' => self::PRICE_CROPS]) : null,
            'aneeFace' => $settings->faceUrl(),
            'balance' => round($this->credits->balance($payer->id), 2),
            'unlimited' => $this->credits->unlimited((int) $payer->id),
            'canUse' => $canUse,
            'whyNot' => $canUse ? null
                : ($settings->isUsable()
                    ? Tier::aneeNeeds($payer)
                    : 'Anee is not switched on yet. Please check back soon.'),
        ]]);
    }

    /** Run the analysis — the sister's job walk, question swapped. */
    public function generate(Request $request)
    {
        $this->guardTier();
        $payer = $this->payer();
        $settings = AiSetting::current();
        if (! $payer->canUseAi() || ! $settings->isUsable()) {
            return $this->json(false, $payer->canUseAi()
                ? 'Anee is not switched on yet. Please check back soon.'
                : Tier::aneeNeeds($payer, 'The analysis'), [], 403);
        }

        $v = Validator::make($request->all(), [
            'location' => 'required|string|max:160',
            'country' => 'nullable|string|size:2',
            'startMonth' => 'required|date_format:Y-m',
            'soil' => 'required|in:' . implode(',', array_keys(self::SOILS)),
            'water' => 'required|in:' . implode(',', array_keys(self::WATERS)),
            'aim' => 'required|in:' . implode(',', array_keys(self::AIMS)),
            'area' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:400',
            'ph' => 'nullable|in:' . implode(',', array_keys(self::PH_LEVELS)),
            'phValue' => 'nullable|string|max:24',
            'soilExtra' => 'nullable',
            'soilExtra.*' => 'string|max:24',
            // The two pick-many answers arrive as lists (an older page may still send one key).
            'waterLook' => 'nullable',
            'waterLook.*' => 'string|max:24',
            'lay' => 'nullable|in:' . implode(',', array_keys(self::LAYS)),
            'elevation' => 'nullable|in:' . implode(',', array_keys(self::ELEVATIONS)),
            'sun' => 'nullable|in:' . implode(',', array_keys(self::SUNS)),
            'prevCrop' => 'nullable|string|max:120',
            'grewWell' => 'nullable|string|max:160',
            'labor' => 'nullable|in:' . implode(',', array_keys(self::LABORS)),
            'budget' => 'nullable|in:' . implode(',', array_keys(self::BUDGETS)),
            'market' => 'nullable',
            'market.*' => 'string|max:24',
            'problems' => 'nullable|array',
            'problems.*' => 'string|in:' . implode(',', array_keys(self::PROBLEMS)),
            // Crops the farmer has in mind (catalogue keys, plus free words) and
            // what matters to them, in their order.
            'cropsAsked' => 'nullable|array|max:8',
            'cropsAsked.*' => 'string|max:40',
            'cropsOther' => 'nullable|string|max:160',
            'priorities' => 'nullable|array|max:8',
            'priorities.*' => 'string|max:24',
            // Families left out — never all of them.
            'exclude' => 'nullable|array',
            'exclude.*' => 'string|max:24',
            // The field in detail (App\Support\FieldProfile), optional.
            'fieldProfile' => 'nullable|array',
            'fieldProfileFrom' => 'nullable|integer',
            // The lot it is for (partials/farm-lots, 2026-10-16).
            'lotId' => 'nullable|integer',
            'lotName' => 'nullable|string|max:120',
        ]);
        if ($v->fails()) {
            return $this->json(false, $v->errors()->first(), ['errors' => $v->errors()], 422);
        }
        if (count(self::picks(self::FAMILIES, $request->input('exclude'))) >= count(self::FAMILIES)) {
            return $this->json(false, 'Keep at least one crop group. You left out all of them.', [], 422);
        }

        /* The price the page showed is the price charged: one price for any
           number of crops named. A page that sends the quote for its own
           count (picks plus the farmer's own words) must match it. */
        $named = count((array) $request->input('cropsAsked', []))
            + count(array_filter(array_map('trim', explode(',', (string) $request->input('cropsOther', '')))));
        $quote = AiPricing::quote('what', ['crops' => $named]);
        $price = AiPricing::agreed($request, $quote, AiPricing::credits('what', ['crops' => self::PRICE_CROPS]));
        if ($price === null) {
            return $this->json(false, 'This analysis now costs ' . $quote['credits'] . ' credits. Please run it again.', ['quote' => $quote['credits']], 409);
        }
        $balance = $this->credits->balance($payer->id);
        if ($balance < $price && ! $this->credits->unlimited($payer->id)) {
            return $this->json(false, 'You need ' . $price . ' credits for this analysis and have '
                . number_format((int) floor($balance)) . '.',
                ['outOfCredits' => true], 402);
        }

        // One in flight at a time — a double press must not buy two.
        $standing = DB::table('as_plant_analyses')->where('userId', Auth::id())
            ->where('kind', 'what')
            ->where('status', 'pending')->where('deleteStatus', 1)
            ->where('created_at', '>', now()->subMinutes(10))
            ->orderByDesc('id')->first();
        if ($standing) {
            return $this->json(true, 'Already working on it.', ['pending' => true, 'id' => $standing->id]);
        }

        $p = $this->params($request);
        // A field in another country than the farmer's: Anee is told so in
        // her own instructions, or she declines for being "set up" at home.
        $settings = $settings->forField($p['country']);
        $title = 'What to plant · ' . \Illuminate\Support\Carbon::parse($p['startMonth'] . '-01')->format('M Y')
            . ' · ' . $p['location'] . ($p['country'] !== \App\Support\Region::code() ? ', ' . \App\Support\Region::name($p['country']) : '');
        $id = DB::table('as_plant_analyses')->insertGetId([
            'farmOwnerId' => \App\Support\FarmShelf::stamp(),
            'userId' => Auth::id(),
            'kind' => 'what',
            'title' => mb_substr($title, 0, 190),
            'params' => json_encode($p),
            'report' => json_encode(new \stdClass),
            'credits' => 0,
            'status' => 'pending',
            'deleteStatus' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $prompt = $this->prompt($p);
        // Real yields and farmgate prices from the web first (2026-10-17, the owner: "we need real people data").
        $research = $this->researchPrompt($p);
        // The field in detail is kept for the next analysis, named after the
        // place. A lot already keeps its own answers: saved again here, its
        // six month check would start over without anyone checking it.
        if (empty($p['lotId'])) {
            FieldProfile::keepFor((int) $payer->id, (array) ($p['fieldProfile'] ?? []), $p['location'], null, $request->input('fieldProfileFrom'));
        }

        if (function_exists('fastcgi_finish_request')) {
            ignore_user_abort(true);
            @set_time_limit(0);
            response()->json(['success' => true, 'message' => 'Working…', 'data' => [
                'pending' => true, 'id' => $id,
            ]])->send();
            fastcgi_finish_request();
            $this->runJob($id, (int) $payer->id, $settings, $prompt, $price, $named, $research, $p);
            exit;
        }

        @set_time_limit(420);
        $this->runJob($id, (int) $payer->id, $settings, $prompt, $price, $named, $research, $p);

        return $this->jobState($id);
    }

    /** The key parts of a town's month risk: a Philippine place the hazard book knows. Null elsewhere (written every run). */
    private static function riskParts(array $p): ?array
    {
        if (($p['country'] ?? \App\Support\Region::HOME) !== \App\Support\Region::HOME || trim((string) ($p['location'] ?? '')) === '') {
            return null;
        }
        $rk = \App\Support\ClimateRecord::placeKey((string) $p['location'], 'PH');

        return isset($rk['where']) ? ['place' => (string) ($rk['townKey'] ?? $rk['key'])] : null;
    }

    /** The town's kept month risk (twelve rows), or null. */
    private static function keptMonthRisk(array $p): ?array
    {
        $parts = self::riskParts($p);
        $k = $parts ? \App\Support\OutlookShelf::get('what.risk', $parts, false) : null;

        return $k && count((array) ($k['monthRisk'] ?? [])) === 12 ? array_values($k['monthRisk']) : null;
    }

    /** The kept month risk into a report written without it, or a written one kept. */
    private static function withMonthRisk(array $report, array $p): array
    {
        $parts = self::riskParts($p);
        if (! $parts) {
            return $report;
        }
        if (count((array) ($report['monthRisk'] ?? [])) !== 12) {
            if ($k = self::keptMonthRisk($p)) {
                $report['monthRisk'] = $k;
                $report['monthRiskKept'] = true;
            }

            return $report;
        }
        \App\Support\OutlookShelf::put('what.risk', $parts, ['monthRisk' => array_values($report['monthRisk'])], false, (string) $parts['place']);

        return $report;
    }

    /** The model call and the charge, off the request's clock. */
    private function runJob(int $id, int $payerId, AiSetting $settings, string $prompt, int $price, int $named, string $research = '', array $p = []): void
    {
        /* The heartbeat: before every call to the model the row says which
         * phase it is in and touches updated_at, so the page can move its
         * bar and jobState can tell a killed job from a slow one. */
        $beat = function (string $phase, int $try = 1) use ($id): void {
            DB::table('as_plant_analyses')->where('id', $id)->where('status', 'pending')->update([
                'report' => json_encode(['phase' => $phase, 'try' => $try]),
                'updated_at' => now(),
            ]);
        };
        try {
            // Up to twenty picks plus the farmer's own (twenty since 2026-10-16, the
            // owner; ten before), each with its harvest and six fits, and twelve
            // months of risk. Ten took 5,000 to 8,700 tokens out with the thinking;
            // ten more add about 2,300, and each crop the farmer names about 230.
            // The research first (the web open, real harvests and farmgate prices), then the ranking with its notes.
            // The brief is the place's and the month's, not the field's: kept for the next farmer of the same case (2026-10-18).
            $shelf = ['kind' => 'what', 'scope' => mb_substr((string) ($p['location'] ?? '') . ' · ' . ($p['startMonth'] ?? ''), 0, 250)];
            $result = $research !== ''
                ? $this->ai->researchThenJson($settings, $research, $prompt, 18000, fn (string $t) => $this->parseReport($t), $beat, 4000, $shelf)
                : $this->ai->askForJson($settings, $prompt, 18000, fn (string $t) => $this->parseReport($t), ['onPhase' => $beat]);
            $report = $result['data'];
            if ($report === null) {
                \Illuminate\Support\Facades\Log::warning('what-to-plant: unparsable answer', [
                    'head' => mb_substr((string) $result['text'], 0, 400),
                ]);
                throw new \RuntimeException($result['error'] ?? 'The analysis could not be read. Nothing was charged. Please try again.');
            }
            // The town's month by month risk (OutlookShelf 'what.risk', 2026-10-19): a run that was given the kept one
            // gets it back in the report; one that wrote it keeps it for the next farmer there.
            $report = self::withMonthRisk($report, $p);

            // The price agreed when the run began.
            $charged = (float) $price;
            $row = DB::table('as_plant_analyses')->where('id', $id)->first();
            $p = json_decode((string) ($row->params ?? '[]'), true) ?: [];
            $note = AiUsage::record('what', (int) $row->userId, $payerId, $id, $settings, $result, (int) $charged);
            $this->credits->chargeAllowingNegative($payerId, $charged,
                mb_substr('What to Plant analysis: ' . ($p['location'] ?? '') . $note, 0, 250));
            AiPricing::audit('what', $result, $charged, ['crops' => $named], $settings);

            DB::table('as_plant_analyses')->where('id', $id)->update([
                'report' => json_encode($report),
                'credits' => round($charged, 2),
                'status' => 'ready',
                'error' => null,
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
            DB::table('as_plant_analyses')->where('id', $id)->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'updated_at' => now(),
            ]);
        }
    }

    /** Where a job stands — polled by the page until ready or failed. */
    /**
     * A pending row is dead when its heart has not beaten for longer than
     * any one call to the model may take (the document timeout plus a
     * generous minute), or when it is simply too old. Killed processes
     * write nothing, so this is the only way to tell.
     */
    private function dead(object $r): bool
    {
        $beatAt = \Illuminate\Support\Carbon::parse($r->updated_at ?: $r->created_at);
        $quiet = \App\Services\AiClient::TIMEOUT_DOCUMENT + 60;

        return $beatAt->lt(now()->subSeconds($quiet))
            || \Illuminate\Support\Carbon::parse($r->created_at)->lt(now()->subMinutes(20));
    }

    public function jobState(int $id)
    {
        $r = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))
            ->where('id', $id)->where('kind', 'what')->where('deleteStatus', 1)->first();
        if (! $r) {
            return $this->json(false, 'That analysis is gone.', [], 404);
        }
        if ($r->status === 'pending') {
            if ($this->dead($r)) {
                $why = \Illuminate\Support\Carbon::parse($r->created_at)->lt(now()->subMinutes(20))
                    ? 'The analysis took too long and was stopped. Nothing was charged. Please try again.'
                    : 'The analysis was stopped halfway because the server restarted. Nothing was charged. Please run it again.';
                DB::table('as_plant_analyses')->where('id', $id)->where('status', 'pending')->update([
                    'status' => 'failed', 'deleteStatus' => 0,
                    'error' => $why,
                    'updated_at' => now(),
                ]);

                return $this->json(false, $why, ['status' => 'failed'], 422);
            }
            $beat = json_decode((string) $r->report, true) ?: [];

            return $this->json(true, 'Working…', [
                'pending' => true, 'id' => (int) $r->id, 'status' => 'pending',
                'phase' => (string) ($beat['phase'] ?? 'start'),
                'try' => (int) ($beat['try'] ?? 1),
                'since' => (int) max(0, now()->diffInSeconds(\Illuminate\Support\Carbon::parse($r->created_at), true)),
                // Seconds since the job last spoke: the page's own hang check.
                'beatAgo' => (int) max(0, now()->diffInSeconds(\Illuminate\Support\Carbon::parse($r->updated_at ?: $r->created_at), true)),
            ]);
        }
        if ($r->status === 'failed') {
            DB::table('as_plant_analyses')->where('id', $id)->update(['deleteStatus' => 0, 'updated_at' => now()]);

            return $this->json(false, $r->error ?: 'The analysis failed and nothing was charged. Please try again.', ['status' => 'failed'], 422);
        }

        $params = json_decode($r->params, true) ?: [];

        return $this->json(true, 'Analysis ready.', [
            'status' => 'ready',
            'savedId' => (int) $r->id,
            'report' => self::withMarket(self::withVarieties(json_decode($r->report, true) ?: [], $params), $params),
            'params' => $params,
            'charged' => (float) $r->credits,
            'balance' => round($this->credits->balance($this->payer()->id), 2),
        ] + self::fieldDetail(json_decode($r->params, true) ?: []));
    }

    public function list(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $per = 20;
        $rows = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))
            ->where('kind', 'what')
            ->where('deleteStatus', 1)->where('status', 'ready')->orderByDesc('id')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . $q . '%')->orWhere('description', 'like', '%' . $q . '%')->orWhere('tags', 'like', '%' . $q . '%')))
            ->skip(($page - 1) * $per)->take($per + 1)
            ->get(['id', 'userId', 'title', 'description', 'tags', 'credits', 'created_at']);
        $hasMore = $rows->count() > $per;
        $rows = $rows->take($per);

        return $this->json(true, 'ok', ['page' => $page, 'hasMore' => $hasMore, 'q' => $q, 'rows' => $rows->map(fn ($r) => [
            'id' => $r->id,
            'title' => $r->title,
            'description' => $r->description,
            'tags' => array_values(array_filter((array) (json_decode((string) ($r->tags ?? ''), true) ?: []), 'is_string')),
            'credits' => (float) $r->credits,
            'at' => \App\Support\FarmShelf::dated($r->userId ?? null, \Illuminate\Support\Carbon::parse($r->created_at)->format('M j, Y')),
        ])->values()]);
    }

    /** The lot's answers explained, for the phone app, which draws them itself. */
    private static function fieldDetail(array $params): array
    {
        return \App\Support\Mobile\Mobile::on() ? ['detail' => \App\Support\Mobile\MobileScreens::explained($params['fieldProfileSaid'] ?? [])] : [];
    }

    public function one(int $id)
    {
        $r = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))
            ->where('id', $id)->where('kind', 'what')
            ->where('deleteStatus', 1)->where('status', 'ready')->first();
        if (! $r) {
            return $this->json(false, 'That analysis is gone.', [], 404);
        }

        $params = json_decode($r->params, true) ?: [];

        return $this->json(true, 'ok', [
            'id' => $r->id,
            'title' => $r->title,
            'params' => $params,
            'report' => self::withMarket(self::withVarieties(json_decode($r->report, true) ?: [], $params), $params),
            'credits' => (float) $r->credits,
        ] + self::fieldDetail(json_decode($r->params, true) ?: []));
    }

    /**
     * Each crop of a report with the registered varieties that fit the field
     * (2026-10-14): its top three from anee.io's variety records, how many are
     * on file, the crop's finder, and the crop key for Variety Research. Plain
     * arithmetic on the records (App\Support\VarietyBook), done on every
     * read, so reports written before the records get them too.
     */
    public static function withVarieties(array $report, array $p): array
    {
        $B = \App\Support\VarietyBook::class;
        if (! VarietyAnalysisController::onRecord($p)) {
            return $report;   // the records are the Philippines' registry
        }
        $island = $B::island($p['location'] ?? '');
        $problems = array_values(array_filter((array) ($p['problems'] ?? []), 'is_string'));
        $soilExtra = self::picks(self::SOIL_EXTRAS, $p['soilExtra'] ?? null);
        if (array_intersect($soilExtra, ['saline', 'salt', 'salty'])) {
            $problems[] = 'sea';
        }
        $month = (int) substr((string) ($p['startMonth'] ?? ''), 5, 2);
        $add = function ($x) use ($B, $island, $problems, $p, $month) {
            if (! is_array($x)) {
                return $x;
            }
            $key = $B::cropKeyFor((string) ($x['crop'] ?? ''));
            $rows = $key ? $B::rows($key) : [];
            if (! $rows) {
                return $x;
            }
            $m = (int) ($x['plantMonth'] ?? $month);
            $case = [
                'island' => $island,
                'envs' => $B::envsFor($key, $problems, $p['water'] ?? null, $p['elevation'] ?? null),
                'elevation' => $p['elevation'] ?? null,
                'season' => $m ? (($m >= 5 && $m <= 10) ? 'wet' : 'dry') : null,
                'problems' => $problems,
            ];
            $x['varieties'] = [
                'cropKey' => $key,
                'count' => count($rows),
                'finder' => $B::finderUrl($key),
                'top' => array_map(fn ($r) => $B::brief($r), $B::candidates($key, $case, 3)),
            ];

            return $x;
        };
        foreach (['recommendations', 'surprises'] as $k) {
            if (! empty($report[$k]) && is_array($report[$k])) {
                $report[$k] = array_map($add, $report[$k]);
            }
        }
        if (! empty($report['topPick']) && is_array($report['topPick'])) {
            $report['topPick'] = $add($report['topPick']);
        }

        return $report;
    }

    /**
     * Each crop of a report with its market (2026-10-27, the owner: "add it as a consideration or factor in ...
     * what to plant analysis for the timing of the market price as well as the market price if its an expensive
     * crop"): its farmgate price lately at the field's province (else region, else country), where its harvest
     * month sits against its year, its best and glut months, and how dear it is among crops. Light arithmetic on
     * the price shelf (App\Support\MarketBook::briefs), done on read, so earlier reports get it too.
     */
    public static function withMarket(array $report, array $p): array
    {
        if (! class_exists(\App\Support\MarketBook::class) || ($p['country'] ?? 'PH') !== 'PH') {
            return $report;
        }
        try {
            $keyOf = fn ($x) => is_array($x) ? \App\Support\VarietyBook::cropKeyFor((string) ($x['crop'] ?? '')) : null;
            $all = array_merge((array) ($report['recommendations'] ?? []), (array) ($report['surprises'] ?? []), [(array) ($report['topPick'] ?? [])]);
            $keys = array_values(array_unique(array_filter(array_map($keyOf, $all))));
            $briefs = $keys ? \App\Support\MarketBook::briefs($keys, (string) ($p['location'] ?? '')) : [];
            if (! $briefs) {
                return $report;
            }
            $add = function ($x) use ($keyOf, $briefs) {
                $k = $keyOf($x);
                $b = $k ? ($briefs[$k] ?? null) : null;
                if (! $b) {
                    return $x;
                }
                $m = (int) ($x['harvestMonth'] ?? 0);
                $x['market'] = ['p' => $b['avg12'], 'unit' => $b['unit'], 'place' => $b['place'], 'best' => $b['best'], 'worst' => $b['worst'], 'store' => $b['store'],
                    'harvest' => $m >= 1 && $m <= 12 ? round($b['season'][$m - 1] - 1, 3) : null, 'rank' => $b['rank']['pct'] ?? null,
                    'url' => \Illuminate\Support\Facades\Route::has('market.page') ? route('market.page', ['crop' => \App\Support\MarketBook::cropOf($k)]) : null];

                return $x;
            };
            foreach (['recommendations', 'surprises'] as $k) {
                if (! empty($report[$k]) && is_array($report[$k])) {
                    $report[$k] = array_map($add, $report[$k]);
                }
            }
            if (! empty($report['topPick']) && is_array($report['topPick'])) {
                $report['topPick'] = $add($report['topPick']);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $report;
    }

    /** What Anee reads when a what-to-plant report is attached. */
    public static function contextFor(int $id, int $userId): ?array
    {
        $r = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine($userId))
            ->where('id', $id)->where('kind', 'what')
            ->where('deleteStatus', 1)->where('status', 'ready')->first();
        if (! $r) {
            return null;
        }
        $report = json_decode($r->report, true) ?: [];
        $params = json_decode($r->params, true) ?: [];
        $problems = collect($params['problems'] ?? [])->map(fn ($k) => self::PROBLEMS[$k] ?? $k)->implode('; ');
        $top = $report['topPick'] ?? [];
        $text = "\n\n--- ATTACHED: What-to-plant analysis (the farmer generated this earlier; treat it as shared context) ---\n"
            . 'Case: ' . $r->title . "\n"
            . 'Ground: soil ' . (self::SOILS[$params['soil'] ?? ''] ?? '') . '; water ' . (self::WATERS[$params['water'] ?? ''] ?? '')
            . (($params['ph'] ?? 'unsure') !== 'unsure' ? '; pH ' . (self::PH_LEVELS[$params['ph']] ?? '') : '')
            . (($extras = self::picks(self::SOIL_EXTRAS, $params['soilExtra'] ?? null)) ? '; soil ' . collect($extras)->map(fn ($k) => self::SOIL_EXTRAS[$k])->implode(', ') : '')
            . (($looks = self::picks(self::WATER_LOOKS, $params['waterLook'] ?? null)) ? '; water looks ' . collect($looks)->map(fn ($k) => self::WATER_LOOKS[$k])->implode(', ') : '')
            . (($outlets = self::picks(self::MARKETS, $params['market'] ?? null)) ? '; sells to ' . collect($outlets)->map(fn ($k) => self::MARKETS[$k])->implode(', ') : '')
            . '; aim ' . (self::AIMS[$params['aim'] ?? ''] ?? '') . ($params['area'] ?? null ? '; area ' . $params['area'] : '') . "\n"
            . 'Troubles considered: ' . ($problems ?: 'none') . "\n"
            . FieldProfile::promptLine((array) ($params['fieldProfile'] ?? []), null, '')
            . (! empty($params['priorities']) ? 'What matters to the farmer, most first: ' . collect(self::ordered($params['priorities']))->map(fn ($k) => explode(' — ', self::PRIORITIES[$k])[0])->implode(' > ') . "\n" : '')
            . (! empty($params['cropsAsked']) || ! empty($params['cropsOther']) ? 'Crops the farmer had in mind: ' . collect($params['cropsAsked'] ?? [])->map(fn ($k) => \App\Support\CropCatalog::label($k))->push($params['cropsOther'] ?? '')->filter()->implode('; ') . "\n" : '')
            . 'Top pick: ' . ($top['crop'] ?? '') . ' (' . ($top['category'] ?? '') . ') — ' . ($top['why'] ?? '') . "\n"
            . 'Ranked: ' . collect($report['recommendations'] ?? [])->map(fn ($x) => ($x['rank'] ?? '') . '. ' . ($x['crop'] ?? '') . ' [' . ($x['category'] ?? '') . '] score ' . ($x['score'] ?? '')
                . (! empty($x['farmerAsked']) ? ' (the farmer\'s own)' : '')
                . (! empty($x['daysToHarvest']) ? ', harvest in ~' . (int) $x['daysToHarvest'] . ' days' . (! empty($x['harvestWindow']) ? ' (' . $x['harvestWindow'] . ')' : '') : '')
                . (isset($x['harvestRisk']['score']) ? ', harvest-day risk ' . (int) $x['harvestRisk']['score'] . '/100' . (! empty($x['harvestRisk']['kind']) && $x['harvestRisk']['kind'] !== 'none' ? ' ' . $x['harvestRisk']['kind'] : '') : ''))->implode(' | ') . "\n"
            . (! empty($params['exclude']) ? 'Families the farmer left out: ' . collect(self::picks(self::FAMILIES, $params['exclude']))->map(fn ($k) => self::FAMILY_CATEGORY[$k])->implode(', ') . "\n" : '')
            . (! empty($report['surprises']) ? 'Surprises (unusual here, but argued for): ' . collect($report['surprises'])->map(fn ($x) => ($x['crop'] ?? '') . ' — ' . ($x['why'] ?? ''))->implode(' | ') . "\n" : '')
            . 'Better avoided: ' . collect($report['avoid'] ?? [])->map(fn ($x) => ($x['crop'] ?? '') . ' — ' . ($x['why'] ?? ''))->implode(' | ') . "\n"
            . 'Summary: ' . ($report['summary'] ?? '') . "\n"
            . 'Stated confidence: ' . ($report['confidence'] ?? '') . '; data gaps: ' . collect($report['dataGaps'] ?? [])->implode('; ')
            . "\n--- END OF ATTACHED ANALYSIS ---\n";

        return ['title' => $r->title, 'text' => $text];
    }

    public function destroy(int $id)
    {
        DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))->where('id', $id)
            ->where('kind', 'what')
            ->update(['deleteStatus' => 0, 'updated_at' => now()]);

        return $this->json(true, 'Moved to the Trash. Restore it from the Trash for 30 days.');
    }

    /** Rename a saved analysis and describe it in your own words. */
    public function meta(\Illuminate\Http\Request $request)
    {
        $title = trim((string) $request->input('title'));
        if ($title === '' || mb_strlen($title) > 191) {
            return $this->json(false, 'Give it a name up to 191 characters.', [], 422);
        }
        $description = trim((string) $request->input('description'));
        $updated = DB::table('as_plant_analyses')
            ->where(\App\Support\FarmShelf::mine(Auth::id()))
            ->where('kind', 'what')
            ->where('id', (int) $request->input('id'))
            ->where('deleteStatus', 1)
            ->update([
                'title' => $title,
                'description' => $description !== '' ? mb_substr($description, 0, 2000) : null,
                'tags' => json_encode(\App\Http\Controllers\UserTagController::tidy($request->input('tags', []))),
                'updated_at' => now(),
            ]);
        if (! $updated) {
            return $this->json(false, 'That analysis is not in your saved list.', [], 404);
        }

        return $this->json(true, 'Analysis updated.', ['title' => $title, 'description' => $description ?: null]);
    }

    /* ------------------------------------------------------------ helpers */

    private function payer(): User
    {
        $payerId = WorkerContext::effectiveOwnerId();

        return $payerId === (int) Auth::id() ? Auth::user() : (User::find($payerId) ?? Auth::user());
    }

    /**
     * A pick-many answer as a clean list of the table's keys: takes a list or
     * a single key (an older page, an older saved row), drops anything
     * unknown and the "unsure" key, keeps the farmer's order.
     */
    public static function picks(array $table, mixed $v): array
    {
        $out = [];
        foreach ((array) $v as $k) {
            $k = (string) $k;
            if ($k !== 'unsure' && isset($table[$k]) && ! in_array($k, $out, true)) {
                $out[] = $k;
            }
        }

        return $out;
    }

    /**
     * The priorities in the farmer's order: the known keys they sent, first
     * to last, then any they left out in the default order.
     */
    public static function ordered(mixed $v): array
    {
        $out = self::picks(self::PRIORITIES, $v);
        foreach (array_keys(self::PRIORITIES) as $k) {
            if (! in_array($k, $out, true)) {
                $out[] = $k;
            }
        }

        return $out;
    }

    private function params(Request $request): array
    {
        $country = \App\Support\Region::valid($request->input('country')) ?: \App\Support\Region::code();
        // The crops the farmer named must be ones the FIELD's country grows.
        $book = \App\Support\Region::as($country, fn () => \App\Support\CropCatalog::visible());

        return [
            'location' => trim((string) $request->input('location')),
            // The lot it is for (partials/farm-lots, 2026-10-16): named on the report.
            'lotId' => $request->filled('lotId') ? (int) $request->input('lotId') : null,
            'lotName' => mb_substr(trim((string) $request->input('lotName', '')), 0, 120) ?: null,
            'country' => $country,
            'cropsAsked' => self::picks($book, $request->input('cropsAsked')),
            'exclude' => self::picks(self::FAMILIES, $request->input('exclude')),
            'cropsOther' => trim((string) preg_replace('/\s+/', ' ', (string) $request->input('cropsOther', ''))),
            'priorities' => self::ordered($request->input('priorities')),
            'startMonth' => (string) $request->input('startMonth'),
            'soil' => (string) $request->input('soil'),
            'water' => (string) $request->input('water'),
            'aim' => (string) $request->input('aim'),
            'area' => trim((string) $request->input('area', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'problems' => array_values((array) $request->input('problems', [])),
            // The extra signals, each optional; an unknown reads as "not sure".
            'ph' => array_key_exists((string) $request->input('ph'), self::PH_LEVELS) ? (string) $request->input('ph') : 'unsure',
            // A tested pH as the farmer wrote it: one reading or a range ("5.5–6.2").
            'phValue' => $request->filled('phValue') ? trim((string) preg_replace('/\s+/', ' ', (string) $request->input('phValue'))) : null,
            'soilExtra' => self::picks(self::SOIL_EXTRAS, $request->input('soilExtra')),
            'waterLook' => self::picks(self::WATER_LOOKS, $request->input('waterLook')),
            'lay' => array_key_exists((string) $request->input('lay'), self::LAYS) ? (string) $request->input('lay') : null,
            'elevation' => array_key_exists((string) $request->input('elevation'), self::ELEVATIONS) ? (string) $request->input('elevation') : null,
            'sun' => array_key_exists((string) $request->input('sun'), self::SUNS) ? (string) $request->input('sun') : null,
            'prevCrop' => trim((string) $request->input('prevCrop', '')),
            'grewWell' => trim((string) $request->input('grewWell', '')),
            'labor' => array_key_exists((string) $request->input('labor'), self::LABORS) ? (string) $request->input('labor') : null,
            'budget' => array_key_exists((string) $request->input('budget'), self::BUDGETS) ? (string) $request->input('budget') : null,
            'market' => self::picks(self::MARKETS, $request->input('market')),
        ] + FieldProfile::forParams(FieldProfile::fromInput($request->input('fieldProfile'), null));
    }

    /** The question, spelled out so the answer is bounded and honest. */
    private function prompt(array $p): string
    {
        $start = \Illuminate\Support\Carbon::parse($p['startMonth'] . '-01')->format('F Y');
        $soil = self::SOILS[$p['soil']] ?? $p['soil'];
        $water = self::WATERS[$p['water']] ?? $p['water'];
        $aim = self::AIMS[$p['aim']] ?? $p['aim'];
        $problems = collect($p['problems'])->map(fn ($k) => self::PROBLEMS[$k] ?? $k)->implode('; ') ?: 'none reported';
        $area = $p['area'] !== '' ? $p['area'] : 'not stated';
        $notes = $p['notes'] !== '' ? $p['notes'] : 'none';
        // The extra signals, in words; "not stated" where the farmer skipped one.
        $said = fn (array $table, ?string $k) => ($k && $k !== 'unsure' && isset($table[$k])) ? $table[$k] : 'not stated';
        $ph = $said(self::PH_LEVELS, $p['ph'] ?? null) . (($p['phValue'] ?? null) ? ' (tested: pH ' . $p['phValue'] . ')' : '');
        $saidMany = fn (array $table, mixed $v) => collect(self::picks($table, $v))->map(fn ($k) => $table[$k])->implode('; ') ?: 'not stated';
        $soilExtra = $saidMany(self::SOIL_EXTRAS, $p['soilExtra'] ?? null);
        // What the soil's chemistry means for the ranking, for what was given.
        $soilGuide = \App\Support\SoilConditions::guidance(\App\Support\SoilConditions::normalize(
            array_merge([($p['ph'] ?? 'unsure')], self::picks(self::SOIL_EXTRAS, $p['soilExtra'] ?? null))));
        $soilBlock = $soilGuide !== '' ? "- What that soil chemistry means (weigh it in every crop's score and why):\n" . $soilGuide . "\n" : '';
        $waterLook = $saidMany(self::WATER_LOOKS, $p['waterLook'] ?? null);
        $lay = $said(self::LAYS, $p['lay'] ?? null);
        $elevation = $said(self::ELEVATIONS, $p['elevation'] ?? null);
        $sun = $said(self::SUNS, $p['sun'] ?? null);
        $prevCrop = ($p['prevCrop'] ?? '') !== '' ? $p['prevCrop'] : 'not stated';
        $grewWell = ($p['grewWell'] ?? '') !== '' ? $p['grewWell'] : 'not stated';
        $labor = $said(self::LABORS, $p['labor'] ?? null);
        $budget = $said(self::BUDGETS, $p['budget'] ?? null);
        $market = $saidMany(self::MARKETS, $p['market'] ?? null);
        $enso = \App\Support\EnsoOutlook::forPrompt();
        $ensoBlock = $enso !== '' ? '- ' . $enso . "\n" : '';
        // The field's twenty years of measured weather and the province's kept risk tally (2026-10-18): monthRisk is read from them.
        $rk = \App\Support\ClimateRecord::placeKey((string) $p['location'], $p['country'] ?? null);
        // Built while the farmer's request waits: what the shelf keeps, no lookup.
        // The town's own twenty years of storms, floods, dry spells and heat when the hazard book knows it (2026-10-18, the hazard history agent's block), else the province's kept tally.
        $history = \App\Support\ClimateStore::wordsFor((string) $p['location'], null, null, [], false, false) . \App\Support\ClimateRecord::words($rk['townKey'] ?? $rk['key'], $rk['where'] ?? $rk['place'], false);
        // The field in detail, when the farmer gave it: one compact line.
        $fieldLine = FieldProfile::promptLine((array) ($p['fieldProfile'] ?? []));
        // The town's month by month risk, written once from its kept record and kept until the hazard book's next
        // refresh (2026-10-19, OutlookShelf 'what.risk'): given here instead of asked again, so the harvest risks agree with it.
        $keptRisk = self::keptMonthRisk($p);
        $riskShape = $keptRisk ? '' : '"monthRisk":[{"month":1,"storm":0,"flood":0,"drought":0,"heat":0,"frost":0}],';
        $riskRows = $keptRisk ? '' : "- monthRisk: exactly twelve rows, month 1 to 12.\n";
        $riskRule = $keptRisk
            ? '- monthRisk is already written for this place from the same record (each month: storm, flood, drought, heat, frost, 0-100): '
                . collect($keptRisk)->map(fn ($r) => date('M', mktime(0, 0, 0, (int) $r['month'], 1)) . ' ' . (int) $r['storm'] . '/' . (int) $r['flood'] . '/' . (int) $r['drought'] . '/' . (int) $r['heat'] . '/' . (int) $r['frost'])->implode('; ')
                . ". Leave monthRisk out of the JSON. Be consistent: a crop's harvestRisk must agree with it in its harvestMonth.\n"
            : <<<'RULE'
- monthRisk: twelve rows, January to December, each 0-100 for storm, flood, drought, heat and frost in the region named, from THE FIELD'S WEATHER RECORD above (twenty years, measured: heavy rain years for flood, storm gust years and the kept cyclone tally for storm, THE PLACE'S HAZARD HISTORY's month tally (the years a storm, a flood or a dry spell hit each month, measured near the town or reported for it) for storm, flood and drought, dry months and the El Niño shares for drought, hot days for heat) and the region's climatological normals — the chart under the ranking draws every crop's growing bar and harvest against it. Be consistent: a crop's harvestRisk must agree with monthRisk in its harvestMonth.

RULE;

        // The FIELD's country, which may not be the farmer's: its name, its
        // weather authority, its crops; the language stays the farmer's.
        $fc = $p['country'] ?? \App\Support\Region::code();
        $fieldPH = $fc === \App\Support\Region::HOME;
        $countryName = \App\Support\Region::name($fc);
        $met = \App\Support\Region::as($fc, fn () => \App\Support\Region::agency('met'));
        $climateRule = $fieldPH
            ? 'PAGASA climatological normals for the region named (wet/dry timing, typhoon seasonality)'
            : 'the climatological normals for the region named as published by ' . $met . ' (frost dates and growing-season length where they apply, rainfall and temperature timing, the severe-weather season)';

        // The crops the app itself knows for the FIELD's country: at home the
        // 85 Philippine crops and none of the temperate staples, abroad the
        // whole book. She picks from this pool, so a Philippine field is never
        // told to sow wheat and every pick has a calendar behind it.
        $book = \App\Support\Region::as($fc, fn () => \App\Support\CropCatalog::visible());
        // anee.io's variety records (2026-10-14), at home: how many varieties
        // of each crop are registered, and the spread of their days.
        $onFile = function (string $k) use ($fieldPH): string {
            $rows = $fieldPH ? \App\Support\VarietyBook::rows($k) : [];
            if (count($rows) < 2) {
                return '';
            }
            $days = array_filter(array_map(fn ($r) => $r['daysUnit'] === 'days' ? $r['days'] : null, $rows));

            return '; ' . count($rows) . ' varieties on record' . (count($days) >= 3 ? ', ' . (int) min($days) . ' to ' . (int) max($days) . ' d' : '');
        };
        $pool = implode(', ', array_map(
            fn (array $c, string $k) => (string) $c['label'] . (\App\Support\CropCatalog::isPerennial($k)
                ? ' [bears at ' . (int) ($c['bearingAt'] ?? 0) . ' months' . $onFile($k) . ']'
                : (! empty($c['maturity']) ? ' [' . (int) $c['maturity'] . ' d' . $onFile($k) . ']' : '')),
            $book, array_keys($book)
        ));
        // The registered varieties bred for this field's hard ground.
        $hard = [];
        if ($fieldPH) {
            $probs = (array) ($p['problems'] ?? []);
            $want = array_values(array_filter([
                in_array('sea', $probs, true) || array_intersect(self::picks(self::SOIL_EXTRAS, $p['soilExtra'] ?? null), ['saline', 'salt', 'salty']) ? 'saline' : null,
                in_array('floods', $probs, true) ? 'flood' : null,
                ($p['water'] ?? '') !== 'irrigated' ? 'drought' : null,
                ($p['elevation'] ?? '') === 'highland' ? 'cool' : null,
            ]));
            $words = ['saline' => 'salt tolerant', 'flood' => 'flood tolerant', 'drought' => 'drought or rainfed', 'cool' => 'cool highland'];
            // A variety bred for the ground, or rated tolerant of its stress in its registration trials (2026-10-18).
            $stressOf = ['saline' => 'salinity', 'flood' => 'submergence', 'drought' => 'drought', 'cool' => 'cold'];
            $tolerant = fn (array $r, string $w) => in_array((string) ($r['trials']['stress'][$stressOf[$w]] ?? ''), ['moderately tolerant', 'tolerant', 'highly tolerant'], true);
            foreach ($want as $w) {
                $n = count(array_filter(\App\Support\VarietyBook::rows('rice'), fn ($r) => in_array($w, $r['envs'], true) || ($w === 'drought' && array_intersect(['rainfed-tpr', 'rainfed-dsr', 'upland'], $r['envs'])) || $tolerant($r, $w)));
                if ($n) {
                    $hard[] = $n . ' registered ' . $words[$w] . ' rice varieties';
                }
            }
            // Corn on a dry or flooded field: the hybrids rated tolerant in their trials.
            foreach (['drought' => 'drought', 'flood' => 'submergence'] as $w => $stress) {
                if (in_array($w, $want, true)) {
                    $n = count(array_filter(\App\Support\VarietyBook::rows('corn_yellow'), fn ($r) => in_array((string) ($r['trials']['stress'][$stress] ?? ''), ['moderately tolerant', 'tolerant', 'highly tolerant'], true)));
                    if ($n) {
                        $hard[] = $n . ' registered ' . $words[$w] . ' corn varieties';
                    }
                }
            }
        }
        $hardLine = $hard ? '- Varieties on record bred for this ground: ' . implode('; ', $hard) . ". Where a crop has varieties bred for the field's hard ground, that lifts its fit.survival; say so in its why.\n" : '';
        // The area's typical soil from the soil atlas (2026-10-18, the soil atlas agent's block).
        $soilLine = '';
        if ($fieldPH && class_exists(\App\Support\SoilAtlas::class)) {
            try {
                // The land the lot was last cropped as (2026-10-19): a field last in corn reads the area's corn land, as
                // every module with a corn crop reads it (Malaybalay's corn land is strongly acid, its rice land is not).
                $landCrop = str_starts_with((string) ($p['fieldProfile']['prevCrop'] ?? ''), 'corn') ? 'corn' : null;
                $atlas = \App\Support\SoilAtlas::forWhere((string) $p['location'], $landCrop);
                if ($atlas && ($sw = \App\Support\SoilAtlas::words($atlas, 'short')) !== '') {
                    // The block says itself that it is typical for the area, not a test of this field.
                    $soilLine = $sw . "\n";
                    if (in_array(\App\Support\SoilAtlas::saltRisk($atlas), ['moderate', 'severe'], true)) {
                        $soilLine .= "- The coastal land of this town often holds salt (typical for the area, not a test of this field): favour salt tolerant crops, and say so.\n";
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // The market (2026-10-27, the owner): each crop's farmgate price lately at this field's province, its best and glut
        // months, where a harvest from this start lands, and how dear it is among crops, from the app's own records.
        $marketLines = $fieldPH && class_exists(\App\Support\MarketBook::class)
            ? \App\Support\MarketBook::poolLines(array_keys($book), (string) $p['location'], \Illuminate\Support\Carbon::parse($p['startMonth'] . '-01')->year * 12 + \Illuminate\Support\Carbon::parse($p['startMonth'] . '-01')->month - 1)
            : '';
        $marketBlock = $marketLines !== '' ? "- MARKET PRICES (the app's own farmgate price records for this province or its region; never name where they come from):\n" . $marketLines : '';
        // The crops the farmer has in mind, by the book's name, plus their own words.
        $askedNames = array_map(fn ($k) => (string) ($book[$k]['label'] ?? $k), self::picks($book, $p['cropsAsked'] ?? []));
        $asked = ($askedNames ? implode('; ', $askedNames) : '')
            . (($p['cropsOther'] ?? '') !== '' ? ($askedNames ? '; and in the farmer\'s own words: "' : 'in the farmer\'s own words: "') . $p['cropsOther'] . '"' : '');
        $asked = $asked !== '' ? $asked : 'none';
        // The families the farmer left out, in the report's own category words.
        $excluded = self::picks(self::FAMILIES, $p['exclude'] ?? []);
        $excludedLine = $excluded ? implode(', ', array_map(fn ($k) => self::FAMILY_CATEGORY[$k], $excluded)) : 'none — every family is in play';
        $familiesLeft = implode(', ', array_map(fn ($k) => self::FAMILY_CATEGORY[$k], array_diff(array_keys(self::FAMILIES), $excluded)));
        // What matters to the farmer, most first, with the weight each carries.
        $prio = self::ordered($p['priorities'] ?? null);
        $prioLine = implode('; ', array_map(fn ($k, $i) => ($i + 1) . '. ' . self::PRIORITIES[$k] . ' (weight ' . (count($prio) - $i) . ')', $prio, array_keys($prio)));
        $prioKeys = implode(', ', $prio);
        $realism = $fieldPH
            ? 'wheat, barley, oats, rye, apples, pears, cherries, plums, kiwi, blueberries, hops or any other temperate crop must not appear as a recommendation anywhere in the Philippines (the cool-highland exceptions such as Benguet strawberries, lettuce and cabbage only where the field is really up in that highland)'
            : 'coconut, lowland rice, sugarcane, mango, banana, papaya, cacao, coffee or any other tropical crop must not appear as a recommendation where the region named has frost and no season long enough for it; recommend them only where they are really grown commercially in that region';

        return <<<PROMPT
You are an agronomic decision-support analyst for farming in {$countryName}. The farmer asks WHAT to plant on the ground described below, starting around {$start}. Recommend the best-suited crops, ranked, drawn from across the families a farm in {$countryName} weighs: grains, vegetables, root crops, legumes, and fruit/tree crops — only crops actually grown and sold in {$countryName}, in the climate of the region named.

FACTS GIVEN
- Location as the farmer wrote it: {$p['location']}
- Planned start: {$start}
- Soil, as the farmer describes it: {$soil}
- Water: {$water}
- What the harvest is for: {$aim}
- Land area: {$area}
- Soil pH, as far as the farmer knows: {$ph}
- Sodium, salt or acid sulfate in the soil: {$soilExtra}
{$soilBlock}- The irrigation water, as it looks (every look the farmer ticked): {$waterLook}
- The lay of the land: {$lay}
- Elevation: {$elevation}
- Sunlight: {$sun}
- What grew there last: {$prevCrop}
- What has grown well there before: {$grewWell}
- Labor and machinery: {$labor}
- Budget for inputs: {$budget}
- Where the harvest would be sold (every outlet the farmer ticked): {$market}
- Field troubles the farmer reports: {$problems}
{$fieldLine}- The farmer's own notes: {$notes}
- Crops the farmer has in mind (each must be analysed and ranked, honestly): {$asked}
- Crop families the farmer does NOT want at all: {$excludedLine}. Families still in play: {$familiesLeft}.
- What matters most to the farmer, in their order, with the weight each carries in the score: {$prioLine}
{$ensoBlock}{$history}{$hardLine}{$soilLine}{$marketBlock}
GROUND RULES
- BE REALISTIC ABOUT THE PLACE. Recommend only crops that are actually grown commercially and sold in {$countryName}, and that really grow in the climate of the region and elevation named — the climate decides, not the wish list. Concretely: {$realism}. A crop that cannot grow in that climate is simply left out; it is not a recommendation and not padding for the avoid list.
- CANDIDATE POOL. Choose the top pick and every recommendation from these crops, which this app keeps a calendar for in {$countryName} (days to harvest in brackets, and where the app keeps variety records, how many varieties are registered and the spread of their days, so a crop's daysToHarvest can reflect its early and late varieties): {$pool}. If a crop that is genuinely important in the region named is missing from the pool, you may add it only when it is really grown commercially there, and you must say so in dataGaps.
- THE FARMER'S OWN CROPS. Every crop listed under "crops the farmer has in mind" must appear in recommendations with farmerAsked true, scored and ranked as honestly as your own picks: if it fits this ground poorly, say so plainly in its why and rank it low — never drop it, never flatter it. A name there that is not a real crop grown in {$countryName} goes in avoid instead, with the reason.
- THE FARMER'S PRIORITIES. Score every crop on the six fits (fit.profit, fit.survival, fit.ease, fit.speed, fit.market, fit.food, each 0-100 for THIS ground and farmer), then make score the weighted average of those six using the weights given above (the farmer's first priority weighs most). Rank by score. When a priority decided a placing, say so in the why.
- HARVEST DAY. A fine planting window is not enough: the crop must also come off the field safely. For every recommendation give plantMonth (1-12, the month its window opens), daysToHarvest (days from planting to first harvest for this crop in this climate, from its real maturity — for a tree crop, months to first bearing times 30), harvestWindow in words (e.g. "late February – mid March"), harvestMonth (1-12, when most of the harvest lands), and harvestRisk: what the region's climate typically does in that harvest month — floods, typhoons/storms, drought, heat, frost — as score 0-100 (0 = calm, 100 = a harvest very likely lost or delayed), kind (one of "flood", "storm", "drought", "heat", "frost", "none") and a note of at most 20 words. A crop whose harvest lands in the flood or typhoon peak must say so, and that risk must pull down fit.survival and the score.
{$riskRule}- Reason only from established knowledge: {$climateRule}, the soil-water behaviour implied by the described soil and troubles, each candidate crop's real agronomic needs and calendar, and typical {$countryName} market/home-use patterns for the stated aim. No invented prices, no yield promises.
- THE MARKET, from MARKET PRICES above when given: fit.profit and fit.market weigh each crop's price level (a dearer crop earns more a kilo, but only with a yield and costs that make sense here), the month its harvest lands from this start (a harvest in its glut months scores lower, one in its best months higher, and a crop that keeps can wait for a better month), and boom and bust. Say it briefly in a crop's why when it moved the pick (e.g. "harvest lands in March, its best month, about P52/kg"). These prices win over the research notes' prices.
- REAL HARVESTS AND PRICES: research notes gathered from the web just now follow at the end of this brief (what farmers in the province really harvest of each main crop, the latest farmgate prices, recent derbies). fit.profit and fit.market rest on them first, over memory: a crop real farmers there harvest well and sell at a fair farmgate price scores higher than one with a better textbook yield. Where a crop's why rests on a real figure, say it briefly with its year (e.g. "farmers here averaged 4.2 t/ha in the 2025 dry season, PSA"). A crop the notes say nothing about is scored from established knowledge, and not flattered.
- Read the extra signals as an agronomist would, and say in each "why" which ones moved the pick: soil pH sets which crops tolerate the ground (acid-tolerant vs lime-loving); the LOOK of the irrigation water is a clue — muddy/brown carries silt (fine for paddy, clogs drip), grayish carries fine silt, fine sand or volcanic ash as in lahar areas (it leaves a gray crust that seals the seedbed, wears pumps and clogs drip and sprinklers, so let it settle in a pond first; sand itself settles fast, so gray water that stays gray is mostly fine silt or ash), cloudy white or milky suggests suspended lime/minerals or fine clay (check salinity and hardness before drip or sensitive vegetables), greenish means algae and nutrient load (watch clogging and disease), salty taste or a white crust means salinity (favor salt-tolerant crops), a bad smell or oily film means contamination (avoid leafy vegetables eaten raw); the lay and elevation set drainage, cold and cloud; sunlight rules out sun-loving crops in shade; the previous crop sets rotation (do not repeat a family that shares its pests and diseases); labor, budget and the market decide whether a labor-heavy, input-heavy or perishable crop is realistic. A skipped signal is "not stated" — do not guess it; name it in dataGaps if it would have changed the ranking.
- EXCLUDED FAMILIES. A family the farmer does not want never appears in recommendations, topPick or surprises — not one crop of it. The family-coverage rule below applies only to the families still in play. The crops the farmer named themselves are exempt: they asked, so they are ranked.
- Cover the families still in play honestly: where root crops and tree crops are in play, at least one strong root crop and one perennial/tree option must be CONSIDERED — recommended if they fit, or placed in avoid with the reason if they do not.
- SURPRISE ME. Besides the ranking, offer zero to three crops the farmer would not usually think of for this place — not commonly planted in the region named, perhaps not in {$countryName} at all — that this ground, this climate and their priorities nonetheless honestly argue for: it must really grow in this exact climate and season, be grown commercially somewhere with a like climate, and have a use or a buyer here (for example soybean or sorghum on a Philippine lowland where everyone plants rice, or a tropical fruit in a frost-free corner of a temperate country). Prefer the pool; you may go outside it. It must still obey the realism rule and the excluded families, and it must not repeat a ranked crop. Say plainly in each why what makes it unusual here and why it would work. When nothing honest qualifies, return an empty surprises list — an empty list is better than a forced one.
- Where the given facts cannot answer something (soil test values, exact microclimate, market access), name it in dataGaps instead of guessing.
- Be scientific and neutral: no seed brands, no product recommendations, no marketing tone.
- Write every "why" in plain words a farmer reads easily. Plain text only: no emoji shortcodes (nothing like :anee-…:), no markdown.

Return ONLY a valid JSON object — no code fences, no commentary — in exactly this shape:
{"topPick":{"crop":"","category":"","why":"","window":"","daysToHarvest":0,"harvestWindow":"","harvestRisk":{"score":0,"kind":"none","note":""}},"recommendations":[{"rank":1,"crop":"","category":"","score":0,"farmerAsked":false,"window":"","plantMonth":0,"daysToHarvest":0,"harvestWindow":"","harvestMonth":0,"harvestRisk":{"score":0,"kind":"none","note":""},"fit":{"profit":0,"survival":0,"ease":0,"speed":0,"market":0,"food":0},"why":"","watch":""}],{$riskShape}"surprises":[{"crop":"","category":"","why":"","window":"","plantMonth":0,"daysToHarvest":0,"harvestWindow":"","harvestMonth":0,"harvestRisk":{"score":0,"kind":"none","note":""}}],"avoid":[{"crop":"","why":""}],"confidence":"moderate","dataGaps":[""],"summary":""}
Rules for the shape:
- surprises: zero to three, as defined above, each with the same harvest fields as a recommendation and a why of at most 45 words; [] when none.
- recommendations: TWENTY crops of your own choosing — the best twenty, even where the twentieth is only a modest fit, the score says how modest — plus every crop the farmer had in mind (so 20 + those), all in ONE ranking by score, best first, each with: category (one of "Grain", "Vegetable", "Root crop", "Legume", "Fruit / tree"), score 0-100 (the priority-weighted fit for THIS ground and start month), farmerAsked (true only for the farmer's own crops), window (when to plant it, specific — e.g. "mid May – early June"), plantMonth, daysToHarvest, harvestWindow, harvestMonth and harvestRisk as defined above, fit with all six numbers, why (≤ 35 words, grounded in the facts), watch (the one thing to watch for on this ground, ≤ 15 words). Fewer than twenty of your own only when the pool truly has no more crops that could be grown on this ground at all.
- topPick repeats the rank-1 crop with a fuller why (≤ 60 words), its window, daysToHarvest, harvestWindow and harvestRisk.
{$riskRows}- avoid: two to four crops a farmer in this region might otherwise try — crops that DO grow in {$countryName} but that this ground, water, season or market argues against — each with the plain reason. Never fill it with crops from another climate that no farmer there would plant anyway.
- confidence "low"/"moderate"/"high"; dataGaps at most three; summary ≤ 90 words, plain and warm but factual.
PROMPT;
    }

    /**
     * The research brief (2026-10-17, the owner: "we need real people data"):
     * what real farmers near the field harvest and earn, looked up with the
     * web open before the ranking is written. Prose, not JSON (asked for
     * JSON the model does not search, see AiClient::researchThenJson).
     */
    private function researchPrompt(array $p): string
    {
        $fc = $p['country'] ?? \App\Support\Region::code();
        $fieldPH = $fc === \App\Support\Region::HOME;
        $countryName = \App\Support\Region::name($fc);
        $sources = \App\Support\Region::as($fc, fn () => \App\Support\Region::agency('sources'));
        $stats = $fieldPH
            ? 'the Philippine Statistics Authority (PSA) crop production and yield statistics and the PSA farmgate price survey for the province, the DA regional field office and price monitoring, the provincial and municipal agriculture offices, PhilRice, and news reports'
            : 'the national agricultural statistics office (crop yields by region or county, farmgate or producer prices), the agriculture department and extension services, and news reports';
        $start = \Illuminate\Support\Carbon::parse($p['startMonth'] . '-01')->format('F Y');
        // Written from what is not the farmer's own words (2026-10-19): the province and the crops in a fixed order,
        // so the next farmer of the same province, month and crops reads the kept notes (ResearchShelf) instead of searching.
        $keys = array_values(array_unique(array_map('strval', (array) ($p['cropsAsked'] ?? []))));
        sort($keys);
        $asked = trim(implode('; ', array_filter([implode(', ', array_map(fn ($k) => \App\Support\CropCatalog::label($k), $keys)), trim((string) ($p['cropsOther'] ?? ''))]))) ?: 'none named';
        $rk = $fieldPH ? \App\Support\ClimateRecord::placeKey((string) $p['location'], 'PH') : null;
        $place = $rk && ! empty($rk['province']) ? 'the province of ' . $rk['place'] : $p['location'];
        // At home the app keeps the farmgate prices (2026-10-27): only a recent crash or spike is looked up.
        $priceAsk = $fieldPH && class_exists(\App\Support\MarketBook::class) && \App\Support\MarketBook::ready()
            ? 'skip; the app keeps them. Only note a price crash or spike reported in the last six months, with its month.'
            : 'the latest farmgate prices of those crops in the province or region, with the month and year.';

        return <<<PROMPT
You are a research assistant for agriculture in {$countryName} with web search. SEARCH THE WEB NOW and write research notes for a farmer choosing WHAT to plant. Do not answer from memory alone; every finding must come from a page you read, with the source name and year beside it.

THE CASE
- Place: {$place}, {$countryName}
- Planting from: {$start}
- Crops the farmer has in mind: {$asked}

FIND, IN THIS ORDER
1. REAL YIELDS: what farmers in this province (or region, when the province has no figure) really harvest of the main crops grown there, rice, corn, the main vegetables, root crops, legumes and fruit, in the last two or three years, per hectare, by season where it is given; and of every crop the farmer has in mind. Name the year and the source of each figure.
2. FARMGATE PRICES: {$priceAsk}
3. REAL HARVESTS: the most recent derbies, techno demos and farmers' reported harvests in or near the province (any crop), with the yield, the season and the source.
4. Which crops the province's agriculture office and the DA are promoting there now, and any market trouble (a glut, a price crash, an import surge) for a crop in the last year.

Prefer {$stats}, and {$sources}. Where a figure cannot be found, say so plainly. Write plain prose notes under the four headings, at most 1300 words, no JSON, no markdown tables.
PROMPT;
    }

    /** The model's JSON, taken carefully. Null when it cannot be trusted. */
    private function parseReport(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
        $from = strpos($text, '{');
        $to = strrpos($text, '}');
        if ($from === false || $to === false || $to <= $from) {
            return null;
        }
        $json = json_decode(substr($text, $from, $to - $from + 1), true);
        if (! is_array($json) || ! isset($json['topPick'], $json['recommendations'], $json['summary'])) {
            return null;
        }
        if (! is_array($json['recommendations']) || count($json['recommendations']) < 3) {
            return null;
        }

        // The persona's shortcodes have no renderer here.
        $sweep = fn ($v) => is_string($v) ? trim(preg_replace('/:[a-z0-9_-]+:/i', '', $v)) : $v;
        array_walk_recursive($json, function (&$v) use ($sweep) {
            $v = $sweep($v);
        });

        return $json;
    }

    private function json(bool $ok, string $message, array $data = [], int $status = 200)
    {
        return response()->json(['success' => $ok, 'message' => $message, 'data' => $data], $status);
    }
}
