<?php

namespace App\Http\Middleware;

use App\Support\Tier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * One place that decides whether the farm's PLAN has this module at all.
 *
 * The sibling of WorkerModuleAccess, for the same reason it exists: a module
 * has a dozen routes, and a tier check at the top of each action is a check
 * somebody forgets on the thirteenth. So the gate is a table of route-name
 * patterns to tier keys (config/tiers.php), and every route that matches is
 * refused -- read or write -- when the farm's plan lacks the key. Refused
 * the way every tier lock is: Tier::deny(), which the pages turn into the
 * upgrade sheet (JSON) or a walk to the subscription page.
 *
 * Whose plan: the FARM's (Tier::farmCan), which is the boss's for a worker
 * standing in somebody's farm and the member's own otherwise -- the same
 * answer the module tiles and the menus give, so a door never opens onto a
 * refusal or refuses what a tile offered.
 *
 * 2026-09-19: Workers and Inventory leave the free plans. Libre and Libre +
 * Anee keep the diary, the lots and the board; the shed and the crew are the
 * Solo Farmer plan's.
 */
class TierModuleAccess
{
    /** Route-name patterns, the tier key they need, and what to say when it is missing. */
    private const RULES = [
        ['sm.workers',     'workers',   'Workers come with {plan}. Keep your crew, their work days and their pay on every activity.'],
        ['sm.workers.*',   'workers',   'Workers come with {plan}. Keep your crew, their work days and their pay on every activity.'],
        ['workers.global',   'workers', 'Workers come with {plan}. Keep your crew, their work days and their pay on every activity.'],
        ['workers.global.*', 'workers', 'Workers come with {plan}. Keep your crew, their work days and their pay on every activity.'],
        ['sm.bale',        'workers',   'The Bale Record comes with {plan}. Keep what each worker borrowed and paid back.'],
        ['sm.bale.*',      'workers',   'The Bale Record comes with {plan}. Keep what each worker borrowed and paid back.'],
        ['equipment.*',    'inventory', 'Equipment comes with {plan}. Keep what your farm owns and who holds it.'],
        ['sm.inventory',   'inventory', 'The Inventory comes with {plan}. Keep the stock in your shed and see what each activity uses.'],
        ['sm.inventory.*', 'inventory', 'The Inventory comes with {plan}. Keep the stock in your shed and see what each activity uses.'],
        // Maps leave Libre (2026-10-12): no map is drawn, so no map service is asked.
        ['maps.page', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        ['sm.map', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        ['sm.map.*', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        ['sm.maps', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        // And every map door inside a season (2026-10-14, the owner): a lot's own
        // map, attaching a saved map to a lot, and pinning where a lot is.
        ['sm.lots.map', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        ['sm.lots.map.*', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        ['sm.lots.pin', 'maps', 'Maps come with {plan}. Draw your lots on the satellite map, measure them and pin what matters.'],
        // Satellite Weather and the NPK Plus calculator leave Libre (2026-10-17, the owner): every
        // page and call of both, Anee's readings included. No week pass since 2026-11-18: the plan opens it.
        ['sky.*', 'skyWeather', 'Satellite Weather comes with {plan}. Watch the clouds, rain and typhoon paths over your farm and ask Anee what they mean for your lot.'],
        ['npk.*', 'npkPlus', 'The NPK Plus calculator comes with {plan}. Add up every nutrient in your fertilizer plan and see if it is enough for your crop and the yield you want.'],

        /* The plans of 2026-12-15 (the owner's lists). Binhi's tools need no rule: every plan has them, and a member
           with no plan never gets past EnsureSubscriptionActive. */
        // Punla.
        ['whatp.*', 'whatToPlant', 'What to Plant comes with {plan}. Anee compares the crops that fit your land, water, season and market.'],
        ['wtp.*', 'whenToPlant', 'When to Plant comes with {plan}. Pick your safest planting week from twenty years of your town\'s weather.'],
        ['vary.*', 'varietyRanking', 'Variety Ranking comes with {plan}. Anee ranks the varieties for your own lot.'],
        ['lcc.*', 'lcc', 'The LCC Checker comes with {plan}. Read your palay\'s leaf color and know the week it needs nitrogen.'],
        ['market.*', 'marketPrices', 'The Market Price Forecast comes with {plan}. See where the price of your crop is heading.'],
        // Uhay.
        ['draw.page', 'draw', 'Draw comes with {plan}. Draw your lots, canals and paths and plan the layout of the farm.'],
        ['sm.draw', 'draw', 'Draw comes with {plan}. Draw your lots, canals and paths and plan the layout of the farm.'],
        ['sm.draw.*', 'draw', 'Draw comes with {plan}. Draw your lots, canals and paths and plan the layout of the farm.'],
        ['bilad.*', 'bentaBilad', 'The Benta o Bilad Calculator comes with {plan}. See if selling wet or drying first pays you more.'],
        ['hatian.*', 'hatian', 'The Hatian Calculator comes with {plan}. Work out the fair share of the owner and the farm manager.'],
        ['pb.*', 'protocolBuilder', 'The Protocol Builder comes with {plan}. Build your own crop program by days after planting.'],
        ['landprep.*', 'landPrep', 'The Land Prep Planner comes with {plan}. Plan the plowing, harrowing and leveling for your soil and the weather.'],
        ['sat.*', 'satellite', 'Satellite Analysis comes with {plan}. See from space which part of your field falls behind.'],
        ['heatmap.*', 'heatMap', 'The Heat Map Forecast comes with {plan}. See the hot days and the best hours to spray and fertilize.'],
        ['compat.*', 'compat', 'The Spray Compatibility Checker comes with {plan}. Check which products can share one tank before you mix them.'],
        // Ani.
        ['pb.coverage', 'coverage', 'The Coverage Planner comes with {plan}. See how many days each spray and fertilizer keeps working.'],
        ['pb.coverage.*', 'coverage', 'The Coverage Planner comes with {plan}. See how many days each spray and fertilizer keeps working.'],
        ['sm.effect', 'coverage', 'The Coverage Planner comes with {plan}. See how many days each spray and fertilizer keeps working.'],
        ['sm.effect.*', 'coverage', 'The Coverage Planner comes with {plan}. See how many days each spray and fertilizer keeps working.'],
        ['pb.npk', 'npkPlus', 'The NPK Plus calculator comes with {plan}. Count every bag each lot needs for its target yield.'],
        ['pb.npk.*', 'npkPlus', 'The NPK Plus calculator comes with {plan}. Count every bag each lot needs for its target yield.'],
        ['sm.npk', 'npkPlus', 'The NPK Plus calculator comes with {plan}. Count every bag each lot needs for its target yield.'],
        ['sm.npk.*', 'npkPlus', 'The NPK Plus calculator comes with {plan}. Count every bag each lot needs for its target yield.'],
        ['seedcalc.*', 'seedCount', 'The Seed Count and Distance Calculator comes with {plan}. Know how much seed to buy and how far apart to plant.'],
        ['sm.labor.report', 'laborReport', 'The Labor Report comes with {plan}. Every worker\'s days and pay for the season, lot by lot.'],
        ['ai.index', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.home', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.ask', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.ask.*', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.photo', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.photo.*', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.attach.*', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.conversation*', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['ai.worker-chats*', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
        ['sm.ai', 'chat', 'Chat with Anee comes with {plan}. Ask your smart farm technician anything and show her a photo of the problem.'],
    ];

    /** Routes a pattern above would catch that every plan keeps: a drawing's thumbnail, the seed count How to Plant uses. */
    private const EXCEPT = ['sm.draw.thumb', 'seedcalc.count'];

    /**
     * Retired "for now" (2026-12-15, the owner): Crop Protocol, Compare Reports, the Collab Room and View as Protocol.
     * Shut for everyone but the admins (Tier::retired), as if they were not there.
     */
    private const RETIRED = [
        ['proto.*', 'cropProtocol'],
        ['compare.*', 'compareReports'], ['sm.compare.*', 'compareReports'],
        ['sm.chat', 'collab'], ['sm.chat.*', 'collab'], ['sm.board', 'collab'], ['sm.board.*', 'collab'],
        ['sm.collab', 'collab'], ['sm.collab.*', 'collab'], ['sm.call.*', 'collab'], ['sm.ai.group.*', 'collab'],
        ['sm.protocol.*', 'viewAsProtocol'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $name = (string) optional($request->route())->getName();
        if ($name === '') {
            return $next($request);
        }

        foreach (self::RETIRED as [$pattern, $key]) {
            if (Str::is($pattern, $name) && Tier::retired($key)) {
                abort($request->expectsJson() || $request->ajax()
                    ? response()->json(['success' => false, 'message' => 'This tool is resting for now.'], 404)
                    : redirect()->route('app.dashboard')->with('error', 'That tool is resting for now.'));
            }
        }
        if (in_array($name, self::EXCEPT, true)) {
            return $next($request);
        }

        foreach (self::RULES as [$pattern, $key, $say]) {
            if (Str::is($pattern, $name) && ! Tier::farmCan($key)) {
                Tier::farmDenyFor($key, $say);
            }
        }

        return $next($request);
    }
}
