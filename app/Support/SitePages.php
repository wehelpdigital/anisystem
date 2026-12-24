<?php

namespace App\Support;

use App\Models\AsSitePage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The public site's guides, blog and feature pages (2026-10-01).
 *
 * The sections, each with a hub and its pages:
 *
 *   crops     /crops, /crops/{slug}          crop guides
 *   pests     /pests, /pests/{slug}          insect and mite pests
 *   diseases  /diseases, /diseases/{slug}    crop diseases
 *   weeds     /weeds, /weeds/{slug}          weeds and grasses (a catalogue
 *                                            of rice weeds and the guides)
 *   blog      /blog, /blog/{slug}            fertilizer, pesticides, words, culture
 *   features  /features (the tour), /features/{slug}
 *
 * Pests, diseases and weeds were one "problems" section until 2026-10-06.
 * /problems is now a front door to the three, and /problems/{slug} sends
 * an old address to the page's new home.
 *
 * A page is blocks (see render()), written as JSON files in
 * database/site-pages and edited afterwards in the mother app's block builder
 * (AniSystem > Website pages). The writing rules are in
 * database/site-pages/STYLE.md.
 */
class SitePages
{
    public const SECTIONS = [
        'crops' => [
            'label' => 'Crop Guides',
            'crumb' => 'Crop guides',
            'hubTitle' => 'Crop Guides for Filipino Farmers',
            'metaTitle' => 'Crops Guide for Filipino Farmers: Palay, Mais and Gulay',
            'metaDescription' => 'Practical crop guides for Filipino farmers: palay, mais, vegetables, coconut and banana. How to plant, feed, protect and harvest each one.',
            'intro' => 'How to plant, feed and harvest the crops Filipino farms live on, from palay and mais to vegetables, coconut and banana. Written for the field, in English and Tagalog.',
            'kicker' => 'Crop guides',
        ],
        'pests' => [
            'label' => 'Crop Pests',
            'crumb' => 'Crop pests',
            'hubTitle' => 'Crop Pests in the Philippines',
            'metaTitle' => 'Crop Pests in the Philippines: Signs, Damage and Control',
            'metaDescription' => 'Pests of every Philippine crop, from stem borer and kuhol to cocolisap: local names, signs, damage and what to spray on palay, mais, gulay and fruit trees.',
            'intro' => 'Know which pest is on your crop before you buy a spray. Palay or durian, kamote or tubo, each one shows the signs, the damage and what to spray, or why not to.',
            'kicker' => 'Crop pests',
        ],
        'diseases' => [
            'label' => 'Crop Diseases',
            'crumb' => 'Crop diseases',
            'hubTitle' => 'Crop Diseases in the Philippines',
            'metaTitle' => 'Crop Diseases in the Philippines: Signs and Control',
            'metaDescription' => 'Diseases of every Philippine crop, from blast and tungro to bunchy top: local names, signs and what to spray on palay, mais, gulay and fruit trees.',
            'intro' => 'A spot on a leaf can be a fungus, a bacterium, a virus or just the weather. Each page shows the signs of one disease, why it comes and what to do before it spreads.',
            'kicker' => 'Crop diseases',
        ],
        'weeds' => [
            'label' => 'Weeds and Grasses',
            'crumb' => 'Weeds and grasses',
            'hubTitle' => 'Weeds and Grasses in Philippine Farms',
            'metaTitle' => 'Weeds in the Philippines: Names and Control by Crop',
            'metaDescription' => 'A field guide to the weeds of Philippine farms: local names, photos and how to control each one at every age of your palay, mais, gulay or orchard.',
            'intro' => 'The common weeds in the Philippines are grasses like barnyard grass and Chinese sprangletop, sedges like mutha, and broadleaves like gabi gabi and gooseweed. Damo steals the light, water and fertilizer your crop needs. Find the weeds in your field by their look and their local names, then see what to do about them at every age of your palay, mais, gulay or orchard.',
            'kicker' => 'Weeds and grasses',
        ],
        // How to Plant (2026-10-19, the owner): how traditional farmers plant each
        // crop, step by step, one page per crop, from the guides of the app's
        // tool (App\Support\HowToPlant) without the video. Gated like the other
        // guides, every word in the HTML. Made by database/how-to-plant/build_pages.py.
        'how-to-plant' => [
            'label' => 'How to Plant',
            'crumb' => 'How to plant',
            'hubTitle' => 'How to Plant Crops in the Philippines, the Traditional Way',
            'metaTitle' => 'How to Plant Crops in the Philippines: Step by Step Guides',
            'metaDescription' => 'Paano magtanim? See how traditional Filipino farmers plant palay, mais, gulay, root crops and fruit trees step by step, and how to get a higher yield.',
            'intro' => 'How most farms here still plant each crop, from getting the field ready to the harvest, with the day of every step. Each guide also says what to change for a higher yield, because the traditional way is a starting point, not the best a field can give.',
            'kicker' => 'How to plant',
        ],
        // Nutrient deficiencies (2026-10-16, the owner): one page per crop, every
        // deficiency of it a section, one page per nutrient, and the catalogue
        // at the front. See App\Support\DeficiencyCatalogue.
        'nutrient-deficiencies' => [
            'label' => 'Nutrient Deficiencies',
            'crumb' => 'Nutrient deficiencies',
            'hubTitle' => 'Nutrient Deficiency in Plants: Signs and Fixes by Crop',
            'metaTitle' => 'Nutrient Deficiency in Plants: Signs and Fertilizer Fix',
            'metaDescription' => 'Yellow, purple or burnt leaves? See the nutrient deficiency signs of every Philippine crop, how to be sure, and the fertilizer sold here that fixes it.',
            'intro' => 'Yellow lower leaves, purple young plants, burnt leaf edges or empty grain often mean the soil is short of one nutrient. Find your crop, see where the change starts and what it looks like, then the fertilizer that fixes it, from urea and potash to zinc and boron.',
            'kicker' => 'Nutrient deficiencies',
        ],
        // Nutrients (2026-10-30, the owner: "under guides create a new page called Nutrients ... the purpose of each nutrient
        // (all macro and micro) and what days it is critical usually for each crop ... gated content but make sure it is
        // crawlable"): one page per plant nutrient and the overview, built by the scratchpad's nutr/build.py from the app's
        // own stage book (database/range-effect/criticality.json). Gated like the other guides, every word in the HTML.
        'nutrients' => [
            'label' => 'Nutrients',
            'crumb' => 'Nutrients',
            'hubTitle' => 'Plant Nutrient Guides: Nitrogen to Nickel, One Page Each',
            'metaTitle' => 'Plant Nutrients Guide: Macro and Micro, Crop by Crop',
            'metaDescription' => 'What every plant nutrient does, macro and micro, whether it builds the plant or helps it work, and the days palay, mais and gulay need each one most.',
            'intro' => 'Nitrogen to nickel, one page each: what the nutrient does inside the plant, whether it is a building block the harvest carries away or a helper that works in grams, where its shortage shows first, and the days each crop needs it most.',
            'kicker' => 'Nutrients',
        ],
        // The old one section door, kept as the front door to the three.
        'problems' => [
            'label' => 'Crop Problems',
            'crumb' => 'Crop problems',
            'hubTitle' => 'Crop Problems: Pests, Diseases and Weeds',
            'metaTitle' => 'Crop Problems in the Philippines: Pests, Diseases, Weeds',
            'metaDescription' => 'Identify and manage the pests, diseases and weeds of Philippine crops: rice bug, black bug, planthopper, armyworm, anthracnose, sheath blight and more.',
            'intro' => 'Know what is eating or sickening your crop before you spend on a chemical. Each guide shows the signs, the timing and the ways to manage it.',
            'kicker' => 'Crop problems',
        ],
        // Land preparation (2026-10-07): how to ready the ground for each
        // crop, in standard practice (no agency named, 2026-10-17), and for problem soils.
        'land-preparation' => [
            'label' => 'Land Preparation',
            'crumb' => 'Land preparation',
            'hubTitle' => 'Land Preparation Guides for Philippine Farms',
            'metaTitle' => 'Land Preparation in the Philippines: Guides by Crop',
            'metaDescription' => 'How to prepare the land for palay, mais, vegetables, root crops, sugarcane, banana and fruit trees, plus sodic, acidic and saline soils.',
            'intro' => 'A good season starts before planting. Each guide shows how to plow, harrow, level and shape the field for one crop, following standard practice, and what to change on sodic, acidic or saline ground.',
            'kicker' => 'Land preparation',
        ],
        // Rice varieties (2026-10-13): one page per variety in PhilRice's
        // catalogue of released varieties, and a finder at /rice-varieties.
        // See App\Support\RiceVarieties and database/rice-varieties.
        'rice-varieties' => [
            'label' => 'Rice Varieties',
            'crumb' => 'Rice varieties',
            'hubTitle' => 'Philippine Rice Variety List and Finder',
            'metaTitle' => 'Philippine Rice Variety List: Every NSIC Rice Variety',
            'metaDescription' => 'Find the right rice variety: every released NSIC and PSB variety with its maturity, yield, pest ratings and grain quality, by farm type.',
            'intro' => 'Every released rice variety, from PSB Rc 18 to the newest NSIC Rc releases. Filter by the kind of farm you have, how long you can wait for harvest and the pests you fear most.',
            'kicker' => 'Rice varieties',
        ],
        // Crop varieties (2026-10-13): every other crop, from the NSIC
        // registry and the varieties farmers buy; a finder per crop at
        // /crop-varieties/{crop}. See App\Support\CropVarieties.
        'crop-varieties' => [
            'label' => 'Crop Varieties',
            'crumb' => 'Crop varieties',
            'hubTitle' => 'Crop Varieties in the Philippines',
            'metaTitle' => 'Crop Varieties in the Philippines: Rice, Corn, Vegetables',
            'metaDescription' => 'Every registered variety of rice, corn, vegetables, root crops, legumes, sugarcane and fruit trees in the Philippines, plus the seed farmers buy most.',
            'intro' => 'Rice and corn hybrids, vegetable seed, root crops, legumes, sugarcane and fruit trees: every registered variety, plus the ones farmers buy most, each with its days to harvest, yield and where it grows best.',
            'kicker' => 'Crop varieties',
        ],
        'blog' => [
            // "Blog" until 2026-10-07: the address stays /blog, the name is
            // the section's job now, the farm news roundups first.
            'label' => 'Latest in Agriculture',
            'crumb' => 'Latest in Agriculture',
            'hubTitle' => 'Latest in Agriculture',
            // "Blog" in the title too: the address is /blog (2026-11-18 URL audit).
            'metaTitle' => 'Latest in Agriculture Blog: Philippine Farm News and Guides',
            'metaDescription' => 'Philippine farm news every few days, with what each story means for your farm, plus fertilizer guides, palay prices and farm words in Tagalog.',
            'intro' => 'Philippine farm news every few days, with what each story means for your farm and a link to the full report. Plus our guides to fertilizer, pesticides, palay prices and farm words in Tagalog.',
            'kicker' => 'Latest in Agriculture',
        ],
        // Try and Ask Anee's answers (2026-10-01): one page per question a
        // visitor asked, at /question/{slug}, listed at /questions.
        'questions' => [
            'label' => "Farmers' questions",
            'crumb' => "Farmers' questions",
            'hubTitle' => "Farmers' Questions, Answered by Anee",
            'metaTitle' => 'Farming Questions Answered: Palay, Mais, Pests, Fertilizer',
            'metaDescription' => 'Real questions from Filipino farmers about palay, mais, vegetables, pests and fertilizer, each answered in full by Anee, the anee.io smart farm technician.',
            'intro' => 'Real questions from farmers, each answered in full: what to do, when, and how much. Inside anee.io, ask Anee your own and she reads your lot before she answers.',
            'kicker' => 'Ask Anee',
        ],
        'features' => [
            'label' => 'Features',
            'crumb' => 'Features',
            'hubTitle' => 'Features',
            'metaTitle' => 'anee.io Features',
            'metaDescription' => 'Every anee.io feature on its own page: When to Plant, NPK Plus, the pest finders, satellite health and Anee, plus the cropping calendar, workers and reports.',
            'intro' => '',
            'kicker' => 'Feature',
        ],
    ];

