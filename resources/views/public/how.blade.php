@extends('layouts.public')

@include('public.partials.site-css')
@include('public.partials.hp-base')

{{-- HOW IT WORKS (rebuilt 2026-12-24, the owner: "the easiest way to explain anee is how AI analysis tools are being
     explained"): a great many kinds of farm data stream into one glowing core (Anee, weighing it all), the analysis
     streams out to the tools as shifting cards, and the cards reach a farmer whose harvest grows. Under it, a plain
     left and right page on how it works, step by step. Not a feature list: /features has every tool.
     The old step by step journey (public/how/journey) still drives the dashboard's tour (its 'app' mode).
     Every number is a live count from PublicController::landingFacts(), rounded down. Plain words, no dashes,
     "smart farm technician". --}}
@php
    $f = $facts ?? [];
    $nTools = $f['tools'] ?? 60;
    $nCrops = $f['crops'] ?? 85;
    $nProducts = $f['products'] ?? '7,000';
    $nVarieties = $f['varieties'] ?? '1,800';
    $signup = route('signup');
    $face = asset('images/anee/avatar-160.jpg');
    $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12"/></svg>';
    $tick = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
    $ico = fn (string $d, string $cls = '') => '<svg' . ($cls ? ' class="' . $cls . '"' : '') . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';

    // The tools' own names and icons, from the one list (App\Support\HowItWorks).
    $hxItems = collect(\App\Support\HowItWorks::stages())->flatMap(fn ($s) => array_filter($s['items']))->keyBy('key');
    $hxIcon = fn (string $k) => asset('images/' . ($hxItems[$k]['icon'] ?? 'idea.png'));
    $hxName = fn (string $k, string $or) => $hxItems[$k]['name'] ?? $or;

    $title = 'How anee.io Works: From Farm Data to a Bigger Harvest';
    $desc = "How anee.io works: your lots, the forecast, your soil, 20 years of local weather and over {$nVarieties} varieties go to Anee, who turns them into a bigger harvest.";

    $P = [
        'map' => 'M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3V6zM9 3v15M15 6v15',
        'cloud' => 'M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z',
        'soil' => 'M12 3l9 5-9 5-9-5 9-5zM3 12l9 5 9-5M3 16l9 5 9-5',
        'chart' => 'M3 3v18h18M7 15l4-4 3 3 5-6',
        'bolt' => 'M13 10V3L4 14h7v7l9-11h-7z',
        'wave' => 'M3 7c2-3 4-3 6 0s4 3 6 0 4-3 6 0M3 12c2-3 4-3 6 0s4 3 6 0 4-3 6 0M3 17c2-3 4-3 6 0s4 3 6 0 4-3 6 0',
        'sprout' => 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z',
        'flask' => 'M9 3h6M10 3v6l-5 9a2 2 0 002 3h10a2 2 0 002-3l-5-9V3',
        'bug' => 'M12 8.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5zM8 9h8v6a4 4 0 01-8 0V9zM4.5 11H8M16 11h3.5M4.5 16H8M16 16h3.5',
        'trend' => 'M3 17l6-6 4 4 8-8M14 7h7v7',
        'camera' => 'M3 9a2 2 0 012-2h1.5l1.5-2h8l1.5 2H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9zM12 17a3.5 3.5 0 100-7 3.5 3.5 0 000 7z',
    ];

    // What streams into the core: [name, colour, icon, the bits of data that fly off it].
    $hxSources = [
        ['Your lots', '#bef264', $P['map'], ['Lot 3', '1.2 ha', 'Day 38', 'Transplanted']],
        ['Weather', '#7dd3fc', $P['cloud'], ['31°C', 'Rain 12 mm', 'Wind 18 km/h', '84% humid']],
        ['Soil', '#e9b77f', $P['soil'], ['pH 5.6', 'Low potash', 'Clay loam', 'Organic 2%']],
        ['20 years of climate', '#fcd34d', $P['chart'], ['Dry spell', 'Hot week', 'Wet season', 'Year 2009']],
        ['Typhoons and floods', '#fca5a5', $P['bolt'], ['Signal 2', 'Flood', 'Storm track', 'Since 2005']],
        ['ENSO outlook', '#c4b5fd', $P['wave'], ['La Niña', 'El Niño', 'Neutral']],
        ['Varieties', '#86efac', $P['sprout'], ['Rc 222', 'Rc 216', '110 days', 'Blast resistant']],
        ['Products', '#f9a8d4', $P['flask'], ['46-0-0', '14-14-14', '0-0-60', 'Registered']],
        ['Pests and diseases', '#fdba74', $P['bug'], ['Stem borer', 'Blast', 'Tungro', 'Leaf folder']],
        ['Market prices', '#67e8f9', $P['trend'], ['Farmgate', 'Price trend', 'Best weeks']],
    ];

    // What the core is doing, one line at a time under it.
    $hxSays = ['Reading your lot and its crop', 'Checking the forecast for your spot', "Weighing 20 years of your town's weather",
        'Watching the ENSO outlook', 'Matching varieties to your soil', 'Timing the fertilizer and the water'];

    // The shifting cards: [tool key, fallback name, its answer, what the farmer gains, the little picture].
    $hxCards = [
        ['when', 'When to Plant Analysis', 'The window with the best start and the safest harvest', 'Safer harvest', 'cal'],
        ['variety', 'Variety Ranking', 'The varieties for your area, side by side', 'Higher yield', 'rank'],
        ['npk', 'NPK Plus Calculator', 'Only the nutrients your lot is missing', 'Less wasted fertilizer', 'npk'],
        ['pestFinder', 'Pest Finder', 'The pest named, and what controls it', 'Fewer losses', 'bug'],
        ['satellite', 'Satellite Analysis', 'The weak spots in your field, seen from space', 'Trouble caught early', 'sat'],
        ['market', 'Market Price Forecast', 'The best months to sell your crop', 'A better price', 'price'],
    ];

    // Each card's little picture of its answer (viewBox 120 x 40).
    $hxVis = function (string $kind): string {
        $o = '<svg class="hx-vis is-' . $kind . '" viewBox="0 0 120 40" aria-hidden="true">';
        if ($kind === 'cal') {
            $risk = [1 => true, 10 => true, 13 => true];
            for ($r = 0; $r < 2; $r++) {
                for ($i = 0; $i < 8; $i++) {
                    $n = $r * 8 + $i;
                    $best = $r === 0 && ($i === 4 || $i === 5);
                    $fill = $best ? '#f5c518' : (isset($risk[$n]) ? '#fbd5cc' : '#e4eed9');
                    $o .= sprintf('<rect class="%s" x="%.1f" y="%d" width="12.5" height="16" rx="3.5" fill="%s"/>', $best ? 'b' : 'c', 1.5 + $i * 14.7, 2 + $r * 20, $fill);
                }
            }
            $o .= '<path class="ck" d="M62 8.5l2.6 2.6 5-5.2" fill="none" stroke="#2b2100" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
        } elseif ($kind === 'rank') {
            foreach ([[104, '#f5c518', '#2b2100'], [80, '#dbe8cd', '#4a7c2a'], [58, '#e9efe2', '#6b7a5e']] as $i => [$w, $bar, $ink]) {
                $y = 2 + $i * 13;
                $o .= sprintf('<circle cx="5.5" cy="%.1f" r="5" fill="%s"/><text x="5.5" y="%.1f" text-anchor="middle" font-size="6.8" font-weight="900" fill="%s">%d</text>', $y + 4.5, $bar, $y + 6.9, $ink, $i + 1);
                $o .= sprintf('<rect class="g" x="14" y="%d" width="%d" height="9" rx="4.5" fill="%s" style="--k:%d"/>', $y, $w, $bar, $i);
            }
        } elseif ($kind === 'npk') {
            foreach ([['N', 14, 12], ['P', 22, 0], ['K', 8, 17]] as $i => [$l, $have, $add]) {
                $x = 16 + $i * 36;
                $o .= sprintf('<rect x="%d" y="%d" width="18" height="%d" rx="3" fill="#dbe8cd"/>', $x, 31 - $have, $have);
                if ($add) {
                    $o .= sprintf('<rect class="g" x="%d" y="%d" width="18" height="%d" rx="3" fill="#f5c518" style="--k:%d"/>', $x, 31 - $have - $add - 1, $add, $i);
                } else {
                    $o .= sprintf('<path d="M%.1f %.1fl2.4 2.4 4.4-4.6" fill="none" stroke="#4a7c2a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>', $x + 5.5, 31 - $have - 6);
                }
                $o .= sprintf('<text x="%d" y="39.5" text-anchor="middle" font-size="7.5" font-weight="900" fill="#4a5a3e">%s</text>', $x + 9, $l);
            }
        } elseif ($kind === 'bug') {
            $o .= '<path d="M4 33C16 8 50 2 70 7c-6 19-34 31-66 26z" fill="#cfe6b8"/><path d="M5 32.5L68 8" stroke="#9cc77a" stroke-width="1.3" fill="none"/>'
                . '<g class="g"><ellipse cx="40" cy="19" rx="5" ry="3.4" fill="#b45309"/><circle cx="45" cy="17.6" r="2" fill="#7c2d12"/>'
                . '<path d="M37 16l-2-3M41 15.8l0-3.4M37 22l-2 3M41 22.4v3.2" stroke="#7c2d12" stroke-width="1" stroke-linecap="round"/></g>'
                . '<g class="tg"><rect x="73" y="11" width="46" height="17" rx="8.5" fill="#14210c"/><path d="M78.5 19.6l2.4 2.4 4.4-4.6" fill="none" stroke="#f5c518" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>'
                . '<text x="88.5" y="22.2" font-size="7" font-weight="800" fill="#fff">Named</text></g>';
        } elseif ($kind === 'sat') {
            $shade = ['#5fa83a', '#4a8f2c', '#6db544', '#3f7f25', '#7cc152', '#58a034', '#4a8f2c'];
            for ($r = 0; $r < 3; $r++) {
                for ($i = 0; $i < 7; $i++) {
                    $weak = $r === 1 && $i === 4;
                    $o .= sprintf('<rect class="%s" x="%.1f" y="%.1f" width="15.5" height="11" rx="2.5" fill="%s"/>', $weak ? 'w' : 'c', 1 + $i * 17, 1.5 + $r * 12.6, $weak ? '#f59e0b' : $shade[($i + $r * 3) % 7]);
                }
            }
        } elseif ($kind === 'price') {
            $o .= '<path d="M2 36h116" stroke="#e4eed9" stroke-width="1.4" stroke-dasharray="3 3"/>'
                . '<path class="ln" pathLength="1" d="M3 32L17 27L29 30L43 21L57 25L71 15L85 18L99 7L117 11" fill="none" stroke="#4a7c2a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'
                . '<circle class="pk" cx="99" cy="7" r="3.8" fill="#f5c518" stroke="#fff" stroke-width="1.6"/>';
        }

        return $o . '</svg>';
    };

    // Step 1: what goes into every analysis. 'you' = you add it, 'in' = already in anee.io.
    $hxShelf = [
        ['Your lots', 'Place, size, crop, variety and planting day', 'you', $P['map']],
        ['Your photos and notes', 'What you see in the field', 'you', $P['camera']],
        ['The forecast for your spot', 'Fresh every three hours', 'in', $P['cloud']],
        ['Twenty years of weather', 'Rain and heat, season by season', 'in', $P['chart']],
        ['Typhoons, floods and dry spells', 'Every town and city, since 2005', 'in', $P['bolt']],
        ['The ENSO outlook', 'El Niño or La Niña, checked every week', 'in', $P['wave']],
        ['The soil of your area', 'Down to the barangay', 'in', $P['soil']],
        ['Varieties', "Over {$nVarieties} variety records", 'in', $P['sprout']],
        ['Fertilizers and pesticides', "Over {$nProducts} registered products", 'in', $P['flask']],
        ['Pests, diseases and weeds', 'For the crops you grow', 'in', $P['bug']],
    ];

    // Step 2: what Anee checks before she answers (the example card).
    $hxChecks = [
        ['Your crop and its growth stage', $P['sprout']],
        ['The rain coming to your spot this week', $P['cloud']],
        ['The usual soil of your area', $P['soil']],
        ["Twenty years of your town's weather", $P['chart']],
    ];

    // Step 3: four tools, each with its one answer (links to their own pages).
    $hxResults = [
        ['when', 'When to Plant Analysis', 'Names the planting window that gives your crop the best start and the safest harvest.', 'cal'],
        ['npk', 'NPK Plus Calculator', 'Shows only the fertilizer your lot is missing, so nothing is bought twice.', 'npk'],
        ['pestFinder', 'Pest Finder', 'Goes from the damage you see to the pest, and the products registered for it.', 'bug'],
        ['market', 'Market Price Forecast', 'Shows the months your crop tends to sell best where you farm.', 'price'],
    ];

    $hxYou = ['Add each lot once, in a few minutes', 'Tick the work as it gets done', 'Snap a photo when something looks wrong', 'Write down the harvest and what it cost'];
    $hxAnee = ['Brings the weather, climate, soil, variety and product records', 'Weighs them for every lot, every time you ask', 'Turns them into clear answers and a day by day plan', 'Shows the rain, heat and typhoons coming to your lot'];

    $hxWins = [
        ['Higher yield', 'The right variety, planting date and feeding for each lot, so the field gives all it can.', $P['sprout']],
        ['More income', 'Buy only the fertilizer your lot is missing, and sell when your crop tends to fetch more.', $P['trend']],
        ['Fewer disasters', 'Plan around typhoon months, floods, lodging and pests before they cost you the harvest.', 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3zM9 12l2 2 4-4'],
    ];

    $hxYieldBlog = url('/blog/can-anee-io-increase-my-yield');
    $faqs = [
        ['How does anee.io work?',
            "anee.io works like a smart analysis tool made for farms. You add your lots with their crop, variety and planting day. anee.io adds the forecast for your spot, twenty years of local weather, the typhoon history of your town, the soil of your area and the records of over {$nVarieties} varieties and {$nProducts} products. Anee, your smart farm technician, weighs it all for each lot, and the answers show up in the tools you use and on your season board, day by day.", null],
        ['Can anee.io increase my yield?',
            'Yes. Anee reads your own lot before she answers, so the planting date, the variety, the fertilizer and its timing, the water and the first sign of a pest are decided right for that field. That precision raises your yield from the first season and stops the losses that guessing brings. How much more you harvest depends on your field, the weather and how closely the plan is followed.',
            '<a href="' . e($hxYieldBlog) . '">Read the full answer</a>'],
        ['What data does anee.io use?',
            "Your own lots and records (crop, variety, planting day, tasks, notes, photos and harvests), the forecast for your spot, the ENSO outlook, twenty years of rain and heat for your town, every typhoon, flood and dry spell there since 2005, the usual soil of your barangay, over {$nVarieties} variety records and over {$nProducts} fertilizers and pesticides registered in the Philippines.", null],
        ['Do I have to type a lot of data?',
            'No. You add each lot once with its place, size, crop, variety and planting day. The weather, climate, typhoon history, soil, variety and product records are already in anee.io, and every analysis reads them for you.', null],
        ['Does anee.io work without signal?',
            "Yes. Turn on Offline Mode on your phone and your season board and records keep opening at the far lot, with no signal. Anee's analyses need a connection, so run them before you go.", null],
        ['Which crops does anee.io work for?',
            "About {$nCrops} crops: palay, mais, vegetables, root crops and fruit trees, each with its own growth stages, varieties, pests and diseases.", null],
        ['Is Anee the same as ChatGPT?',
            'No. ChatGPT and other general chat apps only know what you type and what they learned online. Anee reads your lots, your soil, your crop stage, the forecast and twenty years of your town\'s weather before she answers, so her answer fits your own field.',
            '<a href="' . e(route('how.why')) . '">See how Anee is different</a>'],
    ];

    $hxSteps = [
        ['hx-data', "Your farm's data goes in", "Add each lot once: its place, size, crop, variety and planting day. anee.io adds the forecast, twenty years of local weather, the typhoon history of your town, the soil of your area, and the variety and product records."],
        ['hx-anee', 'Anee weighs it all', 'Anee, your smart farm technician, puts your lot beside the forecast, the ENSO outlook, the soil and the climate of your town, and weighs them together for that one field.'],
        ['hx-tools', 'The answers land in your tools', 'Each tool turns the analysis into one clear answer: the planting window, the variety, the fertilizer, the pest and the best time to sell.'],
        ['hx-harvest', 'You act, and the harvest grows', 'The answers become work on your season board, day by day, so each job lands on the right day for a bigger harvest.'],
        ['hx-loop', 'Every season makes the next one better', 'Your harvests, costs and notes stay with each lot, and Anee reads them the next time she plans that field.'],
    ];
@endphp

@section('title', $title)
@section('meta_description', $desc)

@push('head')
    <link rel="canonical" href="{{ route('how') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="How anee.io works: from farm data to a bigger harvest">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ route('how') }}">
    <meta property="og:image" content="{{ asset('images/site/photos/palay-phone.jpg') }}">
    <meta name="twitter:card" content="summary_large_image">
    @php
        $hxSchema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebPage',
                    '@id' => route('how') . '#page',
                    'url' => route('how'),
                    'name' => $title,
                    'description' => $desc,
                    'inLanguage' => 'en-PH',
                    'primaryImageOfPage' => asset('images/site/photos/palay-phone.jpg'),
                    'about' => ['@id' => url('/') . '/#app'],
                ],
                \App\Support\AneePitch::appSchema(),
                [
                    '@type' => 'HowTo',
                    'name' => 'How anee.io works',
                    'description' => 'How anee.io turns your farm data into a bigger harvest, in five steps, with Anee, your smart farm technician, doing the analysis.',
                    'image' => asset('images/site/photos/palay-phone.jpg'),
                    'step' => collect($hxSteps)->values()->map(fn ($s, $i) => [
                        '@type' => 'HowToStep',
                        'position' => $i + 1,
                        'name' => $s[1],
                        'text' => $s[2],
                        'url' => route('how') . '#' . $s[0],
                    ])->all(),
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'How It Works', 'item' => route('how')],
                    ],
                ],
                [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faqs),
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($hxSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')

    {{-- ================= HERO + THE ENGINE ================= --}}
    <section class="hx-hero on-dark">
        <div class="relative max-w-6xl mx-auto px-4 sm:px-6">
            <div class="hx-top">
                <nav class="hx-crumbs animate-fade-up" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}">Home</a>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
                    <span aria-current="page">How It Works</span>
                </nav>
                <h1 class="hx-h1 animate-fade-up" style="animation-delay:.06s">
                    How anee.io Turns Your Farm Data Into
                    <span class="hp-mark"><span class="hp-shimmer">a Bigger Harvest.</span><svg class="hp-mark-line" viewBox="0 0 300 24" preserveAspectRatio="none" aria-hidden="true"><path class="a" d="M6 13 Q 150 27, 294 5"/></svg></span>
                </h1>
                <p class="hx-lede animate-fade-up" style="animation-delay:.12s">
                    anee.io works like the smart analysis tools you hear about, made for a farm. Your farm's data goes in.
                    Anee, your smart farm technician, weighs it all for your own field. The answers come out inside the tools
                    you use, so you act on the right day and harvest more.
                </p>
            </div>

            {{-- The engine. The streams are drawn on the two canvases by the script at the foot of the page; everything
                 else is plain markup, so it reads (and prints) without the script. --}}
            <div class="hx-engine animate-fade-up" style="animation-delay:.16s" data-hx-engine data-says='@json($hxSays)'>
                <canvas class="hx-flow" aria-hidden="true"></canvas>
                <canvas class="hx-flow is-top" aria-hidden="true"></canvas>

                <div class="hx-col hx-src">
                    <ul class="hx-chips" aria-label="The data that goes in">
                        @foreach ($hxSources as $i => [$name, $c, $d, $bits])
                            <li class="hx-chip" style="--c: {{ $c }}; --b: {{ number_format(-$i * 0.53, 2) }}s; --i: {{ $i }}" data-c="{{ $c }}" data-t="{{ implode('|', $bits) }}"><i>{!! $ico($d) !!}</i>{{ $name }}</li>
                        @endforeach
                    </ul>
                    <p class="hx-cap"><b>1</b>Your farm's data</p>
                </div>

                <div class="hx-col hx-mid">
                    <div class="hx-core" data-hx-core aria-hidden="true">
                        <span class="hx-glow"></span>
                        <span class="hx-orbit is-a"></span>
                        <span class="hx-orbit is-b"></span>
                        <span class="hx-ring is-back"><span class="hx-tilt"><span class="hx-disk"></span></span></span>
                        <span class="hx-nuc">
                            <svg class="hx-mesh" viewBox="0 0 100 100">
                                @php
                                    $hxNodes = [[50, 14], [78, 26], [88, 54], [72, 80], [44, 88], [18, 72], [12, 42], [30, 20], [50, 50], [62, 38], [36, 60], [60, 64]];
                                    $hxLinks = [[0, 7], [0, 1], [1, 2], [2, 3], [3, 4], [4, 5], [5, 6], [6, 7], [8, 9], [8, 10], [8, 11], [9, 1], [9, 0], [10, 5], [10, 6], [11, 3], [11, 2], [7, 8], [4, 11], [9, 11]];
                                @endphp
                                @foreach ($hxLinks as $k => [$a, $b])
                                    <line x1="{{ $hxNodes[$a][0] }}" y1="{{ $hxNodes[$a][1] }}" x2="{{ $hxNodes[$b][0] }}" y2="{{ $hxNodes[$b][1] }}"/>
                                    @if ($k % 2 === 0)
                                        <path class="fl" pathLength="1" style="--d: {{ number_format($k * -0.19, 2) }}s" d="M{{ $hxNodes[$a][0] }} {{ $hxNodes[$a][1] }}L{{ $hxNodes[$b][0] }} {{ $hxNodes[$b][1] }}"/>
                                    @endif
                                @endforeach
                                @foreach ($hxNodes as $k => [$x, $y])
                                    <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $k === 8 ? 5 : 3 }}" style="--d: {{ number_format($k * -0.31, 2) }}s"/>
                                @endforeach
                            </svg>
                        </span>
                        <span class="hx-ring is-front"><span class="hx-tilt"><span class="hx-disk"></span></span></span>
                    </div>
                    <div class="hx-who">
                        <img src="{{ $face }}" alt="" width="40" height="40">
                        <span><b>Anee is weighing it all</b><small data-hx-say>{{ $hxSays[0] }}</small></span>
                    </div>
                    <p class="hx-cap"><b>2</b>Anee weighs it all</p>
                </div>

                <div class="hx-col hx-out">
                    <div class="hx-deck" data-hx-deck>
                        @foreach ($hxCards as $i => [$key, $or, $answer, $win, $vis])
                            <article class="hx-card {{ $i === 0 ? 'is-front' : '' }}" style="--p: {{ $i }}" data-win="{{ $win }}" @if ($i) aria-hidden="true" @endif>
                                <div class="hx-card-h"><img src="{{ $hxIcon($key) }}" alt="" width="28" height="28" loading="lazy"><b>{{ $hxName($key, $or) }}</b></div>
                                {!! $hxVis($vis) !!}
                                <p>{{ $answer }}</p>
                            </article>
                        @endforeach
                    </div>
                    <p class="hx-cap"><b>3</b>Answers in your tools</p>
                </div>

                <div class="hx-col hx-farm">
                    <div class="hx-farmer" data-hx-farmer style="--g: 0">
                        <span class="hx-toast" data-hx-toast aria-hidden="true"></span>
                        <svg viewBox="0 0 200 210" aria-hidden="true">
                            <ellipse cx="102" cy="200" rx="90" ry="7" fill="rgb(0 0 0 / .35)"/>
                            <rect x="6" y="186" width="190" height="12" rx="6" fill="#1f3a12"/>
                            {{-- the crop, growing and turning gold as the answers arrive --}}
                            @foreach ([138, 160, 182] as $k => $x)
                                <g class="hx-clump" style="--k: {{ $k }}">
                                    <path d="M{{ $x }} 190C{{ $x - 3 }} 172 {{ $x - 12 }} 161 {{ $x - 21 }} 155"/>
                                    <path d="M{{ $x }} 190C{{ $x - 2 }} 169 {{ $x - 6 }} 152 {{ $x - 10 }} 140"/>
                                    <path d="M{{ $x }} 190C{{ $x }} 166 {{ $x + 1 }} 148 {{ $x + 2 }} 131"/>
                                    <path d="M{{ $x }} 190C{{ $x + 2 }} 169 {{ $x + 7 }} 153 {{ $x + 12 }} 143"/>
                                    <path d="M{{ $x }} 190C{{ $x + 3 }} 173 {{ $x + 12 }} 163 {{ $x + 20 }} 158"/>
                                    {{-- the head of grain, drooping, each grain on the curve --}}
                                    <g class="hx-pan">
                                        <path d="M{{ $x + 2 }} 131Q{{ $x + 13 }} 127 {{ $x + 16 }} 148"/>
                                        @for ($g = 1; $g <= 6; $g++)
                                            @php
                                                $t = $g / 6.4; $u = 1 - $t;
                                                $gx = $u * $u * ($x + 2) + 2 * $u * $t * ($x + 13) + $t * $t * ($x + 16);
                                                $gy = $u * $u * 131 + 2 * $u * $t * 127 + $t * $t * 148;
                                                $ga = rad2deg(atan2(2 * $u * (127 - 131) + 2 * $t * (148 - 127), 2 * $u * 11 + 2 * $t * 3)) - 90;
                                            @endphp
                                            <ellipse cx="{{ round($gx + ($g % 2 ? 2.2 : -2.2), 1) }}" cy="{{ round($gy, 1) }}" rx="1.7" ry="2.7" transform="rotate({{ round($ga + ($g % 2 ? -28 : 28)) }} {{ round($gx + ($g % 2 ? 2.2 : -2.2), 1) }} {{ round($gy, 1) }})"/>
                                        @endfor
                                    </g>
                                </g>
                            @endforeach
                            {{-- the sacks of the harvest --}}
                            @foreach ([[124, 172], [150, 174], [137, 156], [172, 176]] as $k => [$x, $y])
                                <g class="hx-sack" transform="translate({{ $x }} {{ $y }})"><g style="--k: {{ $k }}">
                                    <path d="M0 22Q-2 6 4 2Q12-1 20 2Q26 6 24 22Q12 25 0 22Z" fill="#efe3c4" stroke="#c4ad80" stroke-width="1.2"/>
                                    <path d="M6 4.5Q12 7.5 18 4.5" fill="none" stroke="#a8864a" stroke-width="1.4" stroke-linecap="round"/>
                                    <rect x="5" y="11" width="14" height="5" rx="1.5" fill="#4a7c2a" opacity=".8"/>
                                </g></g>
                            @endforeach
                            {{-- the farmer, phone in hand --}}
                            <g class="hx-man">
                                <path d="M64 140H92L95 192H85L78 154L72 192H62Z" fill="#2c3e57"/>
                                <ellipse cx="67" cy="194" rx="7" ry="3" fill="#8a5a3b"/>
                                <ellipse cx="90" cy="194" rx="7" ry="3" fill="#8a5a3b"/>
                                <path d="M60 100Q50 118 54 139" fill="none" stroke="#4f86c6" stroke-width="9" stroke-linecap="round"/>
                                <circle cx="54" cy="142" r="4.5" fill="#b07850"/>
                                <path d="M60 98Q78 90 96 98L99 144Q78 148 58 144Z" fill="#4f86c6"/>
                                <path d="M72 93L78 101L84 93" fill="none" stroke="rgb(255 255 255 / .55)" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M95 101C104 111 104 123 97 128L110 121" fill="none" stroke="#4f86c6" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/>
                                <rect x="73" y="84" width="10" height="9" fill="#a06d47"/>
                                <circle cx="78" cy="78" r="12" fill="#b07850"/>
                                <circle cx="74" cy="79.5" r="1.2" fill="#2a1a10"/>
                                <circle cx="82" cy="79.5" r="1.2" fill="#2a1a10"/>
                                <path d="M74.5 84Q78 87 81.5 84" fill="none" stroke="#2a1a10" stroke-width="1.2" stroke-linecap="round"/>
                                <path d="M43 72Q78 43 113 72Q78 79 43 72Z" fill="#d8b26a"/>
                                <path d="M78 49L61 73M78 49L95 73M78 49V77" stroke="rgb(154 115 48 / .5)" stroke-width=".9"/>
                                <path d="M46 71.6Q78 77 110 71.6" fill="none" stroke="#9a7330" stroke-width="1.7"/>
                                <circle cx="78" cy="50" r="2.2" fill="#9a7330"/>
                                <g transform="rotate(-14 113 115)">
                                    <rect x="107" y="105" width="12" height="20" rx="2.6" fill="#14210c"/>
                                    <rect class="hx-scr" x="108.6" y="107" width="8.8" height="15" rx="1.4" fill="#4a7c2a"/>
                                </g>
                                <circle cx="111" cy="121" r="4.2" fill="#b07850"/>
                            </g>
                        </svg>
                    </div>
                    <div class="hx-yield">
                        <div class="hx-yield-top"><span>Your harvest</span><b data-hx-state>Planting</b></div>
                        <div class="hx-bar"><i data-hx-bar style="--v: 0"></i></div>
                    </div>
                    <p class="hx-cap"><b>4</b>A bigger harvest</p>
                </div>
            </div>

            <div class="hx-go animate-fade-up" style="animation-delay:.24s">
                <div class="hx-ctas">
                    <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start now {!! $arrow !!}</a>
                    <a href="{{ route('features') }}" class="hp-alt is-glass">See every tool</a>
                </div>
                @include('partials.cta-offer')
            </div>
        </div>
    </section>

    {{-- ================= STEP 1: THE DATA ================= --}}
    <section id="hx-data" class="hp-sec bg-white hx-row">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 hx-grid">
            <div class="hx-copy reveal">
                <p class="hp-kick">Step 1 · Your farm's data</p>
                <h2 class="hp-h2">It Starts With Everything Known <em>About Your Farm.</em></h2>
                <p class="hp-p">Every good analysis starts with good data. On anee.io you add each lot once: where it is, how big it is, the crop, the variety and the day you plant. That takes a few minutes, and you never answer the same question twice.</p>
                <p class="hp-p">anee.io already holds the rest. The forecast for your own spot on the map, twenty years of rain and heat for your town, the typhoons, floods and dry spells that hit it since 2005, the usual soil of your barangay, over {{ $nVarieties }} variety records and over {{ $nProducts }} fertilizers and pesticides registered in the Philippines.</p>
                <p class="hp-p"><b>So you type a little, and anee.io brings a lot.</b> Each piece is small on its own. Put together for one lot, they say what that field needs.</p>
            </div>
            <div class="hx-art reveal" style="--reveal-delay:.08s">
                <div class="hx-shelf">
                    <div class="hx-shelf-h">
                        <b>What goes into every analysis</b>
                        <span><i class="is-you"></i>You add <i class="is-in"></i>Already in anee.io</span>
                    </div>
                    <ul>
                        @foreach ($hxShelf as $i => [$name, $fact, $who, $d])
                            <li class="is-{{ $who }}" style="--i: {{ $i }}">
                                <span class="hx-shelf-ic">{!! $ico($d) !!}</span>
                                <span><b>{{ $name }}</b><small>{{ $fact }}</small></span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="hx-shelf-f"><img src="{{ $face }}" alt="" width="28" height="28" loading="lazy">All of it goes to Anee, for each of your lots</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= STEP 2: ANEE WEIGHS IT ================= --}}
    <section id="hx-anee" class="hp-sec hx-row hx-tint">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 hx-grid is-flip">
            <div class="hx-copy reveal">
                <p class="hp-kick">Step 2 · The analysis</p>
                <h2 class="hp-h2">Anee Weighs It All <em>at Once.</em></h2>
                <p class="hp-p">This is the part that works like any smart analysis tool. Anee, your smart farm technician, puts your lot beside the forecast, the ENSO outlook, the soil of your area and twenty years of local weather, and weighs them together for that one field.</p>
                <p class="hp-p">A person would need days to lay all of that side by side. Anee does it in seconds, every time you ask, and every analysis starts from your own lot, never from a general answer. That is why her advice fits your farm and not a farm in a textbook.</p>
                <ul class="hx-ticks">
                    <li>{!! $tick !!}She reads your crop's day count, so the advice fits the stage it is in</li>
                    <li>{!! $tick !!}She checks the coming days before she says spray or fertilize</li>
                    <li>{!! $tick !!}She knows the months that bring typhoons and floods to your town</li>
                    <li>{!! $tick !!}She answers in Tagalog, Bisaya, Ilocano or English</li>
                </ul>
                <a href="{{ route('how.why') }}" class="hx-more">How is Anee different from ChatGPT? {!! $arrow !!}</a>
            </div>
            <div class="hx-art reveal" style="--reveal-delay:.08s">
                <div class="hx-think">
                    <img class="hx-think-bg" src="{{ asset('images/site/photos/inspect.jpg') }}" srcset="{{ asset('images/site/photos/inspect-480.webp') }} 480w, {{ asset('images/site/photos/inspect-800.webp') }} 800w, {{ asset('images/site/photos/inspect.jpg') }} 1600w" sizes="(min-width: 1024px) 30rem, 92vw" alt="A farmer in a green rice field checking Anee's answer on her phone" width="1600" height="893" loading="lazy">
                    <div class="hx-think-card">
                        <p class="hx-think-tag">Example</p>
                        <p class="hx-think-q">Is this a good week to put fertilizer on my palay?</p>
                        <ol class="hx-think-steps">
                            @foreach ($hxChecks as $i => [$what, $d])
                                <li style="--i: {{ $i }}"><span class="hx-think-ic">{!! $ico($d) !!}</span>{{ $what }}<i>{!! $tick !!}</i></li>
                            @endforeach
                        </ol>
                        <div class="hx-think-a">
                            <img src="{{ $face }}" alt="" width="32" height="32" loading="lazy">
                            <p>Wait until the heavy rain passes, then apply. Soil in your area usually runs low in potash, so add it with the nitrogen.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= STEP 3: THE TOOLS ================= --}}
    <section id="hx-tools" class="hp-sec bg-white hx-row">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 hx-grid">
            <div class="hx-copy reveal">
                <p class="hp-kick">Step 3 · The answers</p>
                <h2 class="hp-h2">The Answers Land in <em>the Tools You Use.</em></h2>
                <p class="hp-p">You never get a long report to work through. Each tool on anee.io turns the analysis into one clear answer for one job.</p>
                <p class="hp-p">When to Plant names the window with the best start and the safest harvest. Variety Ranking puts the varieties for your area side by side. NPK Plus shows only the fertilizer your lot is missing. The pest, disease and nutrient finders go from what you see on the leaf to what to do. Satellite Analysis shows the weak spots in your field, and Market Price Forecast shows when your crop tends to sell best.</p>
                <p class="hp-p">There are {{ $nTools }} tools in all, from the farm calendar to workers and pay, and you do not need to learn them all at once. Start with the one your season needs today.</p>
                <a href="{{ route('features') }}" class="hx-more">See every tool on the Features page {!! $arrow !!}</a>
            </div>
            <div class="hx-art reveal" style="--reveal-delay:.08s">
                <div class="hx-results">
                    @foreach ($hxResults as $i => [$key, $or, $line, $vis])
                        <a href="{{ \App\Support\AneePitch::url($key) }}" class="hx-res" style="--i: {{ $i }}">
                            <span class="hx-res-h"><img src="{{ $hxIcon($key) }}" alt="" width="30" height="30" loading="lazy"><b>{{ $hxName($key, $or) }}</b></span>
                            {!! $hxVis($vis) !!}
                            <small>{{ $line }}</small>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- ================= YOUR PART, ANEE'S PART ================= --}}
    <section class="hp-sec hx-split on-dark">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Who does what</p>
                <h2 class="hp-h2">Your Part Is Small. <em>Anee Does the Heavy Lifting.</em></h2>
                <p class="hp-p">You stay the farmer and make the calls. anee.io does the reading, the weighing and the planning, so your time goes to the field.</p>
            </div>
            <div class="hx-sides">
                <div class="hx-side reveal">
                    <p class="hx-side-k">You</p>
                    <ul>
                        @foreach ($hxYou as $line)
                            <li>{!! $tick !!}{{ $line }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="hx-side-plus reveal" aria-hidden="true">+</div>
                <div class="hx-side is-anee reveal" style="--reveal-delay:.08s">
                    <p class="hx-side-k"><img src="{{ $face }}" alt="" width="28" height="28" loading="lazy">Anee and anee.io</p>
                    <ul>
                        @foreach ($hxAnee as $line)
                            <li>{!! $tick !!}{{ $line }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= STEP 4: THE HARVEST ================= --}}
    <section id="hx-harvest" class="hp-sec bg-white hx-row">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 hx-grid is-flip">
            <div class="hx-copy reveal">
                <p class="hp-kick">Step 4 · The harvest</p>
                <h2 class="hp-h2">You Act on the Right Day, and <em>Your Harvest Grows.</em></h2>
                <p class="hp-p">The answers turn into work on your season board, day by day: what to do, on which lot, with what. Your workers can get the day as a picture on their phone, and the board keeps opening at the far lot without signal.</p>
                <p class="hp-p">When the planting date, the variety, the fertilizer, the water and the spray all land at the right time, the field shows it. That is where a bigger harvest comes from, and it starts in the first season.</p>
                <div class="hx-wins">
                    @foreach ($hxWins as $i => [$name, $line, $d])
                        <div class="hx-win" style="--i: {{ $i }}">
                            <span class="hx-win-ic">{!! $ico($d) !!}</span>
                            <div><h3>{{ $name }}</h3><p>{{ $line }}</p></div>
                        </div>
                    @endforeach
                </div>
                <div class="hp-cta is-left">
                    <div class="hp-cta-row">
                        <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start your season {!! $arrow !!}</a>
                    </div>
                    @include('partials.cta-offer', ['ctoLeft' => true])
                </div>
            </div>
            <div class="hx-art reveal" style="--reveal-delay:.08s">
                <figure class="hx-photo">
                    <img src="{{ asset('images/site/photos/palay-phone.jpg') }}" srcset="{{ asset('images/site/photos/palay-phone-480.webp') }} 480w, {{ asset('images/site/photos/palay-phone-800.webp') }} 800w, {{ asset('images/site/photos/palay-phone.jpg') }} 1600w" sizes="(min-width: 1024px) 30rem, 92vw" alt="A smiling farmer kneeling in his golden palay, reading his phone" width="1600" height="1195" loading="lazy">
                    <span class="hx-photo-tag is-a"><i>{!! $tick !!}</i>Planted in the safest window</span>
                    <span class="hx-photo-tag is-b"><i>{!! $tick !!}</i>Fed what the lot was missing</span>
                    <span class="hx-photo-tag is-c"><i>{!! $tick !!}</i>Pest caught on the first day</span>
                </figure>
            </div>
        </div>
    </section>

    {{-- ================= STEP 5: THE LOOP ================= --}}
    <section id="hx-loop" class="hp-sec hx-row hx-tint">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 hx-grid">
            <div class="hx-copy reveal">
                <p class="hp-kick">Season after season</p>
                <h2 class="hp-h2">Every Season Makes <em>the Next One Better.</em></h2>
                <p class="hp-p">What you record goes back in. Your harvests, costs, notes and photos stay with each lot, and Anee reads them the next time she plans that field.</p>
                <p class="hp-p">The reports show what the harvest earned against what it cost, and you can put this season beside the last. Your best lot can even become next season's recipe, ready to start again on day zero.</p>
                <p class="hp-p">Season after season, anee.io knows your farm better, and so do you.</p>
            </div>
            <div class="hx-art reveal" style="--reveal-delay:.08s">
                <div class="hx-loop">
                    <svg viewBox="0 0 240 240" aria-hidden="true">
                        <circle cx="120" cy="120" r="88" fill="none" stroke="#dbe8cd" stroke-width="10"/>
                        <circle class="hx-loop-run" cx="120" cy="120" r="88" fill="none" stroke="#4a7c2a" stroke-width="10" stroke-linecap="round" pathLength="100"/>
                        <g class="hx-loop-dot"><circle cx="120" cy="32" r="7" fill="#f5c518" stroke="#fff" stroke-width="3"/></g>
                    </svg>
                    @foreach ([['Plan', 'is-t', $P['map']], ['Plant', 'is-r', $P['sprout']], ['Grow', 'is-b', $P['cloud']], ['Harvest', 'is-l', 'M4 20h16M6 20l2-9h8l2 9M9 11V7a3 3 0 016 0v4']] as [$name, $pos, $d])
                        <span class="hx-loop-n {{ $pos }}"><i>{!! $ico($d) !!}</i>{{ $name }}</span>
                    @endforeach
                    <div class="hx-loop-mid">
                        <img src="{{ $face }}" alt="" width="56" height="56" loading="lazy">
                        <b>Your lot's history</b>
                        <small>Every season adds to it</small>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ================= FAQ ================= --}}
    <section class="hp-sec bg-white">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <div class="hp-head reveal">
                <p class="hp-kick">Questions</p>
                <h2 class="hp-h2">How anee.io Works, <em>Answered.</em></h2>
            </div>
            <div class="hx-faq">
                @foreach ($faqs as $i => [$q, $a, $more])
                    <details class="hx-qa reveal" style="--reveal-delay: {{ $i * 0.05 }}s" @if ($i === 0) open @endif>
                        <summary><h3>{{ $q }}</h3><span class="hx-qa-plus" aria-hidden="true"></span></summary>
                        <div class="hx-qa-a"><p>{{ $a }} @if ($more){!! $more !!}@endif</p></div>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- The way in (2026-10-28, the owner: "make ... the lower parts of /how-it-works look better"): one card, the price
         line and the plans on the left, the two other doors on the right (how Anee differs, Anee vs Now since Try and Ask Anee closed). Since
         2026-12-15 no free plan and no plan named: "on every plan" and the one price line, with the offer's clock. --}}
    @php
        $hwAllTools = collect(\App\Support\HowItWorks::stages())->flatMap(fn ($s) => array_filter($s['items']));
        $hwFirstPlan = \App\Support\Plans::ladder()[0] ?? 'binhi';
        $hwEveryTools = $hwAllTools->filter(fn ($it) => ($it['plan']['tier'] ?? null) === $hwFirstPlan)->count();
    @endphp
    <section class="hwi">
        <div class="hwi-in reveal">
            <div class="hwi-card">
                <div class="hwi-copy">
                    <p class="hwi-kick">Your season, start to finish</p>
                    <h2 class="hwi-h">Bring your next season to <em>anee.io</em></h2>
                    <p class="hwi-p">{{ $hwEveryTools }} of the {{ $hwAllTools->count() }} tools come with every plan, from the farm calendar to the finders, workers and pay. When to Plant, NPK Plus, Anee and the other analyses are part of anee.io too.</p>
                    <ul class="hwi-pts">
                        @foreach (['Set up in minutes', 'Works at the far lot, without signal', 'Anee answers in Tagalog or English'] as $pt)
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5l4.5 4.5L19 7.5"/></svg>{{ $pt }}</li>
                        @endforeach
                    </ul>
                    <div class="hwi-btns">
                        <a href="{{ route('signup') }}" class="btn btn-accent btn-lg">Start now</a>
                        <a href="{{ route('pricing') }}" class="hwi-ghost">See the plans</a>
                    </div>
                    @include('partials.cta-offer')
                </div>
                <div class="hwi-doors">
                    <a href="{{ route('how.why') }}" class="hwi-door">
                        <img src="{{ asset('images/anee/emoji/thinking.png') }}" alt="" width="56" height="56" loading="lazy">
                        <span><b>How is Anee different from ChatGPT?</b><small>See what she reads before she answers</small></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </a>
                    <a href="{{ route('how.vs') }}" class="hwi-door is-gold">
                        <img src="{{ asset('images/anee/emoji/wave.png') }}" alt="" width="56" height="56" loading="lazy">
                        <span><b>anee.io or the way you farm now?</b><small>See what changes in one season</small></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('head')
