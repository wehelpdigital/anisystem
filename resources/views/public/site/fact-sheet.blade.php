@extends('layouts.public')

{{-- A short fact sheet (2026-10-08): one pest, disease or weed of the field
     catalogue that has no profile page written yet. Everything on it comes
     from its row (App\Support\FieldCatalogue): its names, the crops it
     troubles, where it shows, what to spray or why not, and the sources it
     was taken from. Kept out of search engines until a full page replaces it
     (SitePageController::show). --}}
@include('public.partials.site-css')
@include('public.site.css')

@php
    $S = \App\Support\SitePages::class;
    $F = \App\Support\FieldCatalogue::class;
    $P = \App\Support\ProblemCatalogue::class;
    $W = \App\Support\WeedControl::class;
    $isWeed = $section === 'weeds';
    $isPest = $section === 'pests';
    $crops = collect($e['crops'])->filter(fn ($c) => isset($F::crops()[$c]))->values();
    $firstCrop = $crops->first() ?? 'rice';
    $noun = $isWeed ? 'weed' : ($isPest ? 'pest' : 'disease');
    // The local names, when they are names and not a sentence about them.
    $local = trim((string) $e['local']);
    $local = preg_match('/\b(is|are|call|called|means)\b/i', $local) ? '' : $local;
    $shelf = $isWeed ? null : ($F::SHELVES[$e['group']] ?? null);
    $hue = $isWeed ? (['grasses' => 98, 'sedges' => 168, 'broadleaves' => 38][$e['group']] ?? 98) : ($P::KINDS[$e['kind']] ?? 98);
    $where = $isWeed ? collect() : collect($isPest ? $e['parts'] : $e['signs'])->map(fn ($k) => ($isPest ? $P::PARTS : $P::SIGNS)[$k] ?? null)->filter()->values();
    // The address's own words in the title when the name has none of them (2026-12-15, a site checker's test of
    // the URL against the title): /weeds/talahib is "Wild sugarcane (talahib)", /diseases/tospovirus leads with it.
    $slugWords = array_values(array_filter(explode('-', $slug), fn ($w) => strlen($w) > 3));
    $nameLow = mb_strtolower($e['name']);
    $missing = array_filter($slugWords, fn ($w) => ! str_contains($nameLow, rtrim($w, 's')));
    $tName = $e['name'];
    $shortName = trim((string) preg_replace('/\s*\([^)]*\)/', '', $e['name']));
    $tShort = $shortName;
    if ($slugWords && count($missing) * 2 > count($slugWords)) {
        $label = str_replace('-', ' ', $slug);
        $tName = $e['name'] . ' (' . $label . ')';
        $tShort = ucfirst($label);
    }
    $title = $tName . ($isWeed ? ': How to Tell It and Control It' : ': Signs and What to Spray');
    // The <title> held to 60 characters (2026-11-18 SEO audit: eight sheets ran to 67 to 79). The page's own heading
    // keeps the full name; the title drops the site name, then shortens its tail, then the words in brackets.
    $tails = $isWeed ? [': How to Tell It and Control It', ': How to Control It', ''] : [': Signs and What to Spray', ': Signs and Control', ''];
    $seoTitle = $title . ' | anee.io';
    $tries = [[$tName, $tails[0]], [$tName, $tails[1]], [$tShort, $tails[0]], [$tShort, $tails[1]], [$tName, ''], [$tShort, '']];
    foreach ($tries as [$nm, $tail]) {
        foreach ([' | anee.io', ''] as $site) {
            if (mb_strlen($seoTitle) > 60 && mb_strlen($nm . $tail . $site) <= 60) {
                $seoTitle = $nm . $tail . $site;
            }
        }
    }
    $desc = \Illuminate\Support\Str::limit(trim($e['hint'] . ' ' . ($isWeed ? 'A weed of ' : 'Found on ') . $crops->take(4)->map(fn ($c) => $F::cropWord($c))->join(', ', ' and ') . ' in the Philippines.'), 155);
    $canonical = $S::url($section, $slug);
    // Its photo (freely licensed, credited), when one has been found.
    $photo = $F::photo($section, $slug);
@endphp

@section('title_full', $seoTitle)
@section('meta_description', $desc)

