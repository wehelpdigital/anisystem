{{-- The launch offer's clock (App\Support\Offer, 2026-12-15): "Offer ends in 03:41:22", counting down to this
     visitor's own deadline. Include anywhere a price shows; the style and the script come once per page.
     @include('partials.offer-clock', ['label' => 'Offer ends in', 'tone' => 'light'|'dark']) --}}
@php
    $ofEnds = \App\Support\Offer::endsAt();
    $ofLeft = max(0, $ofEnds - time());
    // Past a day (a member's free week keeps the offer) the days come first: "6d 04:12:09".
    $ofFmt = ($ofLeft >= 86400 ? intdiv($ofLeft, 86400) . 'd ' : '') . sprintf('%02d:%02d:%02d', intdiv($ofLeft % 86400, 3600), intdiv($ofLeft % 3600, 60), $ofLeft % 60);
@endphp
<span class="ofc {{ ($tone ?? 'light') === 'dark' ? 'ofc-dark' : '' }} {{ $ofLeft === 0 ? 'is-over' : '' }}" data-offer-ends="{{ $ofEnds }}" role="timer" aria-live="off">
    <svg class="ofc-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path stroke-linecap="round" d="M12 9v4l2.5 2M9 2h6"/></svg>
    <span class="ofc-on"><span class="ofc-l">{{ $label ?? 'Offer ends in' }}</span> <b class="ofc-t">{{ $ofFmt }}</b></span>
    <span class="ofc-off">The offer has ended</span>
</span>
@once
<style>
    .ofc { display: inline-flex; align-items: center; gap: .4rem; padding: .32rem .7rem; border-radius: 999px; background: #fff4d6; color: #7a4b00; font-size: .8rem; font-weight: 700; line-height: 1.2; white-space: nowrap; box-shadow: inset 0 0 0 1px #f5c518; transition: background .3s ease, color .3s ease; }
    .ofc-dark { background: rgba(245, 197, 24, .16); color: #ffe08a; box-shadow: inset 0 0 0 1px rgba(245, 197, 24, .55); }
    .ofc-i { width: 1rem; height: 1rem; flex: none; }
    .ofc-t { font-variant-numeric: tabular-nums; letter-spacing: .02em; }
    .ofc-off { display: none; }
    .ofc.is-over { background: #f3f4f6; color: #4b5563; box-shadow: inset 0 0 0 1px #d1d5db; }
    .ofc.is-over .ofc-on { display: none; }
    .ofc.is-over .ofc-off { display: inline; }
    html.dark .ofc:not(.ofc-dark) { background: rgba(245, 197, 24, .14); color: #ffe08a; }
</style>
<script>
(function () {
    // One ticker for every clock on the page. When it reaches zero the page says so and tells anyone listening
    // (a price card swaps to the regular price on 'anee:offer-over').
    function tick() {
        var now = Math.floor(Date.now() / 1000), over = false;
        document.querySelectorAll('[data-offer-ends]').forEach(function (el) {
            var left = Math.max(0, parseInt(el.getAttribute('data-offer-ends'), 10) - now);
            var t = el.querySelector('.ofc-t');
            if (t) {
                var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
                t.textContent = (d > 0 ? d + 'd ' : '') + (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
            }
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
