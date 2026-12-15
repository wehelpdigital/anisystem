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
     keyboard focus or a hidden tab pauses the bar; a swipe, a dot or the arrow keys change the story by hand (no
     arrow buttons since the owner's "remove the left and right arrow"). With reduced motion there is no bar and no
     turning by itself. Wide cards with the photo, name, crop and place, the yield's number set large, then the words.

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
        <ul class="fs-cards" aria-live="off">
            @foreach ($fsList as $n => $t)
                @php
                    $fsSample = ! empty($t['sample']);
                    $fsPhoto = $fsSample ? ($t['photoUrl'] ?? null) : \App\Support\LandingPage::photoUrl($t['photo'] ?? null);
                    $fsRole = trim((string) ($t['role'] ?? ''));
                    $fsWhere = trim((string) ($t['location'] ?? ''));
                    $fsStars = $fsSample ? 0 : min(5, max(0, (int) ($t['rating'] ?? 0)));
                    // "7.5 tonelada ng palay kada ektarya": the number set large, the words beside it.
                    $fsResult = trim((string) ($t['result'] ?? ''));
                    $fsNum = preg_match('/^([\d][\d.,]*)\s+(.+)$/u', $fsResult, $fsM) ? [$fsM[1], $fsM[2]] : null;
                @endphp
                <li class="fs-card {{ $n === 0 ? 'is-on' : '' }}" data-fs-card aria-roledescription="slide" aria-label="{{ ($n + 1) . ' / ' . count($fsList) }}" @if ($n !== 0) aria-hidden="true" @endif>
                    <span class="fs-mark" aria-hidden="true">“</span>
                    <div class="fs-who">
                        @if ($fsPhoto)
                            <img class="fs-face" src="{{ $fsPhoto }}" alt="{{ $t['name'] }}" loading="lazy" width="144" height="144">
                        @else
                            <span class="fs-face fs-ini" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim((string) $t['name']), 0, 1)) }}</span>
                        @endif
                        <span class="fs-name">
                            <b>{{ $t['name'] }}</b>
                            @if ($fsRole !== '')<small>{{ $fsRole }}</small>@endif
                            @if ($fsWhere !== '')<small class="fs-where"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0113 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/></svg>{{ $fsWhere }}</small>@endif
                        </span>
                    </div>
                    @if ($fsResult !== '')
                        <p class="fs-result">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 17l5-5 4 4 7-8m0 0h-5m5 0v5"/></svg>
                            @if ($fsNum)<span><b>{{ $fsNum[0] }}</b> {{ $fsNum[1] }}</span>@else<span>{{ $fsResult }}</span>@endif
                        </p>
                    @endif
                    @if (trim((string) ($t['quote'] ?? '')) !== '')
                        <blockquote class="fs-quote">{{ trim((string) $t['quote']) }}</blockquote>
                    @endif
                    @if ($fsStars > 0)
                        <span class="fs-stars" role="img" aria-label="{{ $fsStars }} out of 5">{{ str_repeat('★', $fsStars) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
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
    /* overflow-x clip: a card sliding in or out never widens the page; the side margin keeps the cards' shadows. */
    .fs { --fs-ms: 6500ms; margin: 1.6rem -.6rem 0; padding: 0 .6rem; overflow-x: clip; }
    .fs-h { margin: 0 0 .75rem; text-align: center; font-family: var(--font-heading); font-size: 1.1rem; font-weight: 800; color: #14210c; text-wrap: balance; }
    .fs-stage { position: relative; max-width: 36rem; margin: 0 auto; }
    /* Every card in the same cell: the box is as tall as the tallest story, so nothing below it jumps. */
    .fs-cards { display: grid; margin: 0; padding: .25rem .15rem .4rem; list-style: none; touch-action: pan-y; }
    .fs-card { position: relative; overflow: hidden; grid-area: 1 / 1; display: flex; flex-direction: column; gap: .95rem; padding: 1.4rem 1.4rem 1.35rem; border-radius: 1.4rem;
        background: linear-gradient(180deg, #f4f9ec 0, #fff 6.5rem); border: 1px solid #e2ead6; box-shadow: 0 1px 2px rgba(20, 33, 12, .05), 0 18px 36px -20px rgba(20, 33, 12, .32);
        opacity: 0; visibility: hidden; transform: translateX(2.2rem) scale(.98);
        transition: opacity .5s cubic-bezier(.22, 1, .36, 1), transform .55s cubic-bezier(.22, 1, .36, 1), visibility 0s linear .55s; }
    .fs-card.is-on { opacity: 1; visibility: visible; transform: none; transition-delay: 0s; }
    .fs-card.is-out { transform: translateX(-2.2rem) scale(.98); }
    .fs.is-back .fs-card { transform: translateX(-2.2rem) scale(.98); }
    .fs.is-back .fs-card.is-on { transform: none; }
    .fs.is-back .fs-card.is-out { transform: translateX(2.2rem) scale(.98); }
    /* A large quotation mark in the corner, quiet behind the words. */
    .fs-mark { position: absolute; top: -.6rem; right: 1rem; font-family: Georgia, 'Times New Roman', serif; font-size: 6.5rem; line-height: 1; color: #dfeccd; pointer-events: none; }
    .fs-who { position: relative; display: flex; align-items: center; gap: .9rem; }
    .fs-face { flex: none; width: 4.5rem; height: 4.5rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 3px #fff, 0 0 0 5px #b9d796, 0 8px 18px -8px rgba(20, 33, 12, .45); }
    .fs-ini { display: grid; place-items: center; background: #e4efd4; color: #2d5016; font-weight: 900; font-size: 1.6rem; }
    .fs-name { min-width: 0; line-height: 1.3; }
    .fs-name b { display: block; color: #14210c; font-family: var(--font-heading); font-weight: 800; font-size: 1.12rem; }
    .fs-name small { display: block; margin-top: .12rem; color: #4b5a3e; font-size: .84rem; font-weight: 600; }
    .fs-name .fs-where { display: flex; align-items: center; gap: .25rem; color: #6b7a5e; font-weight: 700; }
    .fs-where svg { flex: none; width: .9rem; height: .9rem; color: #4a7c2a; }
    /* The yield is what the eye should land on: its number set large. */
    .fs-result { position: relative; display: flex; align-items: center; gap: .65rem; margin: 0; padding: .75rem .95rem; border-radius: 1rem;
        background: linear-gradient(135deg, #ecfccb, #f7fde8); box-shadow: inset 0 0 0 1px #d9f0b5; color: #1f3a0e; font-weight: 800; font-size: .98rem; line-height: 1.3; }
    .fs-result svg { flex: none; width: 1.6rem; height: 1.6rem; padding: .3rem; border-radius: .6rem; background: #4a7c2a; color: #fff; }
    .fs-result b { font-family: var(--font-heading); font-size: 1.55rem; font-weight: 900; color: #14210c; letter-spacing: -.01em; margin-right: .15rem; }
    .fs-quote { position: relative; margin: 0; padding-left: .9rem; border-left: 3px solid #f5c518; color: #374151; font-size: .98rem; line-height: 1.6; font-weight: 600; }
    .fs-stars { color: #eab308; letter-spacing: .12em; font-size: .95rem; margin-top: auto; }
    /* The timer: fills while a story shows; the next one comes when it is full. */
    .fs-bar { max-width: 36rem; height: .28rem; margin: .55rem auto 0; border-radius: 999px; background: #e3ead9; overflow: hidden; }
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
    html.dark .fs-card { background: linear-gradient(180deg, #16220f 0, #111827 6.5rem); border-color: #1f2937; }
    html.dark .fs-mark { color: #22341a; }
    html.dark .fs-name b { color: #f3f4f6; }
    html.dark .fs-name small, html.dark .fs-name .fs-where { color: #a3b18a; }
    html.dark .fs-result { background: #1c2e10; box-shadow: inset 0 0 0 1px #2e4a1b; color: #d9f99d; }
    html.dark .fs-result b { color: #ecfccb; }
    html.dark .fs-quote { color: #d1d5db; }
    html.dark .fs-face { box-shadow: 0 0 0 3px #111827, 0 0 0 5px #2e4a1b; }
    html.dark .fs-bar { background: #1f2937; }
    html.dark .fs-dots button::after { background: #374151; }
    html.dark .fs-dots button.is-on::after { background: #a8cc7e; }
    html.dark .fs-note { color: #6b7280; }
    /* The smallest phones: a smaller face leaves the name room for one line. */
    @media (max-width: 359px) {
        .fs-card { padding: 1.15rem 1.1rem 1.15rem; }
        .fs-face { width: 3.6rem; height: 3.6rem; }
        .fs-who { gap: .75rem; }
    }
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
