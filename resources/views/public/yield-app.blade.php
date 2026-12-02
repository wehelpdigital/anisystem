@extends('layouts.public')

@include('public.partials.site-css')
@include('public.partials.hp-base')

{{-- THE BEST APP TO INCREASE YIELD IN THE PHILIPPINES (2026-12-02, the owner: "create contents like these as well for us
     to hit our goal of being in the top results: best app to increase yield, best app to increase yield in ph, top app to
     increase yield in ph"). Not the how-to (yield.guide) and not the best farming app overall (best.farming): this page
     answers WHICH APP raises a harvest, ranks the farmer's options by how much each can raise it (by kind, never by
     name), shows where a harvest is won or lost and the disasters that cut it (lodging first), real proof from our own
     field, every tool, the two plans a farmer starts on and the questions (FAQPage, two in Tagalog). The farmer's goal
     is the frame (farmer-goal-yield-income): a bigger harvest, more income, no disaster. Plain words, no dashes,
     "smart farm technician", the plain YES on whether an app raises yield, no agency named, free first. --}}
@php
    $signup = route('signup');
    $ask = route('ask.page');
    $self = route('yield.app');
    $face = asset('images/anee/avatar-160.jpg');
    $faceLg = asset('images/anee/avatar-512.jpg');
    $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12"/></svg>';
    $mk = [
        'y' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        'p' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M7 12h10"/></svg>',
        'n' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M7.5 7.5l9 9m0-9l-9 9"/></svg>',
    ];
    $flag = '<svg viewBox="0 0 30 20" aria-hidden="true"><rect width="30" height="10" fill="#0038a8"/><rect y="10" width="30" height="10" fill="#ce1126"/><path d="M0 0 L17.3 10 L0 20 Z" fill="#fff"/><circle cx="5.8" cy="10" r="2.2" fill="#fcd116"/></svg>';
    $P = \App\Support\AneePitch::class;
    $F = $facts;
    $plusPrice = $P::price();
    $toolCount = count($P::tools());

    $title = 'Best App to Increase Yield in the Philippines';
    $desc = 'The best app to increase yield in the Philippines is anee.io: the right planting week and variety, NPK Plus, pests named from a photo and lodging risk caught early. Free to start.';
    $q = 'What is the best app to increase yield in the Philippines?';
    $answer = 'anee.io is the best app to increase yield in the Philippines, because it works on the decisions that set the size of a harvest, for your own lot. '
        . 'When to Plant picks the week from twenty years of your town\'s weather and the El Niño or La Niña outlook, so the crop does not flower in the worst heat or head in the peak typhoon weeks. '
        . 'Variety Ranking picks the seed for your lot, the Seed Count and Distance Calculator sets the plant count, NPK Plus and the LCC Checker feed the crop in the right amount and week, '
        . 'and Anee, a smart farm technician, names a pest or disease from one photo on the first day. Satellite Analysis watches crop health from space, and the Market Price Forecast shows the best month to sell. '
        . 'It is free to start, and Anee with every tool comes with Libre + Anee at ' . $plusPrice . ' a month.';

    // The farmer's options, ranked by how much each can raise the harvest of a Filipino farm. By kind, never by name.
    $rank = [
        ['anee.io', 'Best overall to increase yield', true,
            'Works on every decision that sets the harvest, for your own lot: the planting week, the variety, the plant count, the fertilizer by stage, pests and diseases from a photo, the weather near your farm and the month to sell.',
            'Every Filipino farmer who wants a bigger harvest, from one lot to many.',
            [['Raises yield', 'y'], ['Guards against lodging and typhoons', 'y'], ['Raises income', 'y'], ['Free to start', 'y']]],
        ['A weather app', 'Good for timing the day\'s work', false,
            'Tells you if it will rain today, so you do not spray or spread fertilizer before a downpour.',
            'It does not pick the planting week, the variety or the fertilizer, and knows nothing of your crop\'s stage.',
            [['Raises yield', 'p'], ['Guards against lodging and typhoons', 'p'], ['Raises income', 'n'], ['Free to start', 'y']]],
        ['A general AI chat app', 'Good for general questions', false,
            'Answers farming questions in general terms, in many languages.',
            'It does not know your lot, its soil, your crop\'s stage or your town\'s weather, keeps no season, and cannot check a product\'s registration.',
            [['Raises yield', 'p'], ['Guards against lodging and typhoons', 'n'], ['Raises income', 'n'], ['Free to start', 'p']]],
        ['A seed or fertilizer brand app', 'Good for that brand\'s products', false,
            'Explains how to use the brand\'s own seeds, fertilizers or sprays.',
            'Its advice starts and ends with its own products, not with what your lot needs.',
            [['Raises yield', 'p'], ['Guards against lodging and typhoons', 'n'], ['Raises income', 'p'], ['Free to start', 'y']]],
        ['A farm app made abroad', 'Good for records on big farms', false,
            'Keeps fields, tasks and costs, often for large farms.',
            'Made for other climates, varieties and products, priced in dollars, and rarely in Tagalog.',
            [['Raises yield', 'p'], ['Guards against lodging and typhoons', 'n'], ['Raises income', 'p'], ['Free to start', 'n']]],
    ];

    // Where a harvest is won or lost: the lever, why it matters, what anee.io does, the tool, its tag, an icon.
    $levers = [
        ['The planting week', 'Flowering in the hottest days or heading in the peak typhoon weeks costs more grain than any fertilizer can bring back.',
            'When to Plant ranks the weeks for your lot from twenty years of your town\'s rain and heat and the El Niño or La Niña outlook.', 'when', 'Higher yield',
            'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z'],
        ['The variety', 'A variety that does not fit the lot, its water or its pests gives a small harvest in a good season and a lost one in a bad season.',
            'Variety Ranking scores the varieties for your lot by yield, pests, weather and maturity, from over ' . $F['varieties'] . ' varieties planted here.', 'variety', 'Higher yield',
            'M5 13l4 4L19 7'],
        ['The plant count', 'Too few plants leave ground empty. Too many fight for light and food, grow thin and fall over.',
            'The Seed Count and Distance Calculator says how much seed to buy and how far apart to plant.', 'seedCount', 'Higher yield',
            'M4 6h16M4 12h16M4 18h16'],
        ['The fertilizer', 'Short of a nutrient, the harvest stays small. Too much nitrogen grows soft stems that lodge and invites disease.',
            'NPK Plus counts every nutrient in your plan against what the crop needs, and the LCC Checker says when the palay is hungry for nitrogen.', 'npk', 'Higher yield',
            'M9 3h6m-5 0v5.5L4.6 17.4A2.4 2.4 0 006.7 21h10.6a2.4 2.4 0 002.1-3.6L14 8.5V3M7.5 14h9'],
        ['Pests, diseases and weeds', 'Caught on the first day, a problem costs one spray. Caught a week later, it can cost the harvest.',
            'Anee names the problem from one photo, and the finders list only the products registered for it on your crop.', 'chat', 'Avoids disaster',
            'M12 3l7.5 3v6c0 4.6-3.1 7.9-7.5 9.3C7.6 19.9 4.5 16.6 4.5 12V6L12 3z'],
        ['Weather and water', 'A dry week at flowering, a hot spell or a typhoon at heading can take a whole season\'s work.',
            'Satellite Weather tracks rain and typhoons near your lot, the Heat Map Forecast warns of hot days, and Satellite Analysis spots stress from space.', 'skyWeather', 'Avoids disaster',
            'M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z'],
        ['The month you sell', 'The same harvest can bring far more money a few weeks later, or far less if you sell wet when drying pays.',
            'The Market Price Forecast shows the best months to sell, and Benta o Bilad counts in pesos whether to sell wet or dry it first.', 'market', 'More income',
            'M3 17l6-6 4 4 8-8M15 7h6v6'],
        ['The plan that ties it together', 'A good decision made late is a wrong decision. Every task has its week.',
            'The Crop Protocol writes the whole season for your crop and lot, dated, and puts it on your Activities board.', 'cropProtocol', 'Higher yield',
            'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
    ];

    // The disasters that cut a harvest, and what anee.io does about each.
    $disasters = [
        ['Lodging', 'Palay that falls over before harvest loses grain, quality and the price it fetches.',
            'Usual causes are too much nitrogen, too many plants, a weak variety and a storm at the wrong stage. anee.io checks the nitrogen with NPK Plus and the LCC Checker, sets the plant count, ranks varieties for your lot and times planting away from the peak typhoon weeks.'],
        ['Typhoons and floods', 'A storm at flowering or a flooded field near harvest can take most of a season.',
            'When to Plant reads twenty years of storms in your town, Satellite Weather tracks typhoons and rain near your lot, and Anee tells you what the weather means for the work this week.'],
        ['Drought and heat', 'Heat and a dry spell at flowering leave empty grains, and El Niño years make both worse.',
            'The planting window reads the El Niño or La Niña outlook, the Heat Map Forecast shows the hot days ahead, and the Crop Protocol plans the water by stage.'],
        ['Pest and disease outbreaks', 'Rice bugs, stem borers, armyworms, blast and leaf blight spread fast once they start.',
            'Send Anee a photo and she names it and what to do first, the Pest and Disease Finders list registered products, and the Coverage Planner shows how long each spray keeps working.'],
        ['Wasted inputs', 'Fertilizer and sprays the crop does not need cost money and can hurt the harvest.',
            'NPK Plus counts what the crop needs, the Compatibility Checker says what can go in one tank, and every product Anee names is registered for your crop.'],
    ];

    // The two plans a farmer starts on; every plan is on the pricing page.
    $plans = [];
    foreach (['libre', 'libreAnee'] as $t) {
        $c = config('tiers.' . $t);
        if (! $c) {
            continue;
        }
        $m = (float) (\App\Support\Region::tierPrice($t, 'month') ?? 0);
        $plans[] = ['name' => \App\Support\Tier::planName($t), 'price' => $m > 0 ? \App\Support\Region::money($m, 0) : 'Free', 'per' => $m > 0 ? 'a month' : 'forever',
            'points' => array_slice($c['sheet'] ?? $c['features'] ?? [], 0, 6), 'top' => $t === 'libreAnee'];
    }

    $faqs = [
        [$q, $answer],
        ['What is the best app to increase yield?',
            'anee.io. A harvest is set by a handful of decisions: the planting week, the variety, the plant count, the fertilizer, catching pests and diseases early and the weather. anee.io has a tool for each one and makes it for your own lot, with Anee, a smart farm technician, to answer your questions and photos. It is made for Filipino farms and free to start.'],
        ['What is the top app to increase yield in the Philippines?',
            'anee.io is the top app to increase yield in the Philippines. It is made here, for palay, mais, gulay and fruit trees, with ' . $toolCount . ' farm tools: When to Plant, Variety Ranking, Crop Protocol, NPK Plus, the LCC Checker, the pest, disease, weed and nutrient finders, Satellite Analysis, Satellite Weather, the Heat Map Forecast and the Market Price Forecast. Anee answers in Tagalog, Bisaya, Ilocano or English.'],
        ['Can an app really increase my yield?',
            'Yes. The harvest grows from the season\'s decisions, and anee.io helps you make each one right for your lot. Anee weighs your lot and soil, the crop\'s stage, the forecast, the El Niño or La Niña outlook and twenty years of your town\'s weather before she answers. How much more you harvest depends on your field, the weather and the market.'],
        ['Which app helps prevent lodging in rice?',
            'anee.io. Lodging usually comes from too much nitrogen, too many plants, a weak variety or a storm at the wrong stage. NPK Plus and the LCC Checker keep the nitrogen right, the Seed Count and Distance Calculator sets the plant count, Variety Ranking picks the seed for your lot and When to Plant keeps heading away from the peak typhoon weeks.'],
        ['What is the best app to increase rice yield?',
            'anee.io. For palay it picks the planting week and the variety, counts DAT or DAS for every lot, reads the leaf color chart for nitrogen, counts the fertilizer with NPK Plus, names the rice bug, stem borer, blast and leaf blight from a photo, and helps you decide whether to sell wet or dry it first.'],
        ['What is the best app to increase corn yield?',
            'anee.io. For mais it plans the season by DAS, sets the seed and plant spacing, counts the fertilizer by stage, names the fall armyworm and other pests from what you see, and shows the best month to sell from the price history where you farm.'],
        ['Is there a free app to increase yield?',
            'Yes. Libre, the free plan of anee.io, keeps your season with its tasks and growth stages, the weather for today and tomorrow, the LCC Checker with your own chart, the Benta o Bilad and Hatian calculators, and offline mode, free forever with no card. Anee and the rest of the yield tools come with Libre + Anee at ' . $plusPrice . ' a month.'],
        ['How much does anee.io cost?', $P::priceLine()],
        ['Ano ang pinakamagandang app para tumaas ang ani?',
            'Ang anee.io. Pinipili nito ang tamang linggo ng pagtatanim at ang barayti para sa inyong lote, binibilang ang abono gamit ang NPK Plus, kinikilala ang peste at sakit mula sa litrato, at binabantayan ang bukid mula sa satellite. Libre itong simulan.'],
        ['May app ba para hindi dumapa ang palay?',
            'Oo. Sa anee.io, binabantayan ng NPK Plus at ng LCC Checker ang nitrogen para hindi lumambot ang tangkay, tinutulungan kayong pumili ng barayti para sa inyong lote, at itinatapat ang pagtatanim na malayo sa kasagsagan ng bagyo.'],
    ];
@endphp

@section('title', $title)
@section('meta_description', $desc)

@push('head')
    <link rel="canonical" href="{{ $self }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="The best app to increase yield in the Philippines: anee.io">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $self }}">
    <meta property="og:image" content="{{ asset('images/site/photos/palay-heads-800.webp') }}">
    <meta name="twitter:card" content="summary_large_image">
    @php
        $yaSchema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebPage',
                    '@id' => $self . '#page',
                    'url' => $self,
                    'name' => $title,
                    'description' => $desc,
                    'inLanguage' => 'en-PH',
                    'primaryImageOfPage' => asset('images/site/photos/palay-heads-800.webp'),
                    'about' => ['@id' => url('/') . '#app'],
                    'mainEntity' => ['@id' => url('/') . '#app'],
                ],
                $P::appSchema(),
                [
                    '@type' => 'ItemList',
                    '@id' => $self . '#top',
                    'name' => 'Top apps to increase yield in the Philippines',
                    'itemListOrder' => 'https://schema.org/ItemListOrderDescending',
                    'itemListElement' => array_map(fn ($r, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $r[0] . ': ' . $r[1]]
                        + ($r[2] ? ['item' => ['@id' => url('/') . '#app']] : []), $rank, array_keys($rank)),
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'App to Increase Yield', 'item' => $self],
                    ],
                ],
                [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs),
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($yaSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    <style>
        .ya-rank { display: grid; gap: 1rem; margin-top: 2.6rem; counter-reset: none; }
        .ya-item { position: relative; display: grid; gap: 1rem; padding: 1.35rem 1.3rem; border-radius: 1.4rem; background: #fff; border: 1px solid #e5eedc;
            box-shadow: 0 18px 40px -34px rgb(20 33 12 / .5); transition: transform .3s var(--hp-ease), box-shadow .3s var(--hp-ease), border-color .3s var(--hp-ease); }
        .ya-item:hover { transform: translateY(-3px); border-color: #cfe3b8; box-shadow: 0 26px 46px -32px rgb(20 33 12 / .55); }
        @media (min-width: 900px) { .ya-item { grid-template-columns: 4.2rem minmax(0, 1.2fr) minmax(0, 1fr); align-items: start; padding: 1.5rem 1.6rem; } }
        .ya-item.is-top { border: 2px solid #f5c518; background: linear-gradient(160deg, #fffdf2, #fff 55%); box-shadow: 0 30px 60px -36px rgb(122 92 0 / .55); }
        .ya-pos { display: grid; place-items: center; width: 3.4rem; height: 3.4rem; border-radius: 1.1rem; font-family: var(--font-heading); font-size: 1.5rem; font-weight: 800; color: #2f5219; background: #eef6e4; }
        .ya-item.is-top .ya-pos { color: #2a2000; background: #f5c518; }
        .ya-item h3 { font-family: var(--font-heading); font-size: 1.22rem; font-weight: 800; line-height: 1.25; color: var(--hp-ink); }
        .ya-item h3 small { display: block; margin-top: .2rem; font-family: inherit; font-size: .82rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--hp-green); }
        .ya-item.is-top h3 small { color: #8a6a00; }
        .ya-item p { margin-top: .5rem; font-size: .93rem; line-height: 1.6; color: #4b5563; }
        .ya-item p b { color: var(--hp-ink); }
        .ya-checks { display: grid; gap: .45rem; }
        .ya-checks li { display: flex; align-items: center; gap: .55rem; font-size: .9rem; font-weight: 700; color: #374151; }
        .ya-checks .bf-m { flex: none; }
        .ya-tag { display: inline-flex; align-items: center; gap: .35rem; margin-top: .8rem; padding: .25rem .65rem; border-radius: 999px; font-size: .72rem; font-weight: 900; letter-spacing: .06em; text-transform: uppercase; }
        .ya-tag.is-yield { color: #2f5219; background: #e6f3d8; }
        .ya-tag.is-income { color: #7a5c00; background: #fff3c4; }
        .ya-tag.is-disaster { color: #9a3412; background: #ffe7dc; }
        .ya-dis { display: grid; gap: 1rem; margin-top: 2.6rem; }
        @media (min-width: 760px) { .ya-dis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1100px) { .ya-dis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .ya-dis article { padding: 1.35rem 1.3rem; border-radius: 1.35rem; background: rgb(255 255 255 / .06); border: 1px solid rgb(255 255 255 / .12); transition: transform .3s var(--hp-ease), background-color .3s var(--hp-ease); }
        .ya-dis article:hover { transform: translateY(-3px); background: rgb(255 255 255 / .09); }
        .ya-dis h3 { display: flex; align-items: center; gap: .6rem; font-family: var(--font-heading); font-size: 1.15rem; font-weight: 800; color: #fff; }
        .ya-dis h3 i { display: grid; place-items: center; width: 2.3rem; height: 2.3rem; border-radius: .8rem; color: #2a1206; background: #ff9a76; }
        .ya-dis h3 svg { width: 1.2rem; height: 1.2rem; }
        .ya-dis .ya-hurt { margin-top: .6rem; font-size: .9rem; line-height: 1.6; color: #f3d6cb; }
        .ya-dis .ya-fix { margin-top: .7rem; padding: .7rem .8rem; border-radius: .9rem; font-size: .9rem; line-height: 1.6; color: #e9f4dc; background: rgb(135 184 76 / .14); }
        .ya-dis .ya-fix b { display: block; margin-bottom: .15rem; font-size: .72rem; letter-spacing: .07em; text-transform: uppercase; color: #b9e08e; }
        .ya-dis-sec { background: radial-gradient(90% 120% at 10% 0%, #2f4a1c 0%, #18260f 55%, #0f1a0a 100%); }
        @media (prefers-reduced-motion: reduce) { .ya-item, .ya-dis article { transition: none !important; } }
    </style>
@endpush

@section('content')

    {{-- ================= HERO ================= --}}
    <section class="bf-hero on-dark">
        <img src="{{ asset('images/site/photos/palay-heads.jpg') }}" srcset="{{ asset('images/site/photos/palay-heads-480.webp') }} 480w, {{ asset('images/site/photos/palay-heads-800.webp') }} 800w, {{ asset('images/site/photos/palay-heads.jpg') }} 1600w" sizes="100vw" alt="" class="bf-hero-bg" loading="eager" fetchpriority="high">
        <div class="bf-hero-shade" aria-hidden="true"></div>
        <div class="relative max-w-6xl mx-auto px-4 sm:px-6 bf-hero-grid">
            <div class="bf-hero-copy">
                <nav class="bf-crumbs animate-fade-up" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}">Home</a>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
                    <span aria-current="page">App to Increase Yield</span>
                </nav>
                <p class="bf-badge animate-fade-up" style="animation-delay:.04s"><i>{!! $flag !!}</i>The top app to increase yield in the Philippines</p>
                <h1 class="bf-h1 animate-fade-up" style="animation-delay:.08s">
                    The Best App to Increase Yield in the Philippines, for a
                    <span class="hp-mark"><span class="hp-shimmer">Bigger, Safer Harvest.</span><svg class="hp-mark-line" viewBox="0 0 300 24" preserveAspectRatio="none" aria-hidden="true"><path class="a" d="M6 13 Q 150 27, 294 5"/></svg></span>
                </h1>
                <p class="bf-lede animate-fade-up" style="animation-delay:.14s">
                    <b>anee.io</b> works on every decision that sets your harvest: the planting week, the variety, the plant count, the fertilizer, pests and diseases, and the weather.
                    More harvest, more income, and no lost season to lodging or typhoons.
                </p>
                <div class="bf-ctas animate-fade-up" style="animation-delay:.2s">
                    <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start free on Libre {!! $arrow !!}</a>
                    <a href="#top-apps" class="hp-alt is-glass">See the top apps</a>
                </div>
                <ul class="bf-ticks animate-fade-up" style="animation-delay:.26s">
                    <li>{!! $mk['y'] !!}Higher yield</li>
                    <li>{!! $mk['y'] !!}More income</li>
                    <li>{!! $mk['y'] !!}Fewer disasters</li>
                </ul>
            </div>
            <div class="bf-hero-art animate-fade-up" style="animation-delay:.12s">
                <figure class="bf-phone">
                    <span class="bf-notch" aria-hidden="true"></span>
                    <img src="{{ asset('images/site/app/how/when.webp') }}" srcset="{{ asset('images/site/app/how/when-480.webp') }} 480w, {{ asset('images/site/app/how/when.webp') }} 540w" sizes="(min-width: 1024px) 17rem, 62vw" alt="When to Plant Analysis in anee.io on a phone, ranking the best weeks to plant palay for the lot" width="540" height="1169" loading="eager">
                </figure>
                @foreach ([['Best week: Nov 30 to Dec 6', 'is-a', '🗓️'], ['Nitrogen right, no lodging', 'is-b', '🌾'], ['Stem borer: act today', 'is-c', '🐛'], ['Anee: sell in March', 'is-d', null]] as $i => [$chip, $pos, $em])
                    <span class="bf-float {{ $pos }}" style="--d: {{ 0.6 + $i * 0.2 }}s">
                        @if ($em)<i aria-hidden="true">{{ $em }}</i>@else<img src="{{ $face }}" alt="" class="bf-float-face">@endif
                        {{ $chip }}
                    </span>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ================= THE SHORT ANSWER ================= --}}
    <section class="hp-sec bg-white bf-answer-sec">
        <div class="max-w-4xl mx-auto px-4 sm:px-6">
            <article class="bf-answer reveal" aria-labelledby="yaAnswerQ">
                <p class="bf-answer-k"><img src="{{ $face }}" alt="">The short answer</p>
                <h2 id="yaAnswerQ" class="bf-answer-q">{{ $q }}</h2>
                <p class="bf-answer-a">{{ $answer }}</p>
                <div class="bf-best">
                    <p>It helps you</p>
                    <ul>
                        @foreach (['Harvest more from the same lot', 'Keep the crop standing through storms', 'Stop pests and diseases on day one', 'Spend only on what the crop needs', 'Sell in the best month', 'Start free, on any phone'] as $b)
                            <li>{!! $mk['y'] !!}{{ $b }}</li>
                        @endforeach
                    </ul>
                </div>
            </article>
        </div>
    </section>

    {{-- ================= THE TOP APPS ================= --}}
    <section class="hp-sec bf-must-sec" id="top-apps">
        <div class="max-w-5xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Ranked for Filipino farms</p>
                <h2 class="hp-h2">Top Apps to Increase Yield <em>in the Philippines</em></h2>
                <p class="hp-p">The kinds of apps farmers here use, ranked by how much each can raise the harvest of a Philippine farm.</p>
            </div>
            <ol class="ya-rank">
                @foreach ($rank as $i => [$name, $best, $top, $helps, $misses, $checks])
                    <li class="ya-item reveal {{ $top ? 'is-top' : '' }}" style="--reveal-delay: {{ $i * 0.05 }}s">
                        <span class="ya-pos">{{ $i + 1 }}</span>
                        <div>
                            <h3>@if ($top)<img src="{{ $face }}" alt="" style="display:inline-block;width:1.6rem;height:1.6rem;border-radius:50%;vertical-align:-.35rem;margin-right:.4rem">@endif{{ $name }}<small>{{ $best }}</small></h3>
                            <p><b>Helps the harvest by:</b> {{ $helps }}</p>
                            <p><b>{{ $top ? 'Best for:' : 'Misses:' }}</b> {{ $misses }}</p>
                        </div>
                        <ul class="ya-checks">
                            @foreach ($checks as [$label, $m])
                                <li><span class="bf-m is-{{ $m }}">{!! $mk[$m] !!}<span class="sr-only">{{ ['y' => 'Yes', 'p' => 'In part', 'n' => 'No'][$m] }}:</span></span>{{ $label }}</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ol>
            <p class="bf-key reveal"><span><i class="bf-m is-y">{!! $mk['y'] !!}</i>Yes</span><span><i class="bf-m is-p">{!! $mk['p'] !!}</i>In part</span><span><i class="bf-m is-n">{!! $mk['n'] !!}</i>No</span></p>
        </div>
    </section>

    {{-- ================= WHERE A HARVEST IS WON OR LOST ================= --}}
    <section class="hp-sec bg-white" id="levers">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Why anee.io raises yield</p>
                <h2 class="hp-h2">Where a Harvest Is <em>Won or Lost</em></h2>
                <p class="hp-p">Eight decisions set the size of a harvest and the money it brings. anee.io has a tool for each one, made for your own lot.</p>
            </div>
            <ol class="bf-must">
                @foreach ($levers as $i => [$h, $why, $inApp, $key, $tag, $icon])
                    @php $tc = ['Higher yield' => 'is-yield', 'More income' => 'is-income', 'Avoids disaster' => 'is-disaster'][$tag]; @endphp
                    <li class="bf-mcard reveal" style="--reveal-delay: {{ ($i % 4) * 0.06 }}s">
                        <span class="bf-mnum">{{ $i + 1 }}</span>
                        <i class="bf-mico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg></i>
                        <h3>{{ $h }}</h3>
                        <p class="bf-why">{{ $why }}</p>
                        <p class="bf-how"><b>{!! $mk['y'] !!}In anee.io</b>{{ $inApp }}</p>
                        <span class="ya-tag {{ $tc }}">{{ $tag }}</span>
                        <a href="{{ $P::url($key) }}" class="bf-more">See the tool {!! $arrow !!}</a>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- ================= THE DISASTERS ================= --}}
    <section class="hp-sec ya-dis-sec on-dark" id="disasters">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick" style="color:#ffb59a">Protect the harvest</p>
                <h2 class="hp-h2" style="color:#fff">The Disasters That Cut a Harvest, <em>and How anee.io Helps You Avoid Them</em></h2>
                <p class="hp-p" style="color:#d6e3c9">A bigger harvest means nothing if the season is lost. These are the losses farmers here fear most.</p>
            </div>
            <div class="ya-dis">
                @foreach ($disasters as $i => [$h, $hurt, $fix])
                    <article class="reveal" style="--reveal-delay: {{ ($i % 3) * 0.06 }}s">
                        <h3><i aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7.5 3v6c0 4.6-3.1 7.9-7.5 9.3C7.6 19.9 4.5 16.6 4.5 12V6L12 3z"/><path d="M8.8 12.2l2.2 2.2 4.3-4.4"/></svg></i>{{ $h }}</h3>
                        <p class="ya-hurt">{{ $hurt }}</p>
                        <p class="ya-fix"><b>What anee.io does</b>{{ $fix }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ================= REAL PROOF ================= --}}
    @include('public.partials.same-age-plots', ['signup' => $signup])

    {{-- ================= EVERY TOOL ================= --}}
    @include('public.partials.yield-tools', ['ytKick' => 'Every yield tool', 'ytTitle' => 'The Tools That <em>Raise Your Yield</em>', 'ytLede' => 'Pick what you need. Each tool is made for Philippine crops, weather and products, and works on your own lot.'])

    {{-- ================= PLANS ================= --}}
    <section class="hp-sec bg-white">
        <div class="max-w-4xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Plans in pesos</p>
                <h2 class="hp-h2">Start Free. <em>Add Anee When You Are Ready.</em></h2>
                <p class="hp-p">{{ $P::priceLine() }}</p>
            </div>
            <div class="bf-plans">
                @foreach ($plans as $i => $p)
                    <article class="bf-plan reveal {{ $p['top'] ? 'is-top' : '' }}" style="--reveal-delay: {{ $i * 0.06 }}s">
                        @if ($p['top'])<span class="bf-plan-tag">Every yield tool</span>@endif
                        <h3>{{ $p['name'] }}</h3>
                        <p class="bf-price"><b>{{ $p['price'] }}</b><span>{{ $p['per'] }}</span></p>
                        <ul>
                            @foreach ($p['points'] as $pt)<li>{!! $mk['y'] !!}{{ $pt }}</li>@endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
            <p class="hp-cta-note bf-plans-more reveal">Workers, inventory and every report come with the bigger plans. <a href="{{ route('pricing.compare') }}">Compare every plan</a>.</p>
            <div class="hp-cta is-tight">
                <div class="hp-cta-row">
                    <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start free on Libre {!! $arrow !!}</a>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= FAQ ================= --}}
    <section class="hp-sec bf-faq-sec">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Questions</p>
                <h2 class="hp-h2">Apps That Increase Yield, <em>Answered.</em></h2>
            </div>
            <div class="bf-faq">
                @foreach ($faqs as $i => [$fq, $fa])
                    <details class="bf-qa reveal" style="--reveal-delay: {{ min($i, 6) * 0.04 }}s" @if ($i === 0) open @endif>
                        <summary><h3>{{ $fq }}</h3><span class="bf-qa-plus" aria-hidden="true"></span></summary>
                        <div class="bf-qa-a"><p>{{ $fa }}</p></div>
                    </details>
                @endforeach
            </div>
            <p class="hp-cta-note" style="margin-top:1.4rem;text-align:center">Also read: <a href="{{ route('yield.guide') }}">how to increase farm yield in the Philippines</a>, <a href="{{ route('best.farming') }}">the best farming app in the Philippines</a> and <a href="{{ route('app.questions') }}">every question farmers ask about farm apps</a>.</p>
        </div>
    </section>

    {{-- ================= LAST CALL ================= --}}
    <section class="bf-final">
        <img src="{{ asset('images/site/photos/golden-palay.webp') }}" srcset="{{ asset('images/site/photos/golden-palay-480.webp') }} 480w, {{ asset('images/site/photos/golden-palay-800.webp') }} 800w, {{ asset('images/site/photos/golden-palay.webp') }} 1620w" sizes="100vw" alt="" class="bf-final-bg" loading="lazy">
        <div class="bf-final-shade" aria-hidden="true"></div>
        <div class="relative max-w-4xl mx-auto px-4 sm:px-6 hp-sec text-center reveal on-dark" style="z-index:1">
            <img src="{{ $faceLg }}" alt="" class="bf-final-face">
            <h2 class="hp-h2">Grow More. Earn More. <em>Lose Less.</em></h2>
            <p class="hp-p">Create a free account, add your lot, and use the yield tools on your own season.</p>
            <div class="hp-cta">
                <div class="hp-cta-row">
                    <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start free on Libre {!! $arrow !!}</a>
                    <a href="{{ $ask }}" class="hp-alt is-glass"><img src="{{ $face }}" alt="" class="hp-face">Ask Anee a free question</a>
                </div>
                <p class="hp-cta-note">Free forever on Libre. Anee and every tool for {{ $plusPrice }} a month.</p>
            </div>
        </div>
    </section>

@endsection

@include('public.partials.bf-kit')
