<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public SaaS site
|--------------------------------------------------------------------------
*/

// Public, link-based shares (no auth) — the unguessable token is the key.
Route::get('/s/{token}', [App\Http\Controllers\ShareController::class, 'schedule'])->name('share.schedule');
Route::get('/s/{token}/a/{activity}', [App\Http\Controllers\ShareController::class, 'activity'])->name('share.activity');
Route::get('/s/{token}/d/{date}', [App\Http\Controllers\ShareController::class, 'day'])->where('date', '\d{4}-\d{2}-\d{2}')->name('share.day');

// Worker login invite (no auth) — set a password from the emailed link.
// Runtime uploads on Railway live only in storage/app/public (public/storage
// is a committed directory there, not a symlink) — misses fall through to
// this and stream from the real disk. See StorageFallbackController.
// Cookie-free on purpose: these responses carry Cache-Control public/immutable,
// and StartSession would stamp a Set-Cookie onto them — a session cookie inside
// a publicly cacheable object. Media needs no session; the app middlewares
// below it are auth-gated and no-op without one.
Route::get('/storage/{path}', App\Http\Controllers\StorageFallbackController::class)
    ->where('path', '.+')
    ->withoutMiddleware([
        Illuminate\Cookie\Middleware\EncryptCookies::class,
        Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        Illuminate\Session\Middleware\StartSession::class,
        Illuminate\View\Middleware\ShareErrorsFromSession::class,
        App\Http\Middleware\EnforceSingleSession::class,
        App\Http\Middleware\RefreshRememberCookie::class,
        App\Http\Middleware\UpdateLastSeen::class,
    ])
    ->name('storage.fallback');

// The Tagalog help flags' glossary (App\Support\Tagalog): the same words for
// everyone, fetched once on the first tap and cached for a year under its
// version. Outside the web group, so no session, cookie or query rides along.
Route::get('/tl/glossary.json', [App\Http\Controllers\TagalogController::class, 'glossary'])
    ->withoutMiddleware('web')
    ->name('tl.glossary');

// A newsroom's small icon beside a news roundup's story (2026-10-16): no session either.
Route::get('/news-icon/{host}', [App\Http\Controllers\NewsIconController::class, 'show'])
    ->where('host', '[A-Za-z0-9.-]+')
    ->withoutMiddleware('web')
    ->name('news.icon');

/**
 * Which build is actually serving? "The fix is pushed" and "the fix is live"
 * are different claims, and without this the difference is guesswork: it
 * reports whether the deployed source carries a couple of named markers, plus
 * the commit Railway built. Feature names and a short SHA only — nothing that
 * is not already visible in the UI or the repo.
 */
Route::get('/deploy-check', function (\Illuminate\Http\Request $request) {
    $activities = resource_path('views/sm/activities.blade.php');
    $source = is_file($activities) ? (string) file_get_contents($activities) : '';

    /* ?probe=home renders the homepage here and says what went wrong if it
       did not -- class and message only, never a trace. A 500 on a host
       whose logs are a dashboard away is otherwise a guess, and on the day
       the app moved hosts it took four guesses. */
    $probe = null;
    if ($request->query('probe') === 'home') {
        try {
            $probe = ['ok' => true, 'bytes' => strlen(app(\App\Http\Controllers\PublicController::class)->home($request)->render())];
        } catch (\Throwable $e) {
            $probe = ['ok' => false, 'error' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 240), 'at' => basename($e->getFile()).':'.$e->getLine()];
        }
    }

    return response()->json([
        // Railway named the commit; Laravel Cloud builds from a clone whose .git comes along, so HEAD names it there.
        'commit' => substr((string) (env('RAILWAY_GIT_COMMIT_SHA') ?: rescue(function () {
            $head = trim((string) @file_get_contents(base_path('.git/HEAD')));
            if (! str_starts_with($head, 'ref: ')) {
                return $head;
            }
            $ref = substr($head, 5);
            $sha = trim((string) @file_get_contents(base_path('.git/' . $ref)));
            if ($sha === '' && preg_match('/^([0-9a-f]{40}) ' . preg_quote($ref, '/') . '$/m', (string) @file_get_contents(base_path('.git/packed-refs')), $m)) {
                $sha = $m[1];
            }

            return $sha;
        }, '', false) ?: 'unknown'), 0, 7),
        // When the build ran: Composer writes the autoloader then.
        'builtAt' => (string) (env('RAILWAY_DEPLOYMENT_ID') ?: (is_file(base_path('vendor/composer/autoload_real.php')) ? date('c', (int) filemtime(base_path('vendor/composer/autoload_real.php'))) : 'unknown')),
        // Google Analytics (App\Support\SiteAnalytics): the ids the mother set (SiteTags), or the code's own until it saves them.
        'analytics' => ['on' => \App\Support\SiteTags::analyticsOn(), 'container' => \App\Support\SiteAnalytics::container(), 'measurement' => \App\Support\SiteTags::measurement(),
            'from' => \App\Support\SiteTags::stored() === null ? 'code' : 'mother', 'serverEvents' => filled(config('services.analytics.api_secret'))],
        // Meta's ads (App\Support\MetaAds): a Pixel id set in the mother, and the Conversions API token on this server.
        'meta' => ['pixel' => \App\Support\MetaAds::pixel() !== '', 'serverEvents' => filled(config('services.meta.capi_token')), 'testMode' => filled(config('services.meta.test_code'))],
        // Crawler addresses proven or refused today (App\Support\Crawler): Google must keep getting the guides' text.
        'crawlers' => \App\Support\Crawler::stats(),
        'markers' => [
            'eyeFilterButton' => str_contains($source, 'id="viewFilterBtn"'),
            'dragGrip' => str_contains($source, 'A grip says the card can be dragged'),
            'versionsButton' => str_contains($source, 'id="versionsSheetBtn"'),
            // Checkable with no sign-in: a probe logging in to look signs the
            // owner out elsewhere (the single-session rule), so live checks
            // read these instead.
            'cashBump' => str_contains($source, 'dhCashBump'),
            'wtpMonths' => str_contains((string) @file_get_contents(resource_path('views/when-to-plant/index.blade.php')), 'id="wtpMonths"'),
            'wtpWeeks' => str_contains((string) @file_get_contents(resource_path('views/when-to-plant/index.blade.php')), 'wtp-wks'),
            'reportSlice' => str_contains((string) @file_get_contents(resource_path('views/sm/expenses-report.blade.php')), 'sliceWordsOf'),
            'wtpTyphoon' => str_contains((string) @file_get_contents(resource_path('views/when-to-plant/index.blade.php')), 'wtp-ty-bar'),
            'dsrRice' => isset(\App\Support\CropCatalog::CROPS['rice_dsr_wet']) && ! isset(\App\Support\CropCatalog::CROPS['rice_upland']),
            'cxEmbed' => str_contains((string) @file_get_contents(resource_path('views/compare/partials/result.blade.php')), 'anee-embed-open'),
            'cxWinShut' => str_contains((string) @file_get_contents(resource_path('views/compare/partials/result.blade.php')), '.cxw[hidden]'),
            'cxwFull' => str_contains((string) @file_get_contents(resource_path('views/compare/partials/result.blade.php')), "className = 'cxw'"),
            'cmpAbout' => str_contains((string) @file_get_contents(resource_path('views/compare/index.blade.php')), 'Each comparison is kept on the Saved tab.'),
            'reportAbouts' => str_contains((string) @file_get_contents(resource_path('views/sm/anee-report.blade.php')), 'you see the price before anything runs')
                && str_contains((string) @file_get_contents(resource_path('views/sm/labor-report.blade.php')), 'kept on the Saved Reports tab'),
            'aboutOneLine' => str_contains((string) @file_get_contents(resource_path('views/sm/labor-report.blade.php')), '<b>About Labor</b>')
                && str_contains((string) @file_get_contents(resource_path('views/sm/hub.blade.php')), 'class="sched-acts"'),
            'aneeRich' => str_contains((string) @file_get_contents(app_path('Http/Controllers/Manager/FarmReportController.php')), 'private function seasonFacts')
                && str_contains((string) @file_get_contents(resource_path('views/sm/anee-report.blade.php')), 'function sofarCards'),
            'pbAnalyses' => str_contains((string) @file_get_contents(resource_path('views/protocol-builder/edit.blade.php')), 'data-tab="analyses"'),
            'boardTrio' => str_contains((string) @file_get_contents(resource_path('views/sm/partials/activities-js.blade.php')), 'the stretch goes with it')
                && str_contains((string) @file_get_contents(resource_path('views/sm/activities.blade.php')), 'if (wasOpen) setTimeout(land, 300)'),
            // Maps and Draw in Global and Quick Tools: the code, and whether the
            // data move ran (no living save left on a season).
            'globalMaps' => class_exists(\App\Support\MapAccess::class) && Illuminate\Support\Facades\Route::has('maps.page')
                && Illuminate\Support\Facades\Route::has('draw.page')
                && (function () { try { return \Illuminate\Support\Facades\DB::table('as_schedule_map_saves')->where('deleteStatus', 1)->where('scheduleId', '>', 0)->count() === 0; } catch (\Throwable $e) { return false; } })(),
            'manualOrders' => class_exists(\App\Services\OrderService::class) && class_exists(\App\Services\ReceiptCheck::class)
                && is_file(resource_path('views/checkout/index.blade.php')) && is_file(resource_path('views/admin/orders.blade.php')),
            'phAtRoot' => Illuminate\Support\Facades\Route::has('ph.home') && url('/ph/pricing') === url('/pricing'),
            'landingPrecision' => isset(\App\Support\LandingPage::DEFAULTS['precision'], \App\Support\LandingPage::DEFAULTS['losses'])
                && is_file(public_path('images/site/lp/weather.webp'))
                && str_contains((string) @file_get_contents(resource_path('views/layouts/public.blade.php')), "@sectionMissing('noHeader')"),
            'landingPage' => defined(\App\Support\LandingPage::class . '::DEFAULTS_KEY')
                && class_exists(\App\Support\SignupSource::class)
                && is_file(public_path('images/site/lp/board.webp'))
                && str_contains((string) @file_get_contents(resource_path('views/layouts/public.blade.php')), 'class="hidden lg:flex items-center gap-7'),
            'ddActs' => str_contains((string) @file_get_contents(resource_path('views/sm/partials/activity-card.blade.php')), 'class="icon-btn dd-act-btn"'),
            'ddInline' => str_contains((string) @file_get_contents(resource_path('views/sm/activities.blade.php')), '.date-header > .date-header-date { max-width: max-content; }'),
            'boardDateDiff' => str_contains((string) @file_get_contents(resource_path('views/sm/partials/activities-js.blade.php')), 'function ddOpen(')
                && str_contains((string) @file_get_contents(resource_path('views/sm/partials/activities-sheets.blade.php')), 'id="dateDiffSheet"'),
            'soilAsked' => class_exists(\App\Support\SoilConditions::class)
                && str_contains((string) @file_get_contents(resource_path('views/when-to-plant/index.blade.php')), 'id="wtpSoil"'),
            'mirrorHold' => str_contains((string) @file_get_contents(resource_path('views/sm/activities.blade.php')), 'function holdAnchor('),
            'aneeGuide' => str_contains((string) @file_get_contents(resource_path('views/partials/anee-chat-guide.blade.php')), 'data-anee-guide')
                && str_contains((string) @file_get_contents(app_path('Models/AiSetting.php')), 'No fortune-telling'),
            'pbWindow' => str_contains((string) @file_get_contents(resource_path('views/protocol-builder/edit.blade.php')), 'function removeAnalysis')
                && str_contains((string) @file_get_contents(resource_path('views/protocol-builder/edit.blade.php')), "@section('body-class', 'hide-tabbar')"),
            'sitePages' => class_exists(\App\Support\SitePages::class) && Illuminate\Support\Facades\Route::has('site.crops.show')
                && Illuminate\Support\Facades\Route::has('site.preview.post') && is_file(resource_path('views/public/site/page.blade.php')),
            // 2026-10-15: the Land Prep Planner's own clock and the error that stays on the page.
            // 2026-10-15: the Land Prep Planner's round 2 and the field profiles table.
            'lpRound2' => Illuminate\Support\Facades\Route::has('landprep.check') && Illuminate\Support\Facades\Schema::hasTable('as_field_profiles'),
            // Global Lots (2026-10-16): the routes, and the lot columns the migration adds.
            'farmLots' => Illuminate\Support\Facades\Route::has('farmlots.index') && Illuminate\Support\Facades\Schema::hasColumn('as_field_profiles', 'barangay'),
            'farmLotsDuplicate' => Illuminate\Support\Facades\Route::has('farmlots.duplicate'),
            'lotUnit' => Illuminate\Support\Facades\Schema::hasColumn('as_field_profiles', 'areaUnit'),
            // The lot's answers as question and answer cards, and no crop on a lot (2026-10-16).
            'lotAnswers' => str_contains((string) @file_get_contents(resource_path('views/partials/farm-lots.blade.php')), 'fl-qa')
                && ! str_contains((string) @file_get_contents(resource_path('views/partials/farm-lots.blade.php')), 'id="flCrop"'),
            // Every crop's troubles in the field questions, with a crop filter (2026-10-16).
            'troublesAll' => str_contains((string) @file_get_contents(resource_path('views/partials/field-profile.blade.php')), 'fqCropSheet'),
            'lotWeeds' => str_contains((string) @file_get_contents(resource_path('views/partials/field-profile.blade.php')), 'fqWeedSheet'),
            'lpNewWorker' => str_contains((string) @file_get_contents(resource_path('views/land-prep/index.blade.php')), 'lpNewWSheet'),
            'protoCrew' => str_contains((string) @file_get_contents(resource_path('views/crop-protocol/index.blade.php')), 'cqNewWSheet'),
            'protoBarrel' => is_file(resource_path('views/partials/liebig-barrel.blade.php')),
            // The soil's own micronutrients start the planks and the Micros bars (2026-10-21).
            'soilMicro' => defined(\App\Support\NpkModel::class . '::SOIL_STEP') && method_exists(\App\Support\NpkNeed::class, 'soilSay'),
            // How sure a lot's pump is, in the water count (2026-10-21).
            'pumpYear' => isset(\App\Support\FieldProfile::QUESTIONS['pumpYear']) && method_exists(\App\Support\NpkNeed::class, 'pumpCover'),
            // The Crop Protocol's products by brand, and iron locked on sodic soil (2026-10-21).
            'protoBrands' => method_exists(\App\Http\Controllers\CropProtocolController::class, 'products') && isset(\App\Support\NpkModel::ELEMENTS['Fe']['weights']['sodic']),
            // What the plan does to the soil: its acid against the buffer, its lockouts by amount and soil (2026-10-21).
            'soilEffect' => method_exists(\App\Support\NpkNeed::class, 'phShift') && defined(\App\Support\NpkModel::class . '::LOCK_SOIL'),
            'lotMap' => is_file(resource_path('views/partials/lot-map.blade.php')),
            'monthPick' => is_file(resource_path('views/partials/month-pick.blade.php')),
            'vaMonth' => method_exists(\App\Http\Controllers\VarietyAnalysisController::class, 'seasonOfMonth'),
            'soilTests' => method_exists(\App\Support\FieldProfile::class, 'cleanTests'),
            // The newsletter module (2026-10-17): the code, the kit, and whether the migration ran.
            'newsletter' => class_exists(\App\Support\Newsletter\Planner::class) && is_file(public_path('nl-kit/nl.js'))
                && Illuminate\Support\Facades\Schema::hasTable('as_nl_emails'),
            'nutrientDeficiencies' => class_exists(\App\Support\DeficiencyCatalogue::class) && is_file(database_path('field-catalogue/deficiencies.json'))
                && Illuminate\Support\Facades\Schema::hasTable('as_site_pages') && \App\Models\AsSitePage::where('section', 'nutrient-deficiencies')->exists(),
            // 2026-10-19: the deficiency finder's products from the whole registration list (Philippine companies first), silicon, and the pages synced.
            'deficiencyProducts' => rescue(fn () => isset(\App\Support\DeficiencyCatalogue::NUTRIENTS['si']) && count(\App\Support\DeficiencyCatalogue::fertilizers()) > 1000
                && \App\Models\AsSitePage::where('section', 'nutrient-deficiencies')->where('slug', 'silicon-deficiency')->exists(), false, false),
            'lpCosts' => method_exists(\App\Support\LandPrepPlanner::class, 'costs'),
            'nlMergeTags' => class_exists(\App\Support\Newsletter\MergeTags::class),
            'saltMulti' => ! empty(\App\Support\FieldProfile::QUESTIONS['salt']['multi']),
            'grayWater' => isset(\App\Support\FieldProfile::QUESTIONS['waterLook']['o']['gray']),
            'runReview' => is_file(resource_path('views/partials/run-review.blade.php')),
            'lotLand' => isset(\App\Support\FieldProfile::QUESTIONS['hazards']),
            'noAutoNext' => ! str_contains((string) @file_get_contents(resource_path('views/when-to-plant/index.blade.php')), 'setTimeout(() => show(3), 220)'),
            'lpClock' => str_contains((string) @file_get_contents(app_path('Http/Controllers/LandPrepController.php')), 'private const AI_TIMEOUT = 330;')
                && str_contains((string) @file_get_contents(resource_path('views/land-prep/index.blade.php')), 'id="lpErr"'),
            // 2026-10-16: each lot its own crop, the two ways to set the days with the crew forecast,
            // What to Plant's twenty, and the variety step without the records' picks.
            'lpLotCrop' => str_contains((string) @file_get_contents(resource_path('views/land-prep/index.blade.php')), 'data-screen="plant"'),
            'lpDateMode' => method_exists(\App\Support\LandPrepPlanner::class, 'forecast'),
            'wtpTwenty' => str_contains((string) @file_get_contents(app_path('Http/Controllers/WhatToPlantController.php')), 'TWENTY crops'),
            'vaNoPicks' => ! str_contains((string) @file_get_contents(resource_path('views/variety-analysis/index.blade.php')), 'id="vaBook"'),
            // The news reads the mother app's RSS; the cheap model finds the repeats; the page becomes a news email.
            'newsSameCheck' => method_exists(\App\Services\NewsRoundup::class, 'sameNews') && method_exists(\App\Support\Newsletter\NewsEmail::class, 'forPage')
                && Illuminate\Support\Facades\Schema::hasColumn('as_news_items', 'sameAsId'),
            // 2026-10-17: Variety Ranking ranks ten with the derbies' and farmers' harvests; What to Plant researches real yields first.
            'vaTen' => method_exists(\App\Http\Controllers\VarietyAnalysisController::class, 'markNewest'),
            'realYields' => method_exists(\App\Http\Controllers\WhatToPlantController::class, 'researchPrompt'),
            // 2026-10-17: the Crop Protocol counts the secondary and micro elements the way NPK Plus does.
            'protoMicros' => method_exists(\App\Support\NpkNeed::class, 'check') && method_exists(\App\Http\Controllers\CropProtocolController::class, 'testsFor'),
            'newsSoWhat' => defined(\App\Services\NewsRoundup::class . '::SO_WHAT'),
            'newsTaglish' => method_exists(\App\Support\Newsletter\NewsEmail::class, 'retaglish'),
            'lpLotsFirst' => str_contains((string) @file_get_contents(resource_path('views/land-prep/index.blade.php')), 'id="lpSamePick"'),
            'climate20' => class_exists(\App\Support\ClimateRecord::class) && class_exists(\App\Support\NutrientBook::class) && defined(\App\Support\ClimateStore::class . '::YEARS') && \App\Support\ClimateStore::YEARS === 20,
            // 2026-10-18: the hazard book (every town's twenty years of storms, floods and the rest) is loaded and read first.
            'hazardBook' => class_exists(\App\Support\HazardBook::class) && method_exists(\App\Support\HazardBook::class, 'facts') && \App\Support\HazardBook::ready(),
            'newsTaglishTabs' => class_exists(\App\Support\NewsTaglish::class) && str_contains((string) @file_get_contents(resource_path('views/partials/lang-tabs.blade.php')), 'anee.soWhat.lang'),
            'tlBesideChip' => str_contains((string) @file_get_contents(resource_path('views/partials/tagalog-flags.blade.php')), 'tlx-wc'),
            // 2026-10-18: the Compatibility Checker and its product book.
            'compatChecker' => class_exists(\App\Support\CompatCheck::class) && is_file(resource_path('views/field-helpers/partials/compat.blade.php')) && is_file(database_path('products/materials.json')),
            // 2026-10-18: learn once, a variety or product Anee looked up is read from the book next time (true once the table is there).
            'learnOnce' => class_exists(\App\Support\VarietyLearned::class) && method_exists(\App\Support\NpkPlan::class, 'fromBook') && \App\Support\VarietyLearned::ready(),
            // 2026-10-18: the Compatibility Checker asks spray or granules first (true once the book is synced with each material's uses).
            'compatModes' => method_exists(\App\Support\ProductLibrary::class, 'fits')
                && rescue(fn () => \Illuminate\Support\Facades\DB::table('migrations')->where('migration', '2026_10_18_100000_product_book_spray_or_granules')->exists(), false, false),
            // 2026-10-18: the Crop Protocol for several lots, with the work calendar and the price by lots and crops.
            'protoLots' => class_exists(\App\Support\ProtocolCrew::class) && method_exists(\App\Http\Controllers\CropProtocolController::class, 'lotParams')
                && \App\Support\AiPrices::of('protocolLot') > 0,
            // 2026-10-19: pests and diseases answered from the registration list, crop by crop, Philippine companies first, with
            // prevention (true once the migration has synced it: carbosulfan stands on the rice bug, the owner's own example).
            'pestsRegistered' => method_exists(\App\Support\FieldCatalogue::class, 'aiFor') && method_exists(\App\Support\ProductBook::class, 'keysForProblemIngredient')
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('as_crop_problems', 'advice')
                    && \Illuminate\Support\Facades\DB::table('as_crop_problems')->where('section', 'pests')->where('slug', 'rice-bug')->where('advice', 'like', '%Carbosulfan%')->exists(), false, false),
            // 2026-10-19: the same for every other crop (true once the second migration has synced it: spinosad on the
            // diamondback moth of cabbage, mancozeb on black sigatoka).
            'pestsAllCrops' => rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('as_crop_problems', 'advice')
                && \Illuminate\Support\Facades\DB::table('as_crop_problems')->where('section', 'pests')->where('slug', 'diamondback-moth')->where('advice', 'like', '%Spinosad%')->exists()
                && \Illuminate\Support\Facades\DB::table('as_crop_problems')->where('section', 'diseases')->where('slug', 'black-sigatoka')->where('advice', 'like', '%Mancozeb%')->exists(), false, false),
            // 2026-10-18: the soil atlas (the area's typical soil, by province, town and barangay), loaded.
            'soilAtlas' => class_exists(\App\Support\SoilAtlas::class) && \App\Support\SoilAtlas::ready()
                && rescue(fn () => \Illuminate\Support\Facades\DB::table('as_soil_fertility')->count() > 9000, false, false),
            // 2026-10-19: every module on the same shelf facts (one storm count, one variety days rule) and the ledger's cached tokens.
            'shelvesOne' => method_exists(\App\Support\HazardBook::class, 'odds') && method_exists(\App\Support\VarietyBook::class, 'days')
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('as_ai_usage', 'tokensCached'), false, false),
            // 2026-10-19: every analysis reads the kept ENSO advisory, the kept past days and the shared field reading, and reuses a place's written outlook.
            'keptSky' => class_exists(\App\Support\Freshness::class) && class_exists(\App\Support\WeatherDays::class) && class_exists(\App\Support\OutlookShelf::class)
                && method_exists(\App\Support\EnsoOutlook::class, 'brief') && method_exists(\App\Services\WeatherService::class, 'fieldReading')
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasTable('as_enso_advisories') && \Illuminate\Support\Facades\Schema::hasTable('as_weather_days')
                    && \Illuminate\Support\Facades\Schema::hasTable('as_ai_outlooks'), false, false),
            // 2026-10-19: Land Prep reads the shared field reading: the rain in mm and the gusts.
            'lpFieldRain' => method_exists(\App\Services\WeatherService::class, 'fieldDays')
                && str_contains((string) @file_get_contents(resource_path('views/land-prep/index.blade.php')), '.lp-fd em'),
            // 2026-10-19: the Benta o Bilad Calculator in Quick Tools.
            'bentaBilad' => class_exists(\App\Support\BentaBilad::class) && \Illuminate\Support\Facades\Route::has('bilad.page'),
            // 2026-10-26: the Hatian Calculator in Quick Tools.
            'hatian' => class_exists(\App\Support\Hatian::class) && \Illuminate\Support\Facades\Route::has('hatian.page'),
            // 2026-10-27: the Market Price Forecast, its tables loaded, and the import events the daily news brings.
            'marketPrices' => class_exists(\App\Support\MarketBook::class) && \Illuminate\Support\Facades\Route::has('market.page') && \App\Support\MarketBook::ready(),
            'marketNews' => class_exists(\App\Support\MarketNews::class) && \App\Support\MarketNews::ready(),
            // 2026-11-17: the Heat Map Forecast in Your tools.
            'heatMap' => class_exists(\App\Support\HeatForecast::class) && \Illuminate\Support\Facades\Route::has('heatmap.page'),
            // 2026-10-27: the daily news reading runs on the owner's own Claude (true once its key is kept).
            'newsClaude' => method_exists(\App\Models\AiSetting::class, 'newsReader') && (bool) rescue(fn () => \App\Models\AiSetting::newsReader(), null, false),
            // 2026-10-27: the price records reach the calculators' palay card, the chats, the season reports and Anee Auto.
            // 2026-10-27: the Market Price Forecast names its crops without the way they are planted ("Rice (Palay)").
            'marketCropWord' => method_exists(\App\Support\MarketBook::class, 'cropWord'),
            // 2026-10-27: every province is in "Where you sell"; one without its own prices reads its region's.
            'marketAllProvinces' => method_exists(\App\Support\MarketBook::class, 'provinceBook'),
            // 2026-10-27: no Anee Auto seasons page or "My seasons" button; /app/auto lands on Cropping Schedules.
            'autoNoSeasonsPage' => ! view()->exists('auto.index'),
            // 2026-10-27: DAS and DAP are one count, straight into the field; a crop is offered its own one of them.
            'oneFieldCount' => method_exists(\App\Support\CropCatalog::class, 'fieldCounter'),
            // 2026-10-27: every AI ask goes to the owner's Claude first, and to Gemini when Claude cannot answer.
            'claudeFirst' => class_exists(\App\Support\ClaudeFirst::class) && method_exists(\App\Models\AiSetting::class, 'onClaude'),
            'marketEverywhere' => class_exists(\App\Support\MarketLines::class) && \Illuminate\Support\Facades\Route::has('bilad.palay') && method_exists(\App\Support\MarketBook::class, 'sellLine'),
            // 2026-10-19: the Seed Count and Distance Calculator in Quick Tools.
            'seedCount' => class_exists(\App\Support\SeedSpacing::class) && \Illuminate\Support\Facades\Route::has('seedcalc.page'),
            // By spacing or by amount in the Crop Protocol and NPK Plus (2026-10-21).
            'plantAmount' => class_exists(\App\Support\PlantAmount::class) && \Illuminate\Support\Facades\Route::has('seedcalc.count'),
            // Observations is a worker grant level, not owner only (2026-10-22).
            'observationsGrant' => isset(\App\Models\WorkerGrant::MODULES['observations']),
            // Set as harvested on the Harvest sheet, and the Season Report per lot (2026-10-22).
            'lotHarvest' => \Illuminate\Support\Facades\Route::has('sm.lots.harvest'),
            // A season lot's crop set any time, its edits carried to Global Lots (2026-11-03).
            'lotCropEdit' => method_exists(\App\Support\LotSync::class, 'pushToFarm'),
            // A module's Back walks the season's own trail, a reload or a page walked back to included (2026-11-03).
            'shellTrail' => method_exists(\App\Support\BackTo::class, 'shell'),
            // The Crop Protocol's recommended program carries its own top ups and meets the need (2026-10-22).
            'protoMeetsNeed' => method_exists(\App\Http\Controllers\CropProtocolController::class, 'withTopUps'),
            // A worker login's switches for the home screen tools (2026-10-22; true once its column is in).
            // A login's access set per cropping schedule or for all of them (2026-10-22; true once the table is in).
            // A plan into a new or existing season, Anee's check, and the builder (2026-10-22; true once its table is in).
            'planPort' => class_exists(\App\Http\Controllers\PlanPortController::class)
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasTable('as_plan_ports'), false, false),
            'accessBySeason' => class_exists(\App\Models\WorkerAccess::class)
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasTable('as_worker_access'), false, false),
            'homeToolSwitches' => class_exists(\App\Support\WorkerTools::class)
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('as_worker_grants', 'toolsOff'), false, false),
            // The germination only where seed goes in, by each crop's way in (2026-10-21).
            'germByWay' => method_exists(\App\Support\PlantAmount::class, 'germApplies'),
            // 2026-10-19: How to Plant in Quick Tools (true once the guides are loaded into their table).
            'howToPlant' => class_exists(\App\Support\HowToPlant::class) && \Illuminate\Support\Facades\Route::has('htp.page')
                && rescue(fn () => \App\Support\HowToPlant::ready(), false, false),
            // 2026-10-19: the How to Plant pages on the public site (true once their sync ran).
            'howToPlantPages' => \Illuminate\Support\Facades\Route::has('site.howtoplant')
                && rescue(fn () => \App\Models\AsSitePage::where('section', 'how-to-plant')->exists(), false, false),
            // 2026-10-19: How to Plant's watering: how many guides in the table carry a watering schedule (0 until synced).
            'howToPlantWater' => rescue(fn () => method_exists(\App\Support\HowToPlant::class, 'watering')
                ? count(array_filter(\App\Support\HowToPlant::index(), fn ($g) => ! empty($g['water']))) : 0, 0, false),
            // 2026-10-19: the lot and the season in the Seed Count and Distance Calculator.
            'seedField' => class_exists(\App\Support\SeedPenalty::class) && \Illuminate\Support\Facades\Route::has('seedcalc.context'),
            // 2026-10-19: the weed plans checked against the Philippine registrations, crop by crop, with each crop's weed free stretch
            // and the prevention lines (true once the migration has synced them).
            'weedsRegistered' => method_exists(\App\Support\FieldCatalogue::class, 'forCrop')
                && rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn('as_weed_plans', 'critical')
                    && \Illuminate\Support\Facades\DB::table('as_weed_plans')->where('deleteStatus', 1)->whereNotNull('critical')->exists()
                    && \Illuminate\Support\Facades\DB::table('as_weeds')->where('deleteStatus', 1)->whereNotNull('named')->exists(), false, false),
        ],
        // The guides, crop problems, blog and feature pages live per section:
        // whether the shipment migration ran and what the mother app left live.
        'sitePages' => (function () {
            try {
                return \App\Models\AsSitePage::live()->selectRaw('section, count(*) n')->groupBy('section')->pluck('n', 'section');
            } catch (\Throwable $e) {
                return 'no table';
            }
        })(),
        'viewCacheCompiled' => count(glob(storage_path('framework/views/*.php')) ?: []),
        // Whether a page's source and the compiled copy that serves it agree (2026-10-28: a deploy finished and
        // the Anee Auto pages still showed the footer). The source says no-footer; if the compiled copy does not,
        // the views are served stale; if the source does not either, the build is older than the change.
        'viewFresh' => rescue(function () {
            $src = resource_path('views/auto/season.blade.php');
            $compiled = app('blade.compiler')->getCompiledPath($src);

            return ['sourceNoFooter' => str_contains((string) @file_get_contents($src), 'no-footer'),
                'compiledNoFooter' => is_file($compiled) ? str_contains((string) file_get_contents($compiled), 'no-footer') : null,
                'sourceAt' => date('c', (int) @filemtime($src)), 'compiledAt' => is_file($compiled) ? date('c', (int) filemtime($compiled)) : null];
        }, null, false),
        // Whether the deployed environment can reach the mailing list at all
        // -- booleans only, never the token. A signup that verified on the live
        // site and never reached Acumbamail is either this or a refusal in
        // the logs, and this answers the first without a dashboard visit.
        // Whether the scheduler is running: it writes a tick every five minutes.
        // The daily news reading on the owner's Claude (2026-10-27): where its key comes from and the last live check.
        'newsReader' => (function () {
            $r = method_exists(\App\Models\AiSetting::class, 'newsReader') ? rescue(fn () => \App\Models\AiSetting::newsReader(), null, false) : null;

            return ['on' => (bool) $r, 'from' => $r ? (filled(config('services.anthropic.key')) ? 'environment' : 'settings') : null,
                'model' => $r?->onClaude()?->effectiveModel(), 'lastCheck' => json_decode((string) \App\Models\AsSiteSetting::get('market.news_check', ''), true)];
        })(),
        // Every AI ask on the owner's Claude first, Gemini when it cannot answer (2026-10-27, App\Support\ClaudeFirst):
        // on or off, where the key comes from, the models, a rest, the last answer, problem and check. Never the key.
        'claudeFirst' => class_exists(\App\Support\ClaudeFirst::class) ? rescue(fn () => \App\Support\ClaudeFirst::state(), null, false) : null,
        'scheduler' => (function () {
            $tick = \App\Models\AsSiteSetting::get('scheduler.tick');
            $at = $tick ? \Carbon\Carbon::parse($tick) : null;

            return ['lastTick' => $tick, 'minutesAgo' => $at ? (int) $at->diffInMinutes(now()) : null, 'running' => $at !== null && $at->diffInMinutes(now()) <= 11];
        })(),
        // The satellite pair: the field health service and the weather tiles.
        'fieldHealth' => ['configured' => app(\App\Services\FieldHealth::class)->configured()],
        'openweather' => ['configured' => (string) config('services.openweather.key') !== ''],
        // The free tools' email check: whether the Reoon key reached this env.
        'reoon' => ['configured' => app(\App\Services\EmailVerifier::class)->configured()],
        'acumbamail' => [
            'configured' => app(\App\Services\AcumbamailService::class)->configured(),
            'listId' => (int) config('acumbamail.list_id'),
            'planField' => (string) config('acumbamail.plan_field'),
        ],
        'stores' => ['cache' => (string) config('cache.default'), 'session' => (string) config('session.driver'), 'queue' => (string) config('queue.default'), 'filesystem' => (string) config('filesystems.default')],
        // The two lifetimes the login promises, as the deployed env resolves
        // them: a day idle, ten days remembered. Minutes.
        'sessionMinutes' => ['idle' => (int) config('session.lifetime'), 'remembered' => \App\Support\SignIn::rememberMinutes()],
        // Which database this deployment reads -- host and name only. The two
        // apps must share one, and on the day they moved hosts this is how
        // "did the variable take?" was answered without a dashboard.
        'database' => ['host' => (string) config('database.connections.mysql.host'), 'name' => (string) config('database.connections.mysql.database')],
        // The mother's address as this deployment will use it (public anyway), and whether the token is present.
        'mother' => ['url' => (string) config('mother.url'), 'mediaUrl' => (string) config('mother.media_url'), 'mediaToken' => (bool) config('mother.media_token')],
        // Who the mail goes out as (a public address anyway) and whether the
        // key is present: a failed send with a sandbox sender is the first
        // thing to rule out when "the email never came".
        'mail' => ['from' => (string) config('services.resend.from'), 'resendKey' => (bool) config('services.resend.key')],
        'probe' => $probe,
        // Facebook's crawler visits the app saw, newest first (NoteLinkReaders).
        'linkReaders' => rescue(fn () => Illuminate\Support\Facades\Cache::get(App\Http\Middleware\NoteLinkReaders::KEY, []), [], false),
        // What a video upload meets on this host. Cloudflare's own 100 MB sits in front of both.
        'uploads' => ['largestFile' => \Illuminate\Http\UploadedFile::getMaxFilesize(), 'videoTool' => rescue(fn () => \App\Support\VideoOptimizer::toolIsThere(), false, false)],
        // Whether Google accepts the maps key from this site's own address
        // (its allowed websites): asked as a page here would ask, with the
        // site as the Referer. Cached ten minutes; ?fresh=1 asks again.
        'mapsKey' => rescue(function () use ($request) {
            $key = (string) config('services.google_maps.key');
            if ($key === '') {
                return 'no key';
            }
            $site = $request->getSchemeAndHttpHost();
            $ask = fn () => Illuminate\Support\Facades\Http::timeout(8)->withHeaders(['Referer' => $site . '/app/maps'])
                ->get('https://maps.googleapis.com/maps/api/staticmap', ['center' => '14.1,121.3', 'zoom' => 10, 'size' => '32x32', 'key' => $key])->status();
            // A fresh probe is a billed Google call: six an hour, site wide, then the kept answer.
            $fresh = $request->boolean('fresh') && Illuminate\Support\Facades\RateLimiter::attempt('dc:mapsKey:fresh', 6, fn () => true, 3600);
            $code = $fresh ? $ask() : Illuminate\Support\Facades\Cache::remember('dc:mapsKey:' . $site, 600, $ask);

            return ['site' => $site, 'accepted' => $code === 200, 'status' => $code];
        }, 'unknown', false),
    ]);
})->name('deploy.check');

