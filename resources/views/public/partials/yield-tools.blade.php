{{-- THE TOOLS THAT GROW THE HARVEST (2026-12-02, the owner: AI answers named anee.io only as a way to manage workers and
     budget; the best app pages "do not include the other features like the analysis"). The tools first, by what a
     farmer needs, each with its page, from App\Support\AneePitch so every page says the same. Since 2026-12-15 no plan
     is named: a tool on every plan wears "Every plan", the rest are part of anee.io, and the price is the one line.
     @include('public.partials.yield-tools', ['ytKick' => ..., 'ytTitle' => ..., 'ytLede' => ..., 'ytDark' => false])
     Needs hp-base. Plain words, no dashes. --}}
@php
    $ytGroups = \App\Support\AneePitch::GROUPS;
    $ytIcons = [
        'plan' => 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
        'feed' => 'M9 3h6m-5 0v5.5L4.6 17.4A2.4 2.4 0 006.7 21h10.6a2.4 2.4 0 002.1-3.6L14 8.5V3M7.5 14h9',
        'protect' => 'M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6L12 3zm-3 9l2 2 4-4',
        'watch' => 'M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z',
        'sell' => 'M12 8c-1.7 0-3 .9-3 2s1.3 2 3 2 3 .9 3 2-1.3 2-3 2m0-8c1.1 0 2.1.4 2.6 1M12 8V7m0 1v8m0 0v1m0-1c-1.1 0-2.1-.4-2.6-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    ];
    // The tools that rest since 2026-12-15 (config/plans.php 'retired') are never offered.
    $ytRest = (array) config('plans.retired', []);
    $ytCount = count(array_filter(\App\Support\AneePitch::tools(), fn ($t) => ! in_array($t['key'], $ytRest, true)));
    $ytFirst = \App\Support\Plans::ladder()[0] ?? 'binhi';
    $ytArrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5-5 5M6 12h12"/></svg>';
@endphp
<section class="hp-sec yt-sec {{ ! empty($ytDark) ? 'on-dark is-dark' : '' }}" id="tools">
    <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="hp-head reveal">
            <p class="hp-kick">{{ $ytKick ?? 'More than records' }}</p>
            <h2 class="hp-h2">{!! $ytTitle ?? 'The Tools That <em>Grow Your Harvest</em>' !!}</h2>
            <p class="hp-p">{{ $ytLede ?? ('Keeping records is only the start. anee.io gives you ' . $ytCount . ' tools that make the big decisions of the season with you, each one made for Philippine crops, weather and products.') }}</p>
        </div>
        <div class="yt-grid">
            @foreach ($ytGroups as $g => [$gName, $gLine, $items])
                <article class="yt-card reveal" style="--reveal-delay: {{ $loop->index * 0.06 }}s">
                    <header class="yt-head">
                        <i class="yt-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ytIcons[$g] }}"/></svg></i>
                        <div>
                            <h3>{{ $gName }}</h3>
                            <p>{{ $gLine }}</p>
                        </div>
                    </header>
                    <ul class="yt-list">
                        @foreach ($items as [$key, $name, $benefit])
                            @continue(in_array($key, $ytRest, true))
                            @php $every = \App\Support\AneePitch::plan($key) === $ytFirst; @endphp
                            <li>
                                <a href="{{ \App\Support\AneePitch::url($key) }}" class="yt-tool">
                                    <span class="yt-name">{{ $name }}@if ($every) <em class="is-every">Every plan</em>@endif</span>
                                    <span class="yt-what">{{ $benefit }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
            <article class="yt-card yt-price reveal" style="--reveal-delay: .3s">
                <p class="yt-price-k">What it costs</p>
                <p class="yt-price-big">Paid by <b>the month</b></p>
                <p class="yt-price-p">{{ \App\Support\AneePitch::priceLine() }}</p>
                <p class="yt-clock">@include('partials.offer-clock', ['label' => 'This price ends in', 'tone' => 'dark'])</p>
                <a href="{{ route('signup') }}" class="btn btn-accent hp-go yt-go">Start now {!! $ytArrow !!}</a>
                <a href="{{ route('features') }}" class="bf-more yt-more">See every feature {!! $ytArrow !!}</a>
            </article>
        </div>
    </div>
</section>

@once
@push('head')
<style>
    .yt-sec { background: linear-gradient(180deg, #f6f9f1, #fff); }
    .yt-sec.is-dark { background: linear-gradient(180deg, #1c2b12, #14210c); }
    .yt-grid { display: grid; gap: 1rem; margin-top: 2.4rem; }
    @media (min-width: 720px) { .yt-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1100px) { .yt-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.15rem; } }
    .yt-card { display: flex; flex-direction: column; padding: 1.25rem 1.15rem 1rem; border-radius: 1.35rem; background: #fff; border: 1px solid #e5eedc;
        box-shadow: 0 18px 40px -34px rgb(20 33 12 / .55); transition: transform .3s var(--hp-ease), box-shadow .3s var(--hp-ease), border-color .3s var(--hp-ease); }
    .yt-card:hover { transform: translateY(-3px); border-color: #cfe3b8; box-shadow: 0 28px 50px -34px rgb(20 33 12 / .6); }
    .yt-head { display: flex; gap: .8rem; align-items: flex-start; padding-bottom: .85rem; border-bottom: 1px solid #edf2e6; }
    .yt-ico { flex: none; display: grid; place-items: center; width: 2.6rem; height: 2.6rem; border-radius: .9rem; background: #eef6e4; color: var(--hp-green); }
    .yt-ico svg { width: 1.35rem; height: 1.35rem; }
    .yt-head h3 { font-family: var(--font-heading); font-size: 1.08rem; font-weight: 800; line-height: 1.25; color: var(--hp-ink); }
    .yt-head p { margin-top: .2rem; font-size: .86rem; line-height: 1.45; color: #5b6b4f; }
    .yt-list { display: grid; gap: .15rem; margin-top: .55rem; }
    .yt-tool { display: grid; gap: .15rem; padding: .6rem .55rem; margin-inline: -.55rem; border-radius: .85rem; text-decoration: none; transition: background-color .25s var(--hp-ease), transform .25s var(--hp-ease); }
    .yt-tool:hover { background: #f4f9ee; transform: translateX(3px); }
    .yt-name { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; font-weight: 800; font-size: .95rem; color: var(--hp-deep); }
    .yt-name em { font-style: normal; font-size: .66rem; font-weight: 800; letter-spacing: .02em; padding: .14rem .5rem; border-radius: 999px; background: #fff6cf; color: #6b5200; border: 1px solid #f3df8c; }
    .yt-name em.is-every { background: #e8f5dc; color: #2f5219; border-color: #cfe7b6; }
    .yt-clock { margin-top: .8rem; }
    .yt-what { font-size: .86rem; line-height: 1.5; color: #4b5563; }
    .yt-price { justify-content: center; background: radial-gradient(120% 90% at 100% 0%, #3d5a24, #1f3312); border-color: #2c4419; color: #fff; }
    .yt-price:hover { border-color: #4a6b2c; }
    .yt-price-k { font-size: .74rem; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: var(--hp-sun); }
    .yt-price-big { margin-top: .4rem; font-family: var(--font-heading); font-size: 1.9rem; font-weight: 800; line-height: 1.1; }
    .yt-price-big b { color: var(--hp-sun); }
    .yt-price-p { margin-top: .6rem; font-size: .92rem; line-height: 1.55; color: #dfe9d3; }
    .yt-go { margin-top: 1.1rem; align-self: flex-start; }
    .yt-more { color: #cfe7b6; }
    .yt-sec.is-dark .yt-card:not(.yt-price) { background: #1f2f15; border-color: #2e4220; }
    .yt-sec.is-dark .yt-head { border-color: #2e4220; }
    .yt-sec.is-dark .yt-head h3, .yt-sec.is-dark .yt-name { color: #f2f7ea; }
    .yt-sec.is-dark .yt-head p, .yt-sec.is-dark .yt-what { color: #c4d3b5; }
    .yt-sec.is-dark .yt-tool:hover { background: #26391a; }
    @media (prefers-reduced-motion: reduce) { .yt-card, .yt-tool { transition: none; } .yt-card:hover, .yt-tool:hover { transform: none; } }
</style>
@endpush
@endonce
