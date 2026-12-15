{{-- Farmers' own words under the plan card (2026-12-16, the owner: "make this a testimonial slider in the pricing or
     purchase page below the gcash icons ... their yield ... name ... and location"). REAL FARMERS FIRST: the list is
     the one the owner keeps in the mother app (AniSystem > Landing page > Testimonials: name, what they grow, where,
     their words, the result in numbers, stars, photo), read through App\Support\FarmerStories, the same list the ads
     landing page shows. While it is empty, FarmerStories gives seven SAMPLES in Tagalog (the owner's choice, "for
     now"), drawn without stars, with ONE line under the slider saying they are examples. That line stays whenever a
     sample shows (the owner asked to remove it; kept, see FarmerStories).

     One story at a time (the owner, same day: "just have one appear at a time with in and out effect and bar timer"):
     the cards share one grid cell so the box keeps the tallest card's height; the one going out slides left and fades,
     the next slides in from the right; a bar fills under the card and the next story comes when it is full. Hover,
     keyboard focus or a hidden tab pauses the bar; a swipe, the arrows or a dot change the story by hand. With reduced
     motion there is no bar and no turning by itself.

     @include('partials.farmer-stories')            // under the plan wizard on /pricing, /signup and /plans
     $fsItems may be passed to draw another list (real entries). --}}
@php
    if (isset($fsItems) && is_array($fsItems)) {
        $fsGot = ['head' => 'Farmers who plan with anee.io', 'items' => \App\Support\FarmerStories::usable($fsItems), 'samples' => false];
    } else {
        $fsGot = \App\Support\FarmerStories::get();
    }
    $fsHead = $fsGot['head'];
    $fsList = $fsGot['items'];
    $fsMany = count($fsList) > 1;
@endphp
@if ($fsList)
<section class="fs" data-fs aria-labelledby="fsHead" aria-roledescription="carousel">
    <h3 class="fs-h" id="fsHead">{{ $fsHead }}</h3>
    <div class="fs-stage" data-fs-stage>
        @if ($fsMany)
            <button type="button" class="fs-arrow fs-prev" data-fs-dir="-1" aria-label="Previous story"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6"/></svg></button>
        @endif
        <ul class="fs-cards" aria-live="off">
            @foreach ($fsList as $n => $t)
                @php
                    $fsSample = ! empty($t['sample']);
                    $fsPhoto = $fsSample ? ($t['photoUrl'] ?? null) : \App\Support\LandingPage::photoUrl($t['photo'] ?? null);
                    $fsWho = collect([$t['role'] ?? '', $t['location'] ?? ''])->map(fn ($v) => trim((string) $v))->filter()->implode(' · ');
                    $fsStars = $fsSample ? 0 : min(5, max(0, (int) ($t['rating'] ?? 0)));
                @endphp
                <li class="fs-card {{ $n === 0 ? 'is-on' : '' }}" data-fs-card aria-roledescription="slide" aria-label="{{ ($n + 1) . ' / ' . count($fsList) }}" @if ($n !== 0) aria-hidden="true" @endif>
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
                    @if ($fsStars > 0)
                        <span class="fs-stars" role="img" aria-label="{{ $fsStars }} out of 5">{{ str_repeat('★', $fsStars) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($fsMany)
            <button type="button" class="fs-arrow fs-next" data-fs-dir="1" aria-label="Next story"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg></button>
        @endif
    </div>
    @if ($fsMany)
        <div class="fs-bar" aria-hidden="true"><i data-fs-bar></i></div>
        <div class="fs-dots">
            @foreach ($fsList as $n => $t)
                <button type="button" class="{{ $n === 0 ? 'is-on' : '' }}" data-fs-dot="{{ $n }}" aria-label="Story {{ $n + 1 }}"></button>
            @endforeach
        </div>
    @endif
    @if ($fsGot['samples'])
        <p class="fs-note">{{ \App\Support\FarmerStories::SAMPLE_LABEL }}</p>
    @endif
</section>

@once
<style>
    .fs { --fs-ms: 6500ms; margin-top: 1.6rem; }
    .fs-h { margin: 0 0 .75rem; text-align: center; font-family: var(--font-heading); font-size: 1.1rem; font-weight: 800; color: #14210c; text-wrap: balance; }
    .fs-stage { position: relative; max-width: 26rem; margin: 0 auto; }
    /* Every card in the same cell: the box is as tall as the tallest story, so nothing below it jumps. */
    .fs-cards { display: grid; margin: 0; padding: .25rem .15rem .4rem; list-style: none; touch-action: pan-y; }
    .fs-card { grid-area: 1 / 1; display: flex; flex-direction: column; gap: .75rem; padding: 1.15rem 1.15rem 1.05rem; border-radius: 1.15rem;
        background: #fff; border: 1px solid #e5ecdc; box-shadow: 0 1px 2px rgba(20, 33, 12, .05), 0 12px 28px -16px rgba(20, 33, 12, .3);
        opacity: 0; visibility: hidden; transform: translateX(2.2rem) scale(.98);
        transition: opacity .5s cubic-bezier(.22, 1, .36, 1), transform .55s cubic-bezier(.22, 1, .36, 1), visibility 0s linear .55s; }
    .fs-card.is-on { opacity: 1; visibility: visible; transform: none; transition-delay: 0s; }
    .fs-card.is-out { transform: translateX(-2.2rem) scale(.98); }
    .fs.is-back .fs-card { transform: translateX(-2.2rem) scale(.98); }
    .fs.is-back .fs-card.is-on { transform: none; }
    .fs.is-back .fs-card.is-out { transform: translateX(2.2rem) scale(.98); }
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
    .fs-arrow { position: absolute; top: 50%; z-index: 2; display: grid; place-items: center; width: 2.3rem; height: 2.3rem; margin-top: -1.15rem; border: 0; border-radius: 999px;
        background: #fff; color: #14210c; cursor: pointer; box-shadow: 0 4px 14px rgba(20, 33, 12, .18); transition: transform .2s ease; }
    .fs-arrow:hover { transform: scale(1.07); }
    .fs-arrow svg { width: 1.05rem; height: 1.05rem; }
    .fs-prev { left: -1.1rem; }
    .fs-next { right: -1.1rem; }
    @media (hover: none) { .fs-arrow { display: none; } }
    /* The timer: fills while a story shows; the next one comes when it is full. */
    .fs-bar { max-width: 26rem; height: .28rem; margin: .55rem auto 0; border-radius: 999px; background: #e3ead9; overflow: hidden; }
    .fs-bar i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #4a7c2a, #f5c518); transform: scaleX(0); transform-origin: left center; }
    .fs-bar i.is-run { animation: fsBar var(--fs-ms) linear forwards; }
    .fs.is-paused .fs-bar i { animation-play-state: paused; }
    @keyframes fsBar { from { transform: scaleX(0); } to { transform: scaleX(1); } }
    .fs-dots { display: flex; justify-content: center; gap: .15rem; margin-top: .45rem; }
    .fs-dots button { display: grid; place-items: center; width: 1.5rem; height: 1.5rem; padding: 0; border: 0; background: none; cursor: pointer; }
    .fs-dots button::after { content: ''; width: .45rem; height: .45rem; border-radius: 999px; background: #d1d9c6; transition: width .25s cubic-bezier(.22, 1, .36, 1), background .25s ease; }
    .fs-dots button.is-on::after { width: 1.2rem; background: #4a7c2a; }
    .fs-dots button:focus-visible { outline: 2px solid #f5c518; outline-offset: 1px; border-radius: .4rem; }
    .fs-note { margin: .5rem 0 0; text-align: center; color: #8a9180; font-size: .72rem; font-weight: 600; }
    html.dark .fs-h { color: #f3f4f6; }
    html.dark .fs-card { background: #111827; border-color: #1f2937; }
    html.dark .fs-name b { color: #f3f4f6; }
    html.dark .fs-name small { color: #a3b18a; }
    html.dark .fs-result { background: #1c2e10; color: #d9f99d; }
    html.dark .fs-quote { color: #d1d5db; }
    html.dark .fs-face { box-shadow: 0 0 0 3px #111827, 0 0 0 4px #2e4a1b; }
    html.dark .fs-arrow { background: #1f2937; color: #f3f4f6; }
    html.dark .fs-bar { background: #1f2937; }
    html.dark .fs-dots button::after { background: #374151; }
    html.dark .fs-dots button.is-on::after { background: #a8cc7e; }
    html.dark .fs-note { color: #6b7280; }
    @media (prefers-reduced-motion: reduce) {
        .fs-card, .fs-dots button::after { transition: none; transform: none !important; }
        .fs-bar { display: none; }
    }
</style>
<script>
(function () {
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function wire(fs) {
        if (fs.dataset.fsOn) return;
        fs.dataset.fsOn = '1';
        var cards = fs.querySelectorAll('[data-fs-card]'), dots = fs.querySelectorAll('[data-fs-dot]'), bar = fs.querySelector('[data-fs-bar]');
        if (cards.length < 2) return;
        var at = 0, holds = {};
        function runBar() {
            if (!bar || still) return;
            bar.classList.remove('is-run');
            void bar.offsetWidth; // restart the fill from empty
            bar.classList.add('is-run');
        }
        function show(i, back) {
            i = (i + cards.length) % cards.length;
            if (i === at) { runBar(); return; }
            fs.classList.toggle('is-back', !!back);
            var old = cards[at];
            old.classList.remove('is-on');
            old.classList.add('is-out');
            old.setAttribute('aria-hidden', 'true');
            setTimeout(function () { old.classList.remove('is-out'); }, 560);
            cards[i].classList.remove('is-out');
            cards[i].classList.add('is-on');
            cards[i].removeAttribute('aria-hidden');
            [].forEach.call(dots, function (d, n) { d.classList.toggle('is-on', n === i); });
            at = i;
            runBar();
        }
        // The bar is the clock: when it is full, the next story.
        if (bar) bar.addEventListener('animationend', function () { show(at + 1, false); });
        function hold(why, on) {
            if (on) holds[why] = 1; else delete holds[why];
            fs.classList.toggle('is-paused', Object.keys(holds).length > 0);
        }
        fs.addEventListener('mouseenter', function () { hold('hover', true); });
        fs.addEventListener('mouseleave', function () { hold('hover', false); });
        fs.addEventListener('focusin', function () { hold('focus', true); });
        fs.addEventListener('focusout', function () { hold('focus', false); });
        document.addEventListener('visibilitychange', function () { hold('tab', document.hidden); });
        [].forEach.call(fs.querySelectorAll('[data-fs-dir]'), function (b) {
            b.addEventListener('click', function () { var d = Number(b.dataset.fsDir); show(at + d, d < 0); });
        });
        [].forEach.call(dots, function (d) {
            d.addEventListener('click', function () { var n = Number(d.dataset.fsDot); show(n, n < at); });
        });
        fs.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') { e.preventDefault(); show(at + 1, false); }
            if (e.key === 'ArrowLeft') { e.preventDefault(); show(at - 1, true); }
        });
        // A swipe sideways changes the story; an up or down swipe still scrolls the page.
        var sx = null, sy = null;
        var stage = fs.querySelector('[data-fs-stage]');
        stage.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; sy = e.touches[0].clientY; hold('touch', true); }, { passive: true });
        stage.addEventListener('touchend', function (e) {
            hold('touch', false);
            if (sx === null) return;
            var dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
            sx = sy = null;
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.3) show(at + (dx < 0 ? 1 : -1), dx > 0);
        });
        // Start the clock only once the stories are on screen.
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (es) {
                es.forEach(function (en) {
                    hold('away', !en.isIntersecting);
                    if (en.isIntersecting && bar && !bar.classList.contains('is-run')) runBar();
                });
            }, { threshold: .35 });
            io.observe(fs);
        } else {
            runBar();
        }
    }
    function all() { [].forEach.call(document.querySelectorAll('[data-fs]'), wire); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
})();
</script>
@endonce
@endif