@push('head')
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $canonical }}">
    @if ($photo)<meta property="og:image" content="{{ $S::img($photo['src']) }}">@endif
    <style>
        .fs-kind { display: inline-flex; align-items: center; gap: .35rem; padding: .2rem .6rem; border-radius: 999px; font-size: .72rem; font-weight: 800; letter-spacing: .05em;
            text-transform: uppercase; color: hsl(var(--g) 55% 22%); background: hsl(var(--g) 55% 91%); }
        .fs-sheet { display: inline-flex; align-items: center; gap: .35rem; font-size: .8rem; font-weight: 700; color: #6b7280; }
        .fs-sheet svg { width: .95rem; height: .95rem; }
        .fs-box { margin-top: 1.4rem; padding: 1.1rem 1.15rem; border-radius: 1.1rem; background: #fff; border: 1px solid #e5ebdf; }
        .fs-box:first-child { margin-top: 0; }
        .fs-box > h2 { margin: 0 0 .7rem !important; font-family: var(--font-heading); font-size: 1.15rem !important; font-weight: 800; color: #14210c; }
        .fs-box > p { margin: 0; font-size: .97rem; line-height: 1.65; color: #374151; }
        .fs-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
        .fs-chips a, .fs-chips span { display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .7rem; border-radius: .8rem; font-size: .88rem; font-weight: 700;
            color: #14210c; background: #f6f8f3; border: 1px solid #e5ebdf; text-decoration: none; transition: border-color .28s cubic-bezier(.22,1,.36,1), background-color .28s cubic-bezier(.22,1,.36,1); }
        .fs-chips a:hover { border-color: #a8cc7e; background: #fff; }
        .fs-chips i { font-style: normal; font-size: 1.05rem; }
        .fs-ais { display: flex; flex-wrap: wrap; gap: .4rem; }
        .fs-ais li { display: inline-flex; align-items: center; gap: .45rem; padding: .35rem .4rem .35rem .7rem; border-radius: .8rem; background: #f6f8f3; border: 1px solid #e1e9d7;
            font-size: .9rem; font-weight: 700; color: #14210c; }
        .fs-ais li i { font-style: normal; font-size: .7rem; font-weight: 800; padding: .14rem .45rem; border-radius: 999px; color: #2d5016; background: #e4efd4; white-space: nowrap; }
        .fs-ais li.is-plain { padding-right: .7rem; }
        .shop { display: inline-flex; gap: .25rem; }
        .shop a { display: inline-flex; align-items: center; min-height: 1.45rem; padding: .1rem .45rem; border-radius: 999px; font-size: .62rem; font-weight: 800; color: #fff; text-decoration: none;
            transition: transform .28s cubic-bezier(.22,1,.36,1), filter .28s cubic-bezier(.22,1,.36,1); }
        .shop a:hover { transform: translateY(-1px); filter: brightness(1.08); }
        .shop a.is-sp { background: #ee4d2d; } .shop a.is-lz { background: #1a1aa6; }
        @media (prefers-reduced-motion: reduce) { .shop a { transition: none; } }
        .fs-legend { margin-top: .7rem !important; font-size: .84rem !important; color: #6b7280 !important; }
        .fs-no { display: flex; gap: .55rem; align-items: flex-start; padding: .75rem .85rem; border-radius: .9rem; font-size: .93rem; line-height: 1.55; color: #6b4a00; background: #fff8e6; border: 1px solid #f5d98a; }
        .fs-no svg { flex: none; width: 1.1rem; height: 1.1rem; margin-top: .15rem; color: #c79e00; }
        .fs-list { display: grid; gap: .45rem; margin: 0; padding: 0; list-style: none; }
        .fs-list li { position: relative; padding-left: 1.15rem; font-size: .97rem; line-height: 1.6; color: #374151; }
        .fs-list li::before { content: ''; position: absolute; left: .25rem; top: .62em; width: .4rem; height: .4rem; border-radius: 999px; background: #86b556; }
        .fs-src { display: grid; gap: .35rem; margin: 0; padding: 0; list-style: none; }
        .fs-src a { font-size: .9rem; font-weight: 700; color: #3d6823; text-decoration: underline; text-underline-offset: 3px; overflow-wrap: anywhere; }
        .fs-more { display: grid; gap: .1rem; }
        .fs-more a { display: flex; align-items: center; gap: .4rem; min-height: 2.4rem; font-size: .92rem; font-weight: 700; color: #3d6823; text-decoration: none; }
        .fs-more a:hover { text-decoration: underline; }
        .fs-more a svg { flex: none; width: .85rem; height: .85rem; color: #86b556; }
        @media (prefers-reduced-motion: reduce) { .fs-chips a { transition: none; } }
    </style>
@endpush

@section('content')
    <article>
        <header class="sp-hero">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-8 sm:pt-10 pb-8">
                <nav class="sp-crumbs" aria-label="Breadcrumb">
                    <a href="{{ url('/') }}">Home</a>
                    <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    <a href="{{ $S::url($section) }}">{{ $meta['crumb'] }}</a>
                    <span class="sp-here">
                        <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        <span class="truncate max-w-[14rem] sm:max-w-none" aria-current="page">{{ $e['name'] }}</span>
                    </span>
                </nav>
                <div class="mt-5">
                    @if ($isWeed)
                        <a href="{{ $S::url('weeds') }}?group={{ $e['group'] }}#catalogue" class="sp-chip">{{ $W::GROUPS[$e['group']]['label'] ?? 'Weeds' }}</a>
                    @else
                        <a href="{{ $S::url($section) }}?group={{ $e['group'] }}#catalogue" class="sp-chip">{{ $shelf[0] ?? ucfirst($section) }}</a>
                        <a href="{{ $S::helperUrl($section, $firstCrop) }}" class="sp-finder-link">{{ $isPest ? 'Not sure it is this pest? Use the Pest Finder in anee.io' : 'Not sure it is this disease? Use the Disease Finder in anee.io' }} ›</a>
                    @endif
                    <h1 class="sp-h1 mt-3">{{ $e['name'] }}</h1>
                    @if (trim($e['hint']) !== '')<p class="sp-lead mt-4">{{ $e['hint'] }}</p>@endif
                    @if ($crops->count())<p class="sp-lead mt-4">{{ $isWeed ? 'A weed of ' : 'Found on ' }}{{ $crops->take(5)->map(fn ($c) => $F::cropWord($c))->unique()->join(', ', ' and ') }} in the Philippines.@if ($local !== '') Also called {{ rtrim($local, '. ') }}.@endif</p>@endif
                    <div class="sp-meta mt-4">
                        @if ($e['sci'] !== '' && $e['sci'] !== $e['name'])<span class="italic">{{ $e['sci'] }}</span>@endif
                        <span class="fs-kind" style="--g: {{ $hue }}">{{ $isWeed ? ($W::GROUPS[$e['group']]['label'] ?? '') . ($e['life'] !== '' ? ', ' . strtolower($e['life']) : '') : $e['kind'] }}</span>
                        <span class="fs-sheet"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z"/></svg>Fact sheet</span>
                    </div>
                </div>
                @if ($photo)
                    <figure class="sp-figure mt-7">
                        <img src="{{ $S::img($photo['src']) }}" @if (! empty($photo['thumb'])) srcset="{{ $S::img($photo['thumb']) }} 480w, {{ $S::img($photo['src']) }} 1200w" sizes="(min-width: 1152px) 1088px, calc(100vw - 2rem)" @endif alt="{{ $photo['alt'] ?? $e['name'] }}" width="1600" height="800" fetchpriority="high" referrerpolicy="no-referrer">
                        @if (trim((string) ($photo['credit'] ?? '')) !== '')<figcaption>Photo: {{ $photo['credit'] }}</figcaption>@endif
                    </figure>
                @endif
            </div>
        </header>
        {{-- The title and the answer are whole here: show them now, the rest streams in below (partials.boot-veil). --}}
        <script>window.__bootEarly && window.__bootEarly();</script>

        <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-7 pb-10 sm:py-14">
            <div class="sp-wrap">
                <div class="sp-body">
                    @if ($local !== '')
                        <section class="fs-box">
                            <h2>Also called</h2>
                            <p>{{ $local }}</p>
                        </section>
                    @endif

                    <section class="fs-box">
                        <h2>{{ $isWeed ? 'Crops it troubles' : ($isPest ? 'Crops it attacks' : 'Crops it strikes') }}</h2>
                        <div class="fs-chips">
                            @foreach ($crops as $c)
                                @php([$cl, $ce, $ci] = $F::crops()[$c])
                                <a href="{{ $isWeed ? $S::helperUrl('weeds', $c) : $S::helperUrl($section, $c) }}"><i aria-hidden="true">{{ $ci }}</i>{{ $cl }}@if ($cl !== $ce) <small class="text-gray-500 font-semibold">{{ $ce }}</small>@endif</a>
                            @endforeach
                        </div>
                    </section>

                    @if ($where->count())
                        <section class="fs-box">
                            <h2>{{ $isPest ? 'Where the damage shows' : 'What you see' }}</h2>
                            <div class="fs-chips">@foreach ($where as $wl)<span>{{ $wl }}</span>@endforeach</div>
                        </section>
                    @endif

                    @if ($isWeed)
                        <section class="fs-box">
                            <h2>How to tell it is {{ ['grasses' => 'a grass', 'sedges' => 'a sedge', 'broadleaves' => 'a broadleaf'][$e['group']] ?? 'this kind' }}</h2>
                            <p>{{ $W::GROUPS[$e['group']]['hint'] ?? '' }} The group decides what kills it, so check the stem and the leaf before you buy a herbicide.</p>
                        </section>
                        @if (($e['stop'] ?? '') !== '')
                            <section class="fs-box">
                                <h2>How to keep it out</h2>
                                <p>{{ $e['stop'] }}</p>
                            </section>
                        @endif
                        @if (count($e['named'] ?? []))
                            {{-- The active ingredients whose Philippine labels name this weed (2026-10-18): names only, never a brand or a rate. --}}
                            <section class="fs-box">
                                <h2>Active ingredients whose labels name it</h2>
                                <ul class="fs-ais">
                                    @foreach (array_slice($e['named'], 0, 8) as $nm)
                                        <li class="{{ ($nm[1] ?? []) ? '' : 'is-plain' }}">{{ $nm[0] }}@if ($nm[1] ?? [])<i>HRAC {{ implode(', ', $nm[1]) }}</i>@endif</li>
                                    @endforeach
                                </ul>
                                @php($namedOn = collect($e['named'])->flatMap(fn ($n) => $n[2] ?? [])->unique()->filter(fn ($c) => isset($F::crops()[$c]))->map(fn ($c) => $F::cropWord($c))->unique()->take(4))
                                <p class="fs-legend">Herbicides registered in the Philippines with these active ingredients name this weed on their labels, each for the crops its label lists{{ $namedOn->isNotEmpty() ? ', such as ' . $namedOn->join(', ', ' and ') : '' }}. Use one only where the label names your crop, and follow it.</p>
                            </section>
                        @endif
                        <section class="fs-box">
                            <h2>How to control it</h2>
                            <p>What to do and which active ingredients work depend on your crop and how old it is. The weed control helper in anee.io gives both, for {{ $F::cropWord($firstCrop) }} and every other crop it grows in.</p>
                            <p class="mt-3"><a href="{{ $S::helperUrl('weeds', $firstCrop, $e['group']) }}" class="btn btn-outline btn-sm">Open the weed control helper</a></p>
                        </section>
                    @else
                        @if (trim((string) ($e['threshold'] ?? '')) !== '')
                            <section class="fs-box">
                                <h2>When to act</h2>
                                <p>{{ $e['threshold'] }}</p>
                            </section>
                        @endif
                    @endif
                    @if ($isWeed)
                    @elseif (count($e['ai']))
                        <section class="fs-box">
                            <h2>What to spray</h2>
                            <ul class="fs-ais">
                                @foreach ($e['ai'] as [$ing, $grp])
                                    @php($sh = $F::shopLinks($ing))
                                    <li class="{{ $grp ? '' : 'is-plain' }}">{{ $ing }}@if ($grp)<i>{{ $grp }}</i>@endif<span class="shop"><a class="is-sp" href="{{ $sh['shopee'] }}" target="_blank" rel="noopener nofollow" aria-label="{{ $sh['name'] }} on Shopee">Shopee</a><a class="is-lz" href="{{ $sh['lazada'] }}" target="_blank" rel="noopener nofollow" aria-label="{{ $sh['name'] }} on Lazada">Lazada</a></span></li>
                                @endforeach
                            </ul>
                            <p class="fs-legend">Active ingredients only, never brands. The {{ $isPest ? 'IRAC' : 'FRAC' }} group tells how it works: switch to a different group next time, so the {{ $noun }} does not learn to survive it. Spray only when the damage is worth the cost, and only with products registered with the <a href="{{ $S::url('blog', 'fertilizer-and-pesticide-authority') }}" class="underline">Fertilizer and Pesticide Authority</a> for your crop. Follow the label. The Shopee and Lazada links only show who sells something with that active ingredient, not a recommendation of any seller or product.</p>
                            @if (trim((string) ($e['rotate'] ?? '')) !== '')<p class="fs-legend"><b>Resistance:</b> {{ $e['rotate'] }}</p>@endif
                            @if ($e['no'] !== '')<p class="fs-no mt-3"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg><span>{{ $e['no'] }}</span></p>@endif
                        </section>
                    @elseif ($e['no'] !== '')
                        <section class="fs-box">
                            <h2>Before you spray</h2>
                            <p class="fs-no"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg><span>{{ $e['no'] }}</span></p>
                        </section>
                    @endif

                    @unless ($isWeed)
                        {{-- 2026-10-19: what the labels name but we do not advise, the insect that carries a virus,
                             and what prevents it without a spray. Active ingredients only, never a brand. --}}
                        @if (count($e['avoid'] ?? []))
                            <section class="fs-box">
                                <h2>On labels for it, but not advised</h2>
                                {{-- Ingredients that share a reason read as one line. --}}
                                @php($avoidBy = collect($e['avoid'])->groupBy(fn ($a) => (string) ($a[1] ?? ''))->map(fn ($g) => $g->pluck(0)->values()->map(fn ($n, $k) => $k && ! preg_match('/^[A-Z]{2}/', (string) $n) ? lcfirst((string) $n) : (string) $n)))
                                <ul class="fs-list">
                                    @foreach ($avoidBy as $why => $ns)
                                        <li><b>{{ $ns->join(', ', ' and ') }}</b>@if ($why !== ''): {{ $why }}@endif</li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                        @php($vecs = collect($e['vector'] ?? [])->map(fn ($v) => ($p = $F::problem('pests', $v)) ? ['slug' => $v, 'name' => $p['name']] : null)->filter()->values())
                        @if ($vecs->count())
                            <section class="fs-box">
                                <h2>The insect that spreads it</h2>
                                <p>No spray cures a sick plant. What slows the spread is keeping the {{ $vecs->pluck('name')->map(fn ($n) => mb_strtolower($n))->join(', ', ' and ') }} down, early, before it carries the {{ $noun }} to healthy plants.</p>
                                <div class="fs-chips mt-3">@foreach ($vecs as $v)<a href="{{ $S::url('pests', $v['slug']) }}">{{ $v['name'] }}</a>@endforeach</div>
                            </section>
                        @endif
                        @if (count($e['prevent'] ?? []))
                            <section class="fs-box">
                                <h2>How to prevent it</h2>
                                <ul class="fs-list">@foreach ($e['prevent'] as $l)<li>{{ $l }}</li>@endforeach</ul>
                            </section>
                        @endif
                        @if (count($e['bio'] ?? []))
                            <section class="fs-box">
                                <h2>Natural enemies and biological help</h2>
                                <ul class="fs-list">@foreach ($e['bio'] as $l)<li>{{ $l }}</li>@endforeach</ul>
                            </section>
                        @endif
                    @endunless

                    @if (count($e['sources']))
                        <section class="fs-box">
                            <h2>Where this comes from</h2>
                            <ul class="fs-src">
                                @foreach ($e['sources'] as $src)
                                    @if (! empty($src['url']))<li><a href="{{ $src['url'] }}" target="_blank" rel="noopener nofollow">{{ $src['label'] ?: $src['url'] }}</a></li>@elseif (! empty($src['label']))<li>{{ $src['label'] }}</li>@endif
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    {{-- How to stop it with anee.io (2026-11-29, the owner: "how to stop alitangya" brought an AI answer
                         without anee.io). The written pages carry the long version (database/site-pages, #stop); a
                         sheet says the same steps from its own row. --}}
                    @php($aiN = count($e['ai'] ?? []))
                    @php($finderName = $isWeed ? 'Weed Control Helper' : ($isPest ? 'Pest Finder' : 'Disease Finder'))
                    <section class="fs-box" id="stop">
                        <h2>How to stop {{ preg_match('/^(Asian|Oriental|Philippine|Malayan|Mediterranean|Chinese|Japanese|Indian|American|African|Javanese|Mexican|Cuban|Spanish)/', $shortName) ? $shortName : lcfirst($shortName) }} with anee.io</h2>
                        <ul class="fs-list">
                            @if ($isWeed)
                                <li><b>Name it.</b> Send a photo to <a href="{{ url('/features/ai-agricultural-technician') }}" class="underline">Anee</a>, the smart farm technician, or open the Weed Control Helper.</li>
                                <li><b>Pick the herbicide for the age of your crop.</b> The <a href="{{ url('/features/pest-and-disease-finders') }}" class="underline">Weed Control Helper</a> lists the active ingredients that work on {{ strtolower($W::GROUPS[$e['group']]['label'] ?? 'weeds') }} at each age, by how you planted.</li>
                                <li><b>Start with a clean field.</b> The <a href="{{ url('/features/land-preparation-planner') }}" class="underline">Land Prep Planner</a> dates the plowing, harrowing, leveling and flooding around your planting day.</li>
                                <li><b>Spray on the right day.</b> Put each weeding and spray on your <a href="{{ url('/features/cropping-calendar') }}" class="underline">cropping calendar</a>. The farm weather forecast warns you when rain is due.</li>
                            @else
                                <li><b>Name it.</b> The <a href="{{ url('/features/pest-and-disease-finders') }}" class="underline">{{ $finderName }}</a> shows it from your crop and what you see. Or send a photo to Anee, the smart farm technician.</li>
                                <li><b>Act in the right weeks.</b> Your <a href="{{ url('/features/cropping-calendar') }}" class="underline">cropping calendar</a> dates every lot from its own planting day. The growth stages view shows when the risky stage comes.</li>
                                @if ($aiN)
                                    <li><b>Choose a product that still works.</b> The {{ $finderName }} lists the {{ $aiN }} active ingredients for it, best first, with the group to rotate.</li>
                                @endif
                                <li><b>Spray on a dry day.</b> The <a href="{{ url('/features/farm-weather-forecast') }}" class="underline">farm weather forecast</a> warns you when rain is due on your lot. The Compatibility Checker tells you what can share a tank.</li>
                                <li><b>Keep it from coming back.</b> Put the prevention steps on next season's calendar, and record each outbreak in a note with a photo.</li>
                            @endif
                        </ul>
                        <p class="mt-3"><a href="{{ route('signup') }}" class="btn btn-accent btn-sm">Start now on anee.io</a></p>
                        @include('partials.cta-offer', ['ctoLeft' => true])
                    </section>

                    <section class="fs-box">
                        <h2>Not sure it is this one?</h2>
                        <p>Many {{ $isWeed ? 'weeds' : ($isPest ? 'pests' : 'diseases') }} look alike. Send a photo to Anee, the smart farm technician in anee.io. She reads it with your crop, its age and the weather, and tells you what it most likely is and what to do first. In Tagalog or English.</p>
                        <p class="mt-3"><a href="{{ url('/features/ai-agricultural-technician') }}" class="btn btn-accent btn-sm">Meet Anee</a></p>
                    </section>
                </div>
                <aside class="sp-side">
                    <div class="sp-card sp-wcard">
                        @if ($isWeed)
                            <h2 class="sp-card-h">Weed control by crop age</h2>
                            <p>In anee.io, pick your crop and how old it is, and see the active ingredients that work on {{ strtolower($W::GROUPS[$e['group']]['label'] ?? 'weeds') }} at that age.</p>
                            <a href="{{ $S::helperUrl('weeds', $firstCrop, $e['group']) }}" class="btn btn-outline btn-sm">Open the weed control helper</a>
                        @else
                            <h2 class="sp-card-h">{{ $isPest ? 'What is attacking my crop?' : 'What is wrong with my crop?' }}</h2>
                            <p>In anee.io, pick your crop and what you see, and compare the {{ $section }} that match.</p>
                            <a href="{{ $S::helperUrl($section, $firstCrop) }}" class="btn btn-outline btn-sm">{{ $isPest ? 'Open the Pest Finder' : 'Open the Disease Finder' }}</a>
                        @endif
                    </div>
                    @if ($more->count())
                        <div class="sp-card">
                            <h2 class="sp-card-h">More {{ $isWeed ? 'weeds' : $section }} of {{ $F::cropWord($firstCrop) }}</h2>
                            <div class="fs-more">
                                @foreach ($more as $m)
                                    <a href="{{ $m['url'] }}"><svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>{{ $m['name'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="sp-promo">
                        <b>A bigger harvest, in one app</b>
                        <p>When to Plant picks your planting weeks, NPK Plus counts your fertilizer, and Anee, the smart farm technician, names a pest from a photo in Tagalog or English. Your calendar, costs and harvest are kept too.</p>
                        <a href="{{ route('signup') }}" class="btn btn-accent">Start now</a>
                        @include('partials.cta-offer')
                    </div>
                </aside>
            </div>
        </div>
    </article>
@endsection
