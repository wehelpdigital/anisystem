<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Models\User;
use App\Support\AiPrices;
use App\Support\AiPricing;
use App\Support\AiUsage;
use App\Support\ClimateRecord;
use App\Support\ClimateStore;
use App\Services\AiClient;
use App\Services\AiCreditService;
use App\Support\CropCatalog;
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
 * When to Plant — one deliberate analysis, bought with credits.
 *
 * The farmer answers a short wizard (the place, the MONTHS they are thinking
 * of planting in, crop, variety, the field's known troubles) and the model
 * is asked for a planting window
 * grounded in climatological pattern — typhoon seasonality, ENSO caution,
 * the crop's own calendar arithmetic — with its uncertainty said out loud.
 * The price is quoted BEFORE anything is spent, the charge goes through the
 * same ledger every AI question uses (so the subscription page's credit log
 * shows it), and a report worth keeping can be saved and later handed to
 * Anee as an attachment.
 */
class WhenToPlantController extends Controller
{
    /** The field troubles the wizard offers. Keys are stable; words can move. */
    public const PROBLEMS = [
        'floods' => 'Floods / standing water after rain',
        'cracking' => 'Cracking clay soil in the dry months',
        'sandy' => 'Sandy / fast draining soil',
        'water_source' => 'Limited irrigation water source',
        'rainfed' => 'Rainfed only (no irrigation)',
        'river' => 'Beside a river (overflow reaches the field)',
        'sea' => 'Near the sea (salt spray / brackish water)',
        'wind' => 'Strong winds pass through (typhoon corridor)',
        'pests' => 'Pests have been heavy in past seasons',
        'weeds' => 'Weed pressure is heavy',
        'drainage' => 'Poor drainage',
        'shade' => 'Part of the field is shaded',
    ];

    /** Kept for analyses saved before the months replaced the season. */
    public const SEASONS = [
        'dry' => 'Dry season',
        'wet' => 'Wet season',
        'third' => 'Third crop (after the dry season)',
    ];

    public function __construct(private AiCreditService $credits, private AiClient $ai)
    {
    }

    /** The tier wall: the analyses are Anee's, and Anee comes with Libre + Anee and up. */
    private function guardTier(): void
    {
        if (! \App\Support\Tier::farmCan('aiAnalyses')) {
            \App\Support\Tier::farmDenyFor('aiAnalyses', 'The When to Plant analysis comes with {plan}, and with every plan above it.');
        }
    }

    public function page()
    {
        $this->guardTier();
        return view('when-to-plant.index');
    }

    /** Everything the wizard needs, plus the standing price of one analysis. */
    public function options()
    {
        $payer = $this->payer();
        $settings = AiSetting::current();
        $canUse = $payer->canUseAi() && $settings->isUsable();

        return response()->json(['success' => true, 'message' => 'ok', 'data' => [
            // The whole crop book, in the farmer's words, as What to Plant
            // sends it: the page hides the temperate ones (`intl`) while the
            // FIELD is in the Philippines, and shows them for a field abroad.
            'crops' => collect(CropCatalog::CROPS)->map(fn ($c, $key) => [
                'key' => $key,
                'label' => CropCatalog::label($key),
                'icon' => $c['icon'] ?? '🌱',
                'group' => $c['group'] ?? 'Other',
                'maturity' => $c['maturity'] ?? null,
                'perennial' => CropCatalog::isPerennial($key),
                'intl' => ! empty($c['intl']),
            ])->values(),
            'problems' => self::PROBLEMS,
            // The soil's chemistry (acidic, alkaline, sodic...), asked as every analysis asks it.
            'soilConditions' => \App\Support\SoilConditions::OPTIONS,
            'seasons' => \App\Support\Region::seasons(),
            // The farmer's own country: the field is there unless they say otherwise.
            'country' => \App\Support\Region::code(),
            'years' => range((int) now('Asia/Manila')->format('Y'), (int) now('Asia/Manila')->format('Y') + 2),
            // The months the picker offers: this one and the next 23, and
            // how many one analysis may span (its chart holds twelve).
            'monthsFrom' => ['year' => (int) now('Asia/Manila')->year, 'month' => (int) now('Asia/Manila')->month],
            'monthsAhead' => self::MONTHS_AHEAD,
            'maxSpan' => self::MAX_SPAN,
            'quote' => $canUse ? $this->quote($settings) : null,
            // The price by what is asked (App\Support\AiPricing): a named variety
            // adds Anee's own research on it, so it has its own price. The page
            // shows the one that applies and sends it back as `quote` on the run.
            // Since 2026-10-18 (learn once) the variety price is only for a name Anee has to look up: one on the record or kept from an earlier lookup costs the plain price.
            'quoteFor' => $canUse ? ['plain' => AiPricing::credits('wtp'), 'variety' => AiPricing::credits('wtp', ['variety' => true])] : null,
            'aneeFace' => $settings->faceUrl(),
            'balance' => round($this->credits->balance($payer->id), 2),
            // A super admin's wallet has no floor — the note says infinity
            // rather than a zero that reads as empty.
            'unlimited' => $this->credits->unlimited((int) $payer->id),
            'canUse' => $canUse,
            'whyNot' => $canUse ? null
                : ($settings->isUsable()
                    ? Tier::aneeNeeds($payer)
                    : 'Anee is not switched on yet. Please check back soon.'),
        ]]);
    }

    /** The house's flat price for one analysis, in credits: the owner's,
     *  on Anee's price list (App\Support\AiPrices, default 50); the
     *  metered cost (~19 on real runs) sits under it. */
    public const PRICE = AiPrices::DEFAULTS['wtp'];

    /**
     * The standing price, quoted before anything is spent — one number,
     * shown up front, so the farmer decides with it in hand. Not metered:
     * the number said first is exactly the number charged. The engine's
     * quote for a run with no variety named (App\Support\AiPricing).
     */
    private function quote(AiSetting $settings): float
    {
        return (float) AiPricing::credits('wtp');
    }

    /** Run the analysis. Nothing is saved unless the farmer asks to keep it. */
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

        /* THE MONTHS, NOT A SEASON (the owner's call, 2026-09-28): the old
         * wet / dry calendar is no longer kept by the weather, so the farmer
         * says which months they are really weighing — a start and an end,
         * at most twelve months apart, from this month up to two years out. */
        $yearNow = (int) now('Asia/Manila')->year;
        $v = Validator::make($request->all(), [
            'fromMonth' => 'required|integer|min:1|max:12',
            'fromYear' => 'required|integer|min:' . $yearNow . '|max:' . ($yearNow + 2),
            'toMonth' => 'required|integer|min:1|max:12',
            'toYear' => 'required|integer|min:' . $yearNow . '|max:' . ($yearNow + 2),
            'country' => 'nullable|string|size:2',
            'crop' => 'required|string',
            'variety' => 'nullable|string|max:80',
            'location' => 'required|string|max:160',
            'problems' => 'nullable|array',
            'problems.*' => 'string|in:' . implode(',', array_keys(self::PROBLEMS)),
            'soilConditions' => 'nullable|array|max:7',
            'soilConditions.*' => 'string|in:' . implode(',', array_keys(\App\Support\SoilConditions::OPTIONS)),
            'phValue' => 'nullable|numeric|min:2|max:12',
            // The field in detail (App\Support\FieldProfile), optional.
            'fieldProfile' => 'nullable|array',
            'fieldProfileFrom' => 'nullable|integer',
            // The lot it is for (partials/farm-lots, 2026-10-16): named on the report.
            'lotId' => 'nullable|integer',
            'lotName' => 'nullable|string|max:120',
            // A variety picked from the records (partials/variety-pick): matched again here.
            'varietyRecord' => 'nullable|array',
            'varietyRecord.name' => 'nullable|string|max:80',
        ]);
        if ($v->fails()) {
            return $this->json(false, $v->errors()->first(), ['errors' => $v->errors()], 422);
        }
        if (! isset(CropCatalog::CROPS[$request->input('crop')])) {
            return $this->json(false, 'Pick a crop from the list.', [], 422);
        }
        $from = (int) $request->input('fromYear') * 12 + (int) $request->input('fromMonth') - 1;
        $to = (int) $request->input('toYear') * 12 + (int) $request->input('toMonth') - 1;
        $now = $yearNow * 12 + (int) now('Asia/Manila')->month - 1;
        if ($from < $now) {
            return $this->json(false, 'Pick months from this month on. That one has already gone by.', [], 422);
        }
        if ($to < $from) {
            return $this->json(false, 'The last month must come after the first one.', [], 422);
        }
        if ($to - $from + 1 > self::MAX_SPAN) {
            return $this->json(false, 'Up to ' . self::MAX_SPAN . ' months at a time.', [], 422);
        }
        if ($to > $now + self::MONTHS_AHEAD - 1) {
            return $this->json(false, 'Pick months within the next two years.', [], 422);
        }

        $prompt = $this->prompt($request);

        // The wall asks for the number the farmer was TOLD, not the smaller
        // chat-sized estimate — a quote passed and then doubled is a lie.
        // A page that sends `quote` (the plain or the variety price it showed)
        // must match it; an older page is charged the plain price it showed.
        $balance = $this->credits->balance($payer->id);
        // Learn once (2026-10-18): only a named variety the book does not know is looked up, so only that is priced as a lookup.
        $quote = AiPricing::quote('wtp', ['variety' => self::needsLookup($request)]);
        $estimate = AiPricing::agreed($request, $quote, (int) $this->quote($settings));
        if ($estimate === null) {
            return $this->json(false, 'This analysis now costs ' . $quote['credits'] . ' credits. Please run it again.', ['quote' => $quote['credits']], 409);
        }
        if ($balance < $estimate && ! $this->credits->unlimited($payer->id)) {
            return $this->json(false, 'You need ' . ceil($estimate) . ' credits for this analysis and have '
                . number_format((int) floor($balance)) . '.',
                ['outOfCredits' => true], 402);
        }

        /* One in flight at a time: a double press must not buy two. A
         * standing job is simply handed back for the page to keep polling. */
        $standing = DB::table('as_plant_analyses')->where('userId', Auth::id())
            ->where('kind', 'when')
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
        $crop = CropCatalog::CROPS[$p['crop']];
        $title = CropCatalog::label($p['crop']) . ' · ' . self::whenTitle($p) . ' · ' . $p['location'];
        $id = DB::table('as_plant_analyses')->insertGetId([
            'farmOwnerId' => \App\Support\FarmShelf::stamp(),
            'userId' => Auth::id(),
            'title' => mb_substr($title, 0, 190),
            'params' => json_encode($p),
            'report' => json_encode(new \stdClass),
            'credits' => 0,
            'status' => 'pending',
            'deleteStatus' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // The field in detail is kept for the next analysis, named after the
        // place. A lot already keeps its own answers: kept again under another
        // crop it would come back as a second lot without a place.
        if (empty($p['lotId'])) {
            FieldProfile::keepFor((int) $payer->id, (array) ($p['fieldProfile'] ?? []), $p['location'], $p['crop'], $request->input('fieldProfileFrom'));
        }

        /* THE GATEWAY MUST NOT WAIT ON THE MODEL. A hosted proxy times a
         * long request out — a chat answer slips under its limit, this
         * module's full JSON does not, and the farmer read that as "server
         * error". Under php-fpm the response leaves NOW, the connection is
         * handed back, and the model is asked afterwards while the page
         * polls the row. Where that hand-off does not exist (local mod_php)
         * the work runs inline — that host has 600 patient seconds. */
        if (function_exists('fastcgi_finish_request')) {
            ignore_user_abort(true);
            @set_time_limit(0);
            response()->json(['success' => true, 'message' => 'Working…', 'data' => [
                'pending' => true, 'id' => $id,
            ]])->send();
            fastcgi_finish_request();
            $this->runJob($id, (int) $payer->id, $settings, $prompt, $p, $estimate);
            exit;
        }

        @set_time_limit(600);
        $this->runJob($id, (int) $payer->id, $settings, $prompt, $p, $estimate);

        return $this->jobState($id);
    }

    /** The model call and the charge, off the request's clock. */
    private function runJob(int $id, int $payerId, AiSetting $settings, string $prompt, array $p, int $price): void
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
            /* Off the request's clock, the job can afford patience a chat
             * cannot. Two asks (2026-09-17): first the web is read for the
             * region's twenty-year record of storms, droughts, floods and
             * heat (a search-backed research step -- asked for JSON the
             * model does not search, see AiClient::researchThenJson), then
             * the document is written with those notes appended. A
             * document-sized answer lane: the chat cap (1200) cut the JSON
             * mid-object on longer runs, which read as "unreadable". */
            /* Since 2026-10-18 the place's record is kept year by year
             * (App\Support\ClimateRecord): the research reads only the years
             * it lacks, its year lines are kept the moment they arrive, and
             * the document reads the whole kept record with the field's
             * measured weather record beside it. A place whose twenty years
             * are kept, with a variety on record or none, is not searched. */
            $rk = ClimateRecord::placeKey((string) $p['location'], $p['country'] ?? null);
            $keptYears = [];
            // Room for the week-by-week ranking as well as the rest.
            $result = $this->ai->researchThenJson($settings, $this->researchPrompt($p), $this->docFor($prompt, $p, $keptYears), 6500, fn (string $t) => $this->parseReport($t), $beat);
            $report = $result['data'];
            if ($report === null) {
                // The head of what came back, kept where a debugger can read
                // it — the farmer just needs to know nothing was charged.
                \Illuminate\Support\Facades\Log::warning('when-to-plant: unparsable answer', [
                    'head' => mb_substr((string) $result['text'], 0, 400),
                ]);
                throw new \RuntimeException($result['error'] ?? 'The analysis could not be read. Nothing was charged. Please try again.');
            }

            // The town's risk sections written by an earlier run go back in (OutlookShelf 'wtp.risk', 2026-10-19).
            $report = self::keptRiskIn($report, $p);
            // The typhoon odds as the app counts them from the hazard book (2026-10-19), so the chart says the
            // same percentage as every other module's prompt for this town; Anee's note on each month stays.
            $report = self::bookOdds($report, $p);
            self::keepRisk($report, $p);
            $report['webSources'] = (array) ($result['sources'] ?? []);
            $report['searched'] = (bool) ($result['searched'] ?? false);
            $report['researchNotes'] = mb_substr((string) ($result['researchText'] ?? ''), 0, 6000);
            // Learn once: the variety the research looked up is kept for every module after.
            if (! empty($p['varietyLookup'])) {
                $kept = \App\Support\VarietyLearned::harvest((string) $p['crop'], [(string) $p['variety']], (string) ($result['researchText'] ?? ''),
                    ['via' => 'wtp', 'userId' => $payerId, 'searched' => (bool) ($result['searched'] ?? false), 'sources' => (array) ($result['sources'] ?? [])]);
                $report['varietyKept'] = (bool) ($kept[(string) $p['variety']] ?? false);
            } elseif (! empty($p['varietyRecord']['learnedId'])) {
                \App\Support\VarietyLearned::hit((int) $p['varietyRecord']['learnedId']);
            }
            // What the record held and what this run added to it.
            $report['recordKept'] = ['place' => $rk['where'] ?? $rk['place'], 'years' => count(ClimateRecord::stored($rk['townKey'] ?? $rk['key'])), 'added' => $keptYears];

            // The charge lands through the same ledger every question uses,
            // so the subscription page's credit log shows it.
            $row = DB::table('as_plant_analyses')->where('id', $id)->first();
            $p = json_decode((string) ($row->params ?? '[]'), true) ?: [];
            $crop = CropCatalog::CROPS[$p['crop'] ?? ''] ?? ['label' => 'Crop'];
            // The price agreed when the run began, exactly as quoted — never
            // the meter's smaller figure, and never a surprise above the
            // number the farmer read.
            $charged = (float) $price;
            $note = AiUsage::record('wtp', (int) $row->userId, $payerId, $id, $settings, $result, (int) $charged);
            $this->credits->chargeAllowingNegative($payerId, $charged,
                mb_substr('When to Plant analysis: ' . $crop['label'] . ', ' . ($p['year'] ?? '') . $note, 0, 250));
            AiPricing::audit('wtp', $result, $charged, ['variety' => ! empty($p['varietyLookup'])], $settings);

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
            ->where('id', $id)->where('deleteStatus', 1)->first();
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
            // A failed job is not worth a place on the shelf.
            DB::table('as_plant_analyses')->where('id', $id)->update(['deleteStatus' => 0, 'updated_at' => now()]);

            return $this->json(false, $r->error ?: 'The analysis failed and nothing was charged. Please try again.', ['status' => 'failed'], 422);
        }

        return $this->json(true, 'Analysis ready.', [
            'status' => 'ready',
            'savedId' => (int) $r->id,
            'report' => self::withMarket(json_decode($r->report, true) ?: [], json_decode($r->params, true) ?: []),
            'params' => json_decode($r->params, true),
            'charged' => (float) $r->credits,
            'balance' => round($this->credits->balance($this->payer()->id), 2),
        ] + self::fieldDetail(json_decode($r->params, true) ?: []));
    }

    /** Keep one. */
    public function save(Request $request)
    {
        $v = Validator::make($request->all(), [
            'params' => 'required|array',
            'report' => 'required|array',
            'charged' => 'nullable|numeric|min:0',
        ]);
        if ($v->fails()) {
            return $this->json(false, 'Nothing to save yet. Run the analysis first.', [], 422);
        }

        $p = (array) $request->input('params');
        $crop = CropCatalog::CROPS[$p['crop'] ?? ''] ?? null;
        $title = ($crop['label'] ?? 'Crop') . ' · ' . self::whenTitle($p) . ' · ' . ($p['location'] ?? '');

        $id = DB::table('as_plant_analyses')->insertGetId([
            'farmOwnerId' => \App\Support\FarmShelf::stamp(),
            'userId' => Auth::id(),
            'title' => mb_substr($title, 0, 190),
            'params' => json_encode($p),
            'report' => json_encode($request->input('report')),
            'credits' => (float) $request->input('charged', 0),
            'deleteStatus' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->json(true, 'Saved. It is on the Saved tab now.', ['id' => $id]);
    }

    public function list(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $per = 20;
        $rows = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))
            ->where('kind', 'when')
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
            ->where('id', $id)->where('deleteStatus', 1)->where('status', 'ready')->first();
        if (! $r) {
            return $this->json(false, 'That analysis is gone.', [], 404);
        }

        return $this->json(true, 'ok', [
            'id' => $r->id,
            'title' => $r->title,
            'params' => json_decode($r->params, true),
            'report' => self::withMarket(json_decode($r->report, true) ?: [], json_decode($r->params, true) ?: []),
            'credits' => (float) $r->credits,
        ] + self::fieldDetail(json_decode($r->params, true) ?: []));
    }

    /**
     * The market at harvest (2026-10-27, the owner: "add it as a consideration or factor in the when to plant
     * analysis ... for the timing of the market price"): each ranked week with the crop's farmgate price in the
     * month a planting that week is harvested (the forecast there, else the usual month against its year), and
     * the crop's best and glut months. Worked out on read from the price shelf (App\Support\MarketBook), so
     * reports written before it get it too. Left as it came where the crop has no prices.
     *
     * A second ranking with the price (2026-10-28, the owner: "have 2 types of recommendation or ranking, one is
     * if we consider the price forecast upon harvest, and the other is the one we have now"): Anee's scores judge
     * the growing alone; here each week and month also gets priceScore, its score times what its harvest brings
     * against the year's usual (the middle of the twelve months' harvests; for a crop that keeps, the best sale
     * within its storage months less the keeping cost), so a week that grows as well but sells higher moves up.
     * A week Anee scores under 50 never moves above one it scores 50 or more: no price buys a real risk.
     * priceRanks = the weeks' order with the price (indexes into weekRanks).
     */
    public static function withMarket(array $report, array $p): array
    {
        if (empty($report['weekRanks']) || ! is_array($report['weekRanks']) || ! class_exists(\App\Support\MarketBook::class)) {
            return $report;
        }
        try {
            $days = self::daysOf($p);
            $first = null;
            foreach ($report['weekRanks'] as $i => $w) {
                if (! is_array($w) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($w['from'] ?? ''))) {
                    continue;
                }
                $h = \Illuminate\Support\Carbon::parse($w['from'])->addDays(3 + $days);
                $m = \App\Support\MarketBook::forHarvest((string) ($p['crop'] ?? ''), (string) ($p['location'] ?? ''), $h->year * 12 + $h->month - 1);
                if (! $m) {
                    return $report;
                }
                $first ??= $m;
                $report['weekRanks'][$i]['market'] = ['month' => $m['month'], 'year' => $h->year, 'p' => $m['p'], 'lo' => $m['lo'], 'hi' => $m['hi'], 'index' => round($m['index'], 3),
                    'forecast' => $m['forecast'], 'unit' => $m['unit']];
                if ($v = self::valueOn((string) ($p['crop'] ?? ''), (string) ($p['location'] ?? ''), $h)) {
                    $report['weekRanks'][$i]['market'] += $v;
                }
            }
            if ($first) {
                $report['market'] = ['item' => $first['item'], 'place' => $first['place'], 'best' => $first['best'], 'worst' => $first['worst'], 'latest' => $first['latest'],
                    'store' => $first['store'], 'unit' => $first['unit'], 'url' => \Illuminate\Support\Facades\Route::has('market.page') ? route('market.page', ['crop' => \App\Support\MarketBook::cropOf((string) ($p['crop'] ?? ''))]) : null];
                $report = self::priceRanks($report, $p, $days);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $report;
    }

    /**
     * What a harvest on that day brings a kilo: the months' values (MarketBook::harvestValue) blended by how far
     * the day sits from the middle of its month toward the next or the last, so two weeks that harvest in the same
     * month still differ as the price climbs or falls through it. The sale month and the wait are the month's own.
     */
    private static function valueOn(string $crop, string $where, \Illuminate\Support\Carbon $h): ?array
    {
        $m = $h->year * 12 + $h->month - 1;
        $v = \App\Support\MarketBook::harvestValue($crop, $where, $m);
        if (! $v) {
            return null;
        }
        $f = ($h->day - 15) / 30;
        $w = \App\Support\MarketBook::harvestValue($crop, $where, $f >= 0 ? $m + 1 : $m - 1);
        $net = $w ? $v['net'] * (1 - abs($f)) + $w['net'] * abs($f) : $v['net'];

        return ['net' => round($net, 2), 'wait' => $v['wait'], 'sellYm' => $v['sellYm'], 'sellP' => round($v['sellP'], 2)];
    }

    /** The second ranking, with the price at harvest (see withMarket). */
    private static function priceRanks(array $report, array $p, int $days): array
    {
        $vals = [];
        foreach ((array) ($report['monthScores'] ?? []) as $j => $ms) {
            if (! is_array($ms) || empty($ms['month']) || empty($ms['year'])) {
                continue;
            }
            $h = \Illuminate\Support\Carbon::create((int) $ms['year'], (int) $ms['month'], 15)->addDays($days);
            $v = \App\Support\MarketBook::harvestValue((string) ($p['crop'] ?? ''), (string) ($p['location'] ?? ''), $h->year * 12 + $h->month - 1);
            if (! $v) {
                continue;
            }
            $report['monthScores'][$j]['market'] = ['month' => $h->month, 'year' => $h->year, 'p' => round($v['p'], 2), 'net' => round($v['net'], 2), 'wait' => $v['wait'], 'sellYm' => $v['sellYm']];
            $vals[] = $v['net'];
        }
        if (! $vals) {
            foreach ($report['weekRanks'] as $w) {
                if (isset($w['market']['net'])) {
                    $vals[] = (float) $w['market']['net'];
                }
            }
        }
        sort($vals);
        $n = count($vals);
        $base = $n ? ($n % 2 ? $vals[intdiv($n, 2)] : ($vals[$n / 2 - 1] + $vals[$n / 2]) / 2) : 0;
        if ($base <= 0) {
            return $report;
        }
        $score = fn (array $x, float $net) => (int) max(0, min(100, round((float) ($x['score'] ?? 0) * $net / $base)));
        foreach ($report['monthScores'] as $j => $ms) {
            if (isset($ms['market']['net'])) {
                $report['monthScores'][$j]['market']['rel'] = round($ms['market']['net'] / $base, 3);
                $report['monthScores'][$j]['priceScore'] = $score($ms, (float) $ms['market']['net']);
            }
        }
        $order = [];
        foreach ($report['weekRanks'] as $i => $w) {
            if (! is_array($w) || ! isset($w['market']['net'])) {
                continue;
            }
            $report['weekRanks'][$i]['market']['rel'] = round($w['market']['net'] / $base, 3);
            $report['weekRanks'][$i]['priceScore'] = $score($w, (float) $w['market']['net']);
            $order[] = $i;
        }
        usort($order, function ($a, $b) use ($report) {
            $x = $report['weekRanks'][$a];
            $y = $report['weekRanks'][$b];

            return [(float) ($y['score'] ?? 0) >= 50, $y['priceScore'], (float) ($y['score'] ?? 0)] <=> [(float) ($x['score'] ?? 0) >= 50, $x['priceScore'], (float) ($x['score'] ?? 0)];
        });
        $report['priceRanks'] = $order;
        $report['market']['base'] = round($base, 2);

        return $report;
    }

    /**
     * The analysis as chat context: what Anee reads when it is attached.
     * Static so AiController builds the identical text it was priced by.
     */
    public static function contextFor(int $id, int $userId): ?array
    {
        $r = DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine($userId))
            ->where('id', $id)->where('kind', 'when')
            ->where('deleteStatus', 1)->where('status', 'ready')->first();
        if (! $r) {
            return null;
        }
        $report = json_decode($r->report, true) ?: [];
        $params = json_decode($r->params, true) ?: [];
        $problems = collect($params['problems'] ?? [])->map(fn ($k) => self::PROBLEMS[$k] ?? $k)->implode('; ');
        $bw = $report['bestWindow'] ?? [];
        $text = "\n\n--- ATTACHED: When-to-plant analysis (the farmer generated this earlier; treat it as shared context) ---\n"
            . 'Case: ' . $r->title . "\n"
            . 'Field problems considered: ' . ($problems ?: 'none') . "\n"
            . (($params['soilConditions'] ?? []) || ($params['phValue'] ?? null) ? 'Soil condition: ' . \App\Support\SoilConditions::words(\App\Support\SoilConditions::normalize($params['soilConditions'] ?? []), \App\Support\SoilConditions::phValue($params['phValue'] ?? null)) . "\n" : '')
            . FieldProfile::promptLine((array) ($params['fieldProfile'] ?? []), $params['crop'] ?? null, '')
            . (! empty($params['varietyRecord']) ? 'Variety on record: ' . self::recordWords((array) $params['varietyRecord']) . "
" : '')
            . 'Recommended window: ' . ($bw['label'] ?? '') . ' — ' . ($bw['why'] ?? '') . "\n"
            . (! empty($report['weekRanks']) ? 'Best planting weeks, ranked: ' . collect($report['weekRanks'])->map(fn ($w) => ($w['rank'] ?? '') . ') ' . ($w['label'] ?? '') . ' (score ' . ($w['score'] ?? '') . ') — ' . ($w['why'] ?? ''))->implode(' | ') . "\n" : '')
            . (! empty($report['typhoonOdds']['months']) ? 'Typhoon chance by month (share of years with a cyclone): ' . collect($report['typhoonOdds']['months'])->map(fn ($m) => date('M', mktime(0, 0, 0, (int) $m['month'], 1)) . ' ' . (int) $m['chance'] . '%')->implode(', ') . "\n" : '')
            . 'Timeline: ' . collect($report['timeline'] ?? [])->map(fn ($t) => ($t['stage'] ?? '') . ' ' . ($t['days'] ?? 0) . 'd')->implode(', ') . "\n"
            . 'Threats outside the window: ' . collect($report['threats'] ?? [])->map(fn ($t) => ($t['whenNot'] ?? '') . ': ' . ($t['threat'] ?? '') . ' (' . ($t['severity'] ?? '') . ')')->implode(' | ') . "\n"
            . 'Month scores (planting suitability 0-100): ' . collect($report['monthScores'] ?? [])->map(fn ($m) => ($m['month'] ?? '') . '=' . ($m['score'] ?? ''))->implode(' ') . "\n"
            . 'Summary: ' . ($report['summary'] ?? '') . "\n"
            . 'Stated confidence: ' . ($report['confidence'] ?? '') . '; data gaps: ' . collect($report['dataGaps'] ?? [])->implode('; ')
            . "\n--- END OF ATTACHED ANALYSIS ---\n";

        return ['title' => $r->title, 'text' => $text];
    }

    /** Weighed for the composer, the way a plan is before it is attached. */
    public function preview(int $id)
    {
        $ctx = self::contextFor($id, (int) Auth::id())
            ?? \App\Http\Controllers\WhatToPlantController::contextFor($id, (int) Auth::id())
            ?? \App\Http\Controllers\VarietyAnalysisController::contextFor($id, (int) Auth::id())
            ?? \App\Http\Controllers\CropProtocolController::contextFor($id, (int) Auth::id());
        if (! $ctx) {
            return $this->json(false, 'That analysis is gone.', [], 404);
        }

        return $this->json(true, 'ok', [
            'id' => $id,
            'title' => $ctx['title'],
            'tokens' => (int) ceil(mb_strlen($ctx['text']) / 4),
        ]);
    }

    public function destroy(int $id)
    {
        DB::table('as_plant_analyses')->where(\App\Support\FarmShelf::mine(Auth::id()))->where('id', $id)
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
            ->where('kind', 'when')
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
     * The record of a variety the farmer picked from the records (2026-10-15):
     * matched again here (App\Support\VarietyBook), never taken from the page,
     * so the facts Anee is given are the registry's. Null for a typed name,
     * a field abroad, or a name the records do not hold.
     */
    public static function varietyRecord(string $crop, mixed $name, mixed $country = null): ?array
    {
        $name = trim((string) $name);
        $fc = \App\Support\Region::valid($country) ?: \App\Support\Region::code();
        if ($name === '' || $fc !== \App\Support\Region::HOME) {
            return null;
        }
        // The records first, then a variety Anee looked up before (learn once, 2026-10-18).
        $r = \App\Support\VarietyBook::find($crop, $name);
        if (! $r) {
            return null;
        }
        $l = $r['learned'] ?? null;

        return array_filter([
            'name' => $r['name'], 'alias' => $r['aliases'][0] ?? null, 'type' => $r['type'], 'days' => $r['days'], 'daysUnit' => $r['daysUnit'],
            'where' => $r['where'] ?: null, 'yieldAvg' => $r['yield'], 'yieldTop' => $r['yieldTop'] ?? null,
            // Its own unit (2026-10-20): cane is LKg of sugar, coconut tonnes of copra, cacao tonnes of dry beans.
            'yieldUnit' => $r['yieldUnit'] ?? 't/ha', 'year' => $r['year'],
            'source' => $l ? 'Anee\'s own web research of ' . date('M Y', strtotime((string) $l['at'])) . ', kept by the app' : 'anee.io\'s variety records',
            // A kept variety's other facts reach the prompt too.
            'learnedId' => $l['id'] ?? null, 'facts' => $l ? ($r['learnedLine'] ?? null) : null,
            // Its registration trials in short (2026-10-18): days and yield by season, the season it does better in, the stresses, the limits.
            'trials' => $l ? null : (\App\Support\VarietyBook::trialWords($r) ?: null),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** The days the crop is timed by: the stated variety's own (VarietyBook::days), else the crop's usual. */
    private static function daysOf(array $p): int
    {
        return (int) (\App\Support\VarietyBook::days((string) ($p['crop'] ?? ''), (string) ($p['variety'] ?? '')) ?: CropCatalog::maturity((string) ($p['crop'] ?? '')));
    }

    /**
     * The report's typhoon odds set from the hazard book's own count
     * (HazardBook::odds: the years with a storm that month, of the years
     * read), for a field at home whose town the book knows. The model's note
     * on each month, its peak and its note stay; a report it left without
     * odds gets them too. Elsewhere the report is left as it came.
     */
    public static function bookOdds(array $report, array $p): array
    {
        if (($p['country'] ?? \App\Support\Region::HOME) !== \App\Support\Region::HOME) {
            return $report;
        }
        $o = \App\Support\HazardBook::odds((string) ($p['location'] ?? ''));
        if (! $o) {
            return $report;
        }
        $had = [];
        foreach ((array) ($report['typhoonOdds']['months'] ?? []) as $m) {
            if (is_array($m) && isset($m['month'])) {
                $had[(int) $m['month']] = $m;
            }
        }
        $months = [];
        foreach ($o['months'] as $n => $x) {
            $months[] = ['month' => $n, 'chance' => $x['chance'], 'storms' => $x['storms'], 'note' => (string) ($had[$n]['note'] ?? '')];
        }
        $report['typhoonOdds'] = [
            'years' => $o['span'][0] . ' to ' . $o['span'][1] . ' (' . $o['years'] . ' years)',
            'months' => $months,
            'peak' => (string) ($report['typhoonOdds']['peak'] ?? ''),
            'note' => (string) ($report['typhoonOdds']['note'] ?? ''),
            'counted' => true,
        ];

        return $report;
    }

    /**
     * The key parts of a town's risk sections (typhoonOdds, riskHistory):
     * a Philippine place the hazard book knows, whose record is the book's
     * and the weather shelf's alone. Null elsewhere (written every run).
     */
    private static function riskParts(array $p): ?array
    {
        if (($p['country'] ?? \App\Support\Region::HOME) !== \App\Support\Region::HOME) {
            return null;
        }
        $rk = ClimateRecord::placeKey((string) ($p['location'] ?? ''), 'PH');

        return isset($rk['where']) ? ['place' => (string) ($rk['townKey'] ?? $rk['key'])] : null;
    }

    /** The town's kept risk sections, or null. */
    private static function keptRisk(array $p): ?array
    {
        $parts = self::riskParts($p);
        $k = $parts ? \App\Support\OutlookShelf::get('wtp.risk', $parts, false) : null;

        return $k && ! empty($k['riskHistory']['months']) && ! empty($k['typhoonOdds']['months']) ? $k : null;
    }

    /** A report written without the risk sections (they were kept) gets the kept ones. */
    private static function keptRiskIn(array $report, array $p): array
    {
        if (! empty($report['riskHistory']['months']) && ! empty($report['typhoonOdds']['months'])) {
            return $report;
        }
        $k = self::keptRisk($p);
        if ($k) {
            $report['riskHistory'] = $k['riskHistory'];
            $report['typhoonOdds'] = $k['typhoonOdds'];
            $report['riskKept'] = true;
        }

        return $report;
    }

    /** Keep the risk sections a run wrote, for the next farmer at the town. */
    private static function keepRisk(array $report, array $p): void
    {
        $parts = self::riskParts($p);
        if (! $parts || ! empty($report['riskKept']) || empty($report['riskHistory']['months']) || empty($report['typhoonOdds']['months'])) {
            return;
        }
        \App\Support\OutlookShelf::put('wtp.risk', $parts, ['riskHistory' => $report['riskHistory'], 'typhoonOdds' => $report['typhoonOdds']], false, (string) $parts['place']);
    }

    /** Whether a run must look the named variety up: one is named, and neither the records nor an earlier lookup know it. */
    public static function needsLookup(Request $request): bool
    {
        $typed = trim((string) $request->input('variety', ''));

        return $typed !== '' && self::varietyRecord((string) $request->input('crop'), $request->input('varietyRecord.name') ?: $typed, $request->input('country')) === null;
    }

    /** A variety record as one line of facts for a prompt. */
    private static function recordWords(array $v): string
    {
        // A kept variety says everything Anee found about it (its ratings, tolerances, season), as hers.
        if (! empty($v['facts'])) {
            return $v['facts'];
        }

        return $v['name'] . (! empty($v['alias']) ? ' (sold as ' . $v['alias'] . ')' : '')
            . ': ' . ($v['type'] ?? '') . (! empty($v['days']) ? ', ' . (int) round($v['days']) . ' ' . ($v['daysUnit'] ?? 'days') . ' to harvest' : '')
            . (! empty($v['where']) ? ', bred for ' . $v['where'] : '')
            . (! empty($v['yieldAvg']) ? ', ' . $v['yieldAvg'] . ' ' . ($v['yieldUnit'] ?? 't/ha') . ' average in the national trials' . (! empty($v['yieldTop']) ? ' and ' . $v['yieldTop'] . ' at best' : '') : '')
            . (! empty($v['year']) ? ', released ' . $v['year'] : '') . ' (' . ($v['source'] ?? 'the variety records') . ')'
            . (! empty($v['trials']) ? '; ' . $v['trials'] . '. Weigh its dry and wet season figures when you score the months' : '');
    }

    private function params(Request $request): array
    {
        return [
            // The year the planting months start in: the credit log's note
            // and older readers of these params still ask for one.
            'year' => (int) $request->input('fromYear'),
            'fromMonth' => (int) $request->input('fromMonth'),
            'fromYear' => (int) $request->input('fromYear'),
            'toMonth' => (int) $request->input('toMonth'),
            'toYear' => (int) $request->input('toYear'),
            'crop' => $request->input('crop'),
            'variety' => trim((string) $request->input('variety', '')),
            // The record of the variety picked, or of the name typed when the records or an earlier lookup know it (learn once).
            'varietyRecord' => self::varietyRecord((string) $request->input('crop'), $request->input('varietyRecord.name') ?: $request->input('variety'), $request->input('country')),
            'varietyLookup' => self::needsLookup($request),
            'location' => trim((string) $request->input('location')),
            'lotId' => $request->filled('lotId') ? (int) $request->input('lotId') : null,
            'lotName' => mb_substr(trim((string) $request->input('lotName', '')), 0, 120) ?: null,
            'problems' => array_values((array) $request->input('problems', [])),
            'soilConditions' => \App\Support\SoilConditions::normalize($request->input('soilConditions', [])),
            'phValue' => \App\Support\SoilConditions::phValue($request->input('phValue')),
            'country' => \App\Support\Region::valid($request->input('country')) ?: \App\Support\Region::code(),
        ] + FieldProfile::forParams(FieldProfile::fromInput($request->input('fieldProfile'), (string) $request->input('crop')), (string) $request->input('crop'));
    }

    /**
     * The research brief: only what the app does not keep (2026-10-18, the
     * owner: history "does not really change at all", so it is read once).
     * A province's twenty years are kept year by year (App\Support\
     * ClimateRecord) and its weather numbers on the climate shelf (App\
     * Support\ClimateStore), so the web is read for the years the record
     * still lacks (all of them the first time a province is asked about,
     * then only the year still running, every forty five days) and for a
     * named variety that is not on record. With nothing left to read the
     * brief is empty and the document is written without a search.
     * Prose, not JSON -- asked for JSON the model does not search.
     */
    private function researchPrompt(array $p): string
    {
        $fc = $p['country'] ?? \App\Support\Region::code();
        $fieldPH = $fc === \App\Support\Region::HOME;
        $country = \App\Support\Region::name($fc);
        $sources = \App\Support\Region::as($fc, fn () => \App\Support\Region::agency('sources'));
        $storms = $fieldPH
            ? 'tropical cyclones (typhoons and tropical storms) that made landfall in or passed close enough to damage crops in the province or region'
            : 'severe storms that damaged crops in the region (hurricanes or tropical storms where they occur, plus severe thunderstorms, hail, tornadoes and damaging wind events)';
        $frost = $fieldPH ? '' : "\n5. Frost: the years a late spring or early autumn frost damaged crops, with the months.";
        $cropLabel = CropCatalog::label($p['crop']);
        $variety = trim((string) ($p['variety'] ?? ''));
        $registry = $fieldPH
            ? 'the variety registration and seed catalogues, the seed company\'s own page, extension notes (read them, but never name an agency, the registry or an institute as the source)'
            : 'the breeder\'s or seed company\'s own page, the national variety registry, university extension notes';
        $rec = (array) ($p['varietyRecord'] ?? []);
        $rk = ClimateRecord::placeKey((string) $p['location'], $fc);
        // A Philippine town's twenty years are in the hazard book (2026-10-18): nothing is missing, so no year is searched.
        $missing = ClimateRecord::missing($rk['townKey'] ?? $rk['key']);
        // A variety on record is known (its facts reach the document); one named and not on record is looked up.
        $varietyAsk = ! $rec && $variety !== ''
            ? "0. THE VARIETY FIRST: \"{$variety}\" of {$cropLabel}. Search for its published characteristics: days to maturity (or harvest), yield potential, plant height and lodging, the season it is bred for (wet / dry, early / late), its tolerance to drought, flooding or submergence, heat, salinity and cold where they apply, its pest and disease resistance (for rice: blast, bacterial leaf blight, tungro, brown planthopper, stem borer; for other crops the ones that matter), and who released it and when. Prefer {$registry}. Give the figures with their source. If nothing reliable turns up, say plainly that the variety could not be found; never guess its traits.\n"
            : '';
        if (! $missing && $varietyAsk === '') {
            return '';
        }
        $years = ClimateRecord::yearsWords($missing);
        $cycloneAsk = $fieldPH
            ? 'every typhoon and tropical storm that affected the province (a landfall, a close pass, or a PAGASA Tropical Cyclone Wind Signal raised over it), from PAGASA\'s tropical cyclone archive, NDRRMC reports and news archives'
            : 'every hurricane, typhoon or tropical storm that affected the region (a landfall, a close pass, or an official warning over it), from the national weather service\'s storm archive; where the region lies outside the tropical cyclone belt, say so plainly';
        $record = $missing ? <<<ASK
1. Storms: the {$storms}: {$cycloneAsk}, with the damage to agriculture where reported.
2. Drought and dry spells that hurt crops there (El Niño years and others), with the months.
3. Floods that damaged crops there (from storms, monsoon rains or rivers), with the months.
4. Heat waves or hot dry spells that damaged crops or stressed them at flowering, with the months.{$frost}

ASK . ClimateRecord::ask($rk['place'], $missing, $fieldPH) : '';
        // The variety's facts come back as a block the app keeps (learn once, 2026-10-18).
        $block = $varietyAsk !== '' ? \App\Support\VarietyLearned::askBlock([$variety], (string) $p['crop']) : '';
        $about = trim(($varietyAsk !== '' ? 'the variety the farmer named' : '') . ($varietyAsk !== '' && $missing ? ' and ' : '') . ($missing ? 'the climate RISK RECORD of one province in ' . $years : ''));

        return <<<PROMPT
You are a research assistant for agronomy in {$country} with web search. SEARCH THE WEB NOW and write research notes on {$about}. Do not answer from memory alone; every finding must come from a page you read, with the source name and year beside it. The app already keeps this place's weather numbers (rain, heat, gusts) and the years of its record not listed here: do not look those up.

THE PLACE
- {$p['location']}, {$country} (province: {$rk['place']}). The farmer will plant {$cropLabel} there.

FIND
{$varietyAsk}{$record}
Prefer {$sources}, disaster databases (EM-DAT, ReliefWeb, NDRRMC / national disaster agencies), the national statistics office's crop damage reports, and reputable news archives. Keep any prose short (at most 400 words); the year lines carry the record. No JSON, no markdown tables.{$block}
PROMPT;
    }

    /**
     * The document's brief, written once the research is in: the year lines
     * of the notes are kept for the province first (searched notes only),
     * then the whole kept record and the field's weather record go in, and
     * the rest of the notes after them. $kept gets the years this run added.
     */
    private function docFor(string $prompt, array $p, array &$kept): \Closure
    {
        $rk = ClimateRecord::placeKey((string) $p['location'], $p['country'] ?? null);

        return function (string $notes, array $meta = []) use ($prompt, $p, $rk, &$kept): string {
            $rest = $notes;
            if ($notes !== '') {
                $h = ClimateRecord::harvest($rk['key'], $rk['place'], (string) ($p['country'] ?? 'PH'), $notes, (bool) ($meta['searched'] ?? false), (array) ($meta['sources'] ?? []));
                $rest = $h['rest'];
                $kept = $h['years'];
            }

            return $prompt . "\n\n" . $this->recordBlock($p)
                . ($rest !== '' ? "\nRESEARCH NOTES, found on the web just now by a search step. Rely on these FIRST, over memory; where they and memory disagree, the notes win; where the notes are silent, say so in dataGaps:\n" . $rest : '');
        };
    }

    /**
     * What the app keeps about the place, for the document: the province's
     * risk record year by year with its month tally, and the field's own
     * weather record (twenty years, measured), the farmer's months marked.
     */
    private function recordBlock(array $p): string
    {
        $fc = $p['country'] ?? \App\Support\Region::code();
        $rk = ClimateRecord::placeKey((string) $p['location'], $fc);
        $focus = [];
        $m = (int) ($p['fromMonth'] ?? 0);
        $span = (((int) ($p['toYear'] ?? 0) - (int) ($p['fromYear'] ?? 0)) * 12 + (int) ($p['toMonth'] ?? 0) - $m)
            + (int) ceil(self::daysOf($p) / 30);
        for ($i = 0; $m > 0 && $i <= min(11, max(0, $span)); $i++) {
            $focus[] = ($m - 1 + $i) % 12 + 1;
        }
        $weather = ClimateStore::wordsFor((string) $p['location'], null, null, $focus);
        // The town's own record when the hazard book knows it, the farmer's months marked.
        $kept = ClimateRecord::words($rk['townKey'] ?? $rk['key'], $rk['where'] ?? $rk['place'], true, $focus);

        return ($kept !== '' ? $kept : "THE PLACE'S RISK RECORD: none kept for " . $rk['place'] . " yet; rely on the research notes below, and say so in dataGaps where they are thin.\n")
            . ($weather !== '' ? "\n" . $weather : '');
    }

    /**
     * The question, spelled out so the answer is bounded: known facts in,
     * uncertainty said out loud, strict JSON back, no invention and no bias.
     */
    private function prompt(Request $request): string
    {
        $p = $this->params($request);
        $crop = CropCatalog::CROPS[$p['crop']];
        // stages() rows are positional: [startDay, label, what, care]. Some
        // crops keep hand-written tables instead and return [] — the model
        // then works from maturity alone, which is honest.
        $stages = collect(CropCatalog::stages($p['crop']))
            ->map(fn ($s) => ($s[1] ?? 'stage') . ' from day ' . (int) ($s[0] ?? 0))
            ->implode('; ') ?: 'not tabulated — use typical stages for this crop';
        $problems = collect($p['problems'])->map(fn ($k) => self::PROBLEMS[$k] ?? $k)->implode('; ') ?: 'none reported';
        // The soil's chemistry, and what each condition means for timing.
        $soilList = \App\Support\SoilConditions::normalize($p['soilConditions'] ?? []);
        $soilPh = \App\Support\SoilConditions::phValue($p['phValue'] ?? null);
        $soil = \App\Support\SoilConditions::words($soilList, $soilPh);
        $soilGuide = \App\Support\SoilConditions::guidance($soilList);
        $soilBlock = $soilGuide !== ''
            ? "- What these soil conditions mean for timing (weigh them):\n" . $soilGuide . "\n"
            : '';
        // The field in detail, when the farmer gave it: one compact line.
        $soilBlock .= FieldProfile::promptLine((array) ($p['fieldProfile'] ?? []), $p['crop']);
        // The variety's own days when its record has them (the rule a season's lot uses), the crop's otherwise.
        $cropDays = (int) CropCatalog::maturity($p['crop']);
        $varDays = \App\Support\VarietyBook::days((string) $p['crop'], (string) ($p['variety'] ?? ''));
        $maturity = $varDays ? $varDays . " (the stated variety's own; the crop's usual is " . $cropDays . ')' : $cropDays;
        $enso = \App\Support\EnsoOutlook::forPrompt();
        $ensoBlock = $enso !== '' ? '- ' . $enso . "\n" : '';
        // The area's typical soil when the soil atlas knows the place (2026-10-18): a lime or salt flush lead time moves the earliest week.
        if (class_exists(\App\Support\SoilAtlas::class)) {
            $atlas = trim(\App\Support\SoilAtlas::words(\App\Support\SoilAtlas::forWhere((string) $p['location'], (string) $p['crop']), 'short'));
            $soilBlock .= $atlas !== '' ? '- ' . $atlas . "\n" : '';
        }
        // The market at harvest (2026-10-27, the owner): the crop's farmgate price by month, where it is heading, and
        // the latest import news, with the harvest month of a planting in each of the farmer's months.
        $marketBlock = '';
        if (class_exists(\App\Support\MarketBook::class)) {
            $harvests = [];
            $from = (int) $p['fromYear'] * 12 + (int) $p['fromMonth'] - 1;
            $to = (int) ($p['toYear'] ?: $p['fromYear']) * 12 + (int) ($p['toMonth'] ?: $p['fromMonth']) - 1;
            for ($t = $from; $t <= max($from, min($to, $from + 11)); $t++) {
                $harvests[] = $t + (int) round(((int) ($varDays ?: $cropDays) + 15) / 30.4);
            }
            $mk = \App\Support\MarketBook::forPrompt((string) $p['crop'], (string) $p['location'], array_values(array_unique($harvests)));
            $marketBlock = $mk !== '' ? "- THE MARKET AT HARVEST (the app's own farmgate price records; never name where they come from). The harvest month of a planting in each of the farmer's months is listed with its price:\n" . $mk : '';
        }
        $ensoRule = $enso !== ''
            ? 'the observed ENSO state AND the official ENSO forecast given above (weigh its stated probabilities toward the planting window rather than assuming neutral conditions, and say plainly where the forecast still leaves uncertainty)'
            : 'general ENSO behaviour — state plainly that you cannot know the live ENSO state for ' . $p['year'] . ' and mark it as uncertainty rather than inventing a forecast';

        // The field's country, which may not be the farmer's: its name, its
        // weather authority, its seasons; the language stays the farmer's.
        $fc = $p['country'] ?? \App\Support\Region::code();
        $fieldPH = $fc === \App\Support\Region::HOME;
        $countryName = \App\Support\Region::name($fc);
        $cropLabel = CropCatalog::label($p['crop']);
        $met = \App\Support\Region::as($fc, fn () => \App\Support\Region::agency('met'));
        $climateRule = $fieldPH
            ? 'the climatological normals of the region named (wet/dry season timing), historical tropical-cyclone seasonality in the Philippines (including the Aug–Oct peak and regional differences)'
            : 'the climatological normals for the region named as published by ' . $met . ' (frost dates and the growing season where they apply, rainfall and temperature timing), the historical severe-weather seasonality of that region (storms, heat, drought, floods)';
        // The variety: a record's facts as known (2026-10-15), else the research notes carry what is published.
        $rec = (array) ($p['varietyRecord'] ?? []);
        // The variety in the one line every module reads (VarietyBook::factsLine: the record, its ratings, its trials), else this module's own.
        $line = $rec ? \App\Support\VarietyBook::factsLine((string) $p['crop'], (string) ($rec['name'] ?? $p['variety']), false, $fc) : '';
        $varietyFact = $rec
            ? '- Stated variety: "' . $p['variety'] . '", ON RECORD: ' . ($line !== '' ? $line : self::recordWords($rec)) . '. These are known facts: time the crop by these days to harvest, and let its growing environment and tolerances move the windows, the month scores and the threats. The research notes may add regional trial results. In the variety field, found is true, maturityDays is these days (by the planting season where the record gives dry and wet days) and source is "anee.io\'s variety records", never an agency, the registry or an institute.'
            : str_replace('{VARIETY}', (string) $p['variety'], '- Stated variety: "{VARIETY}" — the research notes at the end carry what the web says about it (maturity, season it is bred for, tolerance to drought / flood / heat / cold, pest and disease resistance, who released it). USE those published traits: time the crop by the variety\'s own days to maturity where the notes give one, and let its tolerances and weaknesses move the windows, the month scores and the threats (a submergence-tolerant variety fears the flood month less; an early-maturing one can dodge it). Where the notes say the variety could not be found, say variety-specific data is unavailable in dataGaps and reason from the crop\'s typical range. Never invent varietal traits, and never use a trait the notes do not carry.');
        $when = self::whenWords($p);
        $whenShort = self::whenTitle($p);
        $firstMonth = date('F', mktime(0, 0, 0, (int) $p['fromMonth'], 1)) . ' ' . (int) $p['fromYear'];
        if ($fieldPH) {
            $climateRule .= ', and how the onset and end of the rainy season have shifted there in recent years';
        }

        // The town's typhoon odds and twenty year risk, written once from its kept record and kept until the hazard
        // book's next refresh (2026-10-19, OutlookShelf 'wtp.risk'): a run for a town already written leaves them out.
        $riskShape = self::keptRisk($p) ? '' : '"typhoonOdds":{"years":"","months":[{"month":1,"chance":0,"storms":0,"note":""}],"peak":"","note":""},"riskHistory":{"years":"","months":[{"month":1,"storm":0,"flood":0,"drought":0,"heat":0,"frost":0,"note":""}],"events":[{"year":2013,"month":11,"kind":"storm","what":"","impact":"high"}],"note":""},';
        $riskRules = $riskShape === ''
            ? "- typhoonOdds and riskHistory: already written for this place from the same record; leave both keys out. Still use the month tally at the end when you rank the weeks.\n"
            : <<<'RULES'
- typhoonOdds: the place's TROPICAL CYCLONE record, counted from the month tally at the end ("Storms that hit" or "Tropical cyclones": the years with at least one, and how many in all), with the year lines of any new research added to it — never guessed. years = the span read. months = ALL twelve calendar months (1–12, calendar order); chance = the percentage (0–100, whole number) of the years read in which at least one typhoon or tropical storm (a hurricane where that is the local word) affected the place in that month — e.g. 7 of 20 years = 35; storms = how many cyclones in all struck that month over the record; note ≤ 12 words (the strongest one, with its year, where there was one). peak ≤ 20 words naming the riskiest stretch. note ≤ 40 words on how it was counted and how thin the record is. Where the place lies outside the cyclone belt, every chance is 0 and the note says so. Use these odds when you rank the weeks: a crop that flowers or is harvested in a high-chance month carries that risk.
- riskHistory: the place's twenty-year record from the risk record and the weather record (the measured heavy rain and gust years back the flood and storm scores; the dry months and the El Niño shares back the drought scores). years = the span read (e.g. "2005 to 2026"). months = ALL twelve calendar months (month 1–12, calendar order); for each kind — storm (typhoons/hurricanes/severe storms), flood, drought, heat, frost — a 0–100 DAMAGE INDEX for that month: how often a damaging event of that kind struck in that month over the twenty years, weighted by how bad it was (0 = never, 100 = most years and severe); frost is 0 where it does not occur; note ≤ 12 words on the month. events = the four to eight worst events found, each with year, month, kind, what (≤ 14 words, name the storm where it has one) and impact "high"/"moderate". note ≤ 40 words on how the record was read and how thin it is. Never invent an event; a month with no record scores 0 and says so.

RULES;

        return <<<PROMPT
You are an agronomic decision-support analyst for farming in {$countryName}. Recommend when to PLANT, inside the months the farmer is considering, for the case below. The farmer chose MONTHS rather than a named cropping season on purpose: with the changing climate the textbook wet and dry seasons no longer keep their dates, so judge each month by what this place's recent record and the current outlook say, not by the season it used to belong to.

FACTS GIVEN
- Planting months the farmer is considering: {$when}
- Crop: {$cropLabel} — typical days to maturity: {$maturity}
- Growth stages for calendar arithmetic: {$stages}
{$varietyFact}
- Location as the farmer wrote it: {$p['location']}
- Field problems the farmer reports: {$problems}
- Soil condition as the farmer knows it: {$soil}
{$soilBlock}{$ensoBlock}{$marketBlock}
GROUND RULES
- At the end of this brief: THE PLACE'S HAZARD HISTORY (for a Philippine town: the storms measured near it from their tracks, with the wind and rain they brought there, the dry spells, hot spells and heavy rain measured near it, and the floods and other events reported for the town or its province, with a month tally of the years with one; never say where it comes from) or THE PLACE'S RISK RECORD (year by year from earlier research, with a month tally), THE FIELD'S WEATHER RECORD (twenty years of measured rain, heavy rain days, storm gust years and heat, month by month, with what El Niño and La Niña months did there), and any research notes gathered just now (the variety, the newest year). Rely on them first for riskHistory, typhoonOdds and the avoid windows; where they and memory disagree, they win; where they are silent, say so in dataGaps. Weigh the ENSO rows of the weather record against the ENSO outlook above: they say what this phase has done to THIS field's rain before.
- Reason only from established knowledge: {$climateRule}, {$ensoRule}, soil-water behaviour implied by the reported problems, the soil condition given, and the crop calendar arithmetic above.
- The soil condition moves the window too: a correction that must go on before planting (lime for acidic soil, gypsum and leaching for sodic, a salt flush for saline) pushes the earliest good week back by its lead time, and weather that worsens the condition at emergence (salts peaking in the driest weeks, a sodic soil crusting under heavy rain, an acid sulfate soil flushing acid with the first rains after a dry spell) lowers those weeks' scores. Say this in the week reasons and the threats where it applies. If the soil condition is not known, add a soil test to dataGaps.
- Weigh the WHOLE crop cycle, not just the planting day: a planting month is only as good as the weather the crop meets at its sensitive stages (flowering, grain fill, harvest) in the months after it.
- The market at harvest, when it is given above: the scores, the ranks and the month scores judge the GROWING alone (the weather, the crop's safety, the field). The app ranks the same weeks a second time with the price at harvest, so never raise or lower a score for the price. Still say in each week's factors.market how its harvest month sells (e.g. "harvest lands in March, usually 4% above its year"). A crop sold fresh cannot wait for a better month, so its harvest month matters more; a crop that keeps can be stored and sold later, so say that instead. Mention a recent import or policy event only when it bears on the harvest months.
- Where the given facts cannot answer something (exact distance to river or sea, microclimate, irrigation reliability), name it in dataGaps instead of guessing.
- Be scientific and neutral: no product recommendations, no marketing tone, no bias toward any input or brand.
- Write the summary and the "why" in plain words a farmer reads easily. Plain text only: no emoji shortcodes (nothing like :anee-…:), no markdown. Ranges are written with "to", never a dash ("Nov 9 to 15, 2027").

Return ONLY a valid JSON object — no code fences, no commentary — in exactly this shape:
{"weekRanks":[{"rank":1,"from":"2026-11-09","to":"2026-11-15","label":"","score":0,"why":"","factors":{"rain":"","storms":"","enso":"","field":"","market":""},"flowering":"","harvest":"","watch":""}],"bestWindow":{"fromMonth":1,"fromDay":1,"fromYear":2026,"toMonth":1,"toDay":1,"toYear":2026,"label":"","why":""},"avoidWindows":[{"fromMonth":1,"fromDay":1,"fromYear":2026,"toMonth":1,"toDay":1,"toYear":2026,"label":"","why":"","severity":"high"}],"monthScores":[{"month":1,"year":2026,"score":0,"note":""}],{$riskShape}"threats":[{"whenNot":"","threat":"","severity":"low"}],"variety":{"found":false,"name":"","maturityDays":0,"season":"","traits":"","caution":"","source":""},"confidence":"moderate","dataGaps":[""],"summary":""}
Rules for the shape:
- weekRanks is THE CORE OF THIS ANALYSIS — the farmer wants the best WEEK, not the best month. Work through the farmer's months ({$whenShort}) WEEK BY WEEK (Monday to Sunday) and judge each week as a planting week against everything above: the place's recent rain onset and dry spells, its storm / flood / drought / heat record from the research notes, the ENSO outlook, the crop's own calendar (work out, from the variety's days to maturity where the notes give it or else the crop's, when a crop planted that week flowers or reaches its sensitive stage and when it is harvested, and what weather those stages meet), every field problem the farmer reported, and the variety's traits. Then return the best week ranges RANKED: rank 1 is the best, then the second best, and so on, up to five. A range is one week, or two or three adjacent weeks that score alike; ranges never overlap; all sit inside the farmer's months; rank 1 lies inside bestWindow. For each: from and to as ISO dates (YYYY-MM-DD: the Monday and the Sunday), label spelling the dates WITH THE YEAR (e.g. "Nov 9 to 15, 2026" or "Nov 30 to Dec 13, 2026"), score 0–100 as a planting week, why ≤ 45 words naming the concrete reasons for its place in the ranking, factors = one line each (≤ 14 words) on how rain, storms, ENSO, this field's reported problems and the market at harvest bear on that range (field = "" when the farmer reported none; market = "" when no market is given above), flowering "around Jan 20 to 27, 2027" (the sensitive stage for a planting in that range; "" for a crop without one), harvest "around Feb 25, 2027", watch ≤ 15 words — the one thing to watch for in that range. Differentiate the scores honestly; if fewer than five ranges are worth planting in, return fewer and say why in the summary.
- variety: what the research found about the stated variety — found true only when the notes carry real published traits; name as published; maturityDays (0 when unknown); season it is bred for in a few words; traits ≤ 60 words in plain words (yield, height, tolerances, resistances, and how they shaped this timing); caution ≤ 25 words (its known weakness on this ground, or ""); source = the seed company whose page the notes cite, else "published variety records" (never an agency, the registry or an institute). When the farmer named no variety, or none was found: found false and the rest empty or 0.
- bestWindow must be a SPECIFIC, actionable range of roughly 2–6 weeks with explicit dates INSIDE the farmer's months ({$whenShort}), and its label must spell the dates out WITH THE YEAR (e.g. "Dec 10, 2026 to Jan 5, 2027") — NEVER a season name or a whole month range. fromYear/toYear carry the calendar year of each end. If none of the farmer's months is sound, still give the least risky weeks inside them, lower the confidence, and say plainly in the why, the threats and the summary which nearby months would be safer.
- avoidWindows: one to three ranges to KEEP AWAY FROM, each specific to the month and week and year (e.g. "Late July to mid October 2026") and grounded in the named region's historical typhoon/climate pattern; why says what historically happens there then; severity "moderate" or "high".
- monthScores carries TWELVE consecutive months, each with its year, starting with {$firstMonth} (the first of the farmer's months): the farmer's own months first, the rest for comparison, so a better month just outside their range shows; score 0–100 = how suitable STARTING to plant that month is; note ≤ 10 words. Differentiate months even inside the farmer's range — a flat run of equal scores is an unfinished answer.
{$riskRules}- threats: at most three, what the farmer risks by planting OUTSIDE bestWindow, each naming when; severity "low"/"moderate"/"high"; confidence "low"/"moderate"/"high"; dataGaps at most three; summary ≤ 90 words. Keep the whole answer tight.
PROMPT;
    }

    /**
     * The season's span, with its years spelt out.
     *
     * The dry season chosen for a year is the one that BEGINS at the end of
     * it: early December of that year through May of the next. A farmer who
     * picks "Dry season 2026" may well plant in January 2027, and the
     * analysis has to say so rather than fold everything into one calendar
     * year (the owner's rule, 2026-09-15). The wet season sits inside its
     * own year; the third crop is the gap after it.
     */
    /** The season spelled out with its months — the field's country's own (App\Support\Region). */
    private function seasonWords(string $key, int $year, ?string $country = null): string
    {
        return \App\Support\Region::as($country ?: \App\Support\Region::code(), fn () => \App\Support\Region::seasonWords($key, $year));
    }

    /** The season named with its years, for titles: "Dry season 2026–27". */
    public static function seasonTitle(string $key, int $year): string
    {
        return \App\Support\Region::seasonTitle($key, $year);
    }

    /** How many months one analysis may span, and how far ahead the picker reaches. */
    public const MAX_SPAN = 12;

    public const MONTHS_AHEAD = 24;

    /**
     * The months asked about, short, for titles: "Nov 2026 – Jan 2027", or
     * one month alone. An analysis saved before the months replaced the
     * season is named by its season, as it always was.
     */
    public static function whenTitle(array $p): string
    {
        if (empty($p['fromMonth'])) {
            return \App\Support\Region::seasonTitle((string) ($p['season'] ?? ''), (int) ($p['year'] ?? now('Asia/Manila')->year), $p['country'] ?? null);
        }
        $a = date('M', mktime(0, 0, 0, (int) $p['fromMonth'], 1)) . ' ' . (int) $p['fromYear'];
        $b = date('M', mktime(0, 0, 0, (int) $p['toMonth'], 1)) . ' ' . (int) $p['toYear'];

        return $a === $b ? $a : $a . ' to ' . $b;
    }

    /** The months spelt out for a brief: "November 2026 to January 2027 (3 months)". */
    public static function whenWords(array $p): string
    {
        if (empty($p['fromMonth'])) {
            return \App\Support\Region::as(($p['country'] ?? null) ?: \App\Support\Region::code(), fn () => \App\Support\Region::seasonWords((string) ($p['season'] ?? ''), (int) ($p['year'] ?? now('Asia/Manila')->year)));
        }
        $n = ((int) $p['toYear'] * 12 + (int) $p['toMonth']) - ((int) $p['fromYear'] * 12 + (int) $p['fromMonth']) + 1;
        $a = date('F', mktime(0, 0, 0, (int) $p['fromMonth'], 1)) . ' ' . (int) $p['fromYear'];
        $b = date('F', mktime(0, 0, 0, (int) $p['toMonth'], 1)) . ' ' . (int) $p['toYear'];

        return $n <= 1 ? $a . ' (one month)' : $a . ' to ' . $b . ' (' . $n . ' months)';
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
        if (! is_array($json) || ! isset($json['bestWindow'], $json['monthScores'], $json['summary'])) {
            return null;
        }
        // Twelve months or the chart lies by omission.
        if (! is_array($json['monthScores']) || count($json['monthScores']) < 12) {
            return null;
        }

        // The persona's emoji shortcodes have no renderer here — swept out
        // of the prose fields so :anee-…: never reaches a farmer raw.
        $sweep = fn ($v) => is_string($v) ? trim(preg_replace('/:[a-z0-9_-]+:/i', '', $v)) : $v;
        $json['summary'] = $sweep($json['summary'] ?? '');
        // The cyclone odds: twelve calendar months, whole percentages.
        if (isset($json['typhoonOdds']) && is_array($json['typhoonOdds'])) {
            $byMonth = [];
            foreach ((array) ($json['typhoonOdds']['months'] ?? []) as $m) {
                $n = (int) (is_array($m) ? ($m['month'] ?? 0) : 0);
                if ($n >= 1 && $n <= 12) {
                    $byMonth[$n] = [
                        'month' => $n,
                        'chance' => max(0, min(100, (int) round((float) ($m['chance'] ?? 0)))),
                        'storms' => max(0, (int) ($m['storms'] ?? 0)),
                        'note' => $sweep($m['note'] ?? ''),
                    ];
                }
            }
            ksort($byMonth);
            $json['typhoonOdds'] = count($byMonth) === 12 ? [
                'years' => (string) ($json['typhoonOdds']['years'] ?? ''),
                'months' => array_values($byMonth),
                'peak' => $sweep($json['typhoonOdds']['peak'] ?? ''),
                'note' => $sweep($json['typhoonOdds']['note'] ?? ''),
            ] : null;
        } else {
            $json['typhoonOdds'] = null;
        }
        // The ranked weeks: in rank order, at most five, prose swept.
        if (isset($json['weekRanks']) && is_array($json['weekRanks'])) {
            $weeks = array_values(array_filter($json['weekRanks'], fn ($w) => is_array($w) && ! empty($w['label'])));
            usort($weeks, fn ($a, $b) => ((int) ($a['rank'] ?? 99)) <=> ((int) ($b['rank'] ?? 99)));
            $json['weekRanks'] = array_map(function ($w, $i) use ($sweep) {
                $w['rank'] = $i + 1;
                $w['score'] = max(0, min(100, (int) ($w['score'] ?? 0)));
                foreach (['why', 'watch', 'flowering', 'harvest'] as $k) {
                    $w[$k] = $sweep($w[$k] ?? '');
                }
                $w['factors'] = array_map($sweep, array_intersect_key((array) ($w['factors'] ?? []), array_flip(['rain', 'storms', 'enso', 'field'])));

                return $w;
            }, array_slice($weeks, 0, 5), array_keys(array_slice($weeks, 0, 5)));
        } else {
            $json['weekRanks'] = [];
        }
        if (isset($json['bestWindow']['why'])) {
            $json['bestWindow']['why'] = $sweep($json['bestWindow']['why']);
        }

        return $json;
    }

    private function json(bool $ok, string $message, array $data = [], int $status = 200)
    {
        return response()->json(['success' => $ok, 'message' => $message, 'data' => $data], $status);
    }
}
