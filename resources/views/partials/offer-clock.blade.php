{{-- The launch offer's clock (App\Support\Offer, 2026-12-15): counting down to this visitor's own deadline. Include
     anywhere a price shows; the style and the script come once per page.
     @include('partials.offer-clock', ['label' => 'Offer ends in', 'tone' => 'light'|'dark'])

     A countdown in tiles since 2026-12-15 (the owner: "make the timer bigger like the usual countdown timers"): the
     label on top, then hours, minutes and seconds each in its own tile with the unit under it, the days in front once
     more than a day is left (a member's free week keeps the offer). Each number slides in as it changes. On a Tagalog
     page ($tl) the units are Tagalog. --}}
@php
    $ofEnds = \App\Support\Offer::endsAt();
    $ofLeft = max(0, $ofEnds - time());
    $ofD = intdiv($ofLeft, 86400);
    $ofParts = ['d' => $ofD, 'h' => intdiv($ofLeft % 86400, 3600), 'm' => intdiv($ofLeft % 3600, 60), 's' => $ofLeft % 60];
    $ofFmt = ($ofD > 0 ? $ofD . 'd ' : '') . sprintf('%02d:%02d:%02d', $ofParts['h'], $ofParts['m'], $ofParts['s']);
    $ofUnits = ! empty($tl) ? ['d' => 'araw', 'h' => 'oras', 'm' => 'minuto', 's' => 'segundo'] : ['d' => 'days', 'h' => 'hours', 'm' => 'mins', 's' => 'secs'];
@endphp
<span class="ofc {{ ($tone ?? 'light') === 'dark' ? 'ofc-dark' : '' }} {{ $ofLeft === 0 ? 'is-over' : '' }} {{ $ofD > 0 ? 'has-days' : '' }}" data-offer-ends="{{ $ofEnds }}" role="timer" aria-live="off">
    <span class="ofc-on">
        <span class="ofc-l">
            <svg class="ofc-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path stroke-linecap="round" d="M12 9v4l2.5 2M9 2h6"/></svg>
            {{ $label ?? 'Offer ends in' }}
        </span>
        <span class="ofc-row">
            <span class="sr-only ofc-t">{{ $ofFmt }}</span>
            @foreach ($ofParts as $u => $v)
                @if ($u !== 'd')<i class="ofc-sep" aria-hidden="true">:</i>@endif
                <span class="ofc-u ofc-u-{{ $u }}" aria-hidden="true"><b><span data-u="{{ $u }}">{{ sprintf('%02d', $v) }}</span></b><small>{{ $ofUnits[$u] }}</small></span>
            @endforeach
        </span>
    </span>
    <span class="ofc-off">The offer has ended</span>
</span>
@once
<style>
    .ofc { display: inline-flex; flex-direction: column; align-items: center; gap: .5rem; padding: .7rem .85rem .6rem; border-radius: 1rem; background: #fff8e1; color: #7a4b00; line-height: 1; white-space: nowrap; vertical-align: middle; box-shadow: inset 0 0 0 1.5px #f5c518, 0 6px 18px rgba(245, 197, 24, .18); transition: background .3s ease, color .3s ease, box-shadow .3s ease; }
    .ofc-on { display: flex; flex-direction: column; align-items: center; gap: .5rem; }
    .ofc-l { display: inline-flex; align-items: center; gap: .35rem; font-size: .72rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; }
    .ofc-i { width: .95rem; height: .95rem; flex: none; }
    .ofc-row { display: flex; align-items: flex-start; gap: .28rem; }
    .ofc-u { display: flex; flex-direction: column; align-items: center; gap: .32rem; }
    .ofc-u b { position: relative; display: block; min-width: 2.75rem; padding: .5rem .4rem .45rem; border-radius: .65rem; overflow: hidden; background: linear-gradient(#22341a, #14210c); color: #fff; font-size: 1.7rem; font-weight: 900; text-align: center; font-variant-numeric: tabular-nums; letter-spacing: .02em; box-shadow: 0 4px 10px rgba(20, 33, 12, .28), inset 0 1px 0 rgba(255, 255, 255, .1); }
    .ofc-u b::after { content: ''; position: absolute; left: 0; right: 0; top: 50%; height: 1px; background: rgba(0, 0, 0, .28); box-shadow: 0 1px 0 rgba(255, 255, 255, .06); }
    .ofc-u b > span { display: inline-block; }
    .ofc-u b > span.is-tick { animation: ofcTick .42s cubic-bezier(.22, 1, .36, 1); }
    @keyframes ofcTick { from { opacity: 0; transform: translateY(-.45em); } to { opacity: 1; transform: none; } }
    .ofc-u small { font-size: .6rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; opacity: .8; }
    .ofc-sep { font-style: normal; font-size: 1.35rem; font-weight: 900; padding-top: .55rem; opacity: .55; }
    .ofc-u-d, .ofc-u-d + .ofc-sep { display: none; }
    .ofc.has-days .ofc-u-d, .ofc.has-days .ofc-u-d + .ofc-sep { display: flex; }
    .ofc.has-days .ofc-u-d + .ofc-sep { display: block; }
    .ofc-dark { background: rgba(255, 255, 255, .07); color: #ffe08a; box-shadow: inset 0 0 0 1.5px rgba(245, 197, 24, .6), 0 8px 24px rgba(0, 0, 0, .25); backdrop-filter: blur(6px); }
    .ofc-dark .ofc-u b { background: linear-gradient(#ffd84a, #f5c518); color: #3b2f00; box-shadow: 0 4px 12px rgba(0, 0, 0, .3), inset 0 1px 0 rgba(255, 255, 255, .45); }
    .ofc-dark .ofc-u b::after { background: rgba(59, 47, 0, .18); box-shadow: 0 1px 0 rgba(255, 255, 255, .25); }
    .ofc-off { display: none; font-size: .85rem; font-weight: 700; }
    .ofc.is-over { background: #f3f4f6; color: #4b5563; box-shadow: inset 0 0 0 1px #d1d5db; padding: .5rem .85rem; }
    .ofc.is-over .ofc-on { display: none; }
    .ofc.is-over .ofc-off { display: inline; }
    html.dark .ofc:not(.ofc-dark) { background: rgba(245, 197, 24, .1); color: #ffe08a; }
    @media (max-width: 380px) { .ofc-u b { min-width: 2.4rem; font-size: 1.45rem; } }
    @media (prefers-reduced-motion: reduce) { .ofc-u b > span.is-tick { animation: none; } }
</style>
<script>
(function () {
    // One ticker for every clock on the page. Each number that changes slides in. When it reaches zero the page says
    // so and tells anyone listening (a price card swaps to the regular price on 'anee:offer-over').
    function two(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
        var now = Math.floor(Date.now() / 1000), over = false;
        document.querySelectorAll('[data-offer-ends]').forEach(function (el) {
            var left = Math.max(0, parseInt(el.getAttribute('data-offer-ends'), 10) - now);
            var v = { d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60 };
            el.classList.toggle('has-days', v.d > 0);
            el.querySelectorAll('[data-u]').forEach(function (n) {
                var t = two(v[n.getAttribute('data-u')]);
                if (n.textContent !== t) {
                    n.textContent = t;
                    n.classList.remove('is-tick');
                    void n.offsetWidth;
                    n.classList.add('is-tick');
                }
            });
            var sr = el.querySelector('.ofc-t');
            if (sr) { sr.textContent = (v.d > 0 ? v.d + 'd ' : '') + two(v.h) + ':' + two(v.m) + ':' + two(v.s); }
            if (left === 0 && !el.classList.contains('is-over')) { el.classList.add('is-over'); over = true; }
        });
        if (over) { document.dispatchEvent(new CustomEvent('anee:offer-over')); }
    }
    if (!window.__aneeOfferClock) {
        window.__aneeOfferClock = setInterval(tick, 1000);
        document.addEventListener('DOMContentLoaded', tick);
    }
})();
</script>
@endonce
