@extends('layouts.public')

{{-- One guide, blog post or feature page (App\Support\SitePages). --}}
@include('public.partials.site-css')
@include('public.site.css')

@php
    $S = \App\Support\SitePages::class;
    $hero = is_array($page->heroImage) ? $page->heroImage : [];
    // A photo reused from another page keeps its credit here too (its licence asks for one).
    $hero['credit'] = \App\Support\PictureRights::credit($hero['src'] ?? null, $hero['credit'] ?? null);
    $heroSrc = $S::img($hero['src'] ?? null);
    // A phone sized copy (-800.webp) beside a site photo, for srcset.
    $heroSet = null;
    if (! empty($hero['src']) && ! preg_match('#^https?://#i', $hero['src'])) {
        $heroPath = public_path(ltrim($hero['src'], '/'));
        $heroMid = preg_replace('#\.(jpe?g|png|webp)$#i', '-800.webp', $heroPath);
        if ($heroMid !== $heroPath && is_file($heroMid) && ($heroW = (@getimagesize($heroPath)[0] ?? 0)) > 800) {
            $heroSet = $S::img(preg_replace('#\.(jpe?g|png|webp)$#i', '-800.webp', $hero['src'])) . ' 800w, ' . $heroSrc . ' ' . $heroW . 'w';
        }
    }
    $seoTitle = trim((string) ($page->metaTitle ?: $page->title));
    $updated = $page->updated_at ?? now();
    $sectionUrl = $page->section === 'features' ? route('features') : $S::url($page->section);
    // A variety, rice or any other crop, sits under Crop varieties and its
    // crop's finder (2026-10-14); every other page under its section.
    $trail = \App\Support\CropVarieties::trail($page->section, $page->slug) ?? [[$meta['crumb'], $sectionUrl]];
    // No agency or institute shown as our source (the owner, 2026-10-17): a page
    // edited in the mother app or written by Anee reads the same as the shipped
    // files. The news roundups report the news as it is, and The Stash shows
    // the partners' own publications as theirs.
    if (($page->kind ?? null) !== 'roundup' && ! ($page->section === 'features' && $page->slug === 'the-stash')) {
        $blocks = \App\Support\GovSource::pageBlocks((array) $blocks);
    }
    // The members' gate (2026-10-14): a guest reads the opening of a field
    // guide; the rest is in the page for search engines, blurred for them.
    // A news roundup meets the gate as 'roundups' (2026-12-15, the owner: the roundups are for members).
    $gateSection = \App\Support\ContentGate::gateSection($page);
    $gateSplit = (! ($preview ?? false) && \App\Support\ContentGate::applies($gateSection)) ? \App\Support\ContentGate::split($blocks) : null;
    // A variety's "Planting ...?" box stands where a guest can read it (PageExtras::lift).
    $gateSplit = $gateSplit !== null ? \App\Support\PageExtras::lift($gateSplit) : null;
    // A member reads it all; a thin marker shows where a guest would stop.
    $memberSplit = ($gateSplit === null && ! ($preview ?? false) && \App\Support\ContentGate::opensFor($gateSection)) ? \App\Support\ContentGate::split($blocks) : null;
    // A free member on a pest, disease, weed or deficiency guide (2026-11-19): it reads in full but its solution part,
    // which is blurred under the module's card (partials/content-solution).
    $solutionRuns = ($gateSplit === null && ! ($preview ?? false) && \App\Support\ContentGate::solutionLocked($page->section)) ? \App\Support\ContentGate::solutionRuns($blocks) : null;
    if ($solutionRuns !== null) {
        $memberSplit = null;
    }
    $solutionOpen = $solutionRuns !== null ? \App\Support\ContentGate::openOf($solutionRuns) : null;
    // Behind the wall, a visitor's copy of the structured data carries only the open part: the answers and steps it
    // would otherwise spell out go to proven crawlers alone, with the page (App\Support\Crawler, 2026-11-16).
    $schemaOpen = $gateSplit !== null && ! \App\Support\Crawler::trusted();
    $isFeature = $page->section === 'features';
    $isQuestion = $page->section === 'questions';
    $feat = $isFeature ? $S::feature($page) : null;
    // A weed of the catalogue: its facts (App\Support\FieldCatalogue).
    $weed = $page->section === 'weeds' ? \App\Support\WeedCatalogue::get($page->slug) : null;
    // A pest or a disease of the catalogue (App\Support\ProblemCatalogue).
    $prob = in_array($page->section, ['pests', 'diseases'], true) ? \App\Support\ProblemCatalogue::get($page->section, $page->slug) : null;
    // A tall picture on a feature page is a phone screen: it stands in a
    // phone beside the words instead of being cropped into a banner.
    $portrait = false;
    if ($isFeature && $heroSrc && ! preg_match('#^https?://#i', (string) ($hero['src'] ?? ''))) {
        $size = @getimagesize(public_path(ltrim((string) $hero['src'], '/')));
        $portrait = $size && $size[1] > $size[0] * 1.15;
    }
    // A feature page whose tool has a film plays it in the phone instead of
    // a still (2026-10-06): the same phone recording the How It Works
    // modal and the homepage play.
    $film = null;
    if ($isFeature) {
        $filmKey = array_search($page->slug, \App\Support\HowItWorks::PAGES, true);
        // The one feature page no single tool owns: the reports, shown by the profit report's film.
        $filmKey = $filmKey !== false ? $filmKey : (['farm-reports' => 'profit'][$page->slug] ?? false);
        $film = $filmKey !== false ? \App\Support\HowItWorks::video($filmKey) : null;
        if ($film) {
            $portrait = true;
        }
    }
    // A Tagalog page speaks Tagalog around its content too: the reading time,
    // the date, the contents, the credits and the "read next" headings.
    $tl = $page->lang === 'tl';
    // The same guide in the other language (SitePages::TWINS, 2026-11-23): a switch above the title, hreflang in the head.
    $twin = $page->exists ? $S::twin($page) : null;
    $months =['Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo', 'Agosto', 'Setyembre', 'Oktubre', 'Nobyembre', 'Disyembre'];
    $day = $updated->copy()->timezone('Asia/Manila');
    $updatedText = $tl ? 'Binago noong ' . $months[$day->month - 1] . ' ' . $day->day . ', ' . $day->year : 'Updated ' . $day->format('F j, Y');
    // A Tagalog reader's next reads: the other Tagalog pages of the section
    // first (SitePages::related() goes by category alone, and gave a Tagalog
    // guide four English ones).
    if ($tl && $page->exists) {
        $pool = $S::inSection($page->section)->where('id', '!=', $page->id);
        $related = $pool->where('lang', 'tl')->concat($related)->unique('id')->take(4)->values();
    }
    // A news roundup is dated by when it went out, not when it was last touched.
    $isNews = ($page->kind ?? null) === 'roundup';
    // A variety page that shows a yield carries the note on where its t/ha
    // come from (partials/yield-note, 2026-10-15).
    $yieldNote = false;
    // A rice variety's facts in one line under its heading (2026-12-29): the name on the seed bag, days, yield.
    $factLine = null;
    if ($page->section === 'rice-varieties') {
        $yv = collect(\App\Support\RiceVarieties::all())->firstWhere('slug', $page->slug);
        $yieldNote = $yv && (($yv['yieldAvg'] ?? null) !== null || ($yv['yieldMax'] ?? null) !== null);
        $factBits = array_filter([
            is_numeric($yv['maturity'] ?? null) ? 'maturity ' . round((float) $yv['maturity']) . ' days after sowing' : null,
            is_numeric($yv['yieldAvg'] ?? null) ? 'average yield ' . round((float) $yv['yieldAvg'], 1) . ' t/ha' : null,
        ]);
        if ($factBits) {
            $sold = array_map(fn ($t) => preg_replace('/(?<=[A-Za-z0-9])-(?=[A-Za-z0-9])/', ' ', (string) $t), array_slice((array) ($yv['tradeNames'] ?? []), 0, 3));
            $factLine = [$yv['name'] . ($sold ? ', sold as ' . collect($sold)->join(', ', ' or ') : ''), implode(', ', $factBits)];
        }
    } elseif ($page->section === 'crop-varieties') {
        $yv = collect(\App\Support\CropVarieties::all())->firstWhere('slug', $page->slug);
        $yieldNote = $yv && (isset($yv['yield']['value']) || ! empty($yv['research']['facts']['yield']));
    }
