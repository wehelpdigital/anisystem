@extends('layouts.app')

@section('title', 'Cropping Schedules')
@section('page-title', 'Cropping Schedules')
@section('page-subtitle', 'Plan and manage your seasons')
@section('help-key', 'schedules')

@push('head')
    <style>
        /* Deleting a season asks for the word, so the dialog is a page of its
           own rather than a toast you can dismiss by leaning on the screen. */
        .del-modal { position: fixed; inset: 0; z-index: 200; display: flex; align-items: center;
            justify-content: center; padding: 1rem; background: rgb(15 23 42 / .55);
            animation: delIn .18s ease both; }
        .del-card { width: 100%; max-width: 26rem; background: var(--color-white); border-radius: 1rem;
            padding: 1.1rem 1.15rem 1.15rem; box-shadow: 0 24px 60px -24px rgb(0 0 0 / .5);
            animation: delUp .28s cubic-bezier(.22,1,.36,1) both; }
        .del-title { font-family: var(--font-heading); font-size: 1.05rem; font-weight: 800;
            color: var(--color-gray-900); margin-bottom: .4rem; }
        .del-text { font-size: .85rem; line-height: 1.55; color: var(--color-gray-600); margin-bottom: .9rem; }
        .del-label { display: block; font-size: .78rem; font-weight: 700; color: var(--color-gray-700);
            margin-bottom: .35rem; }
        .del-actions { display: flex; gap: .5rem; justify-content: flex-end; margin-top: 1rem; }
        .del-actions .btn-danger { background: #dc2626; color: #fff; }
        .del-actions .btn-danger:hover { background: #b91c1c; }
        .del-actions .btn-danger:disabled { opacity: .45; cursor: not-allowed; background: #dc2626; }
        @keyframes delIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes delUp { from { transform: translateY(10px); opacity: 0; } to { transform: none; opacity: 1; } }
        html.dark .del-card { background: #141a10; }
        html.dark .del-title { color: #e6eddd; }
        html.dark .del-text { color: #bcc9b0; }
        html.dark .del-label { color: #d7e3cb; }
        @media (prefers-reduced-motion: reduce) { .del-modal, .del-card { animation: none; } }

        /* ---- the greeting card: a hello with the day's answer in it. The
           badge wears the hour, the line under the name says what today
           actually holds, and the numbers stand as small labelled tiles —
           calm neutrals, so the season covers below stay the picture. ---- */
        .sch-hero { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
            gap: .85rem 1.25rem; padding: 1.05rem 1.25rem; margin-bottom: 1rem; border-radius: 1.1rem;
            background: var(--color-white); border: 1px solid var(--color-gray-200); position: relative; overflow: hidden; }
        /* The hairline of field-green along the top is gone. It was one
           restrained accent on a card that had nothing else going on; the
           card is weather now, and a bright green rule across the top of a
           rainy sky is a second thing shouting over the first. */
        .sch-hero-left { display: flex; align-items: center; gap: .85rem; min-width: 0; }

        /* A drawn mark, not an emoji: platform emoji arrive as square little
           pictures and sat in the round badge like a photo in a porthole.
           The stroke icons match every other icon in the app. */
        .sch-hero-emoji { width: 3rem; height: 3rem; border-radius: 999px; flex-shrink: 0;
            display: inline-flex; align-items: center; justify-content: center;
            /* The badge floats — the same slow bob the dashboard's sun rides. */
            animation: heroBob 3.8s ease-in-out infinite alternate; }
        @keyframes heroBob { from { transform: translateY(2px); } to { transform: translateY(-3px); } }
        @media (prefers-reduced-motion: reduce) { .sch-hero-emoji { animation: none; } }
        .sch-hero-emoji svg { width: 1.55rem; height: 1.55rem; }
        /* THE MARK: weather behind, calendar in front.

           The bubble is bigger than the plain one it replaces because it now
           holds two drawings, and it clips — a raincloud drawn to the edge of
           a circle should stop at the circle. */
        /* THE MARK: a calendar, centred, and nothing else in the bubble. */
        /* Nine-tenths again, and bigger. It is the only picture on a card
           that is otherwise words and numbers, and at three and a half rem
           it read as an afterthought beside them. */
        .sch-hero-mark { width: 4.5rem; height: 4.5rem; overflow: hidden;
            background: rgb(255 255 255 / .9); }
        html.dark .sch-hero-mark { background: rgb(21 27 18 / .9); }
        .sch-hero-mark svg { width: 2.7rem; height: 2.7rem; }

        /* THE SKY: the whole card, filled by the atmosphere layer.
           No sizing or arrangement here — the atmosphere knows how to fill a
           box, and the only thing this side decides is how loud it is. */
        /* It arrives, rather than appearing.
           The weather is painted when the forecast answers, a second or two
           after the page — and a picture that pops into existence at frame
           zero of its own animations reads as a still image that then starts
           moving. It fades up instead, and everything inside it starts
           mid-cycle, so the first thing anybody sees is already weather. */
        /* Held at nothing for its first second, then faded up.
           Running the whole time — opacity does not pause an animation — so by
           the time it can be seen the drift, the squall and a dozen clouds are
           all under way rather than sitting on frame zero of them.
           What is on screen during that second is the card's own ground, which
           is the one thing guaranteed to match the card's own ground. A panel
           painted to look like it would have to ride the eighteen-second
           gradient this card sweeps and stay in step with it forever, and the
           drift would show as a patch. */
        .sch-hero-sky { position: absolute; inset: 0; z-index: 0;
            pointer-events: none; opacity: 0;
            transition: opacity 1.1s cubic-bezier(.22, 1, .36, 1); }
        .sch-hero-sky.is-on { opacity: .88; }
        html.dark .sch-hero-sky.is-on { opacity: .92; }
        /* Nothing is moving to wait for, so nothing waits. */
        @media (prefers-reduced-motion: reduce) {
            .sch-hero-sky { transition: none; }
        }
        /* Content over weather. Without this the stat tiles are opaque boxes
           sitting ON the sky rather than in front of it, and the sky stops
           halfway across the card. */
        .sch-hero-left, .sch-hero-stats { position: relative; z-index: 1; }

        /* The shelf's own badge: field green, like the page it heads. */
        .sch-hero-emoji.is-plan { background: linear-gradient(135deg, #eef6e4, #d5e8bd); color: #4a7c2a; }
        html.dark .sch-hero-emoji.is-plan { background: rgb(255 255 255 / .07); color: #a8cc7e; }
        .tod-morning { background: linear-gradient(135deg, #fff7e0, #fbe6ae); color: #d97706; }
        .tod-afternoon { background: linear-gradient(135deg, #e8f4fd, #cde7fa); color: #0284c7; }
        .tod-evening { background: linear-gradient(135deg, #e9e7fb, #d5d2f2); color: #6d28d9; }
        html.dark .tod-morning { color: #fbbf24; }
        html.dark .tod-afternoon { color: #7dd3fc; }
        html.dark .tod-evening { color: #c4b5fd; }
        .sch-hero-say { padding: .6rem .8rem; border-radius: .85rem;
            background: rgb(255 255 255 / .9);
            box-shadow: 0 1px 2px rgb(15 23 42 / .05); }
        html.dark .sch-hero-say { background: rgb(21 27 18 / .9);
            box-shadow: 0 1px 2px rgb(0 0 0 / .3); }
        .sch-hero-h { font-size: 1.15rem; font-weight: 800; color: var(--color-gray-900); line-height: 1.25; }
        .sch-hero-p { font-size: .82rem; color: var(--color-gray-500); margin-top: .15rem; }
        .sch-hero-p b { font-weight: 700; color: var(--color-gray-700); }
        .sch-hero-cta { display: inline-flex; align-items: center; gap: .3rem; margin-top: .4rem;
            font-size: .78rem; font-weight: 700; color: #3d6823; }
        .sch-hero-cta svg { width: .85rem; height: .85rem; transition: transform .28s cubic-bezier(.22,1,.36,1); }
        .sch-hero-cta:hover svg { transform: translateX(3px); }
        @media (prefers-reduced-motion: reduce) { .sch-hero-cta svg { transition: none; } }
        .sch-hero-stats { display: flex; gap: .45rem; flex-wrap: wrap; }
        /* The same nine-tenths the words stand on. Weather runs behind all
           four of these, and a plate that is sheer under the heading and
           solid under the counts is two different decisions showing on one
           card. */
        .sch-stat { display: flex; flex-direction: column; align-items: center; justify-content: center;
            min-width: 3.9rem; padding: .45rem .65rem; border-radius: .85rem;
            background: rgb(255 255 255 / .9); border: 1px solid var(--color-gray-200); }
        .sch-stat b { font-size: 1.05rem; font-weight: 800; color: var(--color-gray-900); line-height: 1.15; }
        .sch-stat i { font-style: normal; font-size: .6rem; font-weight: 700; letter-spacing: .06em;
            text-transform: uppercase; color: var(--color-gray-400); }
        /* Today's tile is the one that matters — it gets the accent. */
        .sch-stat.is-today { background: rgb(240 247 232 / .92); border-color: #cfe3b8; }
        .sch-stat.is-today b { color: #3d6823; }
        .sch-stat.is-today i { color: #6b9f3d; }
        html.dark .sch-hero { background-color: #151b12; border-color: #2b3a1c; }
        html.dark .sch-hero-h { color: #e8efe1; }
        html.dark .sch-hero-p { color: #a8bd93; }
        html.dark .sch-hero-p b { color: #cdd8c0; }
        html.dark .sch-hero-cta { color: #a5c97e; }
        html.dark .tod-morning, html.dark .tod-afternoon, html.dark .tod-evening { background: rgb(255 255 255 / .07); }
        html.dark .sch-stat { background: rgb(21 27 18 / .9); border-color: #2b3a1c; }
        html.dark .sch-stat b { color: #e8efe1; }
        html.dark .sch-stat.is-today { background: rgb(31 45 22 / .92); border-color: #3f5626; }
        html.dark .sch-stat.is-today b { color: #bfe19a; }
        @media (max-width: 640px) {
            /* The tiles take the second row, evenly, instead of ragging. */
            .sch-hero-stats { width: 100%; }
            .sch-hero-stats .sch-stat { flex: 1 1 0; min-width: 0; }
        }



        /* ---- the shelf's own controls: how it is arranged, and shutting
           all of it at once ---- */
        .sch-bar { display: flex; align-items: center; gap: .5rem; margin-bottom: .75rem; }
        /* In the Archives the search field stands bare (the main page's
           wrapper and its gap belong to the other branch), so the bar
           brings its own air — the same 1rem the shelf view gets. */
        .sch-bar.is-arch { margin-top: 1rem; }
        /* ---- The Archives banner --------------------------------------
           The way back wears the community Search button's shape — a green
           outline with its icon — because it is the one deliberate thing on
           this page and should look like the app's other deliberate things. */
        .sch-arch { margin-bottom: 1rem; }
        .sch-arch-back { display: inline-flex; align-items: center; gap: .4rem;
            padding: .5rem .95rem; border-radius: 999px; cursor: pointer;
            font-size: .82rem; font-weight: 700; text-decoration: none;
            color: #2f5a17; background: var(--color-white);
            border: 1.5px solid #4a7c2a;
            transition: background .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
        .sch-arch-back svg { width: .95rem; height: .95rem; }
        .sch-arch-back:hover { background: #f2f8ec; color: #24380f; }
        .sch-arch-say { display: flex; align-items: flex-start; gap: .85rem; margin-top: .9rem; }
        .sch-arch-ico { flex: none; width: 2.75rem; height: 2.75rem; border-radius: .9rem;
            display: inline-flex; align-items: center; justify-content: center;
            background: #eef2f7; color: #55617a; }
        .sch-arch-ico svg { width: 1.4rem; height: 1.4rem; }
        .sch-arch-h { font-size: 1.15rem; font-weight: 800; color: var(--color-gray-900); line-height: 1.25; }
        .sch-arch-p { font-size: .82rem; line-height: 1.55; color: var(--color-gray-500); margin-top: .15rem; }
        html.dark .sch-arch-back { background: #151b12; color: #a5c97e; border-color: #4a7c2a; }
        html.dark .sch-arch-ico { background: rgb(255 255 255 / .06); color: #a8bd93; }
        html.dark .sch-arch-h { color: #e8efe1; }
        @media (prefers-reduced-motion: reduce) { .sch-arch-back { transition: none; } }

        .sch-pill { display: inline-flex; align-items: center; gap: .35rem; flex: none;
            padding: .35rem .75rem; border-radius: 999px; cursor: pointer;
            font-size: .76rem; font-weight: 700; color: var(--color-gray-600);
            border: 1px solid var(--color-gray-200); background: var(--color-white);
            transition: border-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
        .sch-pill svg { width: .85rem; height: .85rem; }
        .sch-pill:hover { border-color: #a8cc7e; color: #3d6823; }
        /* Says which order is on when it is not the default, so a shelf that
           looks oddly arranged explains itself without opening anything. */
        .sch-pill.is-set { border-color: #4a7c2a; color: #2f5a17; background: #f4f9ee; }
        .sch-pill-now { padding-left: .4rem; margin-left: .1rem; border-left: 1px solid currentColor;
            opacity: .75; font-weight: 600; }
        .sch-foldall { margin-left: auto; }
        html.dark .sch-pill { background: #151b12; border-color: #2b3a1c; color: #9fb08e; }
        html.dark .sch-pill.is-set { background: #24301a; border-color: #6ba33c; color: #d8f0be; }

        /* ---- the arrange sheet ---- */
        .sch-modal { position: fixed; inset: 0; z-index: 120; display: flex;
            align-items: flex-end; justify-content: center; }
        @media (min-width: 640px) { .sch-modal { align-items: center; padding: 1.5rem; } }
        .sch-modal.hidden { display: none; }
        .sch-modal-back { position: absolute; inset: 0; background: rgb(10 14 20 / .55);
            opacity: 0; transition: opacity .28s cubic-bezier(.22,1,.36,1); }
        .sch-modal.is-open .sch-modal-back { opacity: 1; }
        .sch-modal-card { position: relative; width: 100%; max-width: 24rem;
            background: var(--color-white); border-radius: 1rem 1rem 0 0; overflow: hidden;
            box-shadow: var(--shadow-card-lg); transform: translateY(1.5rem); opacity: 0;
            transition: transform .28s cubic-bezier(.22,1,.36,1), opacity .28s cubic-bezier(.22,1,.36,1); }
        @media (min-width: 640px) { .sch-modal-card { border-radius: 1rem; } }
        .sch-modal.is-open .sch-modal-card { transform: none; opacity: 1; }
        .sch-modal-head { display: flex; align-items: center; justify-content: space-between;
            padding: .8rem 1rem; border-bottom: 1px solid var(--color-gray-100); }
        .sch-modal-body { padding: .5rem; display: grid; gap: .2rem;
            padding-bottom: calc(.5rem + env(safe-area-inset-bottom, 0px)); }
        .sch-opt { display: flex; align-items: center; gap: .6rem; padding: .6rem .7rem;
            border-radius: .7rem; text-decoration: none;
            transition: background .28s cubic-bezier(.22,1,.36,1); }
        .sch-opt:hover { background: var(--color-gray-50); }
        .sch-opt.is-on { background: #f4f9ee; }
        .sch-opt-txt { display: flex; flex-direction: column; gap: .1rem; min-width: 0; flex: 1 1 auto; }
        .sch-opt-txt b { font-size: .86rem; font-weight: 700; color: var(--color-gray-900); }
        .sch-opt-txt i { font-style: normal; font-size: .72rem; line-height: 1.4; color: var(--color-gray-500); }
        .sch-opt-tick { flex: none; width: 1.1rem; height: 1.1rem; color: #4a7c2a; opacity: 0;
            transition: opacity .28s cubic-bezier(.22,1,.36,1); }
        .sch-opt-tick svg { width: 100%; height: 100%; }
        .sch-opt.is-on .sch-opt-tick { opacity: 1; }
        /* The grid dims a touch while the next order is fetched — enough to
           say something is happening, not enough to flash. */
        #scheduleResults { transition: opacity .28s cubic-bezier(.22,1,.36,1); }
        #scheduleResults.is-swapping { opacity: .45; pointer-events: none; }
        @media (prefers-reduced-motion: reduce) { #scheduleResults { transition: none; } }

        .sch-modal-foot { display: flex; align-items: center; gap: .5rem; padding: .6rem .8rem;
            border-top: 1px solid var(--color-gray-100);
            padding-bottom: calc(.6rem + env(safe-area-inset-bottom, 0px)); }
        .sch-clear { padding: .35rem .7rem; border-radius: 999px; cursor: pointer;
            font-size: .76rem; font-weight: 700; color: var(--color-gray-500);
            transition: color .28s cubic-bezier(.22,1,.36,1), background .28s cubic-bezier(.22,1,.36,1); }
        .sch-clear:hover { color: #b91c1c; background: #fef2f2; }
        .sch-clear[disabled] { opacity: .4; pointer-events: none; }
        html.dark .sch-modal-foot { border-color: #2b3a1c; }
        html.dark .sch-modal-card { background: #151b12; }
        html.dark .sch-modal-head { border-color: #2b3a1c; }
        html.dark .sch-opt:hover { background: rgb(255 255 255 / .05); }
        html.dark .sch-opt.is-on { background: #24301a; }
        html.dark .sch-opt-txt b { color: #e8efe1; }
        @media (prefers-reduced-motion: reduce) {
            .sch-pill, .sch-modal-back, .sch-modal-card, .sch-opt, .sch-opt-tick { transition: none; }
        }

        /* ---- folding a card away -------------------------------------
           The cover stays: a folded season is still its name, its crops and
           its state, which is most of what you scan a shelf for. Only the
           working detail underneath goes. ---- */
        .se-cover[data-se-fold] { cursor: pointer; user-select: none; }
        /* After the status, not over it. Pinned to the corner it landed on
           top of the pill, which is the one thing on the cover that already
           had that corner. It is a flex item now, so the row makes room. */
        /* A bare arrow, like the home page's fold chevrons: the white disc
           it used to sit in read as a white blob on the cover's light wash,
           and the arrow inside it washed out with it. */
        .se-chev { position: relative; z-index: 1; flex: none; width: 1.5rem; height: 1.5rem;
            display: flex; align-items: center; justify-content: center;
            color: #4b5563;
            transition: transform .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
        .se-cover:hover .se-chev { color: #3d6823; }
        .se-chev svg { width: .9rem; height: .9rem; }
        html.dark .se-chev { color: #d5dfc9; }
        .se-card.is-folded .se-chev { transform: rotate(-90deg); }
        /* Height animates, so folding reads as the card closing rather than
           the card vanishing. */
        .se-body { display: block; }
        /* max-height carries the fold: a class flip alone cannot animate
           (none and 0 have no midpoint), so relayouts never re-animate the
           card — the shared concertina in app.js supplies the slide only
           when a fold actually flips. */
        .se-card .se-fold-wrap { overflow: hidden;
            transition: max-height .28s cubic-bezier(.22,1,.36,1); }
        .se-card.is-folded .se-fold-wrap { max-height: 0; }
        .se-card .se-fold-wrap > * { min-height: 0; }
        .se-card.is-folded .se-body { padding-top: 0; padding-bottom: 0; }
        .se-card.is-folded { align-self: start; }
        @media (prefers-reduced-motion: reduce) {
            .se-chev, .se-card.is-folding .se-fold-wrap { transition: none; }
        }

        /* ---- season cards (2026-12-01, the owner: "each container of the cropping schedule can you make it look
           good or better"): the dashboard's dress. A white card in a quiet frame that drifts slowly round, the crop
           on a pale plate beside the season's name and dates, where each lot stands in a soft panel, the three
           counts as small tiles, and Open at the foot, level across a row. ---- */
        .se-card { position: relative; isolation: isolate; display: flex; flex-direction: column; min-width: 0; overflow: hidden;
            border-radius: 1.35rem; background: var(--color-white); box-shadow: 0 14px 30px -26px rgb(20 33 12 / .4);
            --g1: #c6e2b0; --g2: #ebf4dc; --g3: #c4e3da; --gb: #edf6e5; --gi: #3d7a2a;
            transition: transform .32s cubic-bezier(.22,1,.36,1), box-shadow .32s cubic-bezier(.22,1,.36,1); }
        .se-card.is-closed { --g1: #c8d2f2; --g2: #e6eefb; --g3: #d2e6d8; --gb: #edf1fc; --gi: #4c65e0; }
        .se-card.is-archived { --g1: #dcdfe4; --g2: #f1f3f5; --g3: #d8dde3; --gb: #f1f3f5; --gi: #4b5563; }
        /* The frame: a 1.5px masked gradient, each card on its own clock and starting point. */
        .se-card::before { content: ''; position: absolute; inset: 0; z-index: -1; border-radius: inherit; padding: 1.5px; pointer-events: none;
            background: linear-gradient(115deg, var(--g1), var(--g2), var(--g3), var(--g2), var(--g1)); background-size: 250% 250%;
            animation: seFrameFlow calc(var(--sw-t, 13s) * 1.8) ease-in-out infinite alternate; animation-delay: var(--sw-d, 0s);
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite: xor;
            mask: linear-gradient(#000 0 0) content-box exclude, linear-gradient(#000 0 0); }
        @keyframes seFrameFlow { to { background-position: 300% 50%; } }
        @media (hover: hover) { .se-card:hover { transform: translateY(-2px); box-shadow: 0 22px 36px -28px rgb(20 33 12 / .5); } }
        html.dark .se-card { background: #121a0e; box-shadow: none; }
        html.dark .se-card::before { opacity: .3; }
        @media (prefers-reduced-motion: reduce) { .se-card::before { animation: none; } .se-card { transition: none; } .se-card:hover { transform: none; } }
        html.sm-still .se-card::before { animation: none; }

        /* The head: the crop's plate, the name with its dates under it, the two tools, the fold arrow. It is the
           fold handle too. */
        .se-cover { position: relative; display: flex; align-items: center; gap: .7rem; padding: .95rem .7rem .55rem .95rem; }
        .se-crops { position: relative; flex: none; width: 2.75rem; height: 2.75rem; border-radius: .9rem; display: grid; place-items: center;
            font-size: 1.45rem; line-height: 1; background: var(--gb); }
        .se-crops-more { position: absolute; right: -.35rem; bottom: -.3rem; min-width: 1.15rem; height: 1.15rem; padding: 0 .25rem; border-radius: 999px;
            display: grid; place-items: center; font-size: .6rem; font-weight: 800; color: var(--gi); background: var(--color-white);
            box-shadow: 0 0 0 1.5px var(--gb), 0 3px 6px -3px rgb(20 33 12 / .35); }
        html.dark .se-crops { background: #1f2a17; }
        html.dark .se-crops-more { background: #121a0e; color: #cfe3b9; box-shadow: 0 0 0 1.5px #1f2a17; }
        .se-head { min-width: 0; flex: 1 1 auto; display: grid; gap: .15rem; }
        /* Two lines before it gives up: a season's name is what anybody scans this shelf for. */
        .se-title { min-width: 0; font-weight: 800; font-size: 1rem; line-height: 1.25; color: var(--color-gray-900); overflow-wrap: anywhere;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .se-sub { display: flex; align-items: center; gap: .4rem; min-width: 0; font-size: .7rem; font-weight: 600; color: var(--color-gray-500); }
        .se-sub > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .se-state { flex: none; padding: .1rem .45rem; border-radius: 999px; font-size: .6rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase;
            color: var(--gi); background: var(--gb); }
        html.dark .se-title { color: #e8efe1; }
        html.dark .se-sub { color: #93a684; }
        html.dark .se-state { color: #d9e7c8; background: #1f2a17; }
        .se-tools { flex: none; display: inline-flex; align-items: center; gap: .1rem; }
        .se-tool { width: 2rem; height: 2rem; flex: none; display: inline-grid; place-items: center; border-radius: 999px; color: var(--color-gray-400);
            transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
        .se-tool svg { width: .95rem; height: .95rem; }
        .se-tool:hover { background: var(--gb); color: var(--gi); }
        .se-tool.is-danger:hover { background: #fdecec; color: #dc2626; }
        html.dark .se-tool { color: #7f9270; }
        html.dark .se-tool:hover { background: rgb(255 255 255 / .06); color: #e8efe1; }
        html.dark .se-tool.is-danger:hover { background: rgb(220 38 38 / .15); color: #fca5a5; }
        @media (prefers-reduced-motion: reduce) { .se-tool { transition: none; } }
        .se-chev { color: var(--color-gray-400); }
        .se-cover:hover .se-chev { color: var(--gi); }
        html.dark .se-chev { color: #93a684; }

        /* The body: Open sits at the foot, so a row of cards has its buttons on one line. */
        .se-card .se-fold-wrap { flex: 1 1 auto; display: flex; flex-direction: column; }
        .se-body { flex: 1 1 auto; display: flex; flex-direction: column; padding: .35rem .95rem .95rem; }
        .se-desc { margin-bottom: .1rem; font-size: .78rem; line-height: 1.45; color: var(--color-gray-500);
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        html.dark .se-desc { color: #93a684; }

        /* Where each lot stands, in a soft panel. One lot at a time, slid rather than stacked: a season with five
           lots would otherwise push the card's own buttons off the screen. A native scroller, so a thumb swipes it
           and a keyboard can too. */
        .se-panel { margin-top: .5rem; padding: .75rem .85rem .7rem; border-radius: 1rem; background: #f7faf2; border: 1px solid #e6efda; }
        html.dark .se-panel { background: rgb(255 255 255 / .035); border-color: #26331b; }
        .se-card.is-closed .se-panel { background: #f6f8fd; border-color: #e2e8f8; }
        html.dark .se-card.is-closed .se-panel { background: rgb(255 255 255 / .035); border-color: #26331b; }
        /* overscroll-behavior-x: none stops the card seeming to stretch past its last lot; snap-stop moves one lot a flick. */
        .se-reads-rail { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; overscroll-behavior-x: none; scroll-behavior: smooth;
            align-items: stretch; scrollbar-width: none; -ms-overflow-style: none; }
        .se-reads-rail::-webkit-scrollbar { display: none; }
        .se-reads-rail > .se-slide { flex: 0 0 100%; scroll-snap-align: start; scroll-snap-stop: always; min-width: 0; }
        .se-read { display: flex; align-items: center; gap: .5rem; min-width: 0; }
        .se-read-day { font-size: 1.2rem; font-weight: 800; line-height: 1.1; letter-spacing: -.01em; color: #3d6823; white-space: nowrap; }
        .se-read-stage { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: .16rem .55rem; border-radius: 999px;
            font-size: .68rem; font-weight: 800; color: #3d6823; background: var(--color-white); border: 1px solid #dbe8cb; }
        .se-read-lot { margin-top: .3rem; font-size: .72rem; font-weight: 600; color: var(--color-gray-500);
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        html.dark .se-read-day { color: #a5c97e; }
        html.dark .se-read-stage { color: #cfe3b9; background: rgb(255 255 255 / .05); border-color: #2b3a1c; }
        html.dark .se-read-lot { color: #93a684; }
        /* One bar per lot: they are at different points in different crops. */
        .se-lotbar, .se-prog { height: .42rem; border-radius: 999px; background: #e6eedb; overflow: hidden; margin-top: .55rem; }
        .se-lotbar span, .se-prog span { display: block; height: 100%; border-radius: 999px;
            background: linear-gradient(90deg, #8fbf5e, #4a7c2a); background-size: 220% 100%;
            animation: gradSweep 9s ease-in-out infinite alternate; transition: width .28s cubic-bezier(.22,1,.36,1); }
        @media (prefers-reduced-motion: reduce) { .se-lotbar span, .se-prog span { animation: none; transition: none; } }
        /* Past its harvest day: the bar full and red, the words saying by how much (2026-10-28). Harvested: full and gold. */
        .se-lotbar.is-late span { background: linear-gradient(90deg, #f08a7e, #c2453d); animation: none; }
        .se-card.is-closed .se-prog span { background: linear-gradient(90deg, #93c5fd, #2563eb); background-size: 220% 100%; }
        html.dark .se-lotbar, html.dark .se-prog { background: rgb(255 255 255 / .08); }
        .se-lotfoot, .se-progline { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem;
            margin-top: .35rem; font-size: .68rem; font-weight: 600; color: var(--color-gray-500); }
        .se-lotfoot span, .se-progline span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .se-lotfoot b, .se-progline b { flex: none; font-weight: 800; color: var(--color-gray-700); }
        .se-lotfoot.is-late, .se-lotfoot.is-late b { color: #c2453d; font-weight: 800; }
        html.dark .se-lotfoot, html.dark .se-progline { color: #93a684; }
        html.dark .se-lotfoot b, html.dark .se-progline b { color: #cdd8c0; }
        html.dark .se-lotfoot.is-late, html.dark .se-lotfoot.is-late b { color: #f19b93; }
        .se-reads-foot { display: flex; align-items: center; gap: .3rem; margin-top: .3rem; margin-bottom: -.3rem; }
        /* Bigger hit area than they look: a dot is .3rem of paint inside a thumb's worth of padding. */
        .se-rdots { display: inline-flex; align-items: center; gap: .1rem; }
        .se-rdots i { width: .3rem; height: .3rem; border-radius: 999px; background: #cfdcc0;
            box-sizing: content-box; padding: .38rem .14rem; background-clip: content-box; cursor: pointer;
            transition: background .28s cubic-bezier(.22,1,.36,1), width .28s cubic-bezier(.22,1,.36,1), height .28s cubic-bezier(.22,1,.36,1); }
        .se-rdots i:hover { background: #a9c38c; background-clip: content-box; }
        .se-rdots i.is-on { background: #4a7c2a; background-clip: content-box; width: .46rem; height: .46rem; padding: .3rem .14rem; }
        .se-rcount { margin-left: auto; font-size: .64rem; font-weight: 700; color: var(--color-gray-400); }
        html.dark .se-rdots i { background: #3f4a37; background-clip: content-box; }
        html.dark .se-rdots i.is-on { background: #86b556; background-clip: content-box; }
        @media (prefers-reduced-motion: reduce) { .se-rdots i { transition: none; } }
        /* A season with no lot counting yet says so plainly, in the same panel. */
        .se-panel.is-quiet { display: flex; align-items: center; gap: .6rem; font-size: .76rem; font-weight: 600; line-height: 1.4; color: var(--color-gray-500); }
        .se-panel.is-quiet svg { width: 1.1rem; height: 1.1rem; flex: none; color: var(--gi); }
        html.dark .se-panel.is-quiet { color: #93a684; }

        /* The three counts, as small tiles. */
        .se-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .45rem; margin-top: .65rem; }
        .se-stats > span { display: grid; justify-items: center; gap: .05rem; padding: .45rem .3rem .4rem; border-radius: .85rem;
            background: #fbfcf9; border: 1px solid var(--color-gray-100); }
        .se-stats b { font-size: .95rem; font-weight: 800; line-height: 1.15; color: var(--color-gray-800); }
        .se-stats i { font-style: normal; font-size: .64rem; font-weight: 600; color: var(--color-gray-500); }
        html.dark .se-stats > span { background: #18220f; border-color: #26331b; }
        html.dark .se-stats b { color: #e3ecd8; }
        html.dark .se-stats i { color: #93a684; }

        .sch-acts { margin-top: auto; padding-top: .8rem; }
        .sch-acts .btn { min-height: 2.75rem; border-radius: .95rem; }

        @media (max-width: 767px) {
            .se-cover { padding: .85rem .55rem .5rem .85rem; gap: .6rem; }
            .se-crops { width: 2.5rem; height: 2.5rem; font-size: 1.3rem; border-radius: .8rem; }
            .se-title { font-size: .95rem; }
            .se-body { padding: .3rem .85rem .85rem; }
            .se-tool { width: 1.85rem; height: 1.85rem; }
        }
        /* Folded, the head keeps even room above and below its name. */
        .se-cover { transition: padding .28s cubic-bezier(.22,1,.36,1); }
        .se-card.is-folded .se-cover { padding-bottom: .95rem; }
        @media (max-width: 767px) { .se-card.is-folded .se-cover { padding-bottom: .85rem; } }
        @media (prefers-reduced-motion: reduce) { .se-cover { transition: none; } }
    </style>
@endpush

@section('content')

    {{-- A hello with the day's answer in it: who you are, what today holds,
         and the way straight onto the board that holds it. --}}
    {{-- Whose seasons these are.

         One account is often several things at once — a farm of your own,
         work on a neighbour's, sometimes both — and every screen below is
         scoped to whichever is active. Without a line saying which, an
         unfamiliar list of seasons has to be decoded from the names on it.
         It only appears when there is something to say: a plain owner with no
         second hat is never told they are themselves. --}}
    @php
        $hatList = collect($hats ?? []);
        $hereKey = $isWorkerHere ? 'worker:' . optional(\App\Support\WorkerContext::activeGrant())->bossUserId : 'own';
        $hereName = $isWorkerHere
            ? ($workerBossName ?: 'a farm')
            : 'Your own farm';
        $canSwitch = $hatList->count() > 1;
    @endphp
    {{-- The "Working at ..." line moved into the top bar (see layouts/app),
         where it is true on every screen instead of only this one. The old
         card and its own switcher sheet went with it — one answer, one
         door. --}}

    {{-- The Archives is a different page.

         Everything above the list — the greeting, the season counts, the
         quick tools, the "here are your cropping schedules for today" — is
         about the work in front of somebody. None of it is true of a shelf of
         finished seasons, and all of it stands between a reader and the one
         thing they came here to find. The archives get their own banner
         instead, and then the list. --}}
    @if ($showArchived ?? false)
        <div class="sch-arch">
            <a href="{{ route('sm.index') }}" class="sch-arch-back">
                <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back to seasons
            </a>
            <div class="sch-arch-say">
                <span class="sch-arch-ico" aria-hidden="true">
                    <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6.5h18v3H3zM4.5 9.5v9a2 2 0 002 2h11a2 2 0 002-2v-9"/><path stroke-linecap="round" d="M10 13.5h4"/></svg>
                </span>
                <div class="min-w-0">
                    <h1 class="sch-arch-h">Archives</h1>
                    <p class="sch-arch-p">{{ $archivedCount }} archived
                        {{ \Illuminate\Support\Str::plural('season', $archivedCount) }}. Nothing here is deleted.
                        Open one to view it, or restore it from its page.</p>
                </div>
            </div>
        </div>
    @else
    @include('partials.farm-scenes')
    {{-- The skies too: a quiet board hands the panel over to the forecast,
         and it cannot do that without the drawings and the colour table. --}}
    @include('partials.weather-scenes')
    {{-- And the weather as a place rather than a picture of one: what fills
         the card behind everything on it. --}}
    @include('partials.weather-atmosphere')
    {{-- The panel wears the sky. Not the day's work: what is on the board is
         already said in words directly underneath, and a picture of a plough
         above a line saying "1 activity" was the same fact told twice. The
         weather is the thing the words do NOT say, and it is what decides
         whether today's plan survives contact with the morning. --}}
    <div class="sch-hero fs-pane fs-hue-sky" id="schHero">
        {{-- The weather, filling the card behind everything on it.

             Not three copies of an icon: real rain falling the height of the
             card, a sun off the top corner with its rays reaching in, cloud
             hanging over the top edge with only its underside showing. You
             are meant to read it the way you read the light in a room rather
             than the way you read a label — you look up, and the card is
             raining. The gradient tint is the same forecast said a second
             way, and the two sit on top of each other because they are the
             same fact. --}}
        <span class="sch-hero-sky" id="schHeroSky" aria-hidden="true"></span>
        @php
            // No hour in the greeting any more. This page is a list of
            // schedules, and "Good evening" was a second thing to read before
            // the one thing anybody opened it for — the line underneath still
            // says what day it is and what the day holds.
            // Built here rather than inline: a trailing full stop after an
            // @endif is not a directive Blade recognises, and the if never
            // closes.
            $__say = now()->format('l, F j');
            if ($summary['schedules'] === 0) {
                $__say .= ': nothing planned yet. Create a cropping schedule to start a season.';
            } elseif ($summary['today'] > 0) {
                $__say .= ': <b>' . $summary['today'] . ' ' . \Illuminate\Support\Str::plural('activity', $summary['today']) . '</b> on the board today';
                $__say .= $summary['active'] ? ', ' . $summary['active'] . ' ' . \Illuminate\Support\Str::plural('season', $summary['active']) . ' running.' : '.';
            } else {
                $__say .= ': a quiet day with nothing planned.';
            }
        @endphp
        <div class="sch-hero-left">
            {{-- A calendar, and only a calendar. The weather is behind the
                 whole card now — sharing a bubble the size of a thumbnail
                 with a raincloud made two drawings out of which neither
                 could be read. --}}
            <span class="sch-hero-emoji sch-hero-mark fs-slot" id="schHeroMark"
                  data-fs-act="quiet" data-fs-size="34" title="Your seasons, day by day"></span>
            {{-- A plate under the words.

                 The weather behind this card is the point of it, and the
                 point of a heading is that it can be read without effort.
                 Both are had by standing the text on nine-tenths of the
                 card's own colour: opaque enough that a raindrop never
                 crosses a letter, sheer enough that the sky still shows
                 through and the plate does not read as a box dropped on top
                 of the design. --}}
            <div class="min-w-0 sch-hero-say">
                <h1 class="sch-hero-h">Here are your cropping schedules for today</h1>
                <p class="sch-hero-p">{!! $__say !!}</p>
            </div>
        </div>
        <div class="sch-hero-stats">
            <span class="sch-stat is-today"><b>{{ $summary['today'] }}</b><i>today</i></span>
            <span class="sch-stat"><b>{{ $summary['lots'] }}</b><i>{{ \Illuminate\Support\Str::plural('lot', $summary['lots']) }}</i></span>
            <span class="sch-stat"><b>{{ $summary['workers'] }}</b><i>{{ \Illuminate\Support\Str::plural('worker', $summary['workers']) }}</i></span>
        </div>
    </div>

    {{-- The free plan carries an advertisement here; a paid plan sees nothing. --}}
    @include('partials.ad-slot', ['placement' => 'schedules'])

    {{-- Top bar: search on its own row, the desktop CTAs on a second row below. --}}
    <div class="flex flex-col gap-3 mb-4 md:mb-6">
    @endif

        {{-- The phone's door to a new season: a full row above the search,
             wearing the moving green, instead of a + hovering over the list.
             Desktop keeps its own CTA below; workers and the archive view
             get no door, same as the button this replaces. --}}
        @if (! $isWorkerHere && ! ($showArchived ?? false))
            <a href="{{ route('sm.create') }}" class="sch-add-cta md:hidden" id="schAddCta">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                Add New Cropping Schedule
            </a>
            {{-- Anee Auto (2026-10-12): a season Anee plans and keeps planning. Its doors are off for now (AutoLock::DOORS). --}}
            @if (\App\Support\AutoLock::doorsShown())
            <button type="button" class="sch-auto-cta md:hidden" data-auto-start>
                <span class="sch-auto-face" aria-hidden="true"><img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt=""></span> Anee Auto <small>{{ \App\Support\AutoLock::open() ? 'Anee plans the whole season' : 'We are still building it' }}</small>
            </button>
            @endif
        @endif

        {{-- Search runs as you type (see the script below); the button-less form
             still submits on Enter as a no-JS fallback. --}}
        <form method="GET" action="{{ route('sm.index') }}" role="search" id="scheduleSearchForm" class="flex-1">
            <div class="relative">
                <svg class="w-5 h-5 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="search" id="scheduleSearch" value="{{ request('search') }}" class="form-input pl-11! pr-16! w-full"
                    placeholder="Search seasons" aria-label="Search seasons" autocomplete="off" enterkeyhint="search">
                <svg id="scheduleSearchSpin" class="hidden absolute right-9 top-1/2 -translate-y-1/2 w-4 h-4 animate-spin text-brand-600" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                <button type="button" id="scheduleSearchClear" class="{{ request('search') ? '' : 'hidden' }} absolute right-2 top-1/2 -translate-y-1/2 p-1.5 rounded-full text-gray-400 hover:bg-gray-100" aria-label="Clear search">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </form>

        {{-- Desktop CTA. Wrapped so `hidden` reliably hides it on phones (a
             bare `.btn` is unlayered CSS and would otherwise beat `hidden`);
             the floating + button is the phone equivalent. --}}
        <div class="hidden md:flex md:justify-end md:items-center gap-2">
            @if (! $isWorkerHere)
            @if (\App\Support\AutoLock::doorsShown())
            <button type="button" class="sch-auto-cta is-desk" data-auto-start><span class="sch-auto-face" aria-hidden="true"><img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt=""></span> Anee Auto</button>
            @endif
            <a href="{{ route('sm.create') }}" class="btn btn-primary">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                New Cropping Schedule
            </a>
            @endif
        </div>
    </div>

    <style>
        /* The green door breathes: the field-green gradient drifts end to
           end the way the day headers' wash does, so the button reads as
           alive without shouting. Reduced motion holds it still. */
        .sch-add-cta { display: flex; align-items: center; justify-content: center; gap: .5rem;
            width: 100%; padding: .85rem 1rem; border-radius: 1rem; color: #fff;
            font-weight: 800; font-size: .95rem; letter-spacing: .01em;
            background: linear-gradient(115deg, #7bb24a, #4a7c2a 30%, #3d6823 55%, #6b9f3d 80%, #8fc96a);
            background-size: 260% 100%;
            box-shadow: 0 10px 22px -12px rgb(61 104 35 / .65);
            animation: schAddTide 5.5s ease-in-out infinite alternate;
            transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
        .sch-add-cta:active { transform: scale(.985); }
        @keyframes schAddTide { from { background-position: 0% 50%; } to { background-position: 100% 50%; } }
        @media (prefers-reduced-motion: reduce) { .sch-add-cta { animation: none; background-position: 40% 50%; } }
        html.dark .sch-add-cta { box-shadow: 0 10px 22px -12px rgb(0 0 0 / .7); }
        /* Anee Auto's door: gold on the field's dark green, a light passing over it. */
        .sch-auto-cta { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center; gap: .45rem; width: 100%; padding: .8rem 1rem; border-radius: 1rem;
            font-weight: 800; font-size: .95rem; color: #f5d34a; background: linear-gradient(115deg, #24410f, #10200a); box-shadow: 0 10px 22px -12px rgb(16 32 10 / .7);
            transition: transform .28s cubic-bezier(.22,1,.36,1); }
        .sch-auto-cta small { font-size: .72rem; font-weight: 700; color: #cfe3b9; }
        .sch-auto-cta:active { transform: scale(.985); }
        .sch-auto-cta::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, rgb(255 255 255 / .18) 50%, transparent 70%); transform: translateX(-100%); animation: schAutoShine 3.4s ease-in-out infinite; }
        @keyframes schAutoShine { 55%, 100% { transform: translateX(100%); } }
        .sch-auto-cta.is-desk { width: auto; padding: .6rem 1rem; border-radius: .8rem; font-size: .9rem; }
        @media (prefers-reduced-motion: reduce) { .sch-auto-cta::after { animation: none; } }
        .se-auto-badge { display: inline-flex; align-items: center; gap: .3rem; padding: .1rem .5rem .1rem .12rem; border-radius: 999px; font-size: .66rem; font-weight: 800; color: #2b3a1c; background: #f5c518; }
        .se-auto-badge img { width: 1.05rem; height: 1.05rem; border-radius: 999px; object-fit: cover; background: #fff; box-shadow: 0 0 0 1px rgb(43 58 28 / .25); }
        /* Anee's own face on her doors (2026-10-15, the owner), in a gold ring that breathes. */
        .sch-auto-face { position: relative; z-index: 1; flex: none; display: inline-grid; place-items: center; width: 1.75rem; height: 1.75rem; border-radius: 999px; padding: 2px;
            background: linear-gradient(140deg, #fde68a, #f5c518 55%, #c99a06); box-shadow: 0 0 0 0 rgb(245 197 24 / .55); animation: schAutoRing 2.8s ease-in-out infinite; }
        .sch-auto-face img { width: 100%; height: 100%; border-radius: 999px; object-fit: cover; background: #fff; }
        .sch-auto-cta.is-desk .sch-auto-face { width: 1.55rem; height: 1.55rem; }
        @keyframes schAutoRing { 0%, 100% { box-shadow: 0 0 0 0 rgb(245 197 24 / .5); } 50% { box-shadow: 0 0 0 5px rgb(245 197 24 / 0); } }
        @media (prefers-reduced-motion: reduce) { .sch-auto-face { animation: none; } }
    </style>

    {{-- Two controls for the whole shelf. The orders live behind Filter
         rather than across the top: four pills that are mostly one answer
         cost a row of the screen every time you open the page, and the row
         they cost is the one the seasons wanted. --}}
    @if ($schedules->total() > 0)
        <div class="sch-bar{{ ($showArchived ?? false) ? ' is-arch' : '' }}">
            <button type="button" id="schFilterBtn" class="sch-pill{{ $sort !== 'updated' ? ' is-set' : '' }}">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18M6 12h12M10 20h4"/></svg>
                Sort
                @if ($sort !== 'updated')
                    <span class="sch-pill-now">{{ $sorts[$sort]['label'] }}</span>
                @endif
            </button>
            <button type="button" id="schFoldAll" class="sch-pill sch-foldall">Collapse all</button>
            {{-- The closed seasons, one tap away. A season that has been shut
                 is done being farmed, so it is not on this shelf — but it is
                 not gone either, and this is the door to it. Drawn only when
                 there is something behind the door, except while you are
                 standing in it. --}}
            @if (($archivedCount ?? 0) > 0 && ! ($showArchived ?? false))
                <a href="{{ route('sm.index', ['archived' => 1]) }}" class="sch-pill sch-archives">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6.5h18v3H3zM4.5 9.5v9a2 2 0 002 2h11a2 2 0 002-2v-9"/><path stroke-linecap="round" d="M10 13.5h4"/></svg>
                    Archives
                    <span class="sch-pill-now">{{ $archivedCount }}</span>
                </a>
            @endif
        </div>

        {{-- The orders, asked for once. --}}
        <div class="sch-modal hidden" id="schFilterModal" role="dialog" aria-modal="true" aria-label="Sort seasons">
            <div class="sch-modal-back" data-sch-close></div>
            <div class="sch-modal-card">
                <div class="sch-modal-head">
                    <p class="font-bold text-gray-900">Sort seasons</p>
                    <button type="button" class="btn-ghost rounded-full w-8 h-8 flex items-center justify-center text-gray-400 hover:text-gray-700" data-sch-close aria-label="Close">✕</button>
                </div>
                <div class="sch-modal-body">
                    @foreach ($sorts as $key => $meta)
                        <a class="sch-opt{{ $sort === $key ? ' is-on' : '' }}" data-sort="{{ $key }}"
                           href="{{ route('sm.index', array_filter(['search' => request('search'), 'sort' => $key === 'updated' ? null : $key])) }}">
                            <span class="sch-opt-txt">
                                <b>{{ $meta['label'] }}</b>
                                <i>{{ $meta['why'] }}</i>
                            </span>
                            <span class="sch-opt-tick" aria-hidden="true">
                                <svg fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </span>
                        </a>
                    @endforeach
                </div>
                <div class="sch-modal-foot">
                    {{-- A way back, always offered. Working out that "last
                         updated" was the one you started with is not
                         something anybody should have to do. --}}
                    <button type="button" class="sch-clear" data-sort="updated"
                            data-href="{{ route('sm.index', array_filter(['search' => request('search')])) }}">Reset order</button>
                    <button type="button" class="btn btn-white btn-sm ml-auto" data-sch-close>Done</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Live-search swaps this block's contents (see script). --}}
    <div id="scheduleResults">
    @if ($schedules->isEmpty())
        {{-- Friendly empty state --}}
        <div class="card">
            <div class="card-body text-center py-14">
                <div class="mx-auto w-16 h-16 rounded-2xl bg-brand-50 flex items-center justify-center mb-4">
                    <svg class="w-8 h-8 text-brand-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3v3m8-3v3M4 8h16M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm4 8h6"/></svg>
                </div>
                @if ($showArchived ?? false)
                    {{-- Standing in the Archives with nothing in them. Telling
                         somebody to create their first schedule here would be
                         answering a question they did not ask. --}}
                    <h2 class="text-lg font-bold text-gray-900 mb-1">Nothing in the archives</h2>
                    <p class="text-sm text-gray-500 mb-5">A season shows here when you archive it. Nothing is lost. You can open it and restore it any time.</p>
                    <a href="{{ route('sm.index') }}" class="btn btn-outline">Back to seasons</a>
                @elseif (request()->filled('search'))
                    <h2 class="text-lg font-bold text-gray-900 mb-1">No seasons match your search</h2>
                    <p class="text-sm text-gray-500 mb-5">Try other words, or clear the search to see all.</p>
                    <a href="{{ route('sm.index') }}" class="btn btn-outline">Clear search</a>
                @else
                    @if ($isWorkerHere)
                        {{-- A worker sees the farm they were let into, so an
                             empty page means nothing has been shared with them
                             yet — not that they should start something. --}}
                        <h2 class="text-lg font-bold text-gray-900 mb-1">Nothing shared with you yet</h2>
                        <p class="text-sm text-gray-500 mb-5">When {{ $workerBossName ?: 'the farm owner' }} gives you a season to work on, it appears here.</p>
                    @else
                        <h2 class="text-lg font-bold text-gray-900 mb-1">No cropping schedules yet</h2>
                        <p class="text-sm text-gray-500 mb-5">Create your first cropping schedule to plan your lots, workers and daily activities.</p>
                        <a href="{{ route('sm.create') }}" class="btn btn-primary btn-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                            New Cropping Schedule
                        </a>
                    @endif
                @endif
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 stagger-children" id="schedulesGrid">
            @foreach ($schedules as $s)
                @php $card = $cards[$s->id] ?? ['icons' => [], 'reading' => null, 'progress' => null, 'window' => null]; @endphp
                @php
                    $seState = $s->status === \App\Models\AsCroppingSchedule::STATUS_COMPLETED ? 'closed'
                        : ($s->status === \App\Models\AsCroppingSchedule::STATUS_ARCHIVED ? 'archived' : null);
                    $seIcons = $card['icons'] ?: ['🌱'];
                @endphp
                <div class="se-card{{ $seState ? ' is-' . $seState : '' }}" data-schedule-card="{{ $s->id }}"
                     {{-- Its own clock and its own starting point, from its own id: the same drift, out of step. --}}
                     style="--sw-t:{{ 10 + ($s->id % 7) }}s;--sw-d:-{{ $s->id % 11 }}s">
                    {{-- The head is the handle: tapping it folds the card away, so a farm with twenty seasons can be a
                         list of twenty names again. --}}
                    <div class="se-cover" data-se-fold role="button" tabindex="0"
                         aria-expanded="true" aria-label="Show or hide {{ $s->title }}">
                        <span class="se-crops" aria-hidden="true">{{ $seIcons[0] }}@if (count($seIcons) > 1)<span class="se-crops-more">+{{ count($seIcons) - 1 }}</span>@endif</span>
                        <span class="se-head">
                            <h2 class="se-title" title="{{ $s->title }}">{{ $s->title }}</h2>
                            <span class="se-sub">
                                @if ($seState)<b class="se-state">{{ $seState === 'closed' ? 'Closed' : 'Archived' }}</b>@endif
                                <span>{{ $card['window'] ?: 'Created ' . $s->created_at->format('M j, Y') }}</span>
                            </span>
                        </span>
                        {{-- Duplicate and Delete, level with the name they act on. The head is the fold handle, so both
                             stop the click getting to it. --}}
                        <span class="se-tools">
                            {{-- A copy is a new season, and making seasons is the owner's (sm.duplicate, 2026-10-22). --}}
                            @if (! \App\Support\WorkerContext::activeGrant())
                                <button type="button" class="se-tool"
                                    data-duplicate-schedule="{{ $s->id }}" data-title="{{ $s->title }}"
                                    title="Make a copy of this season" aria-label="Duplicate {{ $s->title }}">
                                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                                <button type="button" class="se-tool is-danger"
                                    data-delete-schedule="{{ $s->id }}" data-title="{{ $s->title }}"
                                    title="Delete this season" aria-label="Delete {{ $s->title }}">
                                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>
                                </button>
                            @endif
                        </span>
                        <span class="se-chev" aria-hidden="true">
                            <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </span>
                    </div>
                    {{-- Wrapped so the fold can animate: a grid row going 1fr to 0fr closes to nothing without anyone
                         having to measure the contents first. --}}
                    <div class="se-fold-wrap">
                    <div class="se-body">
                        @if ($s->description)
                            <p class="se-desc">{{ \Illuminate\Support\Str::limit($s->description, 100) }}</p>
                        @endif

                        {{-- Where each lot stands today, same arithmetic as Growth Stages, so the two pages never
                             disagree. A season has more than one lot, so the strip slides: swipe it, or tap a dot. --}}
                        @php $reads = $card['readings'] ?? []; @endphp
                        @if (count($reads))
                            <div class="se-panel se-reads{{ count($reads) > 1 ? ' has-many' : '' }}">
                                <div class="se-reads-rail" data-reads>
                                    @foreach ($reads as $r)
                                        <div class="se-slide">
                                            <div class="se-read">
                                                <span class="se-read-day">{{ \App\Support\LotCalendar::says($r) }}</span>
                                                @if ($r['stage'])
                                                    <span class="se-read-stage">{{ $r['stage'] }}</span>
                                                @endif
                                            </div>
                                            <div class="se-read-lot">{{ $r['icon'] }} {{ $r['lot'] }}</div>
                                            @if ($r['through'] !== null)
                                                @php $lateBy = $r['late'] ?? null; @endphp
                                                <div class="se-lotbar{{ $lateBy ? ' is-late' : '' }}"><span style="width: {{ $r['through'] }}%"></span></div>
                                                <div class="se-lotfoot{{ $lateBy ? ' is-late' : '' }}">
                                                    <span>
                                                        @if ($lateBy) Harvest was due {{ $lateBy }} {{ \Illuminate\Support\Str::plural('day', (int) $lateBy) }} ago
                                                        @elseif ($r['next']) {{ $r['next'] }} in {{ $r['nextIn'] }} {{ \Illuminate\Support\Str::plural('day', (int) $r['nextIn']) }}
                                                        @elseif (($r['harvestIn'] ?? null) !== null) Harvest in {{ $r['harvestIn'] }} {{ \Illuminate\Support\Str::plural('day', (int) $r['harvestIn']) }}
                                                        @else The harvest window @endif
                                                    </span>
                                                    <b>{{ $r['through'] }}%</b>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                @if (count($reads) > 1)
                                    {{-- Dots only: they say where you are and how many there are, and they take a tap. --}}
                                    <div class="se-reads-foot">
                                        <span class="se-rdots">
                                            @foreach ($reads as $i => $r)
                                                <i class="{{ $i === 0 ? 'is-on' : '' }}" data-rdot="{{ $i }}" role="button" tabindex="0" aria-label="Lot {{ $i + 1 }}"></i>
                                            @endforeach
                                        </span>
                                        <span class="se-rcount">{{ count($reads) }} lots{{ ($card['harvested'] ?? 0) ? ', ' . $card['harvested'] . ' harvested' : '' }}</span>
                                    </div>
                                @endif
                            </div>
                        @elseif (($card['harvested'] ?? 0) > 0)
                            {{-- Harvested lots leave the strip (2026-12-09), so a season whose lots are all in says so
                                 here rather than "not counting yet". --}}
                            <div class="se-panel is-quiet is-harvested">
                                <svg fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.8"/></svg>
                                <span>
                                    @if ($card['harvested'] >= $card['lotsTotal'])
                                        {{ $card['lotsTotal'] > 1 ? 'Every lot is harvested, the last on ' : 'Harvested on ' }}{{ $card['lastHarvest'] }}.
                                    @else
                                        {{ $card['harvested'] }} of {{ $card['lotsTotal'] }} lots harvested, the last on {{ $card['lastHarvest'] }}. The rest start counting at day zero.
                                    @endif
                                </span>
                            </div>
                        @elseif ($card['progress'] !== null)
                            {{-- No lot counting, but the season has dates: how far through them it is. --}}
                            <div class="se-panel">
                                <div class="se-progline"><span>Through the season</span><b>{{ $card['progress'] }}%</b></div>
                                <div class="se-prog"><span style="width: {{ $card['progress'] }}%"></span></div>
                            </div>
                        @else
                            <div class="se-panel is-quiet">
                                <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21c0-4 1-7 4-9M12 21c0-5-2-8-6-9m6 9V9"/><path d="M12 9c0-2.6 1.6-4.3 4.3-4.3 0 2.6-1.6 4.3-4.3 4.3zM12 9C12 6.4 10.4 4.7 7.7 4.7c0 2.6 1.6 4.3 4.3 4.3z" fill="currentColor" fill-opacity=".25"/></svg>
                                <span>Not counting yet. The season starts at day zero.</span>
                            </div>
                        @endif

                        <div class="se-stats">
                            <span title="Lots"><b>{{ $s->lots_count }}</b><i>{{ \Illuminate\Support\Str::plural('lot', $s->lots_count) }}</i></span>
                            <span title="Workers"><b>{{ $s->workers_count }}</b><i>{{ \Illuminate\Support\Str::plural('worker', $s->workers_count) }}</i></span>
                            <span title="Activities"><b>{{ $s->activities_count }}</b><i>{{ \Illuminate\Support\Str::plural('activity', $s->activities_count) }}</i></span>
                        </div>

                        {{-- One button, the width of the card, at its foot. --}}
                        <div class="sch-acts">
                            @php $seAuto = (int) ($s->aneeAuto ?? 0) === 1 ? \App\Models\AsAutoSeason::where('croppingScheduleId', $s->id)->where('deleteStatus', 1)->value('id') : null; @endphp
                            @if ($seAuto)
                                <a href="{{ route('auto.show', $seAuto) }}" class="btn btn-primary w-full sweep-fill sweep-green"
                                   style="--sw-t:{{ 9 + ($s->id % 7) }}s;--sw-d:-{{ $s->id % 11 }}s"><span class="se-auto-badge"><img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt="">Anee Auto</span> Open</a>
                            @else
                            <a href="{{ route('sm.hub', ['id' => $s->id]) }}" class="btn btn-primary w-full sweep-fill sweep-green"
                               style="--sw-t:{{ 9 + ($s->id % 7) }}s;--sw-d:-{{ $s->id % 11 }}s">Open</a>
                            @endif
                        </div>
                    </div>
                    </div>{{-- /.se-fold-wrap --}}
                </div>
            @endforeach
        </div>

        {{-- Only when there are pages: an empty one left its 1.5rem under the last season (2026-12-01, the owner:
             "remove the spacing on the bottom after the last item in the schedules page"). --}}
        @if ($schedules->hasPages())
            <div class="mt-6">
                {{ $schedules->links() }}
            </div>
        @endif
    @endif
    </div>{{-- /#scheduleResults --}}

    {{-- The tip of the day has moved to the dashboard, above the schedules
         there: it is the first thing worth reading when the app opens, and it
         was read by nobody at the bottom of this list. --}}

    {{-- One floating button, for the one thing this page exists to start —
         and nothing a worker can start, so it is not drawn for them. Nor in
         the Archives: a shelf of finished seasons is not where anybody starts
         a new one, and a green + hanging over closed work reads as an
         invitation to do the wrong thing. --}}
    {{-- The floating + is gone: the phone's door to a new season is the
         green row above the search field now, where it can say its name. --}}


@unless ($isWorkerHere ?? false)
@include('auto.partials.start')
@endunless
@endsection

@push('scripts')
<script>
    // The hat switcher's opener. The sheet itself is the app's own component,
    // so closing, the backdrop and Escape are already handled.
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    /* ---- the lot strip on a season card -----------------------------
     * The rail scrolls by itself; this only keeps the dots honest and
     * lets the arrows drive it. Re-run after a live search swaps cards. */
    function wireReadRails(scope) {
        (scope || document).querySelectorAll('.se-reads.has-many').forEach((box) => {
            if (box.dataset.wired === '1') return;
            box.dataset.wired = '1';
            const rail = box.querySelector('[data-reads]');
            const dots = [...box.querySelectorAll('.se-rdots i')];
            const at = () => Math.round(rail.scrollLeft / Math.max(1, rail.clientWidth));
            const paint = () => {
                const i = at();
                dots.forEach((d, n) => d.classList.toggle('is-on', n === i));
            };
            const goTo = (i) => rail.scrollTo({
                left: Math.max(0, Math.min(dots.length - 1, i)) * rail.clientWidth,
                behavior: 'smooth',
            });
            rail.addEventListener('scroll', () => window.requestAnimationFrame(paint), { passive: true });
            // The dots are the whole control now: they say where you are, and
            // they take you there.
            dots.forEach((dot, i) => {
                dot.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); goTo(i); });
                dot.addEventListener('keydown', (e) => {
                    if (e.key !== 'Enter' && e.key !== ' ') return;
                    e.preventDefault(); e.stopPropagation(); goTo(i);
                });
            });
            // A card is a link; a swipe on the strip is not a tap on it.
            rail.addEventListener('click', (e) => e.stopPropagation());
            paint();
        });
    }
    wireReadRails();
    window.smWireReadRails = wireReadRails;

    /* ---- Folding a season away ------------------------------------------
     * A farm that has been running a while has a shelf of seasons, most of
     * which are finished. Folding one keeps its cover — the name, the crops,
     * the state — and puts away the working detail underneath, so the shelf
     * can be scanned as a list of names again.
     *
     * Which ones are folded is remembered per farm, because the answer is
     * about this farm's seasons and would be wrong on someone else's. */
    const FOLD_KEY = 'smFolded:' + @json(\App\Support\WorkerContext::effectiveOwnerId());

    function foldedSet() {
        try { return new Set(JSON.parse(localStorage.getItem(FOLD_KEY) || '[]')); }
        catch (_) { return new Set(); }
    }
    function saveFolded(set) {
        try { localStorage.setItem(FOLD_KEY, JSON.stringify([...set])); } catch (_) {}
    }

    function paintFoldAll() {
        const btn = document.getElementById('schFoldAll');
        if (!btn) return;
        const cards = [...document.querySelectorAll('[data-schedule-card]')];
        const anyOpen = cards.some((c) => !c.classList.contains('is-folded'));
        btn.textContent = anyOpen ? 'Collapse all' : 'Expand all';
    }

    function applyFolds(scope) {
        const folded = foldedSet();
        (scope || document).querySelectorAll('[data-schedule-card]').forEach((card) => {
            const on = folded.has(String(card.dataset.scheduleCard));
            card.classList.toggle('is-folded', on);
            card.querySelector('[data-se-fold]')?.setAttribute('aria-expanded', on ? 'false' : 'true');
        });
        paintFoldAll();
    }

    /* The height transition is armed only for the length of a fold.
     *
     * Left on permanently it animated every relayout the card ever had —
     * including the ones a swipe of the lot strip causes — which is what
     * made the card bounce under the finger. */
    function arm(card) {
        card.classList.add('is-folding');
        clearTimeout(card.__foldTimer);
        card.__foldTimer = setTimeout(() => card.classList.remove('is-folding'), 340);
    }

    function toggleCard(card) {
        const id = String(card.dataset.scheduleCard);
        const folded = foldedSet();
        const nowFolded = !card.classList.contains('is-folded');
        arm(card);
        card.classList.toggle('is-folded', nowFolded);
        card.querySelector('[data-se-fold]')?.setAttribute('aria-expanded', nowFolded ? 'false' : 'true');
        nowFolded ? folded.add(id) : folded.delete(id);
        saveFolded(folded);
        paintFoldAll();
    }

    document.addEventListener('click', (e) => {
        const head = e.target.closest('[data-se-fold]');
        if (!head) return;
        // Duplicate and Delete live on the cover now, and the cover is the
        // fold handle. A tap meant for one of them that folds the card away
        // instead is the kind of thing you only forgive once.
        if (e.target.closest('.se-tools')) return;
        const card = head.closest('[data-schedule-card]');
        if (card) toggleCard(card);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const head = e.target.closest?.('[data-se-fold]');
        if (!head || e.target.closest?.('.se-tools')) return;
        e.preventDefault();
        const card = head.closest('[data-schedule-card]');
        if (card) toggleCard(card);
    });

    document.getElementById('schFoldAll')?.addEventListener('click', () => {
        const cards = [...document.querySelectorAll('[data-schedule-card]')];
        // "Collapse all" while anything is open; once everything is shut the
        // same button is the way back.
        const shut = cards.some((c) => !c.classList.contains('is-folded'));
        const folded = foldedSet();
        cards.forEach((card) => {
            arm(card);
            card.classList.toggle('is-folded', shut);
            card.querySelector('[data-se-fold]')?.setAttribute('aria-expanded', shut ? 'false' : 'true');
            const id = String(card.dataset.scheduleCard);
            shut ? folded.add(id) : folded.delete(id);
        });
        saveFolded(folded);
        paintFoldAll();
    });

    applyFolds();
    window.smApplyFolds = applyFolds;

    /* ---- The arrange sheet ---------------------------------------------
     * Each option is a plain link, so choosing one is a normal page load
     * that carries the search along with it. Nothing to keep in sync. */
    (function arrangeSheet() {
        const modal = document.getElementById('schFilterModal');
        const btn = document.getElementById('schFilterBtn');
        if (!modal || !btn) return;

        const open = () => {
            modal.classList.remove('hidden');
            void modal.offsetWidth;
            modal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            window.registerOverlay?.('schFilter', close);
        };
        const close = () => {
            modal.classList.remove('is-open');
            document.body.style.overflow = '';
            setTimeout(() => modal.classList.add('hidden'), 260);
        };

        btn.addEventListener('click', open);
        modal.addEventListener('click', (e) => { if (e.target.closest('[data-sch-close]')) close(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) close();
        });

        /* Choosing an order swaps the grid in place. A full navigation
           reloaded the header, the doors and the tip of the day to change
           the sequence of three cards, and the whole screen blinked to do
           it — the same fetch-and-swap the search already uses says the same
           thing without the flash. */
        function paintChoice(key) {
            modal.querySelectorAll('.sch-opt').forEach((o) => {
                o.classList.toggle('is-on', o.dataset.sort === key);
            });
            const clear = modal.querySelector('.sch-clear');
            if (clear) clear.disabled = key === 'updated';
            // The pill says which order is on, unless it is the default.
            btn.classList.toggle('is-set', key !== 'updated');
            let now = btn.querySelector('.sch-pill-now');
            const label = modal.querySelector('.sch-opt[data-sort="' + key + '"] b')?.textContent || '';
            if (key === 'updated') { now?.remove(); return; }
            if (!now) {
                now = document.createElement('span');
                now.className = 'sch-pill-now';
                btn.appendChild(now);
            }
            now.textContent = label;
        }

        async function choose(href, key) {
            if (!results) return;
            close();
            results.classList.add('is-swapping');
            try {
                const res = await fetch(href, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const fresh = doc.getElementById('scheduleResults');
                if (fresh) {
                    results.innerHTML = fresh.innerHTML;
                    window.smWireReadRails?.(results);
                    window.smApplyFolds?.(results);
                }
                // The address bar keeps up so a reload lands on the same
                // shelf, without the reload having happened.
                history.replaceState(null, '', href);
                paintChoice(key);
            } catch (_) {
                // Nothing swapped; the order on screen is still the true one.
            } finally {
                results.classList.remove('is-swapping');
            }
        }

        const results = document.getElementById('scheduleResults');
        modal.addEventListener('click', (e) => {
            const opt = e.target.closest('.sch-opt, .sch-clear');
            if (!opt) return;
            e.preventDefault();
            choose(opt.getAttribute('href') || opt.dataset.href, opt.dataset.sort);
        });

        paintChoice(@json($sort));
    })();

    // ---- Live search: fetch as you type and swap the results in place.
    (() => {
        const form = document.getElementById('scheduleSearchForm');
        const input = document.getElementById('scheduleSearch');
        const clearBtn = document.getElementById('scheduleSearchClear');
        const spin = document.getElementById('scheduleSearchSpin');
        const results = document.getElementById('scheduleResults');
        if (!form || !input || !results) return;

        const BASE = @json(route('sm.index'));
        let token = 0;
        let debounce = null;

        async function runSearch(push = true) {
            const q = input.value.trim();
            clearBtn.classList.toggle('hidden', q === '');
            // The chosen order survives a search; losing it mid-typing
            // reshuffles the shelf under the person reading it.
            const qs = new URLSearchParams();
            if (q) qs.set('search', q);
            const sortNow = new URLSearchParams(location.search).get('sort');
            if (sortNow) qs.set('sort', sortNow);
            const url = BASE + (qs.toString() ? ('?' + qs.toString()) : '');
            const mine = ++token;
            spin.classList.remove('hidden');
            try {
                const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                const html = await res.text();
                if (mine !== token) return;                 // a newer keystroke won
                const fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('scheduleResults');
                if (fresh) {
                    results.innerHTML = fresh.innerHTML;
                    // The cards are new; their lot strips need driving, and
                    // they arrive open regardless of what was folded before.
                    window.smWireReadRails?.(results);
                    window.smApplyFolds?.(results);
                }
                if (push) history.replaceState(null, '', url);
            } catch (_) {
                /* keep the current results on a transient failure */
            } finally {
                if (mine === token) spin.classList.add('hidden');
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(runSearch, 250);
        });
        // Enter shouldn't full-reload; run the search immediately instead.
        form.addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(debounce); runSearch(); });
        clearBtn.addEventListener('click', () => { input.value = ''; input.focus(); clearTimeout(debounce); runSearch(); });
    })();

    // Delete schedule (soft delete) -> remove card.
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-delete-schedule]');
        if (!btn) return;

        const id = btn.getAttribute('data-delete-schedule');
        const title = btn.getAttribute('data-title') || 'this season';

        // A season's worth of work should not go on a mistaken tap. Typing the
        // word is the one confirmation that cannot be given by reflex.
        const ok = await confirmDelete(title);
        if (!ok) return;

        try {
            const res = await api(`{{ route('sm.destroy') }}?id=${id}`, { method: 'DELETE' });
            toast(res.message);
            document.querySelector(`[data-schedule-card="${id}"]`)?.remove();
            if (!document.querySelector('[data-schedule-card]')) window.location.reload();
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    /**
     * Ask for the word DELETE before removing a schedule.
     *
     * Resolves true only when it was typed and Delete pressed; Escape, the
     * backdrop and Cancel all mean no.
     */
    function confirmDelete(title) {
        return new Promise((resolve) => {
            const wrap = document.createElement('div');
            wrap.className = 'del-modal';
            wrap.innerHTML = `
                <div class="del-card" role="dialog" aria-modal="true" aria-labelledby="delTitle">
                    <h3 class="del-title" id="delTitle">Delete this season?</h3>
                    <p class="del-text"><strong>${escapeHtml(title)}</strong> and all its lots, workers,
                        activities and notes go to the Trash. You can restore them there for 30 days.</p>
                    <label class="del-label" for="delWord">Type <b>DELETE</b> to confirm</label>
                    <input type="text" id="delWord" class="form-input" autocomplete="off" spellcheck="false" placeholder="DELETE">
                    <div class="del-actions">
                        <button type="button" class="btn btn-white" data-del-no>Cancel</button>
                        <button type="button" class="btn btn-danger" data-del-yes disabled>Delete season</button>
                    </div>
                </div>`;
            document.body.appendChild(wrap);
            document.documentElement.style.overflow = 'hidden';

            const field = wrap.querySelector('#delWord');
            const go = wrap.querySelector('[data-del-yes]');
            const done = (answer) => {
                document.documentElement.style.overflow = '';
                wrap.remove();
                document.removeEventListener('keydown', onKey);
                resolve(answer);
            };
            const onKey = (ev) => {
                if (ev.key === 'Escape') done(false);
                if (ev.key === 'Enter' && !go.disabled) done(true);
            };

            field.addEventListener('input', () => {
                go.disabled = field.value.trim().toUpperCase() !== 'DELETE';
            });
            wrap.addEventListener('click', (ev) => {
                if (ev.target === wrap || ev.target.closest('[data-del-no]')) done(false);
                else if (ev.target.closest('[data-del-yes]') && !go.disabled) done(true);
            });
            document.addEventListener('keydown', onKey);
            window.smFocus(field, { delay: 60 });
        });
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-duplicate-schedule]');
        if (!btn) return;

        const id = btn.getAttribute('data-duplicate-schedule');
        const title = btn.getAttribute('data-title') || 'this season';

        const ok = await confirmAction({
            title: 'Make a copy of this season?',
            message: `This copies "${title}" with everything in it: lots, workers, activities and saved versions. The copy is named "Copy of ${title}".`,
            confirmText: 'Make a copy',
            confirmClass: 'btn-primary',
        });
        if (!ok) return;

        btn.disabled = true;
        const loader = screenLoader(`Copying "${title}"…`);
        try {
            const res = await api(`{{ route('sm.duplicate') }}?id=${id}`, { method: 'POST' });
            toast(res.message);
            window.location.href = res.data.hubUrl;
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
            btn.disabled = false;
        }
    });
});

/* THE PANEL WEARS THE SKY.
 *
 * A wet day and a clear one are not the same working day, and that is the one
 * thing the words on this card do not already say. The tint is the only thing
 * that changes — the calendar stays a calendar, because swapping the picture
 * a second after the page settles reads as a page correcting itself.
 *
 * Sky blue until the forecast answers, and quietly left alone if it does not:
 * a hero that goes grey to announce it could not reach the weather has made
 * the failure louder than anything on the card. */
(function heroWearsTheSky() {
    const hero = document.getElementById('schHero');
    if (!hero || !window.wxKeyFor) return;

    fetch(@json(route('app.weather')), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : null))
        .then((j) => {
            // Same shape the dashboard reads: locations keyed, each with a
            // run of days. The first farm that answered is the one standing
            // in the weather.
            const locs = (j && j.data && j.data.locations) || {};
            const first = Object.values(locs).find((l) => l && l.ok !== false && (l.days || []).length);
            const today = first && first.days[0];
            if (!today) return;
            const hour = new Date().getHours();
            /* The sky as it is right now, where the plan reads it (paid
               tiers, at most twenty minutes old), ahead of the day's
               summary: the card is meant to read like a window. */
            const now = first.now && first.now.code != null ? first.now : null;
            const night = now ? !now.isDay : (hour < 6 || hour >= 18);
            const key = now
                ? window.wxKeyFor(now.code, night, now.feels != null ? now.feels : now.temp)
                : window.wxKeyFor(today.code, night, today.max);
            const hue = window.wxHue ? window.wxHue(key) : '';
            if (!hue) return;
            hero.className = hero.className.replace(/\bfs-hue-\S+/g, '').trim() + ' ' + hue;

            /* And the weather itself, drifting across the card behind
             * everything on it. The tint says roughly; this says which.
             * Nothing on the card moves to make room — it appears behind, so
             * the page reads as finishing rather than as changing its mind. */
            /* And what time of day it is, which the sky key only half says.
             * A clear noon and a clear five o'clock are the same key and not
             * the same light, and the card is meant to read like a window. */
            const sky = document.getElementById('schHeroSky');
            if (sky && window.wxAtmosphere) {
                /* PAINTED NOW, SHOWN A SECOND LATER.
                 *
                 * The weather's animations start the moment it exists — but
                 * the first second of a drift, a squall and a dozen clouds all
                 * easing out of their own start points is the least convincing
                 * second of it, and that is exactly the second it used to
                 * arrive on.
                 *
                 * So it is painted straight away and simply not shown yet. It
                 * runs at zero opacity over the card's own ground — no cover,
                 * nothing to match, nothing to shift — and fades up once it is
                 * properly going.
                 */
                sky.innerHTML = window.wxAtmosphere(key, window.wxDaypart && window.wxDaypart(hour));
                setTimeout(() => sky.classList.add('is-on'), 1000);
            }
            const meta = (window.WX_SKIES || {})[key];
            const mark = document.getElementById('schHeroMark');
            if (mark && meta && meta.label) {
                mark.setAttribute('title', meta.label + ' · your seasons, day by day');
            }
        })
        .catch(() => {});
})();
</script>
@endpush

{{-- A short video about this screen, until the person says they have seen it. --}}
@push('scripts')
@include('partials.tutorial-offer', ['keys' => ['schedules'], 'auto' => 'schedules'])
@endpush
