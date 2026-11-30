{{-- ================================================================
     Global and Quick Tools — the cross-season doors (notes, analyses,
     gallery, contacts) and the quick add tools, folded behind one
     remembered heading. Lived on the schedules page; lives on the
     dashboard now. Expects: $allSchedules (id, title) for the quick
     tools' schedule picker. Brings its own CSS, sheets and fold JS.
     ================================================================ --}}
@once
@push('head')
<style>
        /* ---- the three quick doors, one to a row ------------------------
           Shaped like the Hub's module tiles, because they do the same job:
           a tinted icon you recognise before you read, a name, and a line
           saying why you would tap it. Across a phone in a single strip
           there was room for none of that. ---- */
        /* --- Global and Quick Tools: one heading over the four doors ---
           Folds with a grid row rather than max-height, so the panel is
           exactly as tall as what is in it and the animation has a real end
           to reach. */
        .qa-panel { border: 1px solid var(--color-gray-200); border-radius: 1rem;
            background: var(--color-white); overflow: hidden; }
        /* The head wears the house green -- the same deep, slowly drifting
           band the app's green buttons and the tip card wear -- so the panel
           stands out from the white tiles and cards around it; it sat there
           in white on white and was easy to scroll past. White words on it,
           the icon in a pale bubble, no line along the foot (the list below
           keeps its own breathing room instead, so Global Notes does not
           sit on the band). By night the band goes a shade deeper and the
           words stay light. */
        .qa-panel-head { display: flex; align-items: center; gap: .7rem; width: 100%;
            text-align: left; padding: .7rem .8rem; cursor: pointer; border: 0; color: #fff;
            --sw-1: #2f5219; --sw-2: #4a7c2a; --sw-3: #6b9f3d;
            background-image: linear-gradient(120deg, var(--sw-1), var(--sw-2) 28%, var(--sw-3) 52%, var(--sw-2) 76%, var(--sw-1));
            background-size: 220% 100%; animation: gradSweep 11s ease-in-out infinite alternate;
            transition: filter .28s cubic-bezier(.22,1,.36,1); }
        .qa-panel-head:hover { filter: brightness(1.06); }
        .qa-panel-ico { width: 2.4rem; height: 2.4rem; border-radius: .7rem; flex: none;
            display: inline-flex; align-items: center; justify-content: center;
            /* No tile behind the icon (the owner's call): the toolbox sits
               straight on the green band. */
            background: transparent; color: #cfe6b8; box-shadow: none; }
        .qa-panel-ico svg { width: 1.25rem; height: 1.25rem; }
        .qa-panel-txt { min-width: 0; flex: 1 1 auto; }
        .qa-panel-txt b { display: block; font-size: .9rem; font-weight: 800; color: #fff; }
        /* Wraps like the Stash card's line under it, so the two folded heads
           stand the same height (the owner's call, 2026-10-07). */
        .qa-panel-txt i { display: block; font-style: normal; font-size: .75rem; color: rgb(255 255 255 / .82); }
        .qa-panel-chev { width: 1.1rem; height: 1.1rem; flex: none; color: rgb(255 255 255 / .9);
            transition: transform .28s cubic-bezier(.22,1,.36,1); }
        .qa-panel { border-color: var(--color-brand-200); }
        html.dark .qa-panel { border-color: #2b3a1c; }
        html.dark .qa-panel-head { --sw-1: #1f3512; --sw-2: #2f5219; --sw-3: #4a7c2a; color: #e8efe1; }
        html.dark .qa-panel-txt b { color: #f1f6ea; }
        html.dark .qa-panel-txt i { color: rgb(232 239 225 / .78); }
        .qa-panel.is-folded .qa-panel-chev { transform: rotate(-90deg); }
        .qa-panel-fold { display: grid; grid-template-rows: 1fr; opacity: 1;
            transition: grid-template-rows .42s cubic-bezier(.22,1,.36,1), opacity .32s ease; }
        .qa-panel.is-folded .qa-panel-fold { grid-template-rows: 0fr; opacity: 0; }
        .qa-panel-fold > div { min-height: 0; overflow: hidden; }
        .qa-panel .qa-stack { padding: .55rem; }
        /* Inside the panel the tiles are rows of a list, not cards on a page. */
        .qa-panel .qa-tile { border-color: var(--color-gray-100); }
        @media (prefers-reduced-motion: reduce) {
            .qa-panel-fold, .qa-panel-chev { transition: none; }
            .qa-panel-head { animation: none; }
        }

        .qa-stack { display: grid; gap: .5rem; }
        /* No box (2026-11-30): the groups sit straight on the page. */
        .qa-panel.is-flat { border: 0; border-radius: 0; background: none; overflow: visible; }
        .qa-panel.is-flat .qa-stack { padding: 0; gap: .25rem; }
        .qa-panel.is-flat .qa-tile { border-color: var(--color-gray-200); background: var(--color-white); }
        html.dark .qa-panel.is-flat .qa-tile { border-color: #263320; background: #141b10; }
        .qa-panel.is-flat .qa-group { padding-left: .15rem; padding-right: .15rem; }
        @media (hover: hover) { .qa-panel.is-flat .qa-group:hover { background: transparent; } }
        /* Each group in its own frame (2026-11-30, the owner: "make borders for each grouping ... gradient animated"):
           a two pixel border of the group's own colours drifting slowly round, on a card the tiles sit inside. The
           border is a masked layer, so the card itself stays plain white (or the night's green). */
        .qa-panel.is-flat .qa-stack { gap: .9rem; }
        .qa-panel.is-flat .qa-sub { position: relative; isolation: isolate; border-radius: 1.35rem; padding: .15rem .65rem .75rem;
            background: var(--color-white); box-shadow: 0 14px 30px -28px rgb(20 33 12 / .35);
            --g1: #6b9f3d; --g2: #f5c518; --g3: #2f9e7a; animation: qaFrameIn .55s cubic-bezier(.22,1,.36,1) both; }
        /* Quiet on purpose (2026-11-30, the owner: "subtle and not too high contrast ... a simple feel only"): soft
           colours close to each other, a thin line, and a slow drift that goes and comes back. */
        .qa-panel.is-flat .qa-sub::before { content: ''; position: absolute; inset: 0; z-index: -1; border-radius: inherit; padding: 1.5px; pointer-events: none;
            background: linear-gradient(115deg, var(--g1), var(--g2), var(--g3), var(--g2), var(--g1));
            background-size: 250% 250%; animation: qaFrameFlow 22s ease-in-out infinite alternate; opacity: .9;
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite: xor;
            mask: linear-gradient(#000 0 0) content-box exclude, linear-gradient(#000 0 0); }
        .qa-panel.is-flat .qa-sub { --g1: #d4e6c0; --g2: #eef3df; --g3: #cfe3d6; --gb: #eef5e6; --gi: #4a7c2a; }
        .qa-panel.is-flat .qa-sub[data-sub="today"] { --g1: #f0dc9c; --g2: #f7efd2; --g3: #dfe9c4; --gb: #fbf3d9; --gi: #a87b00; }
        .qa-panel.is-flat .qa-sub[data-sub="plan"] { --g1: #c8d2f2; --g2: #e6eefb; --g3: #d2e6d8; --gb: #edf1fc; --gi: #4c65e0; }
        .qa-panel.is-flat .qa-sub[data-sub="grow"] { --g1: #c6e2b0; --g2: #ebf4dc; --g3: #c4e3da; --gb: #edf6e5; --gi: #3d7a2a; }
        .qa-panel.is-flat .qa-sub[data-sub="harvest"] { --g1: #efd3a8; --g2: #f8ecd6; --g3: #e8dcc0; --gb: #fbf1e2; --gi: #b45f06; }
        .qa-panel.is-flat .qa-sub[data-sub="records"] { --g1: #dcd2f3; --g2: #f3e8f1; --g3: #d3dbf2; --gb: #f3effb; --gi: #6d4fc8; }
        html.dark .qa-panel.is-flat .qa-sub::before { opacity: .28; }
        .qa-panel.is-flat .qa-sub:nth-child(2) { animation-delay: .05s; } .qa-panel.is-flat .qa-sub:nth-child(3) { animation-delay: .1s; }
        .qa-panel.is-flat .qa-sub:nth-child(4) { animation-delay: .15s; } .qa-panel.is-flat .qa-sub:nth-child(5) { animation-delay: .2s; }
        .qa-panel.is-flat .qa-sub .qa-tile { background: #fbfcf9; border-color: var(--color-gray-100); }
        @keyframes qaFrameFlow { to { background-position: 300% 50%; } }
        @keyframes qaFrameIn { from { opacity: 0; transform: translateY(6px); } }
        html.dark .qa-panel.is-flat .qa-sub { background: #121a0e; box-shadow: none; }
        html.dark .qa-panel.is-flat .qa-sub .qa-tile { background: #18220f; border-color: #26331b; }
        @media (prefers-reduced-motion: reduce) { .qa-panel.is-flat .qa-sub, .qa-panel.is-flat .qa-sub::before { animation: none; } }
        html.sm-still .qa-panel.is-flat .qa-sub::before { animation: none; }
        /* The heading's badge wears the same colours, the icon white on them. */
        .qa-panel.is-flat .qa-group-dot { width: 2rem; height: 2rem; border-radius: .7rem; color: var(--gi); background: var(--gb); }
        .qa-panel.is-flat .qa-group-dot svg { width: 1.15rem; height: 1.15rem; }
        html.dark .qa-panel.is-flat .qa-group-dot { color: #d9e7c8; background: #1f2a17; }
        .qa-panel.is-flat .qa-group { padding-top: .8rem; padding-bottom: .6rem; }
        .qa-panel.is-flat .qa-group b { font-size: .8rem; color: var(--color-gray-800); }
        html.dark .qa-panel.is-flat .qa-group b { color: #e3ecd8; }
        /* A number on an icon's corner: work waiting, or news not read yet. */
        .qa-tile .qa-ico { position: relative; }
        .qa-badge { position: absolute; top: -.4rem; right: -.5rem; min-width: 1.3rem; height: 1.3rem; padding: 0 .32rem; border-radius: 999px;
            display: inline-grid; place-items: center; font-size: .7rem; font-weight: 800; line-height: 1; color: #fff; background: #e11d48;
            box-shadow: 0 0 0 2px var(--color-white); animation: qaBadgeIn .45s cubic-bezier(.22,1,.36,1) both;
            transition: transform .3s cubic-bezier(.22,1,.36,1), opacity .3s ease; }
        .qa-badge.is-gone { transform: scale(0); opacity: 0; }
        .qa-badge[hidden] { display: none; }
        html.dark .qa-badge { box-shadow: 0 0 0 2px #141b10; }
        @keyframes qaBadgeIn { from { transform: scale(0); opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { .qa-badge { animation: none; transition: none; } }
        .qa-tile .qa-ico.is-face { padding: 0; overflow: visible; background: #fdf3c4; }
        .qa-tile .qa-ico.is-face img.qa-face { width: 100% !important; height: 100% !important; border-radius: inherit; object-fit: cover; }
        button.qa-tile { font: inherit; }
        .qa-cd { display: block; animation: qaSpin 5s linear infinite; animation-play-state: paused; filter: drop-shadow(0 3px 4px rgb(15 23 42 / .18)); }
        .qa-panel.is-grid .qa-tile .qa-ico svg.qa-cd { width: 2.55rem; height: 2.55rem; }
        @media (max-width: 559.98px) { .qa-panel.is-grid .qa-tile .qa-ico svg.qa-cd { width: 3.1rem; height: 3.1rem; } }
        .qa-tile .qa-ico.is-cd { background: #f1effb; }
        html.dark .qa-tile .qa-ico.is-cd { background: #221d33; }
        .qa-tile.is-playing .qa-cd { animation-play-state: running; }
        @keyframes qaSpin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .qa-cd { animation: none; } }
        .qa-tile { display: flex; align-items: center; gap: .7rem; width: 100%; text-align: left;
            padding: .7rem .8rem; border-radius: .9rem; cursor: pointer; text-decoration: none;
            background: var(--color-white); border: 1px solid var(--color-gray-200);
            transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1),
                border-color .28s cubic-bezier(.22,1,.36,1); }
        @media (hover: hover) {.qa-tile:hover { transform: translateY(-1px); box-shadow: 0 10px 24px -16px rgb(0 0 0 / .5); } }
        .qa-tile .qa-ico { width: 2.6rem; height: 2.6rem; border-radius: .75rem; flex: none;
            display: inline-flex; align-items: center; justify-content: center; }
        .qa-tile .qa-ico svg { width: 1.3rem; height: 1.3rem; }
        .qa-tile .qa-txt { display: flex; flex-direction: column; gap: .1rem; min-width: 0; flex: 1 1 auto; }
        .qa-tile .qa-txt b { font-size: .88rem; font-weight: 800; color: var(--color-gray-900); line-height: 1.25; }
        .qa-tile .qa-txt i { font-style: normal; font-size: .72rem; font-weight: 500; line-height: 1.4;
            color: var(--color-gray-500); }
        /* The Anee tag (2026-10-12): on the tools Anee runs, and a lighter
           "+ Anee" on the ones where she can be asked inside. */
        .qa-anee { display: inline-flex; align-items: center; gap: .22rem; margin-left: .4rem; padding: .08rem .45rem .08rem .12rem; border-radius: 999px;
            font-size: .62rem; font-weight: 800; letter-spacing: .03em; line-height: 1.2; vertical-align: .12em; white-space: nowrap;
            color: #4d3800; background: linear-gradient(115deg, #fde68a, #f5c518); box-shadow: 0 2px 6px -3px rgb(180 130 0 / .7);
            position: relative; overflow: hidden; }
        .qa-anee img { width: .95rem; height: .95rem; border-radius: 999px; background: #fff; object-fit: cover; flex: none; }
        .qa-anee::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 35%, rgb(255 255 255 / .65) 50%, transparent 65%);
            transform: translateX(-120%); animation: qaAneeShine 4.5s ease-in-out infinite; animation-delay: var(--qa-d, 0s); }
        @keyframes qaAneeShine { 0%, 70% { transform: translateX(-120%); } 85%, 100% { transform: translateX(120%); } }
        .qa-anee.is-soft { color: #7a5600; background: #fff8dc; box-shadow: inset 0 0 0 1px #f2d16b; }
        .qa-anee.is-soft::after { display: none; }
        html.dark .qa-anee.is-soft { color: #f5d34a; background: rgb(245 197 24 / .1); box-shadow: inset 0 0 0 1px rgb(245 197 24 / .45); }
        @media (prefers-reduced-motion: reduce) { .qa-anee::after { animation: none; display: none; } }
        /* The three groups (2026-10-12): a heading that folds its tiles away, smoothly, and remembers. */
        .qa-sub { display: grid; }
        .qa-group { display: flex; flex-wrap: wrap; align-items: center; gap: .2rem .5rem; width: 100%; padding: .7rem .45rem .55rem; border-radius: .8rem;
            text-align: left; background: none; border: 0; cursor: pointer; animation: qaGroupIn .4s cubic-bezier(.22,1,.36,1) both;
            transition: background-color .28s cubic-bezier(.22,1,.36,1); }
        .qa-group.is-first { padding-top: .35rem; }
        @media (hover: hover) { .qa-group:hover { background: var(--color-gray-50); } html.dark .qa-group:hover { background: #1a2114; } }
        .qa-group:focus-visible { outline: 2px solid var(--color-brand-500); outline-offset: 2px; }
        .qa-group-chev { margin-left: auto; width: 1rem; height: 1rem; flex: none; color: var(--color-gray-400); transition: transform .38s cubic-bezier(.22,1,.36,1); }
        .qa-sub.is-folded .qa-group-chev { transform: rotate(-90deg); }
        .qa-sub-fold { display: grid; grid-template-rows: 1fr; opacity: 1; transition: grid-template-rows .4s cubic-bezier(.22,1,.36,1), opacity .3s ease; }
        .qa-sub.is-folded .qa-sub-fold { grid-template-rows: 0fr; opacity: 0; }
        /* A little room inside the fold, so a tile's hover lift is not clipped. */
        .qa-sub-in { min-height: 0; overflow: hidden; display: grid; gap: .5rem; padding: .15rem .2rem .3rem; margin: 0 -.2rem; }
        .qa-sub-in { transition: padding .4s cubic-bezier(.22,1,.36,1); }
        .qa-sub.is-folded .qa-sub-in { padding-top: 0; padding-bottom: 0; visibility: hidden; transition: padding .4s cubic-bezier(.22,1,.36,1), visibility 0s linear .4s; }
        @media (prefers-reduced-motion: reduce) { .qa-sub-fold, .qa-group-chev, .qa-group { transition: none; } }
        .qa-group .qa-anee { margin-left: 0; vertical-align: 0; }
        .qa-group b + .qa-anee { margin-left: .1rem; }
        /* A tool with Anee inside wears a small + Anee tag after its name. */
        .qa-txt .qa-anee.is-mini { margin-left: .35rem; padding: .02rem .38rem .02rem .1rem; font-size: .6rem; vertical-align: .08rem; }
        .qa-txt .qa-anee.is-mini img { width: .8rem; height: .8rem; }
        .qa-group b { font-size: .72rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--color-gray-600); }
        .qa-group i { flex-basis: 100%; font-style: normal; font-size: .72rem; line-height: 1.4; color: var(--color-gray-400); }
        .qa-group-dot { display: inline-grid; place-items: center; width: 1.35rem; height: 1.35rem; border-radius: 999px; color: var(--color-gray-500); background: var(--color-gray-100); }
        .qa-group-dot svg { width: .8rem; height: .8rem; }
        html.dark .qa-group b { color: #b7c9a3; } html.dark .qa-group i { color: #7f9270; }
        html.dark .qa-group-dot { background: #22301a; color: #a5c97e; }
        @keyframes qaGroupIn { from { opacity: 0; transform: translateY(4px); } }
        @media (prefers-reduced-motion: reduce) { .qa-group { animation: none; } }
        .qa-go { width: .95rem; height: .95rem; flex: none; color: var(--color-gray-300);
            transition: transform .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
        @media (hover: hover) {.qa-tile:hover .qa-go { transform: translateX(2px); } }
        @media (hover: hover) {.qa-notes:hover { border-color: #f0dcae; } .qa-notes:hover .qa-go { color: #b45309; } }
        /* Global Lots: how many lots are due for their six month check. */
        .qa-lots-old { display: inline-flex; align-items: center; gap: .2rem; margin-left: .4rem; padding: .05rem .45rem; border-radius: 999px; vertical-align: .1em;
            font-size: .68rem; font-weight: 800; color: #92400e; background: #fef3c7; }
        .qa-lots-old svg { width: .75rem; height: .75rem; }
        html.dark .qa-lots-old { color: #fcd34d; background: #3a2a0c; }
        @media (hover: hover) {.qa-gallery:hover { border-color: #c7dbf5; } .qa-gallery:hover .qa-go { color: #1d4ed8; } }
        @media (hover: hover) {.qa-cap:hover { border-color: #cfe3b8; } .qa-cap:hover .qa-go { color: #3d6823; } }
        @media (hover: hover) {.qa-rec:hover { border-color: #f3c4c4; } .qa-rec:hover .qa-go { color: #b91c1c; } }
        /* A tile is a door, not a choice: nothing lingers on it after a click
           or a tap. Keyboard users still see where they are. */
        .qa-tile:focus { outline: none; }
        .qa-tile:focus:not(:focus-visible) { box-shadow: none; transform: none; }
        .qa-tile:focus-visible { outline: 2px solid var(--color-brand-500); outline-offset: 2px; }
        html.dark .qa-tile { background: #151b12; border-color: #2b3a1c; }
        html.dark .qa-tile .qa-txt b { color: #e8efe1; }
        html.dark .qa-tile .qa-txt i { color: #93a684; }
        @media (prefers-reduced-motion: reduce) { .qa-tile, .qa-go { transition: none; } }

        /* The hues the three doors are told apart by, and the icon plate
           they sit on. Kept out of .qa-tile so the colour of a door and the
           shape of one stay separate things. */
        .qa-ico { border-radius: .75rem; }
        .qa-notes .qa-ico { background: #fdf6e6; color: #b45309; }
        .qa-gallery .qa-ico { background: #eaf1fd; color: #1d4ed8; }
        .qa-cap .qa-ico { background: #eef6e6; color: #3d6823; }
        .qa-wtp .qa-ico { background: #eef2fd; color: #4c65e0; }
        .qa-wtp:hover { border-color: #c7d2f5; } .qa-wtp:hover .qa-go { color: #4c65e0; }
        html.dark .qa-wtp .qa-ico { background: rgb(76 101 224 / .22); color: #a5b6f2; }
        .qa-rec .qa-ico { background: #fdecec; color: #b91c1c; }
        .qa-build .qa-ico { background: #fff4e5; color: #c2410c; }
        .qa-build:hover { border-color: #cfe3bd; } .qa-build:hover .qa-go { color: #3d6823; }
        html.dark .qa-build .qa-ico { background: rgb(194 65 12 / .22); color: #fdba74; }
        /* The phonebook had no plate of its own and sat bare in the list. */
        .qa-contacts .qa-ico { background: #fdeef4; color: #be185d; }
        @media (hover: hover) {.qa-contacts:hover { border-color: #f5c9dc; } .qa-contacts:hover .qa-go { color: #be185d; } }
        html.dark .qa-contacts .qa-ico { background: rgb(190 24 93 / .22); color: #f9a8d4; }
        .qa-cmp .qa-ico { background: #f3effd; color: #6d28d9; }
        @media (hover: hover) {.qa-cmp:hover { border-color: #d9ccf7; } .qa-cmp:hover .qa-go { color: #6d28d9; } }
        html.dark .qa-cmp .qa-ico { background: rgb(109 40 217 / .24); color: #c4b5fd; }
        .qa-maps .qa-ico { background: #eef6e6; color: #3d6823; }
        @media (hover: hover) {.qa-maps:hover { border-color: #cfe3b8; } .qa-maps:hover .qa-go { color: #3d6823; } }
        html.dark .qa-maps .qa-ico { background: rgb(107 159 61 / .2); }
        .qa-draw .qa-ico { background: #fff4e5; color: #c2410c; }
        @media (hover: hover) {.qa-draw:hover { border-color: #f5d3b3; } .qa-draw:hover .qa-go { color: #c2410c; } }
        html.dark .qa-draw .qa-ico { background: rgb(194 65 12 / .2); }
        .qa-tags .qa-ico { background: #e7f6f1; color: #0f766e; }
        .qa-workers .qa-ico { background: #eaf4fb; color: #1e4b6b; }
        @media (hover: hover) {.qa-workers:hover { border-color: #c6e0f2; } .qa-workers:hover .qa-go { color: #1e4b6b; } }
        html.dark .qa-workers .qa-ico { background: rgb(30 75 107 / .3); }
        @media (hover: hover) {.qa-tags:hover { border-color: #bfe5d8; } .qa-tags:hover .qa-go { color: #0f766e; } }
        html.dark .qa-tags .qa-ico { background: rgb(15 118 110 / .24); color: #7dd3c0; }
        .qa-trash .qa-ico { background: #fdecec; color: #b91c1c; }
        @media (hover: hover) {.qa-trash:hover { border-color: #f6c9c9; } .qa-trash:hover .qa-go { color: #b91c1c; } }
        html.dark .qa-trash .qa-ico { background: rgb(185 28 28 / .22); color: #fca5a5; }
        .qa-trash-n { display: inline-flex; align-items: center; margin-left: .4rem; font-size: .66rem; font-weight: 900; border-radius: 999px;
            padding: .08rem .45rem; vertical-align: middle; color: #b91c1c; background: #fee2e2; }
        html.dark .qa-trash-n { color: #fecaca; background: rgb(185 28 28 / .3); }
        html.dark .qa-notes .qa-ico { background: rgb(180 83 9 / .18); color: #e0b457; }
        html.dark .qa-gallery .qa-ico { background: rgb(29 78 216 / .22); color: #9fc0f5; }
        html.dark .qa-cap .qa-ico { background: rgb(61 104 35 / .25); color: #a5c97e; }
        html.dark .qa-rec .qa-ico { background: rgb(185 28 28 / .2); color: #f0a3a3; }

        /* ---- The launcher (2026-11-25, the owner: the dashboard "easier to understand") ----
           Thirty tools as long rows, each with two or three lines under its name, made this panel seven phone
           screens tall and buried the day's work under it. Now they stand as a grid of icons with their names,
           three to a row on a phone and four on a wider screen, like the apps on a phone's home screen. What a
           tool does is the tile's tooltip on a computer. (Each tile carried a Preview button and a Taglish tag
           until 2026-11-28, when the owner took both off to make the grid cleaner: a locked tool now opens its film
           with a button to upgrade instead, see the end of this file.) Anee's tag becomes her face in the top right corner: gold where she
           does the work, pale where you can ask her inside. */
        .qa-panel.is-grid .qa-sub-in { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .45rem; }
        @media (min-width: 560px) { .qa-panel.is-grid .qa-sub-in { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (min-width: 1200px) { .qa-panel.is-grid .qa-sub-in { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        .qa-panel.is-grid .qa-tile { position: relative; flex-direction: column; justify-content: flex-start; gap: .45rem;
            min-height: 6.6rem; padding: 1.55rem .35rem .65rem; text-align: center; }
        .qa-panel.is-grid .qa-tile .qa-ico { width: 2.9rem; height: 2.9rem; border-radius: .9rem; }
        .qa-panel.is-grid .qa-tile .qa-ico img { width: 1.7rem !important; height: 1.7rem !important; }
        .qa-panel.is-grid .qa-tile .qa-ico svg { width: 1.45rem; height: 1.45rem; }
        .qa-panel.is-grid .qa-tile .qa-txt { flex: 1 1 auto; align-items: center; width: 100%; gap: 0; }
        .qa-panel.is-grid .qa-tile .qa-txt > b { font-size: .76rem; line-height: 1.22; overflow-wrap: anywhere; hyphens: auto; }
        .qa-panel.is-grid .qa-tile .qa-txt > i { display: none; }
        .qa-panel.is-grid .qa-tile .qa-go { display: none; }
        .qa-panel.is-grid .qa-tile .qa-anee.is-mini { position: absolute; top: .4rem; right: .4rem; margin: 0; padding: .14rem; gap: 0;
            font-size: 0; letter-spacing: 0; vertical-align: 0; }
        .qa-panel.is-grid .qa-tile .qa-anee.is-mini img { width: 1.1rem; height: 1.1rem; }
        .qa-panel.is-grid .qa-tile .tl-lock { position: absolute; top: 3.4rem; left: calc(50% + .95rem); margin: 0; transform: scale(.85); }
        .qa-panel.is-grid .qa-tile .qa-trash-n, .qa-panel.is-grid .qa-tile .qa-lots-old { margin-left: .25rem; }
        @media (hover: hover) { .qa-panel.is-grid .qa-tile:hover { transform: translateY(-2px); } }
        /* A phone (2026-11-29, the owner: "make the icon in mobile for each feature bigger"): three to a row leaves
           room for a plate a third larger, so the icon is what the eye finds first, like a phone's home screen. */
        @media (max-width: 559.98px) {
            .qa-panel.is-grid .qa-tile { min-height: 8rem; gap: .5rem; }
            .qa-panel.is-grid .qa-tile .qa-ico { width: 3.75rem; height: 3.75rem; border-radius: 1.1rem; }
            .qa-panel.is-grid .qa-tile .qa-ico img { width: 2.4rem !important; height: 2.4rem !important; }
            .qa-panel.is-grid .qa-tile .qa-ico svg { width: 2rem; height: 2rem; }
            .qa-panel.is-grid .qa-tile .tl-lock { top: 4.2rem; left: calc(50% + 1.35rem); }
        }
</style>
@endpush
@endonce

        {{-- Three doors, one to a row. They were a squeezed strip of three
             across a phone, where every word fell to an ellipsis and none of
             them said what the thing was for. Given a row each they can be
             what the Hub's tiles are: an icon you recognise, a name, and a
             line saying why you would tap it. --}}
        {{-- Folded behind one heading: this page is a list of seasons, and
             four full-width doors above it pushed the list off a phone
             screen. The choice is remembered per farm, because whether these
             are useful depends on how somebody works, not on which visit it
             is. --}}
        @php
            /* The worker's home screen tools (2026-10-22): the owner switches tiles off per login
               (App\Support\WorkerTools); always on outside somebody else's farm. A group whose
               tiles are all off is not drawn, so no empty heading is left behind. */
            $qOn = fn (string $k) => \App\Support\WorkerContext::canUseTool($k);
            $qAnyOn = fn (array $keys) => collect($keys)->contains(fn ($k) => $qOn($k));
            $qMayCompare = \App\Support\WorkerContext::canView() && \App\Support\WorkerContext::canUseModule('reports') && $qOn('compare');
            $qFhKeys = array_values(array_diff(array_keys(\App\Http\Controllers\FieldHelperController::TOOLS), ['landprep']));
            /* The quick doors file into a season, so they follow each season's own switch (access is set
               per cropping schedule, 2026-10-22): the tile shows when any season allows it, and its picker
               offers only those seasons. Everything, for an owner. */
            $qSeasonsWith = function (string $m) use ($allSchedules) {
                $ids = \App\Support\WorkerContext::seasonIdsWith($m, 'edit');

                return $ids === null ? $allSchedules : $allSchedules->filter(fn ($s) => in_array((int) $s->id, $ids, true))->values();
            };
            $qCamSeasons = $qSeasonsWith('camera');
            $qVidSeasons = $qSeasonsWith('video');
            $qVoiceSeasons = $qSeasonsWith('voice');
            $qQuickAny = $qCamSeasons->isNotEmpty() || $qVidSeasons->isNotEmpty() || $qVoiceSeasons->isNotEmpty();
            $qShowAnee = $qAnyOn(['wtp', 'whatp', 'vary', 'proto', 'sat', 'landprep']);
            $qShowInside = $qMayCompare || $qAnyOn(array_merge(['sky', 'heatmap', 'pb', 'npk', 'lcc', 'bilad', 'hatian', 'market', 'seedcalc', 'htp'], $qFhKeys));
            $qShowRecords = ! \App\Support\WorkerContext::inWorkerContext() || $qQuickAny
                || $qAnyOn(['notes', 'gallery', 'farmlots', 'maps', 'draw', 'contacts', 'tags']);
            // Nothing to show (every tool switched off for this login): no panel at all.
            $qShowPanel = $qShowAnee || $qShowInside || $qShowRecords;
        @endphp
        @if ($qShowPanel)
        {{-- No box around the tools (2026-11-30, the owner: "do not contain the global and quick tools into a container
             then sub containers"): the groups of icons stand on the page, each under its own heading. --}}
        <section class="qa-panel is-grid is-flat" id="globalTools" aria-label="Tools">
        <div class="qa-stack">
            {{-- Its twin: the notes hub gathers the words, this gathers the
                 pictures. Looking for a photo is remembering a picture, not a
                 season, so it does not ask which one first. --}}
            {{-- On Libre these two stay in the row, wearing a lock where the
                 chevron sat — the tap opens the upgrade sheet, not the page. --}}
            @php
                // The Anee tag: "Anee" where she does the work, "+ Anee" where she can be asked inside.
                $qAneeFace = \App\Models\AiSetting::current()->faceUrl();
                $qAnee = fn (bool $soft = false, int $i = 0) => '<span class="qa-anee' . ($soft ? ' is-soft' : '') . '" style="--qa-d:' . ($i * 0.35) . 's" title="'
                    . ($soft ? 'You can ask Anee inside this tool' : 'Anee, the smart farm technician, does this for you') . '"><img src="' . e($qAneeFace) . '" alt="">' . ($soft ? '+ Anee' : 'Anee') . '</span>';
                // The small Anee face in each tile's corner (the gold one where she does the work, the pale one where she can
                // be asked inside) came off on 2026-11-29, the owner: "remove the small anee face icon in the corner of the
                // icons". The group headings still say which group is hers.
                $qPlus = '';
                $qMine = fn (int $i) => '';
            @endphp
            @php $qWtpLocked = ! \App\Support\Tier::farmCan('aiAnalyses'); $qWtpRung = \App\Support\Tier::farmUnlocksAt('aiAnalyses'); $qWtpWith = \App\Support\Tier::withPlan($qWtpRung); @endphp
            {{-- Grouped by the season's stages (2026-11-29, the owner: "change the icon grouping by stage like planning,
                 planting, harvest, etc. then just have misc for the other icons"). It was grouped by Anee (what she does
                 for you, what has her inside, and the farm's records) from 2026-10-12. The worker switches follow the same
                 groups (App\Support\WorkerTools). A group whose tiles are all off is not drawn. --}}
            @php
                $qStage = [
                    'today' => ! empty($qaToday),
                    'plan' => $qAnyOn(['wtp', 'whatp', 'vary', 'varieties', 'proto', 'pb', 'npk', 'market', 'landprep', 'seedcalc', 'htp']),
                    'grow' => $qAnyOn(['sat', 'sky', 'heatmap', 'lcc', 'weeds', 'pests', 'diseases', 'nutrients', 'compat']),
                    'harvest' => $qMayCompare || $qAnyOn(['bilad', 'hatian']),
                    'records' => $qShowRecords,
                ];
                $qFirst = array_key_first(array_filter($qStage));
                $qFhLocked = \App\Support\FieldPack::lockedHere();
                // Shorter names on the tiles (2026-11-30, the owner); the tools keep their full names inside.
                $qShortName = ['weeds' => 'Weed Helper', 'nutrients' => 'Nutrient Deficiency', 'compat' => 'Spray Compatibility'];
            @endphp
            {{-- Today (2026-11-30, the owner): the day's work, Anee, the farm news and the Technician's Blog, each an
                 icon that opens its window, with a number on the corner for work waiting or news not read yet. The
                 dashboard hands the tiles over as $qaToday: [id, name, line, icon html, sheet id, badge, feed key]. --}}
            @if ($qStage['today'])
            <div class="qa-sub" data-sub="today">
            <button type="button" class="qa-group{{ $qFirst === 'today' ? ' is-first' : '' }}" aria-expanded="true">
                <span class="qa-group-dot" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="13" r="4.2" fill="currentColor" fill-opacity=".28"/><path d="M11 4.5v1.6M11 19.9v1.6M2.5 13h1.6M17.9 13h1.6M5 7l1.1 1.1M15.9 17.9 17 19M5 19l1.1-1.1"/><path d="M18.5 3.5l.7 1.6 1.6.7-1.6.7-.7 1.6-.7-1.6-1.6-.7 1.6-.7z" fill="currentColor"/></svg></span>
                <b>Today</b>
                <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                <i>What needs you today, and what is new.</i>
            </button>
            <div class="qa-sub-fold"><div class="qa-sub-in">
            @foreach ($qaToday as $qt)
                @include('partials.qa-dash-tile', ['qt' => $qt])
            @endforeach
            </div></div></div>
            @endif
            @if ($qStage['plan'])
            <div class="qa-sub" data-sub="plan">
            <button type="button" class="qa-group{{ $qFirst === 'plan' ? ' is-first' : '' }}" aria-expanded="true">
                <span class="qa-group-dot" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4.5" width="14" height="16.5" rx="2.6" fill="currentColor" fill-opacity=".2"/><path d="M9 4.5V3.6c0-.6.5-1.1 1.1-1.1h3.8c.6 0 1.1.5 1.1 1.1v.9"/><path d="M8.6 11.2l1.5 1.5 2.7-2.9M8.6 16.3h6.8"/></svg></span>
                <b>Planning</b>
                <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                <i>Decide what, when and how to plant.</i>
            </button>
            <div class="qa-sub-fold"><div class="qa-sub-in">
            @if ($qOn('wtp'))
            <a href="{{ route('wtp.page') }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="The When to Plant analysis comes with {{ $qWtpWith }}. Anee reads your town's climate and the El Niño or La Niña outlook to find your safest time to plant." @endif>
                <span class="qa-ico"><img src="{{ asset('images/appointment.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>When to Plant{!! $qMine(0) !!}</b>
                    <i>Find the best time to plant your crop, based on your location, past weather, climate and the forecast.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif
            @if ($qOn('whatp'))
            <a href="{{ route('whatp.page') }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="The What to Plant analysis comes with {{ $qWtpWith }}. Anee looks at your location, the season's forecast and your soil to suggest the best crop." @endif>
                <span class="qa-ico"><img src="{{ asset('images/plant.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>What to Plant{!! $qMine(1) !!}</b>
                    <i>Find the best crop to plant in your area, based on climate, the forecast, past weather, season, soil and water supply.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif
            {{-- The third: which variety, searched on the web and ranked by
                 the farmer's own priorities. --}}
            @if ($qOn('vary'))
            <a href="{{ route('vary.page') }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="Variety Ranking comes with {{ $qWtpWith }}. Anee studies the newest {{ \App\Support\Region::ph() ? 'Philippine' : 'local' }} varieties and hybrids and ranks them for your soil, weather and priorities." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/biotechnology.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>Variety Ranking{!! $qMine(2) !!}</b>
                    <i>Not sure which variety to plant? Anee finds and ranks the best varieties for your location, weather, climate, season, soil and water supply.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif
            {{-- The farm tools, in the same group (2026-10-14, the owner). --}}
        {{-- Field helpers (2026-10-07): the public site's weed control helper
             and pest and disease finders, as small modules of their own. --}}
        
        @foreach (\App\Http\Controllers\FieldHelperController::TOOLS as $fhKey => [$fhName, $fhLead, $fhIcon])
            @continue($fhKey !== 'varieties' || ! $qOn($fhKey))
            <a href="{{ route('fh.page', $fhKey) }}" class="qa-tile qa-build"
               @if ($qFhLocked) data-field-pack @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/' . $fhIcon . '.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qFhLocked ? 'tl-dim' : '' }}">
                    <b>{{ $qShortName[$fhKey] ?? $fhName }}</b>
                    <i>{{ $fhLead }}.</i>
                </span>
                @if ($qFhLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
        @endforeach
            
            {{-- The fourth: the whole season written out by growth stage --
                 bags, sprays, water, watch-list -- for one field. --}}
            @if ($qOn('proto'))
            <a href="{{ route('proto.page') }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="The Crop Protocol Analysis comes with {{ $qWtpWith }}. Anee writes your season stage by stage: which fertilizer and when, the sprays to have ready, the water, and the pests and weeds to watch." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/checklist.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>Crop Protocol{!! $qMine(3) !!}</b>
                    <i>Get a recommended protocol for your crop variety, stage by stage, based on your location, weather, soil, climate and water supply.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif

        @if ($qOn('pb'))
        <a href="{{ route('pb.page') }}" class="qa-tile qa-build">
            <span class="qa-ico"><img src="{{ asset('images/icons/bricks.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
            <span class="qa-txt">
                <b>Protocol Builder{!! $qPlus !!}</b>
                <i>Write your own protocol ahead of time and save it. Turn it into a new cropping schedule later, or ask Anee to check it for problems and strong points.</i>
            </span>
            <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        @endif
        {{-- NPK Plus (2026-10-07): the free fertilizer calculator; Anee's
             reading of a plan is the paid step inside it. --}}
        {{-- From Libre + Anee up (2026-10-17, the owner). --}}
        @php $qNpkLocked = ! \App\Support\Tier::farmCan('npkPlus'); $qNpkRung = \App\Support\Tier::farmUnlocksAt('npkPlus'); @endphp
        @if ($qOn('npk'))
        <a href="{{ route('npk.page') }}" class="qa-tile qa-build"
           @if ($qNpkLocked) data-tier-lock="{{ $qNpkRung }}" data-lock-say="The NPK Plus calculator comes with {{ \App\Support\Tier::withPlan($qNpkRung) }}. Add up every nutrient in your fertilizer plan and see if it is enough for your crop and the yield you want." @endif>
            <span class="qa-ico"><img src="{{ asset('images/icons/npk.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt {{ $qNpkLocked ? 'tl-dim' : '' }}">
                <b>NPK Plus Calculator{!! $qPlus !!}</b>
                <i>Add up every nutrient in your fertilizer plan, as the element and the oxide, and see if it is enough for your crop and what yield it can feed.</i>
            </span>
            @if ($qNpkLocked)
                <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
            @else
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            @endif
        </a>
        @endif
        {{-- Market Price Forecast (2026-10-27, the owner): when to sell, from the crop's prices and the imports that moved them. --}}
        @if ($qOn('market'))
        @php $qMarketLocked = ! \App\Support\Tier::farmCan('marketPrices'); $qMarketRung = \App\Support\Tier::farmUnlocksAt('marketPrices'); @endphp
        <a href="{{ route('market.page') }}" class="qa-tile qa-build"
           @if ($qMarketLocked) data-tier-lock="{{ $qMarketRung }}" data-lock-say="The Market Price Forecast comes with {{ \App\Support\Tier::withPlan($qMarketRung) }}. See the months your crop sells highest before you plant and before you sell." @endif>
            <span class="qa-ico"><img src="{{ asset('images/icons/market-forecast.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt {{ $qMarketLocked ? 'tl-dim' : '' }}">
                <b>Market Price Forecast</b>
                <i>Pick your crop and where you sell. See its price these years, the forecast for this year and next, the best months to sell, and what imports did to it.</i>
            </span>
            @if ($qMarketLocked)
                <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
            @else
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            @endif
        </a>
        @endif
            
            {{-- Land Prep (2026-10-14, the owner): Anee plans the land preparation
                 of every lot from PhilRice practice, the soil, the weather and the
                 crew, so it is hers to do. --}}
            @php $qLpRoute = \Illuminate\Support\Facades\Route::has('landprep.page') ? route('landprep.page') : route('fh.page', 'landprep'); @endphp
            @if ($qOn('landprep'))
            <a href="{{ $qLpRoute }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="The Land Prep Planner comes with {{ $qWtpWith }}. Anee plans every step of getting your lots ready, dated back from planting, around the weather and your crew." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/land-prep.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>Land Prep Planner{!! $qMine(5) !!}</b>
                    <i>Every step of getting your lots ready, dated back from planting day, fitted to your soil, the weather and your workers.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif

            
        {{-- Seed Count and Distance (2026-10-19, the owner): the seeds for a spacing, or the spacing for the seeds. --}}
        @if ($qOn('seedcalc'))
        @php $qSeedcalcLocked = ! \App\Support\Tier::farmCan('seedCount'); $qSeedcalcRung = \App\Support\Tier::farmUnlocksAt('seedCount'); @endphp
        <a href="{{ route('seedcalc.page') }}" class="qa-tile qa-build"
           @if ($qSeedcalcLocked) data-tier-lock="{{ $qSeedcalcRung }}" data-lock-say="The Seed Count and Distance Calculator comes with {{ \App\Support\Tier::withPlan($qSeedcalcRung) }}. Buy the right amount of seed for the stand you want." @endif>
            <span class="qa-ico"><img src="{{ asset('images/icons/seed-count.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt {{ $qSeedcalcLocked ? 'tl-dim' : '' }}">
                <b>Seed Spacing Calculator</b>
                <i>Play with the distance between rows and plants, and see the seeds you need, the plants that will stand and the harvest they can carry. Or start from your seeds and see the spacing.</i>
            </span>
            @if ($qSeedcalcLocked)
                <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
            @else
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            @endif
        </a>
        @endif
        {{-- How to Plant (2026-10-19, the owner): how traditional farmers plant each crop, step by step, and into the Protocol Builder. --}}
        @if (\Illuminate\Support\Facades\Route::has('htp.page') && $qOn('htp'))
        @php $qHtpLocked = ! \App\Support\Tier::farmCan('howToPlant'); $qHtpRung = \App\Support\Tier::farmUnlocksAt('howToPlant'); @endphp
        <a href="{{ route('htp.page') }}" class="qa-tile qa-build"
           @if ($qHtpLocked) data-tier-lock="{{ $qHtpRung }}" data-lock-say="How to Plant comes with {{ \App\Support\Tier::withPlan($qHtpRung) }}. See how traditional farmers plant every crop, step by step." @endif>
            <span class="qa-ico"><img src="{{ asset('images/icons/how-to-plant.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt {{ $qHtpLocked ? 'tl-dim' : '' }}">
                <b>How to Plant</b>
                <i>How traditional farmers plant every crop, step by step with the days, a video where there is one, and what to change for a higher yield. Send it to your Protocol Builder.</i>
            </span>
            @if ($qHtpLocked)
                <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
            @else
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            @endif
        </a>
        @endif
            </div></div></div>
            @endif
            @if ($qStage['grow'])
            <div class="qa-sub" data-sub="grow">
            <button type="button" class="qa-group{{ $qFirst === 'grow' ? ' is-first' : '' }}" aria-expanded="true">
                <span class="qa-group-dot" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20v-8"/><path d="M12 12c0-4 2.8-6.6 7-6.6 0 4.1-2.8 6.6-7 6.6z" fill="currentColor" fill-opacity=".3"/><path d="M12 14.2c0-3.1-2.3-5.2-5.6-5.2 0 3.2 2.3 5.2 5.6 5.2z" fill="currentColor" fill-opacity=".3"/><path d="M5 20.5h14"/></svg></span>
                <b>Growing and crop care</b>
                <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                <i>Keep your crop healthy until harvest.</i>
            </button>
            <div class="qa-sub-fold"><div class="qa-sub-in">
            {{-- Satellite Analysis (2026-10-07): a drawn field read from
                 Sentinel-2 and Sentinel-1, then by Anee. --}}
            @if ($qOn('sat'))
            <a href="{{ route('sat.page') }}" class="qa-tile qa-wtp"
               @if ($qWtpLocked) data-tier-lock="{{ $qWtpRung }}" data-lock-say="Satellite Analysis comes with {{ $qWtpWith }}. Draw your field and Anee reads the newest satellite pictures and radar for crop health, weak spots and threats." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/satellite.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qWtpLocked ? 'tl-dim' : '' }}">
                    <b>Satellite Analysis{!! $qMine(4) !!}</b>
                    <i>Draw your field and see its health from space: greenness, weak spots, radar through clouds, threats and soil.</i>
                </span>
                @if ($qWtpLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif

            {{-- Satellite Weather (2026-10-07): clouds, rain and typhoon
                 tracks over the farm; included in the plan since 2026-11-18
                 (no week pass), Anee's reading priced on its own. --}}
            {{-- From Libre + Anee up (2026-10-17, the owner). --}}
            @php $qSkyLocked = ! \App\Support\Tier::farmCan('skyWeather'); $qSkyRung = \App\Support\Tier::farmUnlocksAt('skyWeather'); @endphp
            @if ($qOn('sky'))
            <a href="{{ route('sky.page') }}" class="qa-tile qa-wtp"
               @if ($qSkyLocked) data-tier-lock="{{ $qSkyRung }}" data-lock-say="Satellite Weather comes with {{ \App\Support\Tier::withPlan($qSkyRung) }}. Watch the clouds, rain and typhoon paths over your farm and ask Anee what they mean for your lot." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/storm.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qSkyLocked ? 'tl-dim' : '' }}">
                    <b>Satellite Weather{!! $qPlus !!}</b>
                    <i>Watch clouds, rain and typhoon paths over your farm, see where the rain is headed, and ask Anee what it means for your lot. Included in your plan.</i>
                </span>
                @if ($qSkyLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif
            {{-- Heat Map Forecast (2026-11-17, the owner): the week's heat painted around a lot, played day by day,
                 and a guide for each day. Libre + Anee and up, no credits. --}}
            @if (\Illuminate\Support\Facades\Route::has('heatmap.page') && $qOn('heatmap'))
            @php $qHeatLocked = ! \App\Support\Tier::farmCan('heatMap'); $qHeatRung = \App\Support\Tier::farmUnlocksAt('heatMap'); @endphp
            <a href="{{ route('heatmap.page') }}" class="qa-tile qa-wtp"
               @if ($qHeatLocked) data-tier-lock="{{ $qHeatRung }}" data-lock-say="The Heat Map Forecast comes with {{ \App\Support\Tier::withPlan($qHeatRung) }}. See the week's heat over your lot on the map, and the best days and hours for the farm's work." @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/heat-map.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qHeatLocked ? 'tl-dim' : '' }}">
                    <b>Heat Map Forecast</b>
                    <i>See the week's heat over your lot on the map, the best days and hours to plant, spray, fertilize, work and dry, and the year there month by month.</i>
                </span>
                @if ($qHeatLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif
        {{-- The LCC Checker (2026-10-14): the leaf color chart read free from
             the farmer's own chart, or by Anee from leaf photos for credits. --}}
        @if ($qOn('lcc'))
        <a href="{{ route('lcc.page') }}" class="qa-tile qa-build">
            <span class="qa-ico"><img src="{{ asset('images/icons/leaf-color.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt">
                <b>LCC Checker{!! $qPlus !!}</b>
                <i>Rice only. Is it time for nitrogen? Photograph your rice leaves and Anee reads their color, or tap your own leaf color chart, and see how much urea your area needs.</i>
            </span>
            <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        @endif
        
        @foreach (\App\Http\Controllers\FieldHelperController::TOOLS as $fhKey => [$fhName, $fhLead, $fhIcon])
            @continue(in_array($fhKey, ['landprep', 'varieties'], true) || ! $qOn($fhKey))
            <a href="{{ route('fh.page', $fhKey) }}" class="qa-tile qa-build"
               @if ($qFhLocked) data-field-pack @endif>
                <span class="qa-ico"><img src="{{ asset('images/icons/' . $fhIcon . '.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qFhLocked ? 'tl-dim' : '' }}">
                    <b>{{ $qShortName[$fhKey] ?? $fhName }}</b>
                    <i>{{ $fhLead }}.</i>
                </span>
                @if ($qFhLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
        @endforeach
            
            </div></div></div>
            @endif
            @if ($qStage['harvest'])
            <div class="qa-sub" data-sub="harvest">
            <button type="button" class="qa-group{{ $qFirst === 'harvest' ? ' is-first' : '' }}" aria-expanded="true">
                <span class="qa-group-dot" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21.5V8"/><path d="M12 8c-1.7-.8-2.4-2.4-2-4.2 1.7.6 2.5 2.2 2 4.2zM12 8c1.7-.8 2.4-2.4 2-4.2-1.7.6-2.5 2.2-2 4.2z" fill="currentColor" fill-opacity=".35"/><path d="M12 12.5c-2-.6-3.1-2.2-2.9-4.2 2 .5 3.1 2.1 2.9 4.2zM12 12.5c2-.6 3.1-2.2 2.9-4.2-2 .5-3.1 2.1-2.9 4.2z" fill="currentColor" fill-opacity=".35"/><path d="M12 17c-2.2-.5-3.4-2.1-3.3-4.2 2.2.4 3.4 2 3.3 4.2zM12 17c2.2-.5 3.4-2.1 3.3-4.2-2.2.4-3.4 2-3.3 4.2z" fill="currentColor" fill-opacity=".35"/></svg></span>
                <b>Harvest and selling</b>
                <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                <i>Sell well and share the harvest fairly.</i>
            </button>
            <div class="qa-sub-fold"><div class="qa-sub-in">
        {{-- Benta o Bilad (2026-10-19, the owner): sell the harvest wet, or dry it first? --}}
        @if ($qOn('bilad'))
        <a href="{{ route('bilad.page') }}" class="qa-tile qa-build">
            <span class="qa-ico"><img src="{{ asset('images/icons/benta-bilad.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt">
                <b>Benta o Bilad Calculator</b>
                <i>Sell your palay wet, or dry it first? Put in your sacks, the harvester, the drying and both prices, and see which leaves you more money.</i>
            </span>
            <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        @endif
        {{-- Hatian (2026-10-26, the owner): the harvest shared fairly with the farm manager. --}}
        @if ($qOn('hatian'))
        <a href="{{ route('hatian.page') }}" class="qa-tile qa-build">
            <span class="qa-ico"><img src="{{ asset('images/icons/hatian.svg') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
            <span class="qa-txt">
                <b>Hatian Calculator</b>
                <i>Share the harvest fairly with your farm manager. Give a percent, sacks or kilos, paid in sacks or in money, keep sacks for your home food, and see what each of you gets.</i>
            </span>
            <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
        @endif
            {{-- Compare Reports: two saved reports side by side, any season
                 against any other. Gated as CompareController::gate() gates
                 it -- the farm's plan first (reportsAll), then a worker's
                 Reports grant. A worker the farm keeps out of Reports does
                 not see a door that only refuses. --}}
            @if ($qMayCompare)
                @php $qCmpLocked = ! \App\Support\Tier::farmCan('reportsAll'); $qCmpRung = \App\Support\Tier::farmUnlocksAt('reportsAll'); @endphp
                <a href="{{ route('compare.page') }}" class="qa-tile qa-cmp"
                   @if ($qCmpLocked) data-tier-lock="{{ $qCmpRung }}" data-lock-say="{{ \App\Support\Tier::say($qCmpRung, 'Compare Reports comes with {plan}. See any two saved reports side by side, like this season against the last.') }}" @endif>
                    <span class="qa-ico"><img src="{{ asset('images/icons/ab-testing.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                    <span class="qa-txt {{ $qCmpLocked ? 'tl-dim' : '' }}">
                        <b>Compare Reports{!! $qPlus !!}</b>
                        <i>Put two reports of the same kind side by side, see what changed, and let Anee explain it.</i>
                    </span>
                    @if ($qCmpLocked)
                        <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                    @else
                        <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    @endif
                </a>
            @endif

            </div></div></div>
            @endif
            @if ($qStage['records'])
            <div class="qa-sub" data-sub="records">
            <button type="button" class="qa-group{{ $qFirst === 'records' ? ' is-first' : '' }}" aria-expanded="true">
                <span class="qa-group-dot" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="7" height="7" rx="2" fill="currentColor" fill-opacity=".3"/><rect x="13" y="4" width="7" height="7" rx="2"/><rect x="4" y="13" width="7" height="7" rx="2"/><rect x="13" y="13" width="7" height="7" rx="2" fill="currentColor" fill-opacity=".3"/></svg></span>
                <b>Misc</b>
                <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                <i>Your farm records, quick notes and more.</i>
            </button>
            <div class="qa-sub-fold"><div class="qa-sub-in">

            @if ($qOn('notes'))
            <a href="{{ route('notes.hub') }}" class="qa-tile qa-notes">
                <span class="qa-ico"><img src="{{ asset('images/sticky-note.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Global Notes</b>
                    <i>Every note from all your seasons, in one place.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            @if ($qOn('gallery'))
            <a href="{{ route('gallery.hub') }}" class="qa-tile qa-gallery">
                <span class="qa-ico"><img src="{{ asset('images/gallery.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Global Gallery</b>
                    <i>Every photo, drawing and saved map, in one place.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            {{-- Maps and Draw left the seasons (2026-09-30): a farm's fields do
                 not change with the season, so the maps and drawings of them
                 are the grower's own, and any season can use them. --}}
            {{-- Global Workers (2026-10-12): the farm's own roster, added to any season. --}}
            @php $qGwLocked = ! \App\Support\Tier::farmCan('workers') || \App\Support\WorkerContext::inWorkerContext(); $qGwRung = \App\Support\Tier::farmUnlocksAt('workers'); @endphp
            @unless (\App\Support\WorkerContext::inWorkerContext())
            <a href="{{ route('workers.global') }}" class="qa-tile qa-workers"
               @if ($qGwLocked) data-tier-lock="{{ $qGwRung }}" data-lock-say="Workers come with {{ \App\Support\Tier::withPlan($qGwRung) }}. Keep your crew once and add them to any season, with their pay, skills and days off." @endif>
                <span class="qa-ico"><img src="{{ asset('images/friends.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qGwLocked ? 'tl-dim' : '' }}">
                    <b>Global Workers</b>
                    <i>Your crew in one list: their pay, skills and days off, added to any season in a tap.</i>
                </span>
                @if ($qGwLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endunless
            {{-- Global Lots (2026-10-16, the owner): each lot answered once (its place,
                 size, soil, water and last season) for every analysis. A clock and a
                 count when a lot's answers are six months old. --}}
            @php $qLotsOld = \App\Support\FarmLots::staleCount(\App\Support\WorkerContext::effectiveOwnerId()); @endphp
            @if ($qOn('farmlots'))
            <a href="{{ route('farmlots.index') }}" class="qa-tile qa-lots">
                <span class="qa-ico"><img src="{{ asset('images/treasure-map.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Global Lots @if ($qLotsOld)<span class="qa-lots-old" title="{{ $qLotsOld }} {{ $qLotsOld === 1 ? 'lot is' : 'lots are' }} due for a check"><svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7.5V12l3 2"/></svg>{{ $qLotsOld }}</span>@endif</b>
                    <i>Each lot once: where it is, its size, its soil and water. Every analysis reads it from here.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            {{-- Maps leave Libre (2026-10-12): the tile stays, wearing a lock. An
                 Anee tool since 2026-10-14 (the owner), among the + Anee tools. --}}
            @php $qMapLocked = ! \App\Support\Tier::farmCan('maps'); $qMapRung = \App\Support\Tier::farmUnlocksAt('maps'); @endphp
            @if ($qOn('maps'))
            <a href="{{ route('maps.page') }}" class="qa-tile qa-maps"
               @if ($qMapLocked) data-tier-lock="{{ $qMapRung }}" data-lock-say="Maps come with {{ \App\Support\Tier::withPlan($qMapRung) }}. Draw your lots on the satellite map, measure them and pin what matters." @endif>
                <span class="qa-ico"><img src="{{ asset('images/location-marker.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt {{ $qMapLocked ? 'tl-dim' : '' }}">
                    <b>Maps{!! $qPlus !!}</b>
                    <i>Draw, measure and pin your fields. Save a map and attach it to your lots, activities or notes.</i>
                </span>
                @if ($qMapLocked)
                    <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </a>
            @endif

            @if ($qOn('draw'))
            <a href="{{ route('draw.page') }}" class="qa-tile qa-draw">
                <span class="qa-ico"><img src="{{ asset('images/writting.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Draw</b>
                    <i>Sketch a field layout, a plan, or anything that helps you plan your farm work.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            {{-- The farm's phonebook — every tier, no locks. Workers, tractor
                 rentals, harvesters, buyers: tagged, searchable, one tap away. --}}
            @if ($qOn('contacts'))
            <a href="{{ route('contacts.page') }}" class="qa-tile qa-contacts">
                <span class="qa-ico"><img src="{{ asset('images/list.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Contact List</b>
                    <i>Your farm phonebook: workers, traders, buyers and everyone your farm works with.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            {{-- Every tag in every season and every tool, and what wears it.
                 Open to every plan and every login, as the page is: a worker
                 standing in somebody else's farm is shown their own tags
                 there, and the page says so. --}}
            @if ($qOn('tags'))
            <a href="{{ route('tags.global') }}" class="qa-tile qa-tags">
                <span class="qa-ico"><img src="{{ asset('images/label.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                <span class="qa-txt">
                    <b>Global Tags</b>
                    <i>All your tags from every season and tool, and what each one is on.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endif
            @php
                /* The camera and the recorder are modules the owner grants,
                   and the Hub has always drawn these two tiles only for
                   somebody who holds them. This list did not, so a worker
                   with no recorder still had a Quick Record button here — a
                   door with nothing behind it. */
                $qMayCamera = $qCamSeasons->isNotEmpty();
                $qMayVideo = $qVidSeasons->isNotEmpty();
            @endphp
            @if ($qMayCamera)
                <button type="button" id="quickCaptureBtn" class="qa-tile qa-cap">
                    <span class="qa-ico"><img src="{{ asset('images/camera.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                    <span class="qa-txt">
                        <b>Quick Capture</b>
                        <i>Take a photo of what is in front of you and save it to a season now.</i>
                    </span>
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </button>
            @endif
            @php
                /* The tier's own wall on video, judged by the FARM being
                   worked: a worker rides the owner's plan both ways — they
                   get what the farm bought, and nothing it did not. */
                $qVidLocked = ! \App\Support\Tier::farmCan('videoRecording');
                $qVidRung = \App\Support\Tier::farmUnlocksAt('videoRecording');
            @endphp
            @if ($qMayVideo)
                <button type="button" id="quickRecordBtn" class="qa-tile qa-rec"
                        @if ($qVidLocked) data-tier-lock="{{ $qVidRung }}" data-lock-say="{{ \App\Support\Tier::say($qVidRung, 'Video recording comes with {plan}. Photos and voice notes work on every plan.') }}" @endif>
                    <span class="qa-ico"><img src="{{ asset('images/video-camera-b.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                    <span class="qa-txt {{ $qVidLocked ? 'tl-dim' : '' }}">
                        <b>Quick Record</b>
                        <i>Record a video when a photo is not enough, and explain what you see as you film.</i>
                    </span>
                    @if ($qVidLocked)
                        <span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                    @else
                        <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    @endif
                </button>
            @endif
            {{-- The microphone has its own switch. This tile used to live
                 inside the video block above, so it came and went with a
                 permission that was never about speaking. --}}
            @if ($qVoiceSeasons->isNotEmpty())
                <button type="button" id="quickVoiceBtn" class="qa-tile qa-rec">
                    <span class="qa-ico"><img src="{{ asset('images/voice-recorder.png') }}" alt="" style="width:1.4rem;height:1.4rem;object-fit:contain"></span>
                    <span class="qa-txt">
                        <b>Quick Voice</b>
                        <i>Say what you see and save it as a note. Faster than typing in the field.</i>
                    </span>
                    <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </button>
            @endif
            {{-- The Stash (2026-11-30, the owner: "for the stash, make it as icons under misc"): every shelf of the Anee
                 Knowledgebase (it opens in its own window) and every partner's shelf, one icon each. --}}
            @foreach (\App\Support\Knowledge::SHELVES as $qKk => $qK)
                <button type="button" class="qa-tile qa-build" data-kb-open="{{ $qKk }}">
                    <span class="qa-ico"><img src="{{ asset('images/icons/fertilizer.png') }}" alt="" style="width:1.5rem;height:1.5rem;object-fit:contain"></span>
                    <span class="qa-txt">
                        <b>{{ ['nutrients' => 'Nutrient Guides'][$qKk] ?? ($qK['label'] . ' Guides') }}</b>
                        <i>The Anee Knowledgebase: {{ $qK['about'] }}</i>
                    </span>
                </button>
            @endforeach
            @foreach (\App\Support\Stash::PARTNERS as $qPk => $qP)
                @foreach ($qP['types'] as $qTk => $qT)
                    <a href="{{ route('stash.shelf', [$qPk, $qTk]) }}" class="qa-tile qa-build">
                        <span class="qa-ico"><img src="{{ asset($qP['logo']) }}" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain"></span>
                        <span class="qa-txt">
                            <b>{{ $qP['name'] }} {{ $qT['label'] }}</b>
                            <i>From The Stash: {{ $qP['full'] }}, shared free with anee.io farmers.</i>
                        </span>
                    </a>
                @endforeach
            @endforeach
            {{-- The dashboard's own odds and ends (the album, 2026-11-30). --}}
            @foreach ($qaMisc ?? [] as $qt)
                @include('partials.qa-dash-tile', ['qt' => $qt])
            @endforeach
            {{-- The global Trash (2026-10-23, the owner): what was deleted waits 30 days. Last, after Quick Voice (2026-10-28, the owner).
                 here. The owner's alone, so a worker in the farm does not see it. --}}
            @unless (\App\Support\WorkerContext::inWorkerContext())
            @php $qTrashN = \App\Support\Trash::countFor((int) auth()->id()); @endphp
            <a href="{{ route('trash.page') }}" class="qa-tile qa-trash">
                <span class="qa-ico"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:1.3rem;height:1.3rem"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M5.5 7l1 12a2 2 0 002 1.8h7a2 2 0 002-1.8l1-12M9 7V4.8A.8.8 0 019.8 4h4.4a.8.8 0 01.8.8V7"/></svg></span>
                <span class="qa-txt">
                    <b>Trash @if ($qTrashN)<span class="qa-trash-n">{{ $qTrashN }}</span>@endif</b>
                    <i>What you delete waits here for 30 days. Put it back, or let it go for good.</i>
                </span>
                <svg class="qa-go" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
            @endunless
            </div></div></div>
            @endif
        </div>
        </section>
        @endif
        {{-- The Stash's Anee Knowledgebase opens in its own window (its icons are in Misc). --}}
        @include('partials.knowledge-modal')

    {{-- The season tag picker (which season is chosen in the sheet) and the
         member's own picker (voice notes are global) come along for the
         three quick doors. --}}
    @include('sm.partials.tag-picker', ['schedule' => null])
    @include('partials.user-tags')
    @if ($qCamSeasons->isNotEmpty())
        @include('sm.partials.quick-capture', ['allSchedules' => $qCamSeasons])
    @endif
    @if ($qVidSeasons->isNotEmpty())
        @include('sm.partials.quick-record', ['allSchedules' => $qVidSeasons])
    @endif
    @if ($qVoiceSeasons->isNotEmpty())
        @include('sm.partials.quick-voice', ['allSchedules' => $qVoiceSeasons])
    @endif
    {{-- The field helpers pack's offer, for the locked helper tiles (2026-10-14). --}}
    @if (\App\Support\FieldPack::lockedHere())
        @include('partials.field-pack-offer')
    @endif
    {{-- Quick Record borrows the shared recorder, so the panel needs it. --}}
    @include('community.partials.video-js')

    {{-- A LOCKED TOOL SHOWS WHAT IT DOES (2026-11-28, the owner: "remove the preview button and taglish buttons. if the
         user has no access to it, clicking it will show a modal of the preview and a button to upgrade ... to make
         things cleaner"). The film is the tool's tutorial card (config/tutorials.php), found by the tile's link through
         the tutorials' route map; the card adds the plan it comes with and the way to it. A tool with no film yet keeps
         the upgrade sheet it always opened. An open tool just opens. --}}
    @php
        $qTut = [];
        foreach ((array) config('tutorials.routes', []) as $qRoute => $qKey) {
            if (! \Illuminate\Support\Facades\Route::has($qRoute)) {
                continue;
            }
            $qParams = str_contains($qKey, '{tool}') ? array_keys(\App\Http\Controllers\FieldHelperController::TOOLS) : [null];
            foreach ($qParams as $qP) {
                try {
                    $qTut[parse_url($qP === null ? route($qRoute) : route($qRoute, $qP), PHP_URL_PATH)] = str_replace('{tool}', (string) $qP, $qKey);
                } catch (\Throwable $e) {
                    // A route that needs more than it is given (one protocol's editor) has no tile.
                }
            }
        }
        $qTut += ['#quickCaptureBtn' => 'quick.capture', '#quickRecordBtn' => 'quick.record', '#quickVoiceBtn' => 'quick.voice'];
        $qTutPages = (array) config('tutorials.pages', []);
        $qTut = array_filter($qTut, fn ($k) => isset($qTutPages[$k]));
    @endphp
    @include('partials.tutorial-offer', ['keys' => array_values(array_unique($qTut)), 'auto' => null])
    <script>
    (() => {
        const MAP = @json($qTut);
        // The field helpers lock by their own switch, not a tier key; this is the plan that opens them.
        const FIELD = @json(['rung' => \App\Support\FieldPack::PLAN, 'say' => 'The field helpers come with ' . \App\Support\Tier::planName(\App\Support\FieldPack::PLAN) . '.']);
        const items = () => (window.ANEE_TUTORIALS && window.ANEE_TUTORIALS.items) || {};
        const keyOf = (t) => {
            if (t.id && MAP['#' + t.id]) return MAP['#' + t.id];
            const h = t.getAttribute('href');
            if (!h) return null;
            try { return MAP[new URL(h, location.href).pathname] || null; } catch (_) { return null; }
        };
        /* Caught on the window, before the app's own lock handler (the upgrade sheet) and the field helpers' offer,
           and before the tile's link. */
        window.addEventListener('click', (e) => {
            const t = e.target.closest && e.target.closest('#globalTools .qa-tile');
            if (!t) return;
            const rung = t.dataset.tierLock || (t.hasAttribute('data-field-pack') ? FIELD.rung : null);
            if (!rung) return;
            const key = keyOf(t);
            if (!key || !items()[key] || !window.aneeTutorial) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            window.aneeTutorial.preview(key, { rung, say: t.dataset.lockSay || FIELD.say });
        }, true);
    })();
    </script>

    {{-- Whether the tools panel is open. Kept per farm beside the folds this
         page already remembers, so a worker standing in somebody else's farm
         does not inherit the owner's choice. --}}
    <script>
    (function globalToolsFold() {
        const panel = document.getElementById('globalTools');
        const head = document.getElementById('globalToolsHead');   // gone since the box went (2026-11-30)
        if (!panel) return;

        const KEY = 'smToolsFolded:' + @json(\App\Support\WorkerContext::effectiveOwnerId());
        const paint = (folded) => {
            panel.classList.toggle('is-folded', folded);
            head.setAttribute('aria-expanded', folded ? 'false' : 'true');
        };

        // Painted before the first frame where possible; the class only
        // changes a grid row, so there is nothing to flash.
        let folded = false;
        try { folded = localStorage.getItem(KEY) === '1'; } catch (_) {}
        if (head) paint(folded);

        head?.addEventListener('click', () => {
            folded = !panel.classList.contains('is-folded');
            paint(folded);
            try { localStorage.setItem(KEY, folded ? '1' : '0'); } catch (_) {}
        });

        // A tile that presses something else on the page (How It Works presses the tour's own card, 2026-11-30).
        panel.addEventListener('click', (e) => {
            const t = e.target.closest('[data-press]');
            if (!t) return;
            e.preventDefault();
            document.getElementById(t.dataset.press)?.click();
        });

        // Each group folds on its own heading, and is remembered the same way.
        panel.querySelectorAll('.qa-sub').forEach((sub) => {
            const btn = sub.querySelector('.qa-group');
            const subKey = KEY + ':' + sub.dataset.sub;
            const set = (f) => { sub.classList.toggle('is-folded', f); btn.setAttribute('aria-expanded', f ? 'false' : 'true'); };
            try { set(localStorage.getItem(subKey) === '1'); } catch (_) { set(false); }
            btn.addEventListener('click', () => {
                const f = !sub.classList.contains('is-folded');
                set(f);
                try { localStorage.setItem(subKey, f ? '1' : '0'); } catch (_) {}
            });
        });

        // In the grid a tile shows its name only; the line that says what it does becomes its tooltip, and
        // what a screen reader hears beside the name (2026-11-25).
        panel.querySelectorAll('.qa-tile').forEach((t) => {
            const say = t.querySelector('.qa-txt > i');
            const words = say ? say.textContent.trim() : '';
            if (!words) return;
            if (!t.title) t.title = words;
            t.setAttribute('aria-description', words);
        });

        // A tile opens a module; it is never "selected". Drop the focus a
        // press leaves on it, and again when the page comes back from the
        // module (a cached page returns with the same tile still focused).
        const dropFocus = () => { const a = document.activeElement; if (a && a.classList && a.classList.contains('qa-tile')) a.blur(); };
        panel.addEventListener('pointerup', (e) => { if (e.target.closest('.qa-tile')) setTimeout(dropFocus, 0); });
        panel.addEventListener('click', (e) => { if (e.target.closest('.qa-tile')) setTimeout(dropFocus, 0); });
        window.addEventListener('pageshow', dropFocus);
    })();
    </script>
