{{-- The one ticker behind every offer clock on a page (2026-12-15): partials.offer-clock's tiles and the small clock in
     the phone's sticky bar (public.partials.sticky-cta). Any element with data-offer-ends="{unix time}" and children with
     data-u="d|h|m|s" counts down; each number that changes gets is-tick for a moment, and the element gets has-days while
     more than a day is left and is-over at zero. At zero the page hears 'anee:offer-over' once (the price stacks swap to
     the regular price on it).
     @include('partials.offer-tick') --}}
@once
<script>
(function () {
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
