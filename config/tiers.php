<?php

/**
 * anee.io subscription tiers — the v5 ladder (2026-09-08).
 *
 * Prices here are for DISPLAY; the chargeable price lives in the mother
 * app's ecom products and flows in via Plan/Subscription records. `match`
 * lists the keywords looked for in a subscription's planKey/planName to
 * decide the tier. Legacy plans map UP (basic → solo, boss/lifetime →
 * owner) so nobody who ever paid is downgraded by the new ladder. A user
 * with no active subscription is 'libre' — the free floor.
 *
 * Two AI switches, read by different doors: `ai` is Anee herself -- the
 * chat, the credit shop, Realign by Anee, every run that spends a credit --
 * and `aiAnalyses` is the four analysis wizards (What to Plant, When to
 * Plant, Variety Research, Crop Protocol). Libre has neither; Libre + Anee
 * (2026-09-18) is Libre with both, for ₱100 a month (₱70 until 2026-11-18): the same farm limits,
 * no ads (Ads::showTo() shows them to Libre only), and the whole of Anee. Solo and Owner have always had both.
 *
 * Every limit the gates read lives HERE and only here. null = unlimited.
 * The comparison table (App\Support\PlanCompare, on /pricing/compare and the
 * app's My Subscription) and the plan each How It Works tool names
 * (HowItWorks::planOf) are read off these keys. `features` and `excludes`
 * are the plan cards' lines and `sheet` the upgrade sheet's (app.js reads
 * it through Region::js()): words, so keep them true to the keys when a
 * key changes (2026-10-18: offline is on every plan, the field helpers,
 * Satellite Weather, NPK Plus and Maps come with Libre + Anee).
 * Schedule-scoped limits (lots, workers, video on a farm…) are judged by
 * the SCHEDULE OWNER's tier — a worker inside a farm rides the owner's
 * plan. Personal limits (storage, community, discussions) are the user's
 * own. See App\Support\Tier for the single reader.
 */
