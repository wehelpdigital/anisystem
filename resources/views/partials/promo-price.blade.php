{{-- The starting price as a promo, with the offer clock under it (2026-12-15, the owner: "change this to have something
     like a slashed 500 and say promo now for only 195 a month ... then move the timer below it"). It replaced "Plans start
     at PHP 195 a month, down from PHP 500 for a limited time." beside the clock in the heroes. Once the visitor's offer
     clock runs out (here, or live on 'anee:offer-over') it says the regular price instead. A member who keeps the offer
     price still sees the promo, without a clock.
     No "a month" or "by the month" in it since 2026-12-15 (the owner: "do not mention a month or by the month"); the
     plan picker and the pricing page still say how often a plan is paid.
     On a Tagalog page ($tl === true; some pages use $tl for other things) it speaks Tagalog.
     @include('partials.promo-price', ['tone' => 'dark'|'light']) --}}
@php
    $ppP = \App\Support\Plans::class;
    $ppUser = \Illuminate\Support\Facades\Auth::user();
    $ppFirst = $ppP::ladder()[0] ?? 'binhi';
    $ppClock = \App\Support\Offer::active();
    $ppOn = $ppClock || ($ppUser && $ppP::keepsOffer($ppUser, $ppFirst));
    $ppTone = ($tone ?? 'dark') === 'light' ? 'light' : 'dark';
    $ppTl = ($tl ?? null) === true;
@endphp
<div class="ppr ppr-{{ $ppTone }} {{ $ppOn ? '' : 'is-over' }}">
    @if ($ppOn)
        <div class="ppr-on">
            <p class="ppr-line">
                <s class="ppr-was" aria-label="{{ $ppTl ? 'Dating presyo' : 'Regular price' }} {{ $ppP::money($ppP::startsWas()) }}">{{ $ppP::money($ppP::startsWas()) }}</s>
                <span class="ppr-tag">Promo</span>
                @if ($ppTl)
                    <span class="ppr-now">ngayon <b>{{ $ppP::money($ppP::startsAt()) }}</b> na lang</span>
                @else
                    <span class="ppr-now">now for only <b>{{ $ppP::money($ppP::startsAt()) }}</b></span>
                @endif
            </p>
            @if ($ppClock)
                @include('partials.offer-clock', ['label' => $ppTl ? 'Matatapos ang promo sa' : 'Promo ends in', 'tone' => $ppTone])
            @endif
        </div>
    @endif
    <p class="ppr-off">{{ $ppTl ? 'Nagsisimula ang mga plan sa ' . $ppP::money($ppP::startsWas()) . '.' : 'Plans start at ' . $ppP::money($ppP::startsWas()) . '.' }}</p>
</div>
@once
<style>
    .ppr { display: flex; flex-direction: column; align-items: flex-start; gap: .7rem; }
    .ppr-on { display: flex; flex-direction: column; align-items: flex-start; gap: .75rem; }
    .ppr-line { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem .55rem; margin: 0; font-size: 1.05rem; font-weight: 700; line-height: 1.3; }
    .ppr-was { font-size: 1.15rem; font-weight: 800; text-decoration: line-through; text-decoration-thickness: 2.5px; text-decoration-color: #ef4444; opacity: .75; }
    .ppr-tag { display: inline-flex; align-items: center; padding: .22rem .6rem; border-radius: 999px; font-size: .74rem; font-weight: 900; letter-spacing: .08em; text-transform: uppercase;
        color: #fff; background: #ef4444; box-shadow: 0 6px 16px -6px rgba(239, 68, 68, .75); animation: pprPulse 2.4s ease-in-out infinite; }
    @keyframes pprPulse { 0%, 100% { transform: none; } 50% { transform: scale(1.06); } }
    .ppr-now b { font-size: 1.55rem; font-weight: 900; letter-spacing: -.01em; }
    .ppr-off { display: none; margin: 0; font-weight: 700; }
    .ppr.is-over .ppr-on { display: none; }
    .ppr.is-over .ppr-off { display: block; }
    .ppr-dark { color: #fff; text-shadow: 0 1px 8px rgba(0, 0, 0, .35); }
    .ppr-dark .ppr-now b { color: #f5c518; }
    .ppr-dark .ppr-tag { text-shadow: none; }
    .ppr-light { color: #14210c; }
    .ppr-light .ppr-was { color: #6b7280; }
    .ppr-light .ppr-now b { color: #2f6b12; }
    html.dark .ppr-light { color: #f3f4f6; }
    html.dark .ppr-light .ppr-now b { color: #a8cc7e; }
    @media (prefers-reduced-motion: reduce) { .ppr-tag { animation: none; } }
</style>
<script>
    document.addEventListener('anee:offer-over', function () {
        document.querySelectorAll('.ppr').forEach(function (el) { el.classList.add('is-over'); });
    });
</script>
@endonce
