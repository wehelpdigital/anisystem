<?php

/**
 * anee.io's plans, v6 (2026-12-15, the owner): no free plan any more. Four paid plans, by the month only, each
 * adding tools to the one below it. Everything not named for a plan is the basic every plan has. Named for the life of a
 * crop at first: Binhi (the seed), Punla (the seedling), Uhay (the grain head) and Ani (the harvest). Renamed 2026-12-16
 * (the owner: "change the tiers, its too vague", the success names): Success Starter, Success Planner, Successful
 * Farmer and Success Leader. The keys stay binhi, punla, uhay and ani (subscriptions, orders, links and cookies use
 * them); only `name` is shown, and Plans::shownName() reads the old names in stored rows as the new ones.
 *
 *   Binhi  PHP 195 (regular 500): the library. How to Plant, the Pest, Disease and Nutrient Deficiency Finders,
 *          the Weed Helper, Latest in Agriculture and the Variety Finder.
 *   Punla  PHP 245 (regular 650): + What to Plant, When to Plant, the Market Price Forecast, Variety Ranking,
 *          the LCC Checker and the Nutrient guides.
 *   Uhay   PHP 335 (regular 950): + Maps, Draw, Benta o Bilad, Hatian, the Protocol Builder, the Land Prep Planner,
 *          Satellite Analysis, the Heat Map Forecast and the Compatibility Checker.
 *   Ani    PHP 425 (regular 1,250, the owner named none: the others' 35 to 39 percent kept): + worker logins, NPK Plus,
 *          the Coverage Planner, the Seed Count and Distance Calculator, Satellite Weather, Chat with Anee, the labor,
 *          expenses and profit reports, the Anee Season Report and Analyze So Far.
 *
 * The offer prices hold while App\Support\Offer's clock runs; App\Support\Plans prices a purchase. Crop Protocol,
 * Compare Reports, the Collab Room and View as Protocol are retired "for now": `retired` lists them, and Tier::retired()
 * keeps their doors shut for everyone but the admins. The ladder and the retired list live in config/plans.php.
 *
 * 'none' is a member with no paid plan: every door shut, their own seasons and records included (the owner, same day:
 * "when subscription is not paid, make sure you lock even those saved created by clients or users"). The
 * EnsureSubscriptionActive middleware sends them to the plans; nothing of theirs is deleted.
 *
 * Every limit the gates read lives HERE and only here. null = unlimited. Tier is the only reader. `match` lists the
 * words looked for in a subscription's planKey/planName to decide the plan; the old plans' words map to the plan
 * that has what they had (Libre + Anee to Binhi, Solo Farmer to Uhay, Farm Owner to Ani).
 */

// The plans from the lowest up.
$ladder = ['binhi', 'punla', 'uhay', 'ani'];

// The first plan each tool comes with.
$from = [
    // Binhi, the library. The finders were one key (fieldHelpers); each has its own now, the Compatibility Checker
    // being an Uhay tool.
    'fieldHelpers' => 'binhi', 'howToPlant' => 'binhi', 'pestFinder' => 'binhi', 'diseaseFinder' => 'binhi',
    'nutrientFinder' => 'binhi', 'weedHelper' => 'binhi', 'news' => 'binhi', 'varietyFinder' => 'binhi',
    // Punla. aiAnalyses is the planting analyses (What and When to Plant, Variety Ranking).
    'aiAnalyses' => 'punla', 'whatToPlant' => 'punla', 'whenToPlant' => 'punla', 'marketPrices' => 'punla',
    'varietyRanking' => 'punla', 'lcc' => 'punla', 'nutrientGuides' => 'punla',
    // Uhay.
    'maps' => 'uhay', 'draw' => 'uhay', 'bentaBilad' => 'uhay', 'hatian' => 'uhay', 'protocolBuilder' => 'uhay',
    'landPrep' => 'uhay', 'satellite' => 'uhay', 'heatMap' => 'uhay', 'compat' => 'uhay',
    // Ani. reportsAll is every farm report, labor included now.
    'workerLogins' => 'ani', 'npkPlus' => 'ani', 'coverage' => 'ani', 'seedCount' => 'ani', 'skyWeather' => 'ani',
    'chat' => 'ani', 'reportsAll' => 'ani', 'laborReport' => 'ani', 'expensesReport' => 'ani', 'profitReport' => 'ani',
    'seasonReport' => 'ani', 'soFar' => 'ani',
];

