{{-- The price, said once (2026-12-15, the owner: no free plan, monthly only, and no plan table on a public page).
     One line from App\Support\Plans::line(), the offer's clock beside it, what every plan has, and what else is part
     of anee.io. No plan is named and no per plan price shows; the plans themselves are on the pricing page.
     @include('public.partials.price-line', ['kick' => ..., 'h2' => ..., 'bg' => 'bg-white', 'id' => 'price']) --}}
@php
    $plArrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12"/></svg>';
    $plTick = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
    $plEvery = [
        'The farm calendar and cropping schedules, every activity on its day',
        'The How to Plant Library and the Variety Finder',
        'The Pest Finder, Disease Finder, Nutrient Deficiency Finder and Weed Helper',
        'Notes, photos, voice notes, tags and documents',
        'Workers and pay, inventory and expenses',
        'Observations, harvest records and Realign by Anee',
        'Latest in Agriculture, and offline mode for the far lot',
    ];
@endphp
<section class="hp-sec {{ $bg ?? 'bg-white' }}" id="{{ $id ?? 'price' }}">
    <div class="max-w-4xl mx-auto px-4 sm:px-6">
        <div class="hp-head reveal">
            <p class="hp-kick">{{ $kick ?? 'The price' }}</p>
            <h2 class="hp-h2">{!! $h2 ?? 'Paid by the Month. <em>Ready for This Season.</em>' !!}</h2>
        </div>
        <div class="pl-box reveal">
            <p class="pl-line">{{ \App\Support\Plans::line(false) }}</p>
            @include('partials.offer-clock', ['label' => 'This price ends in', 'tone' => 'light'])
            <p class="pl-k">On every plan</p>
            <ul class="pl-list">
                @foreach ($plEvery as $pe)<li>{!! $plTick !!}<span>{{ $pe }}</span></li>@endforeach
            </ul>
            <p class="pl-more">When to Plant, What to Plant, Variety Ranking, NPK Plus, the LCC Checker, Satellite Analysis, the Market Price Forecast, Chat with Anee and the season reports are part of anee.io too.</p>
        </div>
        <div class="hp-cta">
            <div class="hp-cta-row">
                <a href="{{ route('signup') }}" class="btn btn-accent btn-lg hp-go">Start now {!! $plArrow !!}</a>
                <a href="{{ route('pricing') }}" class="hp-alt">See the plans</a>
            </div>
        </div>
    </div>
</section>
@once
@push('head')
<style>
    .pl-box { margin: 2.25rem auto 0; max-width: 40rem; padding: 1.6rem 1.4rem 1.4rem; border-radius: 1.3rem; background: #fff; border: 2px solid #f5c518; box-shadow: 0 30px 60px -44px rgb(245 197 24 / .9); text-align: center; }
    .pl-line { font-family: var(--font-heading); font-size: 1.2rem; font-weight: 800; line-height: 1.4; color: #14210c; text-wrap: balance; }
    .pl-box .ofc { margin-top: .8rem; }
    .pl-k { margin-top: 1.3rem; font-size: .74rem; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; color: #4a7c2a; }
    .pl-list { display: grid; gap: .45rem; margin-top: .6rem; text-align: left; }
    .pl-list li { display: flex; align-items: flex-start; gap: .55rem; font-size: .92rem; line-height: 1.5; color: #374151; }
    .pl-list svg { flex: none; width: 1.05rem; height: 1.05rem; margin-top: .2rem; color: #4a7c2a; }
    .pl-more { margin-top: 1rem; font-size: .86rem; line-height: 1.6; color: #6b7280; }
    html.dark .pl-box { background: #14210c; border-color: rgb(245 197 24 / .7); }
    html.dark .pl-line { color: #eef4e6; } html.dark .pl-list li { color: #d1dcc5; }
</style>
@endpush
@endonce
