{{-- The look of the icon tiles in framed groups (the dashboard's tools, 2026-11-25 to 11-30), shared since 2026-12-01
     with a season's page (sm/hub), which wears the same groups. Pushed once into the head, whoever includes it. --}}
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
        .qa-equipment .qa-ico { background: #e4f0fa; color: #1f5f8f; }
        @media (hover: hover) {.qa-equipment:hover { border-color: #bcd7ee; } .qa-equipment:hover .qa-go { color: #1f5f8f; } }
        html.dark .qa-equipment .qa-ico { background: rgb(31 95 143 / .3); }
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