// The basic: what every plan has, with the same farm limits on every plan.
$basic = [
    'schedulesActive'   => null,
    'schedulesArchived' => null,
    'lotsPerSchedule'   => null,
    'mapsTotal'         => null,
    'workersPerSchedule' => null,
    'workers'           => true,
    'inventory'         => true,
    'videoRecording'    => true,
    'voiceFarm'         => true,
    'weatherDays'       => null,
    'weatherNow'        => true,
    'docUploads'        => true,
    'offline'           => true,
    'auditLogs'         => true,
    'discussionCreate'  => true,
    'discussionJoin'    => null,
    'discussionPrivateJoin' => true,
    'communityVideo'    => true,
    'communityVoice'    => true,
    'storageGb'         => 10,
    // No plan comes with credits (2026-12-15, the owner: "remove all free credits just ask the user to pay"):
    // Anee's chat and analyses run on credits sold separately in packs (Plans::CREDIT_TOOLS marks them).
    'creditsOnGrant'    => 0,
    'creditsMonthly'    => 0,
    // Anee's spending (the credit shop, Realign by Anee, the analyses' runs) is every plan's; the chat is Ani's.
    'ai'                => true,
    'realign'           => true,
    // Retired for now (Tier::retired): shut on every plan.
    'collab'            => false,
    'cropProtocol'      => false,
    'compareReports'    => false,
    'viewAsProtocol'    => false,
];

$plans = [
    'binhi' => [
        'name' => 'Success Starter', 'price' => 195, 'was' => 500, 'period' => 'month',
        'match' => ['binhi', 'success starter', 'libre + anee', 'libre-anee', 'libre+anee', 'libre anee', 'libreanee'],
        'tagline' => 'The library: what to plant, how, and what is wrong with the crop.',
    ],
    'punla' => [
        'name' => 'Success Planner', 'price' => 245, 'was' => 650, 'period' => 'month',
        'match' => ['punla', 'success planner'],
        'tagline' => 'Plan the season: the crop, the week and the seed.',
    ],
    'uhay' => [
        'name' => 'Successful Farmer', 'price' => 335, 'was' => 950, 'period' => 'month',
        'match' => ['uhay', 'successful farmer', 'solo', 'basic'],
        'tagline' => 'Map the field, prepare the land, watch it from space.',
    ],
    'ani' => [
        'name' => 'Success Leader', 'price' => 425, 'was' => 1250, 'period' => 'month',
        'match' => ['ani', 'success leader', 'owner', 'farm owner', 'boss', 'lifetime', 'life time'],
        'tagline' => 'Everything, with Anee to talk to and every report.',
    ],
];

$out = [];
foreach ($ladder as $i => $key) {
    $tools = [];
    foreach ($from as $tool => $first) {
        $tools[$tool] = array_search($first, $ladder, true) <= $i;
    }
    $out[$key] = $plans[$key] + $tools + $basic;
}

// No paid plan: everything shut (EnsureSubscriptionActive keeps them on the plans page anyway).
$out['none'] = [
    'name' => 'No plan', 'price' => null, 'was' => null, 'period' => 'none', 'match' => [],
    'tagline' => 'Choose a plan to open your farm.',
] + array_map(fn ($v) => is_bool($v) ? false : (is_int($v) || $v === null ? 0 : $v), array_fill_keys(array_keys($from), false) + $basic);

/* Internal only: derived from isSuperAdmin(), never sold, never shown. Everything open, the retired tools too,
   so the admins can still reach them. */
$out['admin'] = [
    'name' => 'Admin', 'price' => null, 'was' => null, 'period' => 'internal', 'match' => [],
    'tagline' => 'The house account.',
] + array_fill_keys(array_keys($from), true) + array_merge($basic, [
    'storageGb' => null, 'collab' => true, 'cropProtocol' => true, 'compareReports' => true, 'viewAsProtocol' => true,
]);

return $out;
