{{-- The box for a guest about to leave (2026-12-22, the owner: "its not free anymore, so just have modal boxes like exit
     intent or randomly appearing modal boxes"), on every rice variety page and the six most read guides.

     On a computer it opens when the mouse leaves by the top of the window. A phone has no such moment, so there it comes
     up from the bottom once the guest has read for a while and is well down the page; it never covers the page there,
     since Google marks down a phone page whose words are hidden by a popup. Once a week at most, and never while the
     members' gate's own card is on screen. The price is the one line every call carries (partials.promo-price).

     Expects $page and $xoVariety (the variety's name on a rice variety page, else null). --}}
@php
    $xoGuides = [
        'blog/complete-fertilizer-14-14-14' => ['How much fertilizer does your lot need?', 'NPK Plus in anee.io adds up every nutrient in your fertilizer plan, and the cropping calendar dates each application for your lot.'],
        'blog/fertilizer-price-philippines' => ['Buy only the fertilizer your lot needs', 'NPK Plus in anee.io adds up every nutrient in your plan and shows the yield it can feed, before you pay for a sack.'],
        'blog/insecticide-for-rice-bug' => ['Not sure it is the rice bug?', 'Send Anee a photo and she names the pest. The Pest Finder in anee.io then shows what controls it.'],
        'crops/pagtatanim-ng-mais' => ['Magtatanim ka ba ng mais?', 'Planuhin sa anee.io ang araw ng pagtatanim, pag aabono at pag aani ng bawat lote mo.'],
        'blog/palay-drying' => ['Sell it wet or dry it first?', 'The Benta o Bilad calculator in anee.io compares both after every cost and shows which leaves you more money.'],
        'blog/palay-price-philippines' => ['Sell your palay in the best month', 'The Market Price Forecast in anee.io shows where the price is heading, so you can choose when to sell.'],
    ];
    $xo = ! empty($xoVariety)
        ? ['Planting ' . $xoVariety . '?', 'Plan your planting, fertilizer and harvest dates in anee.io, each one counted from your own planting day.']
        : ($xoGuides[$page->section . '/' . $page->slug] ?? null);
    $xoTl = $page->lang === 'tl';
@endphp
@if ($xo)
<dialog class="xo" id="exitOffer" aria-labelledby="xoTitle" data-nosnippet data-track-section="exit_offer" data-track-view="exit_offer_view">
    <div class="xo-in">
        <button type="button" class="xo-x" data-xo-close aria-label="{{ $xoTl ? 'Isara' : 'Close' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <p class="xo-t" id="xoTitle">{{ $xo[0] }}</p>
        <p class="xo-p">{{ $xo[1] }}</p>
        <div class="xo-price">@include('partials.promo-price', ['tone' => 'light', 'tl' => $xoTl])</div>
        <a href="{{ route('signup') }}" class="btn btn-accent xo-go">{{ $xoTl ? 'Magsimula na' : 'Start now' }}</a>
        <button type="button" class="xo-no" data-xo-close>{{ $xoTl ? 'Magbabasa muna ako' : 'Keep reading' }}</button>
    </div>
</dialog>
<style>
    .xo { position: fixed; inset: 0; margin: auto; width: min(27rem, calc(100vw - 2rem)); height: fit-content; max-height: calc(100dvh - 2rem); overflow-y: auto; padding: 0; border: 0;
        border-radius: 1.5rem; background: #fff; color: #14210c; box-shadow: 0 40px 90px -30px rgb(20 33 12 / .7); }
    .xo::backdrop { background: rgb(10 18 6 / .6); }
    .xo[open] { animation: xoIn .32s cubic-bezier(.22,1,.36,1); }
    @keyframes xoIn { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
    .xo-in { position: relative; padding: 1.8rem 1.5rem 1.2rem; text-align: center; }
    .xo-x { position: absolute; top: .5rem; right: .5rem; width: 2.75rem; height: 2.75rem; display: grid; place-items: center; border-radius: 999px; color: #4b5563; cursor: pointer; }
    .xo-x:hover { background: #f3f8ec; }
    .xo-x svg { width: 1.2rem; height: 1.2rem; }
    .xo-t { padding: 0 1.6rem; font-family: var(--font-heading); font-size: 1.35rem; font-weight: 800; line-height: 1.25; text-wrap: balance; }
    .xo-p { margin-top: .5rem; font-size: .96rem; line-height: 1.55; color: #4b5563; }
    .xo-price { margin-top: 1rem; }
    .xo-price .ppr, .xo-price .ppr-on { align-items: center; }
    .xo-price .ppr-line { justify-content: center; }
    .xo-go { width: 100%; justify-content: center; margin-top: 1rem; }
    .xo-no { margin-top: .35rem; min-height: 2.75rem; padding: 0 1rem; font-size: .88rem; font-weight: 700; color: #4b5563; cursor: pointer; }
    .xo-no:hover { color: #2d5016; text-decoration: underline; }
    /* A phone: a card at the bottom, short enough to leave the page in sight. */
    @media (hover: none), (max-width: 767.98px) {
        .xo { inset: auto 0 calc(.6rem + env(safe-area-inset-bottom, 0px)) 0; margin: 0 auto; width: calc(100vw - 1.2rem); max-width: 27rem; max-height: 60dvh; z-index: 45; }
        .xo-in { padding: 1.1rem 1rem .5rem; }
        .xo-t { font-size: 1.12rem; }
        .xo-p { font-size: .88rem; line-height: 1.45; }
        .xo-price { margin-top: .6rem; }
        .xo-price .ofc { display: none; }
        .xo-go { margin-top: .6rem; }
    }
    @media (prefers-reduced-motion: reduce) { .xo[open] { animation: none; } }
</style>
<script>
(() => {
    const box = document.getElementById('exitOffer');
    if (!box || typeof box.showModal !== 'function') return;
    const KEY = 'anee-exit-offer', WEEK = 7 * 864e5;
    try { if (Date.now() - (parseInt(localStorage.getItem(KEY), 10) || 0) < WEEK) return; } catch (_) {}
    const mouse = matchMedia('(hover: hover) and (min-width: 768px)').matches;
    const came = Date.now();
    let done = false;
    // The gate's own card already makes the offer: not both at once.
    const gateSeen = () => [...document.querySelectorAll('[data-gate-card]')].some((c) => {
        const r = c.getBoundingClientRect();
        return r.bottom > 0 && r.top < innerHeight;
    });
    const typing = () => /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || '');
    const open = () => {
        if (done || gateSeen() || typing() || document.documentElement.classList.contains('pm-lock')) return;
        done = true;
        stop();
        try { localStorage.setItem(KEY, String(Date.now())); } catch (_) {}
        if (mouse) box.showModal(); else box.show();
    };
    const onOut = (e) => { if (!e.relatedTarget && e.clientY <= 0 && Date.now() - came > 8000) open(); };
    const onScroll = () => {
        const room = document.documentElement.scrollHeight - innerHeight;
        if (Date.now() - came > 30000 && room > 0 && scrollY / room > .4) open();
    };
    const stop = () => { document.removeEventListener('mouseout', onOut); removeEventListener('scroll', onScroll); };
    if (mouse) document.addEventListener('mouseout', onOut); else addEventListener('scroll', onScroll, { passive: true });
    box.addEventListener('click', (e) => { if (e.target === box || e.target.closest('[data-xo-close]')) box.close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && box.open) box.close(); });
})();
</script>
@endif
