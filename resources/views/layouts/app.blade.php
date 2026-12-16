<!doctype html>
{{-- class="booting": the page's own content stays out of sight until it is
     whole (see partials.boot-veil-css). Stamped by the server rather than by
     a script, so there is no frame in which it has not been applied. --}}
{{-- ?embed=1: the page shown inside another page's window (Compare's
     "the two reports, as saved"). The app's own chrome steps aside and only
     the report's full-screen view is drawn; see report-view. --}}
@php $isEmbed = request()->boolean('embed'); $isFrame = request()->query('frame') === 'auto'; @endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="booting{{ $isEmbed ? ' is-embed' : '' }}{{ $isFrame ? ' is-frame' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    {{-- Nothing behind the login is anybody's to index. --}}
    <meta name="robots" content="noindex, nofollow">
    {{-- Page pinch-zoom is off app-wide, on the owner's ask: the two places
         zoom belongs (the Google map, the image lightbox) implement their own
         and keep working — element handlers still receive their events. The
         meta covers Chrome/Android; Safari ignores it, so its gesture is
         refused by hand, and touch-action drops the browser's double-tap
         zoom while leaving pan and element-level pinch alone. --}}
    <style>html { touch-action: manipulation; }</style>
    {{-- The scrollbar's room is kept on a desk whether or not the page shows
         one (the owner, 2026-11-02: "the screen moves a little bit to the left
         (or right)" when the loading veil came up). Every veil and window
         locks the page with overflow:hidden, and a page short enough to need
         no bar sat wider than a long one, so the page jumped sideways on each.
         Phones draw their bars over the page and are not touched. --}}
    <style>html { scrollbar-gutter: stable; }</style>
    <script>
        document.addEventListener('gesturestart', function (e) { e.preventDefault(); });
        document.addEventListener('gesturechange', function (e) { e.preventDefault(); });
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Where the page sends what it notices (core.js aneeNote): only for a member the Activity page counts. --}}
    @auth
        @if (\App\Support\UserActions::watching(request()))
            <meta name="anee-track" content="{{ route('track') }}">
        @endif
    @endauth
    {{-- Offline Mode is a paid convenience, judged by the farm being worked:
         a worker standing in a paid farm has it, the same person on their
         own Libre account does not. app.js reads this before it keeps
         anything on the phone. --}}
    <meta name="anee-offline" content="{{ \App\Support\Tier::farmCan('offline') ? 'allowed' : \App\Support\Tier::farmUnlocksAt('offline') }}">
    {{-- Realtime endpoints, for the Collab Room and nothing else.

         A page that is the room says @section('realtime', 'room') — the room
         itself, and the Activities module while it is framed inside it — and
         only then are the endpoints printed and a socket opened. Every other
         page polls: sockets and messages are the whole budget on Pusher's
         plan, and a socket held open by every tab of every farmer was most of
         it. Resolved at request time rather than baked into the bundle, so a
         key change needs no rebuild and an unexpanded "${PUSHER_APP_KEY}"
         from a hosting dashboard can never reach Echo. --}}
    @hasSection('realtime')
        <meta name="realtime-scope" content="{{ trim($__env->yieldContent('realtime')) }}">
        @if (\App\Support\RealtimeConfig::pusherKey())
            <meta name="pusher-key" content="{{ \App\Support\RealtimeConfig::pusherKey() }}">
            <meta name="pusher-cluster" content="{{ \App\Support\RealtimeConfig::pusherCluster() }}">
        @endif
        @if (\App\Support\RealtimeConfig::livekitUrl())
            <meta name="livekit-url" content="{{ \App\Support\RealtimeConfig::livekitUrl() }}">
        @endif
    @endif
    {{-- Ahead of everything: the page is shown whole or not at all. --}}
    @include('partials.boot-veil-css')
    @if ($isFrame)
    <style>
        /* ?frame=auto: a tool working inside Anee Auto's window (NPK Plus in
           the fertilizer step). The app's chrome steps aside; the page stays. */
        html.is-frame body > header, html.is-frame footer, html.is-frame nav.tabbar,
        html.is-frame .ai-float, html.is-frame #aiFloat, html.is-frame [data-help-fab], html.is-frame .team-float { display: none !important; }
        html.is-frame main { padding-top: .75rem !important; }
    </style>
    @endif
    @if ($isEmbed)
    <style>
        /* Embedded: no header, tab bar, footer or floating doors, and the
           page behind the report stays out of sight -- the report's own
           view (.va-view) is the whole of it. */
        html.is-embed body > header, html.is-embed footer, html.is-embed nav.tabbar,
        html.is-embed .ai-float, html.is-embed #aiFloat, html.is-embed [data-help-fab] { display: none !important; }
        html.is-embed main { visibility: hidden; }
        html.is-embed .va-view { visibility: visible; }
        html.is-embed .va-view-bar { display: none !important; }
    </style>
    @endif
    <title>@yield('title', 'Dashboard') | anee.io</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=anee">
    {{-- The SVG is for browsers that take one; the rest get a PNG at the two
         sizes they actually draw, and the .ico for the ones that only ever
         ask for that. --}}
    <link rel="icon" type="image/png" sizes="96x96" href="{{ asset('favicon-96.png') }}?v=anee">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32.png') }}?v=anee">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}?v=anee">
    {{-- Installable: the app can live on the home screen, run without the
         browser's chrome, and raise notifications like anything else on the
         phone. --}}
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v=anee">
    {{-- The ground the app icon is drawn on, so an installed window
         and its icon are the same green. --}}
    <meta name="theme-color" content="#2B3A1C">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="anee.io">
    {{-- Apple rounds its own corners and never masks further, so this one is
         full-bleed: a rounded square inside a rounded square shows a hairline
         of the wrong colour down every edge. --}}
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=anee">
    {{-- An iPhone opening the installed app draws one of these while it starts (2026-10-28): the brand green and the
         mark, exactly the first frame of /launch.html (shot from it, ?still=1), so nothing jumps when it hands over. --}}
    <link rel="apple-touch-startup-image" media="(device-width: 440px) and (device-height: 956px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1320x2868.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 430px) and (device-height: 932px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1290x2796.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 402px) and (device-height: 874px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1206x2622.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 393px) and (device-height: 852px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1179x2556.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 428px) and (device-height: 926px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1284x2778.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 390px) and (device-height: 844px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1170x2532.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 375px) and (device-height: 812px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1125x2436.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1242x2688.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-828x1792.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 414px) and (device-height: 736px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-1242x2208.png') }}">
    <link rel="apple-touch-startup-image" media="(device-width: 375px) and (device-height: 667px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)" href="{{ asset('images/pwa/splash/splash-750x1334.png') }}">
    @include('partials.fonts')
    {{-- Applied before first paint so night mode never flashes white, and so
         a grower who needs bigger text never sees one frame of the small
         kind. Kept inline and dependency-free on purpose: this has to run
         before the stylesheet paints anything. --}}
    <script>
        (() => {
            const root = document.documentElement;
            const get = (k) => { try { return localStorage.getItem(k); } catch (_) { return null; } };
            const saved = get('anisystem-theme');
            const dark = saved ? saved === 'dark'
                : window.matchMedia('(prefers-color-scheme: dark)').matches;
            root.classList.toggle('dark', dark);
            // Mirrored into a cookie because the login page is served before
            // auth — localStorage stays the in-app source of truth, the cookie
            // is what lets a guest page match the mode pre-paint.
            try { document.cookie = 'anisystem-theme=' + (dark ? 'dark' : 'light') + ';path=/;max-age=31536000;SameSite=Lax'; } catch (_) {}
            // Accessibility: text size, contrast, motion, link underlines.
            root.dataset.fontScale = get('sm-a11y-font') || 'md';
            root.classList.toggle('sm-contrast', get('sm-a11y-contrast') === '1');
            root.classList.toggle('sm-still', get('sm-a11y-motion') === '1');
            root.classList.toggle('sm-underline', get('sm-a11y-underline') === '1');
            // A slow phone (2026-11-26): fewer things move and nothing is blurred (resources/js/calm.js). Chosen in
            // Settings, or judged by what the phone says of itself and by the work it was timed on.
            const lite = get('sm-lite'), n = navigator;
            root.classList.toggle('sm-lite', lite ? lite === '1'
                : (n.deviceMemory || 8) <= 2 || (n.hardwareConcurrency || 8) <= 2 || !!n.connection?.saveData || (parseFloat(get('sm-bench')) || 0) > 45);
            // Tagalog help flags: on unless switched off (partials.tagalog-flags).
            root.classList.toggle('tlx-off', get('sm-tl-flags') === '0');
        })();
    </script>
    {{-- WHO IS STANDING HERE, FOR THE TIER WALL TO ADDRESS.
         A locked door tells an owner what to buy; it tells a worker whose
         decision it is. The sheet lives in app.js and reads these two,
         which must be set before any lock can be tapped. --}}
    {{-- The country this farmer is in, for every script that says money,
         a label or a greeting (App\Support\Region). Before app.js. --}}
    <script>window.ANEE_REGION = @json(\App\Support\Region::js());</script>
    {{-- A wizard's Back on its first page goes back where the person came from (2026-10-16, the owner):
         the page before when it is ours, else the dashboard. --}}
    <script>
        window.aneeLeave = (fallback) => {
            try {
                const ref = document.referrer ? new URL(document.referrer) : null;
                // Opened, not walked back to: the overlays keep entries of their own in the history.
                if (ref && ref.origin === location.origin && ref.pathname !== location.pathname && !/\/(login|register)\b/.test(ref.pathname)) { location.assign(ref.href); return; }
            } catch (_) {}
            location.href = fallback || @json(route('app.dashboard'));
        };
        /* A wizard's step change (2026-10-16, the owner: "combining the slide and scroll up is
           dizzying"): the old step fades out where it stood (a copy of it, so nothing waits),
           the new one fades in a breath later (its own CSS), and the page jumps to the top of
           the wizard only when it is above the header, at once instead of gliding. */
        window.aneeStepOut = (el) => {
            try {
                if (!el || !el.parentElement || matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('sm-still')) return;
                const parent = el.parentElement;
                if (getComputedStyle(parent).position === 'static') parent.style.position = 'relative';
                const top = el.offsetTop, left = el.offsetLeft, w = el.offsetWidth;
                const g = el.cloneNode(true);
                g.removeAttribute('id');
                g.querySelectorAll('[id]').forEach((n) => n.removeAttribute('id'));
                g.querySelectorAll('input, select, textarea, button').forEach((n) => { n.removeAttribute('name'); n.disabled = true; });
                g.setAttribute('aria-hidden', 'true');
                g.inert = true;
                g.style.cssText += ';position:absolute;left:' + left + 'px;top:' + top + 'px;width:' + w + 'px;margin:0;pointer-events:none;animation:none;opacity:1;transition:opacity .16s ease';
                parent.appendChild(g);
                requestAnimationFrame(() => requestAnimationFrame(() => { g.style.opacity = '0'; }));
                setTimeout(() => g.remove(), 260);
            } catch (_) {}
        };
        window.aneeStepTop = (wiz, line) => {
            if (!wiz) return;
            const head = line ?? (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--app-head')) || 64);
            const top = wiz.getBoundingClientRect().top;
            if (top < head) window.scrollTo({ top: Math.max(0, window.scrollY + top - head - 8), behavior: 'auto' });
        };
    </script>
    @auth
        @php $__auGrant = \App\Support\WorkerContext::activeGrant(); @endphp
        <script>
            window.AU_IS_WORKER = {{ $__auGrant ? 'true' : 'false' }};
            window.AU_FARM_NAME = @json($__auGrant ? (optional($__auGrant->boss)->full_name ?: 'This farm') : '');
            {{-- The upgrade sheet's ring wears this face; none means the gardener. --}}
            window.AU_ME_PHOTO = @json(filled(auth()->user()->avatarPath) ? \App\Support\MediaStore::url(auth()->user()->avatarPath) : '');
        </script>
    @endauth
    {{-- Tagalog help flags: the little Philippine flag that explains a
         technical word. Before app.js, so its click listener is first. --}}
    @include('partials.tagalog-flags')
    @vite(['resources/css/app.css', 'resources/css/wait-card.css', 'resources/js/app.js'])
    {{-- Google AdSense, only where the free plan carries ads and only for the
         person who sees them (App\Support\Ads): a paid account never loads it. --}}
    @if (\App\Support\Ads::wantsAdsenseScript())
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ \App\Support\Ads::adsenseClient() }}" crossorigin="anonymous"></script>
    @endif
    {{-- The page right after the signup form (the payment since 2026-12-15): a lead. The page right after the code
         (or a first Google login): the registration is finished. The ads hear both. --}}
    @if (session('signup.done') || session('signup.fresh'))
        @include('partials.ad-tags', ['registered' => (bool) session('signup.done'), 'signedUp' => (bool) session('signup.fresh')])
        @include('partials.meta-pixel', ['inApp' => true])
    @endif
    @stack('head')
    {{-- Five pages pushed their whole stylesheet to a stack nobody rendered,
         and shipped unstyled because of it: the wall, saved posts, co-farmers,
         the Global Gallery and the no-access page. Both names are honoured
         rather than renaming every push, so the next page to guess "styles"
         still works. --}}
    @stack('styles')
</head>
{{-- `body-class` lets a page opt into layout-level changes, e.g. the Collab
     Room hiding the mobile tab bar to use the full screen. --}}
<body class="min-h-screen flex flex-col bg-gray-50 @yield('body-class')">
    @if (session('admin_impersonator'))
        {{-- Only rendered mid-impersonation: the admin is wearing the
             client's account, and this is the thread back out. Fixed and
             loud on purpose — an admin who forgets whose account they are
             in does damage politely. --}}
        {{-- Literal colours, not tokens: dark mode remaps the palette, and a
             bar that must be legible in BOTH modes cannot let either mode
             repaint it. Amber stays amber at midnight. --}}
        <div style="position:sticky;top:0;z-index:120;background:#fbbf24;color:#451a03;" class="text-[13px] font-bold px-3 py-2 flex items-center justify-between gap-3 shadow">
            <span class="truncate">👁 Viewing as {{ auth()->user()->full_name ?? auth()->user()->email }}. This is their account.</span>
            <form method="POST" action="{{ route('admin.return') }}" class="shrink-0">
                @csrf
                <button type="submit" style="background:#451a03;color:#fde68a;" class="rounded-lg px-3 py-1 text-xs font-bold">Back to admin</button>
            </form>
        </div>
    @endif


    {{-- First thing in the body, so it is the first thing painted: the page
         is built behind it and shown whole. --}}
    @include('partials.boot-veil')

    {{-- The free week (2026-12-15, database/migrations/..._the_free_plan_ends): the members who had the free plan are
         on Binhi for seven days. Every page counts the days down and offers the plans; never a worker's bar. --}}
    @auth
        @php $__grace = \App\Support\WorkerContext::inWorkerContext() ? null : auth()->user()->activeSubscription(); @endphp
        @if ($__grace && str_starts_with((string) $__grace->planKey, 'grace-'))
            @php $__left = max(0, (int) $__grace->daysRemaining()); @endphp
            <div class="grace-bar" role="status">
                <span>@php $__gName = \App\Support\Plans::name('binhi'); @endphp{{ $__left <= 1 ? 'Your free week on ' . $__gName . ' ends today.' : 'Your free week on ' . $__gName . ' ends in ' . $__left . ' days.' }} Choose your plan to keep your farm open. Everything you saved stays with you.</span>
                <a href="{{ route('plans.choose') }}">Choose my plan</a>
            </div>
            <style>
                .grace-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .4rem .9rem; padding: .55rem 1rem; background: #fff4d6; color: #5b4200; font-size: .85rem; font-weight: 700; text-align: center; border-bottom: 1px solid #f5d76e; animation: graceIn .4s cubic-bezier(.22, 1, .36, 1) both; }
                .grace-bar a { flex: none; background: #f5c518; color: #3b2f00; font-weight: 900; border-radius: .6rem; padding: .3rem .8rem; text-decoration: none; }
                .grace-bar a:hover { background: #ffd23f; }
                @keyframes graceIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
                @media (prefers-reduced-motion: reduce) { .grace-bar { animation: none; } }
            </style>
        @endif
    @endauth

    {{-- Top app bar --}}
    <header class="sticky top-0 z-40 bg-white border-b border-gray-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="flex items-center justify-between h-14 md:h-16 gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    @hasSection('back')
                        <a href="@yield('back')" id="appBackLink" class="p-2 -ml-2 rounded-full text-gray-500 hover:bg-gray-100 shrink-0" aria-label="Back">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        </a>
                    @else
                        <a href="{{ route('app.dashboard') }}" class="shrink-0">
                            {{-- The mark, not the wordmark: the words are six
                                 and a half times as wide as they are tall, and
                                 at this height that is two hundred pixels of a
                                 three-ninety screen with the page title still
                                 to come. --}}
                            <img src="{{ asset('images/logo-mark.png') }}?v=anee2" alt="anee.io" class="h-7 md:h-8 w-auto">
                        </a>
                    @endif
                    <div class="min-w-0">
                        <h1 id="appPageTitle" class="text-base md:text-lg font-bold text-gray-900 truncate leading-tight">@yield('page-title', 'anee.io')</h1>
                        @hasSection('page-subtitle')
                            <p class="text-xs text-gray-500 truncate">@yield('page-subtitle')</p>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-1 md:gap-5 shrink-0">
                    {{-- Desktop nav --}}
                    {{-- lg, not md: six links plus the logo leave a 768px
                         tablet's page title twelve pixels wide. --}}
                    {{-- The numbers on the menus (2026-11-30, the owner): the tasks due today and not done yet on
                         Schedules, and the news and articles this phone has not read on Blog (App\Support\MenuBadges). --}}
                    @php $__menuDue = auth()->check() ? \App\Support\MenuBadges::tasksDueToday() : 0; @endphp
                    <nav class="hidden lg:flex items-center gap-1 text-sm font-semibold">
                        <a href="{{ route('app.dashboard') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('app.dashboard') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Dashboard</a>
                        <a href="{{ route('sm.index') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('sm.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Schedules @if ($__menuDue)<span class="nav-badge" title="{{ $__menuDue }} {{ $__menuDue === 1 ? 'task' : 'tasks' }} due today">{{ $__menuDue > 99 ? '99+' : $__menuDue }}</span>@endif</a>
                        {{-- Shown inside somebody's farm too (2026-10-15, the
                             owner): there a tap opens the notice that the
                             Community lives in the worker's own account, with
                             the switch (partials.worker-community-switch). --}}
                        @if (\App\Support\Community::open())
                            <a href="{{ route('community.index') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('community.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Community</a>
                        @else
                            {{-- The Community is closed for now (App\Support\Community, 2026-11-24): the Tech Blog it carried
                                 gets its own link, and the Group (Level Up Farmers on Facebook) takes the Community's place. --}}
                            <a href="{{ route('community.blog') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('community.blog', 'community.blog.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Blog<span class="nav-badge" data-menu-blog hidden></span></a>
                            <a href="{{ route('group.index') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('group.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Group</a>
                        @endif
                        {{-- Tutorials left this row: the How-to-use module is
                             that door now, and two ways in read as two
                             different things. The page itself still answers
                             its route for old links. --}}
                        <a href="{{ route('support.index') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('support.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Support</a>
                        <a href="{{ route('account.index') }}" class="px-3 py-2 rounded-lg {{ request()->routeIs('account.*') ? 'bg-brand-50 text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">Account</a>
                    </nav>

                    {{-- How to use this page. Only appears where a module has
                         declared itself, so it never points at a guide that
                         does not describe what is on screen. It blinks until
                         the reader has opened it once — after that it is just
                         a button, per module, remembered in this browser.
                         (Left the bar for a day in 2026-09-07 and was asked
                         straight back — the guides ARE how modules explain
                         themselves.) --}}
                    @hasSection('help-key')
                        <a href="#" id="appHelpBtn" data-help-key="@yield('help-key')"
                           class="help-btn" title="How to use this page" aria-label="How to use this page">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.6 9.4a2.5 2.5 0 014.9.6c0 1.2-1 1.7-1.8 2.2-.5.4-.7.8-.7 1.4M12 16.6h.01"/>
                            </svg>
                            <span class="help-btn-label">How to use</span>
                        </a>
                    @endif

                    <style>
                        /* Sits above the app (z-50 sheets) and below the drawing
                           pad (z-400), like the rest of the app's overlays. */
                        .notif-sheet {
                            /* Above the AI bubble, which parks itself at 60 and
                               climbs to 200 when opened — the two sit in the
                               same corner, and the sheet was arriving behind a
                               button. Still under the toasts (250) and the
                               drawing pad (400), which both belong on top. */
                            position: fixed; left: 0; right: 0; bottom: 0; z-index: 240;
                            background: var(--color-white, #fff);
                            border-top-left-radius: 1.1rem; border-top-right-radius: 1.1rem;
                            box-shadow: 0 -18px 50px -20px rgb(0 0 0 / .45);
                            max-height: min(78vh, 40rem); display: flex; flex-direction: column;
                            padding-bottom: env(safe-area-inset-bottom, 0px);
                        }
                        @media (min-width: 768px) {
                            /* On a desk it keeps its own width and sits in the
                               corner it came from, still rising from the bottom. */
                            .notif-sheet { left: auto; right: 1.25rem; width: 24rem; border-radius: 1.1rem; bottom: 1.25rem; }
                        }
                        .notif-grip { width: 2.5rem; height: .25rem; border-radius: 999px; background: #d1d5db; margin: .5rem auto .25rem; }
                        @media (min-width: 768px) { .notif-grip { display: none; } }
                        .notif-body { overflow-y: auto; -webkit-overflow-scrolling: touch; }
                        html.dark .notif-sheet { background: #151b12; }
                    </style>

                    {{-- The "you are working on a saved file" (i) button left
                         the top bar by request (2026-09-07). The stagebar's
                         own hint already names the open map;
                         window.setEditingNotice below stays as a no-op so
                         the map's call keeps landing safely. --}}
                    {{-- A page's own header controls, seated beside the bell —
                         the AI chat parks its session menu here instead of
                         spending a banner on it. --}}
                    @stack('appbar-actions')

                    {{-- Notification bell --}}
                    {{-- While this is open the page's floating buttons step
                         aside: the AI bubble and the team bubble both live in
                         the bottom-right corner, which is exactly where the
                         sheet arrives, and a button floating over a message
                         you are trying to read is not a button anyone wants. --}}
                    <div class="relative bell-wrap" x-data="notificationBell()" x-init="init()" @click.outside="open = false"
                        x-effect="document.documentElement.classList.toggle('overlay-open', open)">
                        <button type="button" @click="toggle()"
                            class="relative flex items-center justify-center w-9 h-9 md:w-10 md:h-10 rounded-full text-gray-500 hover:bg-gray-100 transition"
                            aria-label="Notifications">
                            <svg class="w-5 h-5 md:w-6 md:h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0m6 0H9"/></svg>
                            <span x-show="unread > 0" x-cloak
                                class="absolute -top-0.5 -right-0.5 min-w-[1.15rem] h-[1.15rem] px-1 rounded-full bg-red-500 text-white text-[0.625rem] font-bold inline-flex items-center justify-center"
                                x-text="unread > 99 ? '99+' : unread"></span>
                        </button>
                        {{-- A sheet from the bottom, not a dropdown pinned to a
                             corner. Every other list in the app arrives that way —
                             the day menu, the tools, the filters — and on a phone a
                             320px card hanging off the top-right corner was the one
                             thing you had to reach for rather than have handed to
                             you. Backdrop included, so a tap anywhere shuts it. --}}
                        <div x-show="open" x-cloak x-transition.opacity
                            class="fixed inset-0 z-[235] bg-black/40" @click="open = false"></div>
                        <div x-show="open" x-cloak
                            x-transition:enter="transition transform ease-out duration-300"
                            x-transition:enter-start="translate-y-full"
                            x-transition:enter-end="translate-y-0"
                            x-transition:leave="transition transform ease-in duration-200"
                            x-transition:leave-start="translate-y-0"
                            x-transition:leave-end="translate-y-full"
                            class="notif-sheet">
                            <div class="notif-grip"></div>
                            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                                <p class="font-bold text-gray-900 text-sm">Notifications</p>
                                <div class="flex items-center gap-3">
                                    <button type="button" @click="markAll()" x-show="unread > 0"
                                        class="text-xs font-semibold text-brand-600 hover:text-brand-700">Mark all as read</button>
                                    <button type="button" @click="open = false"
                                        class="btn-ghost p-1.5 rounded-full text-gray-400" aria-label="Close">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="notif-body">
                                <template x-if="loading">
                                    <div class="px-4 py-8 text-center text-sm text-gray-400">Loading…</div>
                                </template>
                                <template x-if="!loading && items.length === 0">
                                    <div class="px-4 py-10 text-center">
                                        <p class="text-sm text-gray-500">No notifications yet.</p>
                                    </div>
                                </template>
                                <template x-for="n in items" :key="n.id">
                                    <a :href="n.url || '#'" @click="open = false; if (!n.isRead) read(n)"
                                        class="block px-4 py-3 border-b border-gray-50 hover:bg-gray-50 transition"
                                        :class="!n.isRead && 'bg-brand-50/40'">
                                        <div class="flex items-start gap-2.5">
                                            <span class="mt-1 w-2 h-2 rounded-full shrink-0" :class="n.isRead ? 'bg-transparent' : 'bg-brand-500'"></span>
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold text-gray-900 leading-snug" x-text="n.title"></p>
                                                <p x-show="n.body" class="text-xs text-gray-500 mt-0.5 leading-snug" x-text="n.body"></p>
                                                <p class="text-[0.688rem] text-gray-400 mt-1" x-text="n.ago"></p>
                                            </div>
                                        </div>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Farm switcher (workers under one or more bosses).
                         A sheet, not a dropdown: the choice deserves the
                         whole thumb, and each row says plainly which hat it
                         is — owner of your own ground, or worker on
                         somebody else's.

                         It sits BEFORE the avatar, not after: the face is the
                         end of the bar on every screen in the app, and a
                         second round button pushed outside it made the two
                         read as one pair with the wrong one on the end. The
                         sheet this opens is further down — it is display:none
                         until tapped, and openSheet re-parents it to <body>
                         anyway, so only the button belongs in this row. --}}
                    @php
                        $__farmGrants = \App\Support\WorkerContext::grants();
                        $__activeGrant = \App\Support\WorkerContext::activeGrant();
                    @endphp
                    @if ($__farmGrants->isNotEmpty())
                        <button type="button" data-sheet-open="farmSwitchSheet" title="Switch farm"
                            class="flex items-center justify-center w-9 h-9 md:w-10 md:h-10 rounded-full bg-brand-50 hover:bg-brand-100 transition"
                            aria-label="Switch farm">
                            <img src="{{ asset('images/account.png') }}" alt="" class="ico-mono" style="width:1.25rem;height:1.25rem;object-fit:contain">
                        </button>
                    @endif

                    {{-- Account dropdown --}}
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button" @click="open = !open"
                            class="flex items-center justify-center w-9 h-9 md:w-10 md:h-10 rounded-full bg-brand-600 text-white text-sm font-bold hover:bg-brand-700 transition overflow-hidden"
                            aria-label="Account menu"
                            data-me-avatar data-initials="{{ auth()->user()->initials ?? '?' }}">
                            @if (auth()->user()?->avatarPath)
                                <img src="{{ \App\Support\MediaStore::url(auth()->user()->avatarPath) }}" alt="" class="w-full h-full object-cover">
                            @else
                                {{ auth()->user()->initials ?? '?' }}
                            @endif
                        </button>
                        <div x-show="open" x-cloak x-transition
                            class="absolute right-0 mt-2 w-60 card p-2 z-50">
                            <div class="px-3 py-2 border-b border-gray-100 mb-1">
                                <p class="font-bold text-gray-900 text-sm truncate">{{ auth()->user()->full_name ?? '' }}</p>
                                <p class="text-xs text-gray-500 truncate">{{ auth()->user()->email ?? '' }}</p>
                            </div>
                            @if (\App\Support\UserHats::needsChoice(auth()->user()))
                                {{-- The same question login asks, for when the
                                     answer changes halfway through a day. --}}
                                <a href="{{ route('account.choose') }}" class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                                    Switch account
                                </a>
                            @endif
                            @if (auth()->user()->isSuperAdmin())
                                {{-- The other hat. Only an admin ever renders
                                     this line; a client's menu is untouched. --}}
                                <a href="{{ route('admin.dashboard') }}" class="block rounded-lg px-3 py-2.5 text-sm font-bold text-brand-700 hover:bg-brand-50">
                                    Admin Panel
                                </a>
                            @endif
                            <a href="{{ route('account.index') }}" class="block rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">My Account</a>
                            @php $__menuAnee = auth()->user()->canUseAi(); @endphp
                            <a href="{{ route('ai.credits') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                               @unless ($__menuAnee) data-tier-lock="{{ \App\Support\Tier::unlocksAt('ai') }}" data-lock-say="{{ \App\Support\Tier::say(\App\Support\Tier::unlocksAt('ai'), 'Anee comes with {plan}. Her chat and analyses run on credits, sold separately.') }}" @endunless>
                                <span class="{{ $__menuAnee ? '' : 'tl-dim' }}">My Credits</span>
                                @unless ($__menuAnee)<span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></span>@endunless
                            </a>
                            <a href="{{ route('account.subscription') }}" class="block rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">My Subscription</a>
                            {{-- How the app behaves for this person: text size,
                                 contrast, movement. Account is who you are;
                                 this is how you read. --}}
                            <a href="{{ route('account.settings') }}" class="block rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Settings</a>
                            {{-- The global Trash (2026-10-23): the owner's, so not in a worker's menu. --}}
                            @unless (\App\Support\WorkerContext::inWorkerContext())
                            <a href="{{ route('trash.page') }}" class="block rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Trash</a>
                            @endunless
                            {{-- Only where the device will actually take it:
                                 hidden once installed, and hidden entirely on
                                 a browser that cannot install. --}}
                            <button type="button" id="pwaInstallBtn" hidden
                                class="w-full text-left block rounded-lg px-3 py-2.5 text-sm font-medium text-brand-700 hover:bg-brand-50">
                                Install the app
                            </button>
                            {{-- The way to reach a person. It existed as a page
                                 and had no door: nothing in the app linked to
                                 it, so a grower with a problem had nowhere to
                                 go but the phone. --}}
                            <a href="{{ route('support.index') }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                <span>Help and Support</span>
                                @php $openTickets = \App\Models\SupportTicket::where('userId', auth()->id())->where('deleteStatus', 1)->whereIn('status', ['open', 'answered'])->count(); @endphp
                                @if ($openTickets)
                                    <span class="badge badge-green">{{ $openTickets }}</span>
                                @endif
                            </a>
                            <button type="button" id="themeToggle"
                                class="w-full flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                role="switch" aria-checked="false">
                                <span class="flex items-center gap-2">
                                    <svg id="themeIconMoon" class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                                    <svg id="themeIconSun" class="w-4 h-4 text-accent-500 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m14.66-6.66l-1.42 1.42M7.76 16.24l-1.42 1.42m12.32 0l-1.42-1.42M7.76 7.76L6.34 6.34M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                    <span id="themeToggleLabel">Night mode</span>
                                </span>
                                <span class="theme-switch" aria-hidden="true"><span class="theme-switch-knob"></span></span>
                            </button>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full text-left rounded-lg px-3 py-2.5 text-sm font-medium text-red-600 hover:bg-red-50">Log Out</button>
                            </form>
                        </div>
                    </div>

                    {{-- The sheet the switch button above opens, parked at the
                         end of the bar's markup rather than beside its button:
                         it is display:none until tapped and openSheet lifts it
                         onto <body> the moment it is, so where it sits here
                         only decides what order the row is read in. --}}
                    @if ($__farmGrants->isNotEmpty())
                        @include('partials.tag-sheet-css')
                        {{-- The faces on the rows. The community's own avatar
                             partial is not used here: its CSS lives in
                             plaza-css, which only the community pages load,
                             and this sheet rides every page in the app. So the
                             face is drawn in place, with the same bargain —
                             the photo when there is one, the initials when
                             there is not. --}}
                        <style>
                            .dt-row-face { flex: none; width: 2.1rem; height: 2.1rem; border-radius: 999px;
                                display: flex; align-items: center; justify-content: center; overflow: hidden;
                                background: var(--color-brand-100); color: var(--color-brand-800);
                                font-size: .7rem; font-weight: 800; letter-spacing: .02em;
                                box-shadow: inset 0 0 0 1px rgba(16, 32, 8, .08); }
                            .dt-row-face img { width: 100%; height: 100%; object-fit: cover; display: block; }
                            html.dark .dt-row-face { background: #2a3a1d; color: #cfe0bb;
                                box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .07); }
                        </style>
                        <div class="sheet hidden" id="farmSwitchSheet" style="--sheet-width:24rem">
                            <div class="sheet-handle"></div>
                            <div class="sheet-header">
                                <h3 class="sheet-title">Switch farm</h3>
                                <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
                            </div>
                            <div class="sheet-body dt-rows" style="padding-bottom:1.1rem">
                                {{-- Your own land first, ALWAYS: every worker
                                     login is a full account of its own
                                     (the Kathleen/Gero pattern), so "My own
                                     farm" is dealt here exactly as the login
                                     chooser deals it — even before a first
                                     schedule exists, because starting one is
                                     what the door is for. Posting 0 clears
                                     the choice, which is how "mine" is stored. --}}
                                <form method="POST" action="{{ route('worker.switch') }}">
                                    @csrf
                                    <input type="hidden" name="bossId" value="0">
                                    <button type="submit" class="dt-row{{ $__activeGrant === null ? ' is-on' : '' }}">
                                        {{-- The face of the account, not a
                                             picture of a house: every row here
                                             is a person, and a farmer knows
                                             their bosses by face long before
                                             they read the name. --}}
                                        @php $__me = auth()->user(); @endphp
                                        <span class="dt-row-face">
                                            @if (filled(optional($__me)->avatarPath))
                                                <img src="{{ \App\Support\MediaStore::url($__me->avatarPath) }}" alt="" data-avatar-fallback data-initials="{{ optional($__me)->initials ?: '?' }}">
                                            @else
                                                {{ optional($__me)->initials ?: '?' }}
                                            @endif
                                        </span>
                                        <span class="dt-row-body">
                                            <b>My own farm</b>
                                            <i>You are the <strong>owner</strong> here. {{ \App\Support\WorkerContext::ownsSchedules() ? 'Your own schedules and land' : 'Your own account, ready for a first schedule' }}.</i>
                                        </span>
                                        <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </button>
                                </form>
                                @foreach ($__farmGrants as $__g)
                                    <form method="POST" action="{{ route('worker.switch') }}">
                                        @csrf
                                        <input type="hidden" name="bossId" value="{{ $__g->bossUserId }}">
                                        <button type="submit" class="dt-row{{ optional($__activeGrant)->bossUserId === $__g->bossUserId ? ' is-on' : '' }}">
                                            @php $__bossUser = $__g->boss; @endphp
                                            <span class="dt-row-face">
                                                @if (filled(optional($__bossUser)->avatarPath))
                                                    <img src="{{ \App\Support\MediaStore::url($__bossUser->avatarPath) }}" alt="" data-avatar-fallback data-initials="{{ optional($__bossUser)->initials ?: '?' }}">
                                                @else
                                                    {{ optional($__bossUser)->initials ?: '?' }}
                                                @endif
                                            </span>
                                            <span class="dt-row-body">
                                                <b>{{ optional($__g->boss)->full_name ?: 'Farm' }}</b>
                                                <i>You are a <strong>worker</strong> here: {{ $__g->reachSay() }}.</i>
                                            </span>
                                            <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- WHOSE FARM THIS IS, on every page.
             A worker standing in somebody else's farm is looking at screens
             that are identical to their own, and the only thing that makes
             the difference legible is being told. It rides under the top bar
             as a strip of it rather than a card on one page, because the
             answer is true everywhere and is needed most on the screens that
             are not the schedules list. --}}
        @if ($__activeGrant ?? null)
            <div class="wbar">
                <span class="wbar-dot" aria-hidden="true"></span>
                <span class="wbar-txt">Working at <b>{{ optional($__activeGrant->boss)->full_name ?: 'a farm' }}</b></span>
                <button type="button" class="wbar-switch" data-sheet-open="farmSwitchSheet">
                    <img src="{{ asset('images/account.png') }}" alt="" class="ico-mono" aria-hidden="true">
                    <span>Switch</span>
                </button>
            </div>
        @endif
    </header>

    <script>
        /* The top bar's real height, for anything that sticks under it
           (--app-head). A guessed rem left a strip of page showing above a
           sticky toolbar on some phones and tucked it under the bar on wide
           screens; this follows the bar wherever it grows. */
        (function () {
            var h = document.currentScript.previousElementSibling;
            while (h && h.tagName !== 'HEADER') h = h.previousElementSibling;
            if (!h) return;
            var set = function () { document.documentElement.style.setProperty('--app-head', h.offsetHeight + 'px'); };
            set();
            if (window.ResizeObserver) new ResizeObserver(set).observe(h);
        })();
    </script>

    <script>
        /* The info button this used to drive left the top bar; the map still
           calls it, so it stays as a shrug rather than a TypeError. */
        window.setEditingNotice = function () {};

        // Top-bar notification bell (Alpine component). Defined before Alpine
        // inits so x-data="notificationBell()" resolves.
        window.notificationBell = function () {
            const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
            const urls = {
                index: @json(route('notifications.index')),
                count: @json(route('notifications.count')),
                read: @json(route('notifications.read')),
                readAll: @json(route('notifications.read-all')),
                seen: @json(route('notifications.seen')),
            };
            return {
                open: false, loading: false, items: [], unread: 0,
                /* The newest row this bell has already rung for — null until
                   the first poll answers, so what was waiting on arrival is
                   counted but not rung. */
                rungId: null,
                init() {
                    this.refreshCount();
                    // The poll is how the bell hears anything outside a
                    // Collab Room, where no socket is open (bootstrap.js): a
                    // count every thirty seconds, carrying the newest row.
                    setInterval(() => { if (!this.open) this.refreshCount(); }, 30000);

                    /* The bell's own line, inside a Collab Room. Anything
                       addressed to this person arrives the moment it happens:
                       the count moves, the bell shakes, and if the app is not
                       what they are looking at, the device says so too. */
                    const ME = {{ (int) auth()->id() }};
                    try {
                        window.Echo?.private('user.' + ME).listen('.notify', (p) => {
                            this.unread = (this.unread || 0) + 1;
                            if (this.open) this.load();
                            this.ring(p);
                        });
                    } catch (_) { /* no realtime here — the poll covers it */ }

                    // Asked for once the person is plainly using the app, not
                    // on the doorstep: a permission prompt on arrival is the
                    // fastest way to be told no forever.
                    setTimeout(() => { window.smAskToNotify?.(); }, 12000);
                },
                buzz() {
                    const el = this.$el?.querySelector('button');
                    if (!el) return;
                    el.classList.remove('bell-buzz');
                    void el.offsetWidth;
                    el.classList.add('bell-buzz');
                    setTimeout(() => el.classList.remove('bell-buzz'), 900);
                },
                async toggle() {
                    this.open = !this.open;
                    if (!this.open) return;
                    await this.load();
                    /* Seeing them is reading them.
                     *
                     * The badge counted every unread row while this panel
                     * shows the newest thirty, so anyone past thirty read all
                     * they could see and the number stayed up — which reads
                     * as the badge counting things already read. The rows
                     * keep their dots for this view; only the count settles.
                     *
                     * After a beat, so a panel opened and shut by accident
                     * does not silently clear the lot. */
                    clearTimeout(this._seenTimer);
                    this._seenTimer = setTimeout(async () => {
                        if (!this.open || this.unread === 0) return;
                        this.unread = 0;
                        try {
                            await fetch(urls.seen, { method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
                                credentials: 'same-origin' });
                        } catch (_) { /* the poll will correct it */ }
                    }, 900);
                },
                async load() {
                    this.loading = true;
                    try {
                        const r = await fetch(urls.index, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        const d = await r.json();
                        this.items = d.data.items; this.unread = d.data.unread;
                    } catch (_) { /* keep prior state */ } finally { this.loading = false; }
                },
                async refreshCount() {
                    try {
                        const r = await fetch(urls.count, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        const d = await r.json(); this.unread = d.data.unread;
                        const fresh = d.data.latest;
                        if (this.rungId === null) { this.rungId = fresh ? fresh.id : 0; return; }
                        if (fresh && fresh.id > this.rungId) this.ring(fresh);
                    } catch (_) {}
                },
                /* One row, once: the socket and the poll can both bring the
                   same one, and the second to arrive must not shake the bell
                   again. */
                ring(p) {
                    if (p.id && p.id <= (this.rungId || 0)) return;
                    if (p.id) this.rungId = p.id;
                    this.buzz();
                    window.smNotify?.({
                        title: p.title || 'anee.io',
                        body: p.body || '',
                        url: p.url || '/app',
                        tag: 'n' + (p.type || 'x'),
                    });
                },
                async read(n) {
                    n.isRead = true; this.unread = Math.max(0, this.unread - 1);
                    try {
                        await fetch(urls.read, { method: 'POST', keepalive: true,
                            headers: { 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json', Accept: 'application/json' },
                            body: JSON.stringify({ id: n.id }) });
                    } catch (_) {}
                },
                async markAll() {
                    this.items.forEach((n) => n.isRead = true); this.unread = 0;
                    try {
                        await fetch(urls.readAll, { method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
                    } catch (_) {}
                },
            };
        };
    </script>

    <main class="w-full max-w-6xl mx-auto px-4 sm:px-6 py-4 md:py-8 app-enter grow">
        @yield('content')
    </main>

    {{-- Footer: legal links + breathing room at the bottom of every page.
         Extra bottom padding on phones clears the fixed tab bar. No margin of its own above it (2026-12-01, the owner:
         "remove the spacing on the bottom after the last item"): the page's own bottom padding is the space, the same
         as at its top. --}}
    <footer class="border-t border-gray-100 footer-safe">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-6 flex flex-col sm:flex-row items-center justify-between gap-3">
            <p class="text-xs text-gray-400">© {{ date('Y') }} anee.io. All rights reserved.</p>
            <nav class="flex flex-wrap items-center justify-center text-xs" style="column-gap:1.75rem;row-gap:.5rem;" aria-label="Legal">
                <a href="{{ route('legal.show', ['slug' => 'privacy']) }}" class="text-gray-500 hover:text-brand-700 font-semibold">Privacy</a>
                <a href="{{ route('legal.show', ['slug' => 'terms']) }}" class="text-gray-500 hover:text-brand-700 font-semibold">Terms</a>
                <a href="{{ route('legal.show', ['slug' => 'eula']) }}" class="text-gray-500 hover:text-brand-700 font-semibold">EULA</a>
                <a href="{{ route('legal.show', ['slug' => 'cookies']) }}" class="text-gray-500 hover:text-brand-700 font-semibold">Cookies</a>
                <a href="{{ route('legal.show', ['slug' => 'about']) }}" class="text-gray-500 hover:text-brand-700 font-semibold">About</a>
            </nav>
        </div>
        {{-- Who this was built by, and who for. Under the legal row rather
             than beside it: it is not a link and it is not a term. --}}
        <div class="max-w-6xl mx-auto px-4 sm:px-6 pb-6 -mt-2">
            <p class="text-xs text-gray-400 text-center sm:text-right flex items-center justify-center sm:justify-end gap-1.5">
                Made with
                <svg class="w-3.5 h-3.5 text-brand-600 footer-heart" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.9-9.6-9A5.6 5.6 0 0 1 12 6.3a5.6 5.6 0 0 1 9.6 5.7C19.5 16.1 12 21 12 21z"/></svg>
                <span class="sr-only">love</span>
                by Farmers for Farmers
            </p>
        </div>
    </footer>

    {{-- Mobile bottom tab bar --}}
    <nav class="tabbar">
        <a href="{{ route('app.dashboard') }}" data-nav-loader class="tabbar-item {{ request()->routeIs('app.dashboard') ? 'is-active' : '' }}">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-8 9 8M5 10v10a1 1 0 001 1h4v-6h4v6h4a1 1 0 001-1V10"/></svg>
            <span>Home</span>
        </a>
        <a href="{{ route('sm.index') }}" data-nav-loader class="tabbar-item {{ request()->routeIs('sm.*') ? 'is-active' : '' }}">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3v3m8-3v3M4 8h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm4 8h2m4 0h2m-8 4h2m4 0h2"/></svg>
            <span>Schedules</span>
            @if ($__menuDue ?? 0)<span class="tab-badge" aria-label="{{ $__menuDue }} due today">{{ $__menuDue > 99 ? '99+' : $__menuDue }}</span>@endif
        </a>
        {{-- The Technician's Blog has its own seat (2026-10-23, the owner: the Shop leaves
             the bar, Blog takes its place before Community). The Shop is a card on Home
             until it opens. In a farm the Blog simply opens, and the switch notice answers Community (see the nav above). --}}
        @php $__onBlog = request()->routeIs('community.blog', 'community.blog.*'); @endphp
        <a href="{{ route('community.blog') }}" data-nav-loader class="tabbar-item {{ $__onBlog ? 'is-active' : '' }}">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h13v13a2 2 0 002 2H6a2 2 0 01-2-2V5z"/><path stroke-linecap="round" stroke-linejoin="round" d="M17 9h3v9a2 2 0 01-2 2M8 9h5M8 13h5M8 17h3"/></svg>
            <span>Blog</span>
            <span class="tab-badge" data-menu-blog hidden></span>
        </a>
        @if (\App\Support\Community::open())
            <a href="{{ route('community.index') }}" data-nav-loader class="tabbar-item {{ request()->routeIs('community.*') && ! $__onBlog ? 'is-active' : '' }}">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>
                <span>Community</span>
            </a>
        @else
            {{-- The Community is closed for now (2026-11-24, the owner): its seat is the Group, Level Up Farmers,
                 Anee's Facebook group (App\Support\GroupInvite). The Shop, coming soon, keeps its card on Home. --}}
            <a href="{{ route('group.index') }}" data-nav-loader class="tabbar-item {{ request()->routeIs('group.*') ? 'is-active' : '' }}">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>
                <span>Group</span>
            </a>
        @endif
    </nav>

    {{-- The menus' numbers: their look, and Blog's count of what this phone has not read (the dashboard's What's New
         and Technician's Blog icons share the same marks, so reading on either side clears both). --}}
    <style>
        .tabbar-item { position: relative; }
        .tab-badge { position: absolute; top: .2rem; left: calc(50% + .45rem); min-width: 1.1rem; height: 1.1rem; padding: 0 .28rem; border-radius: 999px;
            display: inline-grid; place-items: center; font-size: .62rem; font-weight: 800; line-height: 1; color: #fff; background: #e11d48;
            box-shadow: 0 0 0 2px var(--color-white, #fff); animation: menuBadgeIn .45s cubic-bezier(.22,1,.36,1) both;
            transition: transform .3s cubic-bezier(.22,1,.36,1), opacity .3s ease; }
        .nav-badge { display: inline-grid; place-items: center; min-width: 1.15rem; height: 1.15rem; margin-left: .35rem; padding: 0 .3rem; border-radius: 999px;
            vertical-align: .08em; font-size: .66rem; font-weight: 800; line-height: 1; color: #fff; background: #e11d48;
            animation: menuBadgeIn .45s cubic-bezier(.22,1,.36,1) both; transition: transform .3s cubic-bezier(.22,1,.36,1), opacity .3s ease; }
        .tab-badge[hidden], .nav-badge[hidden] { display: none; }
        .tab-badge.is-gone, .nav-badge.is-gone { transform: scale(0); opacity: 0; }
        html.dark .tab-badge { box-shadow: 0 0 0 2px #0f140c; }
        @keyframes menuBadgeIn { from { transform: scale(0); opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { .tab-badge, .nav-badge { animation: none; transition: none; } }
    </style>
    @auth
    <script>
    (() => {
        const UID = @json((int) auth()->id());
        const F = @json(\App\Support\MenuBadges::feedTimes());
        const key = (k) => 'dashSeen:' + UID + ':' + k;
        const now = () => Math.floor(Date.now() / 1000);
        const seen = (k) => { try { return parseInt(localStorage.getItem(key(k)) || '0', 10) || 0; } catch (_) { return 0; } };
        // The blog's own page has been seen: the news and the articles count as read.
        if (@json(request()->routeIs('community.blog'))) {
            try { localStorage.setItem(key('news'), String(now())); localStorage.setItem(key('blog'), String(now())); } catch (_) {}
        }
        const count = () => ['news', 'blog'].reduce((n, k) => {
            const since = seen(k) || now() - 7 * 86400;
            return n + (F[k] || []).filter((t) => t > since).length;
        }, 0);
        const paint = () => {
            const n = count();
            document.querySelectorAll('[data-menu-blog]').forEach((b) => {
                if (n > 0) { b.textContent = n > 9 ? '9+' : String(n); b.classList.remove('is-gone'); b.hidden = false; }
                else if (!b.hidden) { b.classList.add('is-gone'); setTimeout(() => { b.hidden = true; }, 320); }
            });
        };
        paint();
        window.addEventListener('anee:feeds-read', paint);
    })();
    </script>
    @endauth

    {{-- Navigation veil: the app answers a tap on a place-to-go immediately,
         even when the next page is still being cooked. Opt-in via
         data-nav-loader on real links only — buttons that open sheets keep
         answering for themselves, and the module shell swaps panes without
         leaving the page, so it never wears this. --}}
    <style>
        /* The ground is the boot veil's own (partials/boot-veil-css), whole and with no blur: the next page opens on the
           same ground with the same card, so nothing is seen to change. A see-through sheet cannot do that, since what
           showed through it is gone, and blurring a whole screen is the dearest thing a small phone can be asked to
           draw at the very moment it has the most to do (2026-11-26). */
        .nav-loader { position: fixed; inset: 0; z-index: 300; display: flex; flex-direction: column; align-items: center; justify-content: center;
            background: #f1f3f5; touch-action: none; overscroll-behavior: contain; }
        .nav-loader[hidden] { display: none; }
        body.plaza-ground .nav-loader { background: #eef4e8; }
        html.dark .nav-loader { background: #14171c; }
        html.dark body.plaza-ground .nav-loader { background: #0b140d; }
        .nav-loader.is-on { animation: navLoaderIn .12s ease-out both; }
        @keyframes navLoaderIn { from { opacity: 0; } }
        /* Only after a long wait, and only here: a way to stay. */
        .nav-stay { position: absolute; bottom: calc(1.4rem + env(safe-area-inset-bottom, 0px)); left: 50%; transform: translateX(-50%); padding: .55rem 1.1rem; border-radius: 999px;
            font-size: .82rem; font-weight: 700; color: #4b5563; background: #fff; border: 1px solid #d1d5db; cursor: pointer; opacity: 0; pointer-events: none; transition: opacity .28s cubic-bezier(.22,1,.36,1); }
        .nav-loader.is-long .nav-stay { opacity: 1; pointer-events: auto; }
        html.dark .nav-stay { color: #cdd8c0; background: #1c2416; border-color: #2b3a1c; }
        @media (prefers-reduced-motion: reduce) { .nav-loader.is-on { animation: none; } }

        /* One slow tide for every gradient that wants to look alive — accent
           lines, season covers, progress fills. Sites give the element a
           background-size over 100% on whichever axis should drift and play
           this at 8-14s alternate; layers sized to the box simply stay put.
           Each site carries its own reduced-motion guard, and html.sm-still
           blankets the lot. */
        @keyframes gradSweep {
            from { background-position: 0% 0%; }
            to   { background-position: 100% 100%; }
        }

        /* --- A filled thing that drifts ---
         *
         * The same tide as everything else, said once so four buttons on
         * three pages cannot drift apart in the code while drifting together
         * on the screen. The colour is three stops the caller sets; the
         * clock and the starting point are two more, so a column of these
         * never marches (a negative delay starts a button mid-sweep).
         */
        .sweep-fill {
            background-image: linear-gradient(120deg,
                var(--sw-1), var(--sw-2) 28%, var(--sw-3) 52%, var(--sw-2) 76%, var(--sw-1));
            background-size: 220% 100%;
            animation: gradSweep var(--sw-t, 10s) ease-in-out infinite alternate;
            animation-delay: var(--sw-d, 0s);
            border: 0;
        }
        .sweep-fill:hover { filter: brightness(1.06); }
        .sweep-green { --sw-1: #2f5219; --sw-2: #4a7c2a; --sw-3: #6b9f3d; color: #fff; }
        .sweep-amber { --sw-1: #a16207; --sw-2: #d97706; --sw-3: #f0a92a; color: #1a1a1a; }
        @media (prefers-reduced-motion: reduce) { .sweep-fill { animation: none; } }

        /* --- The page's own ground, by day ---
         *
         * White under white cards gives the eye no edge to hold, and a screen
         * read in a field at noon is the worst place to ask it to find one.
         * A soft grey puts the cards a step in front of the page without
         * taking any contrast off the words on them. Night keeps its own
         * ground, and so does the community, whose green is deliberate.
         */
        html:not(.dark) body:not(.plaza-ground) { background-color: #f1f3f5; }
    </style>
    {{-- Going somewhere. The card the activities board waits with, on every
         page in the app: a scene from the farm, a line, and the aside under
         it. A ring that turns says only "not broken yet"; this says what is
         happening and gives somebody something to read while it does. --}}
    <div id="navLoader" class="nav-loader{{ '' }}" hidden aria-hidden="true">
        @include('sm.partials.wait-card')
        <button type="button" class="nav-stay" id="navStay">Stay on this page</button>
    </div>
    <script>
        (() => {
            const veil = document.getElementById('navLoader');
            if (!veil) return;
            let up = false, long = null;
            const clear = () => {
                up = false;
                clearTimeout(long);
                veil.classList.remove('is-on', 'is-long');
                veil.hidden = true;
                try { sessionStorage.removeItem('nav.card'); } catch (_) {}
            };
            /* The card, with a different line every time, left for the page we are on our way to (partials/boot-veil).
               Session storage: it is about this tab, and must not ride along in a shared link. */
            const leave = () => {
                const card = veil.querySelector('.bv-card');
                try { window.rollWaitLine?.(card); } catch (_) {}
                try { sessionStorage.setItem('nav.card', JSON.stringify({ at: Date.now(), html: card.outerHTML })); } catch (_) {}
            };
            /* Up in the same breath as the tap. No class on <html>: half the app's rules hang off one, and asking a
               small phone to look at every element again is what kept the card from showing until after the page had
               begun to change. */
            const raise = (brief) => {
                if (up || document.documentElement.classList.contains('is-frame')) return;   // Anee Auto's own window
                up = true;
                leave();
                veil.hidden = false;
                veil.classList.add('is-on');
                // It stays for as long as the next page takes: it used to give up after five seconds, so on a slow line
                // the old page came back as if the tap had done nothing. A file that only downloads is the exception.
                long = setTimeout(() => { brief ? clear() : veil.classList.add('is-long'); }, brief ? 4000 : 12000);
            };
            document.getElementById('navStay')?.addEventListener('click', () => { try { window.stop(); } catch (_) {} clear(); });
            // Where the answer may be a file to keep and not a page to show.
            const aFile = (u) => /(export|download|media\/save|\/pdf|\.(pdf|xlsx?|csv|zip|docx?|jpe?g|png|webp|mp4|webm)$)/i.test(u.pathname);

            if (window.navigation?.addEventListener) {
                /* The browser itself says when this page is about to be left, whatever asked for it: a link, a form, a
                   script. It says so only after every handler has had its chance to claim the tap. */
                navigation.addEventListener('navigate', (e) => {
                    if (e.hashChange || e.downloadRequest !== null || e.destination.sameDocument) return;
                    let url;
                    try { url = new URL(e.destination.url); } catch (_) { return; }
                    if (url.origin !== location.origin) return;
                    if (e.sourceElement?.closest?.('[data-no-nav-loader]')) return;
                    raise(aFile(url));
                });
            } else {
                // Asked at the window, after every handler on the page has had its say.
                window.addEventListener('click', (e) => {
                    const a = e.target.closest?.('a[href]');
                    if (!a || e.defaultPrevented || a.hasAttribute('data-no-nav-loader')) return;
                    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                    if ((a.target && a.target !== '_self') || a.hasAttribute('download')) return;
                    const href = a.getAttribute('href') || '';
                    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
                    let url;
                    try { url = new URL(a.href, location.href); } catch (_) { return; }
                    if (url.origin !== location.origin) return;
                    if (url.hash && url.pathname === location.pathname && url.search === location.search) return;
                    raise(aFile(url));
                    setTimeout(() => { if (e.defaultPrevented) clear(); }, 0);
                });
                // Any other road out (a form, a script): nothing to raise here, but the next page opens on a card.
                window.addEventListener('beforeunload', () => { if (!up) leave(); });
            }
            // A page that asks "leave without saving?" may be told no. Its clocks stand still while it asks, so a moment
            // after the answer means it was told to stay; if it was told to go, this page is gone by then.
            window.addEventListener('beforeunload', (e) => { setTimeout(() => { if (up && e.defaultPrevented) clear(); }, 2500); });
            // Seen again after Back or Forward: it is already whole.
            window.addEventListener('pageshow', (e) => {
                if (e.persisted) clear();
            });
            // A link marked to stay out of this, for browsers that name the element only here.
            document.addEventListener('click', (e) => { if (e.target.closest?.('[data-no-nav-loader]')) setTimeout(clear, 0); }, true);
        })();

        /* THE BACK ARROW WALKS BACK when it names the page we came from
         * (2026-11-03, the owner: "please make sure the back of these modules
         * work correctly"). Following its link opened that page as a new
         * visit: Lots, left for its map, came back as a page of its own and
         * the next Back went to the season's dashboard instead of Activities.
         * Going back returns the page as it was left, its own trail with it.
         * Its `from` is not part of the question; a page that handles the
         * arrow itself (the season shell) claims the click first. */
        document.addEventListener('click', (e) => {
            const a = e.target.closest && e.target.closest('#appBackLink');
            if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            if (history.length < 2 || !document.referrer) return;
            let to, ref;
            try { to = new URL(a.href, location.href); ref = new URL(document.referrer); } catch (_) { return; }
            const key = (u) => {
                const q = new URLSearchParams(u.search);
                q.delete('from');
                q.sort();
                return u.origin + u.pathname.replace(/\/+$/, '') + '?' + q.toString();
            };
            if (key(to) !== key(ref) || key(to) === key(new URL(location.href))) return;
            e.preventDefault();
            history.back();
        });
    </script>

    {{-- Messenger dock — community pages + the dashboard (which shows the
         co-farmer feed with its Message buttons). Kept off the schedule pages
         so it stays clear of the AI float. Needs plaza-css tokens, which both
         the community pages and the dashboard include.

         On the homepage the dock comes without its floating button: that
         corner belongs to the farm, and Messages is one tap away in the
         community. The dock itself stays, because the Message icon on every
         card there opens a chat window inside it. --}}
    @auth
        @php $msgrHome = request()->is('app') || request()->routeIs('app.dashboard'); @endphp
        @if (\App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open() && ($msgrHome || request()->is('app/community') || request()->is('app/community/*')))
            @include('community.partials.messenger', ['launcher' => ! $msgrHome])
            {{-- Emoji picker + photo lightbox for the dock (guarded singletons —
                 safe even when the page already includes them). --}}
            @include('community.partials.emoji-js')
            @include('community.partials.lightbox-js')
        @endif
    @endauth

    @stack('sheets')
    {{-- Inside somebody's farm, a way into the Community asks to switch to the worker's own account first. --}}
    @auth
        @if (\App\Support\WorkerContext::inWorkerContext())
            @include('partials.worker-community-switch')
        @endif
    @endauth
    <script>
        /* The question mark knows which guide it wants and how wide the screen
           holding it is — the server cannot measure either. It also blinks
           until it has been opened once for that module, because a help button
           nobody notices is the same as no help button. */
        (() => {
            const btn = document.getElementById('appHelpBtn');
            if (!btn) return;
            const KEY = 'helpSeen:';
            const base = @json(url('/app/help'));
            const device = () => {
                const w = Math.min(window.innerWidth, window.outerWidth || window.innerWidth);
                return w < 768 ? 'mobile' : (w < 1180 ? 'tablet' : 'desktop');
            };
            const seen = (k) => { try { return localStorage.getItem(KEY + k) === '1'; } catch (_) { return true; } };
            const markSeen = (k) => { try { localStorage.setItem(KEY + k, '1'); } catch (_) {} };

            function paint() {
                const key = btn.getAttribute('data-help-key') || '';
                btn.classList.toggle('is-new', !!key && !seen(key));
                btn.setAttribute('href', `${base}/${encodeURIComponent(key)}?device=${device()}`
                    + `&from=${encodeURIComponent(location.pathname + location.search)}`);
            }
            btn.addEventListener('click', () => {
                const key = btn.getAttribute('data-help-key') || '';
                if (key) markSeen(key);
                btn.classList.remove('is-new');
            });
            // The module shell swaps modules without reloading, so the button
            // has to follow whatever is on screen now.
            window.smHelpKey = (key) => { btn.setAttribute('data-help-key', key || ''); paint(); };
            window.addEventListener('resize', paint);
            paint();
        })();
    </script>

    {{-- Asked at most once, of someone who has used the app long enough to
         have a view, and never again once they answer. --}}
    @unless ($isEmbed)
    @include('partials.review-prompt', ['askForReview' => \App\Http\Controllers\ReviewController::shouldAsk()])
    {{-- "Get anee.io on your phone": every now and then until the app is installed, or a day of quiet asked for (2026-10-17, the owner). --}}
    @auth
    @include('partials.install-nudge')
    @endauth
    @endunless

    {{-- The tutorial card: one for the app, painted with whichever screen's
         words a page hands it. Draws nothing until a page asks. The second
         include asks on behalf of any route listed in config('tutorials.routes'),
         so those screens need nothing in their own views. --}}
    @unless ($isEmbed)
    @include('partials.tutorial-modal')
    {{-- Level Up Farmers, now and then, for someone who has not answered yet (App\Support\GroupInvite, 2026-11-24). --}}
    @if (\App\Support\GroupInvite::shouldAsk() && ! request()->routeIs('group.*'))
        @include('partials.group-invite')
    @endif
    @include('partials.tutorial-offer', ['byRoute' => true, 'keys' => [], 'auto' => null])
    {{-- "How to chat with Anee", full screen, for the link on every chat's how-to-ask card. --}}
    @auth
    @include('partials.anee-chat-guide')
    @endauth
    @endunless

    @stack('scripts')
    <script>
        {{-- window.toast lives in the Vite module bundle, which runs after
             inline scripts parse — so flashes wait for DOMContentLoaded. --}}
        @if (session('success')) document.addEventListener('DOMContentLoaded', () => window.toast?.(@json(session('success')), 'success')); @endif
        @if (session('error') && session('tierLock')) document.addEventListener('DOMContentLoaded', () => window.aneeUpgrade?.(@json(session('error')), @json(session('tierLock'))));
        @elseif (session('error')) document.addEventListener('DOMContentLoaded', () => window.toast?.(@json(session('error')), 'error')); @endif

        // Night mode. The class is already on <html> from the head script; this
        // only keeps the switch in sync and handles flipping it.
        (() => {
            const root = document.documentElement;
            const btn = document.getElementById('themeToggle');
            // Kept beside localStorage so the login page still shows the right
            // mode after a logout that follows a toggle on this very page.
            const remember = (dark) => {
                try { document.cookie = 'anisystem-theme=' + (dark ? 'dark' : 'light') + ';path=/;max-age=31536000;SameSite=Lax'; } catch (_) {}
            };

            const paint = () => {
                const dark = root.classList.contains('dark');
                document.getElementById('themeIconMoon')?.classList.toggle('hidden', dark);
                document.getElementById('themeIconSun')?.classList.toggle('hidden', !dark);
                const label = document.getElementById('themeToggleLabel');
                if (label) label.textContent = dark ? 'Day mode' : 'Night mode';
                btn?.setAttribute('aria-checked', dark ? 'true' : 'false');
                btn?.classList.toggle('is-on', dark);
            };

            btn?.addEventListener('click', () => {
                const dark = !root.classList.contains('dark');
                root.classList.add('theme-animating');
                root.classList.toggle('dark', dark);
                localStorage.setItem('anisystem-theme', dark ? 'dark' : 'light');
                remember(dark);
                paint();
                setTimeout(() => root.classList.remove('theme-animating'), 300);
            });

            // Follow the OS only while the user has not made an explicit choice.
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
                if (localStorage.getItem('anisystem-theme')) return;
                root.classList.toggle('dark', e.matches);
                remember(e.matches);
                paint();
            });

            paint();
        })();
    </script>
</body>
</html>
