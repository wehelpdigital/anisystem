{{-- How anee.io works: the season step by step, Anee at every one
     (App\Support\HowItWorks). One partial, two homes: the public page
     /how-it-works ($hwMode 'site') and the full screen tour behind the
     dashboard's card ($hwMode 'app', inside a scrolling modal).

     The picture borrows the owner's favourite piece of another site (a dot
     matrix map whose hub sends drawn routes, with pulses running along
     them, to the places it serves): every step is a field of dots, Anee is
     the hub in the middle of it, and each tool she works with floats at the
     end of a route. A rail runs down the page from the phone at the top and
     fills as you scroll; each hub lights up with Anee's face as it reaches
     her. Tap a tool and it opens to say what it does.

     The phone at the top plays a short film of the real app: the login page,
     then the dashboard as it looks inside (the greeting, the tiles, the tip
     of the day, today's work on a season and its weather, the news feed),
     scrolled the way a thumb would, each note around the phone lighting up
     as its part comes into view; then the Schedules tab, the season's
     modules and its activities board (HowItWorks::phone()['board']). It is drawn at a real phone's width (390px)
     and scaled to the frame, so its sizes are the app's own.

     The script mounts on a root (window.HowItWorks.mount(root, {scroller})),
     so the same code runs on the page (window scroll) and in the modal (the
     modal's own scroll), and sizes nothing until it is on screen. --}}
@php
    $hwMode = $hwMode ?? 'site';
    $hwStages = \App\Support\HowItWorks::stages();
    // On the public site Anee Auto is step 1, the easiest way, as on the
    // homepage and the features page (2026-10-13), and the season by hand
    // follows from step 2; the dashboard's tour keeps the season's own order.
    if ($hwMode === 'site') {
        $hwStages = collect($hwStages)->sortBy(fn ($s) => $s['key'] === 'auto' ? 0 : 1)->values()
            ->map(fn ($s) => $s['key'] === 'auto' ? array_replace($s, ['when' => 'The easiest way']) : $s)->all();
    }
    $hwPhone = \App\Support\HowItWorks::phone();
    $hwPings = \App\Support\HowItWorks::pings();
    // The season the film opens after the dashboard, and its dates.
    $hwB = $hwPhone['board'];
    $hwToday = now(config('app.timezone'));
    $hwStart = $hwToday->copy()->subDays($hwB['day']);
    $hwEnd = $hwStart->copy()->addDays($hwB['length']);
    $hwPct = (int) round($hwB['day'] / $hwB['length'] * 100);
    $hwPrio = ['high' => '#f46a6a', 'medium' => '#f1b44c', 'low' => '#94a3b8'];
    // The activities board's days (the board band's phone; set here since the top's phone went, 2026-10-28).
    $hwDays = [$hwToday->copy()->subDay(), $hwToday, $hwToday->copy()->addDay(), $hwToday->copy()->addDays(3)];
    // A one-path icon, drawn like the app's.
    $hwI = fn (string $d, $w = 2) => '<svg fill="none" stroke="currentColor" stroke-width="' . $w . '" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $d . '"/></svg>';
    $hwBellD = 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9';
    // The top bar's right side and the tab bar, the same on every screen.
    $hwTopR = '<span class="r"><span class="hwr-help">?</span><span class="hwr-bell">' . $hwI($hwBellD) . '<em>1</em></span><span class="hwr-av">' . e($hwPhone['initials']) . '</span></span>';
    $hwTabs = [
        ['Home', '<path stroke-linecap="round" stroke-linejoin="round" d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>'],
        ['Schedules', '<rect x="3" y="5" width="18" height="16" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3 10h18M8 14h2M14 14h2M8 17h2"/>'],
        ['Community', '<path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/>'],
        ['Shop', '<path stroke-linecap="round" stroke-linejoin="round" d="M4 9l1.5-5h13L20 9M4 9h16M4 9v10a1 1 0 001 1h14a1 1 0 001-1V9M9 20v-6h6v6"/>'],
    ];
    $hwNav = fn (int $on) => '<div class="hwr-nav">' . collect($hwTabs)->map(fn ($t, $k) => '<span' . ($k === $on ? ' class="on"' : '') . '><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">' . $t[1] . '</svg>' . $t[0] . '</span>')->implode('') . '</div>';
    // A day's header, left open for what follows it (today's weather).
    $hwDay = fn ($d, $n) => '<div class="hwa-h">' . $hwI('M9 5l7 7-7 7', 2.6) . '<span class="dw">' . strtoupper($d->format('D')) . '</span><b>' . $d->format('M j, y') . '</b>'
        . '<span class="dd">' . $hwI('M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16', 2.4) . '</span><span class="ct">' . $n . '</span><span class="pl">' . $hwI('M12 5v14M5 12h14', 2.2) . '</span>'
        . '<svg class="kb" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>';
    $hwPh = \App\Support\Region::ph();
    $hwLink = function (array $it) use ($hwMode, $hwPh) {
        // Inside the app a tool opens itself; a public page (the guides, the
        // weeds hub) is for the site, or for a tool the app has no door to.
        if ($it['url'] && ($hwMode !== 'app' || ! $it['app'])) {
            return [url($it['url']), $it['key'] === 'guides' ? 'Read the guides' : 'Read more about it'];
        }
        if ($hwMode === 'app') {
            // "name:param" for a route that takes one (the field helpers),
            // "name:a,b" for one that takes two (the Stash's shelf).
            [$hwRoute, $hwParam] = array_pad(explode(':', (string) $it['app'], 2), 2, null);
            if ($hwRoute && \Illuminate\Support\Facades\Route::has($hwRoute)) {
                return [$hwParam ? route($hwRoute, explode(',', $hwParam)) : route($hwRoute), $hwRoute === 'sm.index' ? 'Find it in your schedules' : 'Open it now'];
            }

            return null;
        }
        if ($it['page'] && $hwPh) {
            return [\App\Support\SitePages::url('features', $it['page']), 'Read more about it'];
        }

        return null;
    };
    // Anee's line, a word at a time: every word is there from the start (so
    // nothing jumps and a reader hears it whole); they are only shown in turn.
    $hwTop = $hwMode === 'site' ? 'h1' : 'h2';
    $hwHead = $hwMode === 'site' ? 'h2' : 'h3';
    $hwWords = fn (string $s) => collect(preg_split('/\s+/u', trim($s)))->map(fn ($w, $k) => '<span class="hw-w" style="--k:' . $k . '">' . e($w) . '</span>')->implode(' ');
    // Up top, how many tools there are and how many come with every plan (2026-10-28, the owner: "mention the total number of tools
    // that anee.io has up top"), counted from the list itself, as the dashboard's tour counts them.
    $hwAll = collect($hwStages)->flatMap(fn ($s) => array_filter($s['items']));
    // The first paid plan (2026-12-15): its tools are "on every plan"; the rest are "part of anee.io". No plan is named.
    $hwFirstPlan = \App\Support\Plans::ladder()[0] ?? 'binhi';
    $hwTally = ['tools' => $hwAll->count(), 'free' => $hwAll->filter(fn ($it) => ($it['plan']['tier'] ?? null) === $hwFirstPlan)->count(), 'anee' => $hwAll->filter(fn ($it) => $it['anee'])->count()];
@endphp

@once
@push('head')
<style>
    /* The whirlpool's clock (a registered number, so it can be animated). */
    @property --hw-t { syntax: '<number>'; inherits: false; initial-value: 1; }
    @keyframes hwWhirl { from { --hw-t: 0; } to { --hw-t: 1; } }
    .hw { --swirl: -320deg; --ease: cubic-bezier(.22,1,.36,1); --ink: #eef4e6; --mute: #b9caa8; --soft: #8ea47a; --acc: #f5c518; --leaf: #a8cc7e;
        --pad: 1rem; --rail-x: 50%; --hub: 2.9rem;
        position: relative; color: var(--ink); background: #0d1609; overflow-x: clip; text-align: left; }
    @media (min-width: 640px) { .hw { --pad: 1.5rem; } }
    @media (min-width: 1024px) { .hw { --pad: 2rem; --rail-x: 50%; --hub: 7.5rem; } }
    .hw *, .hw *::before, .hw *::after { box-sizing: border-box; }
    .hw img { max-width: none; }

    /* ---------- the top: the season wheel (2026-10-28) ---------- */
    .hw-hero.is-wheel { padding-bottom: 1.5rem; }
    @media (min-width: 1024px) {
        .hw-hero.is-wheel { display: grid; grid-template-columns: minmax(0, 1.08fr) minmax(0, .92fr); gap: 3rem; align-items: center; max-width: 80rem; margin: 0 auto; padding: 4rem var(--pad) 2rem; text-align: left; }
        .hw-hero.is-wheel .hw-h1, .hw-hero.is-wheel .hw-lede, .hw-hero.is-wheel .hw-tally { margin-left: 0; margin-right: 0; }
        .hw-hero.is-wheel .hw-btns { justify-content: flex-start; }
    }
    .hw-wheel { position: relative; width: min(100% - 4.5rem, 30rem); aspect-ratio: 1; margin: 3.6rem auto 2.6rem; }
    @media (min-width: 1024px) { .hw-wheel { margin: 3rem auto; } }
    .hw-wh-svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .hw-wh-track { fill: none; stroke: rgb(168 204 126 / .22); stroke-width: 2; stroke-dasharray: 2 7; }
    .hw-wh-arc { fill: none; stroke: url(#hwWhG); stroke-width: 3.5; stroke-linecap: round; stroke-dasharray: 1; stroke-dashoffset: 1; transform: rotate(-90deg); transform-origin: 200px 200px;
        animation: hwWhDraw 2.2s var(--ease) .3s forwards; filter: drop-shadow(0 0 6px rgb(245 197 24 / .45)); }
    @keyframes hwWhDraw { to { stroke-dashoffset: 0; } }
    .hw-wh-orbit { transform-origin: 200px 200px; opacity: 0; animation: hwWhIn .5s 2.4s forwards, hwWhSpin var(--spin) linear 2.4s infinite; }
    .hw-wh-orbit circle { fill: #f5c518; } .hw-wh-orbit .halo { fill: rgb(245 197 24 / .25); }
    @keyframes hwWhSpin { to { transform: rotate(360deg); } }
    @keyframes hwWhIn { to { opacity: 1; } }
    /* Anee Auto in the middle: her face, two rings breathing out. */
    .hw-wh-core { position: absolute; left: 50%; top: 50%; width: 46%; aspect-ratio: 1; transform: translate(-50%, -50%); border-radius: 999px; display: grid; place-content: center; justify-items: center; gap: .1rem;
        text-align: center; color: #fff; background: radial-gradient(circle at 50% 35%, #2c4a1a, #13230c 70%); box-shadow: 0 0 0 2px rgb(245 197 24 / .7), 0 0 50px 6px rgb(168 204 126 / .25);
        transition: transform .35s var(--ease), box-shadow .35s var(--ease); animation: hwWhPop .7s var(--ease) .2s both; }
    button.hw-wh-core { cursor: pointer; }
    button.hw-wh-core:hover { transform: translate(-50%, -50%) scale(1.04); box-shadow: 0 0 0 3px #f5c518, 0 0 60px 10px rgb(245 197 24 / .3); }
    .hw-wh-core img { width: 46%; height: auto; }
    .hw-wh-core b { margin-top: .2rem; font-family: var(--font-heading); font-size: clamp(.95rem, 3.4vw, 1.25rem); font-weight: 800; line-height: 1.1; color: var(--acc); }
    .hw-wh-core small { max-width: 11rem; font-size: clamp(.58rem, 2vw, .72rem); font-weight: 700; line-height: 1.3; color: var(--mute); }
    .hw-wh-core > i { position: absolute; inset: 0; border-radius: inherit; border: 2px solid rgb(245 197 24 / .5); animation: hwWhBreath 3.2s ease-out 1s infinite; pointer-events: none; }
    .hw-wh-core > i + i { animation-delay: 2.6s; }
    @keyframes hwWhBreath { from { transform: scale(1); opacity: .9; } to { transform: scale(1.35); opacity: 0; } }
    @keyframes hwWhPop { from { opacity: 0; transform: translate(-50%, -50%) scale(.7); } }
    /* A step on the wheel: its mark and number, its name and its tools outside the ring; lit as the light passes. */
    .hw-wh-node { position: absolute; left: var(--x); top: var(--y); width: clamp(2.6rem, 11vw, 3.6rem); aspect-ratio: 1; transform: translate(-50%, -50%); border-radius: 999px; cursor: pointer;
        animation: hwWhNode .55s var(--ease) both; animation-delay: calc(.5s + var(--k) * .22s); }
    @keyframes hwWhNode { from { opacity: 0; transform: translate(-50%, -50%) scale(.4); } }
    .hw-wh-dot { position: absolute; inset: 0; border-radius: inherit; display: grid; place-items: center; color: var(--leaf); background: #13230c; box-shadow: 0 0 0 2px rgb(168 204 126 / .55);
        transition: transform .3s var(--ease), color .3s var(--ease), box-shadow .3s var(--ease); animation: hwWhLit var(--spin) linear infinite; animation-delay: calc(2.4s + var(--t)); }
    .hw-wh-dot svg { width: 48%; height: 48%; }
    .hw-wh-dot em { position: absolute; right: -.3rem; top: -.3rem; min-width: 1.15rem; height: 1.15rem; padding: 0 .2rem; border-radius: 999px; display: grid; place-items: center; font-style: normal; font-size: .62rem; font-weight: 900; color: #2b2100; background: var(--acc); }
    @keyframes hwWhLit { 0% { color: #2b2100; background: #f5c518; box-shadow: 0 0 0 3px #f5c518, 0 0 26px 6px rgb(245 197 24 / .55); transform: scale(1.12); } 12% { color: #2b2100; background: #f5c518; box-shadow: 0 0 0 3px #f5c518, 0 0 20px 4px rgb(245 197 24 / .35); transform: scale(1.05); } 22%, 100% { color: var(--leaf); background: #13230c; box-shadow: 0 0 0 2px rgb(168 204 126 / .55); transform: none; } }
    .hw-wh-node { transition: transform .3s var(--ease); } .hw-wh-node:hover, .hw-wh-node:focus-visible { transform: translate(-50%, -50%) scale(1.1); }
    .hw-wh-node:hover .hw-wh-l b, .hw-wh-node:focus-visible .hw-wh-l b { color: var(--acc); }
    .hw-wh-l { position: absolute; left: 50%; top: 50%; display: grid; justify-items: center; width: 6rem; text-align: center; pointer-events: none;
        transform: translate(calc(-50% + var(--lx) * clamp(3.1rem, 13vw, 4.4rem)), calc(-50% + var(--ly) * clamp(2.6rem, 11vw, 3.6rem))); }
    .hw-wh-l b { font-size: clamp(.72rem, 2.6vw, .9rem); font-weight: 800; color: #fff; }
    .hw-wh-l small { font-size: clamp(.58rem, 2vw, .68rem); font-weight: 700; color: var(--soft); }
    @media (prefers-reduced-motion: reduce) {
        .hw-wh-arc { animation: none; stroke-dashoffset: 0; } .hw-wh-orbit { animation: none; opacity: 0; }
        .hw-wh-core, .hw-wh-core > i, .hw-wh-node, .hw-wh-dot { animation: none !important; }
    }

    /* ---------- the top: Anee on the phone (before 2026-10-28; its film still drives the bands' phones) ---------- */
    .hw-hero { position: relative; isolation: isolate; padding: 3.2rem var(--pad) 0; text-align: center;
        background: radial-gradient(60rem 32rem at 50% -8%, rgb(134 181 86 / .3), transparent 64%), linear-gradient(180deg, #14250d 0%, #0d1609 100%); }
    .hw-hero::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
        background-image: radial-gradient(rgb(255 255 255 / .14) 1.2px, transparent 1.7px); background-size: 22px 22px;
        -webkit-mask-image: radial-gradient(ellipse 70% 62% at 50% 46%, #000 25%, transparent 78%); mask-image: radial-gradient(ellipse 70% 62% at 50% 46%, #000 25%, transparent 78%); }
    .hw-hero::after { content: ''; position: absolute; left: 50%; top: 52%; width: 44rem; height: 44rem; margin: -22rem 0 0 -22rem; z-index: -1; border-radius: 999px; pointer-events: none;
        background: radial-gradient(closest-side, rgb(168 204 126 / .2), transparent 70%); animation: hwGlow 9s ease-in-out infinite; }
    @keyframes hwGlow { 50% { transform: scale(1.12); opacity: .7; } }
    .hw-kick { display: inline-flex; align-items: center; gap: .6rem; font-size: .72rem; font-weight: 900; letter-spacing: .16em; text-transform: uppercase; color: var(--leaf); }
    .hw-h1 { margin: .9rem auto 0; max-width: 48rem; font-family: var(--font-heading); font-weight: 800; color: #fff;
        font-size: clamp(2.05rem, 5.6vw, 3.75rem); line-height: 1.04; letter-spacing: -.02em; text-wrap: balance; }
    .hw-h1 em { font-style: normal; color: var(--acc); }
    .hw-lede { margin: 1.1rem auto 0; max-width: 40rem; font-size: 1.04rem; line-height: 1.65; color: var(--mute); }
    .hw-btns { margin-top: 1.6rem; display: flex; flex-wrap: wrap; gap: .6rem; justify-content: center; }
    /* The tally up top: how many tools, steps, the ones on every plan and Anee's own, counted up as the page opens. */
    .hw-tally { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .5rem; max-width: 40rem; margin: 1.3rem auto 0; }
    @media (max-width: 560px) { .hw-tally { grid-template-columns: repeat(2, minmax(0, 1fr)); max-width: 22rem; } }
    .hw-tally > span { display: grid; justify-items: center; gap: .15rem; padding: .7rem .5rem; border-radius: 1rem; background: rgb(255 255 255 / .05); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .09);
        animation: hwTally .6s var(--ease) both; }
    .hw-tally > span:nth-child(2) { animation-delay: .08s; } .hw-tally > span:nth-child(3) { animation-delay: .16s; } .hw-tally > span:nth-child(4) { animation-delay: .24s; }
    @keyframes hwTally { from { opacity: 0; transform: translateY(10px) scale(.96); } }
    .hw-tally b { font-family: var(--font-heading); font-size: clamp(1.6rem, 4.5vw, 2.1rem); font-weight: 800; line-height: 1; color: #fff; font-variant-numeric: tabular-nums; }
    .hw-tally small { font-size: .72rem; font-weight: 700; line-height: 1.3; text-align: center; color: var(--mute); }
    .hw-tally > span.is-gold { background: linear-gradient(160deg, rgb(245 197 24 / .16), rgb(245 197 24 / .05)); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .45); }
    .hw-tally > span.is-gold b { color: var(--acc); }
    @media (prefers-reduced-motion: reduce) { .hw-tally > span { animation: none; } }
    .hw-ghost { display: inline-flex; align-items: center; gap: .45rem; padding: .78rem 1.25rem; border-radius: .9rem; font-weight: 800; color: #fff;
        border: 1.5px solid rgb(255 255 255 / .3); background: rgb(255 255 255 / .04); transition: background .28s var(--ease), border-color .28s var(--ease); }
    .hw-ghost:hover { background: rgb(255 255 255 / .1); border-color: rgb(255 255 255 / .5); }
    .hw-ghost svg { width: 1.05rem; height: 1.05rem; transition: transform .28s var(--ease); }
    .hw-ghost:hover svg { transform: translateY(2px); }
    .hw.is-ready .hw-copy > * { animation: hwUp .8s var(--ease) both; }
    .hw.is-ready .hw-copy > :nth-child(2) { animation-delay: .08s; } .hw.is-ready .hw-copy > :nth-child(3) { animation-delay: .16s; } .hw.is-ready .hw-copy > :nth-child(4) { animation-delay: .24s; }
    @keyframes hwUp { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }

    .hw-show { position: relative; margin: 2.4rem auto 0; width: 100%; max-width: 64rem; height: 35.5rem; }
    @media (min-width: 1024px) { .hw-show { height: 33rem; } }
    .hw-show-svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
    .hw-phone { position: absolute; left: 50%; top: 0; z-index: 2; width: 15.5rem; height: 30rem; margin-left: -7.75rem; padding: .5rem; border-radius: 2.5rem;
        background: linear-gradient(160deg, #262d22, #0a0d08 70%);
        box-shadow: 0 50px 90px -40px rgb(0 0 0 / .9), 0 0 0 1px rgb(255 255 255 / .1) inset, 0 0 0 7px rgb(168 204 126 / .07), 0 0 60px -10px rgb(168 204 126 / .35); }
    @media (min-width: 1024px) { .hw-phone { width: 16.5rem; height: 32rem; margin-left: -8.25rem; } }
    .hw.is-ready .hw-phone { animation: hwPhone 1s .2s var(--ease) both; }
    @keyframes hwPhone { from { opacity: 0; transform: translateY(40px) scale(.96); } to { opacity: 1; transform: none; } }
    .hw-scr { position: relative; height: 100%; overflow: hidden; border-radius: 2.05rem; background: #f9fafb; color: #1f2937; text-align: left; }
    .hwr { position: absolute; left: 0; top: 0; width: 390px; height: calc(100% / var(--sc, .6)); transform: scale(var(--sc, .6)); transform-origin: 0 0;
        font-family: var(--font-sans); font-size: 16px; line-height: 1.5; }
    .hwr * { box-sizing: border-box; }
    .hw-scene { position: absolute; inset: 0; display: flex; flex-direction: column; opacity: 0; transform: translateX(26px); pointer-events: none;
        transition: opacity .5s var(--ease), transform .6s var(--ease); }
    .hw-scene.is-on { opacity: 1; transform: none; }
    .hw-scene.is-gone { opacity: 0; transform: translateX(-26px); }
    /* The fingertip: where the next tap lands. */
    .hw-tap { position: absolute; z-index: 9; width: 44px; height: 44px; margin: -22px 0 0 -22px; border-radius: 999px; pointer-events: none;
        background: rgb(20 33 12 / .16); box-shadow: 0 0 0 3px rgb(255 255 255 / .85); opacity: 0; }
    .hw-tap.is-tap { animation: hwTap .55s var(--ease); }
    @keyframes hwTap { 0% { opacity: 0; transform: scale(.4); } 30% { opacity: 1; transform: scale(1); } 100% { opacity: 0; transform: scale(1.6); } }

    /* -- the login page, as anee.io draws it -- */
    .s-login { background: #f9fafb; }
    .hwr-pub { flex: none; display: flex; align-items: center; justify-content: space-between; height: 64px; padding: 0 16px; background: #fff; border-bottom: 1px solid #f3f4f6; }
    .hwr-pub img { height: 28px; width: auto; transform: translateY(-9%); }
    .hwr-burger { display: grid; gap: 5px; width: 22px; }
    .hwr-burger i { height: 2px; border-radius: 2px; background: #374151; }
    .hwr-login { padding: 48px 16px 0; }
    .hwr-login .hwr-h { text-align: center; font-family: var(--font-heading); font-size: 24px; font-weight: 700; color: #1a1a1a; }
    .hwr-login > p { margin-top: 4px; text-align: center; font-size: 14px; color: #4b5563; }
    .hwr-card { margin-top: 24px; padding: 16px; border-radius: 16px; background: #fff; box-shadow: 0 4px 6px -2px rgb(26 26 26 / .05), 0 12px 32px -8px rgb(26 26 26 / .14); }
    .hwr-lab { display: flex; justify-content: space-between; align-items: baseline; margin: 0 0 6px; font-size: 14px; font-weight: 600; color: #1f2937; }
    .hwr-lab a { font-size: 12px; font-weight: 600; color: #3d6823; }
    .hwr-in { position: relative; display: flex; align-items: center; height: 44px; margin-bottom: 16px; padding: 0 16px; border-radius: 12px; background: #fff; border: 1px solid #d1d5db;
        font-size: 16px; color: #1a1a1a; transition: border-color .3s var(--ease), box-shadow .3s var(--ease); }
    .hwr-in .ph { color: #9ca3af; }
    .hwr-in.has .ph { display: none; }
    .hwr-in em { display: inline-block; width: 2px; height: 20px; margin-left: 1px; background: #4a7c2a; opacity: 0; }
    .hwr-in.is-focus { border-color: #6b9f3d; box-shadow: 0 0 0 4px rgb(107 159 61 / .18); }
    .hwr-in.is-focus em { opacity: 1; animation: hwCaret 1s steps(1) infinite; }
    @keyframes hwCaret { 50% { opacity: 0; } }
    .hwr-keep { display: flex; align-items: center; gap: 10px; font-size: 14px; color: #374151; }
    .hwr-keep i { width: 18px; height: 18px; border-radius: 4px; display: grid; place-items: center; background: #2563eb; color: #fff; font-style: normal; font-size: 12px; font-weight: 900; }
    .hwr-btn { display: flex; align-items: center; justify-content: center; gap: 10px; height: 54px; margin-top: 18px; border-radius: 14px; background: #f5c518;
        font-size: 18px; font-weight: 500; color: #1a1a1a; transition: transform .2s var(--ease), filter .2s var(--ease); }
    .hwr-btn.is-press { transform: scale(.97); filter: brightness(.94); }
    .hwr-btn i { display: none; width: 18px; height: 18px; border-radius: 999px; border: 2.5px solid rgb(26 26 26 / .2); border-top-color: #1a1a1a; animation: hwSpin .7s linear infinite; }
    .hwr-btn.is-busy i { display: inline-block; }
    .hwr-sign { margin-top: 20px; text-align: center; font-size: 14px; color: #374151; }
    .hwr-sign b { color: #3d6823; }

    /* -- the dashboard, as the app draws it -- */
    .s-dash { background: #f9fafb; }
    .hwr-top { flex: none; display: flex; align-items: center; gap: 12px; height: 57px; padding: 0 16px; background: #fff; border-bottom: 1px solid #e5e7eb; }
    .hwr-top > img { height: 28px; width: auto; }
    .hwr-top b { display: block; font-size: 16px; font-weight: 700; line-height: 1.25; color: #111827; }
    .hwr-top small { display: block; font-size: 12px; color: #6b7280; line-height: 1.3; }
    .hwr-top .r { margin-left: auto; display: flex; align-items: center; gap: 4px; }
    .hwr-help { width: 36px; height: 36px; border-radius: 999px; display: grid; place-items: center; background: #eef6e5; color: #4a7c2a; font-weight: 800; font-size: 15px; box-shadow: inset 0 0 0 1.5px #cfe3b8; }
    .hwr-bell { position: relative; width: 40px; height: 40px; display: grid; place-items: center; color: #6b7280; }
    .hwr-bell svg { width: 22px; height: 22px; }
    .hwr-bell em { position: absolute; top: 3px; right: 3px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 999px; display: grid; place-items: center;
        background: #ef4444; color: #fff; font-style: normal; font-size: 10px; font-weight: 800; box-shadow: 0 0 0 2px #fff; }
    .hwr-av { width: 40px; height: 40px; border-radius: 999px; display: grid; place-items: center; background: #4a7c2a; color: #fff; font-size: 15px; font-weight: 800; }
    .hwr-view { position: relative; flex: 1; min-height: 0; overflow: hidden; }
    .hwr-list { display: flex; flex-direction: column; gap: 16px; padding: 16px; transition: transform 1.1s var(--ease); }
    .s-dash.is-on .hwr-list > * { animation: hwrUp .55s var(--ease) both; animation-delay: calc(var(--n, 0) * 70ms + 150ms); }
    @keyframes hwrUp { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
    .hwr-list > [data-s] { transition: box-shadow .45s var(--ease); }
    .hwr-list > [data-s].is-hot { box-shadow: 0 0 0 3px rgb(245 197 24 / .85), 0 18px 34px -20px rgb(20 33 12 / .5); }
    .hwr-hero { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 9px 15px; align-items: center; padding: 20px 21px; border-radius: 18px;
        border: 1px solid #cfe0b8; background: linear-gradient(118deg, #f2f8ec, #e2f0d2 22%, #cfe6b6 46%, #e8f4dc 66%, #dceecb 84%, #f2f8ec); }
    .hwr-sky { grid-row: 1 / span 2; width: 54px; height: 54px; border-radius: 999px; overflow: hidden; align-self: center; }
    .hwr-sky svg { width: 100%; height: 100%; display: block; }
    .hwr-hero b { font-family: var(--font-heading); font-size: 21px; font-weight: 800; line-height: 1.2; letter-spacing: -.01em; color: #24380f; }
    .hwr-hero p { margin-top: 3px; font-size: 13px; color: #4c6b33; }
    .hwr-chips { grid-column: 2; display: flex; flex-wrap: wrap; gap: 6px; }
    .hwr-chips span { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700;
        background: #f0f7e8; border: 1px solid #cfe3b8; color: #3d6823; }
    .hwr-chips .rank { background: #fff; border-color: #dfe8d4; color: #4b5563; }
    .hwr-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .hwr-stats div { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 76px; padding: 10px 6px; border-radius: 16px; text-align: center;
        background: #fff; border: 1px solid #e5e7eb; }
    .hwr-stats b { font-size: 22px; font-weight: 800; line-height: 1.1; color: #111827; }
    .hwr-stats b.w { font-size: 15px; }
    .hwr-stats i { margin-top: 3px; font-style: normal; font-size: 10px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #9ca3af; }
    .hwr-stats .lead { background: #f0f7e8; border-color: #cfe3b8; }
    .hwr-stats .lead b { color: #3d6823; } .hwr-stats .lead i { color: #6b9f3d; }
    .hwr-tip { position: relative; padding: 15px 17px; border-radius: 16px; color: #e8efe1; background: linear-gradient(135deg, #10160c 0%, #1c2416 55%, #24301a 100%);
        outline: 2px dashed #86b556; outline-offset: -5px; }
    .hwr-tip .h { display: flex; align-items: center; gap: 10px; }
    .hwr-tip .h > span { width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; background: rgb(255 255 255 / .08); }
    .hwr-tip .h img { width: 22px; height: 22px; object-fit: contain; }
    .hwr-tip small { display: block; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #a8cc7e; }
    .hwr-tip .h b { display: block; font-size: 14px; font-weight: 700; color: #fff; }
    .hwr-tip p { margin-top: 9px; font-size: 15px; line-height: 1.55; }
    .hwr-h { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: -4px; padding: 0 4px; font-size: 16px; font-weight: 700; color: #111827; }
    .hwr-h span { display: inline-flex; align-items: center; gap: 8px; }
    .hwr-h a { font-size: 14px; font-weight: 700; color: #3d6823; }
    .hwr-sched { border-radius: 16px; background: #fff; border: 1px solid #e5e7eb; overflow: hidden; }
    .hwr-cover { display: flex; align-items: center; gap: 8px; min-height: 58px; padding: 9px 16px; background: linear-gradient(120deg, #f4e9dc, #dfc9ac 42%, #cbb08c 68%, #ecdfcd); }
    .hwr-cover span { font-size: 22px; }
    .hwr-cover b { flex: 1; font-size: 16px; font-weight: 700; color: #111827; }
    .hwr-cover svg { width: 18px; height: 18px; color: #6b5a42; }
    .hwr-sb { display: flex; flex-direction: column; gap: 12px; padding: 16px; }
    .hwr-day { padding: 10px 10px 10px; border-radius: 14px; background: #f0f7e8; }
    .hwr-dh { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
    .hwr-when { display: flex; flex-direction: column; align-items: center; min-width: 48px; padding: 4px 6px; border-radius: 9px; background: #4a7c2a; }
    .hwr-when b { font-size: 13px; font-weight: 800; line-height: 1.1; color: #fff; }
    .hwr-when i { font-style: normal; font-size: 9px; font-weight: 700; color: rgb(255 255 255 / .85); }
    .hwr-dt b { display: block; font-size: 13px; font-weight: 800; color: #1f2937; line-height: 1.2; }
    .hwr-dt i { display: block; font-style: normal; font-size: 11px; color: #6b7280; }
    .hwr-rail { overflow: hidden; border-radius: 11px; }
    .hwr-track { display: flex; transition: transform .55s var(--ease); }
    .hwr-task { flex: 0 0 100%; display: flex; flex-direction: column; gap: 4px; padding: 10px 11px 10px; border-radius: 11px; background: #fff; border: 1px solid #e5e7eb;
        border-left: 3px solid var(--p); }
    .hwr-task .t { display: flex; align-items: center; gap: 6px; }
    .hwr-task .ty { font-size: 10px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: #9ca3af; }
    .hwr-task .pr { margin-left: auto; padding: 2px 6px; border-radius: 999px; font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em;
        color: var(--p); background: color-mix(in srgb, var(--p) 18%, transparent); }
    .hwr-task .n { font-size: 13.5px; font-weight: 700; line-height: 1.35; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hwr-task .f { display: flex; flex-wrap: wrap; gap: 2px 10px; font-size: 11px; font-weight: 600; color: #6b7280; }
    .hwr-task .f span { display: inline-flex; align-items: center; gap: 3px; }
    .hwr-task .f svg { width: 11px; height: 11px; }
    .hwr-task.is-done { border-left-color: #4a7c2a; }
    .hwr-task.is-done .n { color: #9ca3af; text-decoration: line-through; }
    .hwr-task .ok { display: none; margin-left: 6px; padding: 2px 6px; border-radius: 999px; background: #e4f0d6; color: #3d6823; font-size: 9px; font-weight: 800; text-transform: uppercase; }
    .hwr-task.is-done .ok { display: inline-block; }
    .hwr-dots { display: flex; justify-content: center; gap: 5px; margin-top: 8px; }
    .hwr-dots i { width: 6px; height: 6px; border-radius: 999px; background: #c9dcb4; transition: width .3s var(--ease), background-color .3s var(--ease); }
    .hwr-dots i.on { width: 16px; background: #4a7c2a; }
    .hwr-wx { padding: 10px 11px 9px; border-radius: 14px; border: 1px solid #e5e7eb; background: #fff; }
    .hwr-wx .pl { font-size: 11px; font-weight: 700; color: #4b5563; }
    .hwr-wx .pl b { font-weight: 800; color: #1f2937; }
    .hwr-wx .row { display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; margin-top: 8px; text-align: center; }
    .hwr-wx .row span { display: flex; flex-direction: column; align-items: center; gap: 1px; padding: 5px 0; border-radius: 9px; font-size: 10px; font-weight: 700; color: #6b7280; }
    .hwr-wx .row span:first-child { background: #f0f7e8; color: #3d6823; }
    .hwr-wx .row em { font-style: normal; font-size: 20px; line-height: 1.2; }
    .hwr-wx .row b { font-size: 12px; font-weight: 800; color: #1f2937; }
    .hwr-wx .ad { margin-top: 8px; padding-top: 7px; border-top: 1px solid #f1f4ee; font-size: 10.5px; line-height: 1.5; color: #4b5563; }
    .hwr-open { display: flex; align-items: center; justify-content: center; height: 44px; border-radius: 12px; background: linear-gradient(135deg, #4a7c2a, #3d6823); color: #fff; font-size: 14px; font-weight: 700; }
    .hwr-post { border-radius: 16px; background: #fff; border: 1px solid #e5e7eb; overflow: hidden; }
    .hwr-post .who { display: flex; align-items: center; gap: 10px; padding: 12px 14px 8px; }
    .hwr-post .who > i { width: 40px; height: 40px; border-radius: 999px; display: grid; place-items: center; font-style: normal; font-size: 14px; font-weight: 800; color: #fff; background: hsl(var(--h) 45% 42%); }
    .hwr-post .who b { display: block; font-size: 14px; font-weight: 700; color: #111827; }
    .hwr-post .who small { display: block; font-size: 12px; color: #9ca3af; }
    .hwr-post p { padding: 0 14px 10px; font-size: 14px; line-height: 1.5; color: #1f2937; }
    .hwr-post .pic { height: 150px; background: #9bbf72 center / cover no-repeat; }
    .hwr-post .re { display: flex; gap: 16px; padding: 10px 14px; font-size: 13px; font-weight: 700; color: #6b7280; }
    .hwr-nav { flex: none; display: grid; grid-template-columns: repeat(4, 1fr); padding: 8px 6px 12px; background: #fff; border-top: 1px solid #e5e7eb; }
    .hwr-nav span { display: flex; flex-direction: column; align-items: center; gap: 3px; font-size: 11px; font-weight: 600; color: #6b7280; }
    .hwr-nav span.on { color: #3d6823; }
    .hwr-nav svg { width: 22px; height: 22px; }
    .hwr-top > div { min-width: 0; }
    .hwr-top > div b, .hwr-top > div small { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hwr-back { flex: none; display: grid; margin-left: -4px; color: #6b7280; }
    .hwr-back svg { width: 24px; height: 24px; }

    /* -- after the dashboard: the Schedules tab, a season's modules, its activities board -- */
    .s-list, .s-hub, .s-acts { background: #f1f3f5; }
    .s-list.is-on .hwr-list > *, .s-hub.is-on .hwr-list > *, .s-acts.is-on .hwr-list > * { animation: hwrUp .55s var(--ease) both; animation-delay: calc(var(--n, 0) * 70ms + 150ms); }
    .s-hub .hwr-list, .s-acts .hwr-list { gap: 12px; }
    .hwl-open, .hwr-list > .hwh-cta { transition: scale .2s var(--ease), box-shadow .45s var(--ease); }
    .hwl-open.is-press, .hwh-cta.is-press { scale: .97; }
    /* The board band's phone: the same board, with its sheets, the drag and Growth Stages. */
    .s-growth { background: #f1f3f5; }
    .s-growth.is-on .hwr-list > * { animation: hwrUp .55s var(--ease) both; animation-delay: calc(var(--n, 0) * 70ms + 150ms); }
    .s-growth .hwr-list { gap: 12px; }
    .hw-tap { transition: opacity .3s ease; }
    .hw-tap.is-hold { opacity: 1; animation: none; transition: left .9s var(--ease), top .9s var(--ease), opacity .3s ease; }
    .s-board .hwa-c { max-height: 260px; overflow: hidden;
        transition: opacity .4s var(--ease), max-height .55s var(--ease), padding .55s var(--ease), margin .55s var(--ease), border-width .55s var(--ease), filter .3s ease; }
    .s-board .hwa-c.is-dragging { opacity: .3; filter: grayscale(.5); outline: 2px dashed #b9c6a8; outline-offset: -2px; }
    .s-board .hwa-c.is-gone { max-height: 0; opacity: 0; padding-top: 0; padding-bottom: 0; border-width: 0; margin-top: -10px; outline: 0; }
    .s-board .hwb-ghost { position: absolute; z-index: 6; margin: 0; max-height: none; pointer-events: none; opacity: .75; box-shadow: 0 18px 40px rgb(15 23 42 / .3);
        transition: transform .9s var(--ease), opacity .3s ease; }
    .s-board .hwb-ghost.is-up { transform: translate(6px, -6px) scale(1.03); }
    .s-board .hwb-ghost.is-drop { opacity: 0; }
    .s-board .hwa-rest { transition: background-color .3s ease, border-color .3s ease; }
    .s-board .hwa-rest.is-over { background: #f3f8ec; border-color: #6b9f3d; }
    .hwb-fold { display: grid; grid-template-rows: 1fr; transition: grid-template-rows .55s var(--ease), margin .55s var(--ease); }
    .hwb-fold > div { min-height: 0; overflow: hidden; }
    .hwb-fold.is-shut { grid-template-rows: 0fr; margin-top: -12px; }
    /* A note on a day, as the board draws one. */
    .hwb-memo { position: relative; max-height: 150px; overflow: hidden; padding: 6px 54px 7px 10px; border-radius: 9.6px; background: #fffbeb; border: 1px dashed #fde68a; color: #78350f;
        transition: max-height .55s var(--ease), opacity .45s var(--ease), padding .55s var(--ease), margin .55s var(--ease), border-width .55s var(--ease); }
    .hwb-memo.is-shut { max-height: 0; opacity: 0; padding-top: 0; padding-bottom: 0; border-width: 0; margin-bottom: -10px; }
    .hwb-memo .tag { display: flex; align-items: center; gap: 4px; font-size: 9px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #b45309; }
    .hwb-memo .tag svg { width: 11px; height: 11px; }
    .hwb-memo b { display: block; margin-top: 3px; font-size: 12.5px; font-weight: 800; color: #111827; }
    .hwb-memo p { margin-top: 2px; font-size: 12.8px; line-height: 1.5; }
    .hwb-memo .kb { position: absolute; top: 7px; right: 28px; width: 18px; height: 18px; color: #b45309; }
    .hwb-memo .grip { position: absolute; top: 8px; right: 8px; width: 15px; height: 15px; color: #fde68a; }
    /* The sheets that rise over the board. */
    .hwb-sheet { position: absolute; inset: 0; z-index: 20; }
    .hwb-sheet::before { content: ''; position: absolute; inset: 0; background: rgb(17 24 39 / .45); opacity: 0; transition: opacity .35s var(--ease); }
    .hwb-sheet.is-on::before { opacity: 1; }
    .hwb-panel { position: absolute; left: 0; right: 0; bottom: 0; max-height: 94%; display: flex; flex-direction: column; overflow: hidden; border-radius: 24px 24px 0 0; background: #fff;
        box-shadow: 0 -10px 40px -20px rgb(0 0 0 / .4); transform: translateY(105%); transition: transform .45s var(--ease); }
    .hwb-sheet.is-on .hwb-panel { transform: none; }
    .hwb-grab { flex: none; width: 44px; height: 5px; margin: 10px auto 4px; border-radius: 999px; background: #d1d5db; }
    .hwb-sh { flex: none; display: flex; align-items: center; justify-content: space-between; padding: 10px 20px 14px; border-bottom: 1px solid #f3f4f6; }
    .hwb-sh b { font-family: var(--font-heading); font-size: 18px; font-weight: 800; color: #111827; }
    .hwb-sh svg { width: 22px; height: 22px; color: #4b5563; }
    .hwb-rows { display: grid; gap: 2px; padding: 10px 14px 18px; }
    .hwb-row { display: flex; align-items: center; gap: 14px; padding: 10px 12px; border-radius: 12px; font-size: 15px; font-weight: 600; color: #374151; transition: background-color .3s var(--ease); }
    .hwb-row i { flex: none; width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; background: #f3f8ec; }
    .hwb-row i img { width: 22px; height: 22px; object-fit: contain; }
    .hwb-row i img.face { width: 26px; height: 26px; border-radius: 999px; object-fit: cover; }
    .hwb-row i svg { width: 20px; height: 20px; color: #9ca3af; }
    .hwb-row.p i { width: 22px; background: none; }
    .hwb-row.back { color: #6b7280; }
    .hwb-row.back i { background: #f3f4f6; }
    .hwb-row.on { background: #f0f7e8; }
    .hwb-row.on::after { content: '✓'; margin-left: auto; color: #9ca3af; }
    .hwb-row.is-hot { background: #e4efd4; }
    .hwb-mview { flex: 1; min-height: 0; overflow: hidden; }
    .hwb-mlist { transition: transform .8s var(--ease); }
    /* The note editor. */
    .hwb-ed { display: flex; flex-direction: column; gap: 9px; padding: 14px 20px 10px; }
    .hwb-media { display: grid; grid-template-columns: repeat(6, 1fr); gap: 6px; }
    .hwb-media span { display: flex; flex-direction: column; align-items: center; gap: 3px; padding: 7px 0 6px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 11px; font-weight: 600; color: #374151; }
    .hwb-media svg { width: 17px; height: 17px; }
    .hwb-media .rec { width: 13px; height: 13px; margin: 2px; border-radius: 999px; background: #ef4444; }
    .hwb-media .emo { font-style: normal; font-size: 15px; line-height: 17px; }
    .hwb-lab { font-size: 14px; font-weight: 600; color: #1f2937; }
    .hwb-lab em { font-style: normal; color: #ef4444; }
    .hwb-ed .hwr-in { margin: -4px 0 0; }
    .hwb-cap { font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .hwb-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: -4px; }
    .hwb-chips span { max-width: 100%; padding: 4px 11px; border-radius: 999px; border: 1px solid #e5e7eb; font-size: 12px; font-weight: 600; color: #374151; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        transition: background-color .3s var(--ease), border-color .3s var(--ease), color .3s var(--ease); }
    .hwb-chips span.on { background: #4a7c2a; border-color: #4a7c2a; color: #fff; }
    .hwb-box { overflow: hidden; border: 1px solid #e5e7eb; border-radius: 12px; }
    .hwb-tools { display: flex; align-items: center; gap: 15px; padding: 9px 12px; background: #f9fafb; border-bottom: 1px solid #e5e7eb; font-size: 15px; color: #374151; }
    .hwb-tools span:first-child { font-size: 13px; }
    .hwb-text { min-height: 92px; padding: 11px 14px; font-size: 15px; line-height: 1.5; color: #111827; }
    .hwb-text .ph { color: #9ca3af; }
    .hwb-text.has .ph { display: none; }
    .hwb-text em { display: inline-block; width: 2px; height: 18px; margin-left: 1px; vertical-align: -3px; background: #4a7c2a; opacity: 0; }
    .hwb-text.is-focus em { opacity: 1; animation: hwCaret 1s steps(1) infinite; }
    .hwb-hint { font-size: 11.5px; color: #6b7280; }
    .hwb-foot { flex: none; display: flex; align-items: center; gap: 12px; padding: 12px 20px 16px; border-top: 1px solid #f3f4f6; }
    .hwb-foot .c { padding: 0 8px; font-size: 15px; font-weight: 600; color: #374151; }
    .hwb-save { flex: 1; display: grid; place-items: center; height: 48px; border-radius: 12px; background: #4a7c2a; color: #fff; font-size: 16px; font-weight: 700; transition: scale .2s var(--ease); }
    .hwb-save.is-press { scale: .97; }
    /* Growth Stages, as the module draws it. */
    .hwg-pills { display: flex; gap: 10px; }
    .hwg-pills span { display: inline-flex; align-items: center; gap: 8px; height: 40px; padding: 0 16px; border-radius: 999px; font-size: 15px; font-weight: 600; }
    .hwg-pills svg { width: 18px; height: 18px; }
    .hwg-pills .m { background: #fff; border: 1.5px dashed #d1d5db; color: #374151; }
    .hwg-pills .on { background: #4a7c2a; color: #fff; box-shadow: 0 6px 14px -8px rgb(74 124 42 / .8); }
    .hwg-date { display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 700; color: #6b7280; }
    .hwg-date span { display: inline-flex; align-items: center; gap: 6px; padding: 6px 13px; border-radius: 999px; border: 1px solid #cfe3b8; background: #f0f7e8; color: #3d6823; }
    .hwg-date svg { width: 15px; height: 15px; }
    .hwg-all { align-self: flex-start; padding: 6px 14px; border-radius: 8px; background: #fff; border: 1px solid #e5e7eb; font-size: 14px; font-weight: 600; color: #374151; }
    .hwg-card { overflow: hidden; border-radius: 16px; background: #fff; border: 1px solid #e5e7eb; box-shadow: 0 16px 40px -30px rgb(16 22 12 / .35); }
    .hwg-top { position: relative; overflow: hidden; display: flex; align-items: center; gap: 11px; padding: 13px 14px; color: #e8efe1;
        background: linear-gradient(135deg, #10160c 0%, #1c2416 55%, #24301a 100%); }
    .hwg-top::before { content: ''; position: absolute; inset: -40% -10%; pointer-events: none; background: radial-gradient(closest-side, rgb(134 181 86 / .28), transparent 70%); opacity: .7; }
    .hwg-top > * { position: relative; }
    .hwg-top > svg { flex: none; width: 16px; height: 16px; color: #a8cc7e; }
    .hwg-card.is-open .hwg-top > svg { transform: rotate(90deg); }
    .hwg-top .e { font-size: 27px; line-height: 1; }
    .hwg-top .l { min-width: 0; }
    .hwg-top b { display: block; font-size: 15.5px; font-weight: 800; color: #f1f6ec; }
    .hwg-top .c { display: block; font-size: 11.5px; font-weight: 700; color: #cdd8c0; }
    .hwg-top .md { display: block; margin-top: 2px; font-size: 10.5px; line-height: 1.35; color: #8fa383; }
    .hwg-chip { display: inline-flex; margin-top: 5px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; color: #dcedc8; border: 1px solid rgb(168 204 126 / .3);
        background: linear-gradient(115deg, #223618, #3d6823, #4a7c2a, #223618); }
    .hwg-age { flex: none; margin-left: auto; text-align: right; }
    .hwg-age b { font-size: 21.6px; line-height: 1; color: #d6e8bf; }
    .hwg-age i { font-style: normal; font-size: 10px; font-weight: 800; letter-spacing: .06em; color: #9dc178; }
    .hwg-body { padding: 14px; }
    .hwg-stage { font-size: 16.8px; font-weight: 800; color: #111827; }
    .hwg-what { margin-top: 3px; font-size: 13.6px; line-height: 1.5; color: #4b5563; }
    .hwg-bar { display: block; height: 6.4px; margin-top: 10px; border-radius: 999px; background: #e5e7eb; overflow: hidden; }
    .hwg-bar i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #4a7c2a, #a8cc7e, #4a7c2a); }
    .hwg-next { margin-top: 5px; font-size: 11.5px; color: #6b7280; }
    .hwg-needs { margin-top: 11px; padding: 10px 11px; border-radius: 11px; background: rgb(107 159 61 / .14); color: #3f6220; font-size: 13.4px; line-height: 1.5; }
    .hwg-lists { display: grid; gap: 8px; margin-top: 13px; }
    .hwg-list { padding: 10px 12px; border-radius: 13px; }
    .hwg-list .hwg-h { display: flex; align-items: center; gap: 6px; margin-bottom: 6px; font-size: 10.2px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .hwg-list .hwg-h svg { width: 14px; height: 14px; }
    .hwg-list li { display: flex; gap: 6px; font-size: 12.8px; line-height: 1.45; }
    .hwg-list li::before { content: ''; flex: none; width: 5.6px; height: 5.6px; margin-top: 7px; border-radius: 999px; background: currentColor; opacity: .5; }
    .hwg-list li + li { margin-top: 5px; }
    .hwg-do { background: rgb(107 159 61 / .14); color: #3f6220; }
    .hwg-watch { background: rgb(217 130 20 / .12); color: #92400e; }
    .hwg-steps { display: grid; gap: 5px; margin-top: 13px; padding-top: 10px; border-top: 1px dashed #e5e7eb; }
    .hwg-step { display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: #6b7280; }
    .hwg-step i { flex: none; width: 9.6px; height: 9.6px; margin-top: 5px; border-radius: 999px; background: #d1d5db; }
    .hwg-step.is-past i { background: #6b9f3d; }
    .hwg-step.is-now { font-weight: 700; color: #111827; }
    .hwg-step.is-now i { background: #6b9f3d; box-shadow: 0 0 0 3px rgb(107 159 61 / .25); }
    .hwg-step em { margin-left: auto; font-style: normal; opacity: .7; font-variant-numeric: tabular-nums; }
    .hwg-warn { display: flex; gap: 9px; padding: 11px 13px; border-radius: 13px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 12.5px; line-height: 1.5; }
    .hwg-warn svg { flex: none; width: 17px; height: 17px; margin-top: 1px; color: #b45309; }

    /* The season list. */
    .hwl-hero { padding: 17px 18px; border-radius: 16px; border: 1px solid #e5e7eb; background: linear-gradient(180deg, #aeb4be, #cfd2d7); }
    .hwl-left { display: flex; align-items: center; gap: 14px; }
    .hwl-ico { flex: none; width: 66px; height: 66px; border-radius: 999px; display: grid; place-items: center; background: rgb(255 255 255 / .9); color: #4a7c2a; }
    .hwl-ico svg { width: 30px; height: 30px; }
    .hwl-say { min-width: 0; padding: 10px 13px; border-radius: 14px; background: rgb(255 255 255 / .9); box-shadow: 0 1px 2px rgb(15 23 42 / .05); }
    .hwl-say b { display: block; font-family: var(--font-heading); font-size: 18px; font-weight: 800; line-height: 1.25; color: #111827; }
    .hwl-say p { margin-top: 4px; font-size: 13px; line-height: 1.45; color: #6b7280; }
    .hwl-say strong { color: #1f2937; }
    .hwl-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 14px; }
    .hwl-stats div { display: flex; flex-direction: column; align-items: center; padding: 8px 4px; border-radius: 12px; background: #fafafb; border: 1px solid #e5e7eb; }
    .hwl-stats b { font-size: 19px; font-weight: 800; line-height: 1.25; color: #1f2937; }
    .hwl-stats i { font-style: normal; font-size: 10px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .hwl-stats .on { background: #edf3e5; border-color: #b9d79c; }
    .hwl-stats .on b, .hwl-stats .on i { color: #3d6823; }
    .hwl-add { display: flex; align-items: center; justify-content: center; gap: 10px; height: 50px; border-radius: 16px; color: #fff; font-size: 15px; font-weight: 800;
        background: linear-gradient(115deg, #7bb24a, #4a7c2a 30%, #3d6823 55%, #6b9f3d 80%, #8fc96a); box-shadow: 0 10px 22px -12px rgb(61 104 35 / .65); }
    .hwl-add svg { width: 20px; height: 20px; }
    .hwl-search { display: flex; align-items: center; gap: 12px; height: 44px; padding: 0 14px; border-radius: 12px; background: #fff; border: 1px solid #d1d5db; color: #9ca3af; font-size: 16px; }
    .hwl-search svg { width: 20px; height: 20px; }
    .hwl-pills { display: flex; justify-content: space-between; margin-top: -4px; }
    .hwl-pills span { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; background: #fff; border: 1px solid #e5e7eb; font-size: 12px; font-weight: 700; color: #4b5563; }
    .hwl-pills svg { width: 15px; height: 15px; }
    .hwl-card { overflow: hidden; border-radius: 16px; background: #fff; border: 1px solid #f3f4f6; box-shadow: 0 1px 3px rgb(26 26 26 / .06), 0 4px 14px -4px rgb(26 26 26 / .08); }
    .hwl-cover { display: flex; align-items: center; gap: 10px; min-height: 58px; padding: 9px 13px; background: linear-gradient(120deg, #f4e9dc, #dfc9ac 42%, #cbb08c 68%, #ecdfcd); }
    .hwl-cover > span { font-size: 22px; }
    .hwl-cover b { flex: 1; min-width: 0; font-family: var(--font-heading); font-size: 14.5px; font-weight: 800; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hwl-cover i { display: grid; color: #6b5a42; }
    .hwl-cover svg { width: 18px; height: 18px; }
    .hwl-body { display: flex; flex-direction: column; align-items: flex-start; padding: 14px 15px 16px; }
    .hwl-body .d { font-size: 12.5px; color: #6b7280; }
    .hwl-body .s { margin-top: 8px; font-size: 12.8px; font-weight: 700; color: #3d6823; }
    .hwl-bar { align-self: stretch; height: 6px; margin-top: 8px; border-radius: 999px; background: #f3f4f6; overflow: hidden; }
    .hwl-bar i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #4a7c2a, #6b9f3d); }
    .hwl-dates { align-self: stretch; display: flex; justify-content: space-between; margin-top: 5px; font-size: 11px; color: #9ca3af; }
    .hwl-dates b { font-weight: 700; color: #1f2937; }
    .hwl-meta { display: flex; gap: 14px; margin-top: 10px; font-size: 11.5px; color: #4b5563; }
    .hwl-meta span { display: inline-flex; align-items: center; gap: 4px; }
    .hwl-meta svg { width: 14px; height: 14px; }
    .hwl-made { display: inline-flex; align-items: center; gap: 5px; margin-top: 10px; padding: 3px 9px; border-radius: 999px; background: #f9fafb; border: 1px solid #e5e7eb;
        font-size: 10.5px; font-weight: 600; color: #6b7280; }
    .hwl-made svg { width: 12px; height: 12px; }
    .hwl-open { align-self: stretch; display: flex; align-items: center; justify-content: center; height: 44px; margin-top: 16px; border-radius: 12px; color: #fff; font-size: 16px; font-weight: 600;
        background: linear-gradient(120deg, #2f5219, #4a7c2a 28%, #6b9f3d 52%, #4a7c2a 76%, #2f5219); }
    /* A season's modules. */
    .hwh-card { position: relative; overflow: hidden; border-radius: 16px; background: #fff; border: 1px solid #f3f4f6; box-shadow: 0 1px 3px rgb(26 26 26 / .06), 0 4px 14px -4px rgb(26 26 26 / .08); }
    .hwh-card::before { content: ''; position: absolute; inset: 0 0 auto 0; height: 5px; background: linear-gradient(90deg, #4a7c2a, #8fc96a 55%, #4a7c2a); }
    .hwh-in { padding: 20px 17px 14px; }
    .hwh-row { display: flex; align-items: flex-start; gap: 8px; }
    .hwh-row .t { flex: 1; min-width: 0; font-family: var(--font-heading); font-size: 22px; font-weight: 800; line-height: 1.15; color: #111827; }
    .hwh-row .pen { flex: none; width: 32px; height: 32px; border-radius: 999px; display: grid; place-items: center; background: #f3f8ec; color: #3d6823; }
    .hwh-row .pen svg { width: 15px; height: 15px; }
    .hwh-row .st { flex: none; padding: 3px 9px; border-radius: 999px; background: #e4efd4; color: #3d6823; font-size: 10px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .hwh-in .d { margin-top: 6px; font-size: 13.5px; color: #6b7280; }
    .hwh-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
    .hwh-chips span { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; background: #f9fafb; border: 1px solid #e5e7eb; font-size: 12px; font-weight: 700; color: #374151; }
    .hwh-foot { display: flex; gap: 8px; padding: 10px 13px; background: #f9fafb; border-top: 1px solid #f3f4f6; }
    .hwh-foot span { flex: 1; display: flex; align-items: center; justify-content: center; height: 32px; border-radius: 10px; font-size: 12.5px; font-weight: 600; }
    .hwh-foot .a { background: #fff; border: 1px solid #e5e7eb; color: #374151; }
    .hwh-foot .c { color: #fff; background: linear-gradient(120deg, #2f5219, #4a7c2a 28%, #6b9f3d 52%, #4a7c2a 76%, #2f5219); }
    .hwr-tip .ask { margin-top: 8px; font-size: 12px; font-weight: 800; color: #a8cc7e; }
    .hwh-cta { position: relative; overflow: hidden; display: flex; align-items: center; gap: 12px; padding: 14px 15px; border-radius: 16px; background: #fff; border: 1px solid #e5e7eb; }
    .hwh-cta::before { content: ''; position: absolute; inset: 0 auto 0 0; width: 5px; background: var(--a); }
    .hwh-cta .chip { flex: none; width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; background: var(--a); }
    .hwh-cta .chip img { width: 28px; height: 28px; object-fit: contain; }
    .hwh-cta .tx { min-width: 0; }
    .hwh-cta b { display: flex; align-items: center; gap: 8px; font-size: 16px; font-weight: 700; line-height: 1.25; color: #111827; }
    .hwh-cta em { padding: 2px 10px; border-radius: 999px; background: rgb(240 200 0 / .2); color: #c79e00; font-style: normal; font-size: 12px; font-weight: 600; }
    .hwh-cta small { display: block; margin-top: 2px; font-size: 14px; line-height: 1.4; color: #6b7280; }
    .hwh-cta > svg { flex: none; margin-left: auto; width: 22px; height: 22px; color: var(--a); opacity: .75; }
    .hwh-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .hwh-grid > span { display: flex; align-items: center; gap: 10px; min-width: 0; padding: 11px 12px; border-radius: 16px; background: #fff; border: 1px solid #f3f4f6;
        box-shadow: 0 1px 3px rgb(26 26 26 / .06), 0 4px 14px -4px rgb(26 26 26 / .08); }
    .hwh-grid i { flex: none; width: 37px; height: 37px; border-radius: 10px; display: grid; place-items: center; background: #f3f8ec; }
    .hwh-grid i img { width: 24px; height: 24px; object-fit: contain; }
    .hwh-grid i img.face { width: 28px; height: 28px; border-radius: 999px; object-fit: cover; }
    .hwh-grid b { flex: 1; min-width: 0; font-size: 13.4px; font-weight: 700; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hwh-grid em { flex: none; padding: 2px 10px; border-radius: 999px; background: #e4efd4; color: #2d5016; font-style: normal; font-size: 12px; font-weight: 600; }
    /* The activities board. */
    .hwa-tools { flex: none; display: flex; gap: 6px; padding: 12px 16px 2px; }
    .hwa-tools span, .hwa-ver span { position: relative; height: 36px; min-width: 36px; display: grid; place-items: center; border-radius: 8px; background: #fff; border: 1px solid #e5e7eb; color: #374151; }
    .hwa-tools svg, .hwa-ver svg { width: 18px; height: 18px; }
    .hwa-tools .m { display: flex; align-items: center; gap: 6px; padding: 0 10px; font-size: 14px; font-weight: 600; }
    .hwa-tools em { position: absolute; top: -7px; right: -7px; min-width: 18px; height: 18px; padding: 0 4px; border-radius: 999px; display: grid; place-items: center;
        background: #ef4444; color: #fff; font-style: normal; font-size: 10px; font-weight: 800; box-shadow: 0 0 0 2px #fff; }
    .hwa-ver { display: flex; gap: 4px; }
    .hwa-ver .sel { flex: 1; display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 14px; font-weight: 600; }
    .hwa-ver .add { background: #4a7c2a; border-color: #4a7c2a; color: #fff; }
    .hwa-ver .ai { overflow: hidden; padding: 0; }
    .hwa-ver .ai img { width: 30px; height: 30px; border-radius: 8px; object-fit: cover; }
    .hwa-g { overflow: hidden; border-radius: 16px; background: #fff; border: 1px solid #f3f4f6; border-left: 4px solid var(--c);
        box-shadow: 0 1px 3px rgb(26 26 26 / .06), 0 4px 14px -4px rgb(26 26 26 / .08); }
    .hwa-h { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; padding: 10px 10px 10px 9px;
        background: linear-gradient(115deg, color-mix(in srgb, var(--c) 12%, #fff), color-mix(in srgb, var(--c) 26%, #fff) 32%, color-mix(in srgb, var(--c) 13%, #fff) 64%, color-mix(in srgb, var(--c) 22%, #fff)); }
    .hwa-h > svg { flex: none; width: 16px; height: 16px; color: var(--c); transition: transform .4s var(--ease); }
    .hwa-g.is-open .hwa-h > svg:first-child { transform: rotate(90deg); }
    .hwa-h .dw { font-size: 13px; font-weight: 800; letter-spacing: .02em; color: var(--c); }
    .hwa-h b { font-size: 16px; font-weight: 800; color: #111827; }
    .hwa-h .dd { width: 22px; height: 22px; border-radius: 999px; display: grid; place-items: center; border: 1.5px dashed #9ca3af; color: #6b7280; }
    .hwa-h .dd svg { width: 12px; height: 12px; }
    .hwa-h .ct { margin-left: auto; min-width: 28px; padding: 2px 9px; border-radius: 999px; text-align: center; background: rgb(255 255 255 / .8); color: var(--c); font-size: 11px; font-weight: 700; }
    .hwa-h .pl { display: grid; margin: 0 4px; color: #4b5563; }
    .hwa-h .pl svg { width: 20px; height: 20px; }
    .hwa-h .kb { width: 18px; height: 18px; color: #4b5563; }
    .hwa-h .br { flex-basis: 100%; height: 0; }
    .hwa-h .wx { margin-left: 2px; display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; background: rgb(255 255 255 / .85);
        font-size: 10.5px; font-weight: 700; color: #1f2937; }
    .hwa-h .wx i { max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-style: normal; color: #374151; }
    .hwa-b { display: grid; grid-template-rows: 0fr; transition: grid-template-rows .6s var(--ease); }
    .hwa-b > div { min-height: 0; overflow: hidden; }
    .hwa-g.is-open .hwa-b { grid-template-rows: 1fr; }
    .hwa-in { display: grid; gap: 10px; padding: 11px; }
    .hwa-c { padding: 12px 13px; border-radius: 13.6px; background: #fff; border: 1px solid #eef0f3; border-left: 4px solid var(--p); transition: opacity .4s var(--ease); }
    .hwa-c.is-done { opacity: .8; }
    .hwa-btns { display: flex; gap: 9px; }
    .hwa-btns span { width: 34px; height: 34px; border-radius: 9.6px; display: grid; place-items: center; }
    .hwa-btns svg { width: 17px; height: 17px; }
    .hwa-btns .ck { width: 30px; height: 30px; margin: 2px; border-radius: 8.8px; border: 2px solid #d1d5db; background: #fff; color: transparent;
        transition: background-color .3s var(--ease), border-color .3s var(--ease), color .3s var(--ease), transform .3s var(--ease); }
    .hwa-c.is-done .ck { background: #4a7c2a; border-color: #4a7c2a; color: #fff; transform: scale(1.08); }
    .hwa-btns .ty { background: #f3f8ec; color: #3d6823; }
    .hwa-btns .st { background: #fef9c3; color: #a16207; }
    .hwa-btns .dd { background: #ecfccb; color: #3f6212; }
    .hwa-btns .mn { background: #ffe4e6; color: #be123c; }
    .hwa-btns .fd { background: #e0f2fe; color: #0284c7; }
    .hwa-tl { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; margin-top: 10px; }
    .hwa-tl b { font-family: var(--font-heading); font-size: 15px; font-weight: 700; line-height: 1.35; color: #111827; transition: color .3s var(--ease); }
    .hwa-c.is-done .hwa-tl b { color: #6b7280; text-decoration: line-through; }
    .hwa-lot { display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px 3px 6px; border-radius: 8px; background: #3f4bb5; color: #fff; font-size: 11.5px; font-weight: 800;
        box-shadow: 0 1px 2px rgb(0 0 0 / .15); }
    .hwa-lot svg { width: 12px; height: 12px; }
    .hwa-lot i { margin-left: 3px; padding-left: 6px; border-left: 1px solid rgb(255 255 255 / .38); font-style: normal; font-weight: 700; opacity: .92; }
    .hwa-bd { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 6px; }
    .hwa-bd span { display: inline-flex; align-items: center; gap: 3px; padding: 2px 10px; border-radius: 999px; background: #e4efd4; color: #2d5016; font-size: 12px; font-weight: 600; }
    .hwa-bd .high, .hwa-bd .medium, .hwa-bd .low { font-weight: 700; text-transform: uppercase; }
    .hwa-bd .high { background: #f46a6a; color: #fff; }
    .hwa-bd .medium { background: #f1b44c; color: #3b2f10; }
    .hwa-bd .low { background: #74788d; color: #fff; }
    .hwa-bd .w { background: #e1effa; color: #2f8fd8; }
    .hwa-bd .w svg { width: 13px; height: 13px; }
    .hwa-c p { margin-top: 8px; font-size: 14px; line-height: 1.45; color: #374151; }
    .hwa-tm { display: inline-flex; align-items: center; gap: 4px; margin-top: 8px; padding: 3px 7px; border-radius: 8px; background: #f3f4f6; color: #4b5563; font-size: 11.5px; font-weight: 600; }
    .hwa-tm svg { width: 13px; height: 13px; }
    .hwa-rest { display: flex; align-items: center; gap: 10px; padding: 9px 13px; border-radius: 12.8px; background: #fafafa; border: 1px dashed #d1d5db; }
    .hwa-rest > svg { flex: none; width: 18px; height: 18px; color: #9ca3af; }
    .hwa-rest b { display: block; font-size: 13px; font-weight: 600; color: #4b5563; }
    .hwa-rest small { display: block; font-size: 11.5px; color: #9ca3af; }
    .hwa-rest > span { flex: none; margin-left: auto; padding: 6px 14px; border-radius: 8px; background: #fff; border: 1px solid #e5e7eb; font-size: 14px; font-weight: 600; color: #374151; }

    /* The notes around the phone: four at its sides on a wide screen, one at a time under it on a phone. */
    .hw-ping { position: absolute; z-index: 3; }
    .hw-ping-in { display: flex; align-items: center; gap: .6rem; padding: .62rem .85rem .62rem .62rem; border-radius: 1rem; background: rgb(255 255 255 / .97); color: #14210c;
        box-shadow: 0 22px 44px -22px rgb(0 0 0 / .75); text-align: left; white-space: nowrap; transition: box-shadow .4s var(--ease); }
    /* The note whose card has just come up on the phone. */
    .hw-ping.is-hot .hw-ping-in { box-shadow: 0 0 0 3px rgb(245 197 24 / .8), 0 22px 44px -22px rgb(0 0 0 / .75); }
    .hw-ping-in > span { width: 2.1rem; height: 2.1rem; border-radius: .75rem; display: grid; place-items: center; background: #eef6e5; font-size: 1.05rem; }
    .hw-ping b { display: block; font-size: .8rem; line-height: 1.2; }
    .hw-ping small { display: block; font-size: .7rem; color: #5b6b4c; }
    .hw-ping { opacity: 0; transform: translateY(10px) scale(.95); transition: opacity .6s var(--ease), transform .6s var(--ease); }
    @media (max-width: 1023.98px) {
        .hw-ping { left: 50%; top: 31rem; translate: -50% 0; }
        .hw.is-ready .hw-ping.is-on { opacity: 1; transform: none; transition-delay: .2s; }
    }
    @media (min-width: 1024px) {
        .hw-ping:nth-of-type(1) { right: calc(50% + 11rem); top: 3.5rem; }
        .hw-ping:nth-of-type(2) { right: calc(50% + 13rem); top: 18rem; }
        .hw-ping:nth-of-type(3) { left: calc(50% + 11.5rem); top: 7rem; }
        .hw-ping:nth-of-type(4) { left: calc(50% + 12.5rem); top: 21.5rem; }
        .hw.is-ready .hw-ping { opacity: 1; transform: none;
            transition: opacity .6s var(--ease) calc(1s + var(--k) * .18s), transform .6s var(--ease) calc(1s + var(--k) * .18s), scale .45s var(--ease); }
        .hw-ping.is-hot { scale: 1.06; }
        .hw.is-ready .hw-ping .hw-ping-in { animation: hwBob 6s ease-in-out infinite; animation-delay: calc(var(--k) * -1.4s); }
    }
    @keyframes hwBob { 50% { transform: translateY(-6px); } }

    /* ---------- the steps and the rail down them ---------- */
    .hw-steps { position: relative; max-width: 76rem; margin: 0 auto; padding: 0 var(--pad) 4rem; }
    .hw-drop { position: relative; height: 4.5rem; }
    .hw-drop svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .hw-rail { position: absolute; top: 4.5rem; left: var(--rail-x); width: 2px; margin-left: -1px; height: 0; pointer-events: none; }
    .hw-rail-base { position: absolute; inset: 0; background: radial-gradient(circle, rgb(255 255 255 / .3) 1px, transparent 1.4px) center top / 2px 9px repeat-y; }
    .hw-rail-fill { position: absolute; inset: 0; border-radius: 2px; transform-origin: top; transform: scaleY(0);
        background: linear-gradient(180deg, var(--acc), var(--leaf) 12%, #6b9f3d); box-shadow: 0 0 14px rgb(168 204 126 / .55); }
    .hw-rail-tip { position: absolute; left: 50%; top: 0; width: .85rem; height: .85rem; margin: -.42rem 0 0 -.42rem; border-radius: 999px; background: var(--acc);
        box-shadow: 0 0 0 4px rgb(245 197 24 / .2), 0 0 20px 5px rgb(245 197 24 / .5); }
    .hw-line { fill: none; stroke: rgb(255 255 255 / .3); stroke-width: 2; stroke-dasharray: .002 .012; stroke-linecap: round; }
    .hw-line-flow { fill: none; stroke: var(--acc); stroke-width: 2.4; stroke-linecap: round; stroke-dasharray: .12 .88; animation: hwRun 2.2s linear infinite; }

    /* After Anee Auto (step 1 on the site): the way by hand starts here. */
    .hw-or { position: relative; z-index: 1; display: flex; align-items: center; gap: .9rem; max-width: 34rem; margin: 3.2rem auto 0; padding: 0 1rem;
        font-size: .76rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: var(--acc, #f5c518); text-align: center; }
    .hw-or::before, .hw-or::after { content: ''; flex: 1; border-top: 2px dashed rgb(168 204 126 / .35); }
    .hw-stage { position: relative; isolation: isolate; scroll-margin-top: 6rem; display: grid; grid-template-columns: minmax(0, 1fr); row-gap: .8rem;
        padding: 2.4rem 0 2.6rem; }
    .hw-svg { position: absolute; left: 0; top: 0; z-index: -1; overflow: visible; pointer-events: none; }
    .hw-head { min-height: var(--hub); display: flex; flex-direction: column; justify-content: center; }
    .hw-step { display: flex; flex-wrap: wrap; align-items: center; gap: .15rem .5rem; font-size: .7rem; font-weight: 900; letter-spacing: .15em; text-transform: uppercase; color: var(--acc); }
    .hw-step span { color: var(--soft); }
    .hw-h2 { margin-top: .35rem; font-family: var(--font-heading); font-weight: 800; color: #fff; font-size: clamp(1.55rem, 3.4vw, 2.45rem); line-height: 1.08; letter-spacing: -.01em; }
    .hw-sub { margin-top: .5rem; color: var(--mute); font-size: .96rem; line-height: 1.6; }
    /* Step 1 says once what a tool does when tapped, and what Anee's face on one means. */
    .hw-hint { margin-top: .75rem; font-size: .86rem; font-weight: 600; line-height: 1.5; color: var(--leaf); }
    .hw-hint i { display: inline-grid; place-items: center; width: 1.35rem; height: 1.35rem; margin-right: .4rem; vertical-align: -.3rem; border-radius: 999px; background: rgb(245 197 24 / .18); }
    .hw-hint i::before { content: ''; margin-left: .12rem; border-style: solid; border-width: .26rem 0 .26rem .42rem; border-color: transparent transparent transparent var(--acc); }

    /* Anee at the step: her face in the middle of the field, the step's number on her shoulder. */
    .hw-hub { position: absolute; left: calc(var(--rail-x) - var(--pad) - var(--hub) / 2); top: 2.35rem; width: var(--hub); height: var(--hub); z-index: 2; }
    .hw-hub-core { position: absolute; inset: 0; overflow: hidden; border-radius: 999px; background: #1a2c12; border: 2px solid rgb(168 204 126 / .35);
        transition: border-color .6s var(--ease), box-shadow .6s var(--ease); }
    .hw-hub-core img { width: 100%; height: 100%; object-fit: cover; opacity: .45; filter: grayscale(1) brightness(.7); transform: scale(.92);
        transition: opacity .6s var(--ease), filter .6s var(--ease), transform .6s var(--ease); }
    .hw-stage.is-lit .hw-hub-core { border-color: var(--acc); box-shadow: 0 0 0 5px rgb(245 197 24 / .14), 0 0 36px 4px rgb(168 204 126 / .35); }
    .hw-stage.is-lit .hw-hub-core img { opacity: 1; filter: none; transform: none; }
    .hw-hub-core.is-glyph { display: grid; place-items: center; color: rgb(185 202 168 / .5); transition: border-color .6s var(--ease), box-shadow .6s var(--ease), color .6s var(--ease), background-color .6s var(--ease); }
    .hw-hub-core.is-glyph svg { width: 46%; height: 46%; transform: scale(.9); transition: transform .6s var(--ease); }
    .hw-stage.is-lit .hw-hub-core.is-glyph { color: var(--acc); background-color: #22381a; }
    .hw-stage.is-lit .hw-hub-core.is-glyph svg { transform: none; }
    .hw-ring { position: absolute; inset: 0; border-radius: 999px; border: 1.5px solid var(--leaf); opacity: 0; pointer-events: none; }
    .hw-num { position: absolute; right: -.35rem; top: -.3rem; z-index: 1; width: 1.45rem; height: 1.45rem; border-radius: 999px; display: grid; place-items: center;
        background: var(--acc); color: #3b2f00; font-size: .72rem; font-weight: 900; box-shadow: 0 0 0 3px #0d1609; }

    .hw-say { position: relative; display: flex; gap: .7rem; align-items: flex-start; padding: .8rem .95rem; border-radius: 1.1rem;
        background: rgb(255 255 255 / .97); color: #1f2a17; box-shadow: 0 22px 46px -28px rgb(0 0 0 / .95); }
    .hw-say::before { content: ''; position: absolute; left: 1.1rem; top: -.4rem; width: .9rem; height: .9rem; background: inherit; transform: rotate(45deg); border-radius: .15rem; }
    .hw-say img { position: relative; flex: none; width: 2.2rem; height: 2.2rem; border-radius: 999px; object-fit: cover; }
    .hw-say small { display: block; margin-bottom: .1rem; font-size: .64rem; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; color: #4a7c2a; }
    .hw-say p { position: relative; font-size: .9rem; line-height: 1.55; }

    /* A tool: a chip that opens. The float is on an inner layer, so the
       chip's own box (where its route ends) never moves. */
    .hw-item { width: 100%; max-width: 30rem; }
    /* On a phone the field is no box at all: its hub and tools sit in the step's own grid. */
    .hw-field { display: contents; }
    .hw-float { will-change: transform; }
    .hw-chip { position: relative; display: flex; align-items: center; gap: .75rem; width: 100%; padding: .7rem .75rem .7rem .7rem; border-radius: 1.1rem; text-align: left;
        color: var(--ink); background: rgb(25 40 18 / .94); border: 1px solid rgb(255 255 255 / .12); box-shadow: 0 18px 40px -26px rgb(0 0 0 / .9);
        transition: background .28s var(--ease), border-color .28s var(--ease), border-radius .28s var(--ease), transform .28s var(--ease); cursor: pointer; }
    .hw-chip:hover { border-color: rgb(168 204 126 / .55); background: rgb(32 50 23 / .97); }
    .hw-chip:focus-visible { outline: 2px solid var(--acc); outline-offset: 3px; }
    .hw-ico { flex: none; width: 2.6rem; height: 2.6rem; border-radius: .85rem; display: grid; place-items: center; background: #fff; overflow: hidden; }
    .hw-ico img { width: 1.6rem; height: 1.6rem; object-fit: contain; }
    .hw-ico.is-face img { width: 100%; height: 100%; object-fit: cover; }
    .hw-txt { flex: 1; min-width: 0; }
    .hw-txt b { display: block; font-family: var(--font-heading); font-size: .95rem; line-height: 1.2; color: #fff; }
    .hw-txt small { display: block; margin-top: .15rem; font-size: .78rem; line-height: 1.35; color: var(--mute); }
    .hw-by { position: absolute; top: -.6rem; right: .8rem; display: inline-flex; align-items: center; gap: .25rem; padding: .12rem .45rem .12rem .14rem; border-radius: 999px;
        background: var(--acc); color: #3b2f00; font-size: .6rem; font-weight: 900; letter-spacing: .05em; text-transform: uppercase; box-shadow: 0 6px 14px -6px rgb(245 197 24 / .8); }
    .hw-by img { width: .95rem; height: .95rem; border-radius: 999px; object-fit: cover; }
    /* The chip's play button: the tool opens as a film of the app in use. */
    .hw-plus { position: relative; flex: none; width: 1.65rem; height: 1.65rem; border-radius: 999px; background: rgb(255 255 255 / .08); transition: background .28s var(--ease), transform .28s var(--ease); }
    .hw-plus::before { content: ''; position: absolute; left: 50%; top: 50%; margin: -.3rem 0 0 -.16rem; border-style: solid; border-width: .3rem 0 .3rem .48rem;
        border-color: transparent transparent transparent var(--leaf); transition: border-color .28s var(--ease); }
    .hw-chip:hover .hw-plus { background: rgb(245 197 24 / .18); transform: scale(1.08); }
    .hw-chip:hover .hw-plus::before, .hw-item.is-open .hw-plus::before { border-left-color: var(--acc); }
    .hw-item.is-open .hw-plus { background: rgb(245 197 24 / .18); }
    /* A tool with no film yet opens its words: a plus, not a play mark (2026-10-18). */
    .hw-plus.is-words::before, .hw-plus.is-words::after { content: ''; position: absolute; left: 50%; top: 50%; border: 0; border-radius: 1px; background: var(--leaf);
        transition: background-color .28s var(--ease); }
    .hw-plus.is-words::before { width: .62rem; height: .14rem; margin: -.07rem 0 0 -.31rem; }
    .hw-plus.is-words::after { width: .14rem; height: .62rem; margin: -.31rem 0 0 -.07rem; }
    .hw-chip:hover .hw-plus.is-words::before, .hw-chip:hover .hw-plus.is-words::after,
    .hw-item.is-open .hw-plus.is-words::before, .hw-item.is-open .hw-plus.is-words::after { background: var(--acc); }
    .hw-item.is-open .hw-chip { border-color: rgb(245 197 24 / .6); }
    /* A tool's words stay in the page (they fill the film's card); they are never shown in place. */
    .hw-more { display: none; }
    .hw-more-in { margin-top: .3rem; padding: .9rem 1rem 1rem; border-radius: .45rem .45rem 1.1rem 1.1rem; background: rgb(25 40 18 / .96); border: 1px solid rgb(255 255 255 / .1);
        opacity: 0; transform: translateY(-6px); transition: opacity .3s var(--ease), transform .38s var(--ease); }
    .hw-item.is-open .hw-more-in { opacity: 1; transform: none; transition-delay: .06s; }
    .hw-more-in p { font-size: .87rem; line-height: 1.6; color: #d9e5cd; }
    .hw-gets { margin-top: .65rem; display: grid; gap: .35rem; }
    .hw-helps { display: grid; gap: .35rem; margin-top: .8rem; padding: .7rem .8rem; border-radius: .9rem; background: rgb(245 197 24 / .08); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .3); }
    .hw-helps-h { font-size: .66rem; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; color: var(--acc); }
    .hw-helps-i { position: relative; padding-left: .9rem; font-size: .8rem; line-height: 1.45; color: var(--mute); }
    .hw-helps-i::before { content: ''; position: absolute; left: 0; top: .5rem; width: .38rem; height: .38rem; border-radius: 999px; background: var(--acc); }
    .hw-helps-i b { color: var(--ink); }
    .hw-gets li { display: flex; gap: .5rem; font-size: .83rem; line-height: 1.45; color: var(--ink); }
    .hw-gets svg { flex: none; width: 1rem; height: 1rem; margin-top: .12rem; color: var(--leaf); }
    /* The plan a tool comes with, its dot in the plan's colour (2026-10-18). */
    .hw-plan { margin-top: .75rem; display: flex; align-items: flex-start; gap: .5rem; width: fit-content; max-width: 100%; padding: .38rem .75rem .38rem .55rem;
        border-radius: .75rem; background: rgb(255 255 255 / .07); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .12);
        font-size: .8rem; font-weight: 800; line-height: 1.35; color: var(--ink); }
    .hw-plan i { flex: none; width: .6rem; height: .6rem; margin-top: .3rem; border-radius: 999px; background: var(--leaf); box-shadow: 0 0 0 3px rgb(168 204 126 / .18); }
    .hw-plan.is-part i { background: var(--acc); box-shadow: 0 0 0 3px rgb(245 197 24 / .22); }
    .hw-plan.is-solo i { background: #7fb24e; }
    .hw-plan.is-owner i { background: #e4f1d4; box-shadow: 0 0 0 3px rgb(228 241 212 / .2); }
    .hw-plan small { display: block; margin-top: .1rem; font-size: .74rem; font-weight: 700; color: var(--mute); }
    .hw-link { margin-top: .8rem; display: inline-flex; align-items: center; gap: .35rem; font-size: .83rem; font-weight: 800; color: var(--acc); }
    .hw-link svg { width: .95rem; height: .95rem; transition: transform .28s var(--ease); }
    .hw-link:hover svg { transform: translateX(3px); }

    /* The routes and the field of dots (drawn by the script). */
    .hw-arc { fill: none; stroke: rgb(255 255 255 / .2); stroke-width: 1.3; stroke-dasharray: 1; stroke-dashoffset: 1; transition: stroke .4s var(--ease); }
    .hw-arc.is-on { stroke: rgb(245 197 24 / .65); }
    .hw-flow { fill: none; stroke: var(--leaf); stroke-width: 2.3; stroke-linecap: round; stroke-dasharray: .05 .95; opacity: 0; transition: stroke .4s var(--ease); }
    .hw-flow.is-on { stroke: var(--acc); }
    .hw-dest { fill: var(--leaf); transform: scale(0); transform-box: fill-box; transform-origin: center; transition: fill .4s var(--ease); }
    .hw-dest.is-on { fill: var(--acc); }
    /* A ring that flares where a streak lands, once, as the burst arrives. */
    .hw-spark { fill: none; stroke: var(--acc); stroke-width: 1.6; opacity: 0; transform-box: fill-box; transform-origin: center; }
    .hw .is-in .hw-spark { animation: hwSpark 1s var(--ease) forwards; animation-delay: calc(1.15s + var(--i) * .05s); }
    @keyframes hwSpark { 0% { opacity: .95; transform: scale(.2); } 100% { opacity: 0; transform: scale(2.6); } }
    .hw-dot { fill: #fff; opacity: 0; transition: opacity .8s ease; transition-delay: var(--d); }
    .hw-dot.k { fill: var(--leaf); }
    .hw-dot.t { fill: var(--acc); }
    .hw-dot.g { fill: var(--leaf); transform: scale(.15); transform-box: fill-box; transform-origin: center; transition: opacity .7s ease, transform 1s var(--ease); transition-delay: var(--d); }
    .hw-dot.h { fill: var(--leaf); transition: opacity .7s ease, fill 1.4s ease; transition-delay: var(--d), calc(var(--d) + .9s); }
    .hw-dot.p { fill: #f59e0b; }

    /* Entrances: once, when a step first comes into view. */
    .hw.is-ready .hw-head, .hw.is-ready .hw-say { opacity: 0; transform: translateY(14px); transition: opacity .7s var(--ease), transform .7s var(--ease); }
    .hw.is-ready .hw-say { transition-delay: .25s; }
    .hw.is-ready .hw-hub { opacity: 0; transform: scale(.6); transition: opacity .6s var(--ease), transform .7s var(--ease); transition-delay: .1s; }
    .hw.is-ready .hw-item { opacity: 0; transform: translateY(16px) scale(.96); transition: opacity .6s var(--ease), transform .7s var(--ease); transition-delay: calc(.55s + var(--i) * .07s); }
    .hw.is-ready .hw-w { opacity: .08; transition: opacity .4s ease; transition-delay: calc(.6s + var(--k) * 45ms); }
    .hw-stage.is-in .hw-head, .hw-stage.is-in .hw-say, .hw-stage.is-in .hw-hub, .hw-stage.is-in .hw-item { opacity: 1; transform: none; }
    .hw-stage.is-in .hw-w { opacity: 1; }
    .hw-stage.is-in .hw-dot { opacity: var(--o); }
    .hw-stage.is-in .hw-dot.g { transform: none; }
    .hw-stage.is-in .hw-dot.h { fill: var(--acc); }
    .hw .is-in .hw-arc { animation: hwDraw 1.1s var(--ease) forwards; animation-delay: calc(.3s + var(--i) * .07s); }
    .hw .is-in .hw-dest { animation: hwPop .45s var(--ease) forwards; animation-delay: calc(1s + var(--i) * .07s); }
    .hw .is-in .hw-flow { animation: hwFade .6s ease forwards, hwRun 2.8s linear infinite; animation-delay: calc(1.25s + var(--i) * .07s), calc(1.25s + var(--i) * .31s); }
    @keyframes hwDraw { to { stroke-dashoffset: 0; } }
    @keyframes hwPop { to { transform: scale(1); } }
    @keyframes hwFade { to { opacity: .9; } }
    @keyframes hwRun { from { stroke-dashoffset: 0; } to { stroke-dashoffset: -1; } }
    .hw-stage.is-in .hw-float { animation: hwBob 6.5s ease-in-out infinite; animation-delay: calc(var(--i) * -.9s); }
    .hw-stage.is-in.is-lit .hw-ring { animation: hwRing 2.8s ease-out infinite; }
    .hw-stage.is-in.is-lit .hw-ring + .hw-ring { animation-delay: 1.4s; }
    .hw-stage.is-in .hw-dot.p { animation: hwPest 3.4s ease-in-out infinite; animation-delay: var(--pd, 0s); }
    @keyframes hwRing { 0% { opacity: .75; transform: scale(.95); } 75%, 100% { opacity: 0; transform: scale(1.85); } }
    @keyframes hwPest { 0%, 100% { fill: #f59e0b; opacity: .95; } 40% { fill: #ef4444; opacity: .55; } 70% { fill: #a8cc7e; opacity: .9; } }
    /* What keeps moving does so only while its step is on screen (after the
       shorthands above, and one class stronger, or they would win). */
    .hw-stage.is-in:not(.is-live) .hw-flow, .hw-stage.is-in:not(.is-live) .hw-float,
    .hw-stage.is-in:not(.is-live) .hw-ring, .hw-stage.is-in:not(.is-live) .hw-dot.p { animation-play-state: paused; }

    /* ---------- between steps 2 and 3: asking Anee in her chat ---------- */
    .hw-band { position: relative; isolation: isolate; scroll-margin-top: 6rem; display: grid; grid-template-columns: minmax(0, 1fr); row-gap: 1.3rem;
        padding: 2.6rem 0 3rem; }
    .hw-band-svg { position: absolute; left: 0; top: 0; z-index: -1; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
    .hw-band-phone { display: flex; justify-content: center; }
    .hw-phone2 { position: relative; width: 15.5rem; height: 30rem; padding: .5rem; border-radius: 2.5rem; background: linear-gradient(160deg, #262d22, #0a0d08 70%);
        box-shadow: 0 50px 90px -40px rgb(0 0 0 / .9), 0 0 0 1px rgb(255 255 255 / .1) inset, 0 0 0 7px rgb(168 204 126 / .07), 0 0 60px -10px rgb(168 204 126 / .35); }
    .hw-scr2 { position: relative; height: 100%; overflow: hidden; border-radius: 2.05rem; background: #f6f7f4; color: #1f2937; text-align: left; }
    .hw-band-notes { display: flex; flex-wrap: wrap; justify-content: center; gap: .55rem; }
    .hw-note { display: flex; align-items: center; gap: .55rem; padding: .55rem .85rem .55rem .55rem; border-radius: 1rem; background: rgb(255 255 255 / .97); color: #14210c;
        box-shadow: 0 22px 44px -22px rgb(0 0 0 / .75); opacity: .5; transform: scale(.97);
        transition: opacity .4s var(--ease), transform .4s var(--ease), box-shadow .4s var(--ease); }
    .hw-note > span { width: 2rem; height: 2rem; border-radius: .7rem; display: grid; place-items: center; background: #eef6e5; font-size: 1rem; }
    .hw-note b { display: block; font-size: .8rem; line-height: 1.2; }
    .hw-note small { display: block; font-size: .7rem; color: #5b6b4c; }
    .hw-note.is-read { opacity: 1; transform: none; }
    .hw-note.is-hot { opacity: 1; transform: scale(1.05); box-shadow: 0 0 0 3px rgb(245 197 24 / .8), 0 22px 44px -22px rgb(0 0 0 / .75); }
    /* The chat, as the app draws it (inside the 390px .hwr). */
    .s-chat { background: #f6f7f4; }
    .hwc-top .back { flex: none; width: 24px; height: 24px; color: #4b5563; }
    .hwc-top .t { min-width: 0; }
    .hwc-top .t b { max-width: 190px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hwc-top .kebab { display: grid; gap: 3px; padding: 0 8px; }
    .hwc-top .kebab i { width: 4px; height: 4px; border-radius: 999px; background: #4b5563; }
    .hwc-body { position: relative; flex: 1; min-height: 0; overflow: hidden; }
    .hwc-list { display: flex; flex-direction: column; padding: 16px; transition: transform .7s var(--ease); }
    .hwc-day { display: flex; justify-content: center; margin-bottom: 14px; }
    .hwc-day span { padding: 3px 12px; border-radius: 999px; background: #e9ede4; color: #6b7280; font-size: 11px; font-weight: 700; }
    .hwc-msg { display: none; gap: 10px; align-items: flex-end; margin-bottom: 16px; opacity: 0; transform: translateY(10px); transition: opacity .45s var(--ease), transform .5s var(--ease); }
    .hwc-msg.is-shown { display: flex; }
    .hwc-msg.is-in { opacity: 1; transform: none; }
    .hwc-msg.me { flex-direction: row-reverse; }
    .hwc-face { flex: none; width: 38px; height: 38px; border-radius: 999px; overflow: hidden; display: grid; place-items: center; background: #4a7c2a; color: #fff; font-size: 12px; font-weight: 800; }
    .hwc-msg:not(.me) .hwc-face { background: #f3f8ec; box-shadow: 0 0 0 2px #fff, 0 0 0 3px #c9e0ad; }
    .hwc-face img { width: 100%; height: 100%; object-fit: cover; }
    .hwc-b { max-width: 82%; padding: 10px 14px; font-size: 14.5px; line-height: 1.55; color: #1f2937; background: #fff; border: 1px solid #f3f4f6;
        border-radius: 18px 18px 18px 6px; box-shadow: 0 1px 2px rgb(26 26 26 / .06), 0 3px 10px -4px rgb(26 26 26 / .08); }
    .hwc-msg.me .hwc-b { color: #fff; background: linear-gradient(135deg, #4a7c2a, #3d6823); border-color: transparent; border-radius: 18px 18px 6px 18px; box-shadow: 0 3px 12px -4px rgb(45 80 22 / .45); }
    .hwc-pic { position: relative; display: block; overflow: hidden; margin-bottom: 7px; border-radius: 10px; }
    .hwc-pic img { display: block; width: 100%; height: 190px; object-fit: cover; object-position: 50% 62%; }
    /* While Anee studies the photo, a light sweeps down it. */
    .hwc-pic::after { content: ''; position: absolute; left: 0; right: 0; top: -30%; height: 30%; opacity: 0;
        background: linear-gradient(180deg, rgb(245 197 24 / 0), rgb(245 197 24 / .55) 80%, rgb(255 255 255 / .9)); box-shadow: 0 0 18px rgb(245 197 24 / .6); }
    .hwc-msg.is-scanning .hwc-pic::after { opacity: 1; animation: hwcScan 1.2s ease-in-out infinite; }
    .hwc-msg.is-scanning .hwc-pic { box-shadow: 0 0 0 2px #f5c518; }
    @keyframes hwcScan { from { top: -30%; } to { top: 100%; } }
    .hwc-b time { display: block; margin-top: 4px; text-align: right; font-size: 10.5px; font-weight: 600; opacity: .55; }
    .hwc-b p { margin: 0 0 6px; }
    .hwc-b ul { list-style: disc; margin: 6px 0; padding-left: 20px; }
    .hwc-b li { margin: 3px 0; }
    .hwc-b .cost { display: inline-flex; align-items: center; gap: 5px; margin-top: 8px; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; color: #8a6100; background: rgb(245 197 24 / .15); }
    .hwc-b .cost::before { content: ''; width: 6px; height: 6px; border-radius: 999px; background: #f5c518; }
    /* Anee's three steps before she answers: waiting, working, done. */
    .hwc-steps { display: grid; gap: 8px; margin: 2px 0; padding: 0; list-style: none; font-size: 13.5px; color: #9ca3af; }
    .hwc-steps li { display: flex; align-items: center; gap: 9px; transition: color .3s var(--ease); }
    .hwc-steps li i { position: relative; flex: none; width: 17px; height: 17px; border-radius: 999px; border: 2px solid #d1d5db;
        transition: border-color .3s var(--ease), background-color .3s var(--ease); }
    .hwc-steps li.on { color: #1f2937; font-weight: 700; }
    .hwc-steps li.on i { border-color: #d7e8c3; border-top-color: #4a7c2a; animation: hwSpin .8s linear infinite; }
    .hwc-steps li.done { color: #3d6823; }
    .hwc-steps li.done i { border-color: #4a7c2a; background: #4a7c2a; }
    .hwc-steps li.done i::after { content: ''; position: absolute; left: 4px; top: 1px; width: 4px; height: 8px; border: solid #fff; border-width: 0 2px 2px 0; transform: rotate(45deg); }
    .hwc-comp { flex: none; margin: 8px 14px 4px; padding: 6px; border-radius: 26px; background: #fff; box-shadow: 0 6px 20px -10px rgb(26 26 26 / .3), 0 0 0 1px #eef0ea; }
    .hwc-shot { display: none; position: relative; width: 56px; height: 56px; margin: 4px 0 6px 6px; }
    .hwc-shot img { width: 100%; height: 100%; border-radius: 10px; object-fit: cover; }
    .hwc-shot i { position: absolute; top: -6px; right: -6px; width: 20px; height: 20px; border-radius: 999px; display: grid; place-items: center; background: #374151; color: #fff; font-size: 12px; font-style: normal; }
    .hwc-comp.has-shot .hwc-shot { display: block; animation: hwrUp .4s var(--ease) both; }
    .hwc-row { display: flex; align-items: center; gap: 8px; }
    .hwc-row .cam { flex: none; width: 38px; height: 38px; border-radius: 999px; display: grid; place-items: center; background: #eef6e5; color: #3d6823; }
    .hwc-row .cam svg { width: 20px; height: 20px; }
    .hwc-row .in { flex: 1; min-width: 0; max-height: 4.1em; overflow: hidden; font-size: 15px; line-height: 1.35; color: #1f2937; }
    .hwc-row .in .ph { color: #9ca3af; }
    .hwc-row .in.has .ph { display: none; }
    .hwc-row .in em { display: inline-block; width: 2px; height: 18px; margin-left: 1px; vertical-align: -3px; background: #4a7c2a; opacity: 0; }
    .hwc-row .in.is-focus em { opacity: 1; animation: hwCaret 1s steps(1) infinite; }
    .hwc-row .go { flex: none; width: 40px; height: 40px; border-radius: 999px; display: grid; place-items: center; color: #fff; background: linear-gradient(135deg, #4a7c2a, #3d6823);
        transition: transform .2s var(--ease); }
    .hwc-row .go svg { width: 18px; height: 18px; }
    .hwc-row .go.is-press { transform: scale(.88); }
    .hwc-credits { flex: none; padding: 2px 0 12px; text-align: center; font-size: 11px; color: #6b7280; }
    .hwc-credits i { display: inline-block; width: 8px; height: 8px; border-radius: 999px; background: #f5c518; }
    /* The bands' words (2026-10-29): the module's mark, what it does as pills that come in one by one and glow in turn,
       and the way in. */
    .hw-mod { display: inline-flex; align-items: center; gap: .5rem; margin-bottom: .8rem; padding: .3rem .8rem .3rem .3rem; border-radius: 999px; font-size: .78rem; font-weight: 800;
        color: var(--ink); background: rgb(255 255 255 / .06); box-shadow: inset 0 0 0 1px rgb(168 204 126 / .3); }
    .hw-mod img { width: 1.8rem; height: 1.8rem; padding: .2rem; border-radius: 999px; object-fit: contain; background: #fff; }
    .hw-mod img.is-face { padding: 0; object-fit: cover; box-shadow: 0 0 0 2px var(--acc); }
    .hw-mod em { font-style: normal; padding: .1rem .5rem; border-radius: 999px; font-size: .68rem; font-weight: 900; color: #14210c; background: var(--leaf); }
    .hw-pills { display: flex; flex-wrap: wrap; gap: .45rem; margin: 1.1rem 0 0; padding: 0; list-style: none; }
    .hw-pills li { display: inline-flex; align-items: center; gap: .4rem; padding: .42rem .8rem .42rem .45rem; border-radius: 999px; font-size: .82rem; font-weight: 700; line-height: 1.25;
        color: var(--ink); background: rgb(255 255 255 / .05); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .1); text-align: left; }
    .hw-pills li i { flex: none; display: grid; place-items: center; width: 1.6rem; height: 1.6rem; border-radius: 999px; font-style: normal; font-size: .85rem; background: rgb(255 255 255 / .08); }
    .hw.is-ready .hw-band .hw-pills li { opacity: 0; transform: translateY(10px) scale(.94); transition: opacity .5s var(--ease), transform .5s var(--ease); transition-delay: calc(.3s + var(--k) * .09s); }
    .hw.is-ready .hw-band.is-in .hw-pills li { opacity: 1; transform: none; }
    .hw-band.is-in .hw-pills li { animation: hwPillGlow 10s ease-in-out infinite; animation-delay: calc(2s + var(--k) * 2s); }
    @keyframes hwPillGlow { 0%, 14%, 100% { box-shadow: inset 0 0 0 1px rgb(255 255 255 / .1); background: rgb(255 255 255 / .05); }
        4%, 10% { box-shadow: inset 0 0 0 1px rgb(245 197 24 / .7), 0 0 18px -4px rgb(245 197 24 / .5); background: rgb(245 197 24 / .12); } }
    .hw-sub-b { color: #fff; font-weight: 800; }
    /* The other way in: a line from Anee pointing to Anee Auto. */
    .hw-band-or { display: inline-flex; align-items: center; gap: .6rem; margin-top: 1.1rem; padding: .55rem .9rem .55rem .55rem; border-radius: 1rem; text-align: left;
        font-size: .86rem; line-height: 1.45; color: var(--mute); background: rgb(245 197 24 / .08); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .35); }
    .hw-band-or img { flex: none; width: 2rem; height: 2rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 2px var(--acc); }
    .hw-band-or a { font-weight: 800; color: var(--acc); text-decoration: underline; text-underline-offset: 3px; }
    .hw-band-cta { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; margin-top: 1.3rem; }
    .hw-band-cta a.is-text { display: inline-flex; align-items: center; gap: .35rem; font-size: .9rem; font-weight: 800; color: var(--acc); }
    .hw-band-cta a.is-text svg { width: 1rem; height: 1rem; transition: transform .28s var(--ease); }
    .hw-band-cta a.is-text:hover svg { transform: translateX(3px); }
    @media (prefers-reduced-motion: reduce) { .hw-band .hw-pills li { opacity: 1 !important; transform: none !important; transition: none !important; animation: none !important; } }
    /* The notes beside the phone, on the dark page: a dark card that turns white while its part plays. */
    .hw-note { color: var(--ink); background: rgb(255 255 255 / .06); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .12); opacity: 1; transform: none; }
    .hw-note > span { background: rgb(255 255 255 / .1); }
    .hw-note small { color: var(--mute); }
    .hw-note.is-read { background: rgb(168 204 126 / .12); box-shadow: inset 0 0 0 1px rgb(168 204 126 / .4); }
    .hw-note.is-hot { color: #14210c; background: #fff; transform: scale(1.05); box-shadow: 0 0 0 3px rgb(245 197 24 / .85), 0 22px 44px -22px rgb(0 0 0 / .75); }
    .hw-note.is-hot > span { background: #fff4c2; }
    .hw-note.is-hot small { color: #5b6b4c; }
    @media (min-width: 1024px) {
        .hw-band { grid-template-columns: minmax(0, 1fr) 18rem minmax(0, 1fr); column-gap: 2.5rem; align-items: center; padding: 4.5rem 0; }
        .hw-band-copy { grid-column: 1; grid-row: 1; justify-self: end; max-width: 27rem; text-align: right; }
        .hw-band-copy .hw-step { justify-content: flex-end; }
        .hw-band-copy .hw-pills, .hw-band-copy .hw-band-cta { justify-content: flex-end; }
        .hw-band.is-flip .hw-band-copy .hw-pills, .hw-band.is-flip .hw-band-copy .hw-band-cta { justify-content: flex-start; }
        .hw-band-phone { grid-column: 2; grid-row: 1; }
        .hw-phone2 { width: 16.5rem; height: 32rem; }
        .hw-band-notes { grid-column: 3; grid-row: 1; justify-self: start; flex-direction: column; align-items: flex-start; gap: 2.2rem; }
        .hw-note:nth-child(even) { margin-left: 2.4rem; }
        /* The board band faces the other way: its words on the right, its notes on the left. */
        .hw-band.is-flip .hw-band-copy { grid-column: 3; justify-self: start; text-align: left; }
        .hw-band.is-flip .hw-band-copy .hw-step { justify-content: flex-start; }
        .hw-band.is-flip .hw-band-notes { grid-column: 1; justify-self: end; align-items: flex-end; gap: 1.7rem; }
        .hw-band.is-flip .hw-note:nth-child(even) { margin-left: 0; margin-right: 2.4rem; }
    }

    /* The end of the rail: the season comes round again. */
    .hw-end { position: relative; padding: 1rem 0 0; }
    .hw-loop { position: absolute; left: calc(var(--rail-x) - var(--pad) - var(--hub) / 2); top: .6rem; width: var(--hub); height: var(--hub); border-radius: 999px; display: grid; place-items: center;
        background: #1a2c12; border: 2px solid var(--acc); color: var(--acc); box-shadow: 0 0 30px rgb(245 197 24 / .3); }
    .hw-loop svg { width: 52%; height: 52%; animation: hwSpin 6s linear infinite; }
    @keyframes hwSpin { to { transform: rotate(-360deg); } }
    .hw-end .hw-h2 { margin-top: .4rem; }
    .hw-end > p:not(.hw-step) { margin-top: .6rem; max-width: 38rem; color: var(--mute); line-height: 1.65; }
    .hw-end .hw-btns { justify-content: flex-start; }
    /* Season after season: three cards joined by a moving line. */
    .hw-cycle { display: grid; gap: .5rem; margin: 1.6rem 0 0; max-width: 60rem; }
    @media (min-width: 900px) { .hw-cycle { grid-template-columns: minmax(0, 1fr) 2.4rem minmax(0, 1fr) 2.4rem minmax(0, 1fr); align-items: center; gap: .4rem; } }
    .hw-cy { display: grid; justify-items: start; gap: .35rem; padding: 1.1rem 1.1rem 1.15rem; border-radius: 1.2rem; text-align: left; background: rgb(255 255 255 / .05);
        box-shadow: inset 0 0 0 1px rgb(255 255 255 / .09); opacity: 0; transform: translateY(14px); transition: opacity .6s var(--ease), transform .6s var(--ease), box-shadow .3s var(--ease);
        transition-delay: calc(var(--k) * .15s), calc(var(--k) * .15s), 0s; }
    .hw-end.is-in .hw-cy { opacity: 1; transform: none; }
    .hw-cy:hover { box-shadow: inset 0 0 0 1px rgb(245 197 24 / .45); }
    .hw-cy-ico { display: grid; place-items: center; width: 2.8rem; height: 2.8rem; border-radius: .9rem; background: #f4f8ee; }
    .hw-cy-ico img { width: 1.9rem; height: 1.9rem; object-fit: contain; }
    .hw-cy-ico.is-face { padding: 0; overflow: hidden; border-radius: 999px; } .hw-cy-ico.is-face img { width: 100%; height: 100%; }
    .hw-cy b { margin-top: .2rem; font-size: 1rem; font-weight: 800; color: #fff; }
    .hw-cy > span:last-child { font-size: .86rem; line-height: 1.55; color: var(--mute); }
    .hw-cy-to { position: relative; display: block; height: 2rem; }
    .hw-cy-to::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 2px; margin-left: -1px; background: repeating-linear-gradient(180deg, var(--acc) 0 5px, transparent 5px 10px); background-size: 2px 20px; animation: hwCyFlowY 1.2s linear infinite; opacity: .7; }
    @media (min-width: 900px) { .hw-cy-to { height: 2px; } .hw-cy-to::before { left: 0; right: 0; top: 0; bottom: auto; width: auto; height: 2px; margin: 0; background: repeating-linear-gradient(90deg, var(--acc) 0 5px, transparent 5px 10px); background-size: 20px 2px; animation-name: hwCyFlowX; } }
    .hw-cy-to i { display: none; }
    @keyframes hwCyFlowY { to { background-position: 0 20px; } }
    @keyframes hwCyFlowX { to { background-position: 20px 0; } }
    @media (prefers-reduced-motion: reduce) { .hw-cy { opacity: 1; transform: none; transition: none; } .hw-cy-to::before { animation: none; } }

    @media (min-width: 1024px) {
        .hw-stage { grid-template-columns: minmax(0, 1fr) 12rem minmax(0, 1fr); column-gap: 1.5rem; row-gap: 1.15rem; padding: 4.5rem 0 4.5rem; }
        .hw-head { grid-column: 1; grid-row: 1; justify-self: end; max-width: 27rem; min-height: 0; text-align: right; padding-bottom: 1.5rem; }
        .hw-step { justify-content: flex-end; }
        .hw-say { grid-column: 3; grid-row: 1; justify-self: start; align-self: center; max-width: 25rem; margin-bottom: 1.5rem; }
        .hw-say::before { left: -.4rem; top: 1.2rem; }
        /* The field: Anee in the middle and her tools blown out around her
           (placed by the script); until it has, a tidy wrap. */
        .hw-field { grid-column: 1 / -1; grid-row: 2; position: relative; display: flex; flex-wrap: wrap; align-items: center; justify-content: center;
            gap: 1rem; min-height: var(--fh); }
        .hw-field .hw-hub { position: relative; left: auto; top: auto; flex: none; }
        .hw-field .hw-item { width: auto; max-width: 17.5rem; }
        .hw-txt small { display: none; }
        .hw-field.is-scatter { display: block; height: var(--fh); }
        .hw-field.is-scatter .hw-hub { position: absolute; left: 50%; top: 50%; margin: calc(var(--hub) / -2) 0 0 calc(var(--hub) / -2); }
        .hw-field.is-scatter .hw-item { position: absolute; left: 0; top: 0; }
        .hw-field.is-scatter .hw-item.is-open { z-index: 8; }
        /* The entrance, a whirlpool: every tool spins out of Anee to its
           place, its line turning with it. --hw-t runs 0 to 1; at t the tool
           sits at t of its distance from Anee, turned back by (1 - t) of the
           swirl, so line and tool share one angle all the way out. */
        .hw.is-ready .hw-field.is-scatter .hw-item {
            --hw-t: 0; --vx: calc(var(--fx, 0px) * -1); --vy: calc(var(--fy, 0px) * -1); --a: calc((1 - var(--hw-t)) * var(--swirl));
            transform: translate(calc((var(--vx) * cos(var(--a)) - var(--vy) * sin(var(--a))) * var(--hw-t) - var(--vx)),
                calc((var(--vx) * sin(var(--a)) + var(--vy) * cos(var(--a))) * var(--hw-t) - var(--vy))) scale(calc(.35 + .65 * var(--hw-t)));
            transition: opacity .5s var(--ease); transition-delay: calc(.3s + var(--i) * .06s); }
        .hw-stage.is-in .hw-field.is-scatter .hw-item { animation: hwWhirl 1.6s var(--ease) both; animation-delay: calc(.3s + var(--i) * .06s); }
        .hw-swirl { --hw-t: 1; transform: rotate(calc((1 - var(--hw-t)) * var(--swirl))) scale(var(--hw-t)); }
        .hw.is-ready .hw-swirl { --hw-t: 0; }
        .hw .is-in .hw-swirl { animation: hwWhirl 1.6s var(--ease) both; animation-delay: calc(.3s + var(--i) * .06s); }
        .hw .is-in .hw-spark { animation-delay: calc(1.3s + var(--i) * .06s); }
        .hw-num { width: 2.1rem; height: 2.1rem; font-size: .95rem; right: .1rem; top: .1rem; }
        .hw-end { padding: 3rem 0 0; text-align: center; }
        .hw-end > p:not(.hw-step) { margin-left: auto; margin-right: auto; }
        .hw-end .hw-cycle { margin-left: auto; margin-right: auto; }
        .hw-end .hw-step { justify-content: center; }
        .hw-end .hw-btns { justify-content: center; }
        .hw-loop { position: relative; left: auto; top: auto; margin: 0 auto 1rem; width: 4rem; height: 4rem; }
    }

    /* ---------- phones and tablets: one line down the middle ----------
       Each step is a card with Anee on the line at its top, the words under
       her, and the tools as a grid of icons; tapping one opens a sheet that
       says what it does. No routes, no dots, nothing overlapping. */
    @media (max-width: 1023.98px) {
        .hw-stage { display: block; max-width: 34rem; margin: 4.4rem auto 0; padding: 3rem 1rem 1.3rem; text-align: center;
            background: linear-gradient(180deg, #16270f, #0f1a0a); border: 1px solid rgb(168 204 126 / .16); border-radius: 1.6rem;
            box-shadow: 0 30px 60px -40px rgb(0 0 0 / .9); }
        .hw-drop + .hw-rail + .hw-stage { margin-top: 2.6rem; }
        .hw-svg { display: none; }
        .hw-hub { --hub: 4.2rem; left: 50%; top: calc(var(--hub) / -2); margin-left: calc(var(--hub) / -2); }
        .hw-num { width: 1.6rem; height: 1.6rem; right: -.25rem; top: -.15rem; font-size: .8rem; }
        .hw-head { min-height: 0; }
        .hw-step { justify-content: center; }
        /* Rows of three (four on a tablet); a short last row sits in the middle. */
        .hw-field { --cols: 3; display: flex; flex-wrap: wrap; justify-content: center; gap: 1.1rem .35rem; margin-top: 1.3rem; }
        .hw-item { flex: 0 0 calc((100% - (var(--cols) - 1) * .35rem) / var(--cols)); width: auto; max-width: none; }
        .hw-stage.is-in .hw-float { animation: none; }
        .hw-chip { flex-direction: column; justify-content: flex-start; gap: .5rem; padding: .3rem .1rem; text-align: center;
            background: none; border: 0; box-shadow: none; }
        .hw-chip:hover { background: none; }
        .hw-ico { width: 3.3rem; height: 3.3rem; border-radius: 1rem; box-shadow: 0 12px 24px -14px rgb(0 0 0 / .9), 0 0 0 1px rgb(255 255 255 / .12);
            transition: transform .28s var(--ease), box-shadow .28s var(--ease); }
        .hw-chip:active .hw-ico { transform: scale(.93); }
        .hw-item.is-open .hw-ico { box-shadow: 0 0 0 3px var(--acc), 0 12px 24px -14px rgb(0 0 0 / .9); }
        .hw-ico img { width: 2rem; height: 2rem; }
        .hw-txt b { font-size: .8rem; font-weight: 700; line-height: 1.25; }
        .hw-txt small, .hw-plus, .hw-more { display: none; }
        /* Anee's tools wear her face on the icon's corner. */
        .hw-by { top: -.3rem; right: calc(50% - 2.1rem); width: 1.35rem; height: 1.35rem; padding: 0; gap: 0; justify-content: center; font-size: 0;
            border-radius: 999px; box-shadow: 0 0 0 2px #142410; }
        .hw-by img { width: 1.15rem; height: 1.15rem; }
        .hw-band { display: grid; max-width: 34rem; margin: 4.4rem auto 0; padding: 0; text-align: center; }
        .hw-band-copy { padding: 1.4rem 1.1rem; background: linear-gradient(180deg, #16270f, #0f1a0a); border: 1px solid rgb(168 204 126 / .16); border-radius: 1.6rem; }
        .hw-band-copy .hw-step { justify-content: center; }
        .hw-band-svg { display: none; }
        /* The notes stack on the rail here: a note waiting its turn is a
           solid, muted card (not a see through one, which let the rail run
           through its words), and turns white when its part plays. */
        .hw-note { background: #1a2c12; transition: background-color .4s var(--ease), transform .4s var(--ease), box-shadow .4s var(--ease), color .4s var(--ease); }
        .hw-note.is-read { background: #22381a; }
        .hw-note.is-hot { background: #fff; }
        .hw-band-copy .hw-pills, .hw-band-copy .hw-band-cta { justify-content: center; }
        .hw-end { padding: 2.4rem 0 0; text-align: center; }
        .hw-loop { position: relative; left: auto; top: auto; width: 3.4rem; height: 3.4rem; margin: 0 auto 1rem; }
        .hw-end .hw-step, .hw-end .hw-btns { justify-content: center; }
        .hw-end .hw-cycle { margin-left: auto; margin-right: auto; }
        .hw-end > p:not(.hw-step) { margin-left: auto; margin-right: auto; }
    }
    @media (min-width: 560px) and (max-width: 1023.98px) { .hw-field { --cols: 4; } }

    /* ---------- the site's steps as decks (2026-10-29) ----------
       The words, Anee on the rail and the step's counts in a row; under them a panel of cards, one a tool. The cards
       rise in one after another when the step is reached; while it is on screen a light passes from card to card. */
    .hw-stage.is-deck .hw-svg { display: none; }
    .hw-stats { display: flex; flex-wrap: wrap; justify-content: center; gap: .45rem; margin: .9rem 0 0; padding: 0; list-style: none; }
    .hw-stats li { display: inline-flex; align-items: center; gap: .35rem; padding: .32rem .75rem .32rem .4rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: var(--mute);
        background: rgb(255 255 255 / .05); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .1); }
    .hw-stats li b { display: grid; place-items: center; min-width: 1.5rem; height: 1.5rem; padding: 0 .3rem; border-radius: 999px; font-size: .8rem; font-weight: 900; color: #14210c; background: var(--leaf); }
    .hw-stats li.is-free b { background: #bef264; }
    .hw-stats li.is-anee b { background: var(--acc); }
    .hw-stats li img { width: 1.5rem; height: 1.5rem; margin-right: -.1rem; border-radius: 999px; object-fit: cover; box-shadow: 0 0 0 2px var(--acc); }
    .hw.is-ready .hw-stage.is-deck .hw-stats li { opacity: 0; transform: translateY(8px) scale(.9); transition: opacity .5s var(--ease), transform .5s var(--ease); transition-delay: calc(.35s + var(--k) * .1s); }
    .hw.is-ready .hw-stage.is-deck.is-in .hw-stats li { opacity: 1; transform: none; }

    /* Rows of cards; a short last row sits in the middle. Two to a row on a phone, three on a tablet, the deck's own on a desk. */
    /* A long step folded to six (2026-11-24): the rest rise in on "See all". */
    .hw-deck:not(.is-all) .hw-item.is-extra { display: none; }
    .hw-deck.is-all .hw-item.is-extra { animation: hwExtraIn .5s var(--ease) both; animation-delay: calc((var(--i) - 6) * .05s); }
    @keyframes hwExtraIn { from { opacity: 0; transform: translateY(12px) scale(.97); } }
    .hw-deck-foot { grid-column: 1 / -1; position: relative; z-index: 2; display: flex; justify-content: center; margin-top: 1rem; }
    /* Solid underneath, so the spine running behind the button does not show through its words. */
    .hw-deck-more { display: inline-flex; align-items: center; gap: .45rem; padding: .6rem 1.1rem; border-radius: 999px; font-size: .88rem; font-weight: 800;
        color: #f5c518; background: linear-gradient(rgb(245 197 24 / .1), rgb(245 197 24 / .1)), #121c0e; border: 1.5px solid rgb(245 197 24 / .45); cursor: pointer;
        transition: background-color .28s var(--ease), color .28s var(--ease); }
    .hw-deck-more:hover { background: #f5c518; color: #1f1500; }
    @media (prefers-reduced-motion: reduce) { .hw-deck.is-all .hw-item.is-extra { animation: none; } }
    .hw-deck { --c: 2; --g: .6rem; position: relative; display: flex; flex-wrap: wrap; justify-content: center; gap: var(--g); margin-top: 1.3rem; }
    @media (min-width: 640px) { .hw-deck { --c: 3; } }
    .hw-stage.is-deck .hw-item { flex: 0 0 calc((100% - (var(--c) - 1) * var(--g)) / var(--c)); width: auto; max-width: none; min-width: 0; }
    .hw-stage.is-deck .hw-chip { position: relative; display: flex; flex-direction: column; align-items: flex-start; justify-content: flex-start; gap: .45rem; height: 100%; padding: .8rem .8rem .7rem;
        border-radius: 1.1rem; text-align: left; overflow: hidden; background: linear-gradient(165deg, rgb(255 255 255 / .07), rgb(255 255 255 / .025)); border: 1px solid rgb(255 255 255 / .1);
        box-shadow: 0 16px 30px -24px rgb(0 0 0 / .9); transition: transform .3s var(--ease), border-color .3s var(--ease), background-color .3s var(--ease), box-shadow .3s var(--ease); }
    .hw-stage.is-deck .hw-chip:hover { transform: translateY(-3px); border-color: rgb(245 197 24 / .55); background: linear-gradient(165deg, rgb(245 197 24 / .12), rgb(255 255 255 / .03)); }
    .hw-stage.is-deck .hw-ico { width: 2.5rem; height: 2.5rem; border-radius: .8rem; box-shadow: 0 10px 20px -12px rgb(0 0 0 / .9); transition: transform .4s var(--ease); }
    .hw-stage.is-deck .hw-ico img { width: 1.55rem; height: 1.55rem; }
    .hw-stage.is-deck .hw-ico.is-face img { width: 100%; height: 100%; }
    .hw-stage.is-deck .hw-txt { flex: none; width: 100%; }
    .hw-stage.is-deck .hw-txt b { font-size: .92rem; font-weight: 800; line-height: 1.25; }
    .hw-stage.is-deck .hw-txt small { display: block; margin-top: .2rem; font-size: .76rem; line-height: 1.4; color: var(--mute); }
    .hw-stage.is-deck .hw-by { top: .7rem; right: .7rem; }
    .hw-dk-foot { display: flex; align-items: center; justify-content: space-between; gap: .4rem; width: 100%; margin-top: auto; padding-top: .35rem; }
    .hw-dk-plan { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: .14rem .55rem; border-radius: 999px; font-style: normal; font-size: .66rem; font-weight: 900;
        letter-spacing: .02em; color: #fde68a; background: rgb(245 197 24 / .12); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .35); }
    .hw-dk-plan.is-free { color: #d9f99d; background: rgb(163 230 53 / .1); box-shadow: inset 0 0 0 1px rgb(163 230 53 / .35); }
    .hw-stage.is-deck .hw-plus { display: block; flex: none; }
    /* The light that passes from card to card: a gold edge, the icon lifting, a shine running across. */
    .hw-stage.is-deck .hw-chip::after { content: ''; position: absolute; inset: 0; pointer-events: none; transform: translateX(-130%);
        background: linear-gradient(105deg, transparent 30%, rgb(255 255 255 / .14) 50%, transparent 70%); }
    .hw-stage.is-deck .hw-item.is-spot .hw-chip { border-color: rgb(245 197 24 / .75); box-shadow: 0 0 0 3px rgb(245 197 24 / .14), 0 18px 34px -20px rgb(245 197 24 / .55); }
    .hw-stage.is-deck .hw-item.is-spot .hw-chip::after { transform: translateX(130%); transition: transform 1s var(--ease); }
    .hw-stage.is-deck .hw-item.is-spot .hw-ico { transform: translateY(-2px) scale(1.08) rotate(-4deg); }
    @media (min-width: 1024px) {
        .hw-stage.is-deck { grid-template-columns: minmax(0, 1fr) 12rem minmax(0, 1fr); padding: 4rem 0 3.5rem; }
        .hw-stage.is-deck .hw-head { grid-column: 1; grid-row: 1; align-self: center; padding-bottom: 0; }
        .hw-stage.is-deck .hw-hub { position: relative; left: auto; top: auto; grid-column: 2; grid-row: 1; justify-self: center; align-self: center; }
        /* The panel: over the rail, a slow light along its top edge while the step is on screen. */
        .hw-deck { --c: var(--dc, 4); --g: .8rem; grid-column: 1 / -1; grid-row: 2; margin-top: 1.6rem; padding: 1.1rem; border-radius: 1.7rem;
            background: linear-gradient(170deg, rgb(28 46 19 / .96), rgb(13 22 9 / .97)); box-shadow: inset 0 0 0 1px rgb(168 204 126 / .2), 0 40px 80px -50px rgb(0 0 0 / .95); }
        .hw-deck::before { content: ''; position: absolute; left: 1.5rem; right: 1.5rem; top: -1px; height: 2px; border-radius: 999px; pointer-events: none;
            background: linear-gradient(90deg, transparent, var(--acc), transparent) no-repeat; background-size: 28% 100%; animation: hwDkSheen 4s linear infinite; }
        @keyframes hwDkSheen { from { background-position: -40% 0; } to { background-position: 140% 0; } }
        .hw-stage.is-deck:not(.is-live) .hw-deck::before { animation-play-state: paused; }
    }
    @media (max-width: 1023.98px) {
        .hw-stage.is-deck .hw-chip { flex-direction: column; align-items: flex-start; padding: .75rem .7rem .65rem; text-align: left; }
        .hw-stage.is-deck .hw-txt b { font-size: .84rem; }
        .hw-stage.is-deck .hw-txt small { font-size: .72rem; }
        .hw-stage.is-deck .hw-by { top: .55rem; right: .55rem; }
        .hw-stage.is-deck .hw-ico { width: 2.3rem; height: 2.3rem; }
        .hw-stage.is-deck .hw-ico img { width: 1.4rem; height: 1.4rem; }
    }
    @media (prefers-reduced-motion: reduce) {
        .hw-stage.is-deck .hw-chip, .hw-stage.is-deck .hw-ico, .hw-stage.is-deck .hw-chip::after, .hw-stats li { transition: none !important; }
        .hw-deck::before { animation: none !important; display: none; }
    }

    /* ---------- a tool, played on a phone ----------
       Tapping a tool opens this: a phone playing a recording of the real app
       in use, beside what the tool does. A sheet from the bottom on a phone,
       a card in the middle on a desk; Previous and Next walk the tools. */
    html.hw-lock { overflow: hidden; }
    .hw-film { position: fixed; inset: 0; z-index: 300; display: flex; align-items: flex-end; justify-content: center; }
    .hw-film[hidden] { display: none; }
    .hw-film-bg { position: absolute; inset: 0; background: rgb(6 10 4 / .74); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); opacity: 0; transition: opacity .3s var(--ease); touch-action: none; }
    .hw-film.is-on .hw-film-bg { opacity: 1; }
    .hw-film-card { position: relative; width: 100%; max-width: 40rem; max-height: 94vh; overflow-y: auto; overscroll-behavior: contain; text-align: left; color: var(--ink);
        padding: 1.1rem 1.1rem calc(1.4rem + env(safe-area-inset-bottom, 0px)); border-radius: 1.6rem 1.6rem 0 0;
        background: linear-gradient(180deg, #1a2d12, #0f1a0a); border: 1px solid rgb(168 204 126 / .2); border-bottom: 0;
        transform: translateY(100%); transition: transform .42s var(--ease); }
    .hw-film.is-on .hw-film-card { transform: none; }
    /* On a phone the X rides at the top of the sheet as it scrolls (it used
       to scroll away with the words), and takes no room of its own. */
    .hw-film-x { position: sticky; top: 0; z-index: 2; width: 2.75rem; height: 2.75rem; margin: 0 0 -2.75rem auto; border-radius: .9rem; display: grid; place-items: center;
        background: rgb(255 255 255 / .12); color: #fff; transition: background .28s var(--ease); }
    .hw-film-x:hover { background: rgb(255 255 255 / .18); }
    .hw-film-x:focus-visible { outline: 2px solid var(--acc); outline-offset: 2px; }
    .hw-film-x svg { width: 1.1rem; height: 1.1rem; }
    .hw-film-phone { width: min(13.5rem, 56vw); margin: .3rem auto 0; padding: .45rem; border-radius: 2.2rem; background: linear-gradient(160deg, #262d22, #0a0d08 70%);
        box-shadow: 0 40px 70px -40px rgb(0 0 0 / .9), 0 0 0 1px rgb(255 255 255 / .1) inset, 0 0 0 6px rgb(168 204 126 / .07), 0 0 50px -12px rgb(168 204 126 / .35); }
    .hw-film-scr { position: relative; aspect-ratio: 390 / 844; overflow: hidden; border-radius: 1.8rem; background: #f1f3f5; }
    .hw-film-scr video { display: block; width: 100%; height: 100%; object-fit: cover; }
    .hw-film-scr::after { content: ''; position: absolute; left: 50%; top: 50%; width: 2.2rem; height: 2.2rem; margin: -1.1rem 0 0 -1.1rem; border-radius: 999px;
        border: 3px solid rgb(74 124 42 / .2); border-top-color: #4a7c2a; opacity: 0; transition: opacity .3s ease; animation: hwSpin .8s linear infinite; }
    .hw-film-scr.is-loading::after { opacity: 1; }
    .hw-film.no-video .hw-film-phone { display: none; }
    .hw-film-copy { margin-top: 1.1rem; }
    .hw-film-head { display: flex; align-items: center; gap: .8rem; margin-top: .55rem; padding-right: 2.6rem; }
    .hw-film-head .hw-ico { width: 3.1rem; height: 3.1rem; border-radius: 1rem; }
    .hw-film-head .hw-ico img { width: 1.9rem; height: 1.9rem; }
    .hw-film-head .hw-ico.is-face img { width: 100%; height: 100%; }
    .hw-film-head b { display: block; font-family: var(--font-heading); font-size: 1.2rem; font-weight: 800; line-height: 1.2; color: #fff; }
    .hw-film-head small { display: block; margin-top: .2rem; font-size: .85rem; line-height: 1.4; color: var(--mute); }
    .hw-film-head em { display: inline-flex; align-items: center; gap: .3rem; margin-top: .4rem; padding: .12rem .5rem .12rem .15rem; border-radius: 999px;
        background: var(--acc); color: #3b2f00; font-style: normal; font-size: .62rem; font-weight: 900; letter-spacing: .05em; text-transform: uppercase; }
    .hw-film-head em img { width: 1rem; height: 1rem; border-radius: 999px; }
    .hw-film-head em[hidden] { display: none; }
    .hw-film-body { margin-top: 1rem; }
    .hw-film-body p { font-size: .95rem; line-height: 1.6; color: #d9e5cd; }
    /* A close within a thumb's reach at the end of the sheet (a phone only). */
    .hw-film-done { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 3rem; margin-top: 1.3rem; border-radius: .9rem; font-weight: 800; color: #fff;
        border: 1.5px solid rgb(255 255 255 / .28); background: rgb(255 255 255 / .05); transition: background .28s var(--ease), border-color .28s var(--ease); }
    .hw-film-done:hover, .hw-film-done:active { background: rgb(255 255 255 / .12); border-color: rgb(255 255 255 / .45); }
    .hw-film-done:focus-visible { outline: 2px solid var(--acc); outline-offset: 2px; }
    .hw-film.is-swap .hw-film-copy, .hw-film.is-swap .hw-film-phone { animation: hwSwap .45s var(--ease); }
    @keyframes hwSwap { from { opacity: .15; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    @media (min-width: 768px) {
        .hw-film { align-items: center; padding: 1.5rem; }
        .hw-film-card { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 2.3rem; max-width: 56rem; padding: 2rem 2.3rem;
            border-radius: 1.6rem; border-bottom: 1px solid rgb(168 204 126 / .2); opacity: 0; transform: translateY(26px) scale(.97);
            transition: transform .42s var(--ease), opacity .3s var(--ease); }
        .hw-film.is-on .hw-film-card { opacity: 1; transform: none; }
        .hw-film-x { position: absolute; top: .8rem; right: .8rem; width: 2.4rem; height: 2.4rem; margin: 0; border-radius: .8rem; }
        .hw-film-done { display: none; }
        .hw-film-phone { width: 15.5rem; margin: 0; }
        .hw-film-copy { margin-top: 0; }
        .hw-film.no-video .hw-film-card { grid-template-columns: minmax(0, 1fr); max-width: 34rem; }
    }
    @media (min-width: 768px) and (max-height: 760px) { .hw-film-phone { width: 12.5rem; } }

    @media (prefers-reduced-motion: reduce) {
        .hw *, .hw *::before, .hw *::after { animation: none !important; transition: none !important; }
        .hw .hw-head, .hw .hw-say, .hw .hw-hub, .hw .hw-item, .hw .hw-w, .hw .hw-ping, .hw .hw-copy > * { opacity: 1 !important; transform: none !important; }
        .hw .hw-arc { stroke-dashoffset: 0; }
        .hw .hw-dest, .hw .hw-swirl { transform: none; }
        .hw .hw-spark { display: none; }
        .hw .hw-dot { opacity: var(--o); }
        .hw .hw-dot.g { transform: none; }
        .hw .hw-flow, .hw .hw-line-flow { display: none; }
    }
</style>
@endpush
@endonce

<div class="hw" data-hw data-hw-mode="{{ $hwMode }}">
    {{-- The top: Anee on the phone, the start of every step below. --}}
    <section class="hw-hero is-wheel">
        <div class="hw-copy">
            <p class="hw-kick">How it works</p>
            <{{ $hwTop }} class="hw-h1">From the first plan to the last sack, <em>Anee is with you</em></{{ $hwTop }}>
            <div class="hw-tally">
                <span class="is-gold"><b data-hw-count="{{ $hwTally['tools'] }}">{{ $hwTally['tools'] }}</b><small>tools in one app</small></span>
                <span><b data-hw-count="{{ count($hwStages) }}">{{ count($hwStages) }}</b><small>steps, one season</small></span>
                <span><b data-hw-count="{{ $hwTally['free'] }}">{{ $hwTally['free'] }}</b><small>on every plan</small></span>
                <span><b data-hw-count="{{ $hwTally['anee'] }}">{{ $hwTally['anee'] }}</b><small>run by Anee herself</small></span>
            </div>
            <p class="hw-lede">{{ $hwTally['tools'] }} tools that follow your season the way a farm lives it: plan, build the plan, plant, grow, protect, harvest, then look back. Every step has its tools, and Anee, your smart farm technician, works beside you at each one.</p>
            <div class="hw-btns">
                @if ($hwMode === 'site')
                    <a href="{{ route('signup') }}" class="btn btn-accent btn-lg">Start now</a>
                @endif
                <button type="button" class="hw-ghost" data-hw-go="{{ $hwStages[0]['key'] }}">See the {{ \App\Support\HowItWorks::stepWord() }} steps
                    <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                </button>
            </div>
            @if ($hwMode === 'site')@include('partials.cta-offer')@endif
        </div>
        {{-- The season as a wheel (2026-10-28, the owner: "make the top part where there's an initial phone animation
             better? you can remove the phone and change that part entirely"): the steps by hand around it, each with its
             tools, a light that goes round the season and wakes each step in turn, and Anee Auto in the middle, the way
             to have all of them done. Any step takes you to it. --}}
        @php
            $hwRing = collect($hwStages)->reject(fn ($s) => $s['key'] === 'auto')->values();
            $hwRingN = max(1, $hwRing->count());
            $hwNum = fn ($key) => collect($hwStages)->search(fn ($s) => $s['key'] === $key) + 1;
            $hwSpin = 14;
        @endphp
        <div class="hw-wheel" data-hw-source style="--spin: {{ $hwSpin }}s">
            <svg class="hw-wh-svg" viewBox="0 0 400 400" aria-hidden="true">
                <defs><linearGradient id="hwWhG" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a8cc7e"/><stop offset="1" stop-color="#f5c518"/></linearGradient></defs>
                <circle class="hw-wh-track" cx="200" cy="200" r="160"/>
                <circle class="hw-wh-arc" cx="200" cy="200" r="160" pathLength="1"/>
                <g class="hw-wh-orbit"><circle class="halo" cx="200" cy="40" r="15"/><circle cx="200" cy="40" r="6.5"/></g>
            </svg>
            @if ($hwMode === 'site' && collect($hwStages)->contains('key', 'auto'))
                <button type="button" class="hw-wh-core" data-hw-go="auto">
                    <i aria-hidden="true"></i><i aria-hidden="true"></i>
                    <img src="{{ asset('images/anee/emoji/salute.png') }}" alt="" width="96" height="96">
                    <b>Anee Auto</b><small>Step {{ $hwNum('auto') }}: she runs all {{ $hwRing->count() }}</small>
                </button>
            @else
                <span class="hw-wh-core is-plain"><i aria-hidden="true"></i><img src="{{ asset('images/anee/emoji/salute.png') }}" alt="" width="96" height="96"><b>Anee</b><small>at every step</small></span>
            @endif
            @foreach ($hwRing as $i => $st)
                @php $hwA = deg2rad(-90 + $i * 360 / $hwRingN); @endphp
                <button type="button" class="hw-wh-node" data-hw-go="{{ $st['key'] }}" aria-label="Step {{ $hwNum($st['key']) }}, {{ $st['title'] }}: {{ count(array_filter($st['items'])) }} tools"
                    style="--x: {{ round(50 + 40 * cos($hwA), 3) }}%; --y: {{ round(50 + 40 * sin($hwA), 3) }}%; --lx: {{ round(cos($hwA), 3) }}; --ly: {{ round(sin($hwA), 3) }}; --k: {{ $i }}; --t: {{ round($i * $hwSpin / $hwRingN, 2) }}s">
                    <span class="hw-wh-dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $st['glyph'] }}"/></svg><em>{{ $hwNum($st['key']) }}</em></span>
                    <span class="hw-wh-l"><b>{{ $st['word'] }}</b><small>{{ count(array_filter($st['items'])) }} tools</small></span>
                </button>
            @endforeach
        </div>
    </section>

    <div class="hw-steps">
        <div class="hw-drop" aria-hidden="true"><svg></svg></div>
        <div class="hw-rail" aria-hidden="true"><i class="hw-rail-base"></i><i class="hw-rail-fill"></i><i class="hw-rail-tip"></i></div>

        @php $hwHinted = false; @endphp
        @foreach ($hwStages as $n => $st)
            {{-- On the site Anee Auto is its own flagship band, step 1, not a step with one tool beside Anee's face
                 (2026-10-28, the owner: "since you already have anee auto presented flagship what's the point of
                 puttin the #1 anee face and floating anee auto as well as the left text on it?"). --}}
            @if ($hwMode === 'site' && $st['key'] === 'auto')
                @include('public.how.auto-band', ['hwN' => $n + 1, 'hwWhen' => $st['when']])
                @if ($n === 0)
                    <p class="hw-or"><span>Or do it yourself, step by step</span></p>
                @endif
                @continue
            @endif
            @if ($hwMode === 'site')
                {{-- On the site each step is a deck (2026-10-29, the owner: "the following steps, 2 onwards still look the
                     same ... change but still looking good and animated ... still mobile compatible"): the words, Anee on
                     the rail and the step's counts in one row, then every tool as a card in a panel (what it does, the
                     plan it comes with, Anee's mark), the cards rising in as the step is reached and a light passing from
                     card to card while it is on screen. The dashboard's tour keeps the burst around Anee. --}}
                @php
                    $hwFreeTier = $hwFirstPlan;
                    $dkFree = count(array_filter($st['items'], fn ($t) => ($t['plan']['tier'] ?? '') === $hwFreeTier));
                    $dkAnee = count(array_filter($st['items'], fn ($t) => $t['anee']));
                    // On a desk, the columns that leave the fewest gaps in the last row (four when it is a tie).
                    $dkN = count($st['items']);
                    /* A long step shows its first six tools and folds the rest behind "See all" (2026-11-24, the owner:
                       pages "hard to understand ... make it better and persuasive"): fifteen cards at once read as a
                       wall. The columns are counted for what shows. */
                    $dkFold = $dkN > 8;
                    $dkShow = $dkFold ? 6 : $dkN;
                    $dkCols = collect([4, 5, 3])->sortBy(fn ($c) => [($c - $dkShow % $c) % $c, $c === 4 ? 0 : 1])->first();
                    $dkCols = min($dkCols, max(1, $dkShow));
                @endphp
                <section class="hw-stage is-deck" id="hw-step-{{ $st['key'] }}" data-stage="{{ $st['key'] }}" data-pattern="{{ $st['pattern'] }}" aria-labelledby="hw-h-{{ $st['key'] }}">
                    <svg class="hw-svg" aria-hidden="true"></svg>
                    <header class="hw-head">
                        <p class="hw-step">Step {{ $n + 1 }} <span>{{ $st['when'] }}</span></p>
                        <{{ $hwHead }} class="hw-h2" id="hw-h-{{ $st['key'] }}">{{ $st['title'] }}</{{ $hwHead }}>
                        <p class="hw-sub">{{ $st['lede'] }}</p>
                        @if (! $hwHinted)
                            @php $hwHinted = true; @endphp
                            <p class="hw-hint">Tap any tool to watch it work in the real app. Anee's face on a tool means she does that one for you.</p>
                        @endif
                    </header>
                    <div class="hw-hub" aria-hidden="true">
                        <i class="hw-ring"></i><i class="hw-ring"></i>
                        <span class="hw-hub-core"><img src="{{ asset('images/anee/emoji/' . $st['face'] . '.png') }}" alt="" loading="lazy"></span>
                        <span class="hw-num">{{ $n + 1 }}</span>
                    </div>
                    <div class="hw-deck" style="--dc: {{ $dkCols }}">
                        @foreach ($st['items'] as $i => $it)
                            @php
                                $link = $hwLink($it);
                                $uid = 'hw-' . $st['key'] . '-' . $it['key'];
                                $dkIsFree = ($it['plan']['tier'] ?? '') === $hwFreeTier;
                            @endphp
                            <div class="hw-item {{ $dkFold && $i >= $dkShow ? 'is-extra' : '' }}" style="--i: {{ $i }}" @if ($it['video']) data-video="{{ $it['video'][0] }}" data-poster="{{ $it['video'][1] }}" @endif>
                                <button type="button" class="hw-chip" id="{{ $uid }}-b" aria-haspopup="dialog">
                                    <span class="hw-ico {{ str_starts_with($it['icon'], 'anee/') ? 'is-face' : '' }}"><img src="{{ asset('images/' . $it['icon']) }}" alt="" loading="lazy"></span>
                                    <span class="hw-txt"><b>{{ $it['name'] }}</b><small>{{ $it['short'] }}</small></span>
                                    @if ($it['anee'])<span class="hw-by"><img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="">Anee</span>@endif
                                    <span class="hw-dk-foot">
                                        <em class="hw-dk-plan {{ $dkIsFree ? 'is-free' : '' }}">{{ $dkIsFree ? 'Every plan' : 'Part of anee.io' }}</em>
                                        <i class="hw-plus {{ $it['video'] ? '' : 'is-words' }}" aria-hidden="true"></i>
                                    </span>
                                </button>
                                <div class="hw-more" id="{{ $uid }}" role="region" aria-labelledby="{{ $uid }}-b">
                                    <div><div class="hw-more-in">
                                        <p>{{ $it['what'] }}</p>
                                        <ul class="hw-gets">
                                            @foreach ($it['gets'] as $g)
                                                <li><svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $g }}</li>
                                            @endforeach
                                        </ul>
                                        @if (! empty($it['helps']))
                                            <div class="hw-helps"><div class="hw-helps-h">How it helps your crops and your farm</div>@foreach ($it['helps'] as $h)<div class="hw-helps-i">{!! \App\Support\HowItWorks::helpHtml($h) !!}</div>@endforeach</div>
                                        @endif
                                        <div class="hw-plan {{ ($it['plan']['tier'] ?? '') === $hwFirstPlan ? '' : 'is-part' }}"><i aria-hidden="true"></i><span>{{ ($it['plan']['tier'] ?? '') === $hwFirstPlan ? 'On every plan' : 'Part of anee.io' }}</span></div>
                                        @if ($link)
                                            <a class="hw-link" href="{{ $link[0] }}">{{ $link[1] }}
                                                <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                                        @endif
                                    </div></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @if ($dkFold)
                        <div class="hw-deck-foot">
                            <button type="button" class="hw-deck-more" data-deck-more aria-expanded="false" data-all="See all {{ $dkN }} tools in this step" data-few="Show fewer tools">See all {{ $dkN }} tools in this step</button>
                        </div>
                    @endif
                </section>
            @else
            <section class="hw-stage" id="hw-step-{{ $st['key'] }}" data-stage="{{ $st['key'] }}" data-pattern="{{ $st['pattern'] }}" aria-labelledby="hw-h-{{ $st['key'] }}">
                <svg class="hw-svg" aria-hidden="true"></svg>
                <header class="hw-head">
                    <p class="hw-step">Step {{ $n + 1 }} <span>{{ $st['when'] }}</span></p>
                    <{{ $hwHead }} class="hw-h2" id="hw-h-{{ $st['key'] }}">{{ $st['title'] }}</{{ $hwHead }}>
                    <p class="hw-sub">{{ $st['lede'] }}</p>
                    @if (! $hwHinted)
                        @php $hwHinted = true; @endphp
                        <p class="hw-hint"><i aria-hidden="true"></i>Tap any tool to watch it work in the real app. Anee's face on a tool means she does that one for you.</p>
                    @endif
                </header>
                @if (! empty($st['say']))
                <div class="hw-say">
                    <img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="" loading="lazy">
                    <div><small>Anee</small><p>{!! $hwWords($st['say']) !!}</p></div>
                </div>
                @endif
                {{-- Anee and her tools. On a desk the script scatters the tools
                     around her (.is-scatter); a phone shows them as a grid of
                     icons. Any tool opens the film modal below. --}}
                {{-- An odd count puts one tool straight below Anee, and every line
                     in a step is as long as that one can be: it needs the height. --}}
                @php $fh = 26 + count($st['items']) * 1.8; if (count($st['items']) % 2) $fh = max(37, $fh); @endphp
                <div class="hw-field" style="--fh: {{ $fh }}rem">
                <div class="hw-hub" aria-hidden="true">
                    <i class="hw-ring"></i><i class="hw-ring"></i>
                    {{-- In the app the step wears its own mark, not Anee's face (the owner, 2026-10-07). --}}
                    @if ($hwMode === 'app')
                        <span class="hw-hub-core is-glyph"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $st['glyph'] }}"/></svg></span>
                    @else
                        <span class="hw-hub-core"><img src="{{ asset('images/anee/emoji/' . $st['face'] . '.png') }}" alt="" loading="lazy"></span>
                    @endif
                    <span class="hw-num">{{ $n + 1 }}</span>
                </div>
                @foreach ($st['items'] as $i => $it)
                    @php
                        $link = $hwLink($it);
                        $uid = 'hw-' . $st['key'] . '-' . $it['key'];
                    @endphp
                    <div class="hw-item" style="--i: {{ $i }}" @if ($it['nudge']) data-nudge="{{ implode(',', $it['nudge']) }}" @endif @if ($it['video']) data-video="{{ $it['video'][0] }}" data-poster="{{ $it['video'][1] }}" @endif>
                        <div class="hw-float">
                            <button type="button" class="hw-chip" id="{{ $uid }}-b" aria-haspopup="dialog">
                                <span class="hw-ico {{ str_starts_with($it['icon'], 'anee/') ? 'is-face' : '' }}"><img src="{{ asset('images/' . $it['icon']) }}" alt="" loading="lazy"></span>
                                <span class="hw-txt"><b>{{ $it['name'] }}</b><small>{{ $it['short'] }}</small></span>
                                @if ($it['anee'])<span class="hw-by"><img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="">Anee</span>@endif
                                <i class="hw-plus {{ $it['video'] ? '' : 'is-words' }}" aria-hidden="true"></i>
                            </button>
                            <div class="hw-more" id="{{ $uid }}" role="region" aria-labelledby="{{ $uid }}-b">
                                <div><div class="hw-more-in">
                                    <p>{{ $it['what'] }}</p>
                                    <ul class="hw-gets">
                                        @foreach ($it['gets'] as $g)
                                            <li><svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>{{ $g }}</li>
                                        @endforeach
                                    </ul>
                                    {{-- How it helps (2026-10-28, the owner): the tool's feature page's own points. A div, so the film window's p rule leaves it be. --}}
                                    @if (! empty($it['helps']))
                                        <div class="hw-helps"><div class="hw-helps-h">How it helps your crops and your farm</div>@foreach ($it['helps'] as $h)<div class="hw-helps-i">{!! \App\Support\HowItWorks::helpHtml($h) !!}</div>@endforeach</div>
                                    @endif
                                    {{-- What it comes with (2026-10-18), naming no plan since 2026-12-15. A div, so the
                                         film modal's paragraph rule leaves it be. --}}
                                    <div class="hw-plan {{ ($it['plan']['tier'] ?? '') === $hwFirstPlan ? '' : 'is-part' }}"><i aria-hidden="true"></i><span>{{ ($it['plan']['tier'] ?? '') === $hwFirstPlan ? 'On every plan' : 'Part of anee.io' }}</span></div>
                                    @if ($link)
                                        <a class="hw-link" href="{{ $link[0] }}">{{ $link[1] }}
                                            <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></svg></a>
                                    @endif
                                </div></div>
                            </div>
                        </div>
                    </div>
                @endforeach
                </div>
            </section>
            @endif
            {{-- After setting up: a phone on the activities board. After the
                 count: a phone asking Anee about a crop, before problems. --}}
            @if ($st['key'] === 'auto' && $n === 0)
                <p class="hw-or"><span>Or do it yourself, step by step</span></p>
            @elseif ($st['key'] === 'plant')
                @include('public.how.board-band')
            @elseif ($st['key'] === 'grow')
                @include('public.how.chat-band')
            @endif
        @endforeach

        <div class="hw-end">
            <span class="hw-loop" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.1 15a7.5 7.5 0 0013.4 1.5M18.9 9A7.5 7.5 0 005.5 7.5"/></svg></span>
            <p class="hw-step">And then <span>season after season</span></p>
            <{{ $hwHead }} class="hw-h2">The next season starts smarter</{{ $hwHead }}>
            <p>Your best lot's season goes into the Protocol Builder, the Anee Season Report says what to change, and Anee reads it all with you. Every season you record makes the next one easier to plan.</p>
            {{-- The loop of a season into the next, as three cards (2026-10-28, the owner: "make ... the lower parts of
                 /how-it-works look better"). --}}
            <div class="hw-cycle">
                @foreach ([
                    ['icons/checklist.png', 'Your best lot, as a recipe', 'Write what worked into the Protocol Builder, on a day count, ready for the next season.'],
                    ['icons/ab-testing.png', 'What to change, in plain words', 'The Anee Season Report reads the season you kept and says what to change next time.'],
                    ['anee/avatar-160.jpg', 'A plan that starts ahead', 'Anee reads every record you kept, so the next plan starts from your own numbers, not from zero.'],
                ] as $i => [$icon, $t, $w])
                    <div class="hw-cy" style="--k: {{ $i }}">
                        <span class="hw-cy-ico{{ str_starts_with($icon, 'anee/') ? ' is-face' : '' }}"><img src="{{ asset('images/' . $icon) }}" alt="" loading="lazy" width="44" height="44"></span>
                        <b>{{ $t }}</b><span>{{ $w }}</span>
                    </div>
                    @if ($i < 2)<span class="hw-cy-to" aria-hidden="true"><i></i></span>@endif
                @endforeach
            </div>
            <div class="hw-btns">
                <button type="button" class="hw-ghost" data-hw-go="{{ $hwStages[0]['key'] }}">Back to step 1
                    <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true" style="transform: rotate(180deg)"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                </button>
                {{-- On the site the page's own way in follows right below, so no second sign up button here. --}}
                @if ($hwMode === 'app')
                    <a href="{{ route('sm.index') }}" class="btn btn-accent">Open my schedules</a>
                @endif
            </div>
        </div>
    </div>

    {{-- A tool, played on a phone: the real app in use, beside the tool's own card. --}}
    <div class="hw-film" hidden role="dialog" aria-modal="true" aria-label="About this tool">
        <div class="hw-film-bg" data-film-close></div>
        <div class="hw-film-card">
            <button type="button" class="hw-film-x" data-film-close aria-label="Close">
                <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
            <div class="hw-film-phone"><div class="hw-film-scr"><video muted playsinline loop preload="none" aria-hidden="true"></video></div></div>
            <div class="hw-film-copy">
                <p class="hw-step hw-film-step"></p>
                <div class="hw-film-head">
                    <span class="hw-ico"></span>
                    <div><b></b><small></small><em hidden><img src="{{ asset('images/anee/avatar-160.jpg') }}" alt="">With Anee</em></div>
                </div>
                <div class="hw-film-body"></div>
                <button type="button" class="hw-film-done" data-film-close>Close</button>
            </div>
        </div>
    </div>

    <script type="application/json" data-hw-phone>@json(['email' => $hwPhone['email']])</script>
</div>

@once
@push('scripts')
<script>
(() => {
    if (window.HowItWorks) return;
    const NS = 'http://www.w3.org/2000/svg';
    const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const wide = () => window.matchMedia('(min-width: 1024px)').matches;
    const make = (tag, attrs = {}) => { const n = document.createElementNS(NS, tag); for (const k in attrs) n.setAttribute(k, attrs[k]); return n; };
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

    /* ---- the phone: the login page, then the dashboard scrolled the way a
       thumb would, then the Schedules tab: the season's card, its modules
       and its activities board, where today opens and two tasks get done.
       Round and round while it is on screen; each part of the dashboard
       that comes into view lights its note, the board lights today's. ---- */
    function phone(root) {
        const scr = root.querySelector('.hw-scr'), app = root.querySelector('.hwr');
        if (!scr || !app) return;
        const fit = () => { if (scr.clientWidth) app.style.setProperty('--sc', scr.clientWidth / 390); };
        fit();
        new ResizeObserver(fit).observe(scr);
        const q = (sel) => app.querySelector(sel), qa = (sel) => [...app.querySelectorAll(sel)];
        const login = q('.s-login'), dash = q('.s-dash'), seasons = q('.s-list'), hub = q('.s-hub'), acts = q('.s-acts');
        const scenes = [login, dash, seasons, hub, acts].filter(Boolean);
        const email = q('[data-f="email"]'), pass = q('[data-f="pass"]'), btn = q('.hwr-btn'), tap = q('.hw-tap');
        const tabs = qa('.s-dash .hwr-nav span'), openBtn = q('.hwl-open'), today = q('.hwa-g.is-today');
        const cards = qa('.hwa-c');
        const track = q('.hwr-track'), tasks = qa('.hwr-task'), dots = qa('.hwr-dots i');
        const parts = qa('[data-s]');
        const data = JSON.parse(root.querySelector('[data-hw-phone]').textContent || '{}');
        const ping = (k) => root._hwPing && root._hwPing(k);
        const sc = () => parseFloat(app.style.getPropertyValue('--sc')) || .6;
        if (still()) {
            login.classList.remove('is-on'); dash.classList.add('is-on');
            ping(0);
            return;
        }
        let seen = false;
        new IntersectionObserver((es) => { seen = es.some((e) => e.isIntersecting); }).observe(root.querySelector('.hw-phone'));
        const until = async () => { while (!seen || document.hidden) await sleep(400); };
        // Where a tap lands, in the app's own (unscaled) pixels.
        const tapAt = (el) => {
            const a = app.getBoundingClientRect(), r = el.getBoundingClientRect(), k = sc();
            tap.style.left = ((r.left - a.left) / k + (r.width / k) * .5) + 'px';
            tap.style.top = ((r.top - a.top) / k + (r.height / k) * .55) + 'px';
            tap.classList.remove('is-tap'); void tap.offsetWidth; tap.classList.add('is-tap');
        };
        const type = async (fld, text, ms) => {
            const out = fld.querySelector('.v');
            fld.classList.add('has');
            for (const ch of text) { await until(); out.textContent += ch; await sleep(ms); }
        };
        // A screen's list rolls so a part sits near the top, never past the
        // end (no part: back to the top). Measured against the list itself,
        // in the app's pixels: a part's offsetTop counts from whichever card
        // holds it.
        const scrollTo = (el, scene = dash) => {
            const v = scene.querySelector('.hwr-view'), l = scene.querySelector('.hwr-list');
            const max = Math.max(0, l.offsetHeight - v.clientHeight);
            const at = el ? (el.getBoundingClientRect().top - l.getBoundingClientRect().top) / sc() : 0;
            l.style.transform = 'translateY(' + (-Math.min(max, Math.max(0, at - 12))) + 'px)';
        };
        // One screen slides out as the next slides in.
        const swap = (from, to) => { from.classList.remove('is-on'); from.classList.add('is-gone'); to.classList.remove('is-gone'); to.classList.add('is-on'); };
        const press = (el) => { el.classList.add('is-press'); setTimeout(() => el.classList.remove('is-press'), 200); };
        // The later screens' pictures load once the film has started, not with the page.
        const wake = () => qa('img[data-src]').forEach((i) => { i.src = i.dataset.src; i.removeAttribute('data-src'); });
        const slide = (i) => {
            track.style.transform = 'translateX(' + (-100 * i) + '%)';
            dots.forEach((d, k) => d.classList.toggle('on', k === i));
        };
        const hot = (el) => parts.forEach((p) => p.classList.toggle('is-hot', p === el));
        const reset = () => {
            [email, pass].forEach((f) => { f.classList.remove('is-focus', 'has'); f.querySelector('.v').textContent = ''; });
            btn.classList.remove('is-press', 'is-busy');
            scenes.forEach((sc0) => { sc0.classList.remove('is-on', 'is-gone'); const l = sc0.querySelector('.hwr-list'); if (l) l.style.transform = ''; });
            login.classList.add('is-on');
            slide(0); tasks.forEach((t) => t.classList.remove('is-done')); hot(null);
            tabs.forEach((t, k) => t.classList.toggle('on', k === 0));
            if (today) today.classList.remove('is-open');
            cards.forEach((c) => c.classList.remove('is-done'));
            ping(-1);
        };
        const part = (s) => parts.find((p) => p.dataset.s === s);
        (async () => {
            await sleep(800);
            for (;;) {
                reset();
                await sleep(1000);
                wake();
                await until(); tapAt(email); email.classList.add('is-focus'); await sleep(350);
                await type(email, data.email || 'juan@bukid.ph', 65); await sleep(300);
                email.classList.remove('is-focus'); tapAt(pass); pass.classList.add('is-focus'); await sleep(300);
                await type(pass, '••••••••', 80); await sleep(350);
                pass.classList.remove('is-focus'); await until(); tapAt(btn); btn.classList.add('is-press'); await sleep(180);
                btn.classList.remove('is-press'); btn.classList.add('is-busy'); await sleep(1100);
                login.classList.remove('is-on'); login.classList.add('is-gone'); dash.classList.add('is-on');
                await sleep(2000);
                // The tip of the day.
                await until(); scrollTo(part('tip')); hot(part('tip')); ping(2); await sleep(2300);
                // Today's work on the season: the tasks slide by, two get done.
                await until(); scrollTo(part('tasks')); hot(part('tasks')); ping(0); await sleep(1300);
                tasks[0] && tasks[0].classList.add('is-done'); await sleep(900);
                slide(1); await sleep(1000); tasks[1] && tasks[1].classList.add('is-done'); await sleep(900);
                slide(2); await sleep(1300);
                // The weather for the farm.
                await until(); scrollTo(part('wx')); hot(part('wx')); ping(1); await sleep(2300);
                // And the news feed.
                await until(); scrollTo(part('post')); hot(part('post')); ping(3); await sleep(2600);
                hot(null);
                await sleep(600);
                if (!seasons || !hub || !acts) { dash.classList.remove('is-on'); dash.classList.add('is-gone'); ping(-1); await sleep(800); continue; }
                // The Schedules tab: the season's card, then Open.
                await until(); tapAt(tabs[1]); tabs.forEach((t, k) => t.classList.toggle('on', k === 1)); await sleep(280);
                swap(dash, seasons); ping(-1); await sleep(1900);
                await until(); scrollTo(part('season'), seasons); hot(part('season')); await sleep(1800);
                await until(); tapAt(openBtn); press(openBtn); await sleep(340);
                hot(null); swap(seasons, hub); await sleep(2000);
                // The season's modules: down past the grid, back up to Activities.
                await until(); scrollTo(hub.querySelector('.hwh-grid'), hub); await sleep(2700);
                await until(); scrollTo(null, hub); await sleep(1300);
                hot(part('acts')); await sleep(800);
                await until(); tapAt(part('acts')); press(part('acts')); await sleep(340);
                hot(null); swap(hub, acts); ping(0); await sleep(1600);
                // The activities board: today opens, and two of its tasks get done.
                await until(); tapAt(today.querySelector('.hwa-h')); today.classList.add('is-open'); await sleep(850);
                await until(); scrollTo(today, acts); await sleep(1700);
                for (const c of cards.slice(0, 2)) { await until(); tapAt(c.querySelector('.ck')); c.classList.add('is-done'); await sleep(1250); }
                await sleep(1300);
                acts.classList.remove('is-on'); acts.classList.add('is-gone'); ping(-1);
                await sleep(800);
            }
        })();
    }

    /* ---- what both band phones share: the 390px screen fitted to its
       frame, the notes beside the phone with their lines on a desk (to
       whichever side the notes sit), a fingertip, and playing only while
       the band is on screen. ---- */
    function bandKit(band) {
        const scr = band.querySelector('.hw-scr2'), app = band.querySelector('.hwr');
        const fit = () => { if (scr.clientWidth) app.style.setProperty('--sc', scr.clientWidth / 390); };
        fit();
        new ResizeObserver(fit).observe(scr);
        const sc = () => parseFloat(app.style.getPropertyValue('--sc')) || .6;
        const notes = [...band.querySelectorAll('.hw-note')];
        const svg = band.querySelector('.hw-band-svg'), phoneEl = band.querySelector('.hw-phone2'), tap = band.querySelector('.hw-tap');
        const lines = () => {
            svg.textContent = '';
            if (!wide()) return;
            const b = band.getBoundingClientRect(), p = phoneEl.getBoundingClientRect();
            svg.setAttribute('viewBox', `0 0 ${b.width} ${b.height}`);
            notes.forEach((n, i) => {
                const r = n.getBoundingClientRect(), left = r.right <= p.left;
                const sx = (left ? p.left : p.right) - b.left, sy = p.top - b.top + p.height * (.3 + i * (.4 / Math.max(1, notes.length - 1)));
                const ex = (left ? r.right : r.left) - b.left, ey = r.top - b.top + r.height / 2, dx = ex - sx;
                const d = `M ${sx} ${sy} C ${sx + dx * .5} ${sy}, ${sx + dx * .5} ${ey}, ${ex} ${ey}`;
                const base = make('path', { d, class: 'hw-arc', pathLength: 1 }), flow = make('path', { d, class: 'hw-flow', pathLength: 1 }), dot = make('circle', { cx: ex, cy: ey, r: 3.5, class: 'hw-dest' });
                [base, flow, dot].forEach((x) => x.style.setProperty('--i', i + 2));
                svg.append(base, flow, dot);
                n._arc = [base, flow, dot];
                if (n.classList.contains('is-hot')) n._arc.forEach((x) => x.classList.add('is-on'));
            });
        };
        new ResizeObserver(() => requestAnimationFrame(lines)).observe(band);
        const note = (k) => notes.forEach((n, i) => {
            n.classList.toggle('is-hot', i === k);
            if (k === 99 || i < k) n.classList.add('is-read');
            (n._arc || []).forEach((x) => x.classList.toggle('is-on', i === k));
        });
        const clear = () => notes.forEach((n) => { n.classList.remove('is-hot', 'is-read'); (n._arc || []).forEach((x) => x.classList.remove('is-on')); });
        let seen = false;
        new IntersectionObserver((es) => {
            seen = es.some((e) => e.isIntersecting);
            if (seen) band.classList.add('is-in');
        }, { threshold: .2 }).observe(band);
        const until = async () => { while (!seen || document.hidden) await sleep(400); };
        const tapAt = (el) => {
            const a = app.getBoundingClientRect(), r = el.getBoundingClientRect(), k = sc();
            tap.style.left = ((r.left - a.left) / k + (r.width / k) * .5) + 'px';
            tap.style.top = ((r.top - a.top) / k + (r.height / k) * .5) + 'px';
            tap.classList.remove('is-tap'); void tap.offsetWidth; tap.classList.add('is-tap');
        };
        return { app, sc, notes, note, clear, until, tapAt, tap };
    }

    /* ---- between steps 3 and 4: the season's activities board. A note goes
       on today from the day's menu, the scouting is held and dragged to
       tomorrow, the urea is ticked done, then Modules opens Growth Stages
       and the open lot is read down to its timeline. ---- */
    function boardFilm(root) {
        const band = root.querySelector('#hw-board');
        if (!band) return;
        const { sc, notes, note, clear, until, tapAt, tap } = bandKit(band);
        const q = (sel) => band.querySelector(sel), qa = (sel) => [...band.querySelectorAll(sel)];
        const board = q('.s-board'), growth = q('.s-growth');
        const today = q('.hwb-today'), count = today.querySelector('.hwa-h .ct');
        const memo = q('.hwb-memo'), cards = [...today.querySelectorAll('.hwa-c')];
        const menu = q('.hwb-menu'), editor = q('.hwb-editor'), mods = q('.hwb-mods');
        const noteRow = q('[data-row="note"]'), growthRow = q('[data-row="growth"]'), mview = q('.hwb-mview'), mlist = q('.hwb-mlist');
        const title = q('.hwb-title'), text = q('.hwb-text'), pick = q('.hwb-chips [data-pick]'), save = q('.hwb-save');
        const rest = q('.hwb-rest'), tmr = q('.hwb-tmr'), restBox = rest.querySelector('.hwa-rest');
        const words = { title: memo.querySelector('b').textContent, body: memo.querySelector('p').textContent };
        // A screen's list rolls so a part sits near the top (no part: back to the top).
        const roll = (scene, el, pad = 12) => {
            const v = scene.querySelector('.hwr-view'), l = scene.querySelector('.hwr-list');
            const max = Math.max(0, l.offsetHeight - v.clientHeight);
            const at = el ? (el.getBoundingClientRect().top - l.getBoundingClientRect().top) / sc() : 0;
            l.style.transform = 'translateY(' + (-Math.min(max, Math.max(0, at - pad))) + 'px)';
        };
        const press = (el) => { el.classList.add('is-press'); setTimeout(() => el.classList.remove('is-press'), 200); };
        const type = async (fld, said, ms) => {
            const out = fld.querySelector('.v');
            fld.classList.add('has', 'is-focus');
            for (const ch of said) { await until(); out.textContent += ch; await sleep(ms); }
            fld.classList.remove('is-focus');
        };
        const wake = () => qa('img[data-src]').forEach((i) => { i.src = i.dataset.src; i.removeAttribute('data-src'); });
        const reset = () => {
            [menu, editor, mods].forEach((x) => x.classList.remove('is-on'));
            memo.classList.add('is-shut');
            [title, text].forEach((f) => { f.classList.remove('has', 'is-focus'); f.querySelector('.v').textContent = ''; });
            pick.classList.remove('on');
            [noteRow, growthRow].forEach((r) => r.classList.remove('is-hot'));
            cards.forEach((c) => c.classList.remove('is-done', 'is-dragging', 'is-gone'));
            rest.classList.remove('is-shut'); restBox.classList.remove('is-over'); tmr.classList.add('is-shut');
            count.textContent = cards.length;
            mlist.style.transform = '';
            [board, growth].forEach((x) => { x.classList.remove('is-gone'); x.querySelector('.hwr-list').style.transform = ''; });
            growth.classList.remove('is-on'); board.classList.add('is-on');
            clear();
        };
        if (still()) {
            wake();
            memo.classList.remove('is-shut'); cards[0].classList.add('is-done'); cards[2].classList.add('is-gone');
            rest.classList.add('is-shut'); tmr.classList.remove('is-shut'); count.textContent = cards.length - 1;
            notes.forEach((n) => n.classList.add('is-read'));
            return;
        }
        (async () => {
            await sleep(700);
            for (;;) {
                reset();
                await until(); wake(); await sleep(1300);
                // A note on today: the day's menu, then the note editor.
                note(0);
                await until(); tapAt(today.querySelector('.hwa-h .kb')); await sleep(260);
                menu.classList.add('is-on'); await sleep(1100);
                await until(); tapAt(noteRow); noteRow.classList.add('is-hot'); await sleep(320);
                menu.classList.remove('is-on'); editor.classList.add('is-on'); await sleep(950);
                await until(); tapAt(title); await sleep(220);
                await type(title, words.title, 45); await sleep(250);
                await until(); tapAt(pick); pick.classList.add('on'); await sleep(550);
                await until(); tapAt(text); await sleep(220);
                await type(text, words.body, 28); await sleep(450);
                await until(); tapAt(save); press(save); await sleep(320);
                editor.classList.remove('is-on'); await sleep(380);
                memo.classList.remove('is-shut'); roll(board, today); await sleep(2000);
                // The scouting goes to tomorrow: held, carried, let go.
                note(1);
                const card = cards[2];
                await until(); roll(board, cards[1]); await sleep(1400);
                await until(); tapAt(card); tap.classList.add('is-hold'); await sleep(420);
                const v = board.querySelector('.hwr-view'), k = sc(), vr = v.getBoundingClientRect(), cr = card.getBoundingClientRect();
                const ghost = card.cloneNode(true);
                ghost.classList.add('hwb-ghost');
                Object.assign(ghost.style, { left: (cr.left - vr.left) / k + 'px', top: (cr.top - vr.top) / k + 'px', width: cr.width / k + 'px' });
                v.appendChild(ghost);
                card.classList.add('is-dragging');
                void ghost.offsetWidth; ghost.classList.add('is-up'); await sleep(450);
                const dy = (restBox.getBoundingClientRect().top - cr.top) / k + 4, dx = 10;
                ghost.style.transform = `translate(${dx}px, ${dy}px) scale(1.03)`;
                tap.style.left = (parseFloat(tap.style.left) + dx) + 'px'; tap.style.top = (parseFloat(tap.style.top) + dy) + 'px';
                await sleep(550); restBox.classList.add('is-over'); await sleep(550);
                ghost.classList.add('is-drop'); tap.classList.remove('is-hold');
                card.classList.remove('is-dragging'); card.classList.add('is-gone');
                rest.classList.add('is-shut'); tmr.classList.remove('is-shut'); count.textContent = cards.length - 1;
                await sleep(350); ghost.remove(); await sleep(1300);
                // The urea gets done.
                note(2);
                await until(); roll(board, today); await sleep(1300);
                await until(); tapAt(cards[0].querySelector('.ck')); cards[0].classList.add('is-done'); await sleep(1600);
                // On the site the film stays on the Activities board (2026-10-29, the owner: "feature the activity
                // module"): the days ahead roll by, each with its tasks, then back to today.
                if (root.dataset.hwMode === 'site') {
                    note(3);
                    const days = [...board.querySelectorAll('.hwa-g')];
                    await until(); roll(board, days[days.length - 1]); await sleep(2400);
                    await until(); roll(board, today); await sleep(1800);
                    note(99); await sleep(1400);
                    continue;
                }
                // Modules, then Growth Stages, read down to the timeline.
                note(3);
                await until(); tapAt(board.querySelector('.hwa-tools .m')); await sleep(260);
                mods.classList.add('is-on'); await sleep(1100);
                await until();
                const want = (growthRow.getBoundingClientRect().bottom - mlist.getBoundingClientRect().top) / sc() - mview.clientHeight + 24;
                mlist.style.transform = 'translateY(' + (-Math.max(0, want)) + 'px)'; await sleep(1000);
                await until(); tapAt(growthRow); growthRow.classList.add('is-hot'); await sleep(450);
                mods.classList.remove('is-on'); board.classList.remove('is-on'); board.classList.add('is-gone'); growth.classList.add('is-on'); await sleep(2000);
                await until(); roll(growth, q('.hwg-card.is-open')); await sleep(2300);
                await until(); roll(growth, q('.hwg-lists') || q('.hwg-needs') || q('.hwg-steps')); await sleep(2600);
                await until(); roll(growth, q('.hwg-steps')); await sleep(2600);
                note(99); await sleep(900);
                growth.classList.remove('is-on'); growth.classList.add('is-gone');
                await sleep(800);
            }
        })();
    }

    /* ---- between steps 4 and 5: a grower asks Anee about a crop in the
       real chat. A photo, the question typed, sent; Anee studies the photo,
       checks the related data (each note lights up), then answers. ---- */
    function chatFilm(root) {
        const band = root.querySelector('#hw-ask');
        if (!band) return;
        const { sc, notes, note, until, tapAt } = bandKit(band);
        const q = (sel) => band.querySelector(sel);
        const ask = q('[data-c="ask"]'), wait = q('[data-c="wait"]'), answer = q('[data-c="answer"]');
        const comp = q('.hwc-comp'), input = q('.hwc-row .in'), cam = q('.hwc-row .cam'), go = q('.hwc-row .go');
        const list = q('.hwc-list'), body = q('.hwc-body'), rows = [...wait.querySelectorAll('.hwc-steps li')];
        const data = JSON.parse(q('[data-hw-chat]').textContent || '{}');
        const show = (m) => { m.classList.add('is-shown'); void m.offsetWidth; m.classList.add('is-in'); };
        const hide = (m) => m.classList.remove('is-in', 'is-shown');
        const roll = (y) => { const max = Math.max(0, list.offsetHeight - body.clientHeight); list.style.transform = 'translateY(' + (-Math.min(max, Math.max(0, y))) + 'px)'; };
        const toEnd = () => roll(Infinity);
        const toTop = (m) => roll((m.getBoundingClientRect().top - list.getBoundingClientRect().top) / sc() - 14);
        if (still()) {
            show(ask); show(answer); toEnd(); notes.forEach((n) => n.classList.add('is-read'));
            return;
        }
        const out = input.querySelector('.v');
        const reset = () => {
            [ask, wait, answer].forEach(hide);
            comp.classList.remove('has-shot'); input.classList.remove('has', 'is-focus'); out.textContent = '';
            list.style.transform = ''; rows.forEach((r) => r.classList.remove('on', 'done')); ask.classList.remove('is-scanning');
            notes.forEach((n) => { n.classList.remove('is-hot', 'is-read'); (n._arc || []).forEach((x) => x.classList.remove('is-on')); });
        };
        (async () => {
            await sleep(600);
            for (;;) {
                reset();
                await sleep(900);
                await until(); tapAt(cam); await sleep(380); comp.classList.add('has-shot'); await sleep(800);
                await until(); tapAt(input); input.classList.add('is-focus', 'has'); await sleep(250);
                for (const ch of (data.question || '')) { await until(); out.textContent += ch; await sleep(38); }
                await sleep(450);
                input.classList.remove('is-focus'); tapAt(go); go.classList.add('is-press'); await sleep(160); go.classList.remove('is-press');
                show(ask); comp.classList.remove('has-shot'); out.textContent = ''; input.classList.remove('has');
                toEnd(); await sleep(800);
                show(wait); toEnd();
                // Deeply analyzing the photo (a light sweeps it), checking the
                // related data, providing the answer: each ticked in turn.
                for (let k = 0; k < rows.length; k++) {
                    await until();
                    rows.forEach((r, i) => { r.classList.toggle('on', i === k); r.classList.toggle('done', i < k); });
                    ask.classList.toggle('is-scanning', k === 0);
                    note(k);
                    await sleep(k === 0 ? 2000 : 1500);
                }
                rows.forEach((r) => { r.classList.remove('on'); r.classList.add('done'); });
                ask.classList.remove('is-scanning');
                note(99);
                await sleep(500);
                hide(wait); show(answer); toTop(answer); await sleep(2800);
                await until(); toEnd(); await sleep(3400);
                [ask, answer].forEach((m) => m.classList.remove('is-in'));
                await sleep(600);
            }
        })();
    }

    /* ---- the notes around the phone: routes from the phone on a wide screen, one at a time on a phone ---- */
    function pings(root) {
        const show = root.querySelector('.hw-show'), svg = root.querySelector('.hw-show-svg'), ph = root.querySelector('.hw-phone');
        const list = [...root.querySelectorAll('.hw-ping')];
        if (!show || !list.length) return;
        const draw = () => {
            svg.textContent = '';
            if (!wide()) return;
            const s = show.getBoundingClientRect(), p = ph.getBoundingClientRect();
            svg.setAttribute('viewBox', `0 0 ${s.width} ${s.height}`);
            list.forEach((g, i) => {
                const r = g.getBoundingClientRect();
                const left = r.left + r.width / 2 < p.left + p.width / 2;
                const sx = (left ? p.left : p.right) - s.left, sy = p.top - s.top + p.height * (0.28 + (i % 2) * 0.36);
                const ex = (left ? r.right : r.left) - s.left, ey = r.top - s.top + r.height / 2;
                const dx = ex - sx, d = `M ${sx} ${sy} C ${sx + dx * 0.5} ${sy}, ${sx + dx * 0.5} ${ey}, ${ex} ${ey}`;
                const base = make('path', { d, class: 'hw-arc', pathLength: 1 }), flow = make('path', { d, class: 'hw-flow', pathLength: 1 }), dot = make('circle', { cx: ex, cy: ey, r: 3.5, class: 'hw-dest' });
                [base, flow, dot].forEach((n) => n.style.setProperty('--i', i + 4));
                svg.append(base, flow, dot);
                g._arc = [base, flow, dot];
                if (g.classList.contains('is-hot')) g._arc.forEach((n) => n.classList.add('is-on'));
            });
            // The hero's routes play as soon as they are drawn.
            show.classList.add('is-in');
        };
        new ResizeObserver(() => requestAnimationFrame(draw)).observe(show);
        // The phone lights the note of the card it has just shown (-1: none):
        // on a desk the note glows and its route turns gold; on a phone it is
        // the one note under the phone.
        root._hwPing = (k) => list.forEach((g, i) => {
            const on = i === k;
            g.classList.toggle('is-hot', on);
            g.classList.toggle('is-on', on);
            (g._arc || []).forEach((n) => n.classList.toggle('is-on', on));
        });
    }

    /* ---- a step's field: the dots, the routes from Anee to each tool ---- */
    /* ---- a deck (the site's steps): in once reached, then a light passes from card to card while on screen ---- */
    function deck(st) {
        const items = [...st.querySelectorAll('.hw-item')];
        let k = -1, timer = 0, first = true;
        const clear = () => items.forEach((it) => it.classList.remove('is-spot'));
        // Only the cards on show take the light (a folded step hides some).
        const tick = () => { clear(); const live = items.filter((it) => it.offsetParent !== null); if (!live.length) return; k = (k + 1) % live.length; live[k].classList.add('is-spot'); };
        const run = (on) => {
            clearInterval(timer); timer = 0;
            if (on && !still() && items.length) timer = setInterval(tick, 1600); else clear();
        };
        st._hwDraw = () => {};
        new IntersectionObserver((es) => es.forEach((e) => {
            st.classList.toggle('is-live', e.isIntersecting);
            if (e.isIntersecting && first) {
                first = false;
                st.getBoundingClientRect();
                requestAnimationFrame(() => st.classList.add('is-in'));
            }
            run(e.isIntersecting);
        }), { threshold: 0.12 }).observe(st);
    }

    /* A folded step: "See all" opens the rest of its tools, and closes them again. */
    document.querySelectorAll('[data-deck-more]').forEach((b) => b.addEventListener('click', () => {
        const deckEl = b.closest('.hw-stage')?.querySelector('.hw-deck');
        if (!deckEl) return;
        const open = !deckEl.classList.contains('is-all');
        deckEl.classList.toggle('is-all', open);
        b.setAttribute('aria-expanded', String(open));
        b.textContent = open ? b.dataset.few : b.dataset.all;
        if (!open) b.closest('.hw-stage').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }));

    function field(st) {
        if (st.classList.contains('is-deck')) { deck(st); return; }
        const svg = st.querySelector('.hw-svg'), hub = st.querySelector('.hw-hub');
        const gDots = make('g'), gArcs = make('g');
        svg.append(gDots, gArcs);
        const fieldEl = st.querySelector('.hw-field'), items = [...st.querySelectorAll('.hw-item')];
        // On a desk the tools burst out of Anee like a firework: spaced evenly
        // all the way round her, long streaks and short ones taking turns so
        // no side is heavier than another, nudged apart only if two would
        // touch, and kept inside the field. The same step lands the same way
        // every time (the little jitter is seeded by its name).
        let laid = '';
        const scatter = () => {
            const on = wide();
            const key = on + ':' + fieldEl.clientWidth;
            if (key === laid) return;
            laid = key;
            fieldEl.classList.toggle('is-scatter', on);
            if (!on) { items.forEach((it) => { it.style.left = it.style.top = ''; it.classList.remove('up', 'end'); }); return; }
            const W = fieldEl.clientWidth, H = fieldEl.clientHeight, n = items.length;
            if (!W || !H || !n) return;
            const cx = W / 2, cy = H / 2, hr = hub.offsetWidth / 2 + 28, pad = 18;
            const rim = hub.offsetWidth / 2 + 6;   // where every line leaves Anee (as draw() has it)
            const box = items.map((it) => ({ w: it.offsetWidth, h: it.querySelector('.hw-chip').offsetHeight }));
            let seed = [...(st.dataset.stage || 'x')].reduce((a, c) => (a * 31 + c.charCodeAt(0)) % 233280, 7);
            const rnd = () => { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; };
            // Every line in a step is the same length (the owner's call,
            // 2026-10-05: long streaks beside stubs looked lopsided). Each
            // tool's direction is spaced evenly round Anee, read on the
            // field's own oval so a wide field spreads them sideways; the
            // length is the longest the tightest tool has room for, and no
            // longer than LINE, so a step of four does not fling its tools
            // to the corners while the next step keeps them close.
            const reach = (b, ux, uy) => Math.min(Math.abs(ux) > 1e-3 ? b.w / 2 / Math.abs(ux) : Infinity, Math.abs(uy) > 1e-3 ? b.h / 2 / Math.abs(uy) : Infinity);
            const room = (b, ux, uy) => Math.min(Math.abs(ux) > 1e-3 ? (cx - b.w / 2) / Math.abs(ux) : Infinity, Math.abs(uy) > 1e-3 ? (cy - b.h / 2) / Math.abs(uy) : Infinity) - rim - reach(b, ux, uy);
            const dir = box.map((b, i) => {
                const a = -Math.PI / 2 + (i + .5) * (2 * Math.PI / n) + (rnd() - .5) * .08;
                const x = Math.cos(a) * W, y = Math.sin(a) * H, l = Math.hypot(x, y) || 1;
                return [x / l, y / l];
            });
            const LINE = 220;
            const len = Math.max(60, Math.min(LINE, ...box.map((b, i) => room(b, dir[i][0], dir[i][1]))));
            const inField = (q, b) => ({ x: Math.min(W - b.w / 2, Math.max(b.w / 2, q.x)), y: Math.min(H - b.h / 2, Math.max(b.h / 2, q.y)) });
            const at = (b, ux, uy) => { const d = rim + len + reach(b, ux, uy); return inField({ x: cx + ux * d, y: cy + uy * d }, b); };
            const p = box.map((b, i) => at(b, dir[i][0], dir[i][1]));
            for (let round = 0; round < 160; round++) {
                let moved = false;
                for (let i = 0; i < n; i++) {
                    for (let j = i + 1; j < n; j++) {
                        const ox = (box[i].w + box[j].w) / 2 + pad - Math.abs(p[i].x - p[j].x);
                        const oy = (box[i].h + box[j].h) / 2 + pad - Math.abs(p[i].y - p[j].y);
                        if (ox > 0 && oy > 0) {
                            moved = true;
                            if (oy < ox) { const d = (p[i].y < p[j].y ? -1 : 1) * oy / 2; p[i].y += d; p[j].y -= d; }
                            else { const d = (p[i].x < p[j].x ? -1 : 1) * ox / 2; p[i].x += d; p[j].x -= d; }
                        }
                    }
                }
                for (let i = 0; i < n; i++) {
                    const ox = box[i].w / 2 + hr - Math.abs(p[i].x - cx), oy = box[i].h / 2 + hr - Math.abs(p[i].y - cy);
                    if (ox > 0 && oy > 0) {
                        moved = true;
                        if (oy < ox) p[i].y += (p[i].y < cy ? -1 : 1) * oy; else p[i].x += (p[i].x < cx ? -1 : 1) * ox;
                    }
                    p[i].x = Math.min(W - box[i].w / 2, Math.max(box[i].w / 2, p[i].x));
                    p[i].y = Math.min(H - box[i].h / 2, Math.max(box[i].h / 2, p[i].y));
                }
                if (!moved) break;
                // Two tools pushed apart slide round Anee rather than out or
                // in: each goes back to the step's one length along its new
                // line. The last rounds let a push stand, so a crowded step
                // still ends with nothing touching.
                if (round < 110) p.forEach((q, i) => {
                    const vx = q.x - cx, vy = q.y - cy, l = Math.hypot(vx, vy) || 1;
                    p[i] = at(box[i], vx / l, vy / l);
                });
            }
            // A tool the owner placed by hand moves off its burst spot by its
            // own nudge (rem, right and down), still kept inside the field.
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
            items.forEach((it, i) => {
                if (!it.dataset.nudge) return;
                const [nx, ny] = it.dataset.nudge.split(',').map(Number);
                p[i].x = Math.min(W - box[i].w / 2, Math.max(box[i].w / 2, p[i].x + nx * rem));
                p[i].y = Math.min(H - box[i].h / 2, Math.max(box[i].h / 2, p[i].y + ny * rem));
            });
            items.forEach((it, i) => {
                it.style.left = (p[i].x - box[i].w / 2) + 'px';
                it.style.top = (p[i].y - box[i].h / 2) + 'px';
                it.style.setProperty('--fx', (cx - p[i].x) + 'px');
                it.style.setProperty('--fy', (cy - p[i].y) + 'px');
                it.classList.toggle('up', p[i].y > H * .55);
                it.classList.toggle('end', p[i].x > W * .6);
            });
        };
        // Where an element sits in the step, from layout boxes (no transform counts).
        const off = (el) => { let x = 0, y = 0, e = el; while (e && e !== st) { x += e.offsetLeft; y += e.offsetTop; e = e.offsetParent; } return [x, y]; };
        const hubC = () => { const [x, y] = off(hub); return [x + hub.offsetWidth / 2, y + hub.offsetHeight / 2]; };
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => { laid = ''; requestAnimationFrame(() => draw()); });
        const routes = items.map((it, i) => {
            const base = make('path', { class: 'hw-arc', pathLength: 1 }), flow = make('path', { class: 'hw-flow', pathLength: 1 }), dest = make('circle', { class: 'hw-dest', r: 3.5 });
            const spark = make('circle', { class: 'hw-spark', r: 9 });
            [base, flow, dest, spark].forEach((n) => n.style.setProperty('--i', i));
            // Each tool's line, its end dot and its spark turn together
            // about Anee (the whirlpool entrance), so they ride in one group.
            const swirl = make('g', { class: 'hw-swirl' });
            swirl.style.setProperty('--i', i);
            swirl.append(base, flow, dest, spark);
            gArcs.append(swirl);
            it._hw = { base, flow, dest };
            return { it, chip: it.querySelector('.hw-chip'), base, flow, dest, spark, swirl };
        });
        let dotsW = 0;
        const draw = () => {
            const W = st.offsetWidth, H = st.offsetHeight;
            if (!W) return;
            scatter();
            svg.setAttribute('width', W); svg.setAttribute('height', H); svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
            const [hx, hy] = hubC();
            routes.forEach((r) => {
                r.swirl.style.transformOrigin = `${hx}px ${hy}px`;
                // Layout boxes (offset*), not screen boxes: the entrance and
                // the float move a chip, never where its route ends.
                const [bl, bt] = off(r.it), bw = r.it.offsetWidth, ch = r.chip.offsetHeight;
                const mx = bl + bw / 2, my = bt + ch / 2;
                let ax, ay, d;
                if (wide()) {
                    // A firework streak: from the edge of Anee's circle straight
                    // out to where the line toward her meets the chip's edge,
                    // with the slightest swirl.
                    const vx = hx - mx, vy = hy - my;
                    const t = Math.min(Math.abs(vx) > .01 ? (bw / 2) / Math.abs(vx) : Infinity, Math.abs(vy) > .01 ? (ch / 2) / Math.abs(vy) : Infinity, 1);
                    ax = mx + vx * t; ay = my + vy * t;
                    const len = Math.hypot(ax - hx, ay - hy) || 1, ux = (ax - hx) / len, uy = (ay - hy) / len;
                    const rim = hub.offsetWidth / 2 + 6, sx = hx + ux * rim, sy = hy + uy * rim, bow = (len - rim) * .07;
                    d = `M ${sx} ${sy} Q ${(sx + ax) / 2 - uy * bow} ${(sy + ay) / 2 + ux * bow} ${ax} ${ay}`;
                } else {
                    ax = mx >= hx ? bl : bl + bw; ay = my;
                    const dx = ax - hx, dy = ay - hy;
                    d = Math.abs(dx) > 80
                        ? `M ${hx} ${hy} C ${hx + dx * 0.5} ${hy}, ${hx + dx * 0.5} ${ay}, ${ax} ${ay}`
                        : `M ${hx} ${hy} C ${hx} ${hy + dy * 0.8}, ${hx + dx * 0.15} ${ay}, ${ax} ${ay}`;
                }
                r.base.setAttribute('d', d); r.flow.setAttribute('d', d);
                r.dest.setAttribute('cx', ax); r.dest.setAttribute('cy', ay);
                r.spark.setAttribute('cx', ax); r.spark.setAttribute('cy', ay);
            });
            if (st.classList.contains('is-in') && Math.abs(W - dotsW) > 2) { dotsW = W; dots(st, gDots, hx, hy, W, H); }
        };
        st._hwDraw = draw;
        new ResizeObserver(() => requestAnimationFrame(draw)).observe(st);
        let first = true;
        new IntersectionObserver((es) => {
            es.forEach((e) => {
                st.classList.toggle('is-live', e.isIntersecting);
                if (e.isIntersecting && first) {
                    first = false;
                    draw();
                    dotsW = st.offsetWidth;
                    dots(st, gDots, ...hubC(), st.offsetWidth, st.offsetHeight);
                    st.getBoundingClientRect();
                    requestAnimationFrame(() => st.classList.add('is-in'));
                    // Once everything has landed, the routes are measured again from where it all rests.
                    setTimeout(draw, 1500);
                }
            });
        }, { threshold: 0.12 }).observe(st);
    }

    /* Each step's field of dots tells its part of the season: lots marked
       out, rows sown left to right, sprouts growing out from Anee, a pest
       that comes and goes, rows ripening from the bottom, bars rising. */
    function dots(st, g, hx, hy, W, H) {
        g.textContent = '';
        const pat = st.dataset.pattern, small = W < 700;
        const S = small ? 22 : 28, R = small ? Math.max(W * 1.1, 360) : Math.max(W * 0.5, 470);
        const cols = Math.floor(W / S), rows = Math.floor(H / S);
        const ox = (W - (cols - 1) * S) / 2, oy = S / 2;
        const lots = small ? [[0.3, 0.02, 0.75, 0.1], [0.55, 0.13, 0.98, 0.2]] : [[0.05, 0.24, 0.22, 0.44], [0.76, 0.18, 0.95, 0.36], [0.68, 0.64, 0.92, 0.84]];
        const pest = small ? { x: W * 0.8, y: Math.min(H * 0.12, 160) } : { x: W * 0.83, y: H * 0.4 };
        const frag = document.createDocumentFragment();
        for (let r = 0; r < rows; r++) {
            for (let c = 0; c < cols; c++) {
                const x = ox + c * S, y = oy + r * S;
                const dist = Math.hypot((x - hx) / (small ? 1 : 1.35), y - hy);
                const f = 1 - dist / R;
                if (f <= 0.04) continue;
                let o = 0.05 + 0.32 * f * f, d = r * 0.02, cls = '', pd = '';
                if (pat === 'plan') {
                    if (lots.some(([a, b, e, z]) => x >= a * W && x <= e * W && y >= b * H && y <= z * H)) { cls = 'k'; o = Math.min(0.95, o + 0.5); d = 0.8 + (c % 6) * 0.04; }
                } else if (pat === 'build') {
                    if (r % 2) continue;
                    const course = r / 2, shift = course % 2 ? 2 : 0;
                    if ((c + shift) % 4 === 3) continue;
                    cls = 'k'; o = Math.min(0.9, o * 1.6); d = (1 - y / H) * 1.3 + Math.floor((c + shift) / 4) * 0.03;
                } else if (pat === 'plant') {
                    if (r % 2) continue; cls = 'k'; o = Math.min(0.9, o * 1.7); d = (x / W) * 1 + r * 0.012;
                } else if (pat === 'grow') {
                    if (r % 2) continue; cls = 'g'; o = Math.min(0.95, o * 1.8); d = (dist / R) * 1.2;
                } else if (pat === 'protect') {
                    d = (dist / R) * 0.8;
                    if (Math.hypot(x - pest.x, y - pest.y) < S * 1.7) { cls = 'p'; o = 0.95; pd = (-(c * 0.37 + r * 0.53) % 3).toFixed(2) + 's'; }
                } else if (pat === 'harvest') {
                    if (r % 2) continue; cls = 'h'; o = Math.min(0.95, o * 1.9); d = (1 - y / H) * 1.2 + (c % 3) * 0.05;
                } else if (pat === 'reports') {
                    const bh = H * (0.16 + 0.55 * (0.5 + 0.5 * Math.sin(c * 0.9)) * (0.45 + 0.55 * c / Math.max(1, cols)));
                    if (y > H - bh) { cls = y - S <= H - bh ? 't' : 'k'; o = Math.min(0.95, o + 0.45); d = c * 0.035 + ((H - y) / H) * 0.9; }
                } else if (pat === 'auto') {
                    // Rings round Anee, lit by a hand that sweeps once round them: she keeps the whole season in view.
                    const ring = dist / S;
                    if (Math.abs(ring - Math.round(ring / 2.5) * 2.5) > 0.55) continue;
                    cls = 'g'; o = Math.min(0.9, o * 1.8); d = ((Math.atan2(y - hy, x - hx) + Math.PI) / (2 * Math.PI)) * 1.4;
                }
                const n = make('circle', { cx: x.toFixed(1), cy: y.toFixed(1), r: small ? 2 : 2.4, class: 'hw-dot ' + cls });
                n.style.cssText = `--o:${o.toFixed(3)};--d:${d.toFixed(2)}s` + (pd ? `;--pd:${pd}` : '');
                frag.appendChild(n);
            }
        }
        g.appendChild(frag);
    }

    /* ---- the rail: it fills to the middle of the screen, and lights each Anee it reaches ---- */
    function rail(root, scroller, stages) {
        const steps = root.querySelector('.hw-steps'), railEl = root.querySelector('.hw-rail');
        const fill = root.querySelector('.hw-rail-fill'), tip = root.querySelector('.hw-rail-tip'), loop = root.querySelector('.hw-loop');
        // The line drops from the top's picture (the season wheel since 2026-10-28; the phone before it) into the rail.
        const drop = root.querySelector('.hw-drop svg'), ph = root.querySelector('[data-hw-source]') || root.querySelector('.hw-phone'), show = root.querySelector('.hw-show') || ph;
        let len = 0, hubs = [];
        const update = () => {
            const top = railEl.getBoundingClientRect().top;
            // The tip runs at 70% of the screen, so Anee lights up while her step is still in full view.
            const p = Math.max(0, Math.min(len, window.innerHeight * 0.7 - top));
            fill.style.transform = `scaleY(${len ? p / len : 0})`;
            tip.style.transform = `translateY(${p}px)`;
            stages.forEach((st, i) => st.classList.toggle('is-lit', p >= hubs[i] - 4));
        };
        const measure = () => {
            const rr = railEl.getBoundingClientRect(), lr = loop.getBoundingClientRect();
            len = Math.max(0, lr.top + lr.height / 2 - rr.top);
            railEl.style.height = len + 'px';
            hubs = stages.map((st) => { const h = st.querySelector('.hw-hub').getBoundingClientRect(); return h.top + h.height / 2 - rr.top; });
            // From the phone straight down into the rail (under the notes on a phone).
            const d0 = drop.getBoundingClientRect(), p = ph.getBoundingClientRect();
            const from = wide() ? p.bottom : show.getBoundingClientRect().bottom;
            const sx = p.left + p.width / 2 - d0.left, ex = rr.left + rr.width / 2 - d0.left, H = d0.height;
            const d = `M ${sx} ${-(d0.top - from)} C ${sx} ${H * 0.55}, ${ex} ${H * 0.35}, ${ex} ${H}`;
            drop.innerHTML = `<path class="hw-line" pathLength="1" d="${d}"/><path class="hw-line-flow" pathLength="1" d="${d}"/>`;
            update();
        };
        let raf = 0;
        scroller.addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(() => { raf = 0; update(); }); }, { passive: true });
        window.addEventListener('resize', () => requestAnimationFrame(measure));
        new ResizeObserver(() => requestAnimationFrame(measure)).observe(steps);
        measure();
    }

    function mount(root, opts = {}) {
        if (!root || root._hwMounted) return;
        root._hwMounted = true;
        const scroller = opts.scroller || window;
        const stages = [...root.querySelectorAll('.hw-steps .hw-stage')];
        root.classList.add('is-ready');
        pings(root);
        phone(root);
        boardFilm(root);
        chatFilm(root);
        stages.forEach(field);
        rail(root, scroller, stages);
        if (still()) stages.forEach((st) => st.classList.add('is-in'));
        // Season after season's three cards rise in once they are seen.
        const end = root.querySelector('.hw-end');
        if (end && (still() || !('IntersectionObserver' in window))) end.classList.add('is-in');
        else if (end) new IntersectionObserver((list, o) => list.forEach((en) => { if (en.isIntersecting) { end.classList.add('is-in'); o.disconnect(); } }), { threshold: 0.15 }).observe(end);

        root.addEventListener('click', (e) => {
            const go = e.target.closest('[data-hw-go]');
            if (go) {
                const to = root.querySelector('#hw-step-' + go.dataset.hwGo);
                if (to) to.scrollIntoView({ behavior: still() ? 'auto' : 'smooth', block: 'start' });
                return;
            }
            if (e.target.closest('[data-film-close]')) { closeFilm(); return; }
            const chip = e.target.closest('.hw-chip');
            if (chip) openFilm(chip.closest('.hw-item'));
        });
    }
    /* The film modal: the tool's recording on a phone, and its own card
       (its words, what you get, its link). Opening another tool from inside
       swaps both; closing stops the video and drops its source, so a film
       is only fetched while it is being watched. */
    let filmFrom = null;
    function openFilm(item) {
        const root = item.closest('[data-hw]'), film = root.querySelector('.hw-film');
        if (!film) return;
        const chip = item.querySelector('.hw-chip'), ico = chip.querySelector('.hw-ico');
        const head = film.querySelector('.hw-film-head'), hIco = head.querySelector('.hw-ico');
        hIco.innerHTML = ico.innerHTML;
        hIco.className = ico.className;
        const name = chip.querySelector('.hw-txt b').textContent;
        head.querySelector('b').textContent = name;
        head.querySelector('small').textContent = chip.querySelector('.hw-txt small').textContent;
        head.querySelector('em').hidden = !chip.querySelector('.hw-by');
        film.querySelector('.hw-film-step').innerHTML = item.closest('.hw-stage').querySelector('.hw-step').innerHTML;
        film.querySelector('.hw-film-body').innerHTML = item.querySelector('.hw-more-in').innerHTML;
        film.setAttribute('aria-label', name);
        const scr = film.querySelector('.hw-film-scr'), v = film.querySelector('video');
        v.pause();
        film.classList.toggle('no-video', !item.dataset.video);
        if (item.dataset.video) {
            scr.classList.add('is-loading');
            v.poster = item.dataset.poster || '';
            v.src = item.dataset.video;
            v.onplaying = () => scr.classList.remove('is-loading');
            const p = v.play();
            if (p) p.catch(() => scr.classList.remove('is-loading'));
        } else {
            v.removeAttribute('src');
            v.removeAttribute('poster');
            v.load();
        }
        if (filmFrom && filmFrom !== item) toggle(filmFrom, false);
        filmFrom = item;
        toggle(item, true);
        if (film.hidden) {
            film.hidden = false;
            document.documentElement.classList.add('hw-lock');
            requestAnimationFrame(() => requestAnimationFrame(() => film.classList.add('is-on')));
            setTimeout(() => film.querySelector('.hw-film-x').focus({ preventScroll: true }), 60);
        } else {
            film.classList.remove('is-swap'); void film.offsetWidth; film.classList.add('is-swap');
            film.querySelector('.hw-film-card').scrollTop = 0;
        }
    }
    function closeFilm() {
        const item = filmFrom, film = item && item.closest('[data-hw]').querySelector('.hw-film');
        if (!film || film.hidden) return;
        filmFrom = null;
        toggle(item, false);
        film.classList.remove('is-on', 'is-swap');
        document.documentElement.classList.remove('hw-lock');
        const v = film.querySelector('video');
        v.pause();
        setTimeout(() => {
            film.hidden = true;
            v.removeAttribute('src');
            v.load();
            item.querySelector('.hw-chip').focus({ preventScroll: true });
        }, still() ? 0 : 360);
    }
    // Escape closes the film first (caught before the dashboard's modal hears
    // it). One tool at a time: no previous and next (the owner's call, 2026-10-07).
    window.addEventListener('keydown', (e) => {
        if (!filmFrom) return;
        if (e.key === 'Escape') { e.stopPropagation(); closeFilm(); }
    }, true);

    function toggle(item, on) {
        item.classList.toggle('is-open', on);
        if (item._hw) ['base', 'flow', 'dest'].forEach((k) => item._hw[k].classList.toggle('is-on', on));
    }

    window.HowItWorks = { mount };
    // The page mounts itself; the dashboard's modal mounts its copy when it first opens.
    const boot = () => document.querySelectorAll('[data-hw][data-hw-mode="site"]').forEach((r) => mount(r));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
</script>
@endpush
@endonce