// A wall post somebody shared outward. Unguessable token, read-only, and
// every way to join in asks the reader to sign in first.
Route::get('/pw/{token}', [App\Http\Controllers\CommunityPublicController::class, 'post'])
    ->where('token', '[A-Za-z0-9]{10,64}')
    ->name('community.public.post');

Route::get('/worker-invite/{token}', [App\Http\Controllers\WorkerInviteController::class, 'show'])->name('worker.invite.show');
Route::post('/worker-invite/{token}', [App\Http\Controllers\WorkerInviteController::class, 'accept'])->name('worker.invite.accept');

// What search engines may crawl: nothing until the mother app's switch
// (AniSystem > Search indexing) opens the public site; the app behind the
// login is closed to them either way. See App\Support\Seo.
Route::get('/robots.txt', fn () => response(App\Support\Seo::robotsTxt(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots');

/*
| THE PUBLIC SITE HAS TWO FACES: the Philippines at the root (anee.io/,
| anee.io/pricing, since 2026-09-30) and everyone else under /en. The face
| on the address decides the words, the currency and the prices.
|
| The route NAMES are the {face} group's, unchanged, and ResolveRegion sets
| the {face} default for every request, so route('pricing') still works
| wherever it is called and lands on the visitor's own face: 'en' builds
| /en/pricing, and 'ph' builds /ph/pricing, which AppServiceProvider's path
| formatter turns into /pricing. The root routes serve those addresses (with
| face=ph as a default, so Region reads the Philippines off them); their
| names carry a ph. prefix. The old /ph/... addresses answer with a 301 to
| their root twin.
|
| Why: anee.io/ was a redirect to /ph, and Facebook's domain verification
| reads the tag on anee.io/ itself and would not follow it.
*/
Route::prefix('{face}')->where(['face' => 'en'])->group(function () {
    Route::get('/', [App\Http\Controllers\PublicController::class, 'home'])->name('home');
    Route::get('/about', [App\Http\Controllers\PublicController::class, 'about'])->name('about');
    Route::get('/features', [App\Http\Controllers\PublicController::class, 'features'])->name('features');
    // How It Works (2026-10-01): the season in seven steps, Anee at every one.
    Route::get('/how-it-works', [App\Http\Controllers\PublicController::class, 'how'])->name('how');
    Route::get('/how-it-works/why-anee', [App\Http\Controllers\PublicController::class, 'why'])->name('how.why');
    Route::get('/how-it-works/anee-vs-now', [App\Http\Controllers\PublicController::class, 'vs'])->name('how.vs');
    Route::get('/how-it-works/anee-auto', [App\Http\Controllers\PublicController::class, 'auto'])->name('how.auto');
    Route::get('/how-it-works/easy-to-use', [App\Http\Controllers\PublicController::class, 'easy'])->name('how.easy');
    // The farm management app for the Philippines (2026-11-18): the landing page for "best farm management app in the Philippines".
    Route::get('/best-farm-management-app-philippines', [App\Http\Controllers\PublicController::class, 'bestApp'])->name('best.app');
    // Its two siblings (2026-11-24): "best farm management software" and "best farm management" searches.
    Route::get('/best-farm-management-software-philippines', [App\Http\Controllers\PublicController::class, 'bestSoftware'])->name('best.software');
    Route::get('/best-farm-management-philippines', [App\Http\Controllers\PublicController::class, 'farmManagement'])->name('farm.management');
    Route::get('/top-farming-management-app-southeast-asia', [App\Http\Controllers\PublicController::class, 'seaApp'])->name('sea.app');
    Route::get('/best-farming-management-software-southeast-asia', [App\Http\Controllers\PublicController::class, 'seaSoftware'])->name('sea.software');
    // The tools first (2026-12-02): "how to increase yield in my farm in philippines" and the best farming app searches.
    Route::get('/how-to-increase-farm-yield-philippines', [App\Http\Controllers\PublicController::class, 'yieldGuide'])->name('yield.guide');
    Route::get('/best-farming-app-philippines', [App\Http\Controllers\PublicController::class, 'bestFarming'])->name('best.farming');
    Route::get('/farm-app-questions', [App\Http\Controllers\PublicController::class, 'appQuestions'])->name('app.questions');
    Route::get('/best-app-to-increase-yield-philippines', [App\Http\Controllers\PublicController::class, 'yieldApp'])->name('yield.app');
    Route::get('/pricing', [App\Http\Controllers\PublicController::class, 'pricing'])->name('pricing');
    Route::get('/pricing/compare', [App\Http\Controllers\PublicController::class, 'compare'])->name('pricing.compare');
    // The ads landing page (2026-09-29): its words from the mother app.
    Route::get('/start', [App\Http\Controllers\PublicController::class, 'landing'])->name('landing');
    // Editable legal / info pages (Privacy, Terms, Cookies, About) — public.
    Route::get('/legal', [App\Http\Controllers\LegalController::class, 'index'])->name('legal.index');
    Route::get('/legal/{slug}', [App\Http\Controllers\LegalController::class, 'show'])->where('slug', '[a-z0-9\-]+')->name('legal.show');
    Route::get('/tutorial', [App\Http\Controllers\PublicController::class, 'tutorial'])->name('tutorial');
    Route::get('/contact', [App\Http\Controllers\PublicController::class, 'contact'])->name('contact');
    Route::post('/contact', [App\Http\Controllers\PublicController::class, 'submitContact'])->name('contact.submit');
});
// The Philippine face, at the root.
Route::get('/', [App\Http\Controllers\PublicController::class, 'home'])->defaults('face', 'ph')->name('ph.home');
Route::get('/about', [App\Http\Controllers\PublicController::class, 'about'])->defaults('face', 'ph')->name('ph.about');
Route::get('/features', [App\Http\Controllers\PublicController::class, 'features'])->defaults('face', 'ph')->name('ph.features');
Route::get('/how-it-works', [App\Http\Controllers\PublicController::class, 'how'])->defaults('face', 'ph')->name('ph.how');
Route::get('/how-it-works/why-anee', [App\Http\Controllers\PublicController::class, 'why'])->defaults('face', 'ph')->name('ph.how.why');
Route::get('/how-it-works/anee-vs-now', [App\Http\Controllers\PublicController::class, 'vs'])->defaults('face', 'ph')->name('ph.how.vs');
Route::get('/how-it-works/anee-auto', [App\Http\Controllers\PublicController::class, 'auto'])->defaults('face', 'ph')->name('ph.how.auto');
Route::get('/how-it-works/easy-to-use', [App\Http\Controllers\PublicController::class, 'easy'])->defaults('face', 'ph')->name('ph.how.easy');
Route::get('/best-farm-management-app-philippines', [App\Http\Controllers\PublicController::class, 'bestApp'])->defaults('face', 'ph')->name('ph.best.app');
Route::get('/best-farm-management-software-philippines', [App\Http\Controllers\PublicController::class, 'bestSoftware'])->defaults('face', 'ph')->name('ph.best.software');
Route::get('/best-farm-management-philippines', [App\Http\Controllers\PublicController::class, 'farmManagement'])->defaults('face', 'ph')->name('ph.farm.management');
Route::get('/top-farming-management-app-southeast-asia', [App\Http\Controllers\PublicController::class, 'seaApp'])->defaults('face', 'ph')->name('ph.sea.app');
Route::get('/best-farming-management-software-southeast-asia', [App\Http\Controllers\PublicController::class, 'seaSoftware'])->defaults('face', 'ph')->name('ph.sea.software');
Route::get('/how-to-increase-farm-yield-philippines', [App\Http\Controllers\PublicController::class, 'yieldGuide'])->defaults('face', 'ph')->name('ph.yield.guide');
Route::get('/best-farming-app-philippines', [App\Http\Controllers\PublicController::class, 'bestFarming'])->defaults('face', 'ph')->name('ph.best.farming');
Route::get('/farm-app-questions', [App\Http\Controllers\PublicController::class, 'appQuestions'])->defaults('face', 'ph')->name('ph.app.questions');
Route::get('/best-app-to-increase-yield-philippines', [App\Http\Controllers\PublicController::class, 'yieldApp'])->defaults('face', 'ph')->name('ph.yield.app');
Route::get('/pricing', [App\Http\Controllers\PublicController::class, 'pricing'])->defaults('face', 'ph')->name('ph.pricing');
Route::get('/pricing/compare', [App\Http\Controllers\PublicController::class, 'compare'])->defaults('face', 'ph')->name('ph.pricing.compare');
Route::get('/start', [App\Http\Controllers\PublicController::class, 'landing'])->defaults('face', 'ph')->name('ph.landing');
// The wishlist: a page of its own, without the site's name or links (App\Support\Wishlist, 2026-11-26). It began as
// /unang-50; that address still lands here, with the friend's code it carried.
Route::get('/wishlist', [App\Http\Controllers\WishlistController::class, 'show'])->name('wishlist');
Route::post('/wishlist', [App\Http\Controllers\WishlistController::class, 'save'])->middleware('throttle:12,60')->name('wishlist.save');
Route::get('/unang-50', fn (\Illuminate\Http\Request $r) => redirect('/wishlist' . ($r->getQueryString() ? '?' . $r->getQueryString() : ''), 301));
Route::post('/unang-50', [App\Http\Controllers\WishlistController::class, 'save'])->middleware('throttle:12,60');
Route::get('/legal', [App\Http\Controllers\LegalController::class, 'indexPh'])->defaults('face', 'ph')->name('ph.legal.index');
Route::get('/legal/{slug}', [App\Http\Controllers\LegalController::class, 'showPh'])->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('ph.legal.show');
Route::get('/tutorial', [App\Http\Controllers\PublicController::class, 'tutorial'])->defaults('face', 'ph')->name('ph.tutorial');
Route::get('/contact', [App\Http\Controllers\PublicController::class, 'contact'])->defaults('face', 'ph')->name('ph.contact');
Route::post('/contact', [App\Http\Controllers\PublicController::class, 'submitContact'])->defaults('face', 'ph')->name('ph.contact.submit');
// The guides, the problems, the blog and a page per feature (2026-10-01):
// the Philippine site's own, at the root. See App\Support\SitePages.
Route::get('/crops', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'crops')->name('site.crops');
Route::get('/crops/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'crops')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.crops.show');
Route::get('/problems', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'problems')->name('site.problems');
// Pests, diseases and weeds got their own sections (2026-10-06); an old
// /problems/{slug} address moves the visitor to the page's new home.
Route::get('/problems/{slug}', [App\Http\Controllers\SitePageController::class, 'movedProblem'])->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.problems.show');
Route::get('/pests', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'pests')->name('site.pests');
// Nutrient deficiencies (2026-10-16): the catalogue, the crop pages and the nutrient pages.
Route::get('/nutrient-deficiencies', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'nutrient-deficiencies')->name('site.deficiencies');
Route::get('/nutrient-deficiencies/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'nutrient-deficiencies')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.deficiencies.show');
Route::get('/pests/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'pests')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.pests.show');
Route::get('/diseases', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'diseases')->name('site.diseases');
Route::get('/diseases/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'diseases')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.diseases.show');
// Nutrients (2026-10-30): what each plant nutrient does and when each crop needs it, gated.
Route::get('/nutrients', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'nutrients')->name('site.nutrients');
Route::get('/nutrients/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'nutrients')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.nutrients.show');
// How to Plant (2026-10-19): how traditional farmers plant every crop, the guides of the app's tool (no video), gated.
Route::get('/how-to-plant', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'how-to-plant')->name('site.howtoplant');
Route::get('/how-to-plant/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'how-to-plant')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.howtoplant.show');
// Land preparation by crop and by soil (2026-10-07).
Route::get('/land-preparation', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'land-preparation')->name('site.land');
Route::get('/land-preparation/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'land-preparation')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.land.show');
Route::get('/weeds', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'weeds')->name('site.weeds');
Route::get('/weeds/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'weeds')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.weeds.show');
// Rice varieties (2026-10-13): the finder and one page per variety.
Route::get('/rice-varieties', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'rice-varieties')->name('site.varieties');
Route::get('/rice-varieties/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'rice-varieties')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.varieties.show');
// Crop varieties (2026-10-13): the crops, a finder per crop, a page per variety.
Route::get('/crop-varieties', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'crop-varieties')->name('site.cropvarieties');
Route::get('/crop-varieties/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'crop-varieties')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.cropvarieties.show');
Route::get('/blog', [App\Http\Controllers\SitePageController::class, 'hub'])->defaults('face', 'ph')->defaults('section', 'blog')->name('site.blog');
Route::get('/blog/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'blog')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.blog.show');
Route::get('/features/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'features')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.features.show');
// Try and Ask Anee (2026-10-01): one free farming question, answered by
// email as a page of its own at /question/{slug}. See AskAneeController.
Route::get('/ask-anee', [App\Http\Controllers\AskAneeController::class, 'page'])->defaults('face', 'ph')->name('ask.page');
Route::post('/ask-anee/question', [App\Http\Controllers\AskAneeController::class, 'ask'])->name('ask.question');
Route::get('/ask-anee/question/{token}', [App\Http\Controllers\AskAneeController::class, 'state'])->where('token', '[A-Za-z0-9]{40}')->name('ask.state');
Route::post('/ask-anee/farm', [App\Http\Controllers\AskAneeController::class, 'farm'])->name('ask.farm');
// Her quick questions before the answer, answered (2026-12-02).
Route::post('/ask-anee/details', [App\Http\Controllers\AskAneeController::class, 'details'])->middleware('throttle:20,1')->name('ask.details');
Route::post('/ask-anee/send', [App\Http\Controllers\AskAneeController::class, 'send'])->name('ask.send');
Route::get('/ask-anee/answer/{token}', [App\Http\Controllers\AskAneeController::class, 'answer'])->where('token', '[A-Za-z0-9]{40}')->defaults('face', 'ph')->name('ask.answer');
Route::post('/ask-anee/answer/{token}/start', [App\Http\Controllers\AskAneeController::class, 'start'])->where('token', '[A-Za-z0-9]{40}')->name('ask.start');
Route::get('/ask-anee/answer/{token}/job', [App\Http\Controllers\AskAneeController::class, 'job'])->where('token', '[A-Za-z0-9]{40}')->name('ask.job');
Route::get('/questions', [App\Http\Controllers\AskAneeController::class, 'questions'])->defaults('face', 'ph')->name('site.questions');
Route::get('/question/{slug}', [App\Http\Controllers\SitePageController::class, 'show'])->defaults('section', 'questions')->where('slug', '[a-z0-9\-]+')->defaults('face', 'ph')->name('site.questions.show');
// The email gate in front of the free tools on /weeds, /pests and /diseases
// (2026-10-07): Reoon checks the email, a good one joins the Acumbamail list.
Route::post('/tools/open', [App\Http\Controllers\ToolGateController::class, 'open'])->name('tools.open');
Route::get('/sitemap.xml', [App\Http\Controllers\SitePageController::class, 'sitemap'])->name('site.sitemap');
Route::get('/llms.txt', [App\Http\Controllers\SitePageController::class, 'llms'])->name('site.llms');
// The mother app's builder preview: signed, never indexed, drafts included.
Route::get('/site-preview/{id}', [App\Http\Controllers\SitePageController::class, 'preview'])->whereNumber('id')->name('site.preview');
Route::post('/site-preview', [App\Http\Controllers\SitePageController::class, 'preview'])->name('site.preview.post')
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
// The old Philippine addresses: for good at the root now, tracking tags and all.
Route::get('/ph/{rest?}', function (Illuminate\Http\Request $request, string $rest = '') {
    $q = $request->getQueryString();

    return redirect('/' . ltrim($rest, '/') . ($q ? '?' . $q : ''), 301);
})->where('rest', '.*');
// The flag in the header: choose a face, remember it for a year, and go
// back to the same page wearing it (anee.io/pricing <-> anee.io/en/pricing).
Route::get('/face/{face}', function (Illuminate\Http\Request $request, string $face) {
    $code = $face === 'ph'
        ? App\Support\Region::HOME
        : (collect([App\Support\Region::detect($request), $request->session()->get(App\Support\Region::SESSION_KEY)])
            ->map(fn ($c) => App\Support\Region::valid($c))
            ->first(fn ($c) => $c && $c !== App\Support\Region::HOME) ?: 'US');
    App\Support\Region::choose($request, $code);
    // The page without its face, then with the chosen one; only a public
    // page is a place to go back to.
    $page = preg_replace('#^/(ph|en)(?=/|$)#', '', '/' . ltrim((string) $request->query('to', ''), '/')) ?: '/';
    if (! preg_match('#^/(about|features|how-it-works|how-it-works/why-anee|how-it-works/anee-vs-now|how-it-works/anee-auto|how-it-works/easy-to-use|best-farm-management-app-philippines|best-farm-management-software-philippines|best-farm-management-philippines|top-farming-management-app-southeast-asia|best-farming-management-software-southeast-asia|how-to-increase-farm-yield-philippines|best-farming-app-philippines|farm-app-questions|best-app-to-increase-yield-philippines|pricing|pricing/compare|start|tutorial|contact|legal|legal/[a-z0-9\-]+)?$#', $page)) {
        $page = '/';
    }
    $to = $face === 'en' ? rtrim('/en' . $page, '/') : $page;

    return redirect($to)->withCookie(cookie(App\Support\Region::COOKIE, $code, 60 * 24 * 365));
})->where('face', 'ph|en')->name('face.switch');
// An advertisement's picture: count the click, then on to wherever it points.
Route::get('/ads/go/{id}', [App\Http\Controllers\AdsController::class, 'go'])->whereNumber('id')->name('ads.go');

/*
|--------------------------------------------------------------------------
| Auth: login, signup, forgot/reset password
|--------------------------------------------------------------------------
*/

// Choosing a plan (2026-12-15): no free plan, so every door of the app leads here without one, and an upgrade
// starts here too (?to=punla). A guest is sent on to the signup, which is the same choice with the account in it.
Route::get('/plans', [App\Http\Controllers\PlanController::class, 'choose'])->middleware('no-cache')->name('plans.choose');
Route::get('/plans/ended', [App\Http\Controllers\PlanController::class, 'ended'])->middleware('no-cache')->name('plans.ended');

// `no-cache` keeps the browser/bfcache from re-serving these forms with a
// stale CSRF token, which is what produces intermittent 419s on login.
Route::middleware(['guest', 'no-cache'])->group(function () {
    Route::get('/login', [App\Http\Controllers\Auth\LoginController::class, 'show'])->name('login');
    Route::post('/login', [App\Http\Controllers\Auth\LoginController::class, 'login'])->name('login.attempt');

    Route::get('/signup', [App\Http\Controllers\Auth\RegisterController::class, 'show'])->name('signup');
    Route::post('/signup', [App\Http\Controllers\Auth\RegisterController::class, 'register'])->name('signup.attempt');

    // "Continue with Google" — the buttons render only when configured.
    Route::get('/auth/google', [App\Http\Controllers\Auth\GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [App\Http\Controllers\Auth\GoogleAuthController::class, 'callback'])->name('google.callback');

    Route::get('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/forgot-password', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [App\Http\Controllers\Auth\ResetPasswordController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [App\Http\Controllers\Auth\ResetPasswordController::class, 'reset'])->name('password.update');
});

Route::post('/logout', [App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout')->middleware('auth');

// The code page, the last step of a signup (2026-12-15, the owner: the payment first, then "a code entered in the
// verification, not link ... 3 digit code"). Not guest doors: the person on them is signed in as the account that is
// not finished (EnsureEmailConfirmed keeps it to its next step), which is how a typed code is tied to a password.
Route::middleware('no-cache')->group(function () {
    Route::get('/verify-notice', [App\Http\Controllers\Auth\RegisterController::class, 'notice'])->name('verify.notice');
    Route::get('/verify-status', [App\Http\Controllers\Auth\RegisterController::class, 'status'])
        ->name('verify.status')->middleware('throttle:40,10');
    Route::post('/verify-resend', [App\Http\Controllers\Auth\RegisterController::class, 'resend'])
        ->name('verify.resend')->middleware('throttle:6,10');
    Route::post('/verify-code', [App\Http\Controllers\Auth\RegisterController::class, 'code'])
        ->name('verify.code')->middleware(['auth', 'throttle:20,10']);
    Route::post('/verify-change', [App\Http\Controllers\Auth\RegisterController::class, 'change'])
        ->name('verify.change')->middleware(['auth', 'throttle:5,10']);
});

// The link a confirmation mail carries. Not a guest door since 2026-11-19: a signed in account whose email was never
// confirmed (a crew login asked by a members' guide) taps it too, and it logs the person in either way.
Route::get('/verify-email/{id}/{hash}', [App\Http\Controllers\Auth\RegisterController::class, 'verify'])
    ->name('verify.email')->middleware(['signed', 'no-cache']);
// A signed in account asks for its link from a members' guide (2026-11-19: the guides open to a confirmed email).
Route::post('/verify-mine', [App\Http\Controllers\Auth\RegisterController::class, 'sendMine'])
    ->name('verify.mine')->middleware(['auth', 'throttle:5,10']);

/*
|--------------------------------------------------------------------------
| Purchase / renewal flow (auth, but NOT subscription-gated)
|--------------------------------------------------------------------------
*/

// A new browser's first page counts once the page has run in it (App\Support\VisitorJourney::confirm, 2026-11-29).
Route::post('/pv', App\Http\Controllers\PageViewProofController::class)->middleware('throttle:30,1')->name('pv.ok');

// 'subscription' here too since 2026-12-15 (no free plan): the notes, the gallery, the contacts and every other
// page of the member's own keep shut without a plan; EnsureSubscriptionActive::OPEN keeps the account, checkout,
// the plans and support open.
Route::middleware(['auth', 'subscription'])->group(function () {
    // The season shell's module switch, told to the Interests report (App\Support\PageViews::seen, 2026-11-23).
    Route::post('/app/page-seen', App\Http\Controllers\PageSeenController::class)->middleware('throttle:120,1,page-seen')->name('pageviews.seen');
    // What the page noticed: windows opened, locked doors tapped, its own errors (App\Support\UserActions, 2026-11-26).
    Route::post('/app/track', App\Http\Controllers\TrackController::class)->middleware('throttle:60,1')->name('track');
    // Orders paid by hand (2026-09-30): one page from choosing how to pay to
    // the outcome. Signed-in only (never the subscription gate: Libre buys here).
    Route::get('/checkout', [App\Http\Controllers\CheckoutController::class, 'page'])->name('checkout');
    Route::post('/checkout/start', [App\Http\Controllers\CheckoutController::class, 'start'])->name('checkout.start');
    Route::post('/checkout/{id}/proof', [App\Http\Controllers\CheckoutController::class, 'proof'])->whereNumber('id')->name('checkout.proof');
    Route::post('/checkout/{id}/cancel', [App\Http\Controllers\CheckoutController::class, 'cancel'])->whereNumber('id')->name('checkout.cancel');
    Route::get('/checkout/{id}/status', [App\Http\Controllers\CheckoutController::class, 'status'])->whereNumber('id')->name('checkout.status');
    // PayPal paid on the spot (2026-12-02): the buttons open PayPal's order, then the approved one is captured.
    Route::post('/checkout/{id}/paypal/open', [App\Http\Controllers\CheckoutController::class, 'paypalOpen'])->whereNumber('id')->middleware('throttle:20,1')->name('checkout.paypal.open');
    Route::post('/checkout/{id}/paypal/capture', [App\Http\Controllers\CheckoutController::class, 'paypalCapture'])->whereNumber('id')->middleware('throttle:20,1')->name('checkout.paypal.capture');
    Route::get('/purchase', [App\Http\Controllers\PurchaseController::class, 'plans'])->name('purchase.plans');
    Route::get('/purchase/thank-you/{subscription}', [App\Http\Controllers\PurchaseController::class, 'thankYou'])->name('purchase.thankyou');
    Route::get('/purchase/{planKey}', [App\Http\Controllers\PurchaseController::class, 'payment'])->name('purchase.payment');
    Route::post('/purchase/{planKey}', [App\Http\Controllers\PurchaseController::class, 'submit'])->name('purchase.submit');

    /*
    |----------------------------------------------------------------------
    | Account (profile, password, subscription) — reachable even when locked
    |----------------------------------------------------------------------
    */
    // Which hat: shown after login when an account is more than one thing.
    Route::get('/account/choose', [App\Http\Controllers\AccountController::class, 'choose'])->name('account.choose');
    Route::post('/account/choose', [App\Http\Controllers\AccountController::class, 'chooseApply'])->name('account.choose.apply');
    Route::get('/account', [App\Http\Controllers\AccountController::class, 'index'])->name('account.index');
    Route::post('/app/worker-switch-farm', [App\Http\Controllers\AccountController::class, 'switchFarm'])->name('worker.switch');
    Route::put('/account/profile', [App\Http\Controllers\AccountController::class, 'updateProfile'])->name('account.profile.update');
    Route::put('/account/password', [App\Http\Controllers\AccountController::class, 'updatePassword'])->name('account.password.update');
    // The phone app's account menu: the farms to stand in and what waits (named account.* so it opens with no plan).
    Route::get('/account/menu', fn (Illuminate\Http\Request $r) => App\Support\Mobile\MobileAccount::menu($r->user()))->name('account.menu');
    // How the app behaves for this person — accessibility lives here.
    Route::get('/account/settings', [App\Http\Controllers\SettingsController::class, 'index'])->name('account.settings');
    Route::get('/account/subscription', [App\Http\Controllers\AccountController::class, 'subscription'])->name('account.subscription');
    Route::post('/account/subscription/refresh', [App\Http\Controllers\AccountController::class, 'refreshSubscription'])->name('account.subscription.refresh');

    // Support tickets (client side).
    Route::get('/app/tutorials', [App\Http\Controllers\TutorialController::class, 'index'])->name('tutorials.index');
    Route::get('/app/notes', [App\Http\Controllers\NotesHubController::class, 'index'])->name('notes.hub');
    // Maps and Draw are the grower's own tools, in Global and Quick Tools
    // (2026-09-30): a farm's fields do not change with the season. The
    // canvas and save endpoints below (sm.map.*, sm.draw.*) serve them with
    // no scheduleId; a season's Collab Room still passes its own.
    Route::get('/app/maps', [App\Http\Controllers\Manager\ScheduleMapController::class, 'page'])->name('maps.page');
    Route::get('/app/draw', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'page'])->name('draw.page');
    // The dashboard's two explainers (2026-10-28), fetched the first time each opens (partials/story-modal).
    Route::get('/app/how-tour', fn (Illuminate\Http\Request $r) => App\Support\Mobile\Mobile::on($r) ? App\Support\Mobile\MobileTour::tour() : view('app.how-tour'))->name('how.tour');
    // The album as the phone app plays it.
    Route::get('/app/album', fn () => App\Support\Mobile\MobileTour::album())->name('mobile.album');
    Route::get('/app/auto/how', fn () => view('auto.how-story'))->name('auto.how');
    // Anee Auto (2026-10-12): Anee plans the season and keeps planning it.
    // Locked for everyone but admins while it is being built (App\Support\AutoLock).
    Route::middleware(App\Http\Middleware\AutoIsOpen::class)->group(function () {
    Route::get('/app/auto', [App\Http\Controllers\AneeAutoController::class, 'index'])->name('auto.index');
    Route::get('/app/auto/quote', [App\Http\Controllers\AneeAutoController::class, 'quote'])->name('auto.quote');
    Route::post('/app/auto/start', [App\Http\Controllers\AneeAutoController::class, 'start'])->middleware('throttle:10,1')->name('auto.start');
    Route::get('/app/auto/{id}', [App\Http\Controllers\AneeAutoController::class, 'show'])->whereNumber('id')->name('auto.show');
    Route::get('/app/auto/{id}/state', [App\Http\Controllers\AneeAutoController::class, 'state'])->whereNumber('id')->name('auto.state');
    Route::put('/app/auto/{id}/basics', [App\Http\Controllers\AneeAutoController::class, 'saveBasics'])->whereNumber('id')->name('auto.basics');
    Route::put('/app/auto/{id}/lot', [App\Http\Controllers\AneeAutoController::class, 'saveLot'])->whereNumber('id')->name('auto.lot');
    Route::post('/app/auto/{id}/lot', [App\Http\Controllers\AneeAutoController::class, 'addLot'])->whereNumber('id')->middleware('throttle:10,1')->name('auto.lot.add');
    Route::put('/app/auto/{id}/workers', [App\Http\Controllers\AneeAutoController::class, 'saveWorkers'])->whereNumber('id')->name('auto.workers');
    Route::put('/app/auto/{id}/answers', [App\Http\Controllers\AneeAutoController::class, 'saveAnswers'])->whereNumber('id')->name('auto.answers');
    Route::post('/app/auto/{id}/goal', [App\Http\Controllers\AneeAutoController::class, 'goal'])->whereNumber('id')->middleware('throttle:60,1')->name('auto.goal');
    Route::get('/app/auto/{id}/crop-problems', [App\Http\Controllers\AneeAutoController::class, 'cropProblems'])->whereNumber('id')->name('auto.problems');
    Route::get('/app/auto/{id}/window', [App\Http\Controllers\AneeAutoController::class, 'window'])->whereNumber('id')->middleware('throttle:60,1')->name('auto.window');
    Route::get('/app/auto/{id}/varieties', [App\Http\Controllers\AneeAutoController::class, 'varieties'])->whereNumber('id')->middleware('throttle:60,1')->name('auto.varieties');
    Route::post('/app/auto/{id}/rank', [App\Http\Controllers\AneeAutoController::class, 'varietyRank'])->whereNumber('id')->middleware('throttle:10,1')->name('auto.rank');
    Route::get('/app/auto/{id}/crew', [App\Http\Controllers\AneeAutoController::class, 'crew'])->whereNumber('id')->middleware('throttle:60,1')->name('auto.crew');
    Route::post('/app/auto/{id}/analyze', [App\Http\Controllers\AneeAutoController::class, 'analyze'])->whereNumber('id')->name('auto.analyze');
    Route::post('/app/auto/{id}/generate', [App\Http\Controllers\AneeAutoController::class, 'generate'])->whereNumber('id')->name('auto.generate');
    Route::get('/app/auto/{id}/protocol', [App\Http\Controllers\AneeAutoController::class, 'protocol'])->whereNumber('id')->name('auto.protocol');
    Route::post('/app/auto/{id}/approve', [App\Http\Controllers\AneeAutoController::class, 'approve'])->whereNumber('id')->middleware('throttle:10,1')->name('auto.approve');
    Route::post('/app/auto/{id}/new-lot', [App\Http\Controllers\AneeAutoController::class, 'newLot'])->whereNumber('id')->middleware('throttle:10,1')->name('auto.newlot');
    Route::get('/app/auto/{id}/lot-form', [App\Http\Controllers\AneeAutoController::class, 'lotForm'])->whereNumber('id')->name('auto.lotform');
    // The shed and the payroll (2026-10-28), the tabs the season's options turn on.
    Route::get('/app/auto/{id}/shed', [App\Http\Controllers\AneeAutoController::class, 'shed'])->whereNumber('id')->name('auto.shed');
    Route::post('/app/auto/{id}/shed', [App\Http\Controllers\AneeAutoController::class, 'shedAdd'])->whereNumber('id')->middleware('throttle:40,1')->name('auto.shed.add');
    Route::post('/app/auto/{id}/shed/price', [App\Http\Controllers\AneeAutoController::class, 'shedPrice'])->whereNumber('id')->middleware('throttle:40,1')->name('auto.shed.price');
    Route::get('/app/auto/{id}/pay', [App\Http\Controllers\AneeAutoController::class, 'pay'])->whereNumber('id')->name('auto.pay');
    Route::post('/app/auto/{id}/pay/rate', [App\Http\Controllers\AneeAutoController::class, 'payRate'])->whereNumber('id')->middleware('throttle:40,1')->name('auto.pay.rate');
    Route::post('/app/auto/{id}/pay', [App\Http\Controllers\AneeAutoController::class, 'paid'])->whereNumber('id')->middleware('throttle:20,1')->name('auto.paid');
    Route::get('/app/auto/{id}/job', [App\Http\Controllers\AneeAutoController::class, 'job'])->whereNumber('id')->name('auto.job');
    Route::put('/app/auto/{id}/fert', [App\Http\Controllers\AneeAutoController::class, 'saveFert'])->whereNumber('id')->name('auto.fert');
    Route::put('/app/auto/{id}/imbalance', [App\Http\Controllers\AneeAutoController::class, 'saveImbalance'])->whereNumber('id')->name('auto.imbalance');
    Route::get('/app/auto/{id}/feed', [App\Http\Controllers\AneeAutoController::class, 'feed'])->whereNumber('id')->name('auto.feed');
    Route::post('/app/auto/{id}/task/{taskId}/done', [App\Http\Controllers\AneeAutoController::class, 'done'])->whereNumber('id')->whereNumber('taskId')->name('auto.done');
    Route::post('/app/auto/{id}/task/{taskId}/cant', [App\Http\Controllers\AneeAutoController::class, 'cant'])->whereNumber('id')->whereNumber('taskId')->name('auto.cant');
    Route::post('/app/auto/{id}/observe', [App\Http\Controllers\AneeAutoController::class, 'observe'])->whereNumber('id')->middleware('throttle:20,1')->name('auto.observe');
    Route::get('/app/auto/{id}/log', [App\Http\Controllers\AneeAutoController::class, 'log'])->whereNumber('id')->name('auto.log');
    Route::post('/app/auto/{id}/ask', [App\Http\Controllers\AneeAutoController::class, 'ask'])->whereNumber('id')->middleware('throttle:20,1')->name('auto.ask');
    });
    // Global Workers (2026-10-12): the farm's own roster, added to any season.
    Route::get('/app/workers', [App\Http\Controllers\GlobalWorkerController::class, 'page'])->name('workers.global');
    Route::get('/app/workers/list', [App\Http\Controllers\GlobalWorkerController::class, 'list'])->name('workers.global.list');
    Route::post('/app/workers', [App\Http\Controllers\GlobalWorkerController::class, 'store'])->name('workers.global.store');
    Route::put('/app/workers/{id}', [App\Http\Controllers\GlobalWorkerController::class, 'update'])->whereNumber('id')->name('workers.global.update');
    Route::delete('/app/workers/{id}', [App\Http\Controllers\GlobalWorkerController::class, 'destroy'])->whereNumber('id')->name('workers.global.delete');
    Route::post('/app/workers/{id}/season', [App\Http\Controllers\GlobalWorkerController::class, 'addToSeason'])->whereNumber('id')->name('workers.global.season');
    // Equipment (2026-12-24): what the farm owns, who holds it, and the counts.
    Route::get('/app/equipment', [App\Http\Controllers\EquipmentController::class, 'page'])->name('equipment.page');
    Route::get('/app/equipment/list', [App\Http\Controllers\EquipmentController::class, 'list'])->name('equipment.list');
    Route::post('/app/equipment', [App\Http\Controllers\EquipmentController::class, 'store'])->name('equipment.store');
    Route::post('/app/equipment/photo', [App\Http\Controllers\EquipmentController::class, 'photo'])->name('equipment.photo');
    Route::put('/app/equipment/{id}', [App\Http\Controllers\EquipmentController::class, 'update'])->whereNumber('id')->name('equipment.update');
    Route::delete('/app/equipment/{id}', [App\Http\Controllers\EquipmentController::class, 'destroy'])->whereNumber('id')->name('equipment.destroy');
    Route::get('/app/equipment/{id}/log', [App\Http\Controllers\EquipmentController::class, 'log'])->whereNumber('id')->name('equipment.log');
    Route::post('/app/equipment/{id}/give', [App\Http\Controllers\EquipmentController::class, 'give'])->whereNumber('id')->name('equipment.give');
    Route::post('/app/equipment/{id}/lost', [App\Http\Controllers\EquipmentController::class, 'lost'])->whereNumber('id')->name('equipment.lost');
    Route::post('/app/equipment/assignment/{id}/return', [App\Http\Controllers\EquipmentController::class, 'giveBack'])->whereNumber('id')->name('equipment.return');
    Route::post('/app/equipment/counts', [App\Http\Controllers\EquipmentController::class, 'countStart'])->name('equipment.count.start');
    Route::get('/app/equipment/counts/{id}', [App\Http\Controllers\EquipmentController::class, 'countShow'])->whereNumber('id')->name('equipment.count.show');
    Route::post('/app/equipment/counts/{id}/line', [App\Http\Controllers\EquipmentController::class, 'countLine'])->whereNumber('id')->name('equipment.count.line');
    Route::post('/app/equipment/counts/{id}/finish', [App\Http\Controllers\EquipmentController::class, 'countFinish'])->whereNumber('id')->name('equipment.count.finish');
    Route::delete('/app/equipment/counts/{id}', [App\Http\Controllers\EquipmentController::class, 'countDestroy'])->whereNumber('id')->name('equipment.count.destroy');
    // A video in 5 MB pieces, each sent again on its own when the signal drops (App\Support\ClipUpload). The door the
    // clip is for takes the finished token (TakesClipToken) and asks about rights and plans itself.
    Route::post('/app/clip-upload/start', [App\Http\Controllers\ClipUploadController::class, 'start'])->middleware('throttle:120,1')->name('clip-upload.start');
    Route::post('/app/clip-upload/part', [App\Http\Controllers\ClipUploadController::class, 'part'])->middleware('throttle:600,1')->name('clip-upload.part');
    Route::post('/app/clip-upload/drop', [App\Http\Controllers\ClipUploadController::class, 'drop'])->middleware('throttle:120,1')->name('clip-upload.drop');
    // Every picture from every season, the way Global Notes gathers the words.
    Route::get('/app/gallery', [App\Http\Controllers\GalleryHubController::class, 'index'])->name('gallery.hub');
    // Import from phone with no cropping schedule: the person's own, like a global note.
    Route::post('/app/gallery/import', [App\Http\Controllers\GalleryHubController::class, 'import'])->name('gallery.hub.import');
    Route::delete('/app/gallery/own', [App\Http\Controllers\GalleryHubController::class, 'destroyOwn'])->name('gallery.hub.own.destroy');

    // The Contact List — the member's own farm phonebook (every tier, no gates).
    Route::get('/app/contacts', [App\Http\Controllers\ContactListController::class, 'page'])->name('contacts.page');
    Route::get('/app/contacts-data', [App\Http\Controllers\ContactListController::class, 'list'])->name('contacts.list');
    // Provinces, or the towns of one — the contact form's two place pickers.
    Route::get('/app/contacts-places', [App\Http\Controllers\ContactListController::class, 'places'])->name('contacts.places');
    // "Do I already know this email?" — the workers module asks before offering
    // to file a new worker in the phonebook.
    Route::get('/app/contacts-lookup', [App\Http\Controllers\ContactListController::class, 'lookup'])->name('contacts.lookup');
    // A member's own tag vocabulary, across contacts, analyses and protocols.
    Route::get('/app/my-tags', [App\Http\Controllers\UserTagController::class, 'index'])->name('tags.mine');
    // Global Tags: every word the member has tied to anything, across all
    // their seasons and the tools outside them (contacts, protocols, analyses,
    // global notes). Rename and delete act everywhere the word appears.
    Route::get('/app/tags', [App\Http\Controllers\GlobalTagController::class, 'page'])->name('tags.global');
    Route::get('/app/tags/list', [App\Http\Controllers\GlobalTagController::class, 'list'])->name('tags.global.list');
    Route::get('/app/tags/items', [App\Http\Controllers\GlobalTagController::class, 'items'])->name('tags.global.items');
    Route::post('/app/tags/rename', [App\Http\Controllers\GlobalTagController::class, 'rename'])->name('tags.global.rename');
    Route::post('/app/tags/delete', [App\Http\Controllers\GlobalTagController::class, 'destroy'])->name('tags.global.delete');
    Route::post('/app/contacts', [App\Http\Controllers\ContactListController::class, 'store'])->name('contacts.store');
    Route::post('/app/contacts/{id}', [App\Http\Controllers\ContactListController::class, 'update'])->name('contacts.update');
    Route::post('/app/contacts/{id}/delete', [App\Http\Controllers\ContactListController::class, 'destroy'])->name('contacts.destroy');
    Route::post('/app/notes-store', [App\Http\Controllers\NotesHubController::class, 'store'])->name('notes.hub.store');
    Route::delete('/app/notes-delete', [App\Http\Controllers\NotesHubController::class, 'destroy'])->name('notes.hub.destroy');
    Route::post('/app/notes-draw', [App\Http\Controllers\NotesHubController::class, 'drawUpload'])->name('notes.hub.draw');
    Route::post('/app/notes-image-upload', [App\Http\Controllers\NotesHubController::class, 'imageUpload'])->name('notes.hub.image-upload');
    Route::post('/app/notes-video-upload', [App\Http\Controllers\NotesHubController::class, 'videoUpload'])->name('notes.hub.video-upload');
    // "How are we doing?" — answered once, or waved away twice.
    Route::post('/app/review', [App\Http\Controllers\ReviewController::class, 'store'])->name('review.store');
    Route::post('/app/review-dismiss', [App\Http\Controllers\ReviewController::class, 'dismiss'])->name('review.dismiss');
    // A screen's tutorial video, told "don't show this again". The card keeps that
    // in a cookie now; this answers pages from before with the same cookie.
    Route::post('/app/tutorial-dismiss', [App\Http\Controllers\TutorialController::class, 'dismiss'])->name('tutorial.dismiss');
    Route::get('/app/support', [App\Http\Controllers\SupportController::class, 'index'])->name('support.index');
    Route::post('/app/support', [App\Http\Controllers\SupportController::class, 'store'])->name('support.store');
    Route::get('/app/support/{id}', [App\Http\Controllers\SupportController::class, 'show'])->whereNumber('id')->name('support.show');
    Route::post('/app/support/{id}/reply', [App\Http\Controllers\SupportController::class, 'reply'])->whereNumber('id')->name('support.reply');

    // Top-bar notification bell.
    Route::get('/notifications', [App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [App\Http\Controllers\NotificationController::class, 'count'])->name('notifications.count');
    // The phone app's "did anything change?", asked every few seconds while it is open (App\Support\FarmPulse).
    Route::get('/app/pulse', fn () => response()->json(['success' => true, 'data' => ['at' => App\Support\FarmPulse::read()]]))->name('app.pulse');
    Route::post('/notifications/read', [App\Http\Controllers\NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [App\Http\Controllers\NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/seen', [App\Http\Controllers\NotificationController::class, 'markSeen'])->name('notifications.seen');

    // Save a picture or a clip to the device. Re-serves it from this origin
    // so the browser's download attribute is actually honoured.
    Route::get('/app/media/save', App\Http\Controllers\MediaSaveController::class)->name('media.save');

    // Enter a schedule from anywhere: puts the session in the right farm
    // before going there, so a notification about somebody else's schedule
    // does not land on a 404 for a worker who also owns land of their own.
    Route::get('/app/enter/{schedule}', App\Http\Controllers\EnterScheduleController::class)
        ->whereNumber('schedule')->name('sm.enter');
});

/*
|--------------------------------------------------------------------------
| Client web app (auth + active subscription required)
|--------------------------------------------------------------------------
| Schedule manager routes mirror the mother system's contract: flat kebab
| URLs, parent schedule via ?scheduleId= (or ?id= for the schedule itself),
| child ids via ?id=, JSON envelope {success, message, data}.
*/

/*
|--------------------------------------------------------------------------
| Admin panel — the platform seen from above (admins only, no sub gate)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'admin.panel'])->prefix('admin')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\AdminPanelController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/clients', [App\Http\Controllers\Admin\AdminPanelController::class, 'clients'])->name('admin.clients');
    Route::get('/support', [App\Http\Controllers\Admin\AdminSupportController::class, 'page'])->name('admin.support');

    Route::get('/data/overview', [App\Http\Controllers\Admin\AdminPanelController::class, 'overview'])->name('admin.data.overview');
    Route::get('/data/clients', [App\Http\Controllers\Admin\AdminPanelController::class, 'clientsData'])->name('admin.data.clients');
    Route::get('/data/client/{id}', [App\Http\Controllers\Admin\AdminPanelController::class, 'clientOne'])->whereNumber('id')->name('admin.data.client');
    Route::post('/client/{id}/tier', [App\Http\Controllers\Admin\AdminPanelController::class, 'setTier'])->whereNumber('id')->name('admin.client.tier');
    Route::put('/client/{id}/info', [App\Http\Controllers\Admin\AdminPanelController::class, 'updateInfo'])->whereNumber('id')->name('admin.client.info');
    Route::post('/client/{id}/password-link', [App\Http\Controllers\Admin\AdminPanelController::class, 'sendPasswordLink'])->whereNumber('id')->name('admin.client.password-link');
    Route::put('/client/{id}/password', [App\Http\Controllers\Admin\AdminPanelController::class, 'setPassword'])->whereNumber('id')->name('admin.client.password');
    Route::put('/client/{id}/community-suspend', [App\Http\Controllers\Admin\AdminPanelController::class, 'communitySuspend'])->whereNumber('id')->name('admin.client.suspend');
    Route::post('/client/{id}/credits', [App\Http\Controllers\Admin\AdminPanelController::class, 'adjustCredits'])->whereNumber('id')->name('admin.client.credits');
    Route::post('/client/{id}/impersonate', [App\Http\Controllers\Admin\AdminPanelController::class, 'impersonate'])->whereNumber('id')->name('admin.client.impersonate');
    // Deleting a client: the picture to read, then the deletion that checks it.
    Route::get('/client/{id}/delete-captcha', [App\Http\Controllers\Admin\AdminPanelController::class, 'deleteCaptcha'])->whereNumber('id')->name('admin.client.delete-captcha');
    Route::delete('/client/{id}', [App\Http\Controllers\Admin\AdminPanelController::class, 'destroyClient'])->whereNumber('id')->name('admin.client.destroy');

    Route::get('/data/tickets', [App\Http\Controllers\Admin\AdminSupportController::class, 'tickets'])->name('admin.data.tickets');
    Route::get('/data/ticket/{id}', [App\Http\Controllers\Admin\AdminSupportController::class, 'one'])->whereNumber('id')->name('admin.data.ticket');
    Route::post('/ticket/{id}/reply', [App\Http\Controllers\Admin\AdminSupportController::class, 'reply'])->whereNumber('id')->name('admin.ticket.reply');
    Route::put('/ticket/{id}/status', [App\Http\Controllers\Admin\AdminSupportController::class, 'setStatus'])->whereNumber('id')->name('admin.ticket.status');
    Route::post('/tickets/close', [App\Http\Controllers\Admin\AdminSupportController::class, 'closeMany'])->name('admin.tickets.close');
    Route::put('/client/{id}/admin', [App\Http\Controllers\Admin\AdminPanelController::class, 'setAdmin'])->whereNumber('id')->name('admin.client.admin');
    Route::get('/data/canned', [App\Http\Controllers\Admin\AdminSupportController::class, 'canned'])->name('admin.data.canned');
    Route::post('/canned', [App\Http\Controllers\Admin\AdminSupportController::class, 'saveCanned'])->name('admin.canned.save');
    Route::delete('/canned/{id}', [App\Http\Controllers\Admin\AdminSupportController::class, 'deleteCanned'])->whereNumber('id')->name('admin.canned.delete');
    Route::post('/ticket-media', [App\Http\Controllers\Admin\AdminSupportController::class, 'media'])->name('admin.ticket.media');
    Route::get('/reports', [App\Http\Controllers\Admin\AdminReportsController::class, 'page'])->name('admin.reports');
    Route::get('/data/reports', [App\Http\Controllers\Admin\AdminReportsController::class, 'reports'])->name('admin.data.reports');
    Route::put('/report/{id}/status', [App\Http\Controllers\Admin\AdminReportsController::class, 'setStatus'])->whereNumber('id')->name('admin.report.status');
    // Interests (2026-11-23): what people read and use, and one member's pages in the client sheet.
    Route::get('/interests', [App\Http\Controllers\Admin\AdminInterestsController::class, 'page'])->name('admin.interests');
    Route::get('/data/interests', [App\Http\Controllers\Admin\AdminInterestsController::class, 'data'])->name('admin.data.interests');
    Route::get('/data/client/{id}/views', [App\Http\Controllers\Admin\AdminInterestsController::class, 'clientViews'])->whereNumber('id')->name('admin.data.client.views');
    // The First 50 wishlist's answers (2026-11-26).
    Route::get('/wishlist', [App\Http\Controllers\Admin\AdminWishlistController::class, 'page'])->name('admin.wishlist');
    Route::get('/data/wishlist', [App\Http\Controllers\Admin\AdminWishlistController::class, 'data'])->name('admin.data.wishlist');
    Route::put('/wishlist/{id}', [App\Http\Controllers\Admin\AdminWishlistController::class, 'update'])->whereNumber('id')->name('admin.wishlist.update');
    Route::get('/wishlist/export', [App\Http\Controllers\Admin\AdminWishlistController::class, 'export'])->name('admin.wishlist.export');
    // What members do in the app, for everyone and for one (2026-11-26).
    Route::get('/activity', [App\Http\Controllers\Admin\AdminActivityController::class, 'page'])->name('admin.activity');
    Route::get('/data/activity', [App\Http\Controllers\Admin\AdminActivityController::class, 'data'])->name('admin.data.activity');
    Route::get('/data/client/{id}/activity', [App\Http\Controllers\Admin\AdminActivityController::class, 'client'])->whereNumber('id')->name('admin.data.client.activity');
    // Sales Analysis: what a peso of advertising actually bought.
    Route::get('/sales', [App\Http\Controllers\Admin\AdminSalesController::class, 'page'])->name('admin.sales');
    Route::get('/data/sales', [App\Http\Controllers\Admin\AdminSalesController::class, 'list'])->name('admin.data.sales');
    // The Sales Dashboard room: money in, at a glance.
    Route::get('/data/sales-dashboard', [App\Http\Controllers\Admin\AdminSalesController::class, 'dashboard'])->name('admin.data.sales.dashboard');
    Route::get('/data/sales/{id}', [App\Http\Controllers\Admin\AdminSalesController::class, 'one'])->whereNumber('id')->name('admin.data.sales.one');
    Route::post('/sales', [App\Http\Controllers\Admin\AdminSalesController::class, 'store'])->name('admin.sales.store');
    Route::delete('/sales/{id}', [App\Http\Controllers\Admin\AdminSalesController::class, 'destroy'])->whereNumber('id')->name('admin.sales.destroy');
    // Orders paid by hand: the proof, Anee's reading, approve / reject / revoke.
    Route::get('/orders', [App\Http\Controllers\Admin\AdminOrdersController::class, 'page'])->name('admin.orders');
    Route::get('/data/orders', [App\Http\Controllers\Admin\AdminOrdersController::class, 'list'])->name('admin.data.orders');
    Route::get('/data/orders/{id}', [App\Http\Controllers\Admin\AdminOrdersController::class, 'one'])->whereNumber('id')->name('admin.data.orders.one');
    Route::get('/orders/{id}/file', [App\Http\Controllers\Admin\AdminOrdersController::class, 'file'])->whereNumber('id')->name('admin.orders.file');
    Route::post('/orders/{id}/approve', [App\Http\Controllers\Admin\AdminOrdersController::class, 'approve'])->whereNumber('id')->name('admin.orders.approve');
    Route::post('/orders/{id}/reject', [App\Http\Controllers\Admin\AdminOrdersController::class, 'reject'])->whereNumber('id')->name('admin.orders.reject');
    Route::post('/orders/{id}/revoke', [App\Http\Controllers\Admin\AdminOrdersController::class, 'revoke'])->whereNumber('id')->name('admin.orders.revoke');
    Route::post('/orders/{id}/recheck', [App\Http\Controllers\Admin\AdminOrdersController::class, 'recheck'])->whereNumber('id')->name('admin.orders.recheck');
    // The newsletter (2026-10-17): the same screen as the mother app's AniSystem > Newsletter.
    Route::get('/newsletter', [App\Http\Controllers\NewsletterController::class, 'page'])->name('admin.newsletter');
    Route::match(['get', 'post'], '/newsletter/api/{path}', [App\Http\Controllers\NewsletterController::class, 'admin'])
        ->where('path', '.*')->name('admin.newsletter.api');
});

// The farm news roundup's cron address (Latest in Agriculture): key-checked
// in the controller; it writes one only every few days and only when there is news.
Route::get('/cron/news-roundup', [App\Http\Controllers\NewsCronController::class, 'run'])->name('cron.news-roundup');
// The field health service's daily tile batch asks which fields to draw (its token, no session).
Route::get('/svc/field-batch', [App\Http\Controllers\SatelliteController::class, 'batchFields'])->middleware('throttle:30,1')->name('svc.field-batch');

// The mother app deciding an order: token-checked in the controller, no
// session, no CSRF (it is a server calling a server).
// Write with Anee, for the mother app's page builder: a server calling a
// server with the shared token (MotherWriterController), no session or CSRF.
Route::post('/mother-api/writer', [App\Http\Controllers\MotherWriterController::class, 'start'])
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->name('mother.writer.start');
Route::get('/mother-api/writer/{id}', [App\Http\Controllers\MotherWriterController::class, 'state'])->whereNumber('id')->name('mother.writer.state');
Route::get('/mother-api/keywords', [App\Http\Controllers\MotherWriterController::class, 'keywords'])->name('mother.keywords');
// anee.io as the answer (2026-12-23): the rule and the tools, for the mother app's own writers
Route::get('/mother-api/pitch', [App\Http\Controllers\MotherWriterController::class, 'pitch'])->name('mother.pitch');
// The newsletter module as the mother app shows it: its server calls here with the shared token.
Route::match(['get', 'post'], '/mother-api/newsletter/{path}', [App\Http\Controllers\NewsletterController::class, 'mother'])
    ->where('path', '.*')->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->name('mother.newsletter');

// The nurture funnel's emails (2026-12-03): the open pixel, the counted links, the unsubscribe page
// (and the inbox's one click unsubscribe, which posts without a CSRF token), the email in the browser.
Route::get('/nl/o/{token}.gif', [App\Http\Controllers\NlTrackController::class, 'open'])->where('token', '[A-Za-z0-9]{32}')->name('nl.open');
Route::get('/nl/c/{token}/{n}', [App\Http\Controllers\NlTrackController::class, 'click'])->where(['token' => '[A-Za-z0-9]{32}', 'n' => '\d{1,3}'])->name('nl.click');
Route::get('/nl/u/{token}', [App\Http\Controllers\NlTrackController::class, 'unsubscribePage'])->where('token', '[A-Za-z0-9]{32}')->name('nl.unsubscribe');
Route::post('/nl/u/{token}', [App\Http\Controllers\NlTrackController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{32}')
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->name('nl.unsubscribe.post');
Route::get('/nl/v/{token}', [App\Http\Controllers\NlTrackController::class, 'web'])->where('token', '[A-Za-z0-9]{32}')->name('nl.web');
Route::post('/mother-api/orders/{id}/{action}', [App\Http\Controllers\MotherOrdersController::class, 'act'])
    ->whereNumber('id')->where('action', 'approve|reject|revoke|recheck')
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('mother.orders.act');
// After the mother app saves the PayPal settings it asks whether anee.io can open the secret and PayPal accepts it.
Route::post('/mother-api/paypal/check', [App\Http\Controllers\MotherOrdersController::class, 'paypalCheck'])
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:10,1')->name('mother.paypal.check');

// The way back from looking through a client's eyes. Auth only: the signed-in
// user is the CLIENT right now, and the session key is the credential.
Route::post('/admin/return', [App\Http\Controllers\Admin\AdminPanelController::class, 'stopImpersonating'])
    ->middleware('auth')->name('admin.return');

// The phone app's sign in: a token instead of a cookie (App\Support\Mobile\MobileToken). No form, so no form token.
Route::post('/mobile/login', [App\Http\Controllers\Auth\MobileLoginController::class, 'login'])
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:20,1')->name('mobile.login');
// Signing up in the app, and a forgotten password: the website's own controllers, answered in JSON (MobileSignup).
Route::withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->group(function () {
    Route::get('/mobile/signup', fn () => App\Support\Mobile\MobileSignup::form())->middleware('throttle:60,1,app-form')->name('mobile.signup.form');
    Route::get('/mobile/signup/plans', fn (Illuminate\Http\Request $r) => App\Support\Mobile\MobileSignup::plans($r))->middleware('throttle:60,1,app-form')->name('mobile.signup.plans');
    Route::post('/mobile/signup', [App\Http\Controllers\Auth\RegisterController::class, 'register'])->middleware('throttle:10,1,app-signup')->name('mobile.signup.send');
    Route::post('/mobile/forgot', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLink'])->middleware('throttle:6,1,app-forgot')->name('mobile.forgot');
});

Route::middleware(['auth', 'subscription'])->group(function () {
    Route::get('/app', [App\Http\Controllers\AppController::class, 'dashboard'])->name('app.dashboard');
    // The guide a guest was reading when they joined: back to it once, or let go (2026-10-14).
    Route::get('/app/continue-reading', function (\Illuminate\Http\Request $request) {
        $to = \App\Support\ContentGate::waiting();
        $request->session()->forget('gate.read');

        return $to && ! $request->boolean('drop') ? redirect()->to($to['url']) : redirect()->route('app.dashboard');
    })->name('gate.continue');
    // A signup that began on a members' guide: the guide, the home page or the dashboard (2026-11-16).
    Route::get('/app/welcome', [App\Http\Controllers\Auth\WelcomeController::class, 'show'])->name('signup.welcome');
    Route::get('/app/welcome/{to}', [App\Http\Controllers\Auth\WelcomeController::class, 'go'])
        ->where('to', 'read|dashboard|home')->name('signup.welcome.go');
    // What Offline Mode keeps on the shelf: the handful of pages a farm day
    // actually opens. app.js fetches each through the service worker while
    // the mode is on and the line is up, so their copies are cached BEFORE
    // the signal goes — walking to a not-yet-visited module offline used to
    // hit the browser's own "no connection" page.
    Route::get('/app/offline-manifest', function () {
        // A paid convenience, judged by the farm being worked (a worker in a
        // paid farm has it; the same person on their own Libre account does not).
        if (! \App\Support\Tier::farmCan('offline')) {
            \App\Support\Tier::farmDenyFor('offline', 'Offline mode comes with {plan}.');
        }
        $owner = \App\Support\WorkerContext::effectiveOwnerId();

        /* WHAT THE FIELD CAN OPEN, AND NOTHING ELSE (2026-11-26).
         *
         * With no signal the app opens the list in core.js (OFFLINE_OK_PATHS,
         * OFFLINE_OK_MODULES) and refuses every other door, kept copy or not.
         * This named 189 pages all the same, the season's board thirteen times
         * over for each of three seasons: 38.7 MB sent to the phone, three at
         * a time, a second and a half after the app was opened and again every
         * half hour. On a slow line that WAS the slowness: the page somebody
         * tapped waited behind pages nobody could open. Change that list and
         * this one together.
         *
         * A page visited is kept by the worker whether or not it is named here. */
        $urls = [];
        foreach (['app.dashboard', 'sm.index', 'sm.create', 'notes.hub', 'account.index', 'account.settings'] as $n) {
            if (\Illuminate\Support\Facades\Route::has($n)) {
                $urls[] = route($n, [], false);
            }
        }

        /* A SEASON IS ONE PAGE. The Activities shell fetches a module as a
         * fragment (…&partial=1) and swaps it in, so a room is kept twice: the
         * fragment, and the page a link from outside opens. The shell's own
         * address with ?module= on it is answered from the one kept copy of
         * the shell (the worker's near miss), never stored again. */
        foreach (\App\Models\AsCroppingSchedule::active()->forClient($owner)
            ->orderByDesc('updated_at')->limit(3)->pluck('id') as $sid) {
            $urls[] = route('sm.hub', ['id' => $sid], false);
            $urls[] = route('sm.activities', ['id' => $sid], false);
            foreach (['sm.notes', 'sm.growth'] as $n) {
                if (\Illuminate\Support\Facades\Route::has($n)) {
                    $page = route($n, ['id' => $sid], false);
                    $urls[] = $page;
                    $urls[] = $page . (str_contains($page, '?') ? '&' : '?') . 'partial=1';
                }
            }
        }

        /* THE PICTURES, TOO.
         *
         * A page kept without its artwork opens in the field with the logo
         * as a broken-image glyph and every tile blank — which reads as a
         * broken app rather than a farm working off its own shelf. These are
         * the app's own files, not anybody's uploads: a few megabytes once,
         * and then never again unless they change. Read off disk so a new
         * icon joins the shelf the day it is added, with no list to update.
         */
        $assets = ['/data/ph-locations.json'];
        // The files the kept pages are dressed by and run on, whether or not
        // this phone has met them yet: they left the pages on 2026-11-26.
        foreach (['css/app.css', 'css/wait-card.css', 'css/plaza.css', 'css/board.css', 'css/range-effect.css', 'js/app.js', 'js/board.js', 'js/range-effect.js'] as $f) {
            try {
                $assets[] = parse_url(\Illuminate\Support\Facades\Vite::asset('resources/' . $f), PHP_URL_PATH);
            } catch (\Throwable) {
                // Not built here: the page still says so itself.
            }
        }
        foreach (['images', 'images/anee', 'images/icons', 'images/pwa'] as $dir) {
            $abs = public_path($dir);
            if (! is_dir($abs)) {
                continue;
            }
            foreach (scandir($abs) ?: [] as $f) {
                // The big ones are the public site's pictures; no page in the field draws them.
                if (preg_match('/\.(png|jpe?g|svg|webp|gif|ico)$/i', $f) && filesize($abs . '/' . $f) < 110 * 1024) {
                    $assets[] = '/' . $dir . '/' . $f;
                }
            }
        }

        return response()->json(['success' => true, 'data' => [
            'urls' => array_values(array_unique($urls)),
            'assets' => array_values(array_unique($assets)),
        ]]);
    })->name('offline.manifest');
    // The storefront's promise, ahead of the storefront.
    Route::view('/app/shop', 'shop.index')->name('shop.index');
    // Level Up Farmers, Anee's Facebook group (2026-11-24): the bottom bar's Group seat, and the answer to its popup.
    Route::get('/app/group', [App\Http\Controllers\GroupInviteController::class, 'page'])->name('group.index');
    Route::post('/app/group/answer', [App\Http\Controllers\GroupInviteController::class, 'answer'])->middleware('throttle:30,1')->name('group.answer');
    // When to Plant — a bought analysis: wizard in, planting window out.
    Route::get('/app/when-to-plant', [App\Http\Controllers\WhenToPlantController::class, 'page'])->name('wtp.page');
    Route::get('/app/when-to-plant/options', [App\Http\Controllers\WhenToPlantController::class, 'options'])->name('wtp.options');
    Route::post('/app/when-to-plant/generate', [App\Http\Controllers\WhenToPlantController::class, 'generate'])->name('wtp.generate');
    Route::post('/app/when-to-plant/save', [App\Http\Controllers\WhenToPlantController::class, 'save'])->name('wtp.save');
    Route::get('/app/when-to-plant/list', [App\Http\Controllers\WhenToPlantController::class, 'list'])->name('wtp.list');
    Route::get('/app/when-to-plant/one/{id}', [App\Http\Controllers\WhenToPlantController::class, 'one'])->whereNumber('id')->name('wtp.one');
    Route::post('/app/when-to-plant/meta', [App\Http\Controllers\WhenToPlantController::class, 'meta'])->name('wtp.meta');
    Route::delete('/app/when-to-plant/{id}', [App\Http\Controllers\WhenToPlantController::class, 'destroy'])->whereNumber('id')->name('wtp.delete');
    Route::get('/app/when-to-plant/preview/{id}', [App\Http\Controllers\WhenToPlantController::class, 'preview'])->whereNumber('id')->name('wtp.preview');
    // What to Plant — the sister analysis: the ground asks which crop.
    Route::get('/app/what-to-plant', [App\Http\Controllers\WhatToPlantController::class, 'page'])->name('whatp.page');
    Route::get('/app/what-to-plant/options', [App\Http\Controllers\WhatToPlantController::class, 'options'])->name('whatp.options');
    Route::post('/app/what-to-plant/generate', [App\Http\Controllers\WhatToPlantController::class, 'generate'])->name('whatp.generate');
    Route::get('/app/what-to-plant/list', [App\Http\Controllers\WhatToPlantController::class, 'list'])->name('whatp.list');
    Route::get('/app/what-to-plant/one/{id}', [App\Http\Controllers\WhatToPlantController::class, 'one'])->whereNumber('id')->name('whatp.one');
    Route::post('/app/what-to-plant/meta', [App\Http\Controllers\WhatToPlantController::class, 'meta'])->name('whatp.meta');
    Route::get('/app/what-to-plant/job/{id}', [App\Http\Controllers\WhatToPlantController::class, 'jobState'])->whereNumber('id')->name('whatp.job');
    Route::delete('/app/what-to-plant/{id}', [App\Http\Controllers\WhatToPlantController::class, 'destroy'])->whereNumber('id')->name('whatp.delete');
    // Variety research — the third: which VARIETY, searched on the web and
    // ranked by the farmer's own priorities.
    // The LCC Checker (2026-10-14): the leaf color chart, read free from the farmer's own chart or by Anee from photos.
    Route::get('/app/lcc-checker', [App\Http\Controllers\LccCheckerController::class, 'page'])->name('lcc.page');
    Route::get('/app/lcc-checker/options', [App\Http\Controllers\LccCheckerController::class, 'options'])->name('lcc.options');
    Route::post('/app/lcc-checker/manual', [App\Http\Controllers\LccCheckerController::class, 'manual'])->name('lcc.manual');
    Route::post('/app/lcc-checker/generate', [App\Http\Controllers\LccCheckerController::class, 'generate'])->name('lcc.generate');
    Route::get('/app/lcc-checker/job/{id}', [App\Http\Controllers\LccCheckerController::class, 'job'])->whereNumber('id')->name('lcc.job');
    Route::get('/app/lcc-checker/one/{id}', [App\Http\Controllers\LccCheckerController::class, 'one'])->whereNumber('id')->name('lcc.one');
    Route::get('/app/lcc-checker/list', [App\Http\Controllers\LccCheckerController::class, 'list'])->name('lcc.list');
    Route::post('/app/lcc-checker/rename', [App\Http\Controllers\LccCheckerController::class, 'rename'])->name('lcc.rename');
    Route::delete('/app/lcc-checker/{id}', [App\Http\Controllers\LccCheckerController::class, 'destroy'])->whereNumber('id')->name('lcc.delete');
    // Benta o Bilad (2026-10-19, the owner): sell the palay wet or dry it first.
    Route::get('/app/benta-o-bilad', [App\Http\Controllers\BentaBiladController::class, 'page'])->name('bilad.page');
    Route::post('/app/benta-o-bilad/save', [App\Http\Controllers\BentaBiladController::class, 'save'])->name('bilad.save');
    Route::get('/app/benta-o-bilad/list', [App\Http\Controllers\BentaBiladController::class, 'list'])->name('bilad.list');
    Route::get('/app/benta-o-bilad/one/{id}', [App\Http\Controllers\BentaBiladController::class, 'one'])->whereNumber('id')->name('bilad.one');
    Route::delete('/app/benta-o-bilad/{id}', [App\Http\Controllers\BentaBiladController::class, 'destroy'])->whereNumber('id')->name('bilad.delete');
    // Palay's going price lately near the farmer (2026-10-27), on each calculator's own route so its worker gate holds.
    Route::get('/app/benta-o-bilad/palay', [App\Http\Controllers\MarketPriceController::class, 'palay'])->name('bilad.palay');
    Route::get('/app/hatian/palay', [App\Http\Controllers\MarketPriceController::class, 'palay'])->name('hatian.palay');
    // Hatian (2026-10-26, the owner): the harvest shared with the farm manager, the share counted from the gross.
    Route::get('/app/hatian', [App\Http\Controllers\HatianController::class, 'page'])->name('hatian.page');
    // Market Price Forecast (2026-10-27, the owner): when to sell, from the kept farmgate prices and the import events.
    // Heat Map Forecast (2026-11-17, the owner): the week's heat painted around a lot on Google Maps, and a guide for each day.
    Route::get('/app/heat-map', [App\Http\Controllers\HeatMapController::class, 'page'])->name('heatmap.page');
    Route::get('/app/heat-map/forecast', [App\Http\Controllers\HeatMapController::class, 'forecast'])->middleware('throttle:60,1')->name('heatmap.forecast');
    Route::get('/app/heat-map/year', [App\Http\Controllers\HeatMapController::class, 'year'])->middleware('throttle:60,1')->name('heatmap.year');
    Route::get('/app/market-prices', [App\Http\Controllers\MarketPriceController::class, 'page'])->name('market.page');
    Route::get('/app/market-prices/places', [App\Http\Controllers\MarketPriceController::class, 'places'])->name('market.places');
    Route::get('/app/market-prices/outlook', [App\Http\Controllers\MarketPriceController::class, 'outlook'])->middleware('throttle:120,1')->name('market.outlook');
    Route::post('/app/market-prices/save', [App\Http\Controllers\MarketPriceController::class, 'save'])->name('market.save');
    Route::get('/app/market-prices/list', [App\Http\Controllers\MarketPriceController::class, 'list'])->name('market.list');
    Route::get('/app/market-prices/one/{id}', [App\Http\Controllers\MarketPriceController::class, 'one'])->whereNumber('id')->name('market.one');
    Route::delete('/app/market-prices/{id}', [App\Http\Controllers\MarketPriceController::class, 'destroy'])->whereNumber('id')->name('market.delete');
    Route::post('/app/hatian/save', [App\Http\Controllers\HatianController::class, 'save'])->name('hatian.save');
    Route::get('/app/hatian/list', [App\Http\Controllers\HatianController::class, 'list'])->name('hatian.list');
    Route::get('/app/hatian/one/{id}', [App\Http\Controllers\HatianController::class, 'one'])->whereNumber('id')->name('hatian.one');
    Route::delete('/app/hatian/{id}', [App\Http\Controllers\HatianController::class, 'destroy'])->whereNumber('id')->name('hatian.delete');
    // Seed Count and Distance (2026-10-19, the owner): spacing, seeds, stand and yield, either way round.
    Route::get('/app/seed-count-distance', [App\Http\Controllers\SeedSpacingController::class, 'page'])->name('seedcalc.page');
    Route::post('/app/seed-count-distance/save', [App\Http\Controllers\SeedSpacingController::class, 'save'])->name('seedcalc.save');
    Route::get('/app/seed-count-distance/list', [App\Http\Controllers\SeedSpacingController::class, 'list'])->name('seedcalc.list');
    Route::get('/app/seed-count-distance/variety', [App\Http\Controllers\SeedSpacingController::class, 'variety'])->middleware('throttle:60,1')->name('seedcalc.variety');
    Route::get('/app/seed-count-distance/context', [App\Http\Controllers\SeedSpacingController::class, 'context'])->middleware('throttle:60,1')->name('seedcalc.context');
    // The seeds a spacing takes, for the Crop Protocol and NPK Plus (2026-10-21, App\Support\PlantAmount).
    Route::get('/app/seed-count-distance/count', [App\Http\Controllers\SeedSpacingController::class, 'count'])->middleware('throttle:120,1')->name('seedcalc.count');
    Route::get('/app/seed-count-distance/one/{id}', [App\Http\Controllers\SeedSpacingController::class, 'one'])->whereNumber('id')->name('seedcalc.one');
    Route::delete('/app/seed-count-distance/{id}', [App\Http\Controllers\SeedSpacingController::class, 'destroy'])->whereNumber('id')->name('seedcalc.delete');
    // How to Plant (2026-10-19, the owner): how traditional farmers plant each crop, and into the Protocol Builder.
    Route::get('/app/how-to-plant', [App\Http\Controllers\HowToPlantController::class, 'page'])->name('htp.page');
    Route::get('/app/how-to-plant/guide/{crop}', [App\Http\Controllers\HowToPlantController::class, 'guide'])->where('crop', '[a-z0-9_]+')->name('htp.guide');
    Route::post('/app/how-to-plant/port', [App\Http\Controllers\HowToPlantController::class, 'port'])->middleware('throttle:20,1')->name('htp.port');
    Route::get('/app/variety-research', [App\Http\Controllers\VarietyAnalysisController::class, 'page'])->name('vary.page');
    Route::get('/app/variety-research/options', [App\Http\Controllers\VarietyAnalysisController::class, 'options'])->name('vary.options');
    Route::get('/app/variety-research/book', [App\Http\Controllers\VarietyAnalysisController::class, 'book'])->name('vary.book');
    Route::post('/app/variety-research/generate', [App\Http\Controllers\VarietyAnalysisController::class, 'generate'])->name('vary.generate');
    Route::get('/app/variety-research/list', [App\Http\Controllers\VarietyAnalysisController::class, 'list'])->name('vary.list');
    Route::get('/app/variety-research/one/{id}', [App\Http\Controllers\VarietyAnalysisController::class, 'one'])->whereNumber('id')->name('vary.one');
    Route::post('/app/variety-research/meta', [App\Http\Controllers\VarietyAnalysisController::class, 'meta'])->name('vary.meta');
    Route::get('/app/variety-research/job/{id}', [App\Http\Controllers\VarietyAnalysisController::class, 'jobState'])->whereNumber('id')->name('vary.job');
    Route::delete('/app/variety-research/{id}', [App\Http\Controllers\VarietyAnalysisController::class, 'destroy'])->whereNumber('id')->name('vary.delete');
    // Crop Protocol Analysis — the fourth: the season by growth stage, for one field.
    // Satellite Weather (2026-10-07): clouds, rain, typhoon tracks and the
    // forecast over the farm; Anee reads it against a lot.
    Route::get('/app/sky-weather', [App\Http\Controllers\SkyWeatherController::class, 'page'])->name('sky.page');
    Route::get('/app/sky-weather/options', [App\Http\Controllers\SkyWeatherController::class, 'options'])->name('sky.options');
    Route::get('/app/sky-weather/tile/{layer}/{z}/{x}/{y}', [App\Http\Controllers\SkyWeatherController::class, 'tile'])->where(['layer' => '[a-z_]+', 'z' => '\d+', 'x' => '\d+', 'y' => '\d+'])->middleware('throttle:900,1')->name('sky.tile');
    Route::get('/app/sky-weather/frames', [App\Http\Controllers\SkyWeatherController::class, 'frames'])->name('sky.frames');
    Route::get('/app/sky-weather/storms', [App\Http\Controllers\SkyWeatherController::class, 'storms'])->name('sky.storms');
    Route::get('/app/sky-weather/forecast', [App\Http\Controllers\SkyWeatherController::class, 'forecast'])->middleware('throttle:60,1')->name('sky.forecast');
    Route::get('/app/sky-weather/forecast-grid', [App\Http\Controllers\SkyWeatherController::class, 'forecastGrid'])->middleware('throttle:30,1')->name('sky.grid');
    Route::post('/app/sky-weather/generate', [App\Http\Controllers\SkyWeatherController::class, 'generate'])->name('sky.generate');
    Route::get('/app/sky-weather/job/{id}', [App\Http\Controllers\SkyWeatherController::class, 'jobState'])->whereNumber('id')->name('sky.job');
    Route::get('/app/sky-weather/list', [App\Http\Controllers\SkyWeatherController::class, 'list'])->name('sky.list');
    Route::get('/app/sky-weather/one/{id}', [App\Http\Controllers\SkyWeatherController::class, 'one'])->whereNumber('id')->name('sky.one');
    Route::delete('/app/sky-weather/{id}', [App\Http\Controllers\SkyWeatherController::class, 'destroy'])->whereNumber('id')->name('sky.delete');
    // One guide of the site, as blocks the phone app draws itself.
    Route::get('/app/guide/{section}/{slug}', [App\Http\Controllers\MobileGuideController::class, 'show'])->where(['section' => '[a-z\-]+', 'slug' => '[a-z0-9\-]+'])->name('mobile.guide');
    // The Stash (2026-10-07): partners' resources, shelved, searched and read in the app.
    Route::get('/app/stash/read/{id}', [App\Http\Controllers\StashController::class, 'read'])->whereNumber('id')->name('stash.read');
    // Anee Knowledgebase (2026-10-30): anee.io's own guides, a shelf at a time, read in a full window.
    Route::get('/app/stash/knowledge/{shelf}', [App\Http\Controllers\StashController::class, 'knowledge'])->where('shelf', '[a-z0-9\-]+')->name('stash.knowledge');
    Route::get('/app/stash/file/{id}', [App\Http\Controllers\StashController::class, 'file'])->whereNumber('id')->middleware('throttle:600,1')->name('stash.file');
    Route::get('/app/stash/{partner}/{type}', [App\Http\Controllers\StashController::class, 'shelf'])->where(['partner' => '[a-z0-9\-]+', 'type' => '[a-z0-9\-]+'])->name('stash.shelf');
    Route::get('/app/stash/{partner}/{type}/items', [App\Http\Controllers\StashController::class, 'items'])->where(['partner' => '[a-z0-9\-]+', 'type' => '[a-z0-9\-]+'])->name('stash.items');
    // Land Prep Planner by Anee (2026-10-14): a dated land preparation plan for every lot, around the crew and the weather.
    Route::get('/app/land-prep', [App\Http\Controllers\LandPrepController::class, 'page'])->name('landprep.page');
    Route::get('/app/land-prep/options', [App\Http\Controllers\LandPrepController::class, 'options'])->name('landprep.options');
    Route::get('/app/land-prep/varieties', [App\Http\Controllers\LandPrepController::class, 'varieties'])->middleware('throttle:120,1')->name('landprep.varieties');
    Route::get('/app/land-prep/seed', [App\Http\Controllers\LandPrepController::class, 'seed'])->middleware('throttle:240,1')->name('landprep.seed');
    Route::get('/app/land-prep/seasons', [App\Http\Controllers\LandPrepController::class, 'seasons'])->name('landprep.seasons');
    Route::get('/app/land-prep/people', [App\Http\Controllers\LandPrepController::class, 'people'])->name('landprep.people');
    Route::post('/app/land-prep/check', [App\Http\Controllers\LandPrepController::class, 'check'])->middleware('throttle:120,1')->name('landprep.check');
    // A plan made into a new cropping schedule (2026-10-15).
    Route::post('/app/land-prep/season', [App\Http\Controllers\LandPrepController::class, 'season'])->middleware('throttle:20,1')->name('landprep.season');
    Route::get('/app/land-prep/protocols', [App\Http\Controllers\LandPrepController::class, 'protocols'])->name('landprep.protocols');
    Route::post('/app/land-prep/generate', [App\Http\Controllers\LandPrepController::class, 'generate'])->name('landprep.generate');
    Route::get('/app/land-prep/job/{id}', [App\Http\Controllers\LandPrepController::class, 'jobState'])->whereNumber('id')->name('landprep.job');
    Route::get('/app/land-prep/list', [App\Http\Controllers\LandPrepController::class, 'list'])->name('landprep.list');
    Route::get('/app/land-prep/one/{id}', [App\Http\Controllers\LandPrepController::class, 'one'])->whereNumber('id')->name('landprep.one');
    Route::post('/app/land-prep/meta', [App\Http\Controllers\LandPrepController::class, 'meta'])->name('landprep.meta');
    Route::post('/app/land-prep/port', [App\Http\Controllers\LandPrepController::class, 'port'])->middleware('throttle:20,1')->name('landprep.port');
    Route::delete('/app/land-prep/{id}', [App\Http\Controllers\LandPrepController::class, 'destroy'])->whereNumber('id')->name('landprep.delete');
    // The global Trash (2026-10-23): what was deleted, kept 30 days, restored or deleted for good here (App\Support\Trash).
    Route::get('/app/trash', [App\Http\Controllers\TrashController::class, 'page'])->name('trash.page');
    Route::get('/app/trash/list', [App\Http\Controllers\TrashController::class, 'list'])->name('trash.list');
    Route::post('/app/trash/restore', [App\Http\Controllers\TrashController::class, 'restore'])->middleware('throttle:60,1')->name('trash.restore');
    Route::post('/app/trash/purge', [App\Http\Controllers\TrashController::class, 'purge'])->middleware('throttle:60,1')->name('trash.purge');
    Route::post('/app/trash/empty', [App\Http\Controllers\TrashController::class, 'empty'])->middleware('throttle:6,1')->name('trash.empty');
    // A saved plan put to work (2026-10-22): into a new or existing cropping schedule (Anee checks a season that has work), or the Protocol Builder.
    Route::get('/app/plan-port/targets', [App\Http\Controllers\PlanPortController::class, 'targets'])->name('planport.targets');
    Route::get('/app/plan-port/protocols', [App\Http\Controllers\PlanPortController::class, 'protocols'])->name('planport.protocols');
    Route::post('/app/plan-port/season', [App\Http\Controllers\PlanPortController::class, 'season'])->middleware('throttle:20,1')->name('planport.season');
    Route::post('/app/plan-port/preview', [App\Http\Controllers\PlanPortController::class, 'preview'])->middleware('throttle:60,1')->name('planport.preview');
    Route::post('/app/plan-port/check', [App\Http\Controllers\PlanPortController::class, 'check'])->middleware('throttle:20,1')->name('planport.check');
    Route::get('/app/plan-port/job/{id}', [App\Http\Controllers\PlanPortController::class, 'job'])->whereNumber('id')->name('planport.job');
    Route::post('/app/plan-port/apply', [App\Http\Controllers\PlanPortController::class, 'apply'])->middleware('throttle:20,1')->name('planport.apply');
    Route::post('/app/plan-port/builder', [App\Http\Controllers\PlanPortController::class, 'builder'])->middleware('throttle:20,1')->name('planport.builder');
    // Field profiles (2026-10-15): a lot's soil, water and history answered once and reused by every analysis (App\Support\FieldProfile).
    Route::get('/app/field-profiles', [App\Http\Controllers\FieldProfileController::class, 'list'])->name('fieldprofile.list');
    Route::get('/app/field-profiles/troubles', [App\Http\Controllers\FieldProfileController::class, 'troubles'])->middleware('throttle:120,1')->name('fieldprofile.troubles');
    Route::get('/app/field-profiles/weeds', [App\Http\Controllers\FieldProfileController::class, 'weeds'])->middleware('throttle:60,1')->name('fieldprofile.weeds');
    Route::post('/app/field-profiles', [App\Http\Controllers\FieldProfileController::class, 'save'])->middleware('throttle:60,1')->name('fieldprofile.save');
    Route::post('/app/field-profiles/{id}', [App\Http\Controllers\FieldProfileController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1')->name('fieldprofile.update');
    // Global Lots (2026-10-16): the farm's lots, with their place, size and field answers, picked by every analysis (App\Support\FarmLots).
    Route::get('/app/farm-lots', [App\Http\Controllers\FarmLotController::class, 'page'])->name('farmlots.index');
    Route::get('/app/farm-lots/list', [App\Http\Controllers\FarmLotController::class, 'list'])->name('farmlots.list');
    Route::get('/app/farm-lots/places', [App\Http\Controllers\FarmLotController::class, 'places'])->middleware('throttle:240,1')->name('farmlots.places');
    Route::post('/app/farm-lots', [App\Http\Controllers\FarmLotController::class, 'save'])->middleware('throttle:60,1')->name('farmlots.save');
    Route::post('/app/farm-lots/{id}', [App\Http\Controllers\FarmLotController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1')->name('farmlots.update');
    Route::post('/app/farm-lots/{id}/checked', [App\Http\Controllers\FarmLotController::class, 'confirm'])->whereNumber('id')->middleware('throttle:60,1')->name('farmlots.confirm');
    Route::post('/app/farm-lots/{id}/duplicate', [App\Http\Controllers\FarmLotController::class, 'duplicate'])->whereNumber('id')->middleware('throttle:30,1')->name('farmlots.duplicate');
    Route::delete('/app/farm-lots/{id}', [App\Http\Controllers\FarmLotController::class, 'destroy'])->whereNumber('id')->name('farmlots.delete');
    // A lot's pin and boundary on the map (2026-10-16), and the map's place search.
    Route::post('/app/farm-lots/{id}/pin', [App\Http\Controllers\FarmLotController::class, 'pin'])->whereNumber('id')->middleware('throttle:60,1')->name('farmlots.pin');
    Route::post('/app/farm-lots/{id}/boundary', [App\Http\Controllers\FarmLotController::class, 'boundary'])->whereNumber('id')->middleware('throttle:60,1')->name('farmlots.boundary');
    Route::get('/app/farm-lots/find', [App\Http\Controllers\FarmLotController::class, 'find'])->middleware('throttle:20,1')->name('farmlots.find');
    // The old free field helper now opens the planner (defined before fh.page so it wins).
    Route::get('/app/field-helpers/landprep', fn () => redirect()->route('landprep.page'))->name('landprep.legacy');
    // Field helpers (2026-10-07): the weed control helper and the pest and disease finders, in the app.
    // The Compatibility Checker's calls (2026-10-18): the product book, the free check, the farmer's own products, and Anee's online check.
    Route::get('/app/field-helpers/compat/find', [App\Http\Controllers\CompatController::class, 'find'])->middleware('throttle:240,1')->name('compat.find');
    Route::get('/app/field-helpers/compat/product/{id}', [App\Http\Controllers\CompatController::class, 'product'])->whereNumber('id')->middleware('throttle:240,1')->name('compat.product');
    Route::post('/app/field-helpers/compat/check', [App\Http\Controllers\CompatController::class, 'check'])->middleware('throttle:120,1')->name('compat.check');
    Route::post('/app/field-helpers/compat/mine', [App\Http\Controllers\CompatController::class, 'saveMine'])->middleware('throttle:60,1')->name('compat.mine.save');
    Route::delete('/app/field-helpers/compat/mine/{id}', [App\Http\Controllers\CompatController::class, 'deleteMine'])->whereNumber('id')->name('compat.mine.delete');
    Route::get('/app/field-helpers/compat/anee', [App\Http\Controllers\CompatController::class, 'aneeOptions'])->name('compat.anee.options');
    Route::post('/app/field-helpers/compat/anee', [App\Http\Controllers\CompatController::class, 'anee'])->middleware('throttle:10,1')->name('compat.anee');
    Route::get('/app/field-helpers/compat/anee/{id}', [App\Http\Controllers\CompatController::class, 'job'])->whereNumber('id')->name('compat.anee.job');
    Route::get('/app/field-helpers/{tool}', [App\Http\Controllers\FieldHelperController::class, 'page'])->where('tool', 'weeds|pests|diseases|nutrients|varieties|compat|landprep')->name('fh.page');
    // The Variety Finder's data (2026-10-14): one crop's varieties, or every variety's names (?index=1).
    Route::get('/app/field-helpers/{tool}/data', [App\Http\Controllers\FieldHelperController::class, 'data'])->where('tool', 'varieties')->middleware('throttle:120,1')->name('fh.data');
    // NPK Plus (2026-10-07): the free fertilizer calculator, and Anee's reading of a plan.
    Route::get('/app/npk-plus', [App\Http\Controllers\NpkPlusController::class, 'page'])->name('npk.page');
    Route::get('/app/npk-plus/options', [App\Http\Controllers\NpkPlusController::class, 'options'])->name('npk.options');
    Route::get('/app/npk-plus/season', [App\Http\Controllers\NpkPlusController::class, 'season'])->middleware('throttle:30,1')->name('npk.season');
    Route::post('/app/npk-plus/product', [App\Http\Controllers\NpkPlusController::class, 'storeProduct'])->middleware('throttle:30,1')->name('npk.product');
    Route::get('/app/npk-plus/ph', [App\Http\Controllers\NpkPlusController::class, 'phProducts'])->middleware('throttle:120,1')->name('npk.ph');
    Route::post('/app/npk-plus/ph/use', [App\Http\Controllers\NpkPlusController::class, 'phUse'])->middleware('throttle:60,1')->name('npk.ph.use');
    // The shared variety sheet's records (partials/variety-pick, 2026-10-15): a lookup, no AI, no charge.
    Route::get('/app/varieties/pick', [App\Http\Controllers\VarietyPickController::class, 'list'])->middleware('throttle:60,1')->name('varietypick.list');
    Route::delete('/app/npk-plus/product/{id}', [App\Http\Controllers\NpkPlusController::class, 'destroyProduct'])->whereNumber('id')->name('npk.product.delete');
    Route::post('/app/npk-plus/save', [App\Http\Controllers\NpkPlusController::class, 'save'])->middleware('throttle:60,1')->name('npk.save');
    Route::get('/app/npk-plus/list', [App\Http\Controllers\NpkPlusController::class, 'list'])->name('npk.list');
    Route::get('/app/npk-plus/one/{id}', [App\Http\Controllers\NpkPlusController::class, 'one'])->whereNumber('id')->name('npk.one');
    Route::delete('/app/npk-plus/{id}', [App\Http\Controllers\NpkPlusController::class, 'destroy'])->whereNumber('id')->name('npk.delete');
    Route::post('/app/npk-plus/analyze', [App\Http\Controllers\NpkPlusController::class, 'analyze'])->name('npk.analyze');
    Route::get('/app/npk-plus/job/{id}', [App\Http\Controllers\NpkPlusController::class, 'jobState'])->whereNumber('id')->name('npk.job');
    // Satellite Analysis (2026-10-07): a drawn field read from Sentinel-2 and
    // Sentinel-1 through the field health service, then by Anee.
    Route::get('/app/satellite', [App\Http\Controllers\SatelliteController::class, 'page'])->name('sat.page');
    Route::get('/app/satellite/options', [App\Http\Controllers\SatelliteController::class, 'options'])->name('sat.options');
    Route::get('/app/satellite/places', [App\Http\Controllers\SatelliteController::class, 'places'])->middleware('throttle:20,1')->name('sat.places');
    Route::post('/app/satellite/generate', [App\Http\Controllers\SatelliteController::class, 'generate'])->name('sat.generate');
    Route::get('/app/satellite/job/{id}', [App\Http\Controllers\SatelliteController::class, 'jobState'])->whereNumber('id')->name('sat.job');
    Route::get('/app/satellite/list', [App\Http\Controllers\SatelliteController::class, 'list'])->name('sat.list');
    Route::get('/app/satellite/one/{id}', [App\Http\Controllers\SatelliteController::class, 'one'])->whereNumber('id')->name('sat.one');
    Route::post('/app/satellite/tiles/{id}', [App\Http\Controllers\SatelliteController::class, 'tiles'])->whereNumber('id')->middleware('throttle:30,1')->name('sat.tiles');
    Route::post('/app/satellite/meta', [App\Http\Controllers\SatelliteController::class, 'meta'])->name('sat.meta');
    Route::delete('/app/satellite/{id}', [App\Http\Controllers\SatelliteController::class, 'destroy'])->whereNumber('id')->name('sat.delete');
    Route::get('/app/crop-protocol', [App\Http\Controllers\CropProtocolController::class, 'page'])->name('proto.page');
    Route::get('/app/crop-protocol/options', [App\Http\Controllers\CropProtocolController::class, 'options'])->name('proto.options');
    Route::get('/app/crop-protocol/products', [App\Http\Controllers\CropProtocolController::class, 'products'])->middleware('throttle:120,1')->name('proto.products');
    Route::post('/app/crop-protocol/generate', [App\Http\Controllers\CropProtocolController::class, 'generate'])->name('proto.generate');
    Route::post('/app/crop-protocol/need', [App\Http\Controllers\CropProtocolController::class, 'need'])->name('proto.need');
    Route::get('/app/crop-protocol/list', [App\Http\Controllers\CropProtocolController::class, 'list'])->name('proto.list');
    Route::get('/app/crop-protocol/one/{id}', [App\Http\Controllers\CropProtocolController::class, 'one'])->whereNumber('id')->name('proto.one');
    Route::post('/app/crop-protocol/meta', [App\Http\Controllers\CropProtocolController::class, 'meta'])->name('proto.meta');
    Route::get('/app/crop-protocol/job/{id}', [App\Http\Controllers\CropProtocolController::class, 'jobState'])->whereNumber('id')->name('proto.job');
    Route::delete('/app/crop-protocol/{id}', [App\Http\Controllers\CropProtocolController::class, 'destroy'])->whereNumber('id')->name('proto.delete');
    Route::get('/app/when-to-plant/job/{id}', [App\Http\Controllers\WhenToPlantController::class, 'jobState'])->whereNumber('id')->name('wtp.job');
    // Protocol Builder — a farmer's own protocol, task by task on a day count, ported into a season when ready.
    Route::get('/app/protocol-builder', [App\Http\Controllers\ProtocolBuilderController::class, 'page'])->name('pb.page');
    Route::get('/app/protocol-builder/list', [App\Http\Controllers\ProtocolBuilderController::class, 'list'])->name('pb.list');
    Route::post('/app/protocol-builder', [App\Http\Controllers\ProtocolBuilderController::class, 'store'])->name('pb.store');
    Route::get('/app/protocol-builder/{id}', [App\Http\Controllers\ProtocolBuilderController::class, 'open'])->whereNumber('id')->name('pb.open');
    Route::post('/app/protocol-builder/{id}/save', [App\Http\Controllers\ProtocolBuilderController::class, 'save'])->whereNumber('id')->name('pb.save');
    Route::post('/app/protocol-builder/{id}/meta', [App\Http\Controllers\ProtocolBuilderController::class, 'meta'])->whereNumber('id')->name('pb.meta');
    Route::post('/app/protocol-builder/{id}/duplicate', [App\Http\Controllers\ProtocolBuilderController::class, 'duplicate'])->whereNumber('id')->name('pb.duplicate');
    Route::post('/app/protocol-builder/{id}/delete', [App\Http\Controllers\ProtocolBuilderController::class, 'destroy'])->whereNumber('id')->name('pb.delete');
    Route::post('/app/protocol-builder/{id}/analyze', [App\Http\Controllers\ProtocolBuilderController::class, 'analyze'])->whereNumber('id')->name('pb.analyze');
    Route::get('/app/protocol-builder/{id}/job', [App\Http\Controllers\ProtocolBuilderController::class, 'job'])->whereNumber('id')->name('pb.job');
    // NPK Plus in the builder (2026-10-07): the protocol's fertilizer added up (free), Anee's reading of it (paid).
    Route::get('/app/protocol-builder/{id}/npk', [App\Http\Controllers\ProtocolNpkController::class, 'summary'])->whereNumber('id')->name('pb.npk');
    Route::post('/app/protocol-builder/{id}/npk', [App\Http\Controllers\ProtocolNpkController::class, 'generate'])->whereNumber('id')->name('pb.npk.generate');
    Route::get('/app/protocol-builder/{id}/npk-list', [App\Http\Controllers\ProtocolNpkController::class, 'list'])->whereNumber('id')->name('pb.npk.list');
    Route::get('/app/protocol-builder/npk-job/{id}', [App\Http\Controllers\ProtocolNpkController::class, 'job'])->whereNumber('id')->name('pb.npk.job');
    Route::get('/app/protocol-builder/{id}/analyses', [App\Http\Controllers\ProtocolBuilderController::class, 'analyses'])->whereNumber('id')->name('pb.analyses');
    Route::get('/app/protocol-builder/{id}/analyses/{aid}', [App\Http\Controllers\ProtocolBuilderController::class, 'analysisOne'])->whereNumber(['id', 'aid'])->name('pb.analyses.one');
    // A kept review, riding into an Anee chat (?pbreview=ID).
    Route::get('/app/protocol-builder-review-preview/{aid}', [App\Http\Controllers\ProtocolBuilderController::class, 'analysisPreview'])->whereNumber('aid')->name('pb.analyses.preview');
    Route::post('/app/protocol-builder/{id}/analyses/{aid}/delete', [App\Http\Controllers\ProtocolBuilderController::class, 'analysisDestroy'])->whereNumber(['id', 'aid'])->name('pb.analyses.delete');
    Route::get('/app/protocol-builder/lots', [App\Http\Controllers\ProtocolBuilderController::class, 'lots'])->name('pb.lots');
    // The Coverage Planner on a protocol (2026-10-30): the farm's lots as its basis, nothing saved.
    Route::get('/app/protocol-builder/{id}/coverage', [App\Http\Controllers\ProtocolEffectController::class, 'options'])->whereNumber('id')->name('pb.coverage');
    Route::post('/app/protocol-builder/{id}/coverage/run', [App\Http\Controllers\ProtocolEffectController::class, 'run'])->whereNumber('id')->middleware('throttle:60,1')->name('pb.coverage.run');
    Route::post('/app/protocol-builder/{id}/coverage/save', [App\Http\Controllers\ProtocolEffectController::class, 'save'])->whereNumber('id')->middleware('throttle:30,1')->name('pb.coverage.save');
    Route::get('/app/protocol-builder/{id}/coverage/saved/{rid}', [App\Http\Controllers\ProtocolEffectController::class, 'saved'])->whereNumber('id')->whereNumber('rid')->name('pb.coverage.saved');
    Route::delete('/app/protocol-builder/{id}/coverage/saved/{rid}', [App\Http\Controllers\ProtocolEffectController::class, 'delete'])->whereNumber('id')->whereNumber('rid')->name('pb.coverage.delete');
    Route::post('/app/protocol-builder/{id}/coverage/saved/{rid}/name', [App\Http\Controllers\ProtocolEffectController::class, 'rename'])->whereNumber('id')->whereNumber('rid')->middleware('throttle:30,1')->name('pb.coverage.rename');
    Route::post('/app/protocol-builder/port', [App\Http\Controllers\ProtocolBuilderController::class, 'port'])->name('pb.port');
    // Versions of a protocol, each with its own tasks, materials, rules & notes and files.
    Route::post('/app/protocol-builder/{id}/versions', [App\Http\Controllers\ProtocolBuilderController::class, 'versionStore'])->whereNumber('id')->name('pb.versions.store');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/use', [App\Http\Controllers\ProtocolBuilderController::class, 'versionUse'])->whereNumber(['id', 'vid'])->name('pb.versions.use');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/rename', [App\Http\Controllers\ProtocolBuilderController::class, 'versionRename'])->whereNumber(['id', 'vid'])->name('pb.versions.rename');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/delete', [App\Http\Controllers\ProtocolBuilderController::class, 'versionDestroy'])->whereNumber(['id', 'vid'])->name('pb.versions.delete');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/rules', [App\Http\Controllers\ProtocolBuilderController::class, 'rules'])->whereNumber(['id', 'vid'])->name('pb.rules');
    // Rules & notes as entries, written or a file (2026-10-24).
    Route::post('/app/protocol-builder/{id}/versions/{vid}/notes', [App\Http\Controllers\ProtocolBuilderController::class, 'notes'])->whereNumber(['id', 'vid'])->name('pb.notes');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/files', [App\Http\Controllers\ProtocolBuilderController::class, 'fileStore'])->whereNumber(['id', 'vid'])->name('pb.files.store');
    Route::post('/app/protocol-builder/{id}/versions/{vid}/files/{fid}/delete', [App\Http\Controllers\ProtocolBuilderController::class, 'fileDestroy'])->whereNumber(['id', 'vid'])->where('fid', '[A-Za-z0-9_-]+')->name('pb.files.delete');
    Route::get('/app/weather', [App\Http\Controllers\WeatherController::class, 'forecast'])->name('app.weather');
    Route::get('/app/sm-weather', [App\Http\Controllers\WeatherController::class, 'scheduleForecast'])->name('sm.weather');
    // Weather as a schedule module: the 6-day view plus an hourly tab.
    Route::get('/app/sm-weather-page', [App\Http\Controllers\WeatherController::class, 'page'])->name('sm.weather.page');
    // What the forecast said for one day, kept for reports and the AI.
    Route::get('/app/sm-weather-saved', [App\Http\Controllers\WeatherController::class, 'savedDay'])->name('sm.weather.saved');

    // --- Cropping schedules (list / create / hub / settings) ---
    Route::get('/app/sm', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'index'])->name('sm.index');
    Route::get('/app/sm-create', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'create'])->name('sm.create');
    Route::post('/app/sm-store', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'store'])->name('sm.store');
    Route::post('/app/sm-store-wizard', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'storeWizard'])->name('sm.store.wizard');
    Route::get('/app/sm-hub', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'hub'])->name('sm.hub');
    Route::put('/app/sm-update', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'update'])->name('sm.update');
    Route::delete('/app/sm-delete', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'destroy'])->name('sm.destroy');
    Route::post('/app/sm-duplicate', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'duplicate'])->name('sm.duplicate');

    // --- Module pages (each takes ?id={scheduleId}) ---
    Route::post('/app/sm-digest-test', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'sendTestDigest'])->name('sm.digest.test');
    Route::get('/app/sm-settings', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'settingsPage'])->name('sm.settings');
    Route::get('/app/sm-settings-logs', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'settingsLogs'])->name('sm.settings.logs');
    // The persisted way back: each module's undo/redo stacks, per user.
    Route::get('/app/sm-undo', [App\Http\Controllers\Manager\UndoJournalController::class, 'get'])->name('sm.undo.get');
    Route::post('/app/sm-undo', [App\Http\Controllers\Manager\UndoJournalController::class, 'put'])->name('sm.undo.put');
    Route::post('/app/sm-day-type', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'setDayType'])->name('sm.day-type');
    Route::get('/app/sm-lots', [App\Http\Controllers\Manager\LotController::class, 'page'])->name('sm.lots');
    Route::get('/app/sm-workers', [App\Http\Controllers\Manager\WorkerController::class, 'page'])->name('sm.workers');
    // The Bale Record (salary advance), 2026-12-24: the owner's own season module.
    Route::get('/app/sm-bale', [App\Http\Controllers\Manager\BaleController::class, 'page'])->name('sm.bale');
    Route::get('/app/sm-inventory', [App\Http\Controllers\Manager\InventoryController::class, 'page'])->name('sm.inventory');
    Route::get('/app/sm-documentation', [App\Http\Controllers\Manager\DocumentationController::class, 'page'])->name('sm.documentation');
    Route::get('/app/sm-activities', [App\Http\Controllers\Manager\ActivityController::class, 'page'])->name('sm.activities');
    Route::get('/app/sm-ai', [App\Http\Controllers\AiController::class, 'schedulePage'])->name('sm.ai');

    // Schedule notebook
    Route::get('/app/sm-notes', [App\Http\Controllers\Manager\NoteController::class, 'page'])->name('sm.notes');
    Route::post('/app/sm-notes-store', [App\Http\Controllers\Manager\NoteController::class, 'store'])->name('sm.notes.store');
    Route::put('/app/sm-notes-update', [App\Http\Controllers\Manager\NoteController::class, 'update'])->name('sm.notes.update');
    Route::delete('/app/sm-notes-delete', [App\Http\Controllers\Manager\NoteController::class, 'destroy'])->name('sm.notes.destroy');
    Route::post('/app/sm-notes-image-upload', [App\Http\Controllers\Manager\NoteController::class, 'uploadImage'])->name('sm.notes.image-upload');
    Route::post('/app/sm-notes-video-upload', [App\Http\Controllers\Manager\NoteController::class, 'uploadVideo'])->name('sm.notes.video-upload');
    Route::post('/app/sm-notes-audio-upload', [App\Http\Controllers\Manager\NoteController::class, 'uploadAudio'])->name('sm.notes.audio-upload');

    // Quick Share — email today's / tomorrow's plan to workers with an email.
    Route::post('/app/sm-quick-share-email', [App\Http\Controllers\Manager\ScheduleShareController::class, 'emailWorkers'])->name('sm.quick-share.email');

    // Quick Capture — save a captured photo group as notes on a schedule.
    Route::post('/app/quick-capture-notes', [App\Http\Controllers\Manager\QuickCaptureController::class, 'storeNotes'])->name('quick-capture.notes');
    Route::post('/app/quick-record-clip', [App\Http\Controllers\Manager\QuickCaptureController::class, 'storeClip'])->name('quick-record.clip');
    Route::post('/app/quick-voice-clip', [App\Http\Controllers\Manager\QuickCaptureController::class, 'storeVoice'])->name('quick-voice.clip');
    Route::get('/app/quick-capture-albums', [App\Http\Controllers\Manager\QuickCaptureController::class, 'albums'])->name('quick-capture.albums');
    Route::post('/app/quick-capture-gallery', [App\Http\Controllers\Manager\QuickCaptureController::class, 'storeGallery'])->name('quick-capture.gallery');

    // --- Default groupings ---
    Route::post('/app/sm-default-groupings-save', [App\Http\Controllers\Manager\DefaultGroupingController::class, 'save'])->name('sm.default-groupings.save');

    // --- Lots ---
    Route::post('/app/sm-lots-store', [App\Http\Controllers\Manager\LotController::class, 'store'])->name('sm.lots.store');
    // The farm's lots (Global Lots) not in a season yet, and putting them in (2026-10-30).
    Route::get('/app/sm-lots-farm', [App\Http\Controllers\Manager\LotController::class, 'farmChoices'])->name('sm.lots.farm');
    Route::post('/app/sm-lots-from-farm', [App\Http\Controllers\Manager\LotController::class, 'fromFarm'])->middleware('throttle:30,1')->name('sm.lots.fromFarm');
    Route::post('/app/sm-lots-to-farm', [App\Http\Controllers\Manager\LotController::class, 'toFarm'])->middleware('throttle:30,1')->name('sm.lots.toFarm');
    Route::put('/app/sm-lots-update', [App\Http\Controllers\Manager\LotController::class, 'update'])->name('sm.lots.update');
    Route::delete('/app/sm-lots-delete', [App\Http\Controllers\Manager\LotController::class, 'destroy'])->name('sm.lots.destroy');
    // Where a lot is. Posted by the map the moment a pin goes down.
    Route::post('/app/sm-lots-pin', [App\Http\Controllers\Manager\LotController::class, 'pin'])->name('sm.lots.pin');
    // The farmer's delay counter on a lot: days the crop is behind the calendar (null clears it).
    Route::post('/app/sm-lots-delay', [App\Http\Controllers\Manager\LotController::class, 'delay'])->name('sm.lots.delay');
    // Mark a lot harvested from the board's Harvest sheet, with its harvest record filed in Observations; and take it back.
    Route::post('/app/sm-lots-harvest', [App\Http\Controllers\Manager\LotController::class, 'harvest'])->name('sm.lots.harvest');
    Route::post('/app/sm-lots-harvest-undo', [App\Http\Controllers\Manager\LotController::class, 'unharvest'])->name('sm.lots.harvest.undo');
    Route::post('/app/sm-lots-map-link', [App\Http\Controllers\Manager\LotController::class, 'linkMap'])->name('sm.lots.map.link');
    Route::post('/app/sm-lots-map-detach', [App\Http\Controllers\Manager\LotController::class, 'detachMap'])->name('sm.lots.map.detach');
    // Attach a map: the maps a lot may wear (the season's, and your own).
    Route::get('/app/sm-lots-map-choices', [App\Http\Controllers\Manager\LotController::class, 'mapChoices'])->name('sm.lots.map.choices');
    // One lot's own map — its own page, not the Maps module wearing a label.
    Route::get('/app/sm-lot-map', [App\Http\Controllers\Manager\LotController::class, 'map'])->name('sm.lots.map');

    // --- Workers ---
    Route::post('/app/sm-workers-store', [App\Http\Controllers\Manager\WorkerController::class, 'store'])->name('sm.workers.store');
    Route::put('/app/sm-workers-update', [App\Http\Controllers\Manager\WorkerController::class, 'update'])->name('sm.workers.update');
    Route::delete('/app/sm-workers-delete', [App\Http\Controllers\Manager\WorkerController::class, 'destroy'])->name('sm.workers.destroy');
    Route::get('/app/sm-workers-rules', [App\Http\Controllers\Manager\WorkerController::class, 'rules'])->name('sm.workers.rules');
    Route::post('/app/sm-workers-rules-save', [App\Http\Controllers\Manager\WorkerController::class, 'saveRules'])->name('sm.workers.rules.save');
    // --- The Bale Record: advances, payments back, and what each worker still owes ---
    Route::get('/app/sm-bale-list', [App\Http\Controllers\Manager\BaleController::class, 'list'])->name('sm.bale.list');
    Route::get('/app/sm-bale-owed', [App\Http\Controllers\Manager\BaleController::class, 'owed'])->name('sm.bale.owed');
    Route::post('/app/sm-bale-store', [App\Http\Controllers\Manager\BaleController::class, 'store'])->name('sm.bale.store');
    Route::post('/app/sm-bale-update', [App\Http\Controllers\Manager\BaleController::class, 'update'])->name('sm.bale.update');
    Route::delete('/app/sm-bale-delete', [App\Http\Controllers\Manager\BaleController::class, 'destroy'])->name('sm.bale.destroy');
    Route::post('/app/sm-bale-photo', [App\Http\Controllers\Manager\BaleController::class, 'photo'])->name('sm.bale.photo');
    // --- Inventory: the shelf, and every change to it ---
    Route::get('/app/sm-inventory-list', [App\Http\Controllers\Manager\InventoryController::class, 'listAll'])->name('sm.inventory.list');
    Route::post('/app/sm-inventory-store', [App\Http\Controllers\Manager\InventoryController::class, 'store'])->name('sm.inventory.store');
    Route::put('/app/sm-inventory-update', [App\Http\Controllers\Manager\InventoryController::class, 'update'])->name('sm.inventory.update');
    Route::delete('/app/sm-inventory-delete', [App\Http\Controllers\Manager\InventoryController::class, 'destroy'])->name('sm.inventory.destroy');
    Route::post('/app/sm-inventory-move', [App\Http\Controllers\Manager\InventoryController::class, 'moveStock'])->name('sm.inventory.move');
    Route::post('/app/sm-inventory-restart', [App\Http\Controllers\Manager\InventoryController::class, 'restart'])->name('sm.inventory.restart');
    Route::delete('/app/sm-inventory-move-delete', [App\Http\Controllers\Manager\InventoryController::class, 'deleteMove'])->name('sm.inventory.move.delete');
    Route::post('/app/sm-inventory-move-update', [App\Http\Controllers\Manager\InventoryController::class, 'updateMove'])->name('sm.inventory.move.update');
    Route::post('/app/sm-inventory-move-many', [App\Http\Controllers\Manager\InventoryController::class, 'moveMany'])->name('sm.inventory.move.many');
    // The Pricing tab: price one batch after the fact.
    Route::post('/app/sm-inventory-batch-price', [App\Http\Controllers\Manager\InventoryController::class, 'priceBatch'])->name('sm.inventory.batch.price');

    // The Add Worker sheet's "has an account" tab: is there an anee.io login behind this email?
    Route::get('/app/sm-workers-account', [App\Http\Controllers\Manager\WorkerController::class, 'account'])->name('sm.workers.account');
    Route::post('/app/sm-workers-access-grant', [App\Http\Controllers\Manager\WorkerAccessController::class, 'grant'])->name('sm.workers.access.grant');
    Route::post('/app/sm-workers-access-password', [App\Http\Controllers\Manager\WorkerAccessController::class, 'setPassword'])->name('sm.workers.access.password');
    Route::post('/app/sm-workers-access-rights', [App\Http\Controllers\Manager\WorkerAccessController::class, 'updateRights'])->name('sm.workers.access.rights');
    // For a worker who already has a login: the reset link, sent by the boss.
    Route::post('/app/sm-workers-access-password-link', [App\Http\Controllers\Manager\WorkerAccessController::class, 'sendPasswordLink'])->name('sm.workers.access.password-link');
    Route::delete('/app/sm-workers-access-revoke', [App\Http\Controllers\Manager\WorkerAccessController::class, 'revoke'])->name('sm.workers.access.revoke');
    // Access by cropping schedule, or for all of them (2026-10-22): a login's access settings.
    Route::post('/app/sm-workers-access-scope', [App\Http\Controllers\Manager\WorkerAccessController::class, 'accessStore'])->name('sm.workers.access.scope.store');
    Route::post('/app/sm-workers-access-scope-save', [App\Http\Controllers\Manager\WorkerAccessController::class, 'accessUpdate'])->name('sm.workers.access.scope.update');
    Route::delete('/app/sm-workers-access-scope', [App\Http\Controllers\Manager\WorkerAccessController::class, 'accessDestroy'])->name('sm.workers.access.scope.destroy');

    // --- Schedule team group chat ---
    Route::get('/app/sm-chat', [App\Http\Controllers\Manager\ScheduleChatController::class, 'messages'])->name('sm.chat');
    Route::get('/app/sm-chat-members', [App\Http\Controllers\Manager\ScheduleChatController::class, 'members'])->name('sm.chat.members');
    Route::post('/app/sm-chat-send', [App\Http\Controllers\Manager\ScheduleChatController::class, 'send'])->name('sm.chat.send');
    // Who has seen what: posted when the thread is actually on screen.
    Route::post('/app/sm-chat-seen', [App\Http\Controllers\Manager\ScheduleChatController::class, 'seen'])->name('sm.chat.seen');
    // A keystroke's heartbeat: a 4s cache flag the poll reads back as "…is typing".
    Route::post('/app/sm-chat-typing', [App\Http\Controllers\Manager\ScheduleChatController::class, 'typing'])->name('sm.chat.typing');

    // --- Schedule team collaborative whiteboard ---
    Route::get('/app/sm-board', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'events'])->name('sm.board');
    Route::post('/app/sm-board-push', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'push'])->name('sm.board.push');
    Route::get('/app/sm-board-pages', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'pages'])->name('sm.board.pages');
    Route::post('/app/sm-board-page', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'createPage'])->name('sm.board.page-create');
    Route::post('/app/sm-board-save-notes', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'saveToNotes'])->name('sm.board.save-notes');
    Route::post('/app/sm-board-undo', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'undo'])->name('sm.board.undo');

    // The Collab Room's shared photo: one picture, the whole team's pens.
    Route::get('/app/sm-photo', [App\Http\Controllers\Manager\SchedulePhotoController::class, 'state'])->name('sm.photo');
    Route::post('/app/sm-photo-set', [App\Http\Controllers\Manager\SchedulePhotoController::class, 'setPhoto'])->name('sm.photo.set');
    Route::post('/app/sm-photo-push', [App\Http\Controllers\Manager\SchedulePhotoController::class, 'push'])->name('sm.photo.push');
    Route::post('/app/sm-photo-undo', [App\Http\Controllers\Manager\SchedulePhotoController::class, 'undo'])->name('sm.photo.undo');
    Route::post('/app/sm-photo-save', [App\Http\Controllers\Manager\SchedulePhotoController::class, 'save'])->name('sm.photo.save');
    // --- Collab Room map (persistent shapes + ephemeral live positions) ---
    Route::get('/app/sm-map', [App\Http\Controllers\Manager\ScheduleMapController::class, 'objects'])->name('sm.map');
    Route::post('/app/sm-map-push', [App\Http\Controllers\Manager\ScheduleMapController::class, 'push'])->name('sm.map.push');
    Route::delete('/app/sm-map-remove', [App\Http\Controllers\Manager\ScheduleMapController::class, 'remove'])->name('sm.map.remove');
    Route::post('/app/sm-map-update', [App\Http\Controllers\Manager\ScheduleMapController::class, 'update'])->name('sm.map.update');
    Route::post('/app/sm-map-clear', [App\Http\Controllers\Manager\ScheduleMapController::class, 'clear'])->name('sm.map.clear');
    Route::post('/app/sm-map-loc', [App\Http\Controllers\Manager\ScheduleMapController::class, 'location'])->name('sm.map.loc');
    Route::post('/app/sm-map-trace', [App\Http\Controllers\Manager\ScheduleMapController::class, 'trace'])->name('sm.map.trace');
    Route::get('/app/sm-map-saves', [App\Http\Controllers\Manager\ScheduleMapController::class, 'saves'])->name('sm.map.saves');
    Route::get('/app/sm-map-thumb', [App\Http\Controllers\Manager\ScheduleMapController::class, 'thumb'])->name('sm.map.thumb');
    Route::get('/app/sm-map-places', [App\Http\Controllers\Manager\ScheduleMapController::class, 'places'])->middleware('throttle:20,1')->name('sm.map.places');
    Route::get('/app/sm-map-basemap', [App\Http\Controllers\Manager\ScheduleMapController::class, 'basemap'])->name('sm.map.basemap');
    // The map as its own module in the schedule hub (the Collab Room embeds
    // the same partial as a tab).
    // "How to use" — one page per module per device, written in the mother app.
    Route::get('/app/help/{module}', [App\Http\Controllers\HelpController::class, 'show'])->name('help.show');
    Route::get('/app/anee-guide', [App\Http\Controllers\HelpController::class, 'aneeGuide'])->name('anee.guide');
    // Gallery: albums a grower makes and names, and the pictures in them.
    Route::get('/app/sm-activity-advanced', [App\Http\Controllers\Manager\ActivityController::class, 'advanced'])->name('sm.activity.advanced');
    // What this season already has, for any composer asking for an attachment.
    // Read-only, so it rides the same GET gate every other listing does.
    Route::get('/app/sm-media-picker', [App\Http\Controllers\Manager\MediaPickerController::class, 'index'])->name('sm.media-picker');
    Route::post('/app/sm-media-poster', [App\Http\Controllers\Manager\MediaPickerController::class, 'poster'])->name('sm.media-picker.poster');
    Route::post('/app/sm-media-poster-save', [App\Http\Controllers\Manager\MediaPickerController::class, 'posterSave'])->name('sm.media-picker.poster-save');

    Route::get('/app/sm-gallery', [App\Http\Controllers\Manager\GalleryController::class, 'page'])->name('sm.gallery');
    Route::post('/app/sm-gallery-album', [App\Http\Controllers\Manager\GalleryController::class, 'albumSave'])->name('sm.gallery.album.save');
    Route::delete('/app/sm-gallery-album', [App\Http\Controllers\Manager\GalleryController::class, 'albumDestroy'])->name('sm.gallery.album.destroy');
    Route::post('/app/sm-gallery-images', [App\Http\Controllers\Manager\GalleryController::class, 'imageStore'])->name('sm.gallery.image.store');
    Route::post('/app/sm-gallery-move', [App\Http\Controllers\Manager\GalleryController::class, 'imageMove'])->name('sm.gallery.image.move');
    // Renaming is a write like moving: same gate, one field of its own.
    Route::post('/app/sm-gallery-rename', [App\Http\Controllers\Manager\GalleryController::class, 'imageRename'])->name('sm.gallery.image.rename');
    Route::delete('/app/sm-gallery-images', [App\Http\Controllers\Manager\GalleryController::class, 'imageDestroy'])->name('sm.gallery.image.destroy');
    // Growth Stages: what each lot's crop is doing, read off its own day count.
    Route::get('/app/sm-growth', [App\Http\Controllers\Manager\GrowthStageController::class, 'page'])->name('sm.growth');
    // One lot's card, re-read: swapped in place once Anee's reading lands.
    Route::get('/app/sm-growth/card', [App\Http\Controllers\Manager\GrowthStageController::class, 'card'])->name('sm.growth.card');
    // Realign by Anee: where the crop in a lot actually is, read from its history (paid plans).
    Route::get('/app/sm-growth-realign-quote', [App\Http\Controllers\Manager\GrowthRealignController::class, 'quote'])->name('sm.growth.realign.quote');
    Route::post('/app/sm-growth-realign', [App\Http\Controllers\Manager\GrowthRealignController::class, 'generate'])->name('sm.growth.realign');
    Route::get('/app/sm-growth-realign-job/{id}', [App\Http\Controllers\Manager\GrowthRealignController::class, 'job'])->whereNumber('id')->name('sm.growth.realign.job');
    // NPK Plus on the board (2026-10-07): the season's fertilizer per lot, free; Anee's reading per lot, paid.
    Route::get('/app/sm-npk-plan', [App\Http\Controllers\Manager\NpkSeasonController::class, 'summary'])->name('sm.npk');
    Route::post('/app/sm-npk-plan', [App\Http\Controllers\Manager\NpkSeasonController::class, 'generate'])->name('sm.npk.generate');
    Route::get('/app/sm-npk-plan-job/{id}', [App\Http\Controllers\Manager\NpkSeasonController::class, 'job'])->whereNumber('id')->name('sm.npk.job');
    Route::get('/app/sm-npk-plan-list', [App\Http\Controllers\Manager\NpkSeasonController::class, 'list'])->name('sm.npk.list');
    // The Range Effect calendar on the board (2026-10-29): how long every product keeps working, against what each stage needs.
    Route::get('/app/sm-range-effect', [App\Http\Controllers\Manager\RangeEffectController::class, 'options'])->name('sm.effect');
    Route::post('/app/sm-range-effect/run', [App\Http\Controllers\Manager\RangeEffectController::class, 'run'])->middleware('throttle:60,1')->name('sm.effect.run');
    Route::get('/app/sm-range-effect/products', [App\Http\Controllers\Manager\RangeEffectController::class, 'products'])->name('sm.effect.products');
    Route::post('/app/sm-range-effect/save', [App\Http\Controllers\Manager\RangeEffectController::class, 'save'])->middleware('throttle:30,1')->name('sm.effect.save');
    Route::get('/app/sm-range-effect/saved/{id}', [App\Http\Controllers\Manager\RangeEffectController::class, 'saved'])->whereNumber('id')->name('sm.effect.saved');
    Route::delete('/app/sm-range-effect/saved/{id}', [App\Http\Controllers\Manager\RangeEffectController::class, 'delete'])->whereNumber('id')->name('sm.effect.delete');
    Route::post('/app/sm-range-effect/saved/{id}/name', [App\Http\Controllers\Manager\RangeEffectController::class, 'rename'])->whereNumber('id')->middleware('throttle:30,1')->name('sm.effect.rename');
    Route::post('/app/sm-range-effect/copy-answers', [App\Http\Controllers\Manager\RangeEffectController::class, 'copyAnswers'])->middleware('throttle:20,1')->name('sm.effect.copyAnswers');
    Route::post('/app/sm-range-effect/apply-check', [App\Http\Controllers\Manager\RangeEffectController::class, 'applyCheck'])->middleware('throttle:40,1')->name('sm.effect.applyCheck');
    Route::post('/app/sm-range-effect/apply', [App\Http\Controllers\Manager\RangeEffectController::class, 'apply'])->middleware('throttle:20,1')->name('sm.effect.apply');
    Route::post('/app/sm-range-effect/lookup', [App\Http\Controllers\Manager\RangeEffectController::class, 'lookup'])->middleware('throttle:10,1')->name('sm.effect.lookup');
    Route::get('/app/sm-range-effect/lookup/{id}', [App\Http\Controllers\Manager\RangeEffectController::class, 'job'])->whereNumber('id')->name('sm.effect.job');
    // Media Box: every picture and video this schedule has, in one place.
    Route::get('/app/sm-media', [App\Http\Controllers\Manager\MediaBoxController::class, 'page'])->name('sm.media');
    // The season modules' old addresses land on the global pages.
    Route::get('/app/sm-draw', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'legacyPage'])->name('sm.draw');
    Route::get('/app/sm-draw-one', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'one'])->name('sm.draw.one');
    // A drawing's tile picture, redrawn from its strokes when its file is gone.
    Route::get('/app/sm-draw-thumb', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'thumb'])->name('sm.draw.thumb');
    Route::post('/app/sm-draw-save', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'save'])->name('sm.draw.save');
    Route::delete('/app/sm-draw-delete', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'remove'])->name('sm.draw.destroy');
    Route::get('/app/sm-maps', [App\Http\Controllers\Manager\ScheduleMapController::class, 'legacyPage'])->name('sm.maps');
    Route::post('/app/sm-map-delete', [App\Http\Controllers\Manager\ScheduleMapController::class, 'deleteSave'])->name('sm.map.delete');
    Route::post('/app/sm-map-save', [App\Http\Controllers\Manager\ScheduleMapController::class, 'saveMap'])->name('sm.map.save');
    Route::post('/app/sm-map-save-meta', [App\Http\Controllers\Manager\ScheduleMapController::class, 'saveMeta'])->name('sm.map.save.meta');
    Route::post('/app/sm-map-load', [App\Http\Controllers\Manager\ScheduleMapController::class, 'loadSave'])->name('sm.map.load');
    // A map or drawing of your own, added to a cropping schedule (2026-11-05).
    Route::get('/app/sm-map-seasons', [App\Http\Controllers\Manager\ScheduleMapController::class, 'seasons'])->name('sm.map.seasons');
    Route::post('/app/sm-map-season-add', [App\Http\Controllers\Manager\ScheduleMapController::class, 'addToSeason'])->name('sm.map.season.add');
    Route::get('/app/sm-draw-seasons', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'seasons'])->name('sm.draw.seasons');
    Route::post('/app/sm-draw-season-add', [App\Http\Controllers\Manager\ScheduleDrawController::class, 'addToSeason'])->name('sm.draw.season.add');
    // Drawing sessions: a fresh page 1 per session, past drawings kept as drafts.
    Route::post('/app/sm-board-open', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'open'])->name('sm.board.open');
    Route::post('/app/sm-board-heartbeat', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'heartbeat'])->name('sm.board.heartbeat');
    Route::get('/app/sm-board-drafts', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'drafts'])->name('sm.board.drafts');
    Route::post('/app/sm-board-draft-open', [App\Http\Controllers\Manager\ScheduleBoardController::class, 'openDraft'])->name('sm.board.draft-open');

    // --- Collab Room (shared team workspace: chat + drawing + activities + AI) ---
    Route::get('/app/sm-collab', [App\Http\Controllers\Manager\CollabRoomController::class, 'page'])->name('sm.collab');
    Route::post('/app/sm-collab-recording', [App\Http\Controllers\Manager\CollabRoomController::class, 'storeRecording'])->name('sm.collab.recording');
    Route::get('/app/sm-ai-group', [App\Http\Controllers\Manager\ScheduleAiController::class, 'messages'])->name('sm.ai.group.messages');
    Route::post('/app/sm-ai-group-ask', [App\Http\Controllers\Manager\ScheduleAiController::class, 'ask'])->name('sm.ai.group.ask');
    Route::get('/app/sm-ai-group-sessions', [App\Http\Controllers\Manager\ScheduleAiController::class, 'sessions'])->name('sm.ai.group.sessions');
    Route::post('/app/sm-ai-group-session', [App\Http\Controllers\Manager\ScheduleAiController::class, 'createSession'])->name('sm.ai.group.session-create');
    Route::post('/app/sm-ai-group-session-note', [App\Http\Controllers\Manager\ScheduleAiController::class, 'saveSessionNote'])->name('sm.ai.group.session-note');

    // --- Collab Room calls (LiveKit media + Pusher ring signalling) ---
    Route::post('/app/sm-call-token', [App\Http\Controllers\Manager\ScheduleCallController::class, 'token'])->name('sm.call.token');
    Route::post('/app/sm-call-ring', [App\Http\Controllers\Manager\ScheduleCallController::class, 'ring'])->name('sm.call.ring');
    Route::post('/app/sm-call-end', [App\Http\Controllers\Manager\ScheduleCallController::class, 'end'])->name('sm.call.end');
    Route::post('/app/sm-call-mute', [App\Http\Controllers\Manager\ScheduleCallController::class, 'mute'])->name('sm.call.mute');

    // --- Protocol ---
    Route::post('/app/sm-protocol-save', [App\Http\Controllers\Manager\ProtocolController::class, 'save'])->name('sm.protocol.save');
    Route::get('/app/sm-protocol-download', [App\Http\Controllers\Manager\ProtocolController::class, 'download'])->name('sm.protocol.download');


    // --- Attachments ---
    Route::post('/app/sm-attachments-store', [App\Http\Controllers\Manager\AttachmentController::class, 'store'])->name('sm.attachments.store');
    Route::put('/app/sm-attachments-update', [App\Http\Controllers\Manager\AttachmentController::class, 'update'])->name('sm.attachments.update');
    Route::delete('/app/sm-attachments-delete', [App\Http\Controllers\Manager\AttachmentController::class, 'destroy'])->name('sm.attachments.destroy');

    // --- Critical rules ---
    Route::post('/app/sm-critical-rules-store', [App\Http\Controllers\Manager\CriticalRuleController::class, 'store'])->name('sm.critical-rules.store');
    Route::put('/app/sm-critical-rules-update', [App\Http\Controllers\Manager\CriticalRuleController::class, 'update'])->name('sm.critical-rules.update');
    Route::delete('/app/sm-critical-rules-delete', [App\Http\Controllers\Manager\CriticalRuleController::class, 'destroy'])->name('sm.critical-rules.destroy');
    Route::post('/app/sm-critical-rules-reorder', [App\Http\Controllers\Manager\CriticalRuleController::class, 'reorder'])->name('sm.critical-rules.reorder');

    // --- Documentation entries (unified: introduction / critical rule / custom tag) ---
    Route::post('/app/sm-doc-entries-store', [App\Http\Controllers\Manager\DocEntryController::class, 'store'])->name('sm.doc-entries.store');
    Route::post('/app/sm-doc-entries-update', [App\Http\Controllers\Manager\DocEntryController::class, 'update'])->name('sm.doc-entries.update');
    Route::delete('/app/sm-doc-entries-delete', [App\Http\Controllers\Manager\DocEntryController::class, 'destroy'])->name('sm.doc-entries.destroy');
    Route::post('/app/sm-doc-tags-store', [App\Http\Controllers\Manager\DocEntryController::class, 'storeTag'])->name('sm.doc-tags.store');

    // --- Activities (main module) ---
    Route::post('/app/sm-activities-store', [App\Http\Controllers\Manager\ActivityController::class, 'store'])->name('sm.activities.store');
    Route::get('/app/sm-activities-show', [App\Http\Controllers\Manager\ActivityController::class, 'show'])->name('sm.activities.show');
    Route::put('/app/sm-activities-update', [App\Http\Controllers\Manager\ActivityController::class, 'update'])->name('sm.activities.update');
    Route::delete('/app/sm-activities-delete', [App\Http\Controllers\Manager\ActivityController::class, 'destroy'])->name('sm.activities.destroy');
    Route::post('/app/sm-activities-image-upload', [App\Http\Controllers\Manager\ActivityController::class, 'uploadImage'])->name('sm.activities.image-upload');
    Route::post('/app/sm-activities-toggle-hidden', [App\Http\Controllers\Manager\ActivityController::class, 'toggleHidden'])->name('sm.activities.toggle-hidden');
    Route::post('/app/sm-activities-marker', [App\Http\Controllers\Manager\ActivityController::class, 'setMarker'])->name('sm.activities.marker');
    Route::post('/app/sm-activities-toggle-done', [App\Http\Controllers\Manager\ActivityController::class, 'toggleDone'])->name('sm.activities.toggle-done');
    Route::post('/app/sm-activities-append-note', [App\Http\Controllers\Manager\ActivityController::class, 'appendNote'])->name('sm.activities.append-note');

    /* Sending a day, or one job, to the people who have to do it. The morning
       digest goes out on its own; this is an owner standing on the board
       deciding that these people had better know about Thursday now. */
    Route::get('/app/sm-email-audience', [App\Http\Controllers\Manager\ScheduleEmailController::class, 'audience'])->name('sm.email.audience');
    Route::post('/app/sm-email-day', [App\Http\Controllers\Manager\ScheduleEmailController::class, 'sendDay'])->name('sm.email.day');
    Route::post('/app/sm-email-activity', [App\Http\Controllers\Manager\ScheduleEmailController::class, 'sendActivity'])->name('sm.email.activity');
    Route::post('/app/sm-activities-duplicate', [App\Http\Controllers\Manager\ActivityController::class, 'duplicate'])->name('sm.activities.duplicate');
    Route::post('/app/sm-activities-set-date', [App\Http\Controllers\Manager\ActivityController::class, 'setDate'])->name('sm.activities.set-date');
    Route::post('/app/sm-activities-reorder', [App\Http\Controllers\Manager\ActivityController::class, 'reorder'])->name('sm.activities.reorder');
    Route::get('/app/sm-activities-export', [App\Http\Controllers\Manager\DocumentController::class, 'export'])->name('sm.activities.export');
    Route::post('/app/sm-activities-restore', [App\Http\Controllers\Manager\ActivityController::class, 'restore'])->name('sm.activities.restore');
    Route::post('/app/sm-activities-to-draft', [App\Http\Controllers\Manager\ActivityController::class, 'toDraft'])->name('sm.activities.to-draft');
    Route::post('/app/sm-activities-from-draft', [App\Http\Controllers\Manager\ActivityController::class, 'fromDraft'])->name('sm.activities.from-draft');
    Route::get('/app/sm-activities-drafts', [App\Http\Controllers\Manager\ActivityController::class, 'listDrafts'])->name('sm.activities.drafts');
    Route::get('/app/sm-activities-readiness', [App\Http\Controllers\Manager\ActivityController::class, 'readiness'])->name('sm.activities.readiness');

    // --- Agricultural AI Technician + AI Credits ---
    Route::get('/app/ai', [App\Http\Controllers\AiController::class, 'index'])->name('ai.index');
    // What workers asked Anee from their worker accounts, for the owner to read. Named ai.* so a worker is refused.
    Route::get('/app/ai/worker-chats', [App\Http\Controllers\WorkerChatController::class, 'index'])->name('ai.worker-chats');
    Route::get('/app/ai/worker-chats/{id}', [App\Http\Controllers\WorkerChatController::class, 'show'])->whereNumber('id')->name('ai.worker-chats.show');
    Route::post('/app/ai-ask', [App\Http\Controllers\AiController::class, 'ask'])->name('ai.ask');
    // Where a question stands: the page polls this until the answer lands.
    Route::get('/app/ai-ask-job/{id}', [App\Http\Controllers\AiController::class, 'askJob'])->whereNumber('id')->name('ai.ask.job');
    // What attaching a plan to a question would cost, asked before it is spent.
    Route::get('/app/ai-plan-preview', [App\Http\Controllers\AiController::class, 'planPreview'])->name('ai.plan.preview');
    Route::post('/app/ai-photo', [App\Http\Controllers\AiController::class, 'uploadImage'])->name('ai.photo');
    // "Ask the AI about this" from a picture the app is already showing.
    Route::post('/app/ai-photo-existing', [App\Http\Controllers\AiController::class, 'attachExisting'])->name('ai.photo.existing');
    Route::post('/app/ai-conversation-new', [App\Http\Controllers\AiController::class, 'newConversation'])->name('ai.conversation.new');
    // The floating chat's doors: list old chats, replay one, file one away.
    Route::get('/app/ai-conversations', [App\Http\Controllers\AiController::class, 'conversations'])->name('ai.conversations');
    Route::get('/app/ai-transcript', [App\Http\Controllers\AiController::class, 'transcript'])->name('ai.transcript');
    Route::post('/app/ai-conversation-note', [App\Http\Controllers\AiController::class, 'saveToNote'])->name('ai.conversation.note');
    // The same chat, kept where a chat that belongs to no season belongs.
    Route::post('/app/ai-conversation-global-note', [App\Http\Controllers\AiController::class, 'saveToGlobalNote'])->name('ai.conversation.global-note');
    // What the "attach to a task" sheet asks: which seasons, and what is on
    // a day of one.
    Route::get('/app/ai-attach-options', [App\Http\Controllers\AiController::class, 'attachOptions'])->name('ai.attach.options');
    // The technician, opened from the homepage: no season to attach, and the
    // notebook it keeps is the global one.
    Route::get('/app/ai-home', [App\Http\Controllers\AiController::class, 'home'])->name('ai.home');
    Route::delete('/app/ai-conversation-delete', [App\Http\Controllers\AiController::class, 'deleteConversation'])->name('ai.conversation.delete');
    Route::post('/app/ai-conversation-rename', [App\Http\Controllers\AiController::class, 'renameConversation'])->name('ai.conversation.rename');
    Route::post('/app/ai-conversation-link', [App\Http\Controllers\AiController::class, 'linkConversation'])->name('ai.conversation.link');
    Route::get('/app/ai-credits', [App\Http\Controllers\AiCreditController::class, 'index'])->name('ai.credits');
    Route::get('/app/ai-credits/{packKey}', [App\Http\Controllers\AiCreditController::class, 'payment'])->name('ai.credits.payment');
    Route::post('/app/ai-credits/{packKey}', [App\Http\Controllers\AiCreditController::class, 'submit'])->name('ai.credits.submit');

    // --- Community: the wall, and the plans members publish from it ---
    Route::get('/app/community', [App\Http\Controllers\CommunityController::class, 'feed'])->name('community.index');
    Route::get('/app/community/co-farmers', [App\Http\Controllers\CommunityConnectController::class, 'cofarmers'])->name('community.cofarmers');
    Route::get('/app/community/co-farmers-list', [App\Http\Controllers\CommunityConnectController::class, 'cofarmersList'])->name('community.cofarmers.list');
    Route::get('/app/community/feed-more', [App\Http\Controllers\CommunityController::class, 'feedMore'])->name('community.feed-more');
    // The desktop rail's cards, fetched by the slot beside every community page.
    Route::get('/app/community/rail', [App\Http\Controllers\CommunityController::class, 'rail'])->name('community.rail');
    Route::get('/app/community/hashtag/{tag}', [App\Http\Controllers\CommunityController::class, 'hashtag'])->name('community.hashtag');
    Route::get('/app/community/location/{slug}', [App\Http\Controllers\CommunityController::class, 'location'])->name('community.location');
    Route::get('/app/community/blog', [App\Http\Controllers\CommunityBlogController::class, 'index'])->name('community.blog');
    Route::get('/app/community/blog/{id}', [App\Http\Controllers\CommunityBlogController::class, 'show'])->whereNumber('id')->name('community.blog.show');
    Route::post('/app/community/blog/{id}/comment', [App\Http\Controllers\CommunityBlogController::class, 'comment'])->whereNumber('id')->name('community.blog.comment');
    Route::get('/app/community/mention-search', [App\Http\Controllers\CommunityConnectController::class, 'mentionSearch'])->name('community.mention-search');
    Route::post('/app/community/status', [App\Http\Controllers\CommunityConnectController::class, 'updateStatus'])->name('community.status.update');
    Route::post('/app/account/avatar', [App\Http\Controllers\AccountController::class, 'updateAvatar'])->name('account.avatar');

    // Direct messages (Messenger-style dock)
    Route::get('/app/community/messages', [App\Http\Controllers\CommunityMessageController::class, 'threads'])->name('community.messages.threads');
    Route::get('/app/community/messages/unread', [App\Http\Controllers\CommunityMessageController::class, 'unreadCount'])->name('community.messages.unread');
    Route::get('/app/community/messages/poll', [App\Http\Controllers\CommunityMessageController::class, 'poll'])->name('community.messages.poll');
    Route::get('/app/community/messages/{userId}', [App\Http\Controllers\CommunityMessageController::class, 'thread'])->whereNumber('userId')->name('community.messages.thread');
    Route::post('/app/community/messages/{userId}', [App\Http\Controllers\CommunityMessageController::class, 'send'])->whereNumber('userId')->name('community.messages.send');
    Route::post('/app/community/messages/{userId}/typing', [App\Http\Controllers\CommunityMessageController::class, 'typing'])->whereNumber('userId')->name('community.messages.typing');
    Route::get('/app/community-plan', [App\Http\Controllers\CommunityController::class, 'show'])->name('community.show');
    Route::post('/app/community-publish', [App\Http\Controllers\CommunityController::class, 'togglePublish'])->name('community.publish');
    Route::post('/app/community-comment', [App\Http\Controllers\CommunityController::class, 'comment'])->name('community.comment');
    Route::delete('/app/community-comment-delete', [App\Http\Controllers\CommunityController::class, 'deleteComment'])->name('community.comment.delete');
    Route::post('/app/community-rate', [App\Http\Controllers\CommunityController::class, 'rate'])->name('community.rate');

    // One post, on a page of its own — what a share's "view original"
    // points at, and what a link to a post can honestly be.
    Route::get('/app/community/post/{id}', [App\Http\Controllers\CommunityController::class, 'post'])->whereNumber('id')->name('community.post.show');

    // "This does not belong here" — taken here, read and acted on in the
    // mother app, which is where moderation lives.
    Route::post('/app/community/report', [App\Http\Controllers\CommunityReportController::class, 'store'])->name('community.report');

    // --- Community: groups (topics + replies) ---
    Route::get('/app/community/groups', [App\Http\Controllers\CommunityGroupController::class, 'index'])->name('community.groups.index');
    // The list's next page of cards, the way a room pages its posts.
    Route::get('/app/community/groups-page', [App\Http\Controllers\CommunityGroupController::class, 'groupsPage'])->name('community.groups.page');
    // Which rooms you are in — asked by a page the back button restored,
    // whose Join buttons cannot know what happened while it was away.
    Route::get('/app/community/groups-mine', [App\Http\Controllers\CommunityGroupController::class, 'myGroups'])->name('community.groups.mine');
    Route::post('/app/community/groups', [App\Http\Controllers\CommunityGroupController::class, 'store'])->name('community.groups.store');
    Route::post('/app/community/groups/{id}/edit', [App\Http\Controllers\CommunityGroupController::class, 'update'])->whereNumber('id')->name('community.groups.update');
    Route::get('/app/community/groups/{id}', [App\Http\Controllers\CommunityGroupController::class, 'show'])->whereNumber('id')->name('community.groups.show');
    Route::get('/app/community/groups/{id}/posts', [App\Http\Controllers\CommunityGroupController::class, 'posts'])->whereNumber('id')->name('community.groups.posts');
    Route::post('/app/community/groups/{id}/join', [App\Http\Controllers\CommunityGroupController::class, 'join'])->whereNumber('id')->name('community.groups.join');
    Route::post('/app/community/groups/{id}/leave', [App\Http\Controllers\CommunityGroupController::class, 'leave'])->whereNumber('id')->name('community.groups.leave');
    Route::post('/app/community/groups/{id}/post', [App\Http\Controllers\CommunityGroupController::class, 'storePost'])->whereNumber('id')->name('community.groups.post');
    Route::get('/app/community/groups/{id}/chat', [App\Http\Controllers\CommunityGroupController::class, 'chatMessages'])->whereNumber('id')->name('community.groups.chat');
    Route::get('/app/community/groups/{id}/chat-members', [App\Http\Controllers\CommunityGroupController::class, 'chatMembers'])->whereNumber('id')->name('community.groups.chat.members');
    Route::post('/app/community/groups/{id}/chat', [App\Http\Controllers\CommunityGroupController::class, 'chatSend'])->whereNumber('id')->name('community.groups.chat.send');
    // The door of a private discussion: who is waiting, who keeps the keys,
    // and who is shown out. Every one of these checks standing for itself.
    Route::get('/app/community/groups/{id}/requests', [App\Http\Controllers\CommunityGroupController::class, 'joinRequests'])->whereNumber('id')->name('community.groups.requests');
    Route::post('/app/community/groups/{id}/requests', [App\Http\Controllers\CommunityGroupController::class, 'decideRequest'])->whereNumber('id')->name('community.groups.requests.decide');
    Route::post('/app/community/groups/{id}/role', [App\Http\Controllers\CommunityGroupController::class, 'setRole'])->whereNumber('id')->name('community.groups.role');
    Route::post('/app/community/groups/{id}/remove', [App\Http\Controllers\CommunityGroupController::class, 'removeMember'])->whereNumber('id')->name('community.groups.remove');
    Route::post('/app/community/posts/{postId}/reply', [App\Http\Controllers\CommunityGroupController::class, 'storeReply'])->whereNumber('postId')->name('community.groups.reply');
    Route::delete('/app/community/posts/{postId}', [App\Http\Controllers\CommunityGroupController::class, 'deletePost'])->whereNumber('postId')->name('community.groups.post.delete');
    Route::post('/app/community/react', [App\Http\Controllers\CommunityGroupController::class, 'react'])->name('community.react');
    Route::get('/app/community/gif-search', [App\Http\Controllers\CommunityGroupController::class, 'gifSearch'])->name('community.gif-search');

    // --- Community: co-farmer connections (friend requests) ---
    Route::get('/app/community/members', [App\Http\Controllers\CommunityConnectController::class, 'members'])->name('community.connect.members');
    Route::get('/app/community/requests', [App\Http\Controllers\CommunityConnectController::class, 'requests'])->name('community.connect.requests');

    // Following, keeping and passing on.
    Route::post('/app/community/follow/{userId}', [App\Http\Controllers\CommunitySocialController::class, 'follow'])->whereNumber('userId')->name('community.follow');
    Route::post('/app/community/bookmark/{postId}', [App\Http\Controllers\CommunitySocialController::class, 'bookmark'])->whereNumber('postId')->name('community.bookmark');
    // Reels: sixty seconds, filling the phone.
    Route::post('/app/community/reels', [App\Http\Controllers\ReelController::class, 'store'])->name('community.reels.store');
    Route::get('/app/community/reels', [App\Http\Controllers\ReelController::class, 'feed'])->name('community.reels.feed');
    Route::get('/app/community/reel-music', [App\Http\Controllers\ReelController::class, 'music'])->name('community.reels.music');
    // Openly-licensed music, searched and fetched through us (see the controller).
    Route::get('/app/community/reel-music-search', [App\Http\Controllers\ReelController::class, 'musicSearch'])->name('community.reels.music.search');
    Route::post('/app/community/reel-music-grab', [App\Http\Controllers\ReelController::class, 'musicGrab'])->name('community.reels.music.grab');
    // How many times a thing has been looked at (see the controller).
    Route::post('/app/community/views', [App\Http\Controllers\CommunityViewController::class, 'count'])->name('community.views');
    Route::get('/app/community/suggestions', [App\Http\Controllers\CommunitySocialController::class, 'suggestions'])->name('community.suggestions');
    // The pictures this account already has here, for any composer that
    // wants to point at one instead of uploading it again.
    Route::get('/app/community/my-photos', [App\Http\Controllers\CommunityMyPhotosController::class, 'index'])->name('community.my-photos');
    Route::get('/app/community/ranking', [App\Http\Controllers\CommunityRankingController::class, 'index'])->name('community.ranking');
    Route::get('/app/community/saved', [App\Http\Controllers\CommunitySocialController::class, 'saved'])->name('community.saved');
    Route::get('/app/community/saved-more', [App\Http\Controllers\CommunitySocialController::class, 'savedMore'])->name('community.saved-more');
    Route::post('/app/community/share/{postId}/wall', [App\Http\Controllers\CommunitySocialController::class, 'shareToWall'])->whereNumber('postId')->name('community.share.wall');
    Route::post('/app/community/share/{postId}/message', [App\Http\Controllers\CommunitySocialController::class, 'shareToMessage'])->whereNumber('postId')->name('community.share.message');
    Route::post('/app/community/share/{postId}/link', [App\Http\Controllers\CommunitySocialController::class, 'publicLink'])->whereNumber('postId')->name('community.share.link');
    Route::get('/app/community/mutual', [App\Http\Controllers\CommunityConnectController::class, 'mutualWith'])->name('community.mutual');
    Route::get('/app/community/glance', [App\Http\Controllers\CommunityConnectController::class, 'glance'])->name('community.glance');
    Route::get('/app/community/members/{userId}', [App\Http\Controllers\CommunityConnectController::class, 'profile'])->whereNumber('userId')->name('community.connect.profile');
    Route::post('/app/community/profile/photos', [App\Http\Controllers\CommunityConnectController::class, 'uploadPhotos'])->name('community.profile.photos.store');
    Route::delete('/app/community/profile/photos/{photoId}', [App\Http\Controllers\CommunityConnectController::class, 'deletePhoto'])->whereNumber('photoId')->name('community.profile.photos.delete');
    Route::post('/app/community/profile/videos', [App\Http\Controllers\CommunityConnectController::class, 'uploadVideo'])->name('community.profile.videos.store');
    Route::delete('/app/community/profile/videos/{videoId}', [App\Http\Controllers\CommunityConnectController::class, 'deleteVideo'])->whereNumber('videoId')->name('community.profile.videos.delete');
    Route::post('/app/community/members/{userId}/connect', [App\Http\Controllers\CommunityConnectController::class, 'connect'])->whereNumber('userId')->name('community.connect.request');
    Route::post('/app/community/members/{userId}/accept', [App\Http\Controllers\CommunityConnectController::class, 'accept'])->whereNumber('userId')->name('community.connect.accept');
    Route::post('/app/community/members/{userId}/decline', [App\Http\Controllers\CommunityConnectController::class, 'decline'])->whereNumber('userId')->name('community.connect.decline');
    Route::delete('/app/community/members/{userId}/connection', [App\Http\Controllers\CommunityConnectController::class, 'disconnect'])->whereNumber('userId')->name('community.connect.disconnect');

    // --- Community: account walls ---
    Route::get('/app/community/members/{userId}/wall', [App\Http\Controllers\CommunityWallController::class, 'posts'])->whereNumber('userId')->name('community.wall.posts');
    Route::post('/app/community/members/{userId}/wall', [App\Http\Controllers\CommunityWallController::class, 'storePost'])->whereNumber('userId')->name('community.wall.post');
    Route::get('/app/community/wall/{postId}/comments', [App\Http\Controllers\CommunityWallController::class, 'comments'])->whereNumber('postId')->name('community.wall.comments');
    Route::post('/app/community/wall/{postId}/comment', [App\Http\Controllers\CommunityWallController::class, 'storeComment'])->whereNumber('postId')->name('community.wall.comment');
    Route::delete('/app/community/wall/{postId}', [App\Http\Controllers\CommunityWallController::class, 'deletePost'])->whereNumber('postId')->name('community.wall.post.delete');
    Route::delete('/app/community/wall-comment/{commentId}', [App\Http\Controllers\CommunityWallController::class, 'deleteComment'])->whereNumber('commentId')->name('community.wall.comment.delete');
    Route::delete('/app/community/reply/{replyId}', [App\Http\Controllers\CommunityGroupController::class, 'deleteReply'])->whereNumber('replyId')->name('community.groups.reply.delete');

    // Post-harvest observations
    Route::get('/app/sm-post-harvest', [App\Http\Controllers\Manager\PostHarvestController::class, 'page'])->name('sm.post-harvest');
    Route::post('/app/sm-post-harvest-store', [App\Http\Controllers\Manager\PostHarvestController::class, 'store'])->name('sm.post-harvest.store');
    Route::put('/app/sm-post-harvest-update', [App\Http\Controllers\Manager\PostHarvestController::class, 'update'])->name('sm.post-harvest.update');
    Route::delete('/app/sm-post-harvest-delete', [App\Http\Controllers\Manager\PostHarvestController::class, 'destroy'])->name('sm.post-harvest.destroy');
    Route::post('/app/sm-post-harvest-restore', [App\Http\Controllers\Manager\PostHarvestController::class, 'restore'])->name('sm.post-harvest.restore');
    Route::post('/app/sm-post-harvest-image-upload', [App\Http\Controllers\Manager\PostHarvestController::class, 'uploadImage'])->name('sm.post-harvest.image-upload');
    Route::get('/app/sm-activities-labor', [App\Http\Controllers\Manager\ActivityController::class, 'laborSummary'])->name('sm.activities.labor');
    Route::get('/app/sm-labor-report', [App\Http\Controllers\Manager\ActivityController::class, 'laborReportPage'])->name('sm.labor.report');
    Route::get('/app/sm-reports', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'reports'])->name('sm.reports');
    // The report shelf: frozen copies that can ride into an Anee chat.
    Route::post('/app/sm-report-snapshot', [App\Http\Controllers\Manager\FarmReportController::class, 'snapshot'])->name('sm.report.snapshot');
    Route::get('/app/sm-report-preview/{id}', [App\Http\Controllers\Manager\FarmReportController::class, 'preview'])->whereNumber('id')->name('sm.report.preview');
    // A Realign by Anee reading, riding into an Anee chat the same way.
    Route::get('/app/sm-growth-realign-preview/{id}', [App\Http\Controllers\Manager\GrowthRealignController::class, 'preview'])->whereNumber('id')->name('sm.growth.realign.preview');
    Route::get('/app/sm-expenses-report', [App\Http\Controllers\Manager\FarmReportController::class, 'expensesPage'])->name('sm.expenses.report');
    Route::get('/app/sm-expenses-report-data', [App\Http\Controllers\Manager\FarmReportController::class, 'expensesData'])->name('sm.expenses.report.data');
    Route::get('/app/sm-profit-report', [App\Http\Controllers\Manager\FarmReportController::class, 'profitPage'])->name('sm.profit.report');
    Route::get('/app/sm-profit-report-data', [App\Http\Controllers\Manager\FarmReportController::class, 'profitData'])->name('sm.profit.report.data');
    // Anee's own reports: the season debrief and the mid-season read.
    Route::get('/app/sm-anee-season-report', [App\Http\Controllers\Manager\FarmReportController::class, 'seasonPage'])->name('sm.anee.season');
    Route::get('/app/sm-anee-sofar-report', [App\Http\Controllers\Manager\FarmReportController::class, 'sofarPage'])->name('sm.anee.sofar');
    Route::get('/app/sm-anee-report-status', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeStatus'])->name('sm.anee.status');
    Route::post('/app/sm-anee-report-generate', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeGenerate'])->name('sm.anee.generate');
    Route::get('/app/sm-anee-report-job/{id}', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeJob'])->whereNumber('id')->name('sm.anee.job');
    Route::get('/app/sm-anee-report-list', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeList'])->name('sm.anee.list');
    Route::get('/app/sm-anee-report-one/{id}', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeOne'])->whereNumber('id')->name('sm.anee.one');
    Route::delete('/app/sm-anee-report-delete/{id}', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeDelete'])->whereNumber('id')->name('sm.anee.delete');
    Route::post('/app/sm-anee-report-meta', [App\Http\Controllers\Manager\FarmReportController::class, 'aneeMeta'])->name('sm.anee.meta');
    Route::get('/app/sm-protocol-report', [App\Http\Controllers\Manager\FarmReportController::class, 'protocolPage'])->name('sm.protocol.report');
    Route::post('/app/sm-protocol-generate', [App\Http\Controllers\Manager\FarmReportController::class, 'protocolGenerate'])->name('sm.protocol.generate');
    // Compare Reports is a Quick Tool at /app/compare (any season against any
    // other); the season-scoped door redirects there. The endpoints keep the
    // sm.compare.* names, so the worker gate and the season diary know them.
    Route::get('/app/compare', [App\Http\Controllers\CompareController::class, 'page'])->name('compare.page');
    Route::get('/app/sm-compare-report', [App\Http\Controllers\CompareController::class, 'legacy'])->name('sm.compare.report');
    Route::get('/app/compare/options', [App\Http\Controllers\CompareController::class, 'options'])->name('sm.compare.options');
    Route::get('/app/compare/shelf', [App\Http\Controllers\CompareController::class, 'shelf'])->name('sm.compare.shelf');
    Route::post('/app/compare/generate', [App\Http\Controllers\CompareController::class, 'generate'])->name('sm.compare.generate');
    Route::get('/app/compare/job/{id}', [App\Http\Controllers\CompareController::class, 'job'])->whereNumber('id')->name('sm.compare.job');
    Route::get('/app/compare/saved', [App\Http\Controllers\CompareController::class, 'saved'])->name('sm.compare.saved');
    Route::get('/app/compare/one/{id}', [App\Http\Controllers\CompareController::class, 'one'])->whereNumber('id')->name('sm.compare.one');
    Route::post('/app/compare/meta', [App\Http\Controllers\CompareController::class, 'meta'])->name('sm.compare.meta');
    Route::delete('/app/compare/{id}', [App\Http\Controllers\CompareController::class, 'destroy'])->whereNumber('id')->name('sm.compare.delete');
    Route::post('/app/sm-status', [App\Http\Controllers\Manager\CroppingScheduleController::class, 'setStatus'])->name('sm.status');
    // Tags: the words a farmer ties to the season's things.
    Route::get('/app/sm-tags-module', [App\Http\Controllers\Manager\TagController::class, 'page'])->name('sm.tags');
    Route::get('/app/sm-tags', [App\Http\Controllers\Manager\TagController::class, 'list'])->name('sm.tags.list');
    Route::post('/app/sm-tags', [App\Http\Controllers\Manager\TagController::class, 'store'])->name('sm.tags.store');
    Route::delete('/app/sm-tags/{id}', [App\Http\Controllers\Manager\TagController::class, 'destroy'])->whereNumber('id')->name('sm.tags.destroy');
    Route::get('/app/sm-tag-items', [App\Http\Controllers\Manager\TagController::class, 'items'])->name('sm.tags.items');
    Route::get('/app/sm-tags-of', [App\Http\Controllers\Manager\TagController::class, 'of'])->name('sm.tags.of');
    Route::post('/app/sm-activities-date-note-save', [App\Http\Controllers\Manager\ActivityController::class, 'saveDateNote'])->name('sm.activities.date-note.save');
    Route::delete('/app/sm-activities-date-note-delete', [App\Http\Controllers\Manager\ActivityController::class, 'deleteDateNote'])->name('sm.activities.date-note.delete');
    // A capture and the note it becomes, in one call - so the offline outbox
    // can hold the whole errand as a single entry, blob and all.
    Route::post('/app/sm-activities-note-capture', [App\Http\Controllers\Manager\ActivityController::class, 'noteCapture'])->name('sm.activities.note-capture');
    Route::post('/app/sm-activities-inline-note-save', [App\Http\Controllers\Manager\ActivityController::class, 'inlineNoteSave'])->name('sm.activities.inline-note.save');
    Route::delete('/app/sm-activities-inline-note-delete', [App\Http\Controllers\Manager\ActivityController::class, 'inlineNoteDelete'])->name('sm.activities.inline-note.delete');
    // Money a day brought in - the mirror of the extra expenses below.
    // Who actually turned up, day by day.
    Route::get('/app/sm-attendance', [App\Http\Controllers\Manager\ActivityController::class, 'attendance'])->name('sm.attendance');
    Route::post('/app/sm-attendance-mark', [App\Http\Controllers\Manager\ActivityController::class, 'markAttendance'])->name('sm.attendance.mark');
    // Ticking one line of a reminder checklist (and the money it may carry).
    Route::post('/app/sm-reminder-toggle', [App\Http\Controllers\Manager\ActivityController::class, 'reminderToggle'])->name('sm.activities.reminder-toggle');
    // Things an activity points at: a drawing, a map, a note.
    Route::get('/app/sm-activity-taggables', [App\Http\Controllers\Manager\ActivityController::class, 'taggables'])->name('sm.activities.taggables');
    Route::post('/app/sm-activity-tag', [App\Http\Controllers\Manager\ActivityController::class, 'tagActivity'])->name('sm.activities.tag');
    Route::delete('/app/sm-activity-untag', [App\Http\Controllers\Manager\ActivityController::class, 'untagActivity'])->name('sm.activities.untag');
    // Which days the workers may see yet (WorkerDays). The owner's switch.
    Route::post('/app/sm-activities-worker-days', [App\Http\Controllers\Manager\WorkerDaysController::class, 'save'])->name('sm.activities.worker-days');
    Route::get('/app/sm-activities-day-incomes', [App\Http\Controllers\Manager\ActivityController::class, 'listDayIncomes'])->name('sm.activities.day-income.list');
    Route::post('/app/sm-activities-day-income-save', [App\Http\Controllers\Manager\ActivityController::class, 'saveDayIncome'])->name('sm.activities.day-income.save');
    Route::delete('/app/sm-activities-day-income-delete', [App\Http\Controllers\Manager\ActivityController::class, 'deleteDayIncome'])->name('sm.activities.day-income.delete');
    Route::get('/app/sm-activities-day-expenses', [App\Http\Controllers\Manager\ActivityController::class, 'listDayExpenses'])->name('sm.activities.day-expense.list');
    Route::post('/app/sm-activities-day-expense-save', [App\Http\Controllers\Manager\ActivityController::class, 'saveDayExpense'])->name('sm.activities.day-expense.save');
    Route::delete('/app/sm-activities-day-expense-delete', [App\Http\Controllers\Manager\ActivityController::class, 'deleteDayExpense'])->name('sm.activities.day-expense.delete');
    Route::post('/app/sm-activities-day-expense-reorder', [App\Http\Controllers\Manager\ActivityController::class, 'reorderDayExpenses'])->name('sm.activities.day-expense.reorder');
    Route::post('/app/sm-activities-day-income-reorder', [App\Http\Controllers\Manager\ActivityController::class, 'reorderDayIncomes'])->name('sm.activities.day-income.reorder');
    Route::post('/app/sm-activities-day-money-block-move', [App\Http\Controllers\Manager\ActivityController::class, 'moveDayMoneyBlock'])->name('sm.activities.day-money.block-move');

    // --- Progress markers ---
    Route::post('/app/sm-markers-save', [App\Http\Controllers\Manager\MarkerController::class, 'save'])->name('sm.markers.save');
    Route::delete('/app/sm-markers-delete', [App\Http\Controllers\Manager\MarkerController::class, 'destroy'])->name('sm.markers.destroy');

    // --- Activity versions ---
    Route::get('/app/sm-activity-versions', [App\Http\Controllers\Manager\ActivityVersionController::class, 'index'])->name('sm.activity-versions.index');
    Route::post('/app/sm-activity-versions-store', [App\Http\Controllers\Manager\ActivityVersionController::class, 'store'])->name('sm.activity-versions.store');
    Route::put('/app/sm-activity-versions-update', [App\Http\Controllers\Manager\ActivityVersionController::class, 'update'])->name('sm.activity-versions.update');
    Route::delete('/app/sm-activity-versions-delete', [App\Http\Controllers\Manager\ActivityVersionController::class, 'destroy'])->name('sm.activity-versions.destroy');
    Route::post('/app/sm-activity-versions-set-active', [App\Http\Controllers\Manager\ActivityVersionController::class, 'setActive'])->name('sm.activity-versions.set-active');
    Route::post('/app/sm-activity-versions-global-note', [App\Http\Controllers\Manager\ActivityVersionController::class, 'setGlobalNote'])->name('sm.activity-versions.global-note');

    // --- Printable / standalone documents ---
    Route::get('/app/sm-worker-presentation', [App\Http\Controllers\Manager\DocumentController::class, 'workerPresentation'])->name('sm.worker-presentation');
    Route::get('/app/sm-card-viewer', [App\Http\Controllers\Manager\DocumentController::class, 'cardViewer'])->name('sm.card-viewer');
});

/* An article as anee.io will show it, for the admin app's builder.
 *
 * Outside every auth group on purpose: the person looking is an
 * administrator on the other app and has no session here. The address is
 * signed instead, and the response carries a noindex header, so it is
 * reachable by the one person holding the link and by nobody's crawler. */
Route::get('/blog-preview/{id}', [App\Http\Controllers\BlogPreviewController::class, 'show'])
    ->whereNumber('id')->name('blog.preview');
