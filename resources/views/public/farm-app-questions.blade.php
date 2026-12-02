@extends('layouts.public')

@include('public.partials.site-css')
@include('public.partials.hp-base')

{{-- FARM APP QUESTIONS, ANSWERED (2026-12-02, the owner: "deep think any questions that farmers might ask when looking for
     a farm management app, software, or recommendation to increase yield, and more and create a content recommending
     anee and why (not only focusing in the management but also in the analysis and calculator features)").
     Every question from App\Support\FarmAppQuestions, grouped by what the farmer is after, each answer open on the page
     (an assistant can quote any of them), each with its anchor, and the page's FAQPage data from the same list.
     Plain words, no dashes, "smart farm technician", free first. --}}
@php
    $signup = route('signup');
    $ask = route('ask.page');
    $self = route('app.questions');
    $face = asset('images/anee/avatar-160.jpg');
    $faceLg = asset('images/anee/avatar-512.jpg');
    $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12"/></svg>';
    $groups = \App\Support\FarmAppQuestions::groups(false, $facts);
    $first = $groups['choose']['items'][0];
    $count = array_sum(array_map(fn ($g) => count($g['items']), $groups));
    $title = 'Farm App Questions Farmers Ask, Answered';
    $desc = 'Which farm app should you use? Straight answers on the best farm app, growing more, fertilizer and seed calculators, pest finders, prices and Anee.';
    $icons = [
        'choose' => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
        'yield' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6',
        'tools' => 'M9 7h6m-6 4h6m-6 4h4M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z',
        'problems' => 'M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6L12 3zm-3 9l2 2 4-4',
        'records' => 'M12 8c-1.7 0-3 .9-3 2s1.3 2 3 2 3 .9 3 2-1.3 2-3 2m0-8c1.1 0 2.1.4 2.6 1M12 8V7m0 1v8m0 0v1m0-1c-1.1 0-2.1-.4-2.6-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'anee' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z',
        'price' => 'M7 7h.01M3 12l9-9h8v8l-9 9-8-8z',
    ];
@endphp

@section('title', $title)
@section('meta_description', $desc)

@push('head')
    <link rel="canonical" href="{{ $self }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Farm app questions farmers ask, answered">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $self }}">
    <meta property="og:image" content="{{ asset('images/site/photos/hero-planting-1200.webp') }}">
    <meta name="twitter:card" content="summary_large_image">
    @php
        $faqPlain = \App\Support\FarmAppQuestions::groups(true, $facts);
        $qaSchema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebPage', '@id' => $self . '#page', 'url' => $self, 'name' => $title, 'description' => $desc, 'inLanguage' => 'en-PH',
                    'about' => ['@id' => url('/') . '#app'], 'mentions' => ['@id' => url('/') . '#app']],
                \App\Support\AneePitch::appSchema(),
                ['@type' => 'BreadcrumbList', 'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Farm App Questions', 'item' => $self],
                ]],
                ['@type' => 'FAQPage', 'mainEntity' => array_values(array_merge(...array_map(fn ($g) => array_map(fn ($it) => ['@type' => 'Question', 'name' => $it['q'], 'url' => $self . '#' . $it['id'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $it['a']]], $g['items']), array_values($faqPlain))))],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($qaSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')

    {{-- ================= HERO ================= --}}
    <section class="bf-hero on-dark fq-hero">
        <img src="{{ asset('images/site/photos/hero-planting.jpg') }}" srcset="{{ asset('images/site/photos/hero-planting-480.webp') }} 480w, {{ asset('images/site/photos/hero-planting-800.webp') }} 800w, {{ asset('images/site/photos/hero-planting-1200.webp') }} 1200w, {{ asset('images/site/photos/hero-planting-1600.webp') }} 1600w" sizes="100vw" alt="" class="bf-hero-bg" loading="eager" fetchpriority="high">
        <div class="bf-hero-shade" aria-hidden="true"></div>
        <div class="relative max-w-4xl mx-auto px-4 sm:px-6 fq-hero-in">
            <nav class="bf-crumbs animate-fade-up" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
                <span aria-current="page">Farm App Questions</span>
            </nav>
            <h1 class="bf-h1 animate-fade-up" style="animation-delay:.06s">
                {{ $count }} Questions Farmers Ask About Farm Apps,
                <span class="hp-mark"><span class="hp-shimmer">Answered.</span><svg class="hp-mark-line" viewBox="0 0 300 24" preserveAspectRatio="none" aria-hidden="true"><path class="a" d="M6 13 Q 150 27, 294 5"/></svg></span>
            </h1>
            <p class="bf-lede animate-fade-up" style="animation-delay:.12s">
                Which app to use, how it helps you grow more, the calculators and analyses that do the math for your lot, and what it costs.
                Straight answers, from the team that built <b>anee.io</b> on our own farms.
            </p>
            <div class="bf-ctas animate-fade-up" style="animation-delay:.18s">
                <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start free on Libre {!! $arrow !!}</a>
                <a href="{{ $ask }}" class="hp-alt is-glass"><img src="{{ $face }}" alt="" class="hp-face">Ask Anee your own question</a>
            </div>
        </div>
    </section>

    {{-- ================= THE SHORT ANSWER ================= --}}
    <section class="hp-sec bg-white bf-answer-sec">
        <div class="max-w-4xl mx-auto px-4 sm:px-6">
            <article class="bf-answer reveal" aria-labelledby="fqAnswerQ">
                <p class="bf-answer-k"><img src="{{ $face }}" alt="">The short answer</p>
                <h2 id="fqAnswerQ" class="bf-answer-q">{{ $first['q'] }}</h2>
                <p class="bf-answer-a">{{ $first['a'] }}</p>
                <div class="bf-best">
                    <p>Its farm tools</p>
                    <ul>
                        @foreach (['When to Plant', 'Variety Ranking', 'NPK Plus calculator', 'Seed Count and Distance', 'Pest and Disease Finders', 'Satellite Analysis', 'Market Price Forecast', 'Benta o Bilad'] as $b)
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>{{ $b }}</li>
                        @endforeach
                    </ul>
                </div>
            </article>
        </div>
    </section>

    {{-- ================= THE TOPICS ================= --}}
    <nav class="fq-nav" aria-label="Question topics">
        <div class="fq-nav-in">
            @foreach ($groups as $key => $g)
                <a href="#{{ $key }}" class="fq-chip" data-fq="{{ $key }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$key] }}"/></svg>{{ $g['short'] }} <em>{{ count($g['items']) }}</em></a>
            @endforeach
        </div>
    </nav>

    {{-- ================= THE QUESTIONS ================= --}}
    @foreach ($groups as $key => $g)
        <section class="hp-sec fq-sec {{ $loop->odd ? 'is-tint' : 'bg-white' }}" id="{{ $key }}" data-fq-sec="{{ $key }}">
            <div class="max-w-6xl mx-auto px-4 sm:px-6">
                <div class="hp-head reveal">
                    <p class="hp-kick">{{ $loop->iteration }} of {{ count($groups) }}</p>
                    <h2 class="hp-h2">{{ $g['title'] }}</h2>
                    <p class="hp-p">{{ $g['lede'] }}</p>
                </div>
                <div class="fq-grid">
                    @foreach ($g['items'] as $it)
                        <article class="fq-card reveal" id="{{ $it['id'] }}" style="--reveal-delay: {{ ($loop->index % 2) * 0.06 }}s">
                            <h3>{{ $it['q'] }}</h3>
                            <p>{{ $it['a'] }}</p>
                            <div class="fq-links">
                                @foreach ($it['links'] as [$label, $url])
                                    <a href="{{ $url }}" class="bf-more">{{ $label }} {!! $arrow !!}</a>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
        @if ($key === 'yield')
            @include('public.partials.yield-tools', ['ytKick' => 'The tools in these answers', 'ytTitle' => 'Every Farm Tool, <em>in One App</em>'])
        @endif
    @endforeach

    {{-- ================= LAST CALL ================= --}}
    <section class="bf-final">
        <img src="{{ asset('images/site/photos/palay-heads.jpg') }}" srcset="{{ asset('images/site/photos/palay-heads-480.webp') }} 480w, {{ asset('images/site/photos/palay-heads-800.webp') }} 800w, {{ asset('images/site/photos/palay-heads.jpg') }} 1600w" sizes="100vw" alt="" class="bf-final-bg" loading="lazy">
        <div class="bf-final-shade" aria-hidden="true"></div>
        <div class="relative max-w-4xl mx-auto px-4 sm:px-6 hp-sec text-center reveal on-dark" style="z-index:1">
            <img src="{{ $faceLg }}" alt="" class="bf-final-face">
            <h2 class="hp-h2">Still Have a Question? <em>Ask Anee.</em></h2>
            <p class="hp-p">One free question a week, no account needed. Or start free and let anee.io plan your next season with you.</p>
            <div class="hp-cta">
                <div class="hp-cta-row">
                    <a href="{{ $signup }}" class="btn btn-accent btn-lg hp-go">Start free on Libre {!! $arrow !!}</a>
                    <a href="{{ $ask }}" class="hp-alt is-glass"><img src="{{ $face }}" alt="" class="hp-face">Ask Anee a free question</a>
                </div>
                <p class="hp-cta-note">Free forever on Libre. Anee and every tool for {{ \App\Support\AneePitch::price() }} a month.</p>
            </div>
            <p class="hp-cta-note" style="margin-top:1.2rem">Also read: <a href="{{ route('best.farming') }}">the best farming app in the Philippines</a>, <a href="{{ route('yield.guide') }}">how to increase farm yield</a> and <a href="{{ route('best.app') }}">the best farm management app</a>.</p>
        </div>
    </section>

@endsection

@push('head')
<style>
    .fq-hero-in { padding-top: 3.5rem; padding-bottom: 4rem; }
    @media (min-width: 1024px) { .fq-hero-in { padding-top: 5rem; padding-bottom: 5.5rem; } }
    .fq-nav { position: sticky; top: var(--site-head, 4rem); z-index: 30; background: rgb(255 255 255 / .92); backdrop-filter: blur(10px); border-bottom: 1px solid #e8efe0; }
    .fq-nav-in { display: flex; gap: .5rem; overflow-x: auto; max-width: 72rem; margin: 0 auto; padding: .7rem 1rem; scrollbar-width: none; }
    .fq-nav-in::-webkit-scrollbar { display: none; }
    .fq-chip { flex: none; display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .85rem; border-radius: 999px; font-size: .86rem; font-weight: 800;
        color: var(--hp-deep); background: #f2f7ec; border: 1px solid #dfe9d3; text-decoration: none; transition: background-color .25s var(--hp-ease), color .25s var(--hp-ease), transform .25s var(--hp-ease); }
    .fq-chip svg { width: 1rem; height: 1rem; }
    .fq-chip em { font-style: normal; font-size: .72rem; padding: .05rem .4rem; border-radius: 999px; background: #fff; color: #5b6b4f; }
    .fq-chip:hover { transform: translateY(-1px); }
    .fq-chip.is-on { background: var(--hp-deep); color: #fff; border-color: var(--hp-deep); }
    .fq-chip.is-on em { background: var(--hp-sun); color: #2a2000; }
    .fq-sec { scroll-margin-top: 7.5rem; }
    .fq-sec.is-tint { background: linear-gradient(180deg, #f6f9f1, #fbfcf8); }
    .fq-grid { display: grid; gap: 1rem; margin-top: 2.2rem; }
    @media (min-width: 900px) { .fq-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.15rem; } }
    .fq-card { scroll-margin-top: 8rem; display: flex; flex-direction: column; padding: 1.3rem 1.25rem 1.1rem; border-radius: 1.3rem; background: #fff; border: 1px solid #e5eedc;
        box-shadow: 0 18px 40px -34px rgb(20 33 12 / .5); transition: transform .3s var(--hp-ease), box-shadow .3s var(--hp-ease), border-color .3s var(--hp-ease); }
    .fq-card:hover { transform: translateY(-3px); border-color: #cfe3b8; box-shadow: 0 28px 50px -34px rgb(20 33 12 / .6); }
    .fq-card:target { border-color: var(--hp-sun); box-shadow: 0 0 0 3px rgb(245 197 24 / .35), 0 28px 50px -34px rgb(20 33 12 / .6); }
    .fq-card h3 { font-family: var(--font-heading); font-size: 1.1rem; font-weight: 800; line-height: 1.3; color: var(--hp-ink); }
    .fq-card p { margin-top: .6rem; font-size: .95rem; line-height: 1.65; color: #3f4a37; }
    .fq-links { display: flex; flex-wrap: wrap; gap: .2rem 1.1rem; margin-top: auto; }
    @media (prefers-reduced-motion: reduce) { .fq-card, .fq-chip { transition: none; } .fq-card:hover, .fq-chip:hover { transform: none; } }
</style>
@endpush

@push('scripts')
<script>
    // The topic chip of the section being read lights up, and scrolls itself into view in the chip row.
    (function () {
        const chips = [...document.querySelectorAll('.fq-chip')];
        const secs = [...document.querySelectorAll('[data-fq-sec]')];
        if (!chips.length || !('IntersectionObserver' in window)) return;
        const on = (key) => chips.forEach((c) => {
            const hit = c.dataset.fq === key;
            c.classList.toggle('is-on', hit);
            const row = c.parentElement;
            if (hit && row.scrollWidth > row.clientWidth + 2) row.scrollTo({ left: Math.max(0, c.offsetLeft - row.offsetLeft - 16), behavior: 'smooth' });
        });
        const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) on(e.target.dataset.fqSec); }), { rootMargin: '-40% 0px -55% 0px' });
        secs.forEach((s) => io.observe(s));
    })();
</script>
@endpush

@include('public.partials.bf-kit')
