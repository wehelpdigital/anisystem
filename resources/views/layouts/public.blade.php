<!doctype html>
{{-- class="booting": the page's own content stays out of sight until it is
     whole (see partials.boot-veil-css). --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="booting">
<head>
    <meta charset="utf-8">
    {{-- First in the head: some verifiers read only the top of a page. --}}
    @include('partials.site-verification')
    @include('partials.site-analytics')
    @include('partials.boot-veil-css')
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    {{-- Page pinch-zoom is off app-wide, on the owner's ask: the two places
         zoom belongs (the Google map, the image lightbox) implement their own
         and keep working — element handlers still receive their events. The
         meta covers Chrome/Android; Safari ignores it, so its gesture is
         refused by hand, and touch-action drops the browser's double-tap
         zoom while leaving pan and element-level pinch alone. --}}
    <style>html { touch-action: manipulation; }</style>
    {{-- A thin line between the items of every stacked list of points on the public pages (2026-10-29, the owner: "add a
         thin line in between the items ... throughout the public site"). The line takes the text's own colour, faint, so
         it suits a light card and a dark band alike. Cards and chips in a row are left alone. --}}
    <style>
        :is(.avn-way ul, .pr-list, .hw-gets, .sp-cta-list, .hwi-pts, .hp-info-g, .fx-list, .hwx-col ul, .lp-pain, .fz-helps ul, .fz-modal-help ul,
            .hp-info-help ul, .sp-body ul.sp-list, .sp-body ol.sp-list, .fs-list) > li + li,
        .hw-helps-i + .hw-helps-i, .lp-sheet-help div + div, .avn-sheet-help div + div {
            border-top: 1px solid color-mix(in srgb, currentColor 14%, transparent) !important; padding-top: .5rem !important; }
        /* Lists whose bullet is drawn at the top of the item keep it beside the words. */
        .fs-list > li + li::before { top: calc(.62em + .5rem) !important; }
        .hw-helps-i + .hw-helps-i::before, .hp-info-help li + li::before { top: 1rem !important; }
        .lp-sheet-help div + div::before { top: .85rem !important; }
    </style>
    <script>
        document.addEventListener('gesturestart', function (e) { e.preventDefault(); });
        document.addEventListener('gesturechange', function (e) { e.preventDefault(); });
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Enables the scroll-reveal hidden state only when JS is present, with a
         failsafe that shows everything if the JS bundle never boots — so
         content is never stuck invisible. --}}
    <script>
        document.documentElement.classList.add('js');
        (() => {
            const root = document.documentElement, get = (k) => { try { return localStorage.getItem(k); } catch (_) { return null; } };
            // A slow phone (2026-11-26): fewer things move and nothing is blurred (resources/js/calm.js). Chosen in
            // Settings, or judged by what the phone says of itself and by the work it was timed on.
            const lite = get('sm-lite'), n = navigator;
            root.classList.toggle('sm-lite', lite ? lite === '1'
                : (n.deviceMemory || 8) <= 2 || (n.hardwareConcurrency || 8) <= 2 || !!n.connection?.saveData || (parseFloat(get('sm-bench')) || 0) > 45);
        })();
        window.addEventListener('load', function () {
            setTimeout(function () {
                if (!window.__revealBooted) {
                    document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('is-visible'); });
                }
            }, 600);
        });
    </script>
    {{-- A page that writes its whole title (the guides: "... | anee.io") says so. --}}
    @php
        // A page that writes its whole title (the guides) says so; every other
        // page gives its name and the brand follows. Sections are escaped
        // when they are set, so they are printed as they are.
        $pageTitle = trim($__env->yieldContent('title_full'));
        if ($pageTitle === '') {
            $pageTitle = trim($__env->yieldContent('title', 'anee.io'));
            // The brand once: a title that already names anee.io does not repeat it.
            $pageTitle = str_contains(mb_strtolower($pageTitle), 'anee.io') ? $pageTitle : $pageTitle . ' | anee.io';
        }
        // A long title drops the brand at its end rather than run past what a
        // results page shows (2026-10-07 SEO audit; 60 characters since the
        // 2026-10-13 audit): the page's own words matter more.
        if (mb_strlen(html_entity_decode($pageTitle)) > 60 && str_ends_with($pageTitle, ' | anee.io')) {
            $pageTitle = mb_substr($pageTitle, 0, -10);
        }
    @endphp
    <title>{!! $pageTitle !!}</title>
    {{-- The default says the tools first, the price free first (2026-12-07, the owner: crawled copy must not show anee.io only as a records app). --}}
    <meta name="description" content="@yield('meta_description', 'anee.io is the smart farm app for ' . \App\Support\Region::t('farmersOf') . ': When to Plant, NPK Plus, pest finders, satellite crop health and Anee, your smart farm technician. Free.')">
    {{-- Indexable only once the mother app's switch says so (App\Support\Seo). --}}
    <meta name="robots" content="{{ \App\Support\Seo::robots() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=anee">
    @include('partials.fonts')
    {{-- Night mode for guests belongs to the login page alone: the app mirrors
         its theme choice into a cookie so a returning member's login screen
         matches the app they left. The marketing pages are a different
         audience and stay bright whatever that cookie says, so the pre-paint
         is emitted only for views that opt in with
         @section('honours-theme-cookie'). Inline and ahead of the stylesheet
         so dark never flashes white. No cookie means light — guests default
         bright, never the OS preference. --}}
    @hasSection('honours-theme-cookie')
        <script data-theme-prepaint>
            (() => {
                try {
                    if (/(?:^|;\s*)anisystem-theme=dark(?:;|$)/.test(document.cookie)) {
                        document.documentElement.classList.add('dark');
                    }
                } catch (_) {}
            })();
        </script>
    @endif
    <script>window.ANEE_REGION = @json(\App\Support\Region::js());</script>
    {{-- resources/js/public.js: the app's core without the Collab Room's realtime libraries (2026-11-18 PageSpeed). --}}
    @vite(['resources/css/app.css', 'resources/js/public.js'])
    {{-- Google AdSense, only where the free plan carries ads and only for the
         person who sees them (App\Support\Ads): a paid account never loads it. --}}
    @if (\App\Support\Ads::wantsAdsenseScript())
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ \App\Support\Ads::adsenseClient() }}" crossorigin="anonymous"></script>
    @endif
    {{-- The page right after the confirmation link (or a first Google login): the registration is finished, the ads hear it. --}}
    @if (session('signup.done'))
        @include('partials.ad-tags', ['registered' => true])
    @endif
    @stack('head')
    <style>
        /* A drifting decoration or an animation caught midway must never let a
           phone slide the page sideways (2026-11-05: the home page measured 392
           wide on a 390 screen). clip, not hidden: no scroll box, so the sticky
           header still holds. */
        body { overflow-x: clip; }
        /* The phone menu (layouts/public). */
        /* Only the root is locked: a locked body would become the scroll box and
           carry the sticky header away with the page. */
        html.pm-lock { overflow: hidden; }
        /* A blurred header would hold the fixed panel inside itself
           (backdrop-filter makes a containing block), so a phone's is solid. */
        @media (max-width: 1023.98px) { .pm-host { background: #fff !important; -webkit-backdrop-filter: none !important; backdrop-filter: none !important; } }
        .pm-burger { position: relative; width: 2.75rem; height: 2.75rem; margin-right: -.5rem; border-radius: .9rem; display: grid; place-items: center; color: #374151; }
        .pm-burger span { position: absolute; left: .75rem; right: .75rem; height: 2px; border-radius: 2px; background: currentColor;
            transition: transform .28s cubic-bezier(.22,1,.36,1), opacity .2s ease, top .28s cubic-bezier(.22,1,.36,1); }
        .pm-burger span:nth-child(1) { top: .95rem; } .pm-burger span:nth-child(2) { top: 1.34rem; } .pm-burger span:nth-child(3) { top: 1.73rem; }
        .pm-burger.is-open span:nth-child(1) { top: 1.34rem; transform: rotate(45deg); }
        .pm-burger.is-open span:nth-child(2) { opacity: 0; transform: scaleX(.3); }
        .pm-burger.is-open span:nth-child(3) { top: 1.34rem; transform: rotate(-45deg); }
        .pm { position: fixed; left: 0; right: 0; top: 4rem; bottom: 0; z-index: 39; display: flex; flex-direction: column;
            background: linear-gradient(180deg, #fff 0%, #f6faf1 100%); border-top: 1px solid #eef2ea; }
        @media (min-width: 768px) { .pm { top: 5rem; } }
        .pm-in, .pm-out { transition: opacity .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
        .pm-from { opacity: 0; transform: translateY(-.75rem); }
        .pm-to { opacity: 1; transform: none; }
        .pm-scroll { flex: 1; overflow-y: auto; overscroll-behavior: contain; padding: 1rem 1rem 1.25rem; }
        /* One page a row (2026-10-17, the owner: "1 column per row, not 2 columns"). */
        .pm-pages { display: grid; grid-template-columns: minmax(0, 1fr); gap: .5rem; }
        .pm-page { display: flex; align-items: center; gap: .65rem; padding: .85rem .9rem; border-radius: 1rem; background: #fff; border: 1px solid #edf1e8;
            font-weight: 700; color: #1f2937; text-decoration: none; animation: pmRow .36s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i) * 25ms);
            transition: border-color .28s cubic-bezier(.22,1,.36,1), background .28s cubic-bezier(.22,1,.36,1); }
        .pm-page svg { width: 1.25rem; height: 1.25rem; color: #4d7c2a; flex: none; }
        .pm-page .pm-chev { width: 1rem; height: 1rem; color: #9ca3af; }
        .pm-page.is-on { background: #eef6e6; border-color: #cfe3b8; color: #2f5219; }
        .pm-page:active { background: #f3f8ec; }
        .pm-label { margin: 1.25rem .25rem .6rem; font-size: .72rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #4d7c2a; }
        .pm-guides { display: grid; gap: .5rem; }
        .pm-guide { display: flex; align-items: center; gap: .8rem; padding: .8rem .9rem; border-radius: 1rem; background: #fff; border: 1px solid #edf1e8; text-decoration: none;
            animation: pmRow .36s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i) * 25ms); }
        .pm-guide.is-on { border-color: hsl(var(--h) 45% 72%); background: hsl(var(--h) 60% 97%); }
        .pm-guide b { display: block; font-family: var(--font-heading); font-size: .98rem; color: #14210c; }
        .pm-guide small { display: block; font-size: .78rem; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pm-gico { flex: none; width: 2.5rem; height: 2.5rem; border-radius: .8rem; display: grid; place-items: center; color: hsl(var(--h) 60% 30%);
            background: linear-gradient(145deg, hsl(var(--h) 70% 94%), hsl(var(--h) 60% 86%)); }
        .pm-gico svg { width: 1.3rem; height: 1.3rem; }
        .pm-chev { width: 1rem; height: 1rem; margin-left: auto; color: #9ca3af; flex: none; }
        .pm-face { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1.25rem; padding: .7rem .9rem; border-radius: 1rem;
            background: #fff; border: 1px solid #edf1e8; font-size: .85rem; font-weight: 700; color: #4b5563; }
        .pm-foot { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; padding: .85rem 1rem calc(.85rem + env(safe-area-inset-bottom, 0px));
            background: #fff; border-top: 1px solid #eef2ea; box-shadow: 0 -10px 24px -20px rgb(20 33 12 / .45); }
        .pm-foot .btn { width: 100%; justify-content: center; }
        .pm-foot .w-full { grid-column: 1 / -1; }
        /* Try and Ask Anee: the one gold door in the bar and at the top of the phone menu. */
        .ask-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .3rem .8rem .3rem .3rem; border-radius: 999px;
            background: linear-gradient(135deg, #fff6d6, #fde68a); color: #3b2f00 !important; font-weight: 800; box-shadow: 0 0 0 1px #f3d36b inset;
            transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); white-space: nowrap; }
        .ask-pill img { width: 1.6rem; height: 1.6rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 2px #fff; }
        .ask-pill:hover, .ask-pill.is-on { transform: translateY(-1px); box-shadow: 0 0 0 1px #e8bf3a inset, 0 8px 18px -10px rgb(180 130 0 / .7); }
        .pm-ask { display: flex; align-items: center; gap: .8rem; margin-bottom: .75rem; padding: .8rem .9rem; border-radius: 1rem; text-decoration: none;
            background: linear-gradient(135deg, #fff6d6, #fde68a); box-shadow: 0 0 0 1px #f3d36b inset; }
        .pm-ask img { flex: none; width: 2.6rem; height: 2.6rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 2px #fff; }
        .pm-ask b { display: block; font-family: var(--font-heading); font-size: 1rem; color: #3b2f00; }
        .pm-ask small { display: block; font-size: .8rem; color: #6b5300; }
        @media (prefers-reduced-motion: reduce) { .ask-pill { transition: none; } }
        /* A <details> that is closing still says [open] until its height has
           folded away; its icon turns back at the start, not the end. */
        details.is-closing > summary svg { transform: none !important; rotate: none !important; }
        /* Between lg and xl the bar is short of room: the logo is Home, About
           and Contact wait in the footer, and the pill says the short name. */
        @media (max-width: 1279.98px) { .nav-xl { display: none; } .ask-pill .ask-more { display: none; } }
        /* How It Works joined the bar (2026-10-01): below 1440 the logo is Home. */
        @media (max-width: 1439.98px) { .nav-home { display: none; } }
        @media (min-width: 1024px) and (max-width: 1279.98px) { header #pubNav { margin-left: 1.5rem; column-gap: 1.25rem; } }
        #pubNav ~ div .btn { white-space: nowrap; }
        /* The slot grows into the space between the links and the flags and
           centres the pill in it; the links keep their place after the logo. */
        @media (min-width: 1024px) {
            #pubNav { margin-left: 3.5rem; }
            .ask-slot { flex: 1 1 auto; min-width: 0; justify-content: center; padding: 0 .75rem; }
        }
        .ask-pill { font-size: .875rem; }
        /* The wordmark's letters sit in the lower part of the logo (the leaves
           and the dot of the i reach higher), so a logo centred by its box
           reads about 3px low against the links beside it. Lifted by its own
           height's 9%, the letters line up with the menu, the pill and the
           buttons (measured, 2026-10-01). */
        .pub-logo { display: block; flex: none; width: 200px; max-width: none; height: auto; aspect-ratio: 1041 / 160; object-fit: contain; transform: translateY(-9%); }
        .pub-logo-night { display: none; }
        html.dark .pub-logo-night { display: block; }
        html.dark .pub-logo-day:has(+ .pub-logo-night) { display: none; }
        /* The header goes dark with the page it sits on (only the login screens ever turn dark). */
        html.dark .pm-host { background-color: rgb(17 22 14 / .92) !important; border-color: #222b1a !important; }
        html.dark .pm-host button, html.dark .pm-host #pubNav a { color: #e8efe1; }
        @keyframes pmRow { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) {
            .pm-burger span, .pm-in, .pm-out { transition: none; }
            .pm-page, .pm-guide { animation: none; }
        }
    </style>
    @include('partials.face-switch-css')
    {{-- The footer's styles (they sat in the body, which a markup check counts an error). --}}
    <style>
        .pf { background: linear-gradient(180deg, #f6faf1 0%, #eef6e6 100%); border-top: 1px solid #e1edd3; }
        .pf-grid { display: grid; gap: 2rem 1.5rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .pf-grid:not(.has-guides) { grid-template-columns: minmax(0, 1fr); }
        .pf-grid:not(.has-guides) .pf-list { display: flex; flex-wrap: wrap; gap: .4rem 1.4rem; }
        @media (min-width: 1024px) { .pf-grid.has-guides { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 2rem; } }
        .pf-h { display: flex; align-items: center; gap: .5rem; width: 100%; text-align: left; font-family: var(--font-heading); font-weight: 700; font-size: 1rem; color: #14210c; margin-bottom: .9rem; cursor: default; }
        .pf-plus { display: none; }
        .pf-fold { display: grid; grid-template-rows: 1fr; }
        .pf-fold > ul { overflow: hidden; }
        /* A phone folds each column to its heading; a tap opens it. */
        @media (max-width: 639.98px) {
            .pf-grid.has-guides { grid-template-columns: minmax(0, 1fr); gap: 0; }
            .pf-grid.has-guides .pf-col { border-bottom: 1px solid #dfeccf; }
            .pf-grid.has-guides .pf-h { margin: 0; padding: .85rem 0; cursor: pointer; }
            .pf-grid.has-guides .pf-plus { display: block; position: relative; margin-left: auto; width: .9rem; height: .9rem; }
            .pf-grid.has-guides .pf-plus::before, .pf-grid.has-guides .pf-plus::after { content: ""; position: absolute; left: 0; right: 0; top: 50%; height: 2px; margin-top: -1px; border-radius: 2px; background: #3d6823;
                transition: transform .28s cubic-bezier(.22,1,.36,1); }
            .pf-grid.has-guides .pf-plus::after { transform: rotate(90deg); }
            .pf-grid.has-guides .is-open .pf-plus::after { transform: rotate(0); }
            .pf-grid.has-guides .pf-fold { grid-template-rows: 0fr; transition: grid-template-rows .28s cubic-bezier(.22,1,.36,1); }
            .pf-grid.has-guides .is-open .pf-fold { grid-template-rows: 1fr; }
            .pf-grid.has-guides .pf-list { padding-left: 2.4rem; }
            .pf-grid.has-guides .pf-list li:last-child { margin-bottom: 1rem; }
        }
        .pf-h svg { width: 1.9rem; height: 1.9rem; padding: .4rem; border-radius: .65rem; background: #fff; color: #3d6823; box-shadow: 0 1px 0 #d9e9c6, 0 6px 14px -10px rgb(20 33 12 / .5); flex: none; }
        .pf-list { display: grid; gap: .5rem; font-size: .9rem; }
        .pf-list a { color: #4b5563; text-decoration: none; transition: color .28s cubic-bezier(.22,1,.36,1), padding .28s cubic-bezier(.22,1,.36,1); }
        .pf-list a:hover { color: #3d6823; padding-left: .2rem; }
        /* A thumb's height on a phone: the links were 20 px tall. */
        @media (max-width: 767.98px) { .pf-list a { display: inline-block; padding-block: .45rem; } .pf-list { gap: 0; } .fo-list a { display: inline-block; padding-block: .35rem; } .fo-list { gap: .1rem; } }
        .pf-list .pf-all { font-weight: 800; color: #3d6823; }
        @media (prefers-reduced-motion: reduce) { .pf-list a, .pf-fold, .pf-plus::before, .pf-plus::after { transition: none !important; } }
        /* Our tech ecosystem, in the footer (2026-10-07): each mark in one
           plain colour, brighter on hover; the house curve. */
        .te { margin-top: 1.4rem; padding-top: 1.2rem; border-top: 1px solid rgb(255 255 255 / .08); }
        .te-h { font-size: .72rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #f5c518; }
        .te-p { margin-top: .45rem; font-size: .8rem; line-height: 1.6; color: #9ca3af; }
        .te-list { margin-top: .8rem; display: flex; flex-wrap: wrap; gap: .4rem; }
        .te-list li { display: inline-flex; align-items: center; gap: .45rem; padding: .38rem .7rem; border-radius: 999px; font-size: .76rem; font-weight: 700; color: #d1d5db;
            background: rgb(255 255 255 / .05); border: 1px solid rgb(255 255 255 / .08); transition: color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), background-color .28s cubic-bezier(.22,1,.36,1); }
        .te-list li:hover { color: #fff; border-color: rgb(255 255 255 / .22); background: rgb(255 255 255 / .09); }
        .te-mark { flex: none; width: 1rem; height: 1rem; background: currentColor; -webkit-mask: var(--m) center / contain no-repeat; mask: var(--m) center / contain no-repeat; }
        .te-fine { margin-top: .6rem; font-size: .74rem; color: #6b7280; }
        @media (prefers-reduced-motion: reduce) { .te-list li { transition: none; } }
        @media (min-width: 768px) { .fo-grid { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 3rem; } }
        .fo-side { display: grid; gap: 1.6rem; align-content: start; }
        .fo-h { margin-bottom: .7rem; font-weight: 700; color: #fff; }
        .fo-list { display: grid; gap: .45rem; font-size: .86rem; color: #9ca3af; }
        .fo-list a { color: #9ca3af; text-decoration: none; transition: color .28s cubic-bezier(.22,1,.36,1); }
        .fo-list a:hover { color: #f5c518; }
        /* Follow anee.io (2026-12-09): one pill per profile, a thumb tall; the icon takes its own colour on hover. */
        .fo-social { display: flex; flex-wrap: wrap; gap: .5rem; }
        .fo-social a { display: inline-flex; align-items: center; gap: .5rem; min-height: 2.75rem; padding: 0 .95rem 0 .8rem; border-radius: 999px; font-size: .84rem; font-weight: 700; color: #d1d5db; text-decoration: none;
            background: rgb(255 255 255 / .05); border: 1px solid rgb(255 255 255 / .1);
            transition: color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), background-color .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
        .fo-social svg { flex: none; width: 1.15rem; height: 1.15rem; transition: color .28s cubic-bezier(.22,1,.36,1); }
        .fo-social a:hover, .fo-social a:focus-visible { color: #fff; border-color: rgb(255 255 255 / .24); background: rgb(255 255 255 / .09); transform: translateY(-1px); }
        .fo-social a.is-youtube:hover svg { color: #ff3b30; } .fo-social a.is-facebook:hover svg, .fo-social a.is-group:hover svg { color: #4b8ff7; } .fo-social a.is-linkedin:hover svg { color: #3b8ede; }
        @media (prefers-reduced-motion: reduce) { .fo-social a, .fo-social svg { transition: none; } .fo-social a:hover { transform: none; } }
        /* Two columns even on a phone: one long list was a screen of links. */
        .fo-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.2rem; }
        @media (min-width: 480px) { .fo-two { gap: 1.4rem; } }
        @media (max-width: 479.98px) { .fo-two .fo-list { font-size: .8rem; gap: .5rem; } .fo-two .fo-h { font-size: .95rem; } }
        .fo-note { font-size: .72rem; line-height: 1.5; color: #6b7280; }
        /* Night, on the pages that wear the app's theme (2026-11-03, the owner:
           the footer's logos and words could not be read). The app's night
           palette turns bg-gray-900 near white, which put the white logo, the
           headings and the tech marks on white. The footer is a dark band by
           day already, so it keeps its day greys on a deeper ground; the light
           band of links above it goes dark with the page, as the header does. */
        html.dark .pub-foot { --color-gray-300: #d1d5db; --color-gray-400: #9ca3af; --color-gray-500: #6b7280; --color-gray-800: #1f2937; --color-gray-900: #0b0e09; border-top: 1px solid #1c2416; }
        html.dark .pf { background: linear-gradient(180deg, #161c13 0%, #11160e 100%); border-top-color: #222b1a; }
        html.dark .pf-h { color: #e8efe1; }
        html.dark .pf-h svg { background: #1c2416; color: #a5c97e; box-shadow: 0 0 0 1px #2b3a1c; }
        html.dark .pf-list a { color: #c3cdb8; }
        html.dark .pf-list a:hover, html.dark .pf-list .pf-all { color: #a5d382; }
        html.dark .pf-grid.has-guides .pf-col { border-bottom-color: #222b1a; }
        html.dark .pf-grid.has-guides .pf-plus::before, html.dark .pf-grid.has-guides .pf-plus::after { background: #a5c97e; }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-white">

    {{-- Shown whole or not at all, the same as inside the app. --}}
    @include('partials.boot-veil', ['fast' => true])

    {{-- Header. The full bar starts at lg: between md and lg the six links
         and three buttons did not fit and the page scrolled sideways. A page
         that sets @section('noHeader') goes without it: the ads landing
         page, where every way out of the offer is a lost signup. --}}
    @sectionMissing('noHeader')
    <header class="pm-host sticky top-0 z-40 bg-white/90 backdrop-blur border-b border-gray-100" x-data="{ open: false }"
            x-effect="document.documentElement.classList.toggle('pm-lock', open)" @keydown.escape.window="open = false">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="flex items-center justify-between h-16 md:h-20">
                <a href="{{ route('home') }}" class="flex items-center shrink-0">
                    <img src="{{ asset('images/logo-600.webp') }}?v=anee2" srcset="{{ asset('images/logo-400.webp') }}?v=anee2 400w, {{ asset('images/logo-600.webp') }}?v=anee2 600w" sizes="200px" alt="anee.io" title="anee.io" class="pub-logo pub-logo-day" width="600" height="92" decoding="async">
                    {{-- Night (the login page honours the app's theme cookie, 2026-10-15): the white logo. --}}
                    @hasSection('honours-theme-cookie')
                        <img src="{{ asset('images/site/logo-white-520.webp') }}?v=anee2" alt="anee.io" title="anee.io" class="pub-logo pub-logo-night" width="520" height="80" decoding="async">
                    @endif
                </a>

                <nav id="pubNav" class="hidden lg:flex items-center gap-7 text-sm font-semibold text-gray-700">
                    <a href="{{ route('home') }}" class="nav-xl nav-home hover:text-brand-600 {{ request()->routeIs('home', 'ph.home') ? 'text-brand-700' : '' }}">Home</a>
                    {{-- How It Works, with Features under it (2026-10-01). The words themselves still open the steps. --}}
                    <div class="relative" x-data="{ h: false }" @mouseenter="h = true" @mouseleave="h = false" @focusin="h = true" @focusout="h = $el.contains($event.relatedTarget)">
                        <a href="{{ route('how') }}" class="inline-flex items-center gap-1 whitespace-nowrap hover:text-brand-600 {{ request()->routeIs('how', 'ph.how', 'how.why', 'ph.how.why', 'how.vs', 'ph.how.vs', 'how.auto', 'ph.how.auto', 'how.easy', 'ph.how.easy', 'best.app', 'ph.best.app', 'best.software', 'ph.best.software', 'farm.management', 'ph.farm.management', 'sea.app', 'ph.sea.app', 'sea.software', 'ph.sea.software', 'yield.guide', 'ph.yield.guide', 'best.farming', 'ph.best.farming', 'app.questions', 'ph.app.questions', 'yield.app', 'ph.yield.app', 'features', 'ph.features', 'site.features.show') ? 'text-brand-700' : '' }}" :aria-expanded="h">
                            How It Works
                            <svg class="w-3.5 h-3.5 transition-transform duration-300" :class="h && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </a>
                        <div x-show="h" x-cloak x-transition.opacity.duration.200ms class="absolute left-1/2 -translate-x-1/2 top-full pt-3 w-72">
                            <div class="rounded-2xl bg-white shadow-card-lg ring-1 ring-black/5 p-2">
                                <a href="{{ route('how') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('how', 'ph.how') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">How It Works</span>
                                    <span class="block text-xs font-medium text-gray-500">{{ \App\Support\HowItWorks::stepWord(true) }} steps, with Anee at every one</span>
                                </a>
                                <a href="{{ route('how.why') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('how.why', 'ph.how.why') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Why Anee</span>
                                    <span class="block text-xs font-medium text-gray-500">Why her answers fit your own farm</span>
                                </a>
                                <a href="{{ route('how.vs') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('how.vs', 'ph.how.vs') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Anee vs Now</span>
                                    <span class="block text-xs font-medium text-gray-500">Your farm today, and with Anee</span>
                                </a>
                                <a href="{{ route('how.auto') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('how.auto', 'ph.how.auto') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Anee Auto</span>
                                    <span class="block text-xs font-medium text-gray-500">Your whole season, planned for you</span>
                                </a>
                                <a href="{{ route('how.easy') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('how.easy', 'ph.how.easy') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Easy to Use</span>
                                    <span class="block text-xs font-medium text-gray-500">Made by Filipino farmers, for Filipino farmers</span>
                                </a>
                                {{-- The tools first (2026-12-02): the yield guide and the farming app, before the management pages. --}}
                                <a href="{{ route('yield.guide') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('yield.guide', 'ph.yield.guide') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Increase Farm Yield</span>
                                    <span class="block text-xs font-medium text-gray-500">Ten steps, each with the tool that does it</span>
                                </a>
                                <a href="{{ route('yield.app') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('yield.app', 'ph.yield.app') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">App to Increase Yield</span>
                                    <span class="block text-xs font-medium text-gray-500">The top apps for a bigger harvest, ranked</span>
                                </a>
                                <a href="{{ route('best.farming') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('best.farming', 'ph.best.farming') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Farming App</span>
                                    <span class="block text-xs font-medium text-gray-500">The tools that grow a bigger harvest</span>
                                </a>
                                <a href="{{ route('app.questions') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('app.questions', 'ph.app.questions') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Farm App Questions</span>
                                    <span class="block text-xs font-medium text-gray-500">Which app to use, and why, answered</span>
                                </a>
                                <a href="{{ route('best.app') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('best.app', 'ph.best.app') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Farm Management App</span>
                                    <span class="block text-xs font-medium text-gray-500">Why farms here choose anee.io</span>
                                </a>
                                <a href="{{ route('best.software') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('best.software', 'ph.best.software') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Farm Management Software</span>
                                    <span class="block text-xs font-medium text-gray-500">One system for the season, stock, crew and money</span>
                                </a>
                                <a href="{{ route('features') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('features', 'ph.features', 'site.features.show') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Features</span>
                                    <span class="block text-xs font-medium text-gray-500">Every tool your farm runs on</span>
                                </a>
                            </div>
                        </div>
                    </div>
                    {{-- The guides, the problems and the blog, behind one word (the /ph face's: they are written for Philippine farms). --}}
                    @if (\App\Support\Region::ph())
                    <div class="relative" x-data="{ g: false }" @mouseenter="g = true" @mouseleave="g = false">
                        <button type="button" class="inline-flex items-center gap-1 hover:text-brand-600 {{ request()->routeIs('site.*') ? 'text-brand-700' : '' }}" @click="g = !g" :aria-expanded="g">
                            Guides
                            <svg class="w-3.5 h-3.5 transition-transform duration-300" :class="g && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </button>
                        <div x-show="g" x-cloak x-transition.opacity.duration.200ms class="absolute left-1/2 -translate-x-1/2 top-full pt-3 w-72">
                            <div class="rounded-2xl bg-white shadow-card-lg ring-1 ring-black/5 p-2">
                                @foreach ([['crops', 'Crop guides', 'Palay, mais, gulay, coconut, banana'], ['how-to-plant', 'How to plant', 'Every crop the traditional way, step by step'], ['crop-varieties', 'Crop varieties', 'Rice, corn, vegetables, root crops, fruit trees'], ['land-preparation', 'Land preparation', 'Per crop, and for sodic, acid and saline soil'], ['pests', 'Crop pests', 'Insects, kuhol, rats and birds on every crop'], ['diseases', 'Crop diseases', 'Fungi, bacteria and viruses on every crop'], ['weeds', 'Weeds and grasses', 'Grasses, sedges, broadleaves and their control'], ['nutrients', 'Nutrients', 'What each nutrient does and when crops need it'], ['nutrient-deficiencies', 'Nutrient deficiencies', 'Yellow or burnt leaves, and the fertilizer that fixes them'], ['blog', 'Latest in Agriculture', 'Farm news roundups, prices, fertilizer, farm words']] as [$sec, $lab, $sub])
                                    <a href="{{ url('/' . $sec) }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50">
                                        <span class="block text-sm font-bold text-gray-900">{{ $lab }}</span>
                                        <span class="block text-xs font-medium text-gray-500">{{ $sub }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @endif
                    {{-- Pricing, and under it the side by side table (2026-10-01). The word itself still opens the plans. --}}
                    <div class="relative" x-data="{ p: false }" @mouseenter="p = true" @mouseleave="p = false" @focusin="p = true" @focusout="p = $el.contains($event.relatedTarget)">
                        <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1 hover:text-brand-600 {{ request()->routeIs('pricing', 'ph.pricing', 'pricing.compare', 'ph.pricing.compare') ? 'text-brand-700' : '' }}" :aria-expanded="p">
                            Pricing
                            <svg class="w-3.5 h-3.5 transition-transform duration-300" :class="p && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </a>
                        <div x-show="p" x-cloak x-transition.opacity.duration.200ms class="absolute left-1/2 -translate-x-1/2 top-full pt-3 w-72">
                            <div class="rounded-2xl bg-white shadow-card-lg ring-1 ring-black/5 p-2">
                                <a href="{{ route('pricing') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('pricing', 'ph.pricing') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Plans and prices</span>
                                    <span class="block text-xs font-medium text-gray-500">Libre is free forever</span>
                                </a>
                                <a href="{{ route('pricing.compare') }}" class="block rounded-xl px-3 py-2.5 hover:bg-brand-50 {{ request()->routeIs('pricing.compare', 'ph.pricing.compare') ? 'bg-brand-50' : '' }}">
                                    <span class="block text-sm font-bold text-gray-900">Compare plans</span>
                                    <span class="block text-xs font-medium text-gray-500">Every plan side by side</span>
                                </a>
                            </div>
                        </div>
                    </div>
                    <a href="{{ route('about') }}" class="nav-xl hover:text-brand-600 {{ request()->routeIs('about', 'ph.about') ? 'text-brand-700' : '' }}">About</a>
                    <a href="{{ route('contact') }}" class="nav-xl hover:text-brand-600 {{ request()->routeIs('contact', 'ph.contact') ? 'text-brand-700' : '' }}">Contact</a>
                </nav>

                {{-- The featured door: one free question for Anee (AskAneeController).
                     Its own slot, taking the room between the last link and the
                     flags, so the pill stands in the middle of that gap. --}}
                <div class="ask-slot hidden lg:flex">
                    <a href="{{ url('/ask-anee') }}" class="ask-pill {{ request()->routeIs('ask.*') ? 'is-on' : '' }}">
                        <img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="" aria-hidden="true" loading="lazy">
                        <span><span class="ask-more">Try and </span>Ask Anee</span>
                    </a>
                </div>

                <div class="hidden lg:flex items-center gap-3">
                    @include('partials.face-switch')
                    @auth
                        <a href="{{ route('app.dashboard') }}" class="btn btn-accent btn-sm">Open My App</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Log In</a>
                        <a href="{{ route('signup') }}" class="btn btn-accent btn-sm">Get Started</a>
                    @endauth
                </div>

                {{-- Three bars that fold into a cross. --}}
                <button type="button" class="pm-burger lg:hidden" :class="open && 'is-open'" @click="open = !open" :aria-expanded="open" aria-controls="pmPanel" aria-label="Menu">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>

        {{-- The phone menu: a panel under the header, over the page. --}}
        @php
            $pmPages = [
                ['home', 'Home', 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10'],
                ['how', 'How It Works', 'M6 21a2 2 0 100-4 2 2 0 000 4zM18 7a2 2 0 100-4 2 2 0 000 4zM6 17V11a4 4 0 014-4h6M18 7v6a4 4 0 01-4 4H8'],
                ['how.why', 'Why Anee', 'M12 3l9 5-9 5-9-5 9-5zM3 12l9 5 9-5M3 16l9 5 9-5'],
                ['how.vs', 'Anee vs Now', 'M7 16V4m0 0L3 8m4-4l4 4M17 8v12m0 0l4-4m-4 4l-4-4'],
                ['how.auto', 'Anee Auto', 'M12 8v4l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['how.easy', 'Easy to Use', 'M14 10h4.8a2 2 0 011.9 2.6l-2.4 7A2 2 0 0116.4 21H9a2 2 0 01-2-2v-8.4a2 2 0 01.6-1.4l4.2-4.2a1.5 1.5 0 012.5 1.2L14 10zM3 11h3v10H3z'],
                ['yield.guide', 'Increase Farm Yield', 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
                ['yield.app', 'App to Increase Yield', 'M3 17l6-6 4 4 8-8M15 7h6v6'],
                ['best.farming', 'Farming App', 'M9 3h6m-5 0v5.5L4.6 17.4A2.4 2.4 0 006.7 21h10.6a2.4 2.4 0 002.1-3.6L14 8.5V3M7.5 14h9'],
                ['app.questions', 'Farm App Questions', 'M8.2 9a4 4 0 017.6 1.5c0 2.5-3.8 3-3.8 5.5M12 19h.01'],
                ['best.app', 'Farm Management App', 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z'],
                ['best.software', 'Farm Management Software', 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                ['features', 'Features', 'M4 5h6v6H4zM14 5h6v6h-6zM4 15h6v4H4zM14 15h6v4h-6z'],
                ['pricing', 'Pricing', 'M7 7h.01M3 12l9-9h8v8l-9 9-8-8z'],
                ['pricing.compare', 'Compare plans', 'M9 17V7m0 10H5a2 2 0 01-2-2V9a2 2 0 012-2h4m0 10h6m-6-10h6m0 10V7m0 10h4a2 2 0 002-2V9a2 2 0 00-2-2h-4'],
                ['about', 'About', 'M12 11v6m0-10h.01M12 21a9 9 0 110-18 9 9 0 010 18z'],
                ['tutorial', 'Tutorial', 'M15 10l4.6-2.3A1 1 0 0121 8.6v6.8a1 1 0 01-1.4.9L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z'],
                ['contact', 'Contact', 'M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
            ];
            $pmGuides = [
                ['crops', 'Crop guides', 'Palay, mais, gulay, coconut, banana', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z', 100],
                ['how-to-plant', 'How to plant', 'Every crop, step by step', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7zM5 21h14', 75],
                ['crop-varieties', 'Crop varieties', 'Rice, corn, vegetables, fruit trees', 'M12 21V9m0 0c-2.5-3-5.5-3.5-8-3 .5 3 3 5.5 8 3zm0 0c2.5-3 5.5-3.5 8-3-.5 3-3 5.5-8 3zM12 9V3', 45],
                ['land-preparation', 'Land preparation', 'Per crop and per soil', 'M3 17l4-4 4 4 4-6 6 6M3 21h18M12 3v4m-4-2l1.5 1.5M16 5l-1.5 1.5', 60],
                ['pests', 'Crop pests', 'Insects, kuhol, rats and birds', 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', 30],
                ['diseases', 'Crop diseases', 'Fungi, bacteria and viruses', 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3zM9 12l2 2 4-4', 0],
                ['weeds', 'Weeds and grasses', 'Grasses, sedges and broadleaves', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z', 80],
                ['nutrients', 'Nutrients', 'What each one does, crop by crop', 'M9 3h6m-5 0v5.5L4.6 18a2 2 0 001.8 3h11.2a2 2 0 001.8-3L14 8.5V3M7 14h10', 95],
                ['nutrient-deficiencies', 'Nutrient deficiencies', 'Yellow leaves and their fertilizer', 'M7 20c0-7 4-13 13-15-1 9-6 14-13 15zm0 0c2-4 5-7 9-10M5 9a2 2 0 104 0c0-1.5-2-4-2-4s-2 2.5-2 4z', 52],
                ['blog', 'Latest in Agriculture', 'Farm news, prices, fertilizer, farm words', 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z', 150],
            ];
        @endphp
        <div id="pmPanel" class="pm lg:hidden" x-show="open" x-cloak
             x-transition:enter="pm-in" x-transition:enter-start="pm-from" x-transition:enter-end="pm-to"
             x-transition:leave="pm-out" x-transition:leave-start="pm-to" x-transition:leave-end="pm-from">
            <div class="pm-scroll">
                <a href="{{ url('/ask-anee') }}" class="pm-ask" style="--i: 0">
                    <img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="" aria-hidden="true" loading="lazy">
                    <span class="min-w-0">
                        <b>Try and Ask Anee</b>
                        <small>Ask one farming question for free</small>
                    </span>
                    <svg class="pm-chev" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </a>
                <nav class="pm-pages" aria-label="Pages">
                    @foreach ($pmPages as $i => [$r, $label, $icon])
                        @php $on = request()->routeIs($r, 'ph.' . $r) || ($r === 'features' && request()->routeIs('site.features.show')); @endphp
                        <a href="{{ route($r) }}" class="pm-page {{ $on ? 'is-on' : '' }}" style="--i: {{ $i }}">
                            <svg fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                            <span>{{ $label }}</span>
                            <svg class="pm-chev" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </a>
                    @endforeach
                </nav>

                @if (\App\Support\Region::ph())
                    <p class="pm-label">Free farm guides</p>
                    <div class="pm-guides">
                        @foreach ($pmGuides as $i => [$sec, $lab, $sub, $icon, $hue])
                            <a href="{{ url('/' . $sec) }}" class="pm-guide {{ request()->is($sec, $sec . '/*') ? 'is-on' : '' }}" style="--h: {{ $hue }}; --i: {{ $i + 6 }}">
                                <span class="pm-gico"><svg fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg></span>
                                <span class="min-w-0">
                                    <b>{{ $lab }}</b>
                                    <small>{{ $sub }}</small>
                                </span>
                                <svg class="pm-chev" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="pm-face">
                    <span>Where you farm</span>
                    @include('partials.face-switch')
                </div>
            </div>
            <div class="pm-foot">
                @auth
                    <a href="{{ route('app.dashboard') }}" class="btn btn-accent w-full">Open My App</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline">Log In</a>
                    <a href="{{ route('signup') }}" class="btn btn-accent">Get Started</a>
                @endauth
            </div>
        </div>
    </header>
    @endif

    <main class="grow">
        @yield('content')
    </main>

    {{-- Footer --}}
    {{-- The pre footer: every door on the site in one light band, so the
         dark footer under it only has to say who we are. The guide columns
         are the /ph face's (they are written for Philippine farms). --}}
    @php
        $footLinks = \App\Support\Region::ph() ? \App\Support\SitePages::footerLinks() : [];
        $footCols = array_filter([['crops', 'Crop guides', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z'], ['pests', 'Crop pests', 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z'], ['weeds', 'Weeds and grasses', 'M12 21v-9m0 0C12 7 8 5 4 5c0 4 3 7 8 7zm0 0c0-4 3-7 8-7 0 4-4 7-8 7z'], ['blog', 'Latest in Agriculture', 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z']], fn ($c) => ! empty($footLinks[$c[0]]));
    @endphp
    {{-- A page that sets @section('slimFooter') (the ads landing page, 2026-10-28) goes without the band of site links
         and the newsrooms: a page built for one sign up keeps its exits to the legal links. --}}
    @sectionMissing('slimFooter')
    <section class="pf" aria-label="Site links">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-12 sm:py-14">
            <div class="pf-grid {{ $footCols ? 'has-guides' : '' }}">
                <div class="pf-col" x-data="{ o: false }" :class="o && 'is-open'">
                    <button type="button" class="pf-h" @click="o = !o" :aria-expanded="o"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg><span>Quick links</span><i class="pf-plus" aria-hidden="true"></i></button>
                    <div class="pf-fold"><ul class="pf-list">
                        <li><a href="{{ route('how') }}">How it works</a></li>
                        <li><a href="{{ route('how.why') }}">Why Anee</a></li>
                        <li><a href="{{ route('how.vs') }}">Anee vs Now</a></li>
                        <li><a href="{{ route('how.auto') }}">Anee Auto</a></li>
                        <li><a href="{{ route('how.easy') }}">Easy to use</a></li>
                        <li><a href="{{ route('yield.guide') }}">How to increase farm yield in the Philippines</a></li>
                        <li><a href="{{ route('yield.app') }}">Best app to increase yield</a></li>
                        <li><a href="{{ route('best.farming') }}">Best farming app in the Philippines</a></li>
                        <li><a href="{{ route('app.questions') }}">Farm app questions, answered</a></li>
                        <li><a href="{{ route('best.app') }}">Best farm management app in the Philippines</a></li>
                        <li><a href="{{ route('best.software') }}">Best farm management software in the Philippines</a></li>
                        <li><a href="{{ route('farm.management') }}">Farm management in the Philippines</a></li>
                        <li><a href="{{ route('sea.app') }}">Top farming management app in Southeast Asia</a></li>
                        <li><a href="{{ route('sea.software') }}">Best farming management software in Southeast Asia</a></li>
                        <li><a href="{{ route('features') }}">Features</a></li>
                        <li><a href="{{ url('/ask-anee') }}">Ask Anee for free</a></li>
                        <li><a href="{{ url('/questions') }}">Farmers' questions</a></li>
                        <li><a href="{{ route('pricing') }}">Pricing</a></li>
                        <li><a href="{{ route('pricing.compare') }}">Compare plans</a></li>
                        <li><a href="{{ route('about') }}">About anee.io</a></li>
                        <li><a href="{{ route('tutorial') }}">Tutorial</a></li>
                        <li><a href="{{ route('contact') }}">Contact us</a></li>
                        <li><a href="{{ route('signup') }}">Create an account</a></li>
                        <li><a href="{{ route('login') }}">Log in</a></li>
                    </ul></div>
                </div>
                @foreach ($footCols as [$sec, $lab, $icon])
                    <div class="pf-col" x-data="{ o: false }" :class="o && 'is-open'">
                        <button type="button" class="pf-h" @click="o = !o" :aria-expanded="o"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg><span>{{ $lab }}</span><i class="pf-plus" aria-hidden="true"></i></button>
                        <div class="pf-fold"><ul class="pf-list">
                            @foreach ($footLinks[$sec] as $l)<li><a href="{{ $l['url'] }}">{{ $l['label'] }}</a></li>@endforeach
                            <li><a href="{{ url('/' . $sec) }}" class="pf-all">See all {{ strtolower($lab) === 'latest in agriculture' ? 'the latest' : strtolower($lab) }} ›</a></li>
                        </ul></div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <footer class="pub-foot bg-gray-900 text-gray-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-10 grid gap-8 items-start fo-grid">
            <div class="max-w-xl">
                {{-- Its own shape at any width: a squeezed column used to
                     stretch the wordmark sideways. --}}
                <img src="{{ asset('images/site/logo-white-520.webp') }}?v=anee2" alt="anee.io" title="anee.io" width="520" height="80" loading="lazy" decoding="async" class="block h-8 w-auto max-w-full object-contain object-left mb-4">
                <p class="text-sm leading-relaxed text-gray-400">
                    anee.io is the smart farm app that helps {{ \App\Support\Region::t('farmersOf') }} grow a bigger harvest: When to Plant, Variety Ranking,
                    the NPK Plus calculator, the pest and disease finders, the field seen from space and Anee, your smart farm technician,
                    with the cropping calendar, every {{ \App\Support\Region::ph() ? 'peso' : 'dollar' }} and the workers in one place. Built by farm technicians, for farms that last.
                </p>
                {{-- Our tech ecosystem (2026-10-07): what anee.io is built on.
                     Marks are shown as their owners publish them, in one
                     plain colour, never altered; a source with no published
                     mark (or one whose mark may not be used, like NASA's) is
                     named in words. --}}
                @php
                    $teMarks = [
                        // What anee.io is built on (owner, 2026-10-07).
                        ['Anthropic', 'anthropic', 'Claude, by Anthropic: one of the AI models Anee can think with'],
                        ['Google Gemini', 'googlegemini', 'Anee thinks with Gemini, by Google'],
                        ['Google Maps Platform', 'googlemaps', 'Maps, places and drawing your fields'],
                        ['Microsoft Planetary Computer', null, 'The Sentinel pictures Satellite Analysis reads'],
                        ['Copernicus Sentinel', null, 'European Space Agency satellites: Sentinel 2 pictures and Sentinel 1 radar'],
                        ['NASA GIBS', null, 'Himawari 9 cloud imagery, through NASA Global Imagery Browse Services'],
                        ['Open-Meteo', null, 'Weather forecasts and climate history'],
                        ['OpenWeather', null, 'Live rain, cloud and wind layers'],
                        ['RainViewer', null, 'Rain radar'],
                        ['GDACS', null, 'Typhoon tracks, from the Global Disaster Alert and Coordination System'],
                        ['ISRIC SoilGrids', null, 'Soil maps'],
                        ['OpenStreetMap', 'openstreetmap', 'Place search'],
                        ['Pusher', 'pusher', 'Live updates: team chat, the whiteboard and the board as it changes'],
                        ['LiveKit', 'livekit', 'Live video calls and cameras in the Collab Room'],
                        ['Cloudflare', 'cloudflare', 'A fast, safe connection'],
                        ['Laravel Cloud', 'laravel', 'Where anee.io runs: the Laravel framework on Laravel Cloud'],
                    ];
                @endphp
                <div class="te">
                    <h2 class="te-h">Our tech ecosystem</h2>
                    <p class="te-p">anee.io is built on the core, industry standard technology trusted by leading apps and research agencies: AI from Anthropic and Google, maps from Google, satellites from the European Space Agency and NASA read through Microsoft Planetary Computer, weather from Open-Meteo and OpenWeather, and live chat and video calls from Pusher and LiveKit.</p>
                    <ul class="te-list">
                        @foreach ($teMarks as [$teName, $teIcon, $teWhat])
                            <li title="{{ $teWhat }}">
                                @if ($teIcon)
                                    <span class="te-mark" style="--m: url('{{ asset('images/tech/' . $teIcon . '.svg') }}')" aria-hidden="true"></span>
                                @endif
                                <span>{{ $teName }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="te-fine">Names and marks belong to their owners and are shown to say what anee.io uses. It does not mean they endorse anee.io.</p>
                </div>
            </div>
            {{-- The right column (2026-10-07): how to reach us, then the
                 agencies a Filipino farmer leans on and the newsrooms the
                 Latest in Agriculture roundups read. --}}
            @php
                $ftNews = [
                    ['Philippine News Agency', 'https://www.pna.gov.ph'],
                    ['Inquirer', 'https://www.inquirer.net'],
                    ['GMA News', 'https://www.gmanetwork.com/news'],
                    ['Philstar', 'https://www.philstar.com'],
                    ['Rappler', 'https://www.rappler.com'],
                    ['ABS CBN News', 'https://www.abs-cbn.com/news'],
                    ['Daily Tribune', 'https://tribune.net.ph'],
                    ['The Manila Times', 'https://www.manilatimes.net'],
                    ['BusinessWorld', 'https://www.bworldonline.com'],
                ];
            @endphp
            <div class="fo-side">
                <div>
                    <h2 class="fo-h">Contact</h2>
                    <ul class="fo-list">
                        <li><a href="mailto:support@anee.io">support@anee.io</a></li>
                        <li>Philippines</li>
                    </ul>
                </div>
                {{-- Where anee.io lives off the site (2026-12-09): plain links a crawler follows, the same list as the
                     Organization's sameAs (App\Support\SocialLinks). rel="me" says the profile is ours; the group is
                     a community, so it is a plain link. --}}
                @php
                    $soIcons = [
                        'youtube' => '<path fill="currentColor" d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4a2.5 2.5 0 0 0-1.8 1.8C2 8.8 2 12 2 12s0 3.2.4 4.8a2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8c.4-1.6.4-4.8.4-4.8s0-3.2-.4-4.8zM10 15V9l5.2 3L10 15z"/>',
                        'facebook' => '<path fill="currentColor" d="M22 12a10 10 0 1 0-11.6 9.9v-7H7.9V12h2.5V9.8c0-2.5 1.5-3.9 3.8-3.9 1.1 0 2.2.2 2.2.2v2.5h-1.2c-1.2 0-1.6.8-1.6 1.6V12h2.8l-.4 2.9h-2.4v7A10 10 0 0 0 22 12z"/>',
                        'linkedin' => '<path fill="currentColor" d="M20.4 2H3.6C2.7 2 2 2.7 2 3.6v16.8c0 .9.7 1.6 1.6 1.6h16.8c.9 0 1.6-.7 1.6-1.6V3.6c0-.9-.7-1.6-1.6-1.6zM8 19H5V9.5h3V19zM6.5 8.2a1.75 1.75 0 1 1 0-3.5 1.75 1.75 0 0 1 0 3.5zM19 19h-3v-4.6c0-1.1 0-2.5-1.5-2.5s-1.7 1.2-1.7 2.4V19h-3V9.5h2.9v1.3c.4-.8 1.4-1.6 2.9-1.6 3.1 0 3.4 2 3.4 4.7V19z"/>',
                        'group' => '<g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="3.2"/><path d="M3 19.5c0-3.3 2.7-5.6 6-5.6s6 2.3 6 5.6"/><path d="M15.5 5a3.1 3.1 0 0 1 0 6M17.8 14.2c1.9.8 3.2 2.6 3.2 5.3"/></g>',
                    ];
                @endphp
                <div>
                    <h2 class="fo-h">Follow anee.io</h2>
                    <ul class="fo-social">
                        @foreach (\App\Support\SocialLinks::all() as $soKey => [$soName, $soUrl])
                            <li><a href="{{ $soUrl }}" class="is-{{ $soKey }}" target="_blank" rel="{{ $soKey === 'group' ? 'noopener' : 'me noopener' }}"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $soIcons[$soKey] !!}</svg><span>{{ $soName }}</span></a></li>
                        @endforeach
                    </ul>
                </div>
                @if (\App\Support\Region::ph() && ! View::hasSection('slimFooter'))
                    {{-- No agency or research institute listed as what anee.io reads (the owner, 2026-10-17). --}}
                    <div>
                        <h2 class="fo-h">Our news sources</h2>
                        <ul class="fo-list">
                            @foreach ($ftNews as [$ftName, $ftUrl])<li><a href="{{ $ftUrl }}" target="_blank" rel="noopener">{{ $ftName }}</a></li>@endforeach
                        </ul>
                    </div>
                    <p class="fo-note">Links to the newsrooms anee.io reads. They are not partners and do not endorse anee.io.</p>
                @endif
            </div>
        </div>
        <div class="border-t border-gray-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-4 text-xs text-gray-500 flex flex-col sm:flex-row justify-between gap-2">
                {{-- The legal pages, reachable before anyone signs up (inside the app
                     they sit in the app footer instead). --}}
                <span>© {{ date('Y') }} anee.io · <a href="{{ route('legal.show', ['slug' => 'privacy']) }}" class="hover:text-accent-500">Privacy</a> · <a href="{{ route('legal.show', ['slug' => 'terms']) }}" class="hover:text-accent-500">Terms</a> · <a href="{{ route('legal.show', ['slug' => 'eula']) }}" class="hover:text-accent-500">EULA</a> · <a href="{{ route('legal.show', ['slug' => 'cookies']) }}" class="hover:text-accent-500">Cookies</a> · <a href="{{ route('landing') }}" class="hover:text-accent-500">Start free</a></span>
                <span class="inline-flex items-center gap-1.5">
                    Helping {{ \App\Support\Region::t('farmersOf') }} reach maximum yield and income
                    <svg class="w-3.5 h-3.5 text-brand-500 footer-heart" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.9-9.6-9A5.6 5.6 0 0 1 12 6.3a5.6 5.6 0 0 1 9.6 5.7C19.5 16.1 12 21 12 21z"/></svg>
                </span>
            </div>
        </div>
    </footer>

    {{-- The way in, one tap away on a phone, on the selling pages (2026-11-24): guests only. --}}
    @if (! auth()->check() && request()->routeIs('home', 'ph.home', 'how', 'ph.how', 'how.*', 'ph.how.*', 'features', 'ph.features', 'site.features.show', 'pricing', 'ph.pricing', 'pricing.compare', 'ph.pricing.compare', 'about', 'ph.about', 'best.app', 'ph.best.app', 'best.software', 'ph.best.software', 'farm.management', 'ph.farm.management', 'sea.app', 'ph.sea.app', 'sea.software', 'ph.sea.software', 'yield.guide', 'ph.yield.guide', 'best.farming', 'ph.best.farming', 'app.questions', 'ph.app.questions', 'yield.app', 'ph.yield.app'))
        @include('public.partials.sticky-cta')
    @endif
    @stack('scripts')
    <script>
        /* Every accordion on the public pages opens and shuts by gliding.
           A <details> on its own snaps, so its summary's click is taken
           here: the height runs from where it is to where it is going on
           the house easing, the answer fades up as it opens, and a click
           mid way turns it around from wherever it stands. A <details
           data-no-anim> keeps the browser's own snap. */
        (() => {
            const EASE = 'cubic-bezier(.22,1,.36,1)';
            const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const shut = (d, s) => {
                const cs = getComputedStyle(d);
                return s.offsetHeight + parseFloat(cs.paddingTop) + parseFloat(cs.paddingBottom)
                    + parseFloat(cs.borderTopWidth) + parseFloat(cs.borderBottomWidth);
            };
            document.addEventListener('click', (e) => {
                const s = e.target.closest('details > summary');
                if (!s || e.defaultPrevented) return;
                const d = s.parentElement;
                if (d.hasAttribute('data-no-anim') || still() || typeof d.animate !== 'function') return;
                e.preventDefault();
                const from = d.offsetHeight;
                if (d._glide) { d._glide.onfinish = null; d._glide.cancel(); }
                d.style.overflow = 'hidden';
                const closing = d.open && !d.classList.contains('is-closing');
                if (closing) {
                    d.classList.add('is-closing');
                    const a = d.animate({ height: [from + 'px', shut(d, s) + 'px'] }, { duration: 280, easing: EASE });
                    d._glide = a;
                    a.onfinish = () => { d.open = false; d.classList.remove('is-closing'); d.style.overflow = ''; d._glide = null; };
                    return;
                }
                d.classList.remove('is-closing');
                d.open = true;
                const to = d.offsetHeight;
                const a = d.animate({ height: [from + 'px', to + 'px'] }, { duration: 300, easing: EASE });
                d._glide = a;
                a.onfinish = () => { d.style.overflow = ''; d._glide = null; };
                [...d.children].filter((c) => c !== s).forEach((c) => c.animate(
                    { opacity: [0, 1], transform: ['translateY(-4px)', 'none'] }, { duration: 300, easing: EASE }));
            });
        })();
    </script>
    {{-- A form's first field is focused for a keyboard and a mouse only. On a
         phone, focusing it throws the keypad up over the page before anybody
         has read it (2026-09-30), so a touch screen waits to be tapped. --}}
    <script>
        (() => {
            const el = document.querySelector('[data-desktop-focus]');
            if (el && window.matchMedia && matchMedia('(hover: hover) and (pointer: fine)').matches) el.focus({ preventScroll: true });
        })();
    </script>
    <script>
        {{-- window.toast lives in the Vite module bundle, which runs after
             inline scripts parse — so flashes wait for DOMContentLoaded. --}}
        @if (session('success')) document.addEventListener('DOMContentLoaded', () => window.toast?.(@json(session('success')), 'success')); @endif
        @if (session('error')) document.addEventListener('DOMContentLoaded', () => window.toast?.(@json(session('error')), 'error')); @endif
    </script>
</body>
</html>
