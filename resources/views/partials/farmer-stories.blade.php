{{-- Farmers' own words under the plan card (2026-12-16, the owner: "make this a testimonial slider in the pricing or
     purchase page below the gcash icons ... their yield ... name ... and location"). REAL FARMERS ONLY: the list is
     the one the owner keeps in the mother app (AniSystem > Landing page > Testimonials: name, what they grow, where,
     their words, the result in numbers, stars, photo), read through App\Support\FarmerStories, the same list the ads
     landing page shows. While it is empty, FarmerStories gives seven SAMPLES (the owner's choice, "for now"), each
     card marked "Sample story. Photo is an illustration." and drawn without stars.

     @include('partials.farmer-stories')            // under the plan wizard on /pricing, /signup and /plans
     $fsItems may be passed to draw another list (real entries, no label). --}}
@php
    if (isset($fsItems) && is_array($fsItems)) {
        $fsGot = ['head' => 'Farmers who plan with anee.io', 'items' => \App\Support\FarmerStories::usable($fsItems), 'samples' => false];
    } else {
        $fsGot = \App\Support\FarmerStories::get();
    }
    $fsHead = $fsGot['head'];
    $fsList = $fsGot['items'];
@endphp
@if ($fsList)
<section class="fs" data-fs aria-labelledby="fsHead">
    <h3 class="fs-h" id="fsHead">{{ $fsHead }}</h3>
    <div class="fs-slider">
        <button type="button" class="fs-arrow fs-prev" data-fs-dir="-1" aria-label="Previous farmer" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6"/></svg></button>
        <ul class="fs-track" data-fs-track tabindex="0" aria-label="Farmers' stories, swipe left or right">
            @foreach ($fsList as $n => $t)
                @php
                    $fsSample = ! empty($t['sample']);
                    $fsPhoto = $fsSample ? ($t['photoUrl'] ?? null) : \App\Support\LandingPage::photoUrl($t['photo'] ?? null);
                    $fsWho = collect([$t['role'] ?? '', $t['location'] ?? ''])->map(fn ($v) => trim((string) $v))->filter()->implode(' · ');
                    $fsStars = min(5, max(0, (int) ($t['rating'] ?? 0)));
                @endphp
                <li class="fs-card {{ $fsSample ? 'is-sample' : '' }}" style="--d: {{ $n }}">
                    <div class="fs-who">
                        @if ($fsPhoto)
                            <img class="fs-face" src="{{ $fsPhoto }}" alt="{{ $t['name'] }}" loading="lazy" width="112" height="112">
                        @else
                            <span class="fs-face fs-ini" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $t['name']), 0, 1)) }}</span>
                        @endif
                        <span class="fs-name"><b>{{ $t['name'] }}</b>@if ($fsWho !== '')<small>{{ $fsWho }}</small>@endif</span>
                    </div>
                    @if (trim((string) ($t['result'] ?? '')) !== '')
                        <p class="fs-result"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 17l5-5 4 4 7-8m0 0h-5m5 0v5"/></svg><span>{{ $t['result'] }}</span></p>
                    @endif
                    @if (trim((string) ($t['quote'] ?? '')) !== '')
                        <blockquote class="fs-quote">“{{ trim((string) $t['quote']) }}”</blockquote>
                    @endif
                    @if ($fsSample)
                        <p class="fs-sample">{{ \App\Support\FarmerStories::SAMPLE_LABEL }}</p>
                    @elseif ($fsStars > 0)
                        <span class="fs-stars" role="img" aria-label="{{ $fsStars }} out of 5">{{ str_repeat('★', $fsStars) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        <button type="button" class="fs-arrow fs-next" data-fs-dir="1" aria-label="Next farmer" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg></button>
    </div>
    @if (count($fsList) > 1)
        <div class="fs-dots" data-fs-dots aria-hidden="true">
            @foreach ($fsList as $n => $t)<i class="{{ $n === 0 ? 'is-on' : '' }}"></i>@endforeach
        </div>
    @endif
</section>

@once
<style>
    .fs { margin-top: 1.6rem; }
    .fs-h { margin: 0 0 .75rem; text-align: center; font-family: var(--font-heading); font-size: 1.1rem; font-weight: 800; color: #14210c; text-wrap: balance; }
    .fs-slider { position: relative; }
    .fs-track { display: flex; gap: .8rem; margin: 0; padding: .3rem .2rem .7rem; list-style: none; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; -webkit-overflow-scrolling: touch; cursor: grab; }
    .fs-track::-webkit-scrollbar { display: none; }
    .fs-track.is-drag { cursor: grabbing; scroll-snap-type: none; }
    .fs-track:focus-visible { outline: 3px solid #f5c518; outline-offset: 2px; border-radius: 1rem; }
    .fs-card { flex: 0 0 86%; max-width: 21rem; scroll-snap-align: center; display: flex; flex-direction: column; gap: .75rem; padding: 1.1rem 1.1rem 1rem; border-radius: 1.15rem;
        background: #fff; border: 1px solid #e5ecdc; box-shadow: 0 1px 2px rgba(20, 33, 12, .05), 0 10px 26px -14px rgba(20, 33, 12, .28);
        animation: fsIn .45s cubic-bezier(.22, 1, .36, 1) both; animation-delay: calc(var(--d, 0) * 60ms); }
    @keyframes fsIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    .fs-who { display: flex; align-items: center; gap: .75rem; }
    .fs-face { flex: none; width: 3.5rem; height: 3.5rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 3px #fff, 0 0 0 4px #d6e4c4; }
    .fs-ini { display: grid; place-items: center; background: #e4efd4; color: #2d5016; font-weight: 900; font-size: 1.3rem; }
    .fs-name { min-width: 0; line-height: 1.25; }
    .fs-name b { display: block; color: #14210c; font-weight: 800; font-size: 1rem; }
    .fs-name small { display: block; margin-top: .15rem; color: #5b6b4c; font-size: .8rem; font-weight: 600; }
    /* The number is what the eye should land on. */
    .fs-result { display: flex; align-items: center; gap: .5rem; margin: 0; padding: .6rem .8rem; border-radius: .85rem; background: #ecfccb; color: #1f3a0e; font-weight: 900; font-size: 1.02rem; line-height: 1.25; }
    .fs-result svg { flex: none; width: 1.25rem; height: 1.25rem; color: #4a7c2a; }
    .fs-quote { margin: 0; color: #374151; font-size: .92rem; line-height: 1.55; font-weight: 600; }
    .fs-stars { color: #eab308; letter-spacing: .12em; font-size: .95rem; margin-top: auto; }
    /* A sample says so on its own card, every time. */
    .fs-sample { margin: auto 0 0; padding-top: .55rem; border-top: 1px dashed #dfe7d4; color: #6b7280; font-size: .74rem; font-weight: 700; }
    .fs-arrow { position: absolute; top: 42%; z-index: 2; display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border: 0; border-radius: 999px; background: #fff; color: #14210c; cursor: pointer;
        box-shadow: 0 4px 14px rgba(20, 33, 12, .18); transition: opacity .2s ease, transform .2s ease; }
    .fs-arrow:hover { transform: scale(1.06); }
    .fs-arrow svg { width: 1.1rem; height: 1.1rem; }
    .fs-prev { left: -.4rem; }
    .fs-next { right: -.4rem; }
    .fs-arrow.is-off { opacity: 0; pointer-events: none; }
    .fs-dots { display: flex; justify-content: center; gap: .35rem; margin-top: .1rem; }
    .fs-dots i { width: .45rem; height: .45rem; border-radius: 999px; background: #d1d9c6; transition: width .25s cubic-bezier(.22, 1, .36, 1), background .25s ease; }
    .fs-dots i.is-on { width: 1.3rem; background: #4a7c2a; }
    @media (hover: none) { .fs-arrow { display: none; } }
    html.dark .fs-h { color: #f3f4f6; }
    html.dark .fs-card { background: #111827; border-color: #1f2937; }
    html.dark .fs-name b { color: #f3f4f6; }
    html.dark .fs-name small { color: #a3b18a; }
    html.dark .fs-result { background: #1c2e10; color: #d9f99d; }
    html.dark .fs-quote { color: #d1d5db; }
    html.dark .fs-sample { color: #9ca3af; border-top-color: #374151; }
    html.dark .fs-face { box-shadow: 0 0 0 3px #111827, 0 0 0 4px #2e4a1b; }
    html.dark .fs-arrow { background: #1f2937; color: #f3f4f6; }
    @media (prefers-reduced-motion: reduce) { .fs-card, .fs-arrow, .fs-dots i { animation: none; transition: none; } }
</style>
<script>
(function () {
    function wire(fs) {
        var track = fs.querySelector('[data-fs-track]');
        if (!track || track.dataset.fsOn) return;
        track.dataset.fsOn = '1';
        var cards = track.children, dots = fs.querySelectorAll('[data-fs-dots] i');
        var prev = fs.querySelector('.fs-prev'), next = fs.querySelector('.fs-next');
        var step = function () { return cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : track.clientWidth; };
        var paint = function () {
            var max = track.scrollWidth - track.clientWidth - 2, i = Math.round(track.scrollLeft / Math.max(1, step()));
            if (track.scrollLeft >= max) i = cards.length - 1;
            [].forEach.call(dots, function (d, n) { d.classList.toggle('is-on', n === i); });
            var many = track.scrollWidth > track.clientWidth + 4;
            [prev, next].forEach(function (b) { if (b) b.hidden = !many; });
            if (prev) prev.classList.toggle('is-off', track.scrollLeft <= 2);
            if (next) next.classList.toggle('is-off', track.scrollLeft >= max);
        };
        var smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto';
        [prev, next].forEach(function (b) {
            if (b) b.addEventListener('click', function () { track.scrollBy({ left: step() * Number(b.dataset.fsDir), behavior: smooth }); });
        });
        track.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); track.scrollBy({ left: step() * (e.key === 'ArrowRight' ? 1 : -1), behavior: smooth }); }
        });
        // A mouse can drag the cards like a thumb.
        var down = null;
        track.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse') return; down = { x: e.clientX, left: track.scrollLeft, moved: false }; });
        window.addEventListener('pointermove', function (e) {
            if (!down) return;
            var dx = e.clientX - down.x;
            if (Math.abs(dx) > 4) { down.moved = true; track.classList.add('is-drag'); }
            if (down.moved) track.scrollLeft = down.left - dx;
        });
        window.addEventListener('pointerup', function () {
            if (!down) return;
            var moved = down.moved; down = null;
            if (!moved) return;
            track.classList.remove('is-drag');
            track.scrollTo({ left: Math.round(track.scrollLeft / Math.max(1, step())) * step(), behavior: smooth });
        });
        var t = 0;
        track.addEventListener('scroll', function () { cancelAnimationFrame(t); t = requestAnimationFrame(paint); }, { passive: true });
        window.addEventListener('resize', paint);
        paint();
    }
    function all() { [].forEach.call(document.querySelectorAll('[data-fs]'), wire); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
})();
</script>
@endonce
@endif
