@extends('layouts.public')

@include('public.partials.site-css')

{{-- Pricing, since 2026-12-15 (the owner): no free plan and no table of plans. One price, where the plans start, with
     the regular one beside it while this visitor's offer clock runs (App\Support\Offer), and the tools the first plan
     opens. Each plan above it is offered once on the way to paying (partials/plan-wizard). --}}
@php
    $P = \App\Support\Plans::class;
    // This visitor's price (2026-12-16, the owner: "price in header is wrong once the cookie removes the discount"):
    // the offer price while the clock runs or a member keeps it, the regular price after.
    $prFrom = $P::money($P::startsFor());
    $prWas = $P::money($P::startsWas());
    $prOn = \App\Support\Offer::active();
    $prUser = \Illuminate\Support\Facades\Auth::user();
    $prKeeps = $prUser && $P::keepsOffer($prUser, $P::ladder()[0] ?? 'binhi');
@endphp

@section('title', 'anee.io Pricing: Plans Start at PHP ' . number_format(\App\Support\Plans::startsFor()) . ' a Month')
@section('meta_description', \App\Support\Plans::line() . ' The How to Plant Library, the pest, disease, weed and nutrient finders, the Variety Finder and Latest in Agriculture, with your farm calendar and records.')

@section('content')

    {{-- ================= HERO ================= --}}
    <section class="relative isolate overflow-hidden spark-field" style="background-color:#16290d">
        @include('public.partials.hero-photo', ['photo' => 'team-thumbs', 'pos' => '50% 30%'])
        <div class="absolute inset-0 bg-dot-grid opacity-25" aria-hidden="true"></div>
        <div class="relative max-w-3xl mx-auto px-4 sm:px-6 py-16 sm:py-20 text-center animate-fade-up" style="z-index:1">
            <p class="text-sm font-bold uppercase tracking-wider text-accent-400">Simple prices made for farmers</p>
            <h1 class="mt-2 font-heading text-4xl sm:text-5xl font-bold text-white text-balance">Plans start at <span data-pr-from>{{ $prFrom }}</span> a month</h1>
            <p class="mt-4 text-brand-100 text-base sm:text-lg">
                @if ($prOn)
                    <span data-pr-down>Down from <s>{{ $prWas }}</s> for a limited time. </span>Pay by the month and stop any month.
                @else
                    Pay by the month and stop any month.
                @endif
            </p>
            @if ($prOn)
                <div class="mt-5">@include('partials.offer-clock', ['label' => 'This price ends in', 'tone' => 'dark'])</div>
                @unless ($prKeeps)
                    {{-- When the clock reaches zero on this page, the header says the regular price at once, as checkout would. --}}
                    <script>document.addEventListener('anee:offer-over', function () {
                        document.querySelectorAll('[data-pr-from]').forEach(function (e) { e.textContent = @json($prWas); });
                        document.querySelectorAll('[data-pr-down]').forEach(function (e) { e.remove(); });
                    });</script>
                @endunless
            @endif
            <div class="mt-7">
                <a href="{{ route('signup') }}" class="pr-go">
                    Start now
                    <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                </a>
            </div>
            <div class="mt-5">@include('partials.cta-offer', ['ctoTone' => 'dark', 'ctoAlign' => 'center', 'ctoPrice' => false])</div>
        </div>
    </section>

    {{-- ================= THE FIRST PLAN, ITS TOOLS IN A SLIDER ================= --}}
    <section class="py-14 sm:py-16 bg-brand-50/40">
        <div class="max-w-xl mx-auto px-4 sm:px-6">
            <h2 class="font-heading text-3xl font-bold text-ink text-center reveal">What <span data-pr-from>{{ $prFrom }}</span> a month opens for you</h2>
            <p class="mt-3 mb-8 text-center text-gray-600 reveal">The tools that help you plan your cropping season right away, and stop what attacks your crop the day you see it.</p>
            @include('partials.plan-wizard', ['pwStart' => $P::ladder()[0], 'pwMode' => 'teaser'])
            <p class="mt-6 text-center text-sm text-gray-600">Need more? Bigger plans with the planting analyses, maps, satellite and Anee are offered on the way to paying, each one at its own launch price.</p>
        </div>
    </section>

    {{-- ================= FAQ ================= --}}
    <section class="py-16 sm:py-20 bg-white">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <h2 class="font-heading text-3xl font-bold text-ink text-center reveal">Common questions</h2>
            @php
                $prFaq = [
                    ['How much is anee.io?', 'Plans start at ' . $prFrom . ($prOn ? ', down from ' . $prWas . ' for a limited time' : '') . '. Nothing renews by itself, so you can stop any time.'],
                    ['What do I get for ' . $prFrom . '?', 'The How to Plant Library, the Pest Finder, the Disease Finder, the Nutrient Deficiency Finder, the Weed Helper, the Variety Finder and Latest in Agriculture, with your farm calendar, activities, workers, inventory, notes and photos for every season.'],
                    ['Is the launch price mine to keep?', 'Yes. Buy your plan while the clock runs and you keep the launch price on every renewal of that plan.'],
                    ['How do I pay?', 'Scan the QR with any bank or wallet app, or pay by bank transfer, and send the receipt in the app. Your farm opens as soon as the payment is confirmed.'],
                    ['What happens when my plan ends?', 'Your seasons, records and photos are kept, safe and shut, until you renew. Renew any time and pick up where the season left off.'],
                    ['Do my workers need their own plans?', 'No. Workers log in under the farm owner\'s plan, on the plan that has worker logins.'],
                    ['Can I use it on a computer too?', 'Yes. anee.io is a web app, made first for phones in the field, and the same account works in any browser.'],
                    ['Is my farm data private?', 'Yes. Your seasons, notes and money figures are yours alone. Nothing leaves your account unless you share it on purpose.'],
                ];
            @endphp
            <div class="mt-8 space-y-3 pr-faq">
                @foreach ($prFaq as [$q, $a])
                    <details class="group rounded-2xl bg-white ring-1 ring-gray-200 px-5 py-4 reveal">
                        <summary class="cursor-pointer list-none flex items-center justify-between gap-3 font-heading font-bold text-ink">
                            {{ $q }}
                            <svg class="pr-faq-plus w-5 h-5 shrink-0 text-brand-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                        </summary>
                        <p class="pt-3 text-sm text-gray-600 leading-relaxed">{{ $a }}</p>
                    </details>
                @endforeach
            </div>
            <div class="mt-10 text-center reveal">
                <a href="{{ route('signup') }}" class="pr-go">Start your season</a>
                @include('partials.cta-offer')
            </div>
        </div>
    </section>

    {{-- @@context: a bare @context is a Blade directive, and printed PHP into this JSON (site checkers caught it, 2026-12-15). --}}
    <script type="application/ld+json">{!! json_encode([
        '@@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $prFaq),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>

@endsection

@push('head')
<style>
    .pr-go { display: inline-flex; align-items: center; gap: .5rem; padding: .9rem 1.6rem; border-radius: .9rem; background: #f5c518; color: #3b2f00; font-weight: 900; font-size: 1.05rem; text-decoration: none; box-shadow: 0 6px 18px rgba(245, 197, 24, .4); transition: background .2s ease, transform .2s ease; }
    .pr-go:hover { background: #ffd23f; color: #3b2f00; transform: translateY(-1px); }
    .pr-go svg { width: 1.15rem; height: 1.15rem; }
    .pr-faq details[open] .pr-faq-plus { transform: rotate(45deg); }
    .pr-faq-plus { transition: transform .25s ease; }
</style>
@endpush