    /**
     * How each feature page shows up as a product card: a short name, an
     * icon (a 24px stroke path), one line on what it does, and a hue for its
     * badge. Keyed by slug; a page without an entry gets a plain one.
     */
    public const FEATURES = [
        'cropping-calendar' => ['Cropping Calendar', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm4 10l2 2 4-4', 'Plan the whole season by DAS, DAT or DAP, from land preparation to harvest. Every lot keeps its own day zero.', 100],
        'ai-agricultural-technician' => ['Anee, Your Smart Farm Technician', 'M8 10h8M8 14h5m8-2a8 8 0 01-11.6 7.1L4 20l1-4.2A8 8 0 1121 12z', 'Ask about pests, fertilizer or a sick plant in Tagalog or English, and show her a photo of it.', 150],
        'growth-stages-and-weather' => ['Growth Stages and Weather', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z', 'See the crop growth stage of every lot on any date, with the weather forecast for your farm.', 88],
        'farm-workers-and-payroll' => ['Workers and Payroll', 'M17 20h5v-2a4 4 0 00-5-3.9M9 20H2v-2a4 4 0 015-3.9m6-4.1a4 4 0 11-8 0 4 4 0 018 0zm6 2a3 3 0 11-6 0 3 3 0 016 0z', 'Keep your workers, their daily rates and attendance, and let the labor cost add itself up.', 32],
        'farm-inventory-and-expenses' => ['Inventory and Expenses', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 'Know what fertilizer, seeds and chemicals sit in the shed, and what each bag really cost you.', 24],
        'farm-reports' => ['Farm Reports', 'M9 19V13a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z', 'Labor, expenses, profit and your ani per hectare, added up from the records you already keep.', 200],
        'notes-photos-and-voice' => ['Notes, Photos and Voice', 'M19 11a7 7 0 01-14 0m7 7v3m-4 0h8m-4-6a3 3 0 003-3V6a3 3 0 00-6 0v6a3 3 0 003 3z', 'Write down what you see in the field with photos, video clips and voice notes, dated to the day.', 330],
        'farm-maps' => ['Farm Maps', 'M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2', 'Trace your fields over a satellite view and measure their area, boundaries and distances.', 175],
        'when-to-plant-analysis' => ['When to Plant', 'M3 15a4 4 0 004 4h9a5 5 0 10-.1-10A5 5 0 007.2 10.1 4 4 0 003 15z', 'Anee reads the rainfall and typhoon record of your town and ranks the best planting weeks, so flowering and harvest miss the worst weather.', 205],
        'protocol-builder' => ['Protocol Builder', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', 'Write your crop protocol once, on a day count, and bring it into every new cropping schedule.', 270],
        'farmer-community' => ['Farmer Community', 'M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a2 2 0 01-2-2v-1m8-10H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l4-4h4a2 2 0 002-2V6a2 2 0 00-2-2z', 'Share wins and warnings with farmers across the Philippines, and climb a ladder of 100 levels.', 350],
        // Every How It Works tool has its own page (2026-10-05).
        'what-to-plant-analysis' => ['What to Plant', 'M12 3c4 4 6 7 6 10a6 6 0 01-12 0c0-3 2-6 6-10zm0 8v7', 'Anee weighs your climate, soil and water and ranks the crops that should do best this season.', 110],
        'variety-research' => ['Variety Ranking', 'M9 5h11M9 12h11M9 19h11M4.5 5h.01M4.5 12h.01M4.5 19h.01', 'Compare seed varieties for your area on yield, maturity and resistance before you buy.', 70],
        'crop-protocol-analysis' => ['Crop Protocol Analysis', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', 'Resting for now. Write your own crop protocol in the Protocol Builder instead.', 140],
        'farm-drawing' => ['Farm Drawing', 'M15.2 5.2l3.6 3.6M4 20l1-4.6L16.4 4a1.5 1.5 0 012.1 0l1.5 1.5a1.5 1.5 0 010 2.1L8.6 19 4 20z', 'Sketch the seedbed, the water and who works which lot, and keep one plan for the team.', 30],
        'protocol-review-by-anee' => ['Protocol Review by Anee', 'M8 10h8M8 14h5m8-2a8 8 0 01-11.6 7.1L4 20l1-4.2A8 8 0 1121 12z', 'Before you commit, Anee reads your protocol and points out the problems and weak spots.', 160],
        'farm-lots' => ['Farm Lots', 'M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2', 'Each field as a lot with its own crop, variety, size, place and day count.', 190],
        'team-logins' => ['Team Logins', 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.7 5.7L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.6a1 1 0 01.3-.7l6-6A6 6 0 1121 9z', 'Give a worker their own login and decide what they may see and change, module by module.', 220],
        'collab-room' => ['Collab Room', 'M17 20h5v-2a4 4 0 00-5-3.9M9 20H2v-2a4 4 0 015-3.9m6-4.1a4 4 0 11-8 0 4 4 0 018 0zm6 2a3 3 0 11-6 0 3 3 0 016 0z', 'Resting for now. A map linked to a season keeps the whole team on the same lots.', 250],
        'morning-plan-email' => ['Morning Plan Email', 'M3 8l7.9 4.3a2 2 0 002.2 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', 'The day\'s farm work in every inbox at 6 AM, sent on its own.', 40],
        'automatic-stock-deduction' => ['Automatic Stock Deduction', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 'Tick a fertilizer or spray task done and the shed takes it out of stock.', 20],
        'farm-weather-forecast' => ['Farm Weather Forecast', 'M3 15a4 4 0 004 4h9a5 5 0 10-.1-10A5 5 0 007.2 10.1 4 4 0 003 15z', 'The forecast for each lot, beside the plan, with a reminder when rain falls on a spray day.', 200],
        'realign-by-anee' => ['Realign by Anee', 'M4 4v5h5M20 20v-5h-5M5.1 15a7.5 7.5 0 0013.4 1.5M18.9 9A7.5 7.5 0 005.5 7.5', 'When a crop runs ahead or behind, Anee finds the stage it is truly in.', 120],
        'daily-farm-tasks' => ['Daily Farm Tasks', 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z', 'Open the day, see each task on its lot and tick the work as it gets done.', 95],
        'offline-farm-app' => ['Offline Farm App', 'M8.1 16.1a5.5 5.5 0 017.8 0M4.9 12.9a10 10 0 0114.2 0M12 20h.01M3 3l18 18', 'Keep ticking tasks and writing notes where there is no signal, and it syncs later.', 215],
        'farm-tip-of-the-day' => ['Farm Tip of the Day', 'M9.7 17h4.6M12 3a6 6 0 00-3.6 10.8c.4.3.6.8.6 1.3V16h6v-.9c0-.5.2-1 .6-1.3A6 6 0 0012 3zm-2 17h4', 'One useful farm tip each morning for the stage your crop is in.', 45],
        'analyze-so-far' => ['Analyze So Far', 'M3 12h4l3-8 4 16 3-8h4', 'Halfway through, Anee reads the season so far: each lot, the risks ahead and what to do next.', 280],
        'crop-problem-guides' => ['Crop Problem Guides', 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3zM9 12l2 2 4-4', 'Guides to the pests, diseases and weeds of Philippine crops, with what to do.', 0],
        'harvest-records' => ['Harvest Records', 'M5 9h14l-1.5 10a2 2 0 01-2 1.7h-7a2 2 0 01-2-1.7L5 9zm3 0V7a4 4 0 018 0v2', 'Yield, moisture, price and buyer for every lot, so next season plans from real numbers.', 35],
        'farm-contact-list' => ['Farm Contact List', 'M3 5a2 2 0 012-2h3.3a1 1 0 01.9.7l1.5 4.5a1 1 0 01-.5 1.2l-2.3 1.1a11 11 0 005.5 5.5l1.1-2.3a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.7.9V19a2 2 0 01-2 2h-1C9.7 21 3 14.3 3 6V5z', 'Buyers, dealers, drivers and workers in one phonebook, with call and text buttons.', 185],
        'farm-documentation' => ['Farm Documentation', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z', 'The season\'s protocol, rules, receipts and files kept together.', 230],
        'farm-photo-gallery' => ['Farm Photo Gallery', 'M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M14 8h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z', 'Every photo, clip and drawing of every season, with albums you make.', 300],
        'labor-report' => ['Labor Report', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'Worker days and labor cost for the season, added up from the board.', 25],
        'expenses-report' => ['Expenses Report', 'M12 8c-1.7 0-3 .9-3 2s1.3 2 3 2 3 .9 3 2-1.3 2-3 2m0-8c1.1 0 2.1.4 2.6 1M12 8V7m0 1v8m0 0v1m0-1c-1.1 0-2.1-.4-2.6-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'Every peso the season cost in materials, services and labor.', 10],
        'profit-report' => ['Profit Report', 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6', 'What the harvest earned against everything the season spent, lot by lot.', 130],
        'anee-season-report' => ['Anee Season Report', 'M11.5 3.4l2.6 5.3 5.9.9-4.3 4.1 1 5.9-5.2-2.8-5.3 2.8 1-5.9L3 9.6l5.9-.9z', 'Anee reads your finished season and says what went well, what went wrong and what to change.', 50],
        'compare-reports' => ['Compare Reports', 'M12 3v18M5 7h14M5 7l-3 7a4 4 0 006 0L5 7zm14 0l-3 7a4 4 0 006 0l-3-7z', 'Resting for now. The Anee Season Report reads each season on its own.', 260],
        'satellite-analysis' => ['Satellite Analysis', 'M12 3v3m0 12v3M3 12h3m12 0h3M5.6 5.6l2.1 2.1m8.6 8.6l2.1 2.1M5.6 18.4l2.1-2.1m8.6-8.6l2.1-2.1M12 9a3 3 0 100 6 3 3 0 000-6z', 'Draw your field and see its health from space: greenness, weak spots, and radar that sees through clouds.', 160],
        'satellite-weather' => ['Satellite Weather', 'M3 15a4 4 0 004 4h9a5 5 0 10-.9-9.95A5.5 5.5 0 006.5 8 4.5 4.5 0 003 15z', 'Clouds and rain over your farm, played back and forward, with every typhoon\'s path and its distance to you.', 210],
        'npk-plus-calculator' => ['NPK Plus Calculator', 'M6 7h12l-1 13H7L6 7zm3 0V5a3 3 0 016 0v2', 'Every nutrient in your fertilizer plan, checked against what your crop needs, with no credits used.', 35],
        'pest-and-disease-finders' => ['Pest and Disease Finders', 'M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z', 'From the damage you see to the active ingredient to spray, with its group, for every crop, and weed control by the age of your crop.', 0],
        'nutrient-deficiency-finder' => ['Nutrient Deficiency Finder', 'M7 20c0-7 4-13 13-15-1 9-6 14-13 15zm0 0c2-4 5-7 9-10M5 9a2 2 0 104 0c0-1.5-2-4-2-4s-2 2.5-2 4z', 'From the leaves you see to the missing nutrient and the fertilizer sold here that fixes it, for every crop.', 52],
        'the-stash' => ['The Stash', 'M4 7h16M4 7l1 12h14l1-12M4 7l2-3h12l2 3M9 11h6', 'Magazines and guides shared by anee.io\'s partners, starting with every PhilRice Magazine issue.', 45],
        'view-as-protocol' => ['View as Protocol', 'M9 5h11M9 12h11M9 19h11M4.5 5h.01M4.5 12h.01M4.5 19h.01', 'Resting for now. Write the season that worked into the Protocol Builder.', 150],
        'lcc-checker' => ['LCC Checker', 'M5 21c0-9 5-15 14-17-1 9-6 15-14 17zm0 0l7-8', 'Read your rice leaves against the leaf color chart, or let Anee read your photos, and know if urea is due and how much.', 95],
        'land-preparation-planner' => ['Land Prep Planner', 'M3 20h18M5 20V10l7-5 7 5v10M9 20v-5h6v5', 'Every step of getting your field ready, dated back from your planting day, for any crop.', 30],
    ];

    /** A feature page as a product card: name, icon path, blurb, hue. */
    public static function feature(AsSitePage $p): array
    {
        [$name, $icon, $blurb, $hue] = self::FEATURES[$p->slug] ?? [
            self::shortTitle($p), 'M5 13l4 4L19 7', Str::limit(self::plain($p->excerpt), 110), 100,
        ];

        return ['name' => $name, 'icon' => $icon, 'blurb' => $blurb, 'hue' => $hue];
    }

    /**
     * Where a public page sends a reader for the Pest Finder, the Disease
     * Finder or the weed control helper (2026-10-14, the owner: they live
     * inside anee.io only). A member goes straight to the tool, opened on
     * the crop (and weed group); a guest to the page that shows what the
     * tools do and asks them to register.
     */
    public static function helperUrl(string $tool, ?string $crop = null, ?string $group = null): string
    {
        if (! auth()->check()) {
            return self::url('features', 'pest-and-disease-finders');
        }

        return route('fh.page', array_filter(['tool' => $tool, 'crop' => $crop, 'group' => $group]));
    }

    /** Where a page lives. */
    public static function url(string $section, ?string $slug = null): string
    {
        // One question lives at /question/{slug}; the list at /questions.
        if ($section === 'questions') {
            return url($slug ? '/question/' . $slug : '/questions');
        }

        return url('/' . $section . ($slug ? '/' . $slug : ''));
    }

    public static function pageUrl(AsSitePage $p): string
    {
        return self::url($p->section, $p->slug);
    }

    /**
     * Guides written twice, in English and in Filipino (2026-11-23, the owner: content for "how to increase yield"
     * searches, "also have options for filipino or ph on it as well"). English key => Filipino twin; each page shows a
     * switch to the other and both carry hreflang links, so search engines serve the right one.
     */
    public const TWINS = [
        'blog/how-to-increase-crop-yield' => 'blog/paano-pataasin-ang-ani',
        'blog/increase-rice-yield-per-hectare' => 'blog/paano-pataasin-ang-ani-ng-palay',
        'blog/increase-corn-yield-per-hectare' => 'blog/paano-pataasin-ang-ani-ng-mais',
        'blog/how-to-increase-vegetable-yield' => 'blog/paano-pataasin-ang-ani-ng-gulay',
        'blog/drought-resistant-crops' => 'blog/pananim-na-matibay-sa-tagtuyot',
        'blog/lodging-in-rice' => 'blog/pagdapa-ng-palay',
        'blog/crop-protection' => 'blog/proteksyon-ng-pananim',
        'blog/climate-resilient-agriculture' => 'blog/paghahanda-ng-bukid-sa-kalamidad',
        'blog/can-anee-io-increase-my-yield' => 'blog/kaya-ba-ng-anee-io-na-pataasin-ang-ani',
    ];

    /**
     * The same guide in the other language, when it is live: ['url', 'lang' (en|tl), 'title'].
     */
    public static function twin(AsSitePage $page): ?array
    {
        $key = $page->section . '/' . $page->slug;
        $other = self::TWINS[$key] ?? (array_search($key, self::TWINS, true) ?: null);
        if (! $other) {
            return null;
        }
        [$section, $slug] = explode('/', $other, 2);
        $row = collect(self::inSection($section))->firstWhere('slug', $slug);
        if (! $row) {
            return null;
        }

        return ['url' => self::url($section, $slug), 'lang' => $row->lang === 'tl' ? 'tl' : 'en', 'title' => (string) $row->title];
    }

    /** A live page, or null. */
    public static function find(string $section, string $slug): ?AsSitePage
    {
        if (! isset(self::SECTIONS[$section])) {
            return null;
        }
        try {
            // Everything but the seed copy (seedJson), which only the sync reads.
            return AsSitePage::live()->where('section', $section)->where('slug', $slug)
                ->first(array_merge(self::LIST_COLUMNS, ['metaDescription', 'focusKeyword', 'keywords', 'blocks', 'status', 'showIn', 'editedAt', 'editedBy', 'seedHash', 'deleteStatus']));
        } catch (\Throwable $e) {
            return null;   // the table is not there yet
        }
    }

    /**
     * Pages taken off the site, each sent for good (301) to the guide of ours
     * that covers its subject, so old links and search engines land somewhere
     * useful. 2026-10-17, the owner: PalayCheck is named nowhere but The
     * Stash; the nine checks of a rice season live in the yield guide.
     */
    public const MOVED = [
        'blog/palaycheck-key-checks' => 'blog/increase-rice-yield-per-hectare',
        // VC 5 is PSB Cv 10, one cassava held twice (2026-10-20).
        'crop-varieties/cassava-vc-5' => 'crop-varieties/cassava-psb-cv-10',
        // Farm news roundups renamed for their news (2026-11-18 URL audit): their old addresses chased a price
        // search (/blog/palay-price-philippines owns it) or shared no word with the title. Moved by migration 2026_11_18_120000.
        'blog/el-nino-visayas-fuel-palay-price-today-2026-10-11' => 'blog/el-nino-hits-visayas-farms-farm-news-2026-10-11',
        'blog/palay-rice-2026-10-13' => 'blog/fuel-rollback-cattle-imports-farm-news-2026-10-13',
        'blog/palay-rice-2026-10-14' => 'blog/el-nino-fuel-aid-solar-pumps-farm-news-2026-10-14',
        'blog/rice-palay-price-philippines-2026-10-18' => 'blog/typhoon-champi-fuel-pressures-farm-news-2026-10-18',
        'blog/palay-price-today-2026-10-19' => 'blog/typhoon-champi-super-el-nino-farm-news-2026-10-19',
        'blog/rice-palay-price-philippines-2026-10-21' => 'blog/el-nino-damage-livestock-imports-farm-news-2026-10-21',
        'blog/rice-palay-price-philippines-2026-10-22' => 'blog/super-typhoon-rosal-el-nino-farm-news-2026-10-22',
        'blog/palay-price-today-2026-10-23' => 'blog/buffer-stocks-cyclones-farm-news-2026-10-23',
        'blog/rice-palay-price-philippines-2026-10-24' => 'blog/diesel-hike-typhoon-rosal-farm-news-2026-10-24',
        'blog/rice-palay-price-philippines-2026-10-25' => 'blog/el-nino-pork-import-tariffs-farm-news-2026-10-25',
        'blog/rice-palay-price-philippines-2026-10-26' => 'blog/el-nino-losses-southern-rains-farm-news-2026-10-26',
        'blog/palay-price-today-2026-10-27' => 'blog/diesel-weak-peso-el-nino-farm-news-2026-10-27',
        'blog/fertilizer-price-philippines-2026-10-30' => 'blog/fertilizer-imports-el-nino-farm-news-2026-10-30',
        'blog/rice-palay-price-philippines-2026-10-31' => 'blog/calamity-in-109-areas-fuel-costs-farm-news-2026-10-31',
        'blog/rice-palay-price-philippines-2026-11-01' => 'blog/weak-peso-input-costs-farm-news-2026-11-01',
        'blog/rice-palay-price-philippines-2026-11-02' => 'blog/one-ton-bags-typhoon-watch-farm-news-2026-11-02',
        'blog/fertilizer-price-philippines-2026-11-03' => 'blog/el-nino-calamity-fertilizer-costs-farm-news-2026-11-03',
        'blog/rice-palay-price-philippines-2026-11-04' => 'blog/imports-storm-in-fa-watch-farm-news-2026-11-04',
        'blog/rice-palay-price-philippines-2026-11-05' => 'blog/el-nino-drought-p884m-cane-aid-farm-news-2026-11-05',
        'blog/palay-rice-2026-11-12' => 'blog/water-alerts-visayas-farm-news-2026-11-12',
    ];

    /** Where a page taken off the site sends its reader now, or null. */
    public static function movedTo(string $section, string $slug): ?string
    {
        $to = self::MOVED[$section . '/' . $slug] ?? null;
        if ($to === null) {
            return null;
        }
        [$s, $g] = explode('/', $to, 2);

        return self::url($s, $g);
    }

    /** Where a page that used to live under /problems lives now (or null). */
    public static function movedProblem(string $slug): ?AsSitePage
    {
        try {
            return AsSitePage::live()->whereIn('section', ['pests', 'diseases', 'weeds'])->where('slug', $slug)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * What a list of pages shows (cards, tiles, links): never the page body.
     * The body (blocks) and the seed copy (seedJson) are most of a row's
     * weight; a section of 46 pages read whole every request was the
     * heaviest thing a guide page did (2026-10-07, "slow pages").
     */
    public const LIST_COLUMNS = ['id', 'section', 'kind', 'slug', 'lang', 'category', 'title', 'metaTitle', 'excerpt', 'heroImage',
        'sortOrder', 'publishedAt', 'updated_at', 'created_at'];

    /**
     * A section's live pages, in order, for lists (no bodies: see
     * LIST_COLUMNS). Kept for ten minutes and dropped at every sync; a page
     * edited in the mother app shows in the lists within ten minutes (its own
     * page shows the edit at once).
     */
    public static function inSection(string $section): Collection
    {
        try {
            $rows = Cache::remember('site-pages:list:' . $section, 600, fn () => AsSitePage::live()->where('section', $section)
                ->orderBy('sortOrder')->orderBy('title')->get(self::LIST_COLUMNS)->map(fn ($p) => $p->getAttributes())->all());

            return collect($rows)->map(fn ($a) => (new AsSitePage())->setRawAttributes($a, true))->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * The home page's guides: the first few live pages of each reading section,
     * in their order, keyed by section. One query.
     */
    public static function homePicks(int $n = 5): array
    {
        try {
            $rows = AsSitePage::live()->whereIn('section', ['crops', 'pests', 'weeds', 'blog'])
                ->orderBy('sortOrder')->orderBy('title')
                ->get(['id', 'section', 'slug', 'lang', 'category', 'title', 'excerpt', 'heroImage']);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach (['crops', 'pests', 'weeds', 'blog'] as $s) {
            $pages = $rows->where('section', $s)->take($n)->values();
            if ($pages->isNotEmpty()) {
                $out[$s] = $pages;
            }
        }

        return $out;
    }

    /** Pages worth reading next: the same category first, then the section. */
    public static function related(AsSitePage $page, int $n = 4): Collection
    {
        $pool = self::inSection($page->section)->where('id', '!=', $page->id);
        $same = $pool->where('category', $page->category);

        return $same->concat($pool->where('category', '!=', $page->category))->take($n)->values();
    }

    /** A picture's address: a site path, or a full address (a mother upload). */
    public static function img(?string $src): ?string
    {
        $src = trim((string) $src);
        if ($src === '') {
            return null;
        }

        return preg_match('#^https?://#i', $src) ? $src : asset(ltrim($src, '/'));
    }

    /**
     * A picture's own width and height, [w, h], so the page keeps its room while it loads (2026-12-22). Null for a
     * picture on another address, which would have to be fetched to be measured.
     */
    public static function imgSize(?string $src): ?array
    {
        $src = trim((string) $src);
        if ($src === '' || preg_match('#^https?://#i', $src)) {
            return null;
        }
        $file = public_path(ltrim(strtok($src, '?'), '/'));
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size && $size[0] > 0 && $size[1] > 0 ? [$size[0], $size[1]] : null;
    }

    /**
     * The small icon of the newsroom a link goes to (NewsIconController), as a
     * path, so a page or an article stored with it names no host.
     */
    public static function newsIcon(string $link): string
    {
        $host = strtolower((string) preg_replace('/^www\./i', '', (string) parse_url($link, PHP_URL_HOST)));

        return '/news-icon/' . ($host !== '' ? $host : 'anee.io');
    }

    /**
     * A news roundup's line of newsrooms (NewsRoundup::build, 2026-10-16):
     * "**3 newsrooms, October 16.** Read it at [Inquirer](...), [...](...) and
     * [...](...)." as [lead words, [[name, url], ...]], or null when the
     * paragraph is anything else. Both readers draw it as icon chips.
     */
    public static function outletLine(string $para): ?array
    {
        if (! preg_match('/^\*\*(.+?)\*\*\s*Read it at\s+(.+)$/u', trim($para), $m)
            || ! preg_match_all('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/', $m[2], $links, PREG_SET_ORDER)) {
            return null;
        }

        return [rtrim($m[1], '.'), array_map(fn ($l) => [$l[1], $l[2]], $links)];
    }

    /** Minutes to read, at the pace of someone reading carefully. */
    public static function readMinutes(AsSitePage|array $page): int
    {
        return max(1, (int) round(self::wordCount($page) / 200));
    }

    public static function wordCount(AsSitePage|array $page): int
    {
        $p = $page instanceof AsSitePage ? $page->toArray() : $page;
        $text = ($p['excerpt'] ?? '') . ' ';
        foreach ((array) ($p['blocks'] ?? []) as $b) {
            $text .= ' ' . self::plainOf($b);
        }

        return str_word_count(strip_tags($text));
    }

    private static function plainOf(array $b): string
    {
        $out = [];
        // A callout's Taglish (textTl) is the same card in the other tab: a reader reads one of
        // the two, so the page's length (its reading time, its wordCount) counts the English.
        array_walk_recursive($b, function ($v, $k) use (&$out) {
            if (is_string($v) && ! in_array($k, ['type', 'url', 'src', 'tone', 'level', 'textTl'], true)) {
                $out[] = $v;
            }
        });

        return implode(' ', $out);
    }

    /** The H2s, for the page's table of contents. */
    public static function toc(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') === 'heading' && (int) ($b['level'] ?? 2) === 2 && trim((string) ($b['text'] ?? '')) !== '') {
                $out[] = ['id' => self::blockAnchor($b, $i), 'text' => (string) $b['text']];
            }
        }

        return $out;
    }

    /** A heading's anchor: its own `id` when the page gives one (a stable address, like a crop page's "zinc"), else its words and place. */
    public static function blockAnchor(array $b, int $i): string
    {
        $id = Str::slug((string) ($b['id'] ?? ''));

        return $id !== '' ? $id : self::anchor((string) ($b['text'] ?? ''), $i);
    }

    public static function anchor(string $text, int $i): string
    {
        return (Str::slug($text) ?: 'section') . '-' . $i;
    }

    /** The FAQ items, for FAQPage structured data. */
    public static function faq(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            if (($b['type'] ?? '') === 'faq') {
                foreach ((array) ($b['items'] ?? []) as $it) {
                    if (trim((string) ($it['q'] ?? '')) !== '' && trim((string) ($it['a'] ?? '')) !== '') {
                        $out[] = ['q' => (string) $it['q'], 'a' => self::plain((string) $it['a'])];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * The stored price line said as this visitor's price (2026-12-15): the pages were written with the offer's line
     * ("Plans start at PHP 195 a month, down from PHP 500 for a limited time."), and a visitor whose offer clock has run
     * out reads the regular price instead (Plans::line()), the one checkout would charge. Since 2026-12-16 the pages say
     * no "a month" (the owner: "remove it from the FAQ answers too"): the stored line, in either case and with or
     * without "a month", becomes Plans::line(), the Tagalog line drops "kada buwan" and "You pay by the month from any
     * bank" drops "by the month". The stored words stay as written; only what a reader sees changes.
     */
    public static function priced(?string $text): string
    {
        $text = (string) $text;
        if (stripos($text, 'lans start at PHP ') === false && ! str_contains($text, 'kada buwan') && stripos($text, 'pay by the month') === false) {
            return $text;
        }
        $text = (string) preg_replace_callback('/\b([Pp])lans start at PHP [\d,]+(?: a month)?, down from PHP [\d,]+ for a limited time(\.?)/', function ($m) {
            $line = Plans::line(true);
            $line = $m[2] === '.' ? $line : rtrim($line, '.');   // a table cell keeps its own end

            return $m[1] === 'p' ? lcfirst($line) : $line;
        }, $text);
        $text = (string) preg_replace('/(Nagsisimula ang mga plano? sa PHP [\d,]+) kada buwan\b/', '$1', $text);

        return (string) preg_replace('/\b([Yy]ou) pay by the month (from any bank)/', '$1 pay $2', $text);
    }

    /**
     * A line of text as safe HTML: escaped first, then **bold** and
     * [label](address) links. An address on this site stays in the tab; one
     * elsewhere opens a new one and passes nothing on.
     */
    public static function inline(?string $text): string
    {
        $s = e(self::priced($text));
        $s = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s);

        return preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $url = html_entity_decode($m[2], ENT_QUOTES);
            if (preg_match('#^https?://#i', $url)) {
                $own = str_contains(parse_url($url, PHP_URL_HOST) ?? '', parse_url(url('/'), PHP_URL_HOST) ?? '###');

                return '<a href="' . e($url) . '"' . ($own ? '' : ' target="_blank" rel="noopener"') . '>' . $m[1] . '</a>';
            }
            if (! str_starts_with($url, '/') && ! str_starts_with($url, '#')) {
                return $m[1];   // nothing but our own paths and real web addresses
            }

            return '<a href="' . e(str_starts_with($url, '/') ? self::ownUrl($url) : $url) . '">' . $m[1] . '</a>';
        }, $s);
    }

    /**
     * One of our own paths as a full address, with a page that moved (MOVED)
     * linked at its new address. Stored words keep the old one: a roundup's
     * "Read next" still named /blog/palay-price-today-2026-10-23 after the
     * 2026-11-18 renames, so readers and crawlers went through a redirect
     * (2026-12-01 crawl: seven such links).
     */
    public static function ownUrl(string $path): string
    {
        if (preg_match('#^/([a-z0-9-]+)/([a-z0-9-]+)/?([?\#].*)?$#i', $path, $m)
            && ($to = self::movedTo(strtolower($m[1]), strtolower($m[2])))) {
            return $to . ($m[3] ?? '');
        }

        return url($path);
    }

    /** The same line with the markup taken back out. */
    public static function plain(?string $text): string
    {
        $s = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', self::priced($text));

        return str_replace('**', '', $s);
    }

    /** Paragraphs from a text block: a blank line starts the next one. */
    public static function paragraphs(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', (string) $text) ?: []), fn ($p) => $p !== ''));
    }

    /** Links in the site footer: a few from each section, cached for an hour. */
    public static function footerLinks(): array
    {
        try {
            return Cache::remember('site-pages:footer', 3600, function () {
                $pick = fn (string $section, int $n) => AsSitePage::live()->where('section', $section)
                    ->orderBy('sortOrder')->orderBy('id')->limit($n)->get(['section', 'slug', 'title', 'metaTitle'])
                    ->map(fn ($p) => ['url' => self::url($p->section, $p->slug), 'label' => self::shortTitle($p)])->all();

                return ['crops' => $pick('crops', 6), 'pests' => $pick('pests', 6), 'weeds' => $pick('weeds', 6), 'blog' => $pick('blog', 6)];
            });
        } catch (\Throwable $e) {
            return ['crops' => [], 'pests' => [], 'weeds' => [], 'blog' => []];
        }
    }

    /** A title short enough for a menu: up to its colon. */
    public static function shortTitle(AsSitePage $p): string
    {
        $t = (string) $p->title;

        return trim(Str::before($t, ':')) ?: $t;
    }

    public static function forgetCaches(): void
    {
        Cache::forget('site-pages:footer');
        foreach (array_keys(self::SECTIONS) as $section) {
            Cache::forget('site-pages:list:' . $section);
        }
        Cache::forget('site-pages:list:features');
        Cache::forget('site-pages:list:questions');
        // the farmers' questions placed on the guides, and the word weights they are placed by (PageExtras)
        Cache::forget('page-extras:questions');
        Cache::forget('page-extras:weights');
    }

    // ------------------------------------------------------------------
    // The shipped pages
    // ------------------------------------------------------------------

    /**
     * Load database/site-pages/*\/*.json into the table.
     *
     * A page that is not there yet is created. A page nobody has edited in the
     * mother app (editedAt empty) is brought up to the file's version. A page
     * someone edited keeps their version, and only its seedJson is refreshed,
     * so "put it back" in the mother app restores the newest shipped one.
     *
     * @return array{created: int, updated: int, kept: int}
     */
    public static function sync(?string $dir = null): array
    {
        $dir ??= database_path('site-pages');
        $counts = ['created' => 0, 'updated' => 0, 'kept' => 0];
        $order = [];
        foreach (glob($dir . '/*/*.json') ?: [] as $file) {
            $json = file_get_contents($file);
            $p = json_decode((string) $json, true);
            if (! is_array($p) || empty($p['section']) || empty($p['slug']) || ! isset(self::SECTIONS[$p['section']])) {
                continue;
            }
            $hash = sha1($json);
            $order[$p['section']] = ($order[$p['section']] ?? 0) + 1;
            $fields = self::fieldsFromSeed($p) + ['seedHash' => $hash, 'seedJson' => $json];
            // A file's sortOrder (the pages ranked by the searches they
            // answer) places it in its section; the builder never sets one.
            $place = isset($p['sortOrder']) ? ['sortOrder' => (int) $p['sortOrder']] : [];
            $fields += $place;
            $row = AsSitePage::where('section', $p['section'])->where('slug', $p['slug'])->first();
            if (! $row) {
                AsSitePage::create($fields + [
                    'status' => 'published',
                    'publishedAt' => now(),
                    'sortOrder' => $order[$p['section']] * 10,
                    'deleteStatus' => 1,
                ]);
                $counts['created']++;
            } elseif ($row->editedAt === null) {
                if ($row->seedHash !== $hash) {
                    $row->update($fields);
                    $counts['updated']++;
                }
            } else {
                $row->update(['seedHash' => $hash, 'seedJson' => $json] + $place);
                $counts['kept']++;
            }
        }
        self::forgetCaches();
        // The Tech Blog's articles follow the pages.
        try {
            TechBlog::sync();
        } catch (\Throwable $e) {
            report($e);
        }

        return $counts;
    }

    /** The row fields a shipped file sets. */
    public static function fieldsFromSeed(array $p): array
    {
        return [
            'section' => $p['section'],
            'slug' => $p['slug'],
            'lang' => $p['lang'] ?? 'en',
            'category' => $p['category'] ?? null,
            'title' => $p['title'] ?? $p['slug'],
            'metaTitle' => $p['metaTitle'] ?? null,
            'metaDescription' => $p['metaDescription'] ?? null,
            'focusKeyword' => $p['focusKeyword'] ?? null,
            'keywords' => $p['keywords'] ?? [],
            'excerpt' => $p['excerpt'] ?? null,
            'heroImage' => $p['heroImage'] ?? null,
            'blocks' => $p['blocks'] ?? [],
        ];
    }
}