@endphp

@section('title_full', $seoTitle . ' | anee.io')
@section('meta_description', $page->metaDescription ?: \Illuminate\Support\Str::limit($S::plain($page->excerpt), 155))

@push('head')
    <link rel="canonical" href="{{ $canonical }}">
    @if ($twin)
        <link rel="alternate" hreflang="{{ $tl ? 'tl-PH' : 'en-PH' }}" href="{{ $canonical }}">
        <link rel="alternate" hreflang="{{ $twin['lang'] === 'tl' ? 'tl-PH' : 'en-PH' }}" href="{{ $twin['url'] }}">
    @endif
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $page->metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:site_name" content="anee.io">
    <meta property="og:locale" content="{{ $page->lang === 'tl' ? 'tl_PH' : 'en_PH' }}">
    @if ($heroSrc)<meta property="og:image" content="{{ $heroSrc }}">@endif
    @if ($heroSrc && trim((string) ($hero['alt'] ?? '')) !== '')<meta property="og:image:alt" content="{{ $hero['alt'] }}">@endif
    @if ($isFeature)
        <meta property="og:type" content="website">
    @else
        <meta property="article:published_time" content="{{ ($page->publishedAt ?? $updated)->toAtomString() }}">
        <meta property="article:modified_time" content="{{ $updated->toAtomString() }}">
        <meta property="article:section" content="{{ $page->category ?: $meta['label'] }}">
        @foreach (array_slice(array_values(array_unique(array_filter(array_merge([(string) $page->focusKeyword], (array) ($page->keywords ?? []))))), 0, 8) as $tag)
            <meta property="article:tag" content="{{ $tag }}">
        @endforeach
    @endif
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $page->metaDescription }}">
    @if ($heroSrc)<meta name="twitter:image" content="{{ $heroSrc }}">@endif
    {{-- One graph, every node tied to the others (App\Support\PageSchema). --}}
    <script type="application/ld+json">{!! json_encode(\App\Support\PageSchema::graph($page, $schemaOpen ? $gateSplit['open'] : ($solutionOpen ?? $blocks), $meta, $canonical, $schemaOpen ? $S::faq($gateSplit['open']) : ($solutionOpen !== null ? $S::faq($solutionOpen) : $faq)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    <article>
        <header class="sp-hero {{ $isFeature ? 'is-feature' : '' }}" @if ($feat) style="--h: {{ $feat['hue'] }}" @endif>
            <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-8 sm:pt-10 pb-8">
                <nav class="sp-crumbs" aria-label="Breadcrumb">
                    <a href="{{ url('/') }}">Home</a>
                    <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    @foreach ($trail as $i => [$crumbName, $crumbUrl])
                        @if ($i)<svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>@endif
                        <a href="{{ $crumbUrl }}">{{ $crumbName }}</a>
                    @endforeach
                    <span class="sp-here">
                        <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        <span class="truncate max-w-[14rem] sm:max-w-none" aria-current="page">{{ $S::shortTitle($page) }}</span>
                    </span>
                </nav>
                <div class="{{ $portrait ? 'sp-fhero' : '' }}">
                {{-- The title and its intro use the page's full width: there is no sidebar beside them. --}}
                <div class="mt-5">
                    @if ($feat)
                        <div class="sp-fbadge">
                            <span class="sp-fico"><svg fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $feat['icon'] }}"/></svg></span>
                            <span>{{ $feat['name'] }}</span>
                        </div>
                    @elseif ($prob)
                        <a href="{{ $S::url($page->section) }}?group={{ $prob['group'] }}#catalogue" class="sp-chip">{{ $page->category }}</a>
                        {{-- Not sure this is the one? The finder in anee.io (SitePages::helperUrl). --}}
                        <a href="{{ $S::helperUrl($page->section, $prob['crops'][0] ?? null) }}" class="sp-finder-link">{{ $page->section === 'pests' ? 'Not sure it is this pest? Use the Pest Finder in anee.io' : 'Not sure it is this disease? Use the Disease Finder in anee.io' }} ›</a>
                    @elseif ($weed)
                        {{-- A weed's group opens the catalogue on that group. --}}
                        <a href="{{ $S::url('weeds') }}?group={{ $weed['group'] }}#catalogue" class="sp-chip">{{ $page->category }}</a>
                    @elseif ($page->category)
                        <span class="sp-chip">{{ $page->category }}</span>
                    @endif
                    @if ($twin)
                        {{-- The other language's copy of this guide (SitePages::TWINS). --}}
                        <a href="{{ $twin['url'] }}" class="sp-lang" hreflang="{{ $twin['lang'] === 'tl' ? 'tl' : 'en' }}" lang="{{ $twin['lang'] === 'tl' ? 'fil' : 'en' }}">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9s1.3-6.4 3.8-9z"/></svg>
                            <span>{{ $twin['lang'] === 'tl' ? 'Basahin sa Filipino' : 'Read in English' }}</span>
                        </a>
                    @endif
                    <h1 class="sp-h1 mt-3">{{ $page->title }}</h1>
                    @if ($factLine)<p class="sp-lead mt-4"><b>{{ $factLine[0] }}:</b> {{ $factLine[1] }}.</p>@endif
                    @if ($page->excerpt)<p class="sp-lead mt-4">{!! $S::inline($page->excerpt) !!}</p>@endif
                    @if ($isFeature)
                        <div class="mt-6 flex flex-wrap items-center gap-3">
                            <a href="{{ route('signup') }}" class="btn btn-accent btn-lg">Start now</a>
                            <a href="{{ route('pricing') }}" class="btn btn-outline btn-lg">See pricing</a>
                        </div>
                        <div class="mt-4">@include('partials.cta-offer', ['ctoLeft' => true])</div>
                    @else
                    <div class="sp-meta mt-4">
                        @if ($weed && $weed['sci'] !== $weed['name'])<span class="italic">{{ $weed['sci'] }}</span>@endif
                        @if ($prob)<span class="italic">{{ $prob['sci'] }}</span>@endif
                        <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>{{ $tl ? 'Babasahin sa ' . $minutes . ' minuto' : $minutes . ' min read' }}</span>
                        @if ($isNews && $page->publishedAt)
                            <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/></svg><time datetime="{{ $page->publishedAt->toAtomString() }}">Published {{ $page->publishedAt->copy()->timezone('Asia/Manila')->format('F j, Y') }}</time></span>
                        @else
                            <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/></svg>{{ $updatedText }}</span>
                        @endif
                        <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $isQuestion
                            ? ($tl ? 'Sinagot ni Anee, ang smart farm technician ng anee.io' : 'Answered by Anee, the anee.io smart farm technician')
                            : ($tl ? 'Mula sa agriculture team ng anee.io' : 'By the anee.io agriculture team') }}</span>
                        @if ($gateSplit !== null)
                            <a href="#spGateCard" class="sp-meta-gate"><svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg>{{ \App\Support\ContentGate::unconfirmed()
                                ? ($tl ? 'Kumpirmahin ang email mo para mabasa lahat' : 'Confirm your email to read it all')
                                : ($tl ? 'Basahin lahat sa ' . \App\Support\Plans::money(\App\Support\Plans::priceFor(\App\Support\ContentGate::needsTier($gateSection))) : 'Read it all for ' . \App\Support\Plans::money(\App\Support\Plans::priceFor(\App\Support\ContentGate::needsTier($gateSection)))) }}</a>
                        @elseif ($solutionRuns !== null)
                            <a href="#spGateCard" class="sp-meta-gate"><svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg>{{ $tl
                                ? 'Kasama sa plan mo ang solusyon'
                                : ($page->section === 'nutrient-deficiencies' ? 'What to apply comes with your plan' : 'What to spray comes with your plan') }}</a>
                        @elseif ($memberSplit !== null)
                            <span class="sp-meta-gate is-open"><svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 017.5-2"/></svg>{{ $tl ? 'Gabay ng miyembro, bukas sa iyo' : 'Members\' guide, open for you' }}</span>
                        @endif
                    </div>
                    @endif
                </div>
                @if ($film)
                    <figure class="sp-phone is-film">
                        {{-- The film's file comes after the page has loaded (data-src): its
                             megabyte no longer counts against the page's own load. --}}
                        <video data-src="{{ $film[0] }}" @if ($film[1]) poster="{{ $film[1] }}" @endif muted playsinline loop preload="none"
                               aria-label="{{ $feat['name'] ?? $page->title }} in the anee.io app, recorded on a phone" data-sp-film>
                            {{-- Shown only where a video cannot play; it also gives the page a picture of its own. --}}
                            @if ($film[1])<img src="{{ $film[1] }}" alt="{{ $feat['name'] ?? $page->title }} in the anee.io smart farm app, on a phone" loading="lazy">@endif
                        </video>
                        <figcaption class="sp-phone-tag"><i></i>Recorded in the real app</figcaption>
                    </figure>
                @elseif ($heroSrc && $portrait)
                    <figure class="sp-phone">
                        <img src="{{ $heroSrc }}" alt="{{ $hero['alt'] ?? $page->title }}" width="{{ $size[0] }}" height="{{ $size[1] }}" fetchpriority="high">
                    </figure>
                @elseif ($heroSrc)
                    <figure class="sp-figure mt-7 {{ $isFeature ? 'is-product' : '' }}">
                        {{-- A news roundup's picture is the original report's: shown from there, credited and linked to it. --}}
                        <img src="{{ $heroSrc }}" @if ($heroSet) srcset="{{ $heroSet }}" sizes="(min-width: 1152px) 1088px, calc(100vw - 2rem)" @endif alt="{{ $hero['alt'] ?? $page->title }}" width="1600" height="{{ $isFeature ? 850 : 800 }}" fetchpriority="high" referrerpolicy="no-referrer" data-news-pic>
                        @if (trim((string) ($hero['credit'] ?? '')) !== '')<figcaption>{{ $tl ? 'Larawan:' : 'Photo:' }} {!! $S::inline($hero['credit']) !!}</figcaption>@endif
                    </figure>
                @endif
                </div>
            </div>
        </header>
        {{-- The title and the answer are whole here: show them now, the rest streams in below (partials.boot-veil). --}}
        <script>window.__bootEarly && window.__bootEarly();</script>

        {{-- A phone reaches the words sooner: less air between the picture and the contents. --}}
        <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-7 pb-10 sm:py-14">
            @if (count($toc) > 1)
                {{-- A phone's table of contents: under the title, folded. --}}
                <div class="sp-mtoc" x-data="{ o: false }" :class="o && 'is-open'">
                    <button type="button" class="sp-mtoc-h" @click="o = !o" :aria-expanded="o">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h10M4 18h13"/></svg>
                        <span>{{ $tl ? 'Nilalaman' : 'On this page' }}</span>
                        <small>{{ count($toc) }} {{ $tl ? 'bahagi' : 'sections' }}</small>
                        <i aria-hidden="true"></i>
                    </button>
                    <div class="sp-mtoc-fold"><nav>
                        @foreach ($toc as $t)<a href="#{{ $t['id'] }}" @click="o = false">{{ $t['text'] }}</a>@endforeach
                    </nav></div>
                </div>
            @endif
            <div class="sp-wrap">
                <div class="sp-body{{ $isNews ? ' is-news' : '' }}" id="spBody">
                    {{-- The permanent price pages stay current by themselves; a dated post points up to them (App\Support\PriceHomes). --}}
                    @if ($priceTopic = \App\Support\PriceHomes::topicOf($page))
                        @include('public.site.partials.price-home', ['topic' => $priceTopic])
                    @elseif ($isNews)
                        <p class="sp-price-up">Looking for today's price? See <a href="{{ \App\Support\SitePages::url('blog', 'palay-price-philippines') }}">palay price today</a> and <a href="{{ \App\Support\SitePages::url('blog', 'fertilizer-price-philippines') }}">fertilizer price in the Philippines</a>.</p>
                    @endif
                    @if ($yieldNote)
                        <div class="sp-yield-note">@include('partials.yield-note', ['compact' => true, 'flush' => true])</div>
                    @endif
                    @if ($gateSplit !== null)
                        @include('public.site.blocks', ['blocks' => $gateSplit['open']])
                        @include('public.site.partials.content-gate', ['gated' => $gateSplit['gated'], 'gateSection' => $gateSection])
                        {{-- A rice variety's closing "Planting ...?" box, below the gate where a guest can read it (PageExtras::lift). --}}
                        @if ($gateSplit['after'])
                            @include('public.site.blocks', ['blocks' => $gateSplit['after']])
                        @endif
                    @elseif ($solutionRuns !== null)
                        @php $solFirst = true; @endphp
                        @foreach ($solutionRuns as $run)
                            @if ($run['locked'])
                                @include('public.site.partials.content-solution', ['locked' => $run['blocks'], 'first' => $solFirst])
                                @php $solFirst = false; @endphp
                            @else
                                @include('public.site.blocks', ['blocks' => $run['blocks']])
                            @endif
                        @endforeach
                    @elseif ($memberSplit !== null)
                        @include('public.site.blocks', ['blocks' => $memberSplit['open']])
                        @include('public.site.partials.content-gate-member')
                        @include('public.site.blocks', ['blocks' => $memberSplit['gated']])
                    @else
                        @include('public.site.blocks', ['blocks' => $blocks])
                    @endif
                </div>
                <aside class="sp-side {{ $isQuestion ? 'is-question' : '' }}">
                    @if ($isQuestion)
                        {{-- The door this page came through was Try and Ask Anee, closed since 2026-12-15 (App\Support\AskAneeDoor):
                             the box now asks the next farmer in, to ask Anee inside anee.io. --}}
                        <div class="sp-ask">
                            <img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="Anee" width="160" height="160">
                            <b>{{ $tl ? 'May sarili kang tanong sa pagsasaka?' : 'Have your own farming question?' }}</b>
                            <p>{{ $tl ? 'Itanong kay Anee sa loob ng anee.io. Binabasa niya muna ang iyong lote bago sumagot.' : 'Ask Anee inside anee.io. She reads your lot before she answers.' }}</p>
                            <a href="{{ route('signup') }}" class="btn btn-accent">{{ $tl ? 'Magsimula na' : 'Start now' }}</a>
                            @include('partials.cta-offer', ['ctoAlign' => 'center'])
                        </div>
                    @endif
                    @if (count($toc) > 1)
                        <div class="sp-card sp-toc-card">
                            <h2 class="sp-card-h">{{ $tl ? 'Nilalaman' : 'On this page' }}</h2>
                            <nav class="sp-toc" id="spToc">
                                @foreach ($toc as $t)<a href="#{{ $t['id'] }}" data-to="{{ $t['id'] }}">{{ $t['text'] }}</a>@endforeach
                            </nav>
                        </div>
                    @endif
                    @if ($prob)
                        {{-- The finder in anee.io, opened on this one's first crop. --}}
                        <div class="sp-card sp-wcard">
                            <h2 class="sp-card-h">{{ $page->section === 'pests' ? 'What is attacking my crop?' : 'What is wrong with my crop?' }}</h2>
                            <p>Not sure this is it? In anee.io, pick your crop and what you see, and compare the {{ $page->section }} that match.</p>
                            <a href="{{ $S::helperUrl($page->section, $prob['crops'][0] ?? 'rice') }}" class="btn btn-outline btn-sm">{{ $page->section === 'pests' ? 'Open the Pest Finder' : 'Open the Disease Finder' }}</a>
                        </div>
                    @endif
                    @if ($weed)
                        {{-- The helper in anee.io, opened on this weed's first crop and its group. --}}
                        <div class="sp-card sp-wcard">
                            <h2 class="sp-card-h">Weed control by crop age</h2>
                            <p>In anee.io, pick your crop and how old it is, and see the active ingredients that work on {{ strtolower(\App\Support\WeedControl::GROUPS[$weed['group']]['label']) }} at that age.</p>
                            <a href="{{ $S::helperUrl('weeds', $weed['crops'][0] ?? 'rice', $weed['group']) }}" class="btn btn-outline btn-sm">Open the weed control helper</a>
                        </div>
                    @endif
                    <div class="sp-promo">
                        <b>{{ $page->lang === 'tl' ? 'Mas malaking ani, sa isang app' : 'A bigger harvest, in one app' }}</b>
                        <p>{{ $page->lang === 'tl'
                            ? 'Pinipili ng When to Plant ang tamang linggo ng pagtatanim, binibilang ng NPK Plus ang abono, at si Anee, ang smart farm technician, ang nagsasabi kung anong peste mula sa litrato. Nakatala rin ang kalendaryo, gastos at ani.'
                            : 'When to Plant picks your planting weeks, NPK Plus counts your fertilizer, and Anee, the smart farm technician, names a pest from a photo in Tagalog or English. Your calendar, costs and harvest are kept too.' }}</p>
                        <a href="{{ route('signup') }}" class="btn btn-accent">{{ $page->lang === 'tl' ? 'Magsimula na' : 'Start now' }}</a>
                        @include('partials.cta-offer')
                    </div>
                    @if ($related->count())
                        <div class="sp-card sp-keep">
                            <h2 class="sp-card-h">{{ $tl ? 'Basahin din' : 'Keep reading' }}</h2>
                            <div class="sp-rel">
                                @foreach ($related as $r)<a href="{{ $S::pageUrl($r) }}">{{ $r->title }}</a>@endforeach
                            </div>
                        </div>
                    @endif
                </aside>
            </div>
        </div>
    </article>

    @if ($isFeature)
    {{-- The rest of the product, one card each: the same part of the farm
         first. A phone shows the first eight, then a button to all of them
         (forty cards was five screens of scrolling after the guide). --}}
    @php
        $others = \App\Support\SitePages::inSection('features');
        $others = $others->where('category', $page->category)->concat($others->where('category', '!=', $page->category))->values();
    @endphp
    <section class="bg-[#f9fbf6] border-t border-[#e4efd4]">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
                <h2 class="font-heading text-2xl font-bold text-ink">More of what anee.io does</h2>
                <a href="{{ route('features') }}" class="inline-block py-2 text-sm font-extrabold text-brand-700 hover:text-brand-800">See all features ›</a>
            </div>
            <div class="sp-feats">
                @include('public.site.feature-grid', ['pages' => $others, 'except' => $page->slug])
            </div>
            <div class="sp-feats-all">
                <a href="{{ route('features') }}" class="btn btn-outline">See all {{ $others->count() }} features</a>
            </div>
        </div>
    </section>
    @else
    {{-- Every section, a door away: guides feed each other. --}}
    <section class="bg-[#f9fbf6] border-t border-[#e4efd4]">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-12">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
                <h2 class="font-heading text-2xl font-bold text-ink">{{ $isQuestion
                    ? ($tl ? 'Iba pang tanong ng mga magsasaka' : 'More questions farmers asked')
                    : ($tl ? 'Iba pang gabay para sa iyong bukid' : 'More guides for your farm') }}</h2>
                @unless ($isQuestion)
                <div class="sp-tabs">
                    <a href="{{ $S::url('questions') }}" class="{{ $isQuestion ? 'is-on' : '' }}">Farmers' questions</a>
                    <a href="{{ $S::url('crops') }}" class="{{ $page->section === 'crops' ? 'is-on' : '' }}">Crop guides</a>
                    <a href="{{ $S::url('how-to-plant') }}" class="{{ $page->section === 'how-to-plant' ? 'is-on' : '' }}">How to plant</a>
                    <a href="{{ $S::url('crop-varieties') }}" class="{{ in_array($page->section, ['crop-varieties', 'rice-varieties'], true) ? 'is-on' : '' }}">Crop varieties</a>
                    <a href="{{ $S::url('land-preparation') }}" class="{{ $page->section === 'land-preparation' ? 'is-on' : '' }}">Land preparation</a>
                    <a href="{{ $S::url('pests') }}" class="{{ $page->section === 'pests' ? 'is-on' : '' }}">Crop pests</a>
                    <a href="{{ $S::url('diseases') }}" class="{{ $page->section === 'diseases' ? 'is-on' : '' }}">Crop diseases</a>
                    <a href="{{ $S::url('weeds') }}" class="{{ $page->section === 'weeds' ? 'is-on' : '' }}">Weeds and grasses</a>
                    <a href="{{ $S::url('nutrient-deficiencies') }}" class="{{ $page->section === 'nutrient-deficiencies' ? 'is-on' : '' }}">Nutrient deficiencies</a>
                    <a href="{{ $S::url('blog') }}" class="{{ $page->section === 'blog' ? 'is-on' : '' }}">Latest in Agriculture</a>
                    <a href="{{ route('features') }}" class="{{ $page->section === 'features' ? 'is-on' : '' }}">Features</a>
                </div>
                @endunless
            </div>
            <div class="sp-grid is-list">
                @foreach ($related as $r)
                    @include('public.site.tile', ['p' => $r, 'hideCat' => $page->section === 'land-preparation'])
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- A box as a guest leaves, on the rice varieties and the most read guides (2026-12-22, the owner). --}}
    @if (! $preview && auth()->guest())
        @include('public.site.partials.exit-offer', ['xoVariety' => $page->section === 'rice-varieties' ? ($yv['name'] ?? $S::shortTitle($page)) : null])
    @endif
@endsection

@push('scripts')
<script>
    /* The feature's film plays only while it is on screen (it saves a
       farmer's data), and never for a visitor who asked for less motion. */
    (() => {
        const v = document.querySelector('[data-sp-film]');
        if (!v) return;
        const arm = () => { if (!v.src && v.dataset.src) { v.src = v.dataset.src; v.preload = 'metadata'; } };
        /* Less motion: the film waits on its poster, with the player's own
           buttons so the visitor can still choose to watch it. */
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { arm(); v.controls = true; return; }
        let seen = false;
        const play = () => { if (!seen || !v.src) return; const p = v.play(); if (p && p.catch) p.catch(() => {}); };
        /* The file is asked for once the page itself has finished loading. */
        const ready = () => { arm(); play(); };
        if (document.readyState === 'complete') setTimeout(ready, 300); else addEventListener('load', () => setTimeout(ready, 300), { once: true });
        if (!('IntersectionObserver' in window)) { seen = true; return; }
        new IntersectionObserver((es) => es.forEach((e) => {
            seen = e.isIntersecting;
            if (seen) play(); else v.pause();
        }), { threshold: 0.25 }).observe(v);
    })();
</script>
@endpush
@push('scripts')
<script>
(() => {
    /* The table of contents follows the reader: the section on screen is lit. */
    const toc = document.getElementById('spToc');
    if (!toc || !('IntersectionObserver' in window)) return;
    const links = [...toc.querySelectorAll('a[data-to]')];
    const heads = links.map((a) => document.getElementById(a.dataset.to)).filter(Boolean);
    const light = (id) => links.forEach((a) => a.classList.toggle('is-on', a.dataset.to === id));
    const seen = new Map();
    const io = new IntersectionObserver((entries) => {
        entries.forEach((e) => seen.set(e.target.id, e.isIntersecting));
        const first = heads.find((h) => seen.get(h.id));
        if (first) light(first.id);
    }, { rootMargin: '-90px 0px -65% 0px' });
    heads.forEach((h) => io.observe(h));
})();
</script>
@if ($preview)
<script>
    /* The builder redraws this preview on every change; it keeps the reader's place. */
    (() => {
        try {
            const y = parseInt(new URLSearchParams(location.search).get('y') || window.name.replace('y:', '') || '0', 10);
            if (y > 0) window.scrollTo(0, y);
            addEventListener('scroll', () => { window.name = 'y:' + Math.round(scrollY); }, { passive: true });
        } catch (_) {}
    })();
</script>
@endif
@endpush