return [
    'libre' => [
        'name'    => 'Libre',
        'price'   => 0,
        'period'  => 'forever',
        'match'   => [],   // never matched from a paid plan — it is the floor
        'tagline' => 'Prove the habit. Your farm diary, free.',

        'schedulesActive'   => 1,
        'schedulesArchived' => 1,
        'lotsPerSchedule'   => 1,
        'mapsTotal'         => 3,
        'maps'              => false,   // the Maps module: Libre + Anee and up (2026-10-12)
        'workersPerSchedule' => 0,      // the Workers module is the Solo Farmer plan's (2026-09-19)
        'workers'           => false,
        'fieldHelpers'      => false,   // the field helpers (App\Support\FieldPack): locked on Libre, open from Libre + Anee up; no add-on since 2026-10-18
        'skyWeather'        => false,   // Satellite Weather and the NPK Plus calculator: from Libre + Anee up (2026-10-17, the owner)
        'npkPlus'           => false,
        'bentaBilad'        => true,    // the Benta o Bilad Calculator: every plan (2026-10-19)
        'hatian'            => true,    // the Hatian Calculator: every plan (2026-10-26)
        'marketPrices'      => false,   // the Market Price Forecast: Libre + Anee and up (2026-10-29, the owner)
        'heatMap'           => false,   // the Heat Map Forecast: Libre + Anee and up, no credits (2026-11-17, the owner)
        'seedCount'         => false,   // the Seed Count and Distance Calculator: Libre + Anee and up (2026-10-29, the owner)
        'howToPlant'        => false,   // How to Plant: Libre + Anee and up (2026-10-29, the owner)
        'inventory'         => false,   // and so is the shed
        'workerLogins'      => false,
        'videoRecording'    => false,
        'voiceFarm'         => true,    // farm-side voice notes: centavos, habit-building
        'weatherDays'       => 2,       // today + tomorrow
        'weatherNow'        => false,   // the greeting reads the day's forecast, not the sky right now
        'docUploads'        => false,
        'collab'            => false,
        'reportsAll'        => false,   // labor report only
        'offline'           => true,    // always on, every plan (2026-10-12)
        'auditLogs'         => false,   // the Logs diary is the Owner tier's story
        'discussionCreate'  => false,
        'discussionJoin'    => 1,
        'discussionPrivateJoin' => false,   // open rooms only — locked doors are a paid privilege
        'communityVideo'    => false,
        'communityVoice'    => false,
        'storageGb'         => 1,
        'creditsOnGrant'    => 20,      // the starter, kept for the day they add Anee
        'creditsMonthly'    => 0,
        'ai'                => false,   // Anee is the ₱100 step up: Libre + Anee
        'aiAnalyses'        => false,

        // By the season's stages, as the dashboard groups its tools (2026-12-02, the owner: "update plans and prices
        // ... now that we fixed how the features are organized").
        'features' => [
            '1 active season (+1 archived)',
            'Activities, notes, tags and growth stages',
            'Planning: the Protocol Builder',
            'Growing: the weather today and tomorrow, and the LCC Checker with your own chart',
            'Harvest and selling: Benta o Bilad, the Hatian Calculator, observations and the labor report',
            'Global Lots, contacts, drawings, photos and voice notes',
            'Community, the farm news and offline mode',
            '1 GB storage',
            'Shows a few ads',
        ],
        'excludes' => [
            'Anee: AI chat and credits (Libre + Anee)',
            'Planning: When and What to Plant, Variety Ranking, Crop Protocol, Land Prep, NPK Plus, Market Price, Seed Spacing, How to Plant (Libre + Anee)',
            'Growing: Satellite Analysis and Weather, the Heat Map, the weed, pest, disease and nutrient finders (Libre + Anee)',
            'Maps (Libre + Anee)',
            'Workers and inventory (Solo Farmer)',
            'Video recording, worker logins, Collab Room',
            'Full weather, all reports, document uploads',
        ],
    ],

    /* Libre, plus Anee. Every farm limit above, word for word -- the one
       season, the one lot, the two days of weather -- with no ads, and the
       whole of Anee: the chat, the four analyses, Realign, and the credit
       shop. Since 2026-10-29 the Market Price Forecast, Seed Count and
       Distance and How to Plant start here too. */
    'libreAnee' => [
        'name'    => 'Libre + Anee',
        'price'   => 100,   // ₱70 until 2026-11-18 (the owner); Satellite Weather came into the plan the same day
        'period'  => 'month',
        'priceYear' => 1000,
        'match'   => ['libre + anee', 'libre-anee', 'libre+anee', 'libre anee', 'libreanee'],
        'tagline' => 'Your free diary, with Anee beside you.',

        'schedulesActive'   => 1,
        'schedulesArchived' => 1,
        'lotsPerSchedule'   => 1,
        'mapsTotal'         => 3,
        'maps'              => true,
        'workersPerSchedule' => 0,
        'workers'           => false,
        'fieldHelpers'      => true,
        'skyWeather'        => true,
        'npkPlus'           => true,
        'bentaBilad'        => true,    // the Benta o Bilad Calculator: every plan (2026-10-19)
        'hatian'            => true,    // the Hatian Calculator: every plan (2026-10-26)
        'marketPrices'      => true,    // Libre + Anee and up (2026-10-29, the owner)
        'heatMap'           => true,    // the Heat Map Forecast (2026-11-17)
        'seedCount'         => true,    // Libre + Anee and up (2026-10-29, the owner)
        'howToPlant'        => true,    // Libre + Anee and up (2026-10-29, the owner)
        'inventory'         => false,
        'workerLogins'      => false,
        'videoRecording'    => false,
        'voiceFarm'         => true,
        'weatherDays'       => 2,
        'weatherNow'        => false,
        'docUploads'        => false,
        'collab'            => false,
        'reportsAll'        => false,
        'offline'           => true,
        'auditLogs'         => false,
        'discussionCreate'  => false,
        'discussionJoin'    => 1,
        'discussionPrivateJoin' => false,
        'communityVideo'    => false,
        'communityVoice'    => false,
        'storageGb'         => 1,
        'creditsOnGrant'    => 0,       // the 20 starter credits came with the account
        'creditsMonthly'    => 0,
        'ai'                => true,
        'aiAnalyses'        => true,

        // Anee Auto is left out while its doors are shut (AutoLock::DOORS, 2026-11-30).
        'features' => [
            'Everything in Libre',
            'Anee AI chat: ask anything, show a photo',
            'Planning: When to Plant, What to Plant, Variety Ranking, the Variety Finder, Crop Protocol, the Coverage Planner, NPK Plus, the Market Price Forecast, the Land Prep Planner, the Seed Spacing Calculator and How to Plant',
            'Growing and crop care: Satellite Analysis, Satellite Weather, the Heat Map Forecast, the LCC Checker with photos, the weed, pest, disease and nutrient finders and the Compatibility Checker',
            'Realign by Anee: the true growth stage of a lot',
            'Maps: draw and measure up to 3 fields',
            'Buy AI credit packs whenever you need more',
            'No ads',
        ],
        'sheet' => [
            'Your Libre plan exactly as it is',
            'Anee AI chat: ask anything, show a photo',
            'Planning: When and What to Plant, Crop Protocol, Land Prep, NPK Plus, Market Price, Seed Spacing',
            'Growing: Satellite Analysis and Weather, the Heat Map, the weed, pest, disease and nutrient finders',
            'Maps for 3 fields, and Realign by Anee',
            'Buy AI credit packs whenever you need more, and no ads',
        ],
        'excludes' => [
            'Workers and inventory (Solo Farmer)',
            'Video recording, worker logins, Collab Room',
            'Full weather, all reports, document uploads',
        ],
    ],

    'solo' => [
        'name'    => 'Solo Farmer',
        'price'   => 200,
        'period'  => 'month',
        'priceYear' => 1800,
        'match'   => ['solo', 'basic'],
        'tagline' => 'Run your whole season, on your own.',

        'schedulesActive'   => 3,
        'schedulesArchived' => 5,
        'lotsPerSchedule'   => 5,
        'mapsTotal'         => null,
        'maps'              => true,
        'workersPerSchedule' => null,
        'workers'           => true,
        'fieldHelpers'      => true,
        'skyWeather'        => true,
        'npkPlus'           => true,
        'bentaBilad'        => true,    // the Benta o Bilad Calculator: every plan (2026-10-19)
        'hatian'            => true,    // the Hatian Calculator: every plan (2026-10-26)
        'marketPrices'      => true,    // the Market Price Forecast: every plan, no credits (2026-10-27)
        'heatMap'           => true,    // the Heat Map Forecast (2026-11-17)
        'seedCount'         => true,    // the Seed Count and Distance Calculator: every plan (2026-10-19)
        'howToPlant'        => true,    // How to Plant, the traditional way crop by crop: every plan (2026-10-19)
        'inventory'         => true,
        'workerLogins'      => false,   // logins are the Owner tier's story
        'videoRecording'    => true,
        'voiceFarm'         => true,
        'weatherDays'       => null,
        'weatherNow'        => true,    // the greeting reads the sky as it is right now
        'docUploads'        => true,
        'collab'            => false,   // the room is the Owner tier's story
        'reportsAll'        => true,
        'offline'           => true,
        'auditLogs'         => false,
        'discussionCreate'  => false,
        'discussionJoin'    => null,
        'discussionPrivateJoin' => true,
        'communityVideo'    => true,
        'communityVoice'    => true,
        'storageGb'         => 6,
        'creditsOnGrant'    => 30,
        'creditsMonthly'    => 30,
        'ai'                => true,
        'aiAnalyses'        => true,

        'features' => [
            'Everything in Libre + Anee',
            '3 active seasons (+5 archived), up to 5 lots each',
            'Growing: the full weather forecast and the weather right now',
            'Harvest and selling: every report, with Compare Reports and the Anee Season Report',
            'Workers (without logins), Global Workers and inventory',
            'Unlimited maps, video and voice recording, document uploads',
            'Full community access',
            '30 AI credits each renewal, and you can buy more',
            '6 GB storage (you can add more)',
            'No ads',
        ],
        'sheet' => [
            'Everything in Libre + Anee',
            '3 active seasons, 5 lots each',
            'The full weather, and every report with Compare Reports',
            'Workers (without logins) and inventory',
            'Unlimited maps, video and voice, documents, no ads',
            '30 AI credits every renewal, 6 GB storage',
        ],
        'excludes' => [
            'Worker logins and the Collab Room (Farm Owner)',
            'Creating community discussions',
        ],
    ],

    'owner' => [
        'name'    => 'Farm Owner',
        'price'   => 600,
        'period'  => 'month',
        'priceYear' => 6480,   // a year saves at least 10% (2026-10-19, the owner): 12 x 600 less 10%
        'match'   => ['owner', 'farm owner', 'boss', 'lifetime', 'life time'],
        'tagline' => 'Run the whole farm, with your crew.',

        'schedulesActive'   => null,
        'schedulesArchived' => null,
        'lotsPerSchedule'   => null,
        'mapsTotal'         => null,
        'maps'              => true,
        'workersPerSchedule' => null,
        'workers'           => true,
        'fieldHelpers'      => true,
        'skyWeather'        => true,
        'npkPlus'           => true,
        'bentaBilad'        => true,    // the Benta o Bilad Calculator: every plan (2026-10-19)
        'hatian'            => true,    // the Hatian Calculator: every plan (2026-10-26)
        'marketPrices'      => true,    // the Market Price Forecast: every plan, no credits (2026-10-27)
        'heatMap'           => true,    // the Heat Map Forecast (2026-11-17)
        'seedCount'         => true,    // the Seed Count and Distance Calculator: every plan (2026-10-19)
        'howToPlant'        => true,    // How to Plant, the traditional way crop by crop: every plan (2026-10-19)
        'inventory'         => true,
        'workerLogins'      => true,
        'videoRecording'    => true,
        'voiceFarm'         => true,
        'weatherDays'       => null,
        'weatherNow'        => true,    // the greeting reads the sky as it is right now
        'docUploads'        => true,
        'collab'            => true,
        'reportsAll'        => true,
        'offline'           => true,
        'auditLogs'         => true,
        'discussionCreate'  => true,
        'discussionJoin'    => null,
        'discussionPrivateJoin' => true,
        'communityVideo'    => true,
        'communityVoice'    => true,
        'storageGb'         => 15,
        'creditsOnGrant'    => 100,
        'creditsMonthly'    => 100,
        'ai'                => true,
        'aiAnalyses'        => true,

        'features' => [
            'Everything in Solo Farmer, unlimited',
            'Worker logins and access levels',
            'Collab Room: team chat, whiteboard, calls',
            'The Logs diary: every change and who made it',
            'Create community discussions',
            '100 AI credits each renewal, and you can buy more',
            '15 GB storage (you can add more)',
            'No ads',
        ],
        'sheet' => [
            'Everything in Solo Farmer, unlimited',
            'Worker logins and access levels',
            'Collab Room: team chat, whiteboard, calls',
            '100 AI credits every renewal, 15 GB storage',
        ],
        'excludes' => [],
    ],

    /* Internal only — derived from isSuperAdmin(), never sold, never shown
       on the pricing page. Everything unlimited, admin panel included. */
    'admin' => [
        'name'    => 'Admin',
        'price'   => null,
        'period'  => 'internal',
        'match'   => [],
        'tagline' => 'The house account.',

        'schedulesActive'   => null,
        'schedulesArchived' => null,
        'lotsPerSchedule'   => null,
        'mapsTotal'         => null,
        'maps'              => true,
        'workersPerSchedule' => null,
        'workers'           => true,
        'fieldHelpers'      => true,
        'skyWeather'        => true,
        'npkPlus'           => true,
        'bentaBilad'        => true,    // the Benta o Bilad Calculator: every plan (2026-10-19)
        'hatian'            => true,    // the Hatian Calculator: every plan (2026-10-26)
        'marketPrices'      => true,    // the Market Price Forecast: every plan, no credits (2026-10-27)
        'heatMap'           => true,    // the Heat Map Forecast (2026-11-17)
        'seedCount'         => true,    // the Seed Count and Distance Calculator: every plan (2026-10-19)
        'howToPlant'        => true,    // How to Plant, the traditional way crop by crop: every plan (2026-10-19)
        'inventory'         => true,
        'workerLogins'      => true,
        'videoRecording'    => true,
        'voiceFarm'         => true,
        'weatherDays'       => null,
        'weatherNow'        => true,    // the greeting reads the sky as it is right now
        'docUploads'        => true,
        'collab'            => true,
        'reportsAll'        => true,
        'offline'           => true,
        'auditLogs'         => true,
        'discussionCreate'  => true,
        'discussionJoin'    => null,
        'discussionPrivateJoin' => true,
        'communityVideo'    => true,
        'communityVoice'    => true,
        'storageGb'         => null,
        'creditsOnGrant'    => 0,
        'creditsMonthly'    => 0,
        'ai'                => true,
        'aiAnalyses'        => true,

        'features' => [],
        'excludes' => [],
    ],
];