<style>
    /* ===================== HOW IT WORKS (2026-12-24) ===================== */

    /* ---- hero ---- */
    .hx-hero { position: relative; isolation: isolate; overflow: hidden; color: #fff; padding: 2.4rem 0 3.25rem;
        background: radial-gradient(56rem 30rem at 50% 82%, rgb(245 197 24 / .10), transparent 65%),
            radial-gradient(44rem 30rem at 8% -6%, rgb(74 124 42 / .42), transparent 62%),
            radial-gradient(36rem 26rem at 100% 30%, rgb(74 124 42 / .22), transparent 60%),
            linear-gradient(180deg, #0b1507 0%, #10200a 58%, #0c1808 100%); }
    .hx-hero::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background-image: radial-gradient(rgb(255 255 255 / .07) 1px, transparent 1.3px); background-size: 22px 22px;
        -webkit-mask-image: linear-gradient(180deg, transparent, #000 18%, #000 82%, transparent); mask-image: linear-gradient(180deg, transparent, #000 18%, #000 82%, transparent); }
    @media (min-width: 1024px) { .hx-hero { padding: 3.2rem 0 4rem; } }
    .hx-top { max-width: 52rem; margin: 0 auto; text-align: center; }
    .hx-crumbs { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: .35rem; font-size: .8rem; font-weight: 700; color: rgb(255 255 255 / .7); }
    .hx-crumbs a { color: rgb(255 255 255 / .82); text-decoration: none; transition: color .28s var(--hp-ease); }
    .hx-crumbs a:hover { color: var(--hp-sun); }
    .hx-crumbs svg { width: .85rem; height: .85rem; opacity: .6; }
    .hx-crumbs span { color: var(--hp-sun); }
    .hx-h1 { margin-top: 1rem; font-family: var(--font-heading); font-weight: 800; letter-spacing: -.025em; line-height: 1.08; color: #fff;
        font-size: clamp(2.05rem, 5vw, 3.55rem); text-wrap: balance; }
    .hx-lede { margin: 1.35rem auto 0; max-width: 44rem; font-size: clamp(1rem, 1.6vw, 1.13rem); line-height: 1.7; color: #d6e2ca; text-wrap: pretty; }
    .hx-go { margin-top: 2.2rem; text-align: center; }
    .hx-ctas { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
    @media (max-width: 639.98px) { .hx-ctas > * { width: 100%; } }

    /* ---- the engine: data, core, cards, farmer ---- */
    .hx-engine { position: relative; margin: 2.2rem auto 0; max-width: 76rem; display: grid; gap: 1.4rem .6rem;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); grid-template-areas: "src src" "mid mid" "out farm";
        padding: 1.3rem .75rem 1.1rem; border-radius: 1.8rem; background: rgb(255 255 255 / .03);
        box-shadow: inset 0 0 0 1px rgb(255 255 255 / .08), 0 40px 90px -50px rgb(0 0 0 / .9); }
    @media (min-width: 1024px) {
        .hx-engine { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, .9fr); grid-template-areas: "src mid out farm";
            gap: 1rem; min-height: 26.5rem; padding: 1.6rem 1.4rem 1.2rem; border-radius: 2.2rem; }
    }
    .hx-flow { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 0; }
    .hx-col { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-width: 0; }
    @media (min-width: 1024px) { .hx-col { padding-bottom: 2.4rem; } }
    .hx-src { grid-area: src; }
    .hx-mid { grid-area: mid; z-index: 2; }
    .hx-out { grid-area: out; z-index: 3; }
    .hx-farm { grid-area: farm; z-index: 3; }
    .hx-cap { margin: .9rem auto 0; display: flex; width: fit-content; max-width: 100%; align-items: center; justify-content: center; gap: .4rem; text-align: center;
        padding: .22rem .65rem .22rem .25rem; border-radius: 999px; background: rgb(11 21 7 / .88);
        font-size: .64rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: rgb(255 255 255 / .66); }
    .hx-cap b { flex: none; display: inline-grid; place-items: center; width: 1.2rem; height: 1.2rem; border-radius: 999px; background: var(--hp-sun); color: #2b2100; font-size: .66rem; letter-spacing: 0; }
    @media (min-width: 640px) { .hx-cap { font-size: .72rem; } .hx-cap b { width: 1.35rem; height: 1.35rem; font-size: .72rem; } }
    @media (min-width: 1024px) { .hx-cap { position: absolute; left: 50%; bottom: 0; margin: 0; transform: translateX(-50%); white-space: nowrap; } }
    @media (max-width: 1023.98px) { .hx-out, .hx-farm { justify-content: flex-end; } }

    /* the data, a cloud of chips that each send their bits to the core */
    .hx-chips { display: flex; flex-wrap: wrap; justify-content: center; gap: .4rem .35rem; max-width: 34rem; margin: 0; padding: 0; list-style: none; }
    @media (min-width: 1024px) { .hx-chips { gap: .6rem .45rem; max-width: 19rem; } }
    .hx-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .26rem .6rem .26rem .26rem; border-radius: 999px; white-space: nowrap;
        font-size: .7rem; font-weight: 800; color: #eef4e6; background: rgb(14 26 9 / .72);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--c) 42%, transparent);
        transition: box-shadow .35s var(--hp-ease), opacity .5s var(--hp-ease), transform .5s var(--hp-ease);
        transition-delay: 0s, calc(var(--i) * 45ms), calc(var(--i) * 45ms);
        animation: hxBob 5.5s ease-in-out var(--b) infinite; }
    @media (min-width: 640px) { .hx-chip { font-size: .78rem; padding: .34rem .72rem .34rem .34rem; } }
    .hx-chip i { display: grid; place-items: center; width: 1.25rem; height: 1.25rem; border-radius: 999px; background: color-mix(in srgb, var(--c) 22%, transparent); color: var(--c); }
    @media (min-width: 640px) { .hx-chip i { width: 1.5rem; height: 1.5rem; } }
    .hx-chip i svg { width: 62%; height: 62%; }
    .hx-chip.is-ping { box-shadow: inset 0 0 0 1px var(--c), 0 0 22px -6px var(--c); }
    .hx-engine.is-wait .hx-chip { opacity: 0; transform: translateY(10px) scale(.92); }
    @keyframes hxBob { 0%, 100% { translate: 0 0; } 50% { translate: 0 -4px; } }

    /* the core: an emerald brain with a lit disk round it, not a black hole */
    .hx-core { --core: 6.6rem; position: relative; width: var(--core); height: var(--core); margin: 1.4rem 0 .2rem; }
    @media (min-width: 640px) { .hx-core { --core: 8rem; } }
    @media (min-width: 1024px) { .hx-core { --core: 9rem; margin-top: 1rem; } }
    .hx-core > span { position: absolute; display: block; border-radius: 50%; pointer-events: none; }
    .hx-glow { inset: -55%; background: radial-gradient(circle, rgb(245 197 24 / .30) 0%, rgb(120 200 70 / .16) 34%, transparent 66%); animation: hxBreathe 4.5s ease-in-out infinite; }
    .hx-orbit { border: 1px dashed rgb(253 230 138 / .32); }
    .hx-orbit.is-a { inset: -16%; animation: hxSpin 22s linear infinite; }
    .hx-orbit.is-b { inset: -34%; border-color: rgb(134 239 172 / .2); animation: hxSpin 34s linear infinite reverse; }
    .hx-orbit::after { content: ''; position: absolute; top: -3px; left: 50%; width: 6px; height: 6px; margin-left: -3px; border-radius: 50%; background: #fde68a; box-shadow: 0 0 10px #f5c518; }
    .hx-orbit.is-b::after { background: #86efac; box-shadow: 0 0 10px #4ade80; top: auto; bottom: -3px; }
    /* The disk: the back half behind the brain, the front half over it, both turning as one. */
    .hx-ring { inset: -44%; border-radius: 0 !important; transform: rotate(-14deg); }
    .hx-ring.is-back { z-index: 1; -webkit-clip-path: inset(0 0 50% 0); clip-path: inset(0 0 50% 0); }
    .hx-ring.is-front { z-index: 3; -webkit-clip-path: inset(50% 0 0 0); clip-path: inset(50% 0 0 0); }
    .hx-tilt { position: absolute; inset: 0; transform: perspective(40rem) rotateX(73deg); }
    .hx-disk { position: absolute; inset: 0; border-radius: 50%;
        background: conic-gradient(from 0deg, rgb(253 230 138 / 0) 0%, rgb(253 230 138 / .95) 12%, rgb(134 239 172 / .75) 26%, rgb(253 230 138 / 0) 40%,
            rgb(245 197 24 / .85) 58%, rgb(74 222 128 / .6) 74%, rgb(253 230 138 / 0) 90%);
        -webkit-mask: radial-gradient(closest-side, transparent 56%, #000 61%, #000 80%, transparent 100%); mask: radial-gradient(closest-side, transparent 56%, #000 61%, #000 80%, transparent 100%);
        animation: hxSpin 6s linear infinite; }
    .hx-nuc { inset: 0; z-index: 2; overflow: hidden;
        background: radial-gradient(circle at 34% 28%, #6fb846 0%, #346a1c 42%, #16300c 100%);
        box-shadow: 0 0 0 2px rgb(253 230 138 / .55), 0 0 28px 6px rgb(245 197 24 / .32), 0 0 80px 14px rgb(110 190 60 / .22), inset 0 -12px 30px rgb(0 0 0 / .45), inset 0 8px 22px rgb(255 255 255 / .14); }
    .hx-mesh { position: absolute; inset: 9%; width: 82%; height: 82%; overflow: visible; }
    .hx-mesh line { stroke: rgb(253 230 138 / .28); stroke-width: 1; }
    .hx-mesh .fl { fill: none; stroke: #fde68a; stroke-width: 1.6; stroke-linecap: round; stroke-dasharray: .14 .86; animation: hxDash 2.2s linear var(--d) infinite; }
    .hx-mesh circle { fill: #fde68a; transform-box: fill-box; transform-origin: center; animation: hxNode 2.6s ease-in-out var(--d) infinite; }
    @keyframes hxSpin { to { transform: rotate(360deg); } }
    @keyframes hxBreathe { 0%, 100% { opacity: .75; transform: scale(.96); } 50% { opacity: 1; transform: scale(1.04); } }
    @keyframes hxDash { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
    @keyframes hxNode { 0%, 100% { opacity: .45; transform: scale(.8); } 45% { opacity: 1; transform: scale(1.25); } }
    .hx-who { position: relative; z-index: 5; display: flex; align-items: center; gap: .55rem; margin-top: 1.9rem; padding: .35rem .85rem .35rem .35rem; border-radius: 999px;
        background: rgb(14 26 9 / .8); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .32); text-align: left; }
    @media (min-width: 1024px) { .hx-who { margin-top: 2.6rem; } }
    .hx-who img { width: 2rem; height: 2rem; border-radius: 999px; flex: none; box-shadow: 0 0 0 2px rgb(245 197 24 / .7); }
    .hx-who b { display: block; font-size: .76rem; font-weight: 800; color: #fff; }
    .hx-who small { display: block; min-width: 12.5rem; font-size: .72rem; color: #c9d8b8; transition: opacity .28s var(--hp-ease), transform .28s var(--hp-ease); }
    .hx-who small.is-swap { opacity: 0; transform: translateY(4px); }

    /* the cards, shifting: the front one flies off to the farmer, the next comes forward */
    .hx-deck { position: relative; width: 100%; max-width: 15.5rem; height: 10.6rem; margin-top: .7rem; }
    @media (min-width: 1024px) { .hx-deck { height: 11.4rem; margin-top: 1.4rem; } }
    .hx-card { position: absolute; inset: 0; display: flex; flex-direction: column; gap: .45rem; padding: .7rem .75rem; border-radius: 1rem; background: #fff; color: var(--hp-ink);
        box-shadow: 0 26px 40px -24px rgb(0 0 0 / .85), 0 0 0 1px rgb(255 255 255 / .1);
        transform: translateY(calc(var(--p) * -.62rem)) scale(calc(1 - var(--p) * .07)); opacity: calc(1 - var(--p) * .3); z-index: calc(10 - var(--p));
        transition: transform .6s var(--hp-ease), opacity .6s var(--hp-ease); }
    @media (min-width: 640px) { .hx-card { padding: .9rem .95rem; gap: .55rem; border-radius: 1.15rem; } }
    .hx-card.is-going { transform: translate(72%, -6%) rotate(9deg) scale(.86); opacity: 0; transition-duration: .55s; }
    .hx-card.no-tr { transition: none !important; }
    .hx-card-h { display: flex; align-items: center; gap: .45rem; min-width: 0; }
    .hx-card-h img { flex: none; width: 1.55rem; height: 1.55rem; object-fit: contain; }
    .hx-card-h b { font-size: .74rem; font-weight: 800; line-height: 1.2; }
    @media (min-width: 640px) { .hx-card-h img { width: 1.75rem; height: 1.75rem; } .hx-card-h b { font-size: .86rem; } }
    .hx-card p { margin-top: auto; font-size: .7rem; line-height: 1.35; font-weight: 600; color: #4b5563; }
    @media (min-width: 640px) { .hx-card p { font-size: .78rem; } }

    /* each tool's little picture, shared with Step 3 */
    .hx-vis { display: block; width: 100%; height: auto; overflow: visible; }
    .hx-vis text { font-family: inherit; }
    .hx-vis .g { transform-box: fill-box; transform-origin: 0 100%; }
    .hx-vis.is-rank .g { transform-origin: 0 50%; }
    .is-front .hx-vis.is-rank .g, .hx-res .hx-vis.is-rank .g { animation: hxGrowX .8s var(--hp-ease) calc(var(--k) * .12s) backwards; }
    .is-front .hx-vis.is-npk .g, .hx-res .hx-vis.is-npk .g { animation: hxGrowY .7s var(--hp-ease) calc(.2s + var(--k) * .12s) backwards; }
    .is-front .hx-vis.is-cal .b, .hx-res .hx-vis.is-cal .b { animation: hxPick 2.4s ease-in-out infinite; }
    .is-front .hx-vis.is-bug .tg, .hx-res .hx-vis.is-bug .tg { animation: hxPop .5s var(--hp-ease) .35s backwards; }
    .hx-vis.is-bug .g { transform-origin: center; }
    .is-front .hx-vis.is-bug .g, .hx-res .hx-vis.is-bug .g { animation: hxCrawl 3s ease-in-out infinite; }
    .hx-vis.is-sat .w { transform-box: fill-box; transform-origin: center; }
    .is-front .hx-vis.is-sat .w, .hx-res .hx-vis.is-sat .w { animation: hxWeak 1.6s ease-in-out infinite; }
    .hx-vis.is-price .ln { stroke-dasharray: 1; }
    .is-front .hx-vis.is-price .ln, .hx-res .hx-vis.is-price .ln { animation: hxDraw 1.2s var(--hp-ease) backwards; }
    .hx-vis.is-price .pk { transform-box: fill-box; transform-origin: center; }
    .is-front .hx-vis.is-price .pk, .hx-res .hx-vis.is-price .pk { animation: hxPop .45s var(--hp-ease) 1s backwards; }
    @keyframes hxGrowX { from { transform: scaleX(0); } }
    @keyframes hxGrowY { from { transform: scaleY(0); } }
    @keyframes hxDraw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
    @keyframes hxPop { from { opacity: 0; transform: scale(.6); } }
    @keyframes hxPick { 0%, 100% { opacity: 1; } 50% { opacity: .55; } }
    @keyframes hxCrawl { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(5px, -2px); } }
    @keyframes hxWeak { 0%, 100% { transform: scale(1); filter: none; } 50% { transform: scale(1.18); filter: drop-shadow(0 0 4px #f59e0b); } }

    /* the farmer and the harvest that grows with every answer */
    .hx-farmer { position: relative; width: 100%; max-width: 10.5rem; margin-top: 1.6rem; }
    @media (min-width: 640px) and (max-width: 1023.98px) { .hx-farmer { max-width: 12.5rem; } .hx-deck { max-width: 17rem; height: 12rem; } }
    @media (min-width: 1024px) { .hx-farmer { max-width: 13rem; margin-top: 1.2rem; } }
    .hx-farmer svg { display: block; width: 100%; height: auto; overflow: visible; }
    .hx-clump path { fill: none; stroke: #6fbf4a; stroke-width: 2.6; stroke-linecap: round; }
    .hx-clump { transform-box: fill-box; transform-origin: 50% 100%; transform: scaleY(calc(.32 + var(--g) * .68));
        transition: transform .9s var(--hp-ease); transition-delay: calc(var(--k) * 90ms); }
    .hx-clump .hx-pan { opacity: calc((var(--g) - .4) * 1.8); transition: opacity .9s var(--hp-ease); }
    .hx-clump .hx-pan path { stroke: #d9a514; stroke-width: 1.2; }
    .hx-clump .hx-pan ellipse { fill: #f5c518; }
    .hx-sack > g { opacity: 0; transform: translateY(-14px) scale(.7); transform-box: fill-box; transform-origin: 50% 100%;
        transition: opacity .45s var(--hp-ease), transform .55s cubic-bezier(.34,1.56,.64,1); }
    .hx-sack.is-on > g { opacity: 1; transform: none; }
    .hx-scr { transition: fill .3s var(--hp-ease); }
    .hx-farmer.is-ping .hx-scr { fill: #fde68a; }
    .hx-farmer.is-ping .hx-man { animation: hxNod .6s var(--hp-ease); }
    .hx-man { transform-box: fill-box; transform-origin: 50% 100%; }
    @keyframes hxNod { 40% { transform: translateY(-3px); } }
    .hx-toast { position: absolute; z-index: 2; top: -1.3rem; left: 50%; padding: .32rem .7rem; border-radius: 999px; white-space: nowrap;
        font-size: .68rem; font-weight: 900; color: #2b2100; background: var(--hp-sun); box-shadow: 0 10px 24px -10px rgb(245 197 24 / .85);
        opacity: 0; transform: translate(-50%, 8px) scale(.92); transition: opacity .35s var(--hp-ease), transform .45s var(--hp-ease); }
    @media (min-width: 640px) { .hx-toast { font-size: .76rem; } }
    .hx-toast.is-on { opacity: 1; transform: translate(-50%, 0) scale(1); }
    .hx-yield { width: 100%; max-width: 11rem; margin-top: .55rem; }
    .hx-yield-top { display: flex; justify-content: space-between; gap: .4rem; font-size: .66rem; font-weight: 800; color: #c9d8b8; white-space: nowrap; }
    @media (max-width: 399.98px) { .hx-yield-top { font-size: .58rem; } }
    .hx-yield-top b { color: var(--hp-sun); }
    .hx-bar { height: .5rem; margin-top: .3rem; border-radius: 999px; background: rgb(255 255 255 / .1); overflow: hidden; }
    .hx-bar i { display: block; height: 100%; width: calc(var(--v) * 100%); border-radius: inherit; background: linear-gradient(90deg, #4ade80, #f5c518); transition: width .8s var(--hp-ease); }

    /* ---- the steps, left and right ---- */
    .hx-tint { background: #f5f8f0; }
    .hx-grid { display: grid; gap: 2.6rem; align-items: center; }
    @media (min-width: 1024px) {
        .hx-grid { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 4rem; }
        .hx-grid.is-flip .hx-copy { order: 2; }
    }
    .hx-copy .hp-p { margin-top: .95rem; }
    .hx-copy .hp-h2 { text-wrap: balance; }
    .hx-art { min-width: 0; }
    .hx-more { display: inline-flex; align-items: center; gap: .45rem; margin-top: 1.3rem; font-weight: 800; color: var(--hp-green); text-decoration: none; }
    .hx-more svg { width: 1.1rem; height: 1.1rem; transition: transform .28s var(--hp-ease); }
    .hx-more:hover svg { transform: translateX(4px); }
    .hx-ticks { margin: 1.2rem 0 0; padding: 0; list-style: none; display: grid; gap: .6rem; }
    .hx-ticks li { display: flex; gap: .6rem; font-size: .98rem; line-height: 1.5; color: #374151; font-weight: 600; }
    .hx-ticks svg { flex: none; width: 1.35rem; height: 1.35rem; margin-top: .05rem; padding: .22rem; border-radius: 999px; color: #fff; background: var(--hp-green); }

    /* Step 1: the shelf of data */
    .hx-shelf { padding: 1.2rem; border-radius: 1.6rem; background: #fff; box-shadow: 0 30px 60px -36px rgb(20 33 12 / .45), 0 0 0 1px #e3ecd7; }
    .hx-shelf-h { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .4rem .8rem; padding: .1rem .2rem .9rem; }
    .hx-shelf-h b { font-family: var(--font-heading); font-size: 1rem; font-weight: 800; color: var(--hp-ink); }
    .hx-shelf-h span { display: inline-flex; align-items: center; gap: .35rem; font-size: .72rem; font-weight: 700; color: #6b7280; }
    .hx-shelf-h i { display: inline-block; width: .6rem; height: .6rem; border-radius: 999px; margin-left: .35rem; }
    .hx-shelf-h i.is-you, .hx-shelf li.is-you .hx-shelf-ic { background: #e3f0d3; color: var(--hp-green); }
    .hx-shelf-h i.is-you { background: var(--hp-green); }
    .hx-shelf-h i.is-in { background: var(--hp-sun); }
    .hx-shelf ul { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; }
    @media (min-width: 480px) { .hx-shelf ul { grid-template-columns: 1fr 1fr; } }
    .hx-shelf li { display: flex; align-items: center; gap: .65rem; padding: .6rem .7rem; border-radius: 1rem; background: #f7faf3; box-shadow: inset 0 0 0 1px #e8f0de;
        transition: transform .5s var(--hp-ease), opacity .5s var(--hp-ease); transition-delay: calc(var(--i) * 60ms); }
    .reveal:not(.is-visible) .hx-shelf li { opacity: 0; transform: translateY(10px); }
    .hx-shelf li.is-you { background: #f1f8e8; box-shadow: inset 0 0 0 1px #cfe3b8; }
    .hx-shelf-ic { flex: none; display: grid; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: .75rem; background: #fdf3cf; color: #a37c00; }
    .hx-shelf-ic svg { width: 1.1rem; height: 1.1rem; }
    .hx-shelf li span:last-child { min-width: 0; display: grid; gap: .1rem; }
    .hx-shelf li b { font-size: .84rem; font-weight: 800; color: var(--hp-ink); line-height: 1.25; }
    .hx-shelf li small { font-size: .74rem; color: #6b7280; line-height: 1.3; }
    .hx-shelf-f { display: flex; align-items: center; justify-content: center; gap: .55rem; margin-top: .9rem; padding: .7rem .9rem; border-radius: 1rem;
        font-size: .84rem; font-weight: 800; color: #fff; background: linear-gradient(135deg, #2f5219, #4a7c2a); }
    .hx-shelf-f img { width: 1.75rem; height: 1.75rem; border-radius: 999px; box-shadow: 0 0 0 2px var(--hp-sun); }

    /* Step 2: Anee thinking, over a photo of the field */
    .hx-think { position: relative; }
    .hx-think-bg { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; object-position: 56% 46%; border-radius: 1.8rem;
        box-shadow: 0 34px 70px -40px rgb(20 33 12 / .6); }
    .hx-think-card { position: relative; z-index: 2; margin: -4.5rem .8rem 0; padding: 1.05rem 1.05rem 1.1rem; border-radius: 1.3rem; background: #fff;
        box-shadow: 0 30px 60px -28px rgb(20 33 12 / .55), 0 0 0 1px #e3ecd7; }
    @media (min-width: 640px) { .hx-think-card { margin: -5.5rem 1.6rem 0; } }
    .hx-think-tag { display: inline-block; padding: .18rem .55rem; border-radius: 999px; font-size: .66rem; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; color: #6b7280; background: #f1f4ec; }
    .hx-think-q { margin-top: .6rem; padding: .7rem .9rem; border-radius: 1.1rem 1.1rem .3rem 1.1rem; font-size: .92rem; font-weight: 800; color: #fff; background: var(--hp-green); }
    .hx-think-steps { display: grid; gap: .4rem; margin: .8rem 0 0; padding: 0; list-style: none; }
    .hx-think-steps li { display: flex; align-items: center; gap: .55rem; font-size: .82rem; font-weight: 700; color: #374151;
        transition: opacity .45s var(--hp-ease), transform .45s var(--hp-ease); transition-delay: calc(.3s + var(--i) * .35s); }
    .hx-think-ic { flex: none; display: grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: .6rem; background: #eef5e5; color: var(--hp-green); }
    .hx-think-ic svg { width: .95rem; height: .95rem; }
    .hx-think-steps i { margin-left: auto; flex: none; display: grid; place-items: center; width: 1.2rem; height: 1.2rem; border-radius: 999px; background: var(--hp-sun); color: #2b2100;
        transition: transform .4s cubic-bezier(.34,1.56,.64,1); transition-delay: calc(.55s + var(--i) * .35s); }
    .hx-think-steps i svg { width: .75rem; height: .75rem; }
    .hx-think-a { display: flex; align-items: flex-start; gap: .55rem; margin-top: .85rem; transition: opacity .5s var(--hp-ease), transform .5s var(--hp-ease); transition-delay: 1.9s; }
    .hx-think-a img { flex: none; width: 2rem; height: 2rem; border-radius: 999px; box-shadow: 0 0 0 2px var(--hp-sun); }
    .hx-think-a p { padding: .7rem .9rem; border-radius: .3rem 1.1rem 1.1rem 1.1rem; font-size: .88rem; line-height: 1.5; font-weight: 600; color: var(--hp-ink); background: #fdf6d8; box-shadow: inset 0 0 0 1px #f3e3a0; }
    .reveal:not(.is-visible) .hx-think-steps li { opacity: 0; transform: translateX(-8px); }
    .reveal:not(.is-visible) .hx-think-steps i { transform: scale(0); }
    .reveal:not(.is-visible) .hx-think-a { opacity: 0; transform: translateY(8px); }

    /* Step 3: four tools, four answers */
    .hx-results { display: grid; gap: .8rem; }
    @media (min-width: 480px) { .hx-results { grid-template-columns: 1fr 1fr; } }
    .hx-res { display: flex; flex-direction: column; gap: .7rem; padding: 1rem; border-radius: 1.3rem; background: #fff; text-decoration: none; color: inherit;
        box-shadow: 0 22px 44px -30px rgb(20 33 12 / .5), 0 0 0 1px #e3ecd7;
        transition: transform .5s var(--hp-ease), box-shadow .3s var(--hp-ease), opacity .5s var(--hp-ease); transition-delay: 0s, 0s, calc(var(--i) * 80ms); }
    .hx-res:hover { transform: translateY(-3px); box-shadow: 0 28px 50px -30px rgb(20 33 12 / .55), 0 0 0 1.5px var(--hp-green); }
    .reveal:not(.is-visible) .hx-res { opacity: 0; transform: translateY(12px); }
    @media (min-width: 480px) { .hx-res:nth-child(even) { margin-top: 1.4rem; } }
    .hx-res-h { display: flex; align-items: center; gap: .55rem; }
    .hx-res-h img { flex: none; width: 1.9rem; height: 1.9rem; object-fit: contain; }
    .hx-res-h b { font-size: .92rem; font-weight: 800; color: var(--hp-ink); line-height: 1.25; }
    .hx-res small { font-size: .82rem; line-height: 1.5; color: #4b5563; }

    /* the band: your part and Anee's part */
    .hx-split { background: radial-gradient(40rem 22rem at 85% 0%, rgb(245 197 24 / .14), transparent 60%), linear-gradient(160deg, #1d3311 0%, #12210b 100%); }
    .hx-sides { margin: 2.6rem auto 0; max-width: 58rem; display: grid; gap: 1rem; align-items: stretch; }
    @media (min-width: 768px) { .hx-sides { grid-template-columns: minmax(0, .85fr) auto minmax(0, 1.15fr); gap: 1.2rem; } }
    .hx-side { padding: 1.4rem 1.3rem; border-radius: 1.5rem; background: rgb(255 255 255 / .05); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .12); }
    .hx-side.is-anee { background: linear-gradient(150deg, rgb(245 197 24 / .16), rgb(245 197 24 / .04)); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .45), 0 30px 60px -40px rgb(245 197 24 / .5); }
    .hx-side-k { display: flex; align-items: center; gap: .55rem; font-size: .78rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: #a8cc7e; }
    .hx-side.is-anee .hx-side-k { color: var(--hp-sun); }
    .hx-side-k img { width: 1.75rem; height: 1.75rem; border-radius: 999px; box-shadow: 0 0 0 2px var(--hp-sun); }
    .hx-side ul { display: grid; gap: .7rem; margin: 1rem 0 0; padding: 0; list-style: none; }
    .hx-side li { display: flex; gap: .6rem; font-size: .96rem; line-height: 1.45; font-weight: 600; color: #e6eedc; }
    .hx-side li svg { flex: none; width: 1.3rem; height: 1.3rem; margin-top: .05rem; padding: .22rem; border-radius: 999px; color: #14210c; background: #a8cc7e; }
    .hx-side.is-anee li svg { background: var(--hp-sun); }
    .hx-side-plus { display: grid; place-items: center; justify-self: center; width: 2.6rem; height: 2.6rem; border-radius: 999px; font-size: 1.5rem; font-weight: 900; color: #2b2100; background: var(--hp-sun);
        box-shadow: 0 0 0 6px rgb(245 197 24 / .15); align-self: center; }

    /* Step 4: what the farmer gains */
    .hx-wins { display: grid; gap: .7rem; margin-top: 1.4rem; }
    .hx-win { display: flex; align-items: flex-start; gap: .8rem; padding: .85rem .95rem; border-radius: 1.1rem; background: #f7faf3; box-shadow: inset 0 0 0 1px #e3ecd7;
        transition: transform .5s var(--hp-ease), opacity .5s var(--hp-ease); transition-delay: calc(.15s + var(--i) * 90ms); }
    .reveal:not(.is-visible) .hx-win { opacity: 0; transform: translateY(10px); }
    .hx-win-ic { flex: none; display: grid; place-items: center; width: 2.3rem; height: 2.3rem; border-radius: .8rem; color: #2b2100; background: var(--hp-sun); }
    .hx-win-ic svg { width: 1.2rem; height: 1.2rem; }
    .hx-win h3 { font-family: var(--font-heading); font-size: 1rem; font-weight: 800; color: var(--hp-ink); }
    .hx-win p { margin-top: .15rem; font-size: .88rem; line-height: 1.5; color: #4b5563; }
    .hx-photo { position: relative; margin: 0; }
    .hx-photo img { display: block; width: 100%; aspect-ratio: 4 / 4.4; object-fit: cover; object-position: 58% 50%; border-radius: 1.8rem; box-shadow: 0 34px 70px -40px rgb(20 33 12 / .6); }
    @media (min-width: 1024px) { .hx-photo img { aspect-ratio: 4 / 4.8; } }
    .hx-photo-tag { position: absolute; display: inline-flex; align-items: center; gap: .45rem; padding: .48rem .8rem .48rem .48rem; border-radius: 999px; white-space: nowrap;
        font-size: .78rem; font-weight: 800; color: var(--hp-ink); background: #fff; box-shadow: 0 18px 34px -16px rgb(0 0 0 / .55);
        transition: opacity .55s var(--hp-ease), transform .55s var(--hp-ease); }
    .hx-photo-tag i { display: grid; place-items: center; width: 1.4rem; height: 1.4rem; border-radius: 999px; background: var(--hp-sun); color: #2b2100; }
    .hx-photo-tag i svg { width: .85rem; height: .85rem; }
    .hx-photo-tag.is-a { top: 7%; left: .6rem; transition-delay: .3s; }
    .hx-photo-tag.is-b { bottom: 27%; right: .6rem; transition-delay: .5s; }
    .hx-photo-tag.is-c { bottom: 8%; left: .6rem; transition-delay: .7s; }
    @media (min-width: 1024px) { .hx-photo-tag.is-a, .hx-photo-tag.is-c { left: -1.2rem; } .hx-photo-tag.is-b { right: -1.2rem; } }
    .reveal:not(.is-visible) .hx-photo-tag { opacity: 0; transform: translateY(10px) scale(.94); }

    /* Step 5: the season loop */
    .hx-loop { position: relative; width: min(100%, 24rem); aspect-ratio: 1; margin: 0 auto; }
    .hx-loop > svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .hx-loop-run { stroke-dasharray: 22 78; transform-box: view-box; transform-origin: 120px 120px; transform: rotate(-90deg); animation: hxLoopRun 8s linear infinite; }
    .hx-loop-dot { transform-box: view-box; transform-origin: 120px 120px; animation: hxSpin 8s linear infinite; }
    @keyframes hxLoopRun { from { stroke-dashoffset: 22; } to { stroke-dashoffset: -78; } }
    .hx-loop-n { position: absolute; display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .75rem .4rem .4rem; border-radius: 999px; white-space: nowrap;
        font-size: .82rem; font-weight: 800; color: var(--hp-ink); background: #fff; box-shadow: 0 14px 28px -16px rgb(20 33 12 / .5), 0 0 0 1px #e3ecd7; transform: translate(-50%, -50%); }
    .hx-loop-n i { display: grid; place-items: center; width: 1.6rem; height: 1.6rem; border-radius: 999px; background: #e3f0d3; color: var(--hp-green); }
    .hx-loop-n i svg { width: .9rem; height: .9rem; }
    .hx-loop-n.is-t { left: 50%; top: 13.3%; }
    .hx-loop-n.is-r { left: 86.7%; top: 50%; }
    .hx-loop-n.is-b { left: 50%; top: 86.7%; }
    .hx-loop-n.is-l { left: 13.3%; top: 50%; }
    .hx-loop-mid { position: absolute; left: 50%; top: 50%; width: 52%; transform: translate(-50%, -50%); display: grid; justify-items: center; gap: .2rem; text-align: center; }
    .hx-loop-mid img { width: 3.2rem; height: 3.2rem; border-radius: 999px; box-shadow: 0 0 0 3px var(--hp-sun), 0 14px 28px -12px rgb(20 33 12 / .5); margin-bottom: .35rem; }
    .hx-loop-mid b { font-family: var(--font-heading); font-size: 1rem; font-weight: 800; color: var(--hp-ink); line-height: 1.2; }
    .hx-loop-mid small { font-size: .78rem; color: #6b7280; }

    /* FAQ */
    .hx-faq { margin-top: 2.25rem; display: grid; gap: .75rem; }
    .hx-qa { border-radius: 1.2rem; background: #fff; border: 1px solid #e3ecd7; overflow: hidden; }
    .hx-qa summary { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.05rem 1.2rem; cursor: pointer; list-style: none; }
    .hx-qa summary::-webkit-details-marker { display: none; }
    .hx-qa summary h3 { font-family: var(--font-heading); font-size: 1.02rem; font-weight: 800; color: var(--hp-ink); }
    .hx-qa-plus { position: relative; flex: none; width: 1.9rem; height: 1.9rem; border-radius: 999px; background: #eaf4dd; transition: background-color .28s var(--hp-ease); }
    .hx-qa-plus::before, .hx-qa-plus::after { content: ''; position: absolute; left: 50%; top: 50%; width: .8rem; height: 2px; margin: -1px 0 0 -.4rem; border-radius: 2px; background: var(--hp-deep); }
    .hx-qa-plus::after { transform: rotate(90deg); transition: transform .28s var(--hp-ease); }
    .hx-qa[open] .hx-qa-plus { background: var(--hp-sun); }
    .hx-qa[open] .hx-qa-plus::after { transform: rotate(0deg); }
    .hx-qa-a { padding: 0 1.2rem 1.15rem; animation: hxRise .35s var(--hp-ease); }
    .hx-qa-a p { font-size: .96rem; line-height: 1.7; color: #4b5563; }
    .hx-qa-a a { font-weight: 800; color: var(--hp-green); text-decoration: underline; text-underline-offset: 3px; }
    @keyframes hxRise { from { opacity: 0; transform: translateY(-4px); } }

    /* The way in at the foot (2026-10-28). */
    .hwi { padding: 4.5rem 1rem; background: linear-gradient(180deg, #0d1609 0%, #13210d 30%, #f3f8ec 30%, #f3f8ec 100%); }
    @media (min-width: 640px) { .hwi { padding: 5.5rem 1.5rem; } }
    .hwi-in { max-width: 72rem; margin: 0 auto; }
    .hwi-card { position: relative; display: grid; gap: 1.6rem; padding: 1.8rem 1.3rem; border-radius: 1.8rem; overflow: hidden; color: #eef4e6;
        background: radial-gradient(40rem 22rem at 90% -10%, rgb(245 197 24 / .18), transparent 60%), linear-gradient(150deg, #2a4a17 0%, #1a2e10 55%, #12200b 100%);
        box-shadow: 0 40px 80px -40px rgb(13 22 9 / .8), inset 0 0 0 1px rgb(245 197 24 / .25); }
    @media (min-width: 900px) { .hwi-card { grid-template-columns: minmax(0, 1.25fr) minmax(0, .9fr); align-items: center; gap: 2.4rem; padding: 2.8rem 2.6rem; } }
    .hwi-kick { font-size: .74rem; font-weight: 900; letter-spacing: .14em; text-transform: uppercase; color: #a8cc7e; }
    .hwi-h { margin-top: .5rem; font-family: var(--font-heading); font-size: clamp(1.8rem, 4.4vw, 2.7rem); font-weight: 800; line-height: 1.1; color: #fff; text-wrap: balance; }
    .hwi-h em { font-style: normal; color: #f5c518; }
    .hwi-p { margin-top: .9rem; font-size: 1rem; line-height: 1.65; color: #c9d8b8; }
    .hwi-pts { display: grid; gap: .45rem; margin: 1rem 0 0; padding: 0; list-style: none; }
    .hwi-pts li { display: flex; align-items: center; gap: .55rem; font-size: .92rem; font-weight: 700; color: #eef4e6; }
    .hwi-pts svg { flex: none; width: 1.3rem; height: 1.3rem; padding: .2rem; border-radius: 999px; color: #2b2100; background: #f5c518; }
    .hwi-btns { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1.4rem; }
    .hwi-ghost { display: inline-flex; align-items: center; padding: .8rem 1.3rem; border-radius: .9rem; font-weight: 800; color: #fff; border: 1.5px solid rgb(255 255 255 / .3);
        background: rgb(255 255 255 / .04); transition: background-color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1); }
    .hwi-ghost:hover { background: rgb(255 255 255 / .1); border-color: rgb(255 255 255 / .5); }
    .hwi-doors { display: grid; gap: .7rem; }
    .hwi-door { display: flex; align-items: center; gap: .85rem; padding: 1rem 1rem; border-radius: 1.2rem; color: #eef4e6; background: rgb(255 255 255 / .06);
        box-shadow: inset 0 0 0 1px rgb(255 255 255 / .1); transition: transform .3s cubic-bezier(.22,1,.36,1), background-color .3s cubic-bezier(.22,1,.36,1), box-shadow .3s cubic-bezier(.22,1,.36,1); }
    .hwi-door:hover { transform: translateY(-3px); background: rgb(255 255 255 / .1); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .5); }
    .hwi-door img { flex: none; width: 3.2rem; height: 3.2rem; }
    .hwi-door span { flex: 1; min-width: 0; display: grid; gap: .15rem; }
    .hwi-door b { font-size: .98rem; font-weight: 800; color: #fff; }
    .hwi-door small { font-size: .8rem; color: #b9caa8; }
    .hwi-door > svg { flex: none; width: 1.2rem; height: 1.2rem; color: #a8cc7e; transition: transform .3s cubic-bezier(.22,1,.36,1); }
    .hwi-door:hover > svg { transform: translateX(3px); color: #f5c518; }
    .hwi-door.is-gold { background: linear-gradient(135deg, rgb(245 197 24 / .2), rgb(245 197 24 / .06)); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .45); }

    /* Off screen, nothing in the engine moves (after the animation shorthands, or they reset the play state). */
    .hx-engine:not(.is-live) *, .hx-engine:not(.is-live) *::after { animation-play-state: paused !important; }
    @media (prefers-reduced-motion: reduce) {
        .hx-engine *, .hx-engine *::after, .hx-vis *, .hx-loop *, .hx-qa-a { animation: none !important; }
        .hx-card, .hx-chip, .hx-shelf li, .hx-think-steps li, .hx-think-steps i, .hx-think-a, .hx-res, .hx-win, .hx-photo-tag, .hwi-door, .hwi-door > svg, .hwi-ghost { transition: none !important; }
    }
</style>
@endpush

@push('scripts')
<script>
/*
 * The engine on How It Works (2026-12-24). Data streams from each chip into the core and spirals in, the analysis
 * streams out to the cards, and every few seconds the front card flies to the farmer, whose crop grows a step.
 * The streams are drawn on two canvases (the trails on the lower one, the bits of text and bright heads on the top
 * one); the routes are measured from layout boxes, so the chips' bobbing never moves them. It runs only while the
 * engine is on screen and the tab is open. With less motion asked for, it draws the routes once and stands still.
 */
(() => {
    const root = document.querySelector('[data-hx-engine]');
    if (!root) return;
    const [cvA, cvB] = root.querySelectorAll('.hx-flow');
    const ca = cvA.getContext('2d'), cb = cvB.getContext('2d');
    const core = root.querySelector('[data-hx-core]');
    const deck = root.querySelector('[data-hx-deck]');
    const farmer = root.querySelector('[data-hx-farmer]');
    const say = root.querySelector('[data-hx-say]');
    const toast = root.querySelector('[data-hx-toast]');
    const bar = root.querySelector('[data-hx-bar]');
    const state = root.querySelector('[data-hx-state]');
    const chips = [...root.querySelectorAll('.hx-chip')];
    const cards = [...deck.querySelectorAll('.hx-card')];
    const sacks = [...farmer.querySelectorAll('.hx-sack')];
    const html = document.documentElement;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches || html.classList.contains('sm-still');
    const lite = html.classList.contains('sm-lite');
    let says = [];
    try { says = JSON.parse(root.dataset.says || '[]'); } catch (_) { says = []; }
    const bits = chips.map((c) => (c.dataset.t || '').split('|').filter(Boolean));
    const cols = chips.map((c) => c.dataset.c || '#fde68a');

    // The disk's tilt, so the spiral lies on it.
    const TILT = -14 * Math.PI / 180, CT = Math.cos(TILT), ST = Math.sin(TILT), FLAT = 0.36;

    const off = (el) => {
        let x = 0, y = 0, n = el;
        while (n && n !== root) { x += n.offsetLeft; y += n.offsetTop; n = n.offsetParent; }
        return { x, y, w: el.offsetWidth, h: el.offsetHeight };
    };

    let W = 0, H = 0, geo = null;
    function measure() {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = root.clientWidth; H = root.clientHeight;
        [cvA, cvB].forEach((cv) => { cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr); });
        [ca, cb].forEach((c) => { c.setTransform(dpr, 0, 0, dpr, 0, 0); c.lineCap = 'round'; });
        cb.font = '700 10px Inter, system-ui, sans-serif';
        const c = off(core), d = off(deck), f = off(farmer);
        geo = {
            core: { x: c.x + c.w / 2, y: c.y + c.h / 2, r: c.w / 2 },
            deck: d,
            // the phone in the farmer's hand (113, 115 in the drawing's 200 x 210)
            farm: { x: f.x + f.w * 0.565, y: f.y + f.w * (115 / 200) },
            src: chips.map((ch) => { const b = off(ch); return { x: b.x + b.w / 2, y: b.y + b.h / 2, w: b.w, h: b.h }; }),
        };
        if (still) drawStill();
    }

    // A point on the disk's ellipse round the core, angle a, radius r.
    const onDisk = (a, r) => {
        const ex = Math.cos(a) * r, ey = Math.sin(a) * r * FLAT;
        return [geo.core.x + ex * CT - ey * ST, geo.core.y + ex * ST + ey * CT];
    };
    const bez = (a, c, b, u) => { const v = 1 - u; return [v * v * a[0] + 2 * v * u * c[0] + u * u * b[0], v * v * a[1] + 2 * v * u * c[1] + u * u * b[1]]; };
    const bend = (a, b, k) => {
        const dx = b[0] - a[0], dy = b[1] - a[1], L = Math.hypot(dx, dy) || 1, s = (Math.random() - .5) * L * k;
        return [(a[0] + b[0]) / 2 - dy / L * s, (a[1] + b[1]) / 2 + dx / L * s];
    };

    const P = [];
    const MAX = lite ? 90 : 240;
    function spawnIn() {
        if (P.length > MAX) return;
        const i = (Math.random() * chips.length) | 0, s = geo.src[i], C = geo.core;
        const ang = Math.atan2(s.y - C.y, s.x - C.x) + (Math.random() - .5) * 1.2;
        const R = C.r * 1.55;
        const a = [s.x + (Math.random() - .5) * s.w * .5, s.y + (Math.random() - .5) * s.h * .4];
        const b = onDisk(ang, R);
        const t = bits[i].length && Math.random() < (lite ? .08 : .18) ? bits[i][(Math.random() * bits[i].length) | 0] : null;
        P.push({ k: 0, u: 0, d: 1.5 + Math.random() * 1.3, a, b, c: bend(a, b, .55), ang, R, col: cols[i], t, s: 1.1 + Math.random() * 1.5, px: a[0], py: a[1] });
        if (t) { const ch = chips[i]; ch.classList.add('is-ping'); clearTimeout(ch._p); ch._p = setTimeout(() => ch.classList.remove('is-ping'), 420); }
    }
    function spawnLine(from, to, col, d) {
        if (P.length > MAX) return;
        P.push({ k: 1, u: 0, d, a: from, b: to, c: bend(from, to, .4), col, s: 1.3 + Math.random() * 1.4, px: from[0], py: from[1] });
    }
    function spawnOut() {
        const C = geo.core, D = geo.deck;
        const to = [D.x + D.w * (.2 + Math.random() * .6), D.y + D.h * (.2 + Math.random() * .6)];
        const a = Math.atan2(to[1] - C.y, to[0] - C.x) + (Math.random() - .5) * .7;
        spawnLine([C.x + Math.cos(a) * C.r * .95, C.y + Math.sin(a) * C.r * .95], to, Math.random() < .6 ? '#fde68a' : '#86efac', .9 + Math.random() * .5);
    }
    function spawnGive() {
        const D = geo.deck, F = geo.farm;
        spawnLine([D.x + D.w * (.3 + Math.random() * .5), D.y + D.h * (.25 + Math.random() * .5)], [F.x + (Math.random() - .5) * 8, F.y + (Math.random() - .5) * 8],
            Math.random() < .5 ? '#bef264' : '#fde68a', .8 + Math.random() * .5);
    }

    function place(p, dt) {
        p.u += dt / p.d;
        if (p.u >= 1) return null;
        if (p.k === 0) {
            const SPL = .7;
            if (p.u < SPL) {
                const e = p.u / SPL, q = e * .45 + e * e * (3 - 2 * e) * .55;
                const [x, y] = bez(p.a, p.c, p.b, q);
                p.ta = Math.min(1, e * 5, (1 - e) * 1.8);
                return [x, y, Math.min(1, p.u * 6), p.s];
            }
            p.ta = 0;
            // into the core: round and round on the disk, closer each turn
            const v = (p.u - SPL) / (1 - SPL);
            const [x, y] = onDisk(p.ang + v * Math.PI * 2.3, p.R * Math.pow(1 - v, 1.25));
            return [x, y, 1 - v * v, p.s * (1 - v * .55)];
        }
        const e = p.u, q = e * e * (3 - 2 * e);
        const [x, y] = bez(p.a, p.c, p.b, q);
        return [x, y, Math.min(1, e * 6, (1 - e) * 5), p.s];
    }

    function draw(dt) {
        // Trails: fade what was drawn and keep the canvas see through.
        ca.globalCompositeOperation = 'destination-out';
        ca.globalAlpha = 1;
        ca.fillStyle = 'rgba(0,0,0,.3)';
        ca.fillRect(0, 0, W, H);
        ca.globalCompositeOperation = 'lighter';
        cb.clearRect(0, 0, W, H);
        for (let i = P.length - 1; i >= 0; i--) {
            const p = P[i], at = place(p, dt);
            if (!at) { P.splice(i, 1); continue; }
            const [x, y, al, sz] = at;
            ca.globalAlpha = al * .9; ca.strokeStyle = p.col; ca.lineWidth = sz;
            ca.beginPath(); ca.moveTo(p.px, p.py); ca.lineTo(x, y); ca.stroke();
            p.px = x; p.py = y;
            cb.globalAlpha = al; cb.fillStyle = '#fffbe8';
            cb.beginPath(); cb.arc(x, y, sz * .62, 0, 6.2832); cb.fill();
            if (p.t && p.ta > .05) { cb.globalAlpha = p.ta * .92; cb.fillStyle = p.col; cb.fillText(p.t, x + 6, y - 5); }
        }
        ca.globalAlpha = 1; cb.globalAlpha = 1;
    }

    // Less motion: the routes drawn once, faint and dotted.
    function drawStill() {
        ca.clearRect(0, 0, W, H); cb.clearRect(0, 0, W, H);
        ca.setLineDash([2, 5]); ca.lineWidth = 1.2; ca.globalAlpha = .4;
        const line = (a, b, col) => { const c = [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]; ca.strokeStyle = col; ca.beginPath(); ca.moveTo(a[0], a[1]); ca.quadraticCurveTo(c[0], c[1], b[0], b[1]); ca.stroke(); };
        geo.src.forEach((s, i) => line([s.x, s.y], onDisk(Math.atan2(s.y - geo.core.y, s.x - geo.core.x), geo.core.r * 1.3), cols[i]));
        const D = geo.deck;
        line([geo.core.x, geo.core.y], [D.x + D.w / 2, D.y + D.h / 2], '#fde68a');
        line([D.x + D.w / 2, D.y + D.h / 2], [geo.farm.x, geo.farm.y], '#bef264');
        ca.setLineDash([]); ca.globalAlpha = 1;
    }

    // The deck: the front card flies to the farmer, the rest come forward, the farmer's crop grows a step.
    let order = cards.map((_, i) => i), grown = 0;
    function lay() {
        order.forEach((ci, pos) => {
            const c = cards[ci];
            c.style.setProperty('--p', pos);
            c.classList.toggle('is-front', pos === 0);
            if (pos === 0) c.removeAttribute('aria-hidden'); else c.setAttribute('aria-hidden', 'true');
        });
    }
    function next() {
        const gone = order.shift(); order.push(gone);
        const f = cards[gone];
        f.classList.add('is-going');
        lay();
        for (let i = 0; i < (lite ? 5 : 12); i++) setTimeout(spawnGive, i * 40);
        setTimeout(() => { f.classList.add('no-tr'); f.classList.remove('is-going'); void f.offsetWidth; f.classList.remove('no-tr'); }, 620);
        setTimeout(() => grow(f), 520);
    }
    function grow(card) {
        if (grown >= cards.length) grown = 0;
        grown++;
        const v = grown / cards.length;
        farmer.style.setProperty('--g', v.toFixed(3));
        bar.style.setProperty('--v', v.toFixed(3));
        sacks.forEach((s, i) => s.classList.toggle('is-on', i < Math.round(v * sacks.length - .34)));
        state.textContent = grown === 1 ? 'New season' : (grown >= cards.length ? 'Harvest time' : 'Growing');
        toast.textContent = '+ ' + (card.dataset.win || '');
        toast.classList.remove('is-on'); void toast.offsetWidth; toast.classList.add('is-on');
        clearTimeout(toast._t); toast._t = setTimeout(() => toast.classList.remove('is-on'), 1700);
        farmer.classList.remove('is-ping'); void farmer.offsetWidth; farmer.classList.add('is-ping');
        clearTimeout(farmer._t); farmer._t = setTimeout(() => farmer.classList.remove('is-ping'), 650);
    }
    let si = 0;
    function sayNext() {
        if (!says.length) return;
        say.classList.add('is-swap');
        setTimeout(() => { si = (si + 1) % says.length; say.textContent = says[si]; say.classList.remove('is-swap'); }, 280);
    }

    measure();
    if (window.ResizeObserver) new ResizeObserver(() => measure()).observe(root);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(measure);
    window.addEventListener('load', measure);

    if (still) {
        farmer.style.setProperty('--g', '1'); bar.style.setProperty('--v', '1');
        sacks.forEach((s) => s.classList.add('is-on')); state.textContent = 'Harvest time';
        return;
    }

    // Chips come in when the engine first shows.
    root.classList.add('is-wait');
    const RATE = lite ? { in: 9, out: 4, give: 1.2 } : { in: 30, out: 11, give: 3 };
    const DECK = lite ? 3.4 : 2.7, SAY = 2;
    const acc = { in: 0, out: 0, give: 0, deck: -1.2, say: 0 };
    let raf = 0, last = 0, onScreen = false;
    function frame(now) {
        raf = requestAnimationFrame(frame);
        const dt = Math.min(.05, last ? (now - last) / 1000 : 0); last = now;
        acc.in += dt * RATE.in; while (acc.in >= 1) { acc.in--; spawnIn(); }
        acc.out += dt * RATE.out; while (acc.out >= 1) { acc.out--; spawnOut(); }
        acc.give += dt * RATE.give; while (acc.give >= 1) { acc.give--; spawnGive(); }
        acc.deck += dt; if (acc.deck >= DECK) { acc.deck = 0; next(); }
        acc.say += dt; if (acc.say >= SAY) { acc.say = 0; sayNext(); }
        draw(dt);
    }
    function play() {
        const on = onScreen && !document.hidden;
        if (on && !raf) { last = 0; raf = requestAnimationFrame(frame); root.classList.add('is-live'); }
        else if (!on && raf) { cancelAnimationFrame(raf); raf = 0; root.classList.remove('is-live'); }
    }
    new IntersectionObserver((es) => {
        es.forEach((e) => {
            onScreen = e.isIntersecting;
            if (onScreen && root.classList.contains('is-wait')) { measure(); root.classList.remove('is-wait'); }
            play();
        });
    }, { threshold: .08 }).observe(root);
    document.addEventListener('visibilitychange', play);
})();
</script>
@endpush
