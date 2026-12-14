@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')
@section('help-key', 'home')
@section('page-subtitle', 'Your farm at a glance')

{{-- Reuse the shared community design system so the avatars / hues on this
     page match the plaza exactly (extend the partial, don't reinvent). --}}
@push('head')
@include('community.partials.plaza-css')
<style>
    /* The page + rail shell (mirrors the wall page): everything under the
       greeting is the main column -- the tiles, the tip, today's seasons,
       the tools, Anee, the co-farmer feed -- and AI + discussions ride a
       sticky rail beside it on wide screens, folding under it on
       tablet/mobile. */
    .dash-shell { display: grid; grid-template-columns: 1fr; gap: 1.25rem; align-items: start; }
    @media (min-width: 1024px) {
        .dash-shell { grid-template-columns: minmax(0, 1fr) 20rem; }
        .dash-side { position: sticky; top: 5rem; }
    }
    /* The calendar beside "My Cropping Schedules". Its own bubble, because
       a drawing with a ground line in it needs a horizon to stand on and a
       heading does not have one. */
    .dash-sched-cal { width: 1.9rem; height: 1.9rem; border-radius: .55rem;
        overflow: hidden; background: var(--color-brand-50); }
    html.dark .dash-sched-cal { background: rgb(107 159 61 / .16); }

    /* The forecast panel: a tinted, drifting box rather than a row of
       emoji on the card's own white. The tint is today's sky said in
       colour and is held under a fifth of an alpha, because the numbers
       have to stay louder than the mood. */
    .dash-wx-panel { padding: .6rem .7rem .5rem; }
    .dash-wx-place { font-size: .688rem; font-weight: 700; color: var(--color-gray-600);
        margin-bottom: .4rem; }
    .dash-wx-place b { font-weight: 800; color: var(--color-gray-800); }
    .dash-wx-asof { font-weight: 600; color: var(--color-gray-400); }
    html.dark .dash-wx-asof { color: #8a9a80; }
    .dash-wx-art { display: flex; align-items: center; justify-content: center;
        height: 2.7rem; margin: .2rem 0; }
    .dash-wx-advice { font-size: .656rem; line-height: 1.5; color: var(--color-gray-600);
        margin-top: .5rem; padding-top: .45rem;
        border-top: 1px dashed rgb(148 163 184 / .35); }
    html.dark .dash-wx-place { color: #b7c2ad; }
    html.dark .dash-wx-place b { color: #e8efe1; }
    html.dark .dash-wx-advice { color: #b7c2ad; border-top-color: rgb(148 163 184 / .2); }

    /* Weather: shimmering skeleton while it loads, then the forecast fades up. */
    :root { --wx-sk1: #edf0f3; --wx-sk2: #dfe4ea; }
    html.dark { --wx-sk1: #1b2417; --wx-sk2: #27331d; }
    .wx-loading { margin-top: .5rem; padding-top: .5rem; border-top: 1px solid var(--color-gray-100); }
    html.dark .wx-loading { border-color: #2b3a1c; }
    .wx-skel { background: linear-gradient(90deg, var(--wx-sk1) 25%, var(--wx-sk2) 50%, var(--wx-sk1) 75%);
        background-size: 200% 100%; border-radius: .5rem; animation: wxShimmer 1.3s linear infinite; }
    .wx-skel-line { height: .72rem; width: 45%; border-radius: 999px; margin-bottom: .55rem; }
    .wx-skel-row { display: flex; gap: .3rem; }
    .wx-skel-cell { flex: 1 1 0; height: 3.7rem; }
    @keyframes wxShimmer { from { background-position: 200% 0; } to { background-position: -200% 0; } }
    .dash-wx.wx-ready > * { animation: wxReveal .45s cubic-bezier(.22, 1, .36, 1) both; }
    @keyframes wxReveal { from { opacity: 0; transform: translateY(7px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) {
        .wx-skel { animation: none; opacity: .6; }
        .dash-wx.wx-ready > * { animation: none; }
    }
    /* "Today" weather cell — no box, just green text (the theme doesn't remap
       the green ramp, so both modes are set explicitly here). */
    .wx-today-label { color: #15803d; }
    html.dark .wx-today-label { color: #86efac; }

    /* ---- the greeting and the account's numbers, in the same calm
       language as the schedules shelf: a white card, one green hairline,
       the hour drawn rather than shouted. ---- */
    /* A column for the hour, a column for the words.
     *
     * As a wrapping flex row the badge took a whole line of its own on a
     * phone, with the greeting under it and the plan chip adrift on a third
     * line at the far right — three ragged rows for two facts. A grid keeps
     * the badge beside what it belongs to at every width, and lets the chip
     * fall in under the words rather than off to the side of nothing. */
    /* The padding is held in variables because the cover band has to bleed
       back out through it to the card's own edges, and it changes on a
       phone — one place to read it from, so the two can never disagree. */
    /* The greeting stands on the house green, moving.
       Not a flat panel: the gradient is oversized and rides the same slow
       gradSweep tide every accent in this app is on, so the colour under the
       words drifts the way weather does rather than sitting there. */
    .dash-hero { display: grid; grid-template-columns: auto minmax(0, 1fr);
        align-items: center; gap: .55rem .95rem;
        --dh-px: 1.35rem; --dh-py: 1.25rem;
        padding: var(--dh-py) var(--dh-px); border-radius: 1.1rem; position: relative; overflow: hidden;
        background-image: linear-gradient(118deg, #f2f8ec, #e2f0d2 22%, #cfe6b6 46%, #e8f4dc 66%, #dceecb 84%, #f2f8ec);
        background-size: 260% 100%;
        animation: gradSweep 14s ease-in-out infinite alternate;
        border: 0; border-radius: 1.35rem; }
    @media (prefers-reduced-motion: reduce) { .dash-hero { animation: none; } }
    /* The same quiet frame the groups of icons wear (2026-11-30, the owner: "put that as well in the hero
       container"): a thin border of soft colours drifting slowly, drawn on a masked layer above the card. */
    .dash-hero::after { content: ''; position: absolute; inset: 0; z-index: 4; border-radius: inherit; padding: 1.5px; pointer-events: none;
        background: linear-gradient(115deg, #cfe3b8, #f0dc9c, #d6e8cd, #f0dc9c, #cfe3b8); background-size: 250% 250%;
        animation: dashFrameFlow 22s ease-in-out infinite alternate; opacity: .95;
        -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite: xor;
        mask: linear-gradient(#000 0 0) content-box exclude, linear-gradient(#000 0 0); }
    @keyframes dashFrameFlow { to { background-position: 300% 50%; } }
    html.dark .dash-hero::after { opacity: .3; }
    @media (prefers-reduced-motion: reduce) { .dash-hero::after { animation: none; } }
    html.sm-still .dash-hero::after { animation: none; }
    /* Held until the forecast has answered.
       Only the greeting is held — the card keeps its place in the layout, so
       nothing below it moves when it arrives. It is uncovered either way: a
       forecast that fails, or one that never comes back, gets the greeting
       the clock alone would have given it, rather than a page with a hole
       where somebody's name should be. */
    /* ---- Meet the technician ------------------------------------------
       One card, three things: who she is, ten seconds of her saying so, and
       the way in. Built as a card rather than dropped into the wall's stream
       so it reads as the app talking, not as a post. */
    .dash-anee { border-radius: 1.1rem; padding: 1rem; overflow: hidden;
        border: 1px solid #cfe0b8; position: relative;
        background-image: linear-gradient(118deg, #f4f9ee, #e6f2d9 26%, #d6ebc0 52%, #eaf5de 74%, #f4f9ee);
        background-size: 260% 100%;
        animation: gradSweep 16s ease-in-out infinite alternate; }
    @media (prefers-reduced-motion: reduce) { .dash-anee { animation: none; } }
    /* When-to-plant: its own card beside Anee's, not a row inside it. */
    .dash-wtp-card { margin-top: .85rem; }
    .dash-wtp { display: flex; align-items: center; gap: .8rem;
        padding: .8rem .9rem; border-radius: .9rem; border: 1px solid #cfe3b8;
        background: linear-gradient(115deg, #f3f8ec, #eef6e6);
        transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .dash-wtp:hover { transform: translateY(-1px); box-shadow: 0 10px 24px -16px rgb(0 0 0 / .45); }
    .dash-wtp-ic { font-size: 1.5rem; flex: none; }
    .dash-wtp b { display: block; font-size: .9rem; font-weight: 800; color: #2d5016; }
    .dash-wtp i { display: block; font-style: normal; font-size: .74rem; line-height: 1.5; color: #4b5f3a; }
    .dash-wtp-go { width: 1rem; height: 1rem; flex: none; color: #6b9f3d; }
    html.dark .dash-wtp { background: linear-gradient(115deg, #1c2913, #182112); border-color: #2b3a1c; }
    html.dark .dash-wtp b { color: #cfe6b8; }
    html.dark .dash-wtp i { color: #93a684; }
    @media (prefers-reduced-motion: reduce) { .dash-wtp { transition: none; } }
    html.dark .dash-anee { border-color: #2b3a1c;
        background-image: linear-gradient(118deg, #18200f, #1d2a13 26%, #24301a 52%, #1d2a13 74%, #18200f); }

    .dash-anee-say { display: flex; align-items: center; gap: .8rem; margin-bottom: .85rem; }
    .dash-anee-face { width: 3.5rem; height: 3.5rem; flex: none; border-radius: 999px;
        object-fit: cover; border: 2px solid var(--color-white);
        box-shadow: 0 2px 10px -4px rgb(0 0 0 / .35); }
    html.dark .dash-anee-face { border-color: #2b3a1c; }
    .dash-anee-h { font-family: var(--font-heading); font-size: 1.15rem; font-weight: 800;
        color: #24380f; line-height: 1.15; letter-spacing: -.01em; }
    html.dark .dash-anee-h { color: #e8efe1; }
    .dash-anee-p { font-size: .8rem; line-height: 1.5; color: #4c6b33; margin-top: .15rem; }
    html.dark .dash-anee-p { color: #a8bd93; }

    /* The film keeps the clip's own shape, so nothing is cropped off her. */
    .dash-anee-film { position: relative; border-radius: .9rem; overflow: hidden;
        aspect-ratio: 16 / 9; background: #0d1408;
        box-shadow: 0 10px 26px -18px rgb(0 0 0 / .8); }
    .dash-anee-vid { width: 100%; height: 100%; display: block; object-fit: cover; }

    /* The play control is ours until the first press; after that the video's
       own controls take over, because a second set of them over a playing
       clip is a thing to fight with. */
    /* The whole still is the button and the dot sits in the bottom-left,
       which on her closing frame is rice rather than her face. The reach is
       the whole film because it is the only control there is: tap to start,
       tap to stop, and nothing else on the picture at any point. */
    .dash-anee-play { position: absolute; inset: 0; display: flex; align-items: flex-end;
        justify-content: flex-start; padding: .7rem; border: 0; cursor: pointer;
        background: rgb(9 14 6 / .14);
        transition: background .28s cubic-bezier(.22, 1, .36, 1); }
    .dash-anee-play:hover { background: rgb(9 14 6 / .05); }
    .dash-anee-playdot { display: flex; align-items: center; justify-content: center;
        width: 2.8rem; height: 2.8rem; border-radius: 999px;
        background: var(--color-brand-600); color: #fff;
        box-shadow: 0 6px 18px -6px rgb(0 0 0 / .6), 0 0 0 .32rem rgb(255 255 255 / .22);
        transition: transform .28s cubic-bezier(.22, 1, .36, 1),
                    opacity .28s cubic-bezier(.22, 1, .36, 1); }
    .dash-anee-play:hover .dash-anee-playdot { transform: scale(1.06); }
    .dash-anee-playdot svg { width: 1.2rem; height: 1.2rem; margin-left: .13rem; }
    /* Playing: the tint and the dot go, the button stays. Not
       pointer-events:none — with no player underneath, this press IS pause. */
    .dash-anee-film.is-playing .dash-anee-play { background: transparent; }
    .dash-anee-film.is-playing .dash-anee-playdot { opacity: 0; transform: scale(.86); }
    @media (prefers-reduced-motion: reduce) {
        .dash-anee-play, .dash-anee-playdot { transition: none; }
    }

    /* The colour and the drift come from .sweep-fill.sweep-green in the
       layout — the one place four buttons on three pages read it from, so
       they cannot drift apart in the code while drifting together on the
       screen. This adds only the shape. */
    .dash-anee-go { display: flex; align-items: center; justify-content: center;
        margin-top: .85rem; padding: .72rem 1rem; border-radius: .85rem;
        font-size: .92rem; font-weight: 800; letter-spacing: .01em; text-decoration: none;
        box-shadow: 0 6px 16px -10px rgb(0 0 0 / .8);
        transition: transform .28s cubic-bezier(.22, 1, .36, 1); }
    .dash-anee-go:hover { transform: translateY(-1px); }
    @media (prefers-reduced-motion: reduce) {
        .dash-anee-go { transition: none; }
        .dash-anee-go:hover { transform: none; }
    }

    /* Wide: the words and the way in on the left, the film on the right —
       the button stays above the fold rather than below ten seconds of video. */
    @media (min-width: 48rem) {
        .dash-anee { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
            gap: 1rem 1.25rem; align-items: center; padding: 1.15rem 1.25rem; }
        .dash-anee-say { grid-column: 1; margin-bottom: 0; align-self: end; }
        .dash-anee-go { grid-column: 1; margin-top: 0; align-self: start; }
        .dash-anee-film { grid-column: 2; grid-row: 1 / span 2; }
    }

    /* Waiting on the forecast, out loud.
       The greeting is held until the sky has been checked — otherwise it says
       "Magandang umaga" and corrects itself to "Mabagyong umaga" a second
       later, in front of somebody who has already read it. But an empty card
       for that second is its own kind of wrong, so the card stays and says
       what it is doing. The wait ends on every path: answered, refused, or
       three and a half seconds gone. */
    .dash-hero-load { position: absolute; inset: 0; z-index: 3;
        display: flex; align-items: center; justify-content: center; gap: .6rem;
        background: inherit; opacity: 0; pointer-events: none;
        font-size: .84rem; font-weight: 800; color: #4c6b33;
        transition: opacity .34s cubic-bezier(.22, 1, .36, 1); }
    html.dark .dash-hero-load { color: #a8bd93; }
    .dash-hero.is-waiting .dash-hero-load { opacity: 1; }
    /* Three seeds, dropping in turn. Small, because this is a card saying
       "one moment", not a page saying "something is wrong". */
    .dash-hero-load i { width: .5rem; height: .5rem; border-radius: 999px;
        background: currentColor; display: inline-block;
        animation: heroSeed 1.05s ease-in-out infinite; }
    .dash-hero-load i:nth-child(2) { animation-delay: .14s; }
    .dash-hero-load i:nth-child(3) { animation-delay: .28s; }
    @keyframes heroSeed {
        0%, 70%, 100% { transform: translateY(0); opacity: .38; }
        35% { transform: translateY(-.32rem); opacity: 1; }
    }
    /* What the card says once it knows, and does not say before. */
    .dash-hero-mark, .dash-hero-body, .dash-hero-state {
        transition: opacity .34s cubic-bezier(.22, 1, .36, 1); }
    .dash-hero.is-waiting .dash-hero-mark,
    .dash-hero.is-waiting .dash-hero-body,
    .dash-hero.is-waiting .dash-hero-state { opacity: 0; }
    @media (prefers-reduced-motion: reduce) {
        .dash-hero-load, .dash-hero-load i,
        .dash-hero-mark, .dash-hero-body, .dash-hero-state { transition: none; animation: none; }
    }
    .dash-hero-mark { grid-column: 1; grid-row: 1 / -1; align-self: center;
        width: 3rem; height: 3rem; border-radius: 999px; flex-shrink: 0;
        display: inline-flex; align-items: center; justify-content: center;
        /* The circle is the window frame: the scene runs to its edges and is
           cut by it, rather than being a small glyph floating in a tint. */
        overflow: hidden; }
    .tod-svg { width: 100%; height: 100%; display: block; }
    .dash-hero-body { grid-column: 2; min-width: 0; }
    /* The scene paints its own sky, so the tints these classes used to carry
       would only show through the corners the circle already cuts off. They
       stay as hooks — the markup and a future scene may want them. */
    .dash-hero-h { font-family: var(--font-heading); font-size: 1.3rem; font-weight: 800;
        color: #24380f; line-height: 1.2; letter-spacing: -.01em; }
    .dash-hero-p { font-size: .82rem; color: #4c6b33; margin-top: .2rem; }
    /* Enough air that the greeting reads as a welcome rather than a header. */
    .dash-hero-mark { width: 3.35rem; height: 3.35rem; }

    /* ---- The sky, moving ------------------------------------------------
       Every part is a group with one animation on it. Nothing is scripted,
       and everything stops when stillness is asked for — a scene that keeps
       turning behind somebody who has said no to motion is the one place a
       nice idea becomes a rude one. */
    .tod-rays { transform-origin: 28px 34px; animation: todSpin 26s linear infinite; }
    .tod-rays-fast { transform-origin: 28px 24px; animation-duration: 18s; }
    /* Dawn: the sun comes up, and the light warms as it does. */
    .tod-rise { animation: todRise 7s ease-in-out infinite alternate; }
    @keyframes todRise { from { transform: translateY(3.5px); } to { transform: translateY(-1px); } }
    @keyframes todSpin { to { transform: rotate(360deg); } }
    /* Clouds cross and come round again. The two at night run at different
       speeds, which is the whole of the depth. */
    .tod-cloud-a { animation: todDrift 15s linear infinite; }
    .tod-cloud-n1 { animation: todDrift 19s linear infinite; }
    .tod-cloud-n2 { animation: todDrift 27s linear infinite; animation-delay: -9s; }
    @keyframes todDrift { from { transform: translateX(-24px); } to { transform: translateX(60px); } }
    .tod-moon { transform-origin: 30px 24px; animation: todBreathe 6s ease-in-out infinite; }
    @keyframes todBreathe { 0%, 100% { opacity: .96; } 50% { opacity: 1; } }
    .tod-star { animation: todTwinkle 3.4s ease-in-out infinite; }
    .tod-s2 { animation-delay: .8s; } .tod-s3 { animation-delay: 1.6s; } .tod-s4 { animation-delay: 2.4s; }
    @keyframes todTwinkle { 0%, 100% { opacity: .28; } 50% { opacity: 1; } }
    .tod-bird { animation: todFly 11s linear infinite; }
    @keyframes todFly { from { transform: translate(-14px, 4px); } to { transform: translate(48px, -6px); } }
    @media (prefers-reduced-motion: reduce) {
        .tod-rays, .tod-rise, .tod-cloud, .tod-moon, .tod-star, .tod-bird { animation: none !important; }
    }
    /* The hour's badge floats — a slow bob, the way the sun hangs in the
       sky rather than sits on a shelf. */
    .dash-hero-mark { animation: heroBob 3.8s ease-in-out infinite alternate; }
    /* A weather scene fills the same circle the hour's did — the mark is a
       window onto the sky either way, and the frame does not change. */
    .dash-hero-mark.is-weather .wx-sky { width: 100%; height: 100%; }
    @keyframes heroBob { from { transform: translateY(2px); } to { transform: translateY(-3px); } }
    @media (prefers-reduced-motion: reduce) { .dash-hero-mark { animation: none; } }
    .dash-hero-warn { display: inline-flex; align-items: center; gap: .3rem; margin-top: .35rem;
        font-size: .78rem; font-weight: 700; color: #b45309; }
    .dash-hero-warn svg { width: .85rem; height: .85rem; }
    /* Under the words on a phone, beside them once there is room. */
    .dash-hero-state { grid-column: 2; justify-self: start;
        display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
    /* Nothing to say (a super admin, or a worker in somebody's farm): no empty row under the words, so the card's
       padding stays even above and below (2026-11-30, the owner). */
    .dash-hero-state:not(:has(*)) { display: none; }
    /* The rank chip, dressed to the dash-chip's measurements so the pair
       reads as one row of facts. The arc colours stay. */
    .dash-hero-state .rankb { padding: .35rem .75rem; font-size: .74rem; max-width: 14rem;
        line-height: 1.5; /* the dash-chip's, so the pair stands one height */ }
    .dash-hero-state .rankb .rankb-e { font-size: .85rem; }
    @media (min-width: 640px) {
        .dash-hero { grid-template-columns: auto minmax(0, 1fr) auto; }
        /* One row of facts, right-aligned. This used to stack the chips in a
           column, which read as the rank chip orphaning its seat badge onto
           the next line — the pair belongs shoulder to shoulder. */
        .dash-hero-state { grid-column: 3; grid-row: 1 / -1; justify-self: end; align-self: center;
            flex-wrap: wrap; justify-content: flex-end; max-width: 24rem; }
    }
    /* --- Your own field, across the top of your own greeting ---
       A row of its own at the head of the hero's grid, bled back out through
       the card's padding to its edges; everything else drops one row and the
       hour's badge stands half over the photo's lower edge, the way a face
       stands on a profile. Only drawn when there is a cover to draw, so the
       rows below only move for somebody who has chosen a picture. */
    .dash-hero-cover { grid-column: 1 / -1; grid-row: 1; position: relative;
        margin: calc(var(--dh-py) * -1) calc(var(--dh-px) * -1) 0; }
    /* No wash over the photograph any more: the moving green now lives
       BEHIND the greeting, where it is decoration rather than something laid
       over somebody's own field. The cover shows what it shows. */
    /* The greeting keeps its distance from the photo's lower edge — the same
       clearance a post's name gets under the same band. */
    .dash-hero:has(.dash-hero-cover) { row-gap: .6rem; }
    /* The hour sits on the greeting's own midline, not half-buried in the
       photo above it. Standing on the cover's edge it was reading as part of
       the picture and left the two lines of words hanging off its shoulder;
       centred against them it is what it always was — a mark beside the
       sentence it belongs to. */
    .dash-hero:has(.dash-hero-cover) .dash-hero-mark { grid-row: 2; align-self: center;
        margin-top: 0; position: relative; }
    .dash-hero:has(.dash-hero-cover) .dash-hero-body { grid-column: 2; grid-row: 2; }
    .dash-hero:has(.dash-hero-cover) .dash-hero-state { grid-column: 2; grid-row: 3; }
    @media (min-width: 640px) {
        .dash-hero:has(.dash-hero-cover) .dash-hero-state { grid-column: 3; grid-row: 2; align-self: center; }
    }
    .dash-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .35rem .75rem;
        border-radius: 999px; font-size: .74rem; font-weight: 700;
        background: var(--color-gray-50); border: 1px solid var(--color-gray-200); color: var(--color-gray-600); }
    .dash-chip.is-ok { background: #f0f7e8; border-color: #cfe3b8; color: #3d6823; }
    .dash-chip.is-warn { background: #fff7ed; border-color: #fed7aa; color: #9a3412; }
    /* Dark keeps the same idea a few stops down: still a light-ON-dark wash
       rather than a slab, still moving. */
    html.dark .dash-hero { border-color: #2b3a1c;
        background-image: linear-gradient(118deg, #18200f, #22301a 22%, #2c3f21 46%, #24331b 66%, #1d2714 84%, #18200f); }
    html.dark .dash-hero-h { color: #e8efe1; }
    html.dark .dash-hero-p { color: #a8bd93; }
    html.dark .dash-hero-warn { color: #fdba74; }
    html.dark .dash-chip { background: rgb(255 255 255 / .05); border-color: #2b3a1c; color: #cdd8c0; }
    html.dark .dash-chip.is-ok { background: rgb(61 104 35 / .22); border-color: #3f5626; color: #bfe19a; }
    html.dark .dash-chip.is-warn { background: rgb(154 52 18 / .2); border-color: rgb(154 52 18 / .5); color: #fdba74; }

    /* ---- what a season has next ------------------------------------
       A heading that says when and how much, then the tasks themselves on
       a rail. A day with five jobs used to be five inches of card; it is
       now one card you push sideways. ---- */
    /* min-width: 0 at every link in the chain. A grid item and a flex item
       both default to min-width: auto, which means "never narrower than your
       content" — so one long task name, one unbroken lot list, or a rail of
       cards propagates all the way up and the whole page scrolls sideways.
       The rail scrolls; nothing above it should. */
    .dn-block { border-radius: .9rem; padding: .6rem .65rem .65rem; background: var(--color-gray-50); min-width: 0; }
    .dn-block.is-today { background: #f0f7e8; }
    /* Tomorrow's strip sits under today's in a warmer, quieter wash: the same
       shape, plainly not the same day. */
    .dn-block.is-tomorrow { background: #fbf6e9; }
    .dn-block + .dn-block { margin-top: .5rem; }
    .dn-block.is-tomorrow .dn-when { background: #f3d77a; border-color: #e6c765; }
    .dn-block.is-tomorrow .dn-when b { color: #5a4408; }
    .dn-block.is-tomorrow .dn-when i { color: #7a5a12; }
    .dn-head { display: flex; align-items: center; gap: .6rem; margin-bottom: .5rem; }
    .dn-when { flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; justify-content: center;
        min-width: 3rem; padding: .25rem .4rem; border-radius: .55rem;
        background: var(--color-white); border: 1px solid var(--color-gray-200); }
    .dn-when b { font-size: .8rem; font-weight: 800; line-height: 1.1; color: var(--color-gray-700); }
    .dn-when i { font-style: normal; font-size: .58rem; font-weight: 700; color: var(--color-gray-400); }
    .dn-block.is-today .dn-when { background: #4a7c2a; border-color: #4a7c2a; }
    .dn-block.is-today .dn-when b { color: #fff; }
    .dn-block.is-today .dn-when i { color: rgb(255 255 255 / .85); }
    .dn-headtxt { min-width: 0; flex: 1 1 auto; display: flex; flex-direction: column; line-height: 1.2; }
    .dn-headtxt b { font-size: .8rem; font-weight: 800; color: var(--color-gray-800); }
    .dn-headtxt i { font-style: normal; font-size: .68rem; color: var(--color-gray-500); }
    .dn-all { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .2rem; font-size: .7rem;
        font-weight: 800; color: #3d6823; text-decoration: none; }
    .dn-all svg { width: .8rem; height: .8rem; }

    /* The rail: one whole task per view, swiped on a phone, arrowed on a
       mouse. `min-width: 0` is load-bearing — a flex child that scrolls its
       own overflow still reports its content width to the parent unless it
       is told it may be narrower, and this one was quietly widening the page
       until the whole dashboard scrolled sideways. */
    .dn-slider { position: relative; min-width: 0; }
    .dn-rail { display: flex; gap: .5rem; overflow-x: auto; scroll-snap-type: x mandatory;
        min-width: 0; padding-bottom: .15rem; scrollbar-width: none; -ms-overflow-style: none;
        scroll-behavior: smooth;
        /* none, not contain: contain only stops the pull reaching the page,
           while the rail still drags elastically past its own ends — which
           inside a card reads as the card stretching. */
        overscroll-behavior-x: none; }
    .dn-rail::-webkit-scrollbar { display: none; }
    /* A whole card, every time. Half a card at the edge looks like a bug. */
    .dn-card { flex: 0 0 100%; min-width: 0; scroll-snap-align: center; scroll-snap-stop: always;
        display: flex; flex-direction: column;
        gap: .25rem; padding: .6rem .7rem .65rem; border-radius: .7rem; text-decoration: none;
        background: var(--color-white); border: 1px solid var(--color-gray-200);
        border-left: 3px solid var(--dn-prio, #d1d5db);
        transition: border-color .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .dn-card:hover { transform: translateY(-1px); }
    .dn-slider.is-single .dn-rail { overflow-x: visible; scroll-snap-type: none; }
    .dn-slider.is-single .dn-arrow { display: none; }

    /* The arrows only exist while there is somewhere to go, and they say so
       by arriving rather than by appearing. */
    .dn-arrow { position: absolute; top: 50%; z-index: 2; width: 1.9rem; height: 1.9rem;
        display: flex; align-items: center; justify-content: center; border-radius: 999px;
        background: var(--color-white); border: 1px solid var(--color-gray-200);
        box-shadow: 0 4px 14px -6px rgb(0 0 0 / .45); color: var(--color-gray-600);
        opacity: 0; pointer-events: none; transform: translateY(-50%) scale(.8);
        transition: opacity .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .dn-arrow svg { width: .9rem; height: .9rem; }
    /* Two conditions, both required: the list is being moved, and there is
       something in that direction to move to. */
    .dn-slider.is-live .dn-arrow.can-go { opacity: 1; pointer-events: auto; transform: translateY(-50%) scale(1); }
    .dn-arrow:hover { color: #3d6823; border-color: #a8cc7e; }
    .dn-prev { left: -.35rem; }
    .dn-next { right: -.35rem; }
    html.dark .dn-arrow { background: #1c2416; border-color: #2b3a1c; color: #cdd8c0; }
    .dn-card.prio-critical { --dn-prio: #9c1c1c; }
    .dn-card.prio-high { --dn-prio: #f46a6a; }
    .dn-card.prio-medium { --dn-prio: #f1b44c; }
    .dn-card.prio-low { --dn-prio: #cbd5e1; }
    .dn-card-top { display: flex; align-items: center; gap: .35rem; min-width: 0; }
    .dn-type { font-size: .6rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase;
        color: var(--color-gray-400); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dn-prio { margin-left: auto; flex: none; font-size: .58rem; font-weight: 800; text-transform: uppercase;
        letter-spacing: .04em; padding: .1rem .4rem; border-radius: 999px;
        background: color-mix(in srgb, var(--dn-prio) 18%, transparent); color: var(--dn-prio); }
    .dn-title { font-size: .84rem; font-weight: 700; line-height: 1.35; color: var(--color-gray-900);
        min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dn-facts { display: flex; flex-wrap: wrap; gap: .1rem .6rem; margin-top: .1rem; }
    .dn-fact { display: inline-flex; align-items: center; gap: .22rem; min-width: 0;
        font-size: .66rem; font-weight: 600; color: var(--color-gray-500); }
    .dn-fact svg { width: .7rem; height: .7rem; flex: none; }
    .dn-fact { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dn-quiet { font-size: .78rem; color: var(--color-gray-400); }
    html.dark .dn-block { background: rgb(255 255 255 / .04); }
    html.dark .dn-block.is-today { background: rgb(61 104 35 / .22); }
    html.dark .dn-block.is-tomorrow { background: rgb(214 176 66 / .12); }
    html.dark .dn-block.is-tomorrow .dn-when { background: #6b5514; border-color: #7a6320; }
    html.dark .dn-block.is-tomorrow .dn-when b { color: #fbe7a1; }
    html.dark .dn-block.is-tomorrow .dn-when i { color: #e0c26a; }
    html.dark .dn-when { background: #151b12; border-color: #2b3a1c; }
    html.dark .dn-when b { color: #e8efe1; }
    html.dark .dn-headtxt b { color: #e8efe1; }
    html.dark .dn-all { color: #a5c97e; }
    html.dark .dn-card { background: #151b12; border-color: #2b3a1c; border-left-color: var(--dn-prio, #3f4a37); }
    html.dark .dn-title { color: #e8efe1; }
    @media (prefers-reduced-motion: reduce) {
        .dn-card, .dn-arrow { transition: none; }
        .dn-rail { scroll-behavior: auto; }
    }

    /* ---- a season on the home page folds too -------------------------
       Same idea as the schedules page: the name stays, the working detail
       goes. max-height carries the fold — a class flip alone cannot
       animate (none and 0 have no midpoint), so relayouts never re-animate
       the card; the shared concertina in app.js supplies the slide. */
    /* The schedules page's tilled-soil cover, worn here too: the same
       ground, the same slow drift on the shared gradSweep tide, each card
       on its own clock — so a season looks like the same season on both
       shelves. Bled to the card's edges (the body wears 1rem of padding)
       and rounded into its top corners. */
    .ds-head { position: relative; display: flex; align-items: center; gap: .5rem;
        width: calc(100% + 2rem); text-align: left; border: none; cursor: pointer;
        margin: -1rem -1rem 0; padding: .55rem 1rem;
        /* The schedules page's covers stand 58px tall (their status pill sets
           it); this head holds no pill, so the height is named instead —
           a folded season then closes to the same 60px on both shelves. */
        min-height: 3.625rem;
        /* The card is rounded-2xl (1rem); minus its 1px border. */
        border-radius: calc(1rem - 1px) calc(1rem - 1px) 0 0;
        background: linear-gradient(120deg, #f4e9dc, #dfc9ac 42%, #cbb08c 68%, #ecdfcd);
        background-size: 220% 100%;
        animation: gradSweep var(--sw-t, 13s) ease-in-out infinite alternate;
        animation-delay: var(--sw-d, 0s);
        transition: margin-bottom .28s cubic-bezier(.22,1,.36,1), border-radius .28s cubic-bezier(.22,1,.36,1); }
    /* Folded, the cover IS the card: it swallows the body's bottom padding
       too and rounds all four corners, instead of leaving a strip of bare
       card under the soil. */
    .ds-card.is-folded .ds-head { margin-bottom: -1rem; border-radius: calc(1rem - 1px); }
    .ds-card.is-folded .ds-head::after { display: none; }
    /* The faint horizon line that makes the tint read as ground. */
    .ds-head::after { content: ''; position: absolute; inset: auto 0 0 0; height: 1rem;
        background: linear-gradient(180deg, transparent, rgb(0 0 0 / .05)); pointer-events: none; }
    html.dark .ds-head {
        background: linear-gradient(120deg, #2a2018, #3a2c1e 42%, #4a3826 68%, #2f241a);
        background-size: 220% 100%; }
    @media (prefers-reduced-motion: reduce) { .ds-head { animation: none; transition: none; } }
    /* se-crops' measurements, so the same season shows the same face. */
    .ds-crops { font-size: 1.7rem; line-height: 1; letter-spacing: .1em; position: relative; z-index: 1;
        flex-shrink: 0; filter: drop-shadow(0 2px 3px rgb(0 0 0 / .12)); }
    @media (max-width: 767px) { .ds-crops { font-size: 1.45rem; } }
    .ds-head h3 { flex: 1 1 auto; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        position: relative; z-index: 1; text-shadow: 0 1px 0 rgb(255 255 255 / .5); }
    html.dark .ds-head h3 { text-shadow: none; }
    .ds-chev { flex: none; width: 1.4rem; height: 1.4rem; border-radius: 999px;
        display: flex; align-items: center; justify-content: center; position: relative; z-index: 1;
        color: var(--color-gray-500); background: rgb(255 255 255 / .75);
        transition: transform .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .ds-chev svg { width: .8rem; height: .8rem; }
    .ds-head:hover .ds-chev { color: #3d6823; }
    .ds-card.is-folded .ds-chev { transform: rotate(-90deg); }
    /* The space between the name and the detail belongs to the detail: flex
       `gap` stands its ground even beside a zero-height row, which left every
       folded season wearing an empty strip under its title. As ds-body
       padding it lives inside the fold, so the closing row clips it — and the
       fold animation carries it, instead of the gap snapping away after. */
    .ds-card .card-body { gap: 0; }
    .ds-body { padding-top: .85rem; }
    /* The one way in, the width of the card. */
    .ds-open { display: flex; align-items: center; justify-content: center;
        padding: .68rem 1rem; border-radius: .8rem;
        font-size: .9rem; font-weight: 800; letter-spacing: .01em; text-decoration: none;
        box-shadow: 0 6px 16px -10px rgb(0 0 0 / .8);
        transition: transform .28s cubic-bezier(.22, 1, .36, 1); }
    .ds-open:hover { transform: translateY(-1px); }
    @media (prefers-reduced-motion: reduce) {
        .ds-open { transition: none; }
        .ds-open:hover { transform: none; }
    }
    /* Where "Open board" was: a fact, not a link, so it does not read as one. */
    .dn-when-said { font-weight: 600; color: var(--color-gray-500); cursor: default; }
    html.dark .dn-when-said { color: #a8bd93; }

    .ds-fold-wrap { overflow: hidden; min-height: 0;
        transition: max-height .28s cubic-bezier(.22,1,.36,1); }
    .ds-card.is-folded .ds-fold-wrap { max-height: 0; }
    /* Padding is incompressible: a 0fr row still stands as tall as its
       child's padding-top, so a folded card wore a 12px ghost strip under
       the title — more below the name than above it. Folded, the padding
       goes too, and the card closes around the name evenly. */
    .ds-card.is-folded .ds-body { padding-top: 0; }
    .ds-fold-wrap > * { min-height: 0; overflow: hidden; }
    .ds-card.is-folded { align-self: start; }
    html.dark .ds-chev { background: rgb(0 0 0 / .45); color: #d5dfc9; }
    @media (prefers-reduced-motion: reduce) {
        .ds-chev, .ds-card.is-folding .ds-fold-wrap { transition: none; }
    }

    /* Your face on the composer, with what's on your mind above it — the
       same cloud, in the same place, as everywhere else in the community.
       The shared .status-cloud does the shape; this only makes it yours:
       clickable, and inviting while it is empty. */
    .dash-me { position: relative; border: none; background: none; padding: 0; cursor: pointer;
        max-width: 3.5rem; }
    /* The cloud is decoration everywhere else, so the shared rule turns
       pointer events off. Here it is half the button. */
    .dash-me .status-cloud { pointer-events: auto; max-width: 9rem;
        transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .dash-me:hover .status-cloud { transform: translateY(-1px); box-shadow: 0 6px 16px rgb(0 0 0 / .18); }
    /* Nothing said yet: a dashed invitation rather than a statement. */
    .dash-me .status-cloud.is-empty { background: var(--color-brand-50);
        border-color: var(--color-brand-300); border-style: dashed; }
    .dash-me .status-cloud.is-empty .status-cloud-text { color: var(--color-brand-700); font-weight: 700; }
    .dash-me .status-cloud.is-empty::after { border-top-color: var(--color-brand-50); }
    /* Room for the cloud to sit above the avatar without meeting the card. */
    .dash-comp-row { padding-top: 1.35rem; }
    @media (prefers-reduced-motion: reduce) { .dash-me .status-cloud { transition: none; } }

    /* The composer: a field you can see yourself writing in. */
    .dash-comp { padding: .85rem !important; }
    .dash-comp-box { min-height: 6.5rem; font-size: .85rem; line-height: 1.55; resize: vertical; }
    .dash-comp-box::placeholder { font-size: .82rem; }

    /* The day in three facts, under the greeting's sentence (2026-11-30): chips in one row that wraps. */
    .dash-facts { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .15rem;
        transition: opacity .34s cubic-bezier(.22, 1, .36, 1); }
    .dash-hero.is-waiting .dash-facts { opacity: 0; }
    .dash-fact { display: inline-flex; align-items: center; gap: .35rem; padding: .38rem .75rem .38rem .45rem; border-radius: 999px; font: inherit;
        font-size: .8rem; color: #2f5219; text-decoration: none; cursor: pointer; background: rgb(255 255 255 / .78); border: 1px solid #d6e8c3;
        box-shadow: 0 6px 14px -12px rgb(20 33 12 / .55); animation: dashFactIn .5s cubic-bezier(.22,1,.36,1) both;
        transition: transform .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), background-color .28s ease; }
    .dash-fact:nth-child(2) { animation-delay: .06s; } .dash-fact:nth-child(3) { animation-delay: .12s; }
    .dash-fact:hover { transform: translateY(-1px); border-color: #a8cc7e; background: #fff; }
    .dash-fact b { font-weight: 800; color: #1f3a10; font-size: .9rem; }
    .dash-fact-i { display: inline-grid; place-items: center; width: 1.45rem; height: 1.45rem; border-radius: 999px; color: #fff; background: #4a7c2a; flex: none; }
    .dash-fact-i svg { width: .85rem; height: .85rem; }
    .dash-fact.is-due { background: #fff6d6; border-color: #f5c518; color: #5c4500; }
    .dash-fact.is-due b { color: #3d2e00; }
    .dash-fact.is-due .dash-fact-i { background: #f5c518; color: #1f1500; }
    .dash-fact.is-plan .dash-fact-i { background: #4c65e0; }
    /* A phone: small enough that two sit side by side. */
    @media (max-width: 559.98px) {
        .dash-facts { gap: .3rem; }
        .dash-fact { gap: .28rem; padding: .28rem .6rem .28rem .3rem; font-size: .72rem; }
        .dash-fact b { font-size: .82rem; }
        .dash-fact-i { width: 1.2rem; height: 1.2rem; }
        .dash-fact-i svg { width: .72rem; height: .72rem; }
    }
    /* Nothing in the rail (a paid plan has no advertisement, and the Community is closed): the page takes the width,
       and on a phone the empty rail leaves no gap under the icons. */
    .dash-side:not(:has(> *)) { display: none; }
    @media (min-width: 1024px) {
        .dash-shell:not(:has(.dash-side > *)) { grid-template-columns: minmax(0, 1fr); }
    }
    /* The icons are the last thing seen in the column (the windows after them take no room), so no gap under Misc
       (2026-11-30, the owner: "remove the extra space below the misc"). The feed, when it is open, keeps its own. */
    .dash-shell #globalTools { margin-block-end: 0; }
    @keyframes dashFactIn { from { opacity: 0; transform: translateY(4px); } }
    @media (prefers-reduced-motion: reduce) { .dash-fact { animation: none; transition: none; } }
    html.dark .dash-fact { background: rgb(20 27 16 / .7); border-color: #2b3a1c; color: #cfe0bd; }
    html.dark .dash-fact b { color: #eef5e6; }
    html.dark .dash-fact.is-due { background: rgb(245 197 24 / .14); border-color: rgb(245 197 24 / .5); color: #f5d34a; }
    /* The windows the icons open. */
    .dash-today.is-in-sheet { margin: 0; }
    .dash-wx-up { display: inline-flex; align-items: center; gap: .35rem; font-size: .72rem; font-weight: 700; color: #6b7280; text-decoration: none; }
    .dash-wx-up svg { width: .85rem; height: .85rem; flex: none; }
    .dash-wx-up:hover { color: var(--color-brand-700); }
    .dash-sheet-sub { margin: 1.1rem 0 .4rem; font-size: .72rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--color-gray-500); }
    .dash-news-more { display: grid; margin: 0; padding: 0; list-style: none; }
    .dash-news-more li + li { border-top: 1px solid var(--color-gray-100); }
    .dash-news-more a { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; padding: .6rem .1rem; font-size: .86rem; font-weight: 700; color: var(--color-gray-800); text-decoration: none; }
    .dash-news-more a:hover { color: var(--color-brand-700); }
    .dash-news-more i { font-style: normal; font-size: .75rem; font-weight: 600; color: var(--color-gray-400); flex: none; }
    .dash-sheet-all { display: inline-flex; margin-top: 1rem; font-size: .85rem; font-weight: 800; color: var(--color-brand-700); text-decoration: none; }
    .dash-sheet-all:hover { text-decoration: underline; }
    #dashAneeSheet .dash-anee { margin: 0; }
    .dash-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: .5rem; }
    .dash-stat { display: flex; flex-direction: column; align-items: center; justify-content: center;
        gap: .1rem; padding: .8rem .6rem; border-radius: .9rem; text-align: center; text-decoration: none;
        background: var(--color-white); border: 1px solid var(--color-gray-200);
        transition: border-color .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    a.dash-stat:hover { border-color: #cfe3b8; transform: translateY(-1px); }
    .dash-stat b { font-size: 1.35rem; font-weight: 800; color: var(--color-gray-900); line-height: 1.1; }
    .dash-stat .dash-stat-word { font-size: .95rem; }
    .dash-stat i { font-style: normal; font-size: .62rem; font-weight: 700; letter-spacing: .06em;
        text-transform: uppercase; color: var(--color-gray-400); }
    .dash-stat.is-lead { background: #f0f7e8; border-color: #cfe3b8; }
    .dash-stat.is-lead b { color: #3d6823; }
    .dash-stat.is-lead i { color: #6b9f3d; }
    .dash-stat.is-warn b { color: #c2410c; }
    /* Tasks due today (2026-11-25): gold while there is work, a tap away from it. */
    .dash-stat.is-due { background: #fff8dc; border-color: #f2d16b; }
    .dash-stat.is-due b { color: #8a5a00; }
    .dash-stat.is-due i { color: #a16207; }
    html.dark .dash-stat.is-due { background: rgb(245 197 24 / .12); border-color: rgb(245 197 24 / .45); }
    html.dark .dash-stat.is-due b { color: #f5d34a; }
    html.dark .dash-stat.is-due i { color: #d9b84a; }
    /* TODAY sits under the tiles; a jump to it stops below the sticky header. */
    .dash-today { scroll-margin-top: 5rem; }
    /* A quiet two days: one card that says so, and what is next. */
    .dash-quiet { display: flex; align-items: flex-start; gap: .85rem; padding: 1rem; border-radius: 1rem; background: var(--color-white);
        border: 1px solid var(--color-gray-200); animation: dashQuietIn .5s cubic-bezier(.22,1,.36,1) both; }
    @keyframes dashQuietIn { from { opacity: 0; transform: translateY(6px); } }
    .dash-quiet-ico { flex: none; display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: .85rem; color: #3d6823; background: #eef6e4; }
    .dash-quiet-ico svg { width: 1.45rem; height: 1.45rem; }
    .dash-quiet-txt { min-width: 0; flex: 1; }
    .dash-quiet-txt b { display: block; font-size: .98rem; font-weight: 800; color: var(--color-gray-900); }
    .dash-quiet-txt p { margin-top: .25rem; font-size: .84rem; line-height: 1.5; color: var(--color-gray-600); }
    .dash-quiet-txt p strong { color: var(--color-gray-900); }
    .dash-quiet-go { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .9rem; margin-top: .75rem; }
    .dash-quiet-alt { font-size: .84rem; font-weight: 700; color: var(--color-brand-700); background: none; border: 0; padding: 0; cursor: pointer; text-decoration: none; }
    .dash-quiet-alt:hover { text-decoration: underline; }
    html.dark .dash-quiet { background: #151b12; border-color: #2b3a1c; }
    html.dark .dash-quiet-ico { color: #a5c97e; background: rgb(107 159 61 / .18); }
    html.dark .dash-quiet-txt b, html.dark .dash-quiet-txt p strong { color: #e8efe1; }
    html.dark .dash-quiet-txt p { color: #a9b99a; }
    html.dark .dash-quiet-alt { color: #a5c97e; }
    @media (prefers-reduced-motion: reduce) { .dash-quiet { animation: none; } }
    html.dark .dash-stat { background: #151b12; border-color: #2b3a1c; }
    html.dark .dash-stat b { color: #e8efe1; }
    html.dark .dash-stat.is-lead { background: rgb(61 104 35 / .22); border-color: #3f5626; }
    html.dark .dash-stat.is-lead b { color: #bfe19a; }
    @media (max-width: 480px) {
        .dash-hero { --dh-px: 1rem; --dh-py: .9rem; gap: .7rem; }
        .dash-hero-state { margin-left: 0; flex-basis: 100%; }
        .dash-stat b { font-size: 1.15rem; }
    }
    @media (prefers-reduced-motion: reduce) { .dash-stat { transition: none; } }
    {{-- .wall-act composer buttons live in plaza-css (shared). --}}
    /* The wall composer's own bar and shot tiles, borrowed line for line
       (feed.blade.php keeps the originals) so the two sheets read as one
       form. */
    .comp-shots { display:flex; flex-wrap:wrap; gap:.4rem; margin-top:.6rem; }
    .comp-shots.hidden { display:none; }
    .comp-shot-one { position:relative; width:4.5rem; height:4.5rem; border-radius:.6rem;
        overflow:hidden; background:var(--color-gray-100); flex:none; }
    .comp-shot-one img { width:100%; height:100%; object-fit:cover; display:block; }
    .comp-shot-one button { position:absolute; top:.15rem; right:.15rem; width:1.35rem; height:1.35rem;
        border:0; border-radius:999px; cursor:pointer; display:flex; align-items:center; justify-content:center;
        background:rgb(17 24 39 / .62); color:#fff; font-size:.7rem; line-height:1; }
    .comp-shot-one button:hover { background:rgb(185 28 28 / .9); }
    html.dark .comp-shot-one { background:rgb(255 255 255 / .06); }
    /* A clip's tile: the shot tile gone dark, wearing the clapperboard. */
    .comp-shot-one.is-clip { background:#10131a; }
    .comp-shot-one.is-clip::after { content:'\1F3AC'; position:absolute; inset:0; display:flex;
        align-items:center; justify-content:center; font-size:1.15rem; pointer-events:none;
        text-shadow:0 1px 4px rgb(0 0 0 / .6); }
    .comp-shot-one.is-clip img { opacity:.85; }

    .comp-top { display:flex; align-items:flex-start; gap:.75rem; margin-bottom:.7rem; }
    /* Two lines of text against a taller face read as hanging from its
       crown; centred, the pair sits level. */
    .comp-top > .min-w-0 { align-self: center; }
    .comp-add { margin-top:.55rem; display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; }
    .comp-add-box { padding:.35rem .5rem .35rem .7rem; border-radius:.8rem;
        border:1px solid var(--color-gray-200); background:var(--color-gray-50); }
    html.dark .comp-add-box { border-color:rgb(255 255 255 / .08); background:rgb(255 255 255 / .03); }
    .comp-add-lbl { font-size:.72rem; font-weight:800; color:var(--color-gray-500); }
    .comp-add-row { display:flex; align-items:center; gap:.35rem; flex-wrap:wrap; margin-left:auto; }
    .comp-add-row .wall-act { width:2.15rem; height:2.15rem; border-radius:.6rem;
        display:inline-flex; align-items:center; justify-content:center; }
    /* The bar over the homepage wall: what you came to do, then a word about
       where you are. The same shape the community wall opens with — said
       again here rather than shared, because it is four declarations and the
       wall keeps its copy in its own page. */
    .wall-bar { display: flex; align-items: center; gap: .5rem; margin-bottom: .85rem; }
    .wb-act { display: inline-flex; align-items: center; gap: .35rem; flex-shrink: 0; }
    .wb-hint { margin-left: auto; font-size: .72rem; font-weight: 600; color: var(--color-gray-400); }
    @media (max-width: 599px) { .wb-hint { display: none; } }

    .dash-album { margin-top: .9rem; }
    /* The album, folded to a slim bar (2026-10-14). */
    .dba-bar { display: flex; align-items: center; gap: .5rem; padding: .5rem .55rem .5rem .5rem; border-radius: 1.2rem; color: #f6f1e4;
        background: linear-gradient(110deg, #26301a 0%, #1d2412 60%, #141a0c 100%); box-shadow: 0 18px 40px -30px rgb(20 26 10 / .9), inset 0 0 0 1px rgb(255 255 255 / .07);
        transition: border-radius .35s cubic-bezier(.22,1,.36,1); }
    /* Open, the bar and the album are one card (2026-10-15, the owner): square
       where they meet, one outline, no seam, and the bar's dark carried down
       into the top of the album so it reads as the same piece. */
    .dba { border-radius: 1.2rem; transition: box-shadow .35s cubic-bezier(.22,1,.36,1); }
    .dba.is-open { box-shadow: 0 30px 60px -40px rgb(20 26 10 / .9); }
    .dba.is-open .dba-bar { border-radius: 1.2rem 1.2rem 0 0; box-shadow: inset 1px 1px 0 rgb(255 255 255 / .07), inset -1px 0 0 rgb(255 255 255 / .07); }
    .dba-open { display: flex; align-items: center; gap: .7rem; flex: 1; min-width: 0; text-align: left; }
    .dba-cover { position: relative; flex: none; width: 3.1rem; height: 3.1rem; }
    .dba-cover img { position: relative; z-index: 1; width: 100%; height: 100%; object-fit: cover; border-radius: .55rem; box-shadow: 0 6px 16px -8px rgb(0 0 0 / .7); }
    .dba-disc { position: absolute; z-index: 0; top: .2rem; left: .55rem; width: 2.7rem; height: 2.7rem; border-radius: 999px;
        background: radial-gradient(circle, #f5c518 0 14%, #111 15% 22%, #222 23% 100%); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .08); transition: transform .5s cubic-bezier(.22,1,.36,1); }
    .dba.is-playing .dba-disc { transform: translateX(1.1rem); animation: dbaSpin 3s linear infinite; }
    @keyframes dbaSpin { to { rotate: 360deg; } }
    .dba-t { min-width: 0; display: grid; line-height: 1.2; padding-left: .2rem; }
    .dba.is-playing .dba-t { padding-left: 1.2rem; transition: padding .5s cubic-bezier(.22,1,.36,1); }
    .dba-t small { font-size: .6rem; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; color: #c9b98a; }
    .dba-t b { font-family: var(--font-heading); font-size: 1rem; font-weight: 800; color: #fff; }
    .dba-t em { font-style: normal; font-size: .72rem; color: #cfc4a4; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dba-play { flex: none; display: grid; place-items: center; width: 2.6rem; height: 2.6rem; border-radius: 999px; color: #1d2412; background: #f5c518;
        box-shadow: 0 10px 22px -12px rgb(245 197 24 / .8); transition: transform .28s cubic-bezier(.22,1,.36,1); }
    .dba-play:hover { transform: scale(1.06); }
    .dba-play svg { width: 1.05rem; height: 1.05rem; }
    .dba-play .i-pause, .dba.is-playing .dba-play .i-play { display: none; }
    .dba.is-playing .dba-play .i-pause { display: block; }
    .dba-chev { flex: none; display: grid; place-items: center; width: 2.2rem; height: 2.2rem; border-radius: 999px; color: #f6f1e4; background: rgb(255 255 255 / .08); }
    .dba-chev svg { width: 1rem; height: 1rem; transition: transform .35s cubic-bezier(.22,1,.36,1); }
    .dba.is-open .dba-chev svg { transform: rotate(180deg); }
    .dba-fold { display: grid; grid-template-rows: 0fr; transition: grid-template-rows .45s cubic-bezier(.22,1,.36,1); }
    .dba.is-open .dba-fold { grid-template-rows: 1fr; }
    .dba-fold > div { min-height: 0; overflow: hidden; }
    .dba-fold .ba { border-radius: 0 0 1.2rem 1.2rem; box-shadow: inset 1px -1px 0 rgb(255 255 255 / .07), inset -1px 0 0 rgb(255 255 255 / .07); }
    .dba-fold .ba::after { content: ''; position: absolute; left: 0; right: 0; top: 0; height: 3.5rem; z-index: -1; pointer-events: none;
        background: linear-gradient(110deg, #26301a 0%, #1d2412 60%, #141a0c 100%);
        -webkit-mask-image: linear-gradient(180deg, #000 0%, rgb(0 0 0 / .55) 40%, transparent 100%); mask-image: linear-gradient(180deg, #000 0%, rgb(0 0 0 / .55) 40%, transparent 100%); }
    /* Open, the card's own head repeats the bar: on a phone it goes. */
    @media (max-width: 639.98px) {
        .dba-fold .ba .ba-sleeve, .dba-fold .ba .ba-head { display: none; }
        .dba-fold .ba.is-compact .ba-in { grid-template-columns: minmax(0, 1fr); grid-template-areas: "player" "songs"; }
    }
    @media (prefers-reduced-motion: reduce) { .dba-fold, .dba-chev svg, .dba-disc, .dba-bar { transition: none; } .dba.is-playing .dba-disc { animation: none; } }

    /* THE INVITATION THAT STANDS IN FOR AN EMPTY LIST.
       A card headed "Latest Discussions" with "join a group" as its only row
       is a list reporting that it is empty — and to a farmer who has never
       opened one, the word "discussions" does not say what is behind it. So
       when there is nothing to list, a different card takes the slot: the
       same icon, what the rooms are for, and one way in. */
    .dash-invite { text-align: center; }
    .dash-invite-ico { display: inline-flex; align-items: center; justify-content: center;
        width: 3rem; height: 3rem; border-radius: 999px; margin-bottom: .6rem;
        background: var(--color-brand-50); }
    .dash-invite-ico img { width: 1.6rem; height: 1.6rem; object-fit: contain; }
    .dash-invite h2 { font-family: var(--font-heading); font-size: .95rem; font-weight: 800;
        color: var(--color-gray-900); }
    .dash-invite p { font-size: .78rem; line-height: 1.55; color: var(--color-gray-500);
        margin: .3rem 0 .85rem; }
</style>
@endpush

@section('content')
@php
    $isSuperAdmin = $user->isSuperAdmin();   // mother-site admin — full access, no plan needed
    $status = $subscription?->effective_status;
    $daysRemaining = $subscription?->daysRemaining();
    $isActive = $status === \App\Models\Subscription::STATUS_ACTIVE;
    $expiringSoon = $isActive && $daysRemaining !== null && $daysRemaining <= 7;
    /* The weather and the temperature on the dashboard are for paid plans (2026-11-30, the owner: "to save cost,
       the temperature and weather are only applicable or shows for paid users"). Judged by the farm being worked, so
       a worker on a paying farm sees them. Every plan is paid since 2026-12-15, so only a farm with no plan goes without. */
    $wxPaid = $isSuperAdmin || \App\Support\Tier::ofFarm() !== 'none';

    $scheduleBadge = fn (?string $s) => match ($s) {
        'draft' => ['badge-gray', 'Draft'],
        'setup' => ['badge-yellow', 'Setting up'],
        'generated' => ['badge-green', 'Generated'],
        'completed' => ['badge-blue', 'Completed'],
        'archived' => ['badge-gray', 'Archived'],
        default => ['badge-gray', ucfirst((string) $s)],
    };

    $snippet = fn (?string $body, int $len = 90) => \Illuminate\Support\Str::limit(strip_tags((string) $body), $len);
@endphp

<div class="space-y-5 md:space-y-6">

    {{-- The guide a guest was reading when they joined (2026-10-14, App\Support\ContentGate). --}}
    @if ($__reading = \App\Support\ContentGate::waiting())
        <div class="card card-body flex flex-wrap items-center gap-3 border-brand-200 dash-reading">
            <span class="text-2xl" aria-hidden="true">📖</span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-extrabold uppercase tracking-wider text-brand-700">Pick up where you left off</p>
                <p class="font-bold text-gray-900 dark:text-gray-100 truncate">{{ $__reading['title'] }}</p>
            </div>
            <a href="{{ route('gate.continue') }}" class="btn btn-primary btn-sm">Keep reading</a>
            <a href="{{ route('gate.continue') }}?drop=1" class="text-xs font-bold text-gray-500 hover:text-gray-700">Not now</a>
        </div>
    @endif

    {{-- The way back to the public website, above the greeting (2026-12-01, the owner). --}}
    @include('partials.back-to-site')

    {{-- The greeting, in the same language as every other page: a calm card
         with the hour drawn on it, not a slab of green. --}}
    @php
        /* The hour where the farmer is, and the greeting in their words
           (App\Support\Region): "Magandang umaga" at home, "Good morning"
           everywhere else. */
        $__tz = \App\Support\Region::tz();
        $__h = (int) now($__tz)->format('G');
        [$__greet, $__tod, $__timeWord] = $__h < 12
            ? [\App\Support\Region::t('greeting.morning'), 'tod-morning', 'umaga']
            : ($__h < 18
                ? [\App\Support\Region::t('greeting.afternoon'), 'tod-afternoon', 'hapon']
                : [\App\Support\Region::t('greeting.evening'), 'tod-evening', 'gabi']);
    @endphp
    <div class="dash-hero{{ $wxPaid ? ' is-waiting' : '' }}" id="dashHero">
        {{-- Sits over the greeting while the sky is being checked, and takes
             the card's own ground so there is no seam where it ends. --}}
        <div class="dash-hero-load" aria-live="polite">
            <i></i><i></i><i></i>
            <span>Loading your day…</span>
        </div>
        {{-- Your own field across the top of your own greeting, with the hour
             standing half over its edge the way a face stands on a profile.
             Only if you have set a cover: the home screen is the first thing
             this app shows anybody, and a band of house green there would
             cost every farmer without a picture a fifth of it to say nothing. --}}
        @if (filled($user->coverPath ?? null))
            @include('community.partials.cover-band', ['coverUser' => $user, 'coverClass' => 'dash-hero-cover'])
        @endif
        {{-- Not an icon of the hour — a window onto it.

             A glyph tells you what time it is, which the line underneath
             already does. A scene tells you what the day is like, which is
             the thing a farmer actually looks up to check. So: the sun climbs
             and turns at dawn, stands high and hot with a cloud crossing it
             at noon, and after six the moon sits behind clouds that drift
             over it while the stars come and go.

             Everything is inside a 56-unit box clipped by the circle it sits
             in, and every moving part is a CSS animation on a group — no
             JavaScript, and nothing that runs when somebody has asked for
             stillness. --}}
        <span class="dash-hero-mark {{ $__tod }}" id="dashHeroMark"
              data-time-word="{{ $__timeWord }}" data-night="{{ $__tod === 'tod-evening' ? 1 : 0 }}"
              aria-hidden="true">
            @if ($__tod === 'tod-morning')
                <svg class="tod-svg" viewBox="0 0 56 56" fill="none">
                    <defs>
                        <linearGradient id="todSkyM" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#ffe6ad"/><stop offset=".62" stop-color="#ffc98a"/>
                            <stop offset="1" stop-color="#ffb27a"/>
                        </linearGradient>
                    </defs>
                    <rect width="56" height="56" fill="url(#todSkyM)"/>
                    {{-- The sun climbs, and its light turns with it. --}}
                    <g class="tod-rise">
                        <g class="tod-rays">
                            <path d="M28 16v-7M28 53v7M9 34h-7M54 34h7M15.4 21.4l-5-5M40.6 46.6l5 5M45.6 21.4l5-5M10.4 46.6l-5 5"
                                  stroke="#fff3cf" stroke-width="3.4" stroke-linecap="round" opacity=".85"/>
                        </g>
                        <circle cx="28" cy="34" r="9.5" fill="#fff0bd"/>
                        <circle cx="28" cy="34" r="7.6" fill="#fbbf24"/>
                    </g>
                    {{-- The ground the sun comes up over. --}}
                    <path d="M0 41c9-3 16 2 27 1s20-5 29-2v16H0z" fill="#7fae57"/>
                    <path d="M0 45c10-2 17 2 28 1s18-4 28-2v12H0z" fill="#4a7c2a"/>
                    <g class="tod-bird"><path d="M12 15c1.6-1.8 3.2-1.8 4.6 0M18 12.6c1.4-1.6 2.8-1.6 4 0"
                        stroke="#8a5a2b" stroke-width="1.4" stroke-linecap="round" opacity=".7"/></g>
                </svg>
            @elseif ($__tod === 'tod-afternoon')
                <svg class="tod-svg" viewBox="0 0 56 56" fill="none">
                    <defs>
                        <linearGradient id="todSkyA" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#9fd2f5"/><stop offset="1" stop-color="#d7ecfb"/>
                        </linearGradient>
                    </defs>
                    <rect width="56" height="56" fill="url(#todSkyA)"/>
                    <g class="tod-rays tod-rays-fast">
                        <path d="M28 8V1M28 40v7M8 24H1M48 24h7M14.6 10.6l-5-5M41.4 37.4l5 5M41.4 10.6l5-5M14.6 37.4l-5 5"
                              stroke="#ffe9a8" stroke-width="3.4" stroke-linecap="round"/>
                    </g>
                    <circle cx="28" cy="24" r="9.5" fill="#ffe9a8"/>
                    <circle cx="28" cy="24" r="7.6" fill="#fbbf24"/>
                    {{-- One cloud crossing, because a sky with nothing moving
                         in it is a picture rather than a day. --}}
                    <g class="tod-cloud tod-cloud-a">
                        <path d="M6 30a4.4 4.4 0 0 1 .8-8.7A6.4 6.4 0 0 1 19 22.8a4.1 4.1 0 0 1 .6 7.2z" fill="#ffffff" opacity=".92"/>
                    </g>
                    <path d="M0 40c9-3 16 2 27 1s20-5 29-2v17H0z" fill="#7fae57"/>
                    <path d="M0 45c10-2 17 2 28 1s18-4 28-2v12H0z" fill="#4a7c2a"/>
                </svg>
            @else
                <svg class="tod-svg" viewBox="0 0 56 56" fill="none">
                    <defs>
                        <linearGradient id="todSkyE" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#1e2b52"/><stop offset="1" stop-color="#3d4a78"/>
                        </linearGradient>
                    </defs>
                    <rect width="56" height="56" fill="url(#todSkyE)"/>
                    <g fill="#fff3cf">
                        <circle class="tod-star tod-s1" cx="11" cy="12" r="1.5"/>
                        <circle class="tod-star tod-s2" cx="45" cy="9" r="1.2"/>
                        <circle class="tod-star tod-s3" cx="38" cy="20" r="1"/>
                        <circle class="tod-star tod-s4" cx="17" cy="24" r="1.1"/>
                    </g>
                    {{-- A crescent, made by taking a bite out of a disc — a
                         stroked arc goes to mush at this size. --}}
                    <path class="tod-moon" d="M34 8a14 14 0 1 0 10 22A16.5 16.5 0 0 1 34 8z" fill="#f2f4ff"/>
                    {{-- Two clouds, at different speeds, so the sky has depth
                         rather than one band sliding past. --}}
                    <g class="tod-cloud tod-cloud-n1">
                        <path d="M4 27a4.4 4.4 0 0 1 .8-8.7A6.4 6.4 0 0 1 17 19.8a4.1 4.1 0 0 1 .6 7.2z" fill="#8e9ac4" opacity=".75"/>
                    </g>
                    <g class="tod-cloud tod-cloud-n2">
                        <path d="M2 36a3.4 3.4 0 0 1 .6-6.7A5 5 0 0 1 12 30.4a3.2 3.2 0 0 1 .5 5.6z" fill="#b3bde0" opacity=".6"/>
                    </g>
                    <path d="M0 42c9-3 16 2 27 1s20-5 29-2v16H0z" fill="#2c3d1c"/>
                    <path d="M0 46c10-2 17 2 28 1s18-4 28-2v11H0z" fill="#1d2a13"/>
                </svg>
            @endif
        </span>
        <div class="dash-hero-body">
            {{-- "Magandang umaga" is true at six on any morning and says
                 nothing about this one. When the forecast for this farmer's
                 own location is in and confident, the first word is replaced
                 by one that has looked out of the window — "Maulang umaga",
                 "Mainit na hapon", "Mahanging gabi" — and the scene beside it
                 becomes that weather. Until then, and forever if no location
                 is set, it stays as it was. --}}
            <h2 class="dash-hero-h"><span id="dashGreetWord">{{ $__greet }}</span>, {{ \Illuminate\Support\Str::title($user->firstName ?: \App\Support\Region::t('friend')) }}</h2>
            <p class="dash-hero-p">Today is {{ now($__tz)->format('F jS, Y') }}. {{ $scheduleCount === 0 ? 'No active cropping schedules yet.' : 'You have ' . $scheduleCount . ' active cropping ' . \Illuminate\Support\Str::plural('schedule', $scheduleCount) . '.' }}</p>
            @if ($expiringSoon && ! \App\Support\WorkerContext::inWorkerContext())
                @php $__renewTier = \App\Support\Tier::of(); @endphp
                <a href="{{ in_array($__renewTier, \App\Support\Plans::ladder(), true) ? route('checkout', ['item' => $__renewTier . ':month']) : route('plans.choose') }}" class="dash-hero-warn">
                    {{ str_starts_with((string) optional(auth()->user()->activeSubscription())->planKey, 'grace-') ? 'Your free week is ending. Choose your plan' : 'Renew before your subscription expires' }}
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </a>
            @endif
        </div>
        <div class="dash-hero-state">
            {{-- Your standing in the community, sized like the chip beside
                 it: the same pill, the same type, one of the facts about
                 this account rather than a decoration on the name. It links
                 to the ladder so climbing is one tap from the greeting. --}}
            {{-- Neither for a worker standing in somebody else's farm: the
                 community is not part of a worker's account, so its level
                 and its seat have nothing to say on this greeting. --}}
            {{-- And not while the Community is closed (App\Support\Community, 2026-11-24). --}}
            @if (\App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open())
                @include('community.partials.rank-badge', ['rankUser' => $user, 'rankChipLike' => true])
                {{-- And your seat, on the days you hold one. It is the fact most
                     worth seeing on your own greeting, because it is the one that
                     can be gone tomorrow. --}}
                @include('community.partials.top-badge', ['topUser' => $user])
            @endif
            {{-- No chip for a super admin: admin power lives in the mother
                 site, and in here an admin is just another member. The
                 subscription facts still speak for everyone else. --}}
            @if ($isSuperAdmin)
            @elseif ($isActive)
                <span class="dash-chip {{ $expiringSoon ? 'is-warn' : 'is-ok' }}">
                    {{ $daysRemaining }} {{ \Illuminate\Support\Str::plural('day', (int) $daysRemaining) }} left
                </span>
            @elseif ($status === 'pending')
                <span class="dash-chip is-warn">Payment being checked</span>
            @elseif (\App\Support\WorkerContext::activeGrant())
                {{-- A worker is not the one who buys. The plan that governs
                     what they can reach is the farm's, and the button would
                     sell them a rung that changes nothing here. --}}
            @else
                <a href="{{ route('plans.choose') }}" class="btn btn-primary btn-sm">Upgrade your plan</a>
            @endif
        </div>
    </div>

    {{-- ===================== Two columns from here =====================
         The rail starts level with the three tiles, not under the tip and
         the schedules: on a desk the greeting alone runs the full width,
         and everything under it is the page beside its rail (the owner's
         call, 2026-09-15). Below 1024px the shell is one column and the
         rail folds under the page as before. --}}
    <div class="dash-shell">
        {{-- MAIN COLUMN: the tiles, the tip, today's seasons, support (if
             any), the tools, Anee, the wall --}}
        <div class="min-w-0 space-y-5 md:space-y-6">

    {{-- A running Anee Auto season gone quiet asks the farmer back first (2026-10-28). --}}
    @include('auto.partials.idle-notice')


            @if ($openTickets->isNotEmpty())
                <section class="card">
                    <div class="card-body !p-4">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <h2 class="text-sm md:text-base font-bold text-gray-900">🛟 Open support tickets</h2>
                            <a href="{{ route('support.index') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700 shrink-0">All tickets →</a>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @foreach ($openTickets as $ticket)
                                @php $tAnswered = $ticket->status === 'answered'; $tWhen = $ticket->lastReplyAt ?? $ticket->created_at; @endphp
                                <a href="{{ route('support.show', ['id' => $ticket->id, 'from' => 'dashboard']) }}" class="block px-1 py-2.5 hover:bg-gray-50 transition">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="font-semibold text-gray-900 text-sm leading-snug min-w-0 line-clamp-1">{{ $ticket->subject }}</p>
                                        <span class="badge {{ $tAnswered ? 'badge-green' : 'badge-yellow' }} shrink-0">{{ $tAnswered ? 'Answered' : 'Open' }}</span>
                                    </div>
                                    <p class="text-xs text-gray-400 mt-0.5">
                                        @if ($ticket->category)<span class="font-semibold text-gray-500">{{ ucfirst($ticket->category) }}</span> · @endif
                                        Last reply {{ optional($tWhen)->diffForHumans() }}
                                    </p>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

    {{-- The free plan carries an advertisement here; a paid plan sees nothing. --}}
    @include('partials.ad-slot', ['placement' => 'dashboard'])

    {{-- ============== Global and Quick Tools ==============
         The cross-season doors and the quick add tools, above today's
         seasons (the owner's call, 2026-09-15): the things you reach for
         on any visit come before the shelf of what is due today. --}}
    {{-- Today's tiles (2026-11-30, the owner): the work for today and tomorrow, Anee, What's New and the Technician's
         Blog are icons now, each opening its window; their numbers are work waiting, or news not read yet (counted on
         this phone, see the script below). The Stash's shelves are icons in Misc. --}}
    @php
        $aneeName = $aiSettings->assistantName;
        $dashTodayTiles = [
            ['id' => 'dashTodayBtn', 'name' => "Today's Work", 'line' => 'The tasks due today and tomorrow, by schedule' . ($wxPaid ? ', with the weather for your lots.' : '.'),
                'icon' => '<img src="' . e(asset('images/icons/calendar.png')) . '" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain">', 'sheet' => 'dashTodaySheet', 'badge' => $dueToday + $dueTomorrow],
            ['id' => 'dashAneeBtn', 'name' => $aneeName, 'line' => 'Meet ' . $aneeName . ', your smart farm technician.', 'face' => true,
                'icon' => '<img class="qa-face" src="' . e($aiSettings->faceUrl()) . '" alt="">', 'sheet' => 'dashAneeSheet'],
        ];
        // The tip: a number on it until it is opened today.
        if (! empty($tip)) {
            array_splice($dashTodayTiles, 1, 0, [['id' => 'dashTipBtn', 'name' => 'Tip of the Day', 'line' => "Anee's one thing worth knowing today, for your crops.",
                'icon' => '<img src="' . e(asset('images/idea.png')) . '" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain">', 'sheet' => 'dashTipSheet', 'feed' => 'tip']]);
        }
        if (! \App\Support\WorkerContext::inWorkerContext() && \App\Support\AutoLock::doorsShown()) {
            $dashTodayTiles[] = ['id' => 'dashAutoBtn', 'name' => 'Anee Auto', 'line' => 'Anee plans your whole season, and you just follow.', 'face' => true,
                'icon' => '<img class="qa-face" src="' . e(\App\Support\AneeEmoji::url('salute')) . '" alt="">', 'sheet' => 'dashAutoSheet'];
        }
        if (! empty($latestNews)) {
            $dashTodayTiles[] = ['id' => 'dashNewsBtn', 'name' => "What's New", 'line' => 'The newest farm news in the Philippines, and why it matters.',
                'icon' => '<img src="' . e(asset('images/newspaper.png')) . '" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain">', 'sheet' => 'dashNewsSheet', 'feed' => 'news'];
        }
        if (! empty($latestBlog) && $latestBlog->isNotEmpty()) {
            $dashTodayTiles[] = ['id' => 'dashBlogBtn', 'name' => 'Blog', 'line' => "Guides and answers from the anee.io technicians, the Technician's Blog.",
                'icon' => '<img src="' . e(asset('images/blog.png')) . '" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain">', 'sheet' => 'dashBlogSheet', 'feed' => 'blog'];
        }
        $dashHowTile = ['id' => 'dashHowBtn', 'name' => 'How It Works', 'line' => 'See how Anee helps at every step, from the first plan to the last sack.',
            'icon' => '<img src="' . e(asset('images/gardener.png')) . '" alt="" style="width:1.6rem;height:1.6rem;object-fit:contain">', 'press' => 'hwcOpen'];
        // The album, Bayani ng Lupa, in Today as a CD called Music Album (2026-11-30, the owner); the CD turns while it plays.
        if (\App\Support\Region::ph()) {
            $dashTodayTiles[] = ['id' => 'dashAlbumBtn', 'name' => 'Music Album', 'line' => 'Bayani ng Lupa, the anee.io album: seven songs for the heroes of the land. Free to play.',
                'icon' => '<svg class="qa-cd" viewBox="0 0 48 48" aria-hidden="true"><defs><linearGradient id="qaCdSheen" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#cbd5e1"/><stop offset=".28" stop-color="#a5b4fc"/><stop offset=".48" stop-color="#f9a8d4"/><stop offset=".68" stop-color="#86efac"/><stop offset=".86" stop-color="#fcd34d"/><stop offset="1" stop-color="#cbd5e1"/></linearGradient></defs>'
                    . '<circle cx="24" cy="24" r="21" fill="url(#qaCdSheen)" stroke="#9ca3af" stroke-width="1"/><circle cx="24" cy="24" r="15" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="1.2"/>'
                    . '<path d="M10.5 16.5a15 15 0 0 1 8.5-7.6" stroke="#fff" stroke-width="2.2" stroke-linecap="round" fill="none" opacity=".85"/>'
                    . '<circle cx="24" cy="24" r="7.5" fill="#f9fafb" stroke="#9ca3af" stroke-width="1"/><circle cx="24" cy="24" r="2.8" fill="#6b7280"/></svg>',
                'sheet' => 'dashAlbumSheet', 'cd' => true];
        }
        $dashMiscTiles = [$dashHowTile];
    @endphp
    @include('partials.global-tools', ['qaToday' => $dashTodayTiles, 'qaMisc' => $dashMiscTiles])

    {{-- How anee.io works, Anee Auto and the album are icons now (2026-11-30, the owner: "remove the see how anee.io
         works, and anee auto, and make anee auto and how anee works an icon as well. for the album, make it an icon as
         well"). The tour's card stays in the page, unseen, because its tour and script hang on it: the How It Works
         icon presses it. Anee Auto's card and the album wait in windows their icons open (a .sheet may sit anywhere;
         opening it lifts it to the body). --}}
    <div hidden>@include('app.partials.how-card')</div>

    {{-- The tip of the day, in its window (2026-11-30, the owner: "make the tip of the day icon as well"). --}}
    @if (! empty($tip))
        <div class="sheet hidden" id="dashTipSheet" style="--sheet-width:40rem">
            <div class="sheet-handle"></div>
            <div class="sheet-header">
                <h3 class="sheet-title">Tip of the Day</h3>
                <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
            </div>
            <div class="sheet-body">
                @include('sm.partials.tip-of-day', [
                    'tip' => $tip ?? null,
                    'aiHref' => (($canUseAi ?? false) && $latestSchedules->isNotEmpty())
                        ? route('sm.ai', ['id' => $latestSchedules->first()->id, 'from' => 'dashboard'])
                        : null,
                ])
            </div>
        </div>
    @endif

    @if (! \App\Support\WorkerContext::inWorkerContext() && \App\Support\AutoLock::doorsShown())
        <div class="sheet hidden" id="dashAutoSheet" style="--sheet-width:40rem">
            <div class="sheet-handle"></div>
            <div class="sheet-header">
                <h3 class="sheet-title">Anee Auto</h3>
                <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
            </div>
            <div class="sheet-body">
                @include('auto.partials.card')
            </div>
        </div>
        @include('auto.partials.start')
    @endif

            {{-- Bayani ng Lupa, the anee.io album (a Taglish album, for the home market), in its own window. The music
                 keeps playing when the window closes. --}}
            @if (\App\Support\Region::ph())
                <div class="sheet hidden" id="dashAlbumSheet" style="--sheet-width:42rem">
                    <div class="sheet-handle"></div>
                    <div class="sheet-header">
                        <h3 class="sheet-title">Bayani ng Lupa</h3>
                        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
                    </div>
                    <div class="sheet-body">
                        @include('partials.bayani-album', ['id' => 'dashAlbum', 'h' => 'h2', 'compact' => false])
                    </div>
                </div>
            @endif

            {{-- What's New in Agriculture (the owner, 2026-10-07): the newest
                 farm news roundup on a card of its own, apart from the blog.
                 Its stories' headlines are listed so the farmer sees what is
                 inside before opening it. --}}
            @if (!empty($latestNews))
                @php
                    $wnPost = $latestNews['post'];
                    $wnCover = $wnPost->covers()[0]['url'] ?? null;
                @endphp
                @push('head')
                <style>
                    .wn-card { display: grid; overflow: hidden; border-radius: 1.2rem; text-decoration: none; color: inherit; background: var(--color-white); border: 1px solid var(--color-gray-200);
                        box-shadow: 0 16px 36px -30px rgb(15 23 42 / .6); transition: transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
                    .wn-card:hover { transform: translateY(-2px); box-shadow: 0 22px 40px -28px rgb(15 23 42 / .7); }
                    @media (min-width: 640px) { .wn-card { grid-template-columns: minmax(0, .9fr) minmax(0, 1.1fr); } }
                    .wn-cover { position: relative; min-height: 10rem; background: linear-gradient(135deg, #2d5016, #14250a); }
                    .wn-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
                    .wn-cover::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, transparent 40%, rgb(0 0 0 / .55)); }
                    .wn-tag { position: absolute; right: .75rem; top: .75rem; z-index: 1; display: inline-flex; align-items: center; padding: .32rem .7rem; border-radius: 999px;
                        font-size: .72rem; font-weight: 800; color: #1f1500; background: #f5c518; box-shadow: 0 6px 16px -8px rgb(0 0 0 / .6); }
                    .wn-body { padding: .95rem 1rem 1rem; min-width: 0; }
                    .wn-body small { display: block; font-size: .7rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--color-brand-600); }
                    .wn-title { display: block; margin-top: .25rem; font-family: var(--font-heading); font-weight: 800; font-size: 1.02rem; line-height: 1.3; color: var(--color-gray-900); }
                    /* The stories, each on its own line with a thin rule between (owner, 2026-10-07). */
                    .wn-list { margin-top: .5rem; display: grid; counter-reset: wn; }
                    .wn-list li { position: relative; padding: .5rem 0 .5rem 1.6rem; font-size: .82rem; line-height: 1.4; color: var(--color-gray-700); counter-increment: wn; }
                    .wn-list li + li { border-top: 1px solid var(--color-gray-100); }
                    .wn-list li::before { content: counter(wn); position: absolute; left: 0; top: .55rem; width: 1.15rem; height: 1.15rem; border-radius: 999px; display: grid; place-items: center;
                        font-size: .64rem; font-weight: 800; color: #fff; background: var(--color-brand-600); }
                    .wn-more { display: inline-flex; align-items: center; gap: .35rem; margin-top: .4rem; font-size: .82rem; font-weight: 800; color: var(--color-brand-700); }
                    @media (prefers-reduced-motion: reduce) { .wn-card { transition: none; } }
                </style>
                @endpush
            @endif

            {{-- The Technician's Blog's cards are drawn in its window; their styles load with the page. --}}
            @if (!empty($latestBlog) && $latestBlog->isNotEmpty())
                @include('community.blog.partials.card-css')
            @endif

            {{-- The News Feed, only while the Community is open (closed for now since 2026-11-24). --}}
            @if (\App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open())
            <div class="mt-5 md:mt-6">
                <div class="flex items-center justify-between gap-3 mb-3 px-1">
                    {{-- The signpost, drawn, in place of the house emoji.
                         Sized in em so it follows the heading between the
                         phone's size and the desk's, and aligned on the text
                         rather than the line box so it sits ON the words. --}}
                    {{-- The same picture the community nav's News Feed wears,
                         so the block and the page it opens read as one. --}}
                    <h2 class="text-base md:text-lg font-bold text-gray-900 flex items-center gap-2">
                        <img src="{{ asset('images/newspaper.png') }}" alt=""
                             width="512" height="512"
                             style="width:auto;height:1.15em;flex:none">
                        News Feed
                    </h2>
                    {{-- The same small link as the Technician's Blog's "See all" (2026-10-15, the owner). --}}
                    <a href="{{ route('community.index') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700 shrink-0">See more →</a>
                </div>

                {{-- One button, not a box you scroll past.

                     The composer used to sit open at the top of the homepage
                     wall, four lines of empty textarea between the reader and
                     the posts they came for. It is the same composer — the
                     same ids, the same photo/video/emoji doors — in a sheet
                     that comes up over the page, which is exactly how the
                     community wall asks the same question. --}}
                <div class="wall-bar" id="dashWallBar">
                    <button type="button" id="dashWriteBtn" class="btn btn-outline btn-sm wb-act">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                        <span class="wb-act-lbl">New post</span>
                    </button>
                    <span class="wb-hint">{{ \App\Support\Region::ph() ? "Ano'ng balita sa bukid?" : "What's new on the farm?" }}</span>
                </div>

                <div id="dashWallFeed" data-animate-list>
                    @foreach ($connectedWall as $post)
                        @include('community.partials.feed-post', [
                            'post' => $post,
                            'friendIds' => $friendIds,
                            'followingIds' => $followingIds ?? [],
                            'savedIds' => $savedIds ?? [],
                        ])
                    @endforeach
                </div>
                <a href="{{ route('community.index') }}" id="dashWallEmpty" class="card card-hover block {{ $connectedWall->isEmpty() ? '' : 'hidden' }}">
                    <div class="card-body text-center py-8">
                        <div class="text-3xl mb-2">🌱</div>
                        <h3 class="font-bold text-gray-900">Meet other farmers</h3>
                        <p class="text-sm text-gray-500 mt-1 max-w-sm mx-auto">Share an update above, or connect with other farmers to see their posts here.</p>
                    </div>
                </a>
            </div>
            @endif

        </div>

        {{-- SIDEBAR: AI Technician + Latest Discussions --}}
        <aside class="dash-side space-y-4">
            @include('partials.ad-slot', ['placement' => 'dashboard', 'compact' => true])

            @if (! \App\Support\WorkerContext::canUseCommunity() || ! \App\Support\Community::open())
                {{-- No discussions for a worker: the community is not part of a worker's account. Nor for anyone
                     while the Community is closed (2026-11-24). --}}
            @elseif ($latestDiscussions->isEmpty())
                {{-- Nothing has been said yet. A list headed "Latest
                     Discussions" with one grey row saying so is a card that
                     reports its own emptiness; this one uses the space to
                     explain what the rooms are, to somebody who has never
                     opened one, and points at the door. --}}
                <section class="card dash-invite">
                    <div class="card-body !p-4">
                        <span class="dash-invite-ico" aria-hidden="true">
                            <img src="{{ asset('images/speech-bubbles.png') }}" alt="">
                        </span>
                        <h2>Discussion Groups</h2>
                        <p>Rooms where farmers help each other. Ask about a pest, a buyer's price, or when to plant. Farmers who grew it can answer.</p>
                        <a href="{{ route('community.groups.index', ['from' => 'dashboard']) }}" class="btn btn-primary btn-sm">Browse the groups</a>
                    </div>
                </section>
            @else
            <section class="card">
                <div class="card-body !p-4">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h2 class="flex items-center gap-1.5 text-sm font-bold text-gray-900">
                            <img src="{{ asset('images/speech-bubbles.png') }}" alt="" width="20" height="20" class="shrink-0" style="width:1.25rem;height:1.25rem;">
                            Latest Discussions
                        </h2>
                        <a href="{{ route('community.groups.index', ['from' => 'dashboard']) }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700 shrink-0">See more →</a>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach ($latestDiscussions as $d)
                            <a href="{{ route('community.groups.show', ['id' => $d->groupId, 'from' => 'dashboard']) }}" class="block px-1 py-2.5 hover:bg-gray-50 transition">
                                <p class="text-xs text-gray-400 leading-tight truncate">
                                    <span class="font-semibold text-brand-700">{{ optional($d->group)->name }}</span>
                                    · {{ optional($d->author)->full_name }}
                                </p>
                                @if ($d->title)
                                    <p class="font-bold text-gray-900 text-sm leading-snug mt-0.5 line-clamp-2">{{ $d->title }}</p>
                                @else
                                    <p class="text-sm text-gray-700 leading-snug mt-0.5 line-clamp-2">{{ $snippet($d->body) }}</p>
                                @endif
                                <p class="text-xs text-gray-400 mt-1">
                                    💬 {{ $d->replies?->count() ?? 0 }} {{ \Illuminate\Support\Str::plural('reply', $d->replies?->count() ?? 0) }}
                                    · {{ $d->created_at?->diffForHumans() }}
                                </p>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
            @endif

        </aside>

    </div>


</div>

{{-- Everything the wall's cards and its composer need, about 200 KB of it, only where there is a wall: the Community
     is closed since 2026-11-24 and this page still carried all of it (2026-11-26). --}}
@php $plazaOn = \App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open(); @endphp
@if ($plazaOn)
{{-- The wall's cards work here too, so their sheets have to come along. --}}
@include('community.partials.photo-editor')
@include('community.partials.post-actions')
@include('community.partials.wall-comments-modal')
{{-- Tapping your own photo on the composer asks what is on your mind, the
     same composer the community profile uses. --}}
@include('community.partials.status-modal')
@endif
@endsection

{{-- The dashboard's windows (2026-11-30, the owner): each opens from its icon in Today. --}}
@push('sheets')
<div class="sheet hidden" id="dashTodaySheet" style="--sheet-width:48rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Work for Today and Tomorrow</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
    {{-- TODAY, first under the tiles (2026-11-25, the owner: the dashboard "easier to understand"). The work
         due today and tomorrow is what a farmer opens the app for, so it no longer waits under the tools
         (it sat seven phone screens down once the tools grew to thirty). The shelf shows the seasons with
         work today or tomorrow; a quiet day gets one card that says so, and what is next. --}}
    <section id="dashToday" class="dash-today is-in-sheet">
    @if ($latestSchedules->isNotEmpty())
    <div>
        <div class="flex items-center justify-between gap-3 mb-3 px-1">
            <p class="text-sm text-gray-500"><b class="text-gray-900">{{ $dueToday }}</b> due today · <b class="text-gray-900">{{ $dueTomorrow }}</b> due tomorrow</p>
            <a href="{{ route('sm.index') }}" class="text-sm font-bold text-brand-700 hover:underline shrink-0">All schedules</a>
        </div>

            {{-- One active schedule fills the row; two or more go side by side. --}}
            <div class="grid gap-3 {{ $latestSchedules->count() > 1 ? 'sm:grid-cols-2' : 'grid-cols-1' }}">
                @foreach ($latestSchedules as $schedule)
                    @php
                        [$sBadge, $sLabel] = $scheduleBadge($schedule->status);
                        $next = $scheduleNext[$schedule->id] ?? null;
                    @endphp
                    {{-- Folds the same way the schedules page folds, and
                         remembers it in the same place, so a season you put
                         away stays away wherever you meet it. --}}
                    <div class="card card-hover min-w-0 ds-card" data-schedule-card="{{ $schedule->id }}"
                         style="--sw-t:{{ 10 + ($schedule->id % 7) }}s;--sw-d:-{{ $schedule->id % 11 }}s">
                        <div class="card-body !p-4 flex flex-col gap-3 h-full min-w-0">
                            <button type="button" class="ds-head" data-ds-fold aria-expanded="true"
                                    aria-label="Fold or unfold {{ $schedule->title }}">
                                {{-- The crops growing on this season, exactly as
                                     the schedules page stands them on its
                                     covers. --}}
                                <span class="ds-crops" aria-hidden="true">{{ count($scheduleCrops[$schedule->id] ?? []) ? implode('', $scheduleCrops[$schedule->id]) : '🌱' }}</span>
                                <h3 class="font-bold text-gray-900 leading-snug min-w-0">{{ $schedule->title }}</h3>
                                <span class="ds-chev" aria-hidden="true">
                                    <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </span>
                            </button>
                            <div class="ds-fold-wrap">
                            <div class="ds-body flex flex-col gap-3 h-full min-w-0">

                            {{-- What is next on THIS season: today's work, or
                                 the nearest day that has any. The day is a
                                 heading; the tasks themselves slide, so four
                                 jobs do not become four inches of card. --}}
                            @if ($next)
                                {{-- One strip per day with work on it: today, and tomorrow. --}}
                                @foreach ($next['days'] ?? [$next] as $day)
                                <div class="dn-block {{ $day['isToday'] ? 'is-today' : 'is-tomorrow' }}">
                                    <div class="dn-head">
                                        <span class="dn-when">
                                            <b>{{ $day['label'] ?? ($day['isToday'] ? 'Today' : $day['date']->format('D')) }}</b>
                                            <i>{{ $day['date']->format('M j') }}</i>
                                        </span>
                                        <span class="dn-headtxt">
                                            <b>{{ $day['activities']->count() }} {{ \Illuminate\Support\Str::plural('task', $day['activities']->count()) }}</b>
                                            <i>@if ($day['isToday']) due today @else due tomorrow @endif</i>
                                        </span>
                                        @if ($loop->first)
                                        {{-- When it was last touched, where the
                                             second way in used to be. The
                                             shelf is ordered by this, so the
                                             card should say it — and the one
                                             button at the foot is now the
                                             whole answer to "how do I get in".
                                             --}}
                                        @php
                                            $touched = $schedule->lastTouchedAt
                                                ? \Illuminate\Support\Carbon::parse($schedule->lastTouchedAt)
                                                : $schedule->updated_at;
                                            // abs(): this Carbon returns a SIGNED difference, and a
                                            // season made in May came back as -147699 minutes, which
                                            // is under two and made every card say "Created".
                                            $madeToday = $touched && $schedule->created_at
                                                && abs($touched->diffInMinutes($schedule->created_at)) < 2;
                                        @endphp
                                        <span class="dn-all dn-when-said">
                                            @if ($touched && ! $madeToday)
                                                Updated {{ $touched->timezone('Asia/Manila')->diffForHumans() }}
                                            @else
                                                Created {{ $schedule->created_at?->format('M j, Y') }}
                                            @endif
                                        </span>
                                        @endif
                                    </div>

                                    {{-- One task is not a slider. More than one
                                         slides a whole card at a time, so the
                                         next is never half-shown — a card cut
                                         off at the edge reads as a rendering
                                         fault, not as an invitation. --}}
                                    <div class="dn-slider{{ $day['activities']->count() > 1 ? '' : ' is-single' }}" data-dn-slider>
                                        <button type="button" class="dn-arrow dn-prev" data-dn-prev aria-label="Previous task">
                                            <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                        </button>
                                        <button type="button" class="dn-arrow dn-next" data-dn-next aria-label="Next task">
                                            <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                        </button>
                                    <div class="dn-rail" data-dn-rail>
                                        @foreach ($day['activities'] as $act)
                                            @php
                                                $prio = $act->priority ?: 'medium';
                                                $typeLabel = \App\Models\AsScheduleActivity::ACTIVITY_TYPES[$act->activityType] ?? null;
                                                $hours = match ($act->timeRequired) {
                                                    'whole' => 'Whole day',
                                                    'half' => 'Half day',
                                                    default => null,
                                                };
                                                $lotNames = $act->lots->pluck('lotName')->take(2)->implode(', ');
                                                $moreLots = max(0, $act->lots->count() - 2);
                                            @endphp
                                            <a class="dn-card prio-{{ $prio }}"
                                               href="{{ route('sm.activities', ['id' => $schedule->id, 'from' => 'dashboard']) }}">
                                                <span class="dn-card-top">
                                                    @if ($typeLabel)
                                                        <span class="dn-type">{{ $typeLabel }}</span>
                                                    @endif
                                                    <span class="dn-prio">{{ ucfirst($prio) }}</span>
                                                </span>
                                                {{-- Cut to one line; the whole name is still there to hover or read aloud. --}}
                                                <span class="dn-title" title="{{ $act->activityTitle }}">{{ $act->activityTitle }}</span>
                                                <span class="dn-facts">
                                                    @if ($lotNames)
                                                        <span class="dn-fact">
                                                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2"/></svg>
                                                            {{ $lotNames }}@if ($moreLots) +{{ $moreLots }}@endif
                                                        </span>
                                                    @endif
                                                    @if ($act->workers_count)
                                                        <span class="dn-fact">
                                                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>
                                                            {{ $act->workers_count }}
                                                        </span>
                                                    @endif
                                                    @if ($hours)
                                                        <span class="dn-fact">
                                                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                            {{ $hours }}
                                                        </span>
                                                    @endif
                                                </span>
                                            </a>
                                        @endforeach
                                    </div>
                                    </div>
                                </div>
                                @endforeach
                            @else
                                <p class="dn-quiet">Nothing planned on this season yet.</p>
                            @endif

                            {{-- Local weather for this schedule's lot location(s).
                                 Filled by JS from the deduped /app/weather feed. --}}
                            @if (! $wxPaid)
                                {{-- The weather is for paid plans (2026-11-30). The owner of a farm with no plan is told where it is. --}}
                                @unless (\App\Support\WorkerContext::inWorkerContext())
                                    <a href="{{ route('plans.choose') }}" class="dash-wx-up">
                                        <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path stroke-linecap="round" d="M8 10.5V7a4 4 0 018 0v3.5"/></svg>
                                        The weather and temperature for your lots come with every plan
                                    </a>
                                @endunless
                            @elseif ($scheduleHasLocation[$schedule->id] ?? false)
                                <div data-weather-for="{{ $schedule->id }}" class="dash-wx">
                                    <div class="wx-loading" role="status" aria-label="Loading">
                                        <div class="wx-skel wx-skel-line"></div>
                                        <div class="wx-skel-row">
                                            <div class="wx-skel wx-skel-cell"></div>
                                            <div class="wx-skel wx-skel-cell"></div>
                                            <div class="wx-skel wx-skel-cell"></div>
                                            <div class="wx-skel wx-skel-cell"></div>
                                            <div class="wx-skel wx-skel-cell"></div>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <a href="{{ route('sm.lots', ['id' => $schedule->id, 'from' => 'dashboard']) }}" class="inline-flex items-center gap-1 text-[0.688rem] font-semibold text-brand-600 hover:text-brand-700">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Add a lot address for local weather
                                </a>
                            @endif

                            {{-- One way in, the width of the card, on the same
                                 drifting green the rest of the app's real
                                 buttons ride. The status badge is gone with
                                 the second link: "Setting up" beside a button
                                 was a label nobody asked for, and the card
                                 above it already says what is happening. --}}
                            <div class="mt-auto pt-2">
                                {{-- A season with nothing coming up has no
                                     next-tasks heading to carry the fact, so it
                                     says it here instead of not at all. --}}
                                @unless ($next)
                                    @php
                                        $touched = $schedule->lastTouchedAt
                                            ? \Illuminate\Support\Carbon::parse($schedule->lastTouchedAt)
                                            : $schedule->updated_at;
                                        $madeToday = $touched && $schedule->created_at
                                            && abs($touched->diffInMinutes($schedule->created_at)) < 2;
                                    @endphp
                                    <p class="text-xs text-gray-500 mb-2">
                                        @if ($touched && ! $madeToday)
                                            Updated {{ $touched->timezone('Asia/Manila')->diffForHumans() }}
                                        @else
                                            Created {{ $schedule->created_at?->format('M j, Y') }}
                                        @endif
                                    </p>
                                @endunless
                                <a href="{{ route('sm.activities', ['id' => $schedule->id, 'from' => 'dashboard']) }}"
                                   class="ds-open sweep-fill sweep-green"
                                   style="--sw-t: 12s; --sw-d: -{{ $loop->index * 3 }}s">Open Activities</a>
                            </div>
                            </div>
                            </div>{{-- /.ds-fold-wrap --}}
                        </div>
                    </div>
                @endforeach
            </div>
            {{-- Starting a season belongs on the schedules page, which has
                 its own floating button for it and is one tap away. Here it
                 was a full-width green bar under every visit, for the one
                 errand nobody opens the dashboard to do. --}}
    </div>
    @else
    {{-- A quiet two days still answers "what now?": no schedule yet (start one, or take the tour), or
         nothing due today or tomorrow, and the next task ahead with the way to it. --}}
    <div class="dash-quiet">
        <span class="dash-quiet-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>@if ($scheduleCount > 0)<path d="M9 15l2 2 4-4"/>@endif</svg>
        </span>
        <div class="dash-quiet-txt">
            @if ($scheduleCount === 0)
                <b>No cropping schedule yet</b>
                <p>A cropping schedule is your season's calendar: every task on its day, for each of your lots. Start one and its work shows here each day.</p>
                <div class="dash-quiet-go">
                    @unless (\App\Support\WorkerContext::inWorkerContext())
                        <a href="{{ route('sm.index') }}" class="btn btn-primary btn-sm">Start your first schedule</a>
                    @endunless
                </div>
            @else
                <b>Nothing due today or tomorrow</b>
                @if ($nextAhead)
                    <p>Next: <strong>{{ $nextAhead['title'] }}</strong> on {{ $nextAhead['date']->format('l, F j') }}{{ $nextAhead['schedule'] !== '' ? ', in ' . $nextAhead['schedule'] : '' }}.</p>
                    <div class="dash-quiet-go">
                        <a href="{{ route('sm.activities', ['id' => $nextAhead['scheduleId'], 'from' => 'dashboard']) }}" class="btn btn-primary btn-sm">Open that schedule</a>
                        <a href="{{ route('sm.index') }}" class="dash-quiet-alt">All schedules</a>
                    </div>
                @else
                    <p>Your {{ $scheduleCount === 1 ? 'schedule has' : $scheduleCount . ' schedules have' }} no task on a coming day yet.</p>
                    <div class="dash-quiet-go">
                        <a href="{{ route('sm.index') }}" class="btn btn-primary btn-sm">Open my schedules</a>
                    </div>
                @endif
            @endif
        </div>
    </div>
    @endif
    </section>
    </div>
</div>

<div class="sheet hidden" id="dashAneeSheet" style="--sheet-width:44rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Meet {{ $aiSettings->assistantName }}</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        @php $aneeName = $aiSettings->assistantName; @endphp
            {{-- ===================== Meet the technician =====================
                 Above the wall on purpose: a farmer who has arrived with a
                 question should not have to scroll past everybody else's week
                 to find somewhere to ask it. Ten seconds of her introducing
                 herself, and one button. --}}
            {{-- Drawn for everybody, including the plans that do not include
                 her: an introduction is for the people who have not met her,
                 and hiding it from them hides it from exactly the people it
                 is for. The button below says which of the two doors it is. --}}
            <section class="dash-anee" aria-labelledby="dashAneeH">
                <div class="dash-anee-say">
                    <img class="dash-anee-face" src="{{ $aiSettings->faceUrl() }}" alt="" width="56" height="56">
                    <div class="min-w-0">
                        <h2 class="dash-anee-h" id="dashAneeH">{{ $aneeName }}</h2>
                        <p class="dash-anee-p">Your smart farm technician. Ask about your crops or send a photo. Anee answers 24/7, so you never wait for a technician. Ask in {{ \App\Support\Region::ph() ? 'English or Tagalog' : 'plain English' }}.{{ $canUseAi ? '' : ' The chat comes with ' . \App\Support\Tier::withPlan(\App\Support\Tier::farmUnlocksAt('chat')) . '.' }}</p>
                    </div>
                </div>

                {{-- The film, and no player at all.
                     preload="none" so a homepage on mobile data does not fetch
                     two megabytes nobody pressed play on. The poster is the
                     clip's CLOSING frame, so the card wears the face she
                     leaves you with — and it is the still the card returns to
                     when the film ends, rather than a frozen tail. --}}
                <div class="dash-anee-film" id="dashAneeFilm">
                    <video id="dashAneeVid" class="dash-anee-vid" playsinline preload="none"
                           poster="{{ asset('videos/anee-intro-poster.webp') }}"
                           aria-label="{{ $aneeName }} introduces herself">
                        <source src="{{ asset('videos/anee-intro.mp4') }}" type="video/mp4">
                    </video>
                    {{-- The only control there is. It shows as a dot in the
                         corner and reaches across the whole still, so a tap
                         anywhere starts it and anywhere stops it again. --}}
                    <button type="button" class="dash-anee-play" id="dashAneePlay" aria-label="Play the introduction">
                        <span class="dash-anee-playdot">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72L19 12 8 5.14z"/></svg>
                        </span>
                    </button>
                </div>

                {{-- The words alone, on the same drifting green four other
                     buttons in this app already ride. An icon either side of
                     three words was two decorations on the one thing the card
                     is asking for. --}}
                {{-- A worker is never sent to the shop: if this farm's plan
                     does not carry her, the button says so and stays put. --}}
                @php $__aneeShop = ! $canUseAi && \App\Support\WorkerContext::inWorkerContext(); @endphp
                <a href="{{ $canUseAi ? route('ai.home') : ($__aneeShop ? '#' : route('plans.choose', ['to' => \App\Support\Tier::farmUnlocksAt('chat')])) }}"
                   class="dash-anee-go sweep-fill sweep-green" style="--sw-t: 13s; --sw-d: -4s"
                   @if ($__aneeShop) data-tier-lock="{{ \App\Support\Tier::farmUnlocksAt('chat') }}" data-lock-say="Chat with {{ $aneeName }} is not part of this farm's plan." @endif>
                    {{ $canUseAi ? 'Chat with ' . $aneeName : 'Unlock ' . $aneeName }}
                </a>

            </section>
    </div>
</div>

@if (!empty($latestNews))
@php
    $wnPost = $latestNews['post'];
    $wnCover = $wnPost->covers()[0]['url'] ?? null;
@endphp
<div class="sheet hidden" id="dashNewsSheet" style="--sheet-width:44rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">What's New in Agriculture</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
                <section aria-labelledby="dashNewsH">
                    <div class="flex items-center justify-between gap-3 mb-3 px-1 sr-only">
                        <h2 id="dashNewsH" class="flex items-center gap-2 text-base md:text-lg font-bold text-gray-900">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 text-brand-600" style="width:1.3rem;height:1.3rem" aria-hidden="true"><path d="M4 5h13v13a2 2 0 002 2H6a2 2 0 01-2-2V5z"/><path d="M17 9h3v9a2 2 0 01-2 2"/><path d="M8 9h5M8 13h5M8 17h3"/></svg>
                            What's New in Agriculture
                        </h2>
                        <a href="{{ route('community.blog') }}" class="text-xs font-semibold text-brand-600 hover:text-brand-700 shrink-0">All news →</a>
                    </div>
                    <a href="{{ route('community.blog.show', ['id' => $wnPost->id, 'from' => 'dashboard']) }}" class="wn-card">
                        <div class="wn-cover">
                            @if ($wnCover)<img src="{{ $wnCover }}" alt="" loading="lazy">@endif
                            @if ($latestNews['range'])<span class="wn-tag">{{ $latestNews['range'] }}</span>@endif
                        </div>
                        <div class="wn-body">
                            <small>The latest roundup</small>
                            <span class="wn-title">{{ $wnPost->title }}</span>
                            @if ($latestNews['stories'])
                                <ol class="wn-list">
                                    @foreach ($latestNews['stories'] as $wnStory)
                                        <li>{{ $wnStory }}</li>
                                    @endforeach
                                </ol>
                            @endif
                            <span class="wn-more">Read all and why they matter →</span>
                        </div>
                    </a>
                </section>
        @if (($newsList ?? collect())->count() > 1)
            <p class="dash-sheet-sub">Earlier roundups</p>
            <ul class="dash-news-more">
                @foreach ($newsList->skip(1) as $nl)
                    <li><a href="{{ route('community.blog.show', ['id' => $nl->id, 'from' => 'dashboard']) }}">
                        <span>{{ $nl->title }}</span>
                        <i>{{ optional($nl->publishedAt)->timezone('Asia/Manila')?->format('M j') }}</i>
                    </a></li>
                @endforeach
            </ul>
        @endif
        <a href="{{ route('community.blog') }}" class="dash-sheet-all">All the news →</a>
    </div>
</div>
@endif

@if (!empty($latestBlog) && $latestBlog->isNotEmpty())
<div class="sheet hidden" id="dashBlogSheet" style="--sheet-width:52rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">From the Technician's Blog</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <div class="blog-grid blog-grid-inset">
                        @include('community.blog.partials.cards', ['posts' => $latestBlog->take(6), 'blogFrom' => 'dashboard'])
                    </div>
        <a href="{{ route('community.blog') }}" class="dash-sheet-all">See every article →</a>
    </div>
</div>
@endif
@endpush

@push('scripts')
{{-- The "tasks due today" tile glides to TODAY, and a quiet day's "See how anee.io works" opens the tour card's
     own story (2026-11-25). --}}
<script>
(() => {
    const still = () => matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('sm-still');
    document.querySelectorAll('[data-dash-jump]').forEach((a) => a.addEventListener('click', (e) => {
        const to = document.getElementById('dashToday');
        if (!to) return;
        e.preventDefault();
        to.scrollIntoView({ behavior: still() ? 'auto' : 'smooth', block: 'start' });
    }));
    document.querySelectorAll('[data-open-tour]').forEach((b) => b.addEventListener('click', () => {
        window.closeSheet?.('dashTodaySheet');
        const open = document.getElementById('hwcOpen');
        if (open) open.click(); else location.hash = 'how-it-works';
    }));
})();
</script>
{{-- The co-farmer feed reuses the wall's post cards, so it needs the same
     community JS: reactions, comment form, emoji, photo, mentions, modal. --}}
@include('community.partials.lightbox-js')
@if ($plazaOn)
@include('community.partials.emoji-js')
@include('community.partials.comment-tools-js')
@include('community.partials.react-js')
@include('community.partials.mention-js')
@include('community.partials.wall-comment-js')
@include('community.partials.video-js')
@include('community.partials.composer-preview-js')
@include('community.partials.avatar-zoom')
{{-- The wall on this page draws the very same cards the community wall
     does, data-view markers and all — and the script that watches them
     was never included here, so a post read on the home screen was
     never counted as read. --}}
@include('community.partials.views-js')
@include('community.partials.mutual-js')
@endif

@push('scripts')
<script>
/* Folding a season on the home page.
 *
 * It shares the schedules page's memory — the same key, keyed to the farm —
 * because it is the same question about the same seasons. Put one away on
 * either page and it is away on both. */
(function dashFold() {
    const KEY = 'smFolded:' + @json(\App\Support\WorkerContext::effectiveOwnerId());

    const read = () => {
        try { return new Set(JSON.parse(localStorage.getItem(KEY) || '[]')); }
        catch (_) { return new Set(); }
    };
    const write = (set) => {
        try { localStorage.setItem(KEY, JSON.stringify([...set])); } catch (_) {}
    };

    const cards = () => document.querySelectorAll('.ds-card[data-schedule-card]');

    // Armed only for the length of a fold; see the note beside the CSS.
    function arm(card) {
        card.classList.add('is-folding');
        clearTimeout(card.__foldTimer);
        card.__foldTimer = setTimeout(() => card.classList.remove('is-folding'), 340);
    }

    function apply() {
        const folded = read();
        cards().forEach((card) => {
            const on = folded.has(String(card.dataset.scheduleCard));
            card.classList.toggle('is-folded', on);
            card.querySelector('[data-ds-fold]')?.setAttribute('aria-expanded', on ? 'false' : 'true');
        });
    }

    document.addEventListener('click', (e) => {
        const head = e.target.closest('[data-ds-fold]');
        if (!head) return;
        const card = head.closest('.ds-card[data-schedule-card]');
        if (!card) return;
        const folded = read();
        const id = String(card.dataset.scheduleCard);
        const now = !card.classList.contains('is-folded');
        arm(card);
        card.classList.toggle('is-folded', now);
        head.setAttribute('aria-expanded', now ? 'false' : 'true');
        now ? folded.add(id) : folded.delete(id);
        write(folded);
    });

    apply();
})();

(function dashToday() {
    /* Each day's tasks slide one whole card at a time.
     *
     * The arrows belong to the gesture, not to the card. They appear as you
     * start moving the list and fade out once you stop, so a card sitting
     * still is just the task — no furniture over it. Which of the two shows
     * still depends on there being somewhere to go, so the last card never
     * offers a way forward that does nothing.
     *
     * They stay awake while the pointer is on one of them, because an arrow
     * that vanishes from under the cursor cannot be clicked. */
    const REST = 1100;      // how long they linger after the last movement

    document.querySelectorAll('[data-dn-slider]').forEach((slider) => {
        const rail = slider.querySelector('[data-dn-rail]');
        const prev = slider.querySelector('[data-dn-prev]');
        const next = slider.querySelector('[data-dn-next]');
        if (!rail || slider.classList.contains('is-single')) return;

        let sleep = null;
        let held = false;   // the pointer is resting on an arrow

        const reach = () => {
            // A pixel of slack: sub-pixel scroll positions never land exactly
            // on the end, and without it the last arrow never turns off.
            const max = rail.scrollWidth - rail.clientWidth;
            prev.classList.toggle('can-go', rail.scrollLeft > 2);
            next.classList.toggle('can-go', rail.scrollLeft < max - 2);
        };

        const wake = () => {
            reach();
            slider.classList.add('is-live');
            clearTimeout(sleep);
            sleep = setTimeout(() => { if (!held) slider.classList.remove('is-live'); }, REST);
        };

        const step = (dir) => {
            const card = rail.querySelector('.dn-card');
            const by = card ? card.getBoundingClientRect().width + 8 : rail.clientWidth;
            rail.scrollBy({ left: dir * by, behavior: 'smooth' });
        };

        // Anything that moves the list, or is about to.
        rail.addEventListener('scroll', wake, { passive: true });
        rail.addEventListener('pointerdown', wake, { passive: true });
        rail.addEventListener('touchstart', wake, { passive: true });
        rail.addEventListener('wheel', wake, { passive: true });

        [prev, next].forEach((btn) => {
            btn.addEventListener('click', () => step(btn === prev ? -1 : 1));
            btn.addEventListener('pointerenter', () => { held = true; wake(); });
            btn.addEventListener('pointerleave', () => { held = false; wake(); });
        });

        window.addEventListener('resize', reach);
        reach();
    });

    /* The blog's covers are written by the mother site, onto its disk. When
       this app cannot serve one — a fresh deploy on an ephemeral disk is the
       usual reason — fall back to the mother's copy, and to the placeholder
       if that is gone too. A broken-image icon is the one outcome nobody
       should ever see. */
    document.querySelectorAll('[data-cover]').forEach((img) => {
        img.addEventListener('error', function onErr() {
            const alt = img.getAttribute('data-cover-alt');
            if (alt && img.src !== alt) { img.src = alt; return; }
            img.removeEventListener('error', onErr);
            const holder = img.parentElement;
            if (holder) holder.innerHTML = '<div class="w-full h-full flex items-center justify-center text-3xl">🌾</div>';
        });
    });
})();
</script>
@endpush

@if ($plazaOn)
{{-- Dashboard wall composer — posts to your own wall (the same wall shown in
     /app/community and on your profile). Photo + video (upload or record). --}}
<script>
(() => {
    const host = document.getElementById('dashComposer');
    if (!host) return;
    const body = document.getElementById('dashPostBody');
    const btn = document.getElementById('dashPostBtn');
    const feed = document.getElementById('dashWallFeed');
    const empty = document.getElementById('dashWallEmpty');
    const imageInput = document.getElementById('dashImage');
    const POST_URL = @json(route('community.wall.post', ['userId' => auth()->id()]));
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';

    const camInput = document.getElementById('dashCamera');
    const shotsRow = document.getElementById('dashShots');

    /* The wall composer's own model: one list holds every picture — files
     * to upload and pictures already kept here — and each door only adds to
     * it. Eight at most, the same ceiling the wall keeps. */
    const MAX_SHOTS = 8;
    const shots = [];

    function paintShots() {
        if (!shotsRow) return;
        shotsRow.classList.toggle('hidden', shots.length === 0);
        shotsRow.innerHTML = shots.map((sh, i) =>
            '<span class="comp-shot-one"><img src="' + sh.url + '" alt="">'
            + '<button type="button" data-shot="' + i + '" aria-label="Remove photo">✕</button></span>').join('');
    }
    shotsRow?.addEventListener('click', (e) => {
        const rm = e.target.closest('[data-shot]');
        if (!rm) return;
        const gone = shots.splice(Number(rm.dataset.shot), 1)[0];
        // Object URLs are ours to release; a long session leaks them otherwise.
        if (gone && gone.file) { try { URL.revokeObjectURL(gone.url); } catch (_) {} }
        paintShots();
    });
    function addFile(f) {
        if (!f) return;
        if (shots.length >= MAX_SHOTS) { toast('A post can have up to 8 photos.', 'error'); return; }
        shots.push({ file: f, url: URL.createObjectURL(f) });
    }
    function addPick(item) {
        if (!item || !item.path) return;
        if (shots.length >= MAX_SHOTS) { toast('A post can have up to 8 photos.', 'error'); return; }
        if (shots.some((sh) => sh.path === item.path)) return;   // the same picture twice is once
        shots.push({ path: item.path, url: item.url || '' });
    }
    function clearPhoto() {
        shots.forEach((sh) => { if (sh.file) { try { URL.revokeObjectURL(sh.url); } catch (_) {} } });
        shots.length = 0;
        imageInput.value = '';
        if (camInput) camInput.value = '';
        paintShots();
    }

    // Door one: this device. One photo still goes through the editor —
    // filters, a word, an arrow at the thing you mean. Several do not: five
    // photos would be five trips through it.
    imageInput?.addEventListener('change', async () => {
        const picked = [...(imageInput.files || [])];
        if (picked.length === 1 && window.smEditInto) {
            await window.smEditInto(imageInput);
            addFile((imageInput.files || [])[0]);
        } else {
            picked.forEach(addFile);
        }
        imageInput.value = '';
        paintShots();
    });
    // Door two: the camera, straight in.
    camInput?.addEventListener('change', () => {
        addFile((camInput.files || [])[0]);
        camInput.value = '';
        paintShots();
    });

        /* The chooser: the wall's three doors, in the same order. */
    document.getElementById('dashPhotoBtn')?.addEventListener('click', () => window.openSheet?.('dashPhotoSheet'));
    document.getElementById('dashSrcUpload')?.addEventListener('click', () => {
        window.closeSheet?.('dashPhotoSheet');
        imageInput?.click();
    });
    document.getElementById('dashSrcCamera')?.addEventListener('click', () => {
        window.closeSheet?.('dashPhotoSheet');
        camInput?.click();
    });
    document.getElementById('dashSrcGallery')?.addEventListener('click', () => {
        window.closeSheet?.('dashPhotoSheet');
        if (typeof window.smPickMedia !== 'function') { toast('The gallery is not available here.', 'error'); return; }
        // The picker overlays every sheet (its own layer sits above them),
        // so the composer stays where it is and is simply there again when
        // the picker goes — the same arrangement the wall's composer uses.
        /* Tap to collect, then one button to bring them all — the picker's
         * multi mode, with room for whatever the post has not already taken. */
        window.smPickMedia({
            allSchedules: true, kinds: 'image', title: 'From your gallery',
            multiple: true,
            max: Math.max(1, MAX_SHOTS - shots.length),
            onPick: (item) => { addPick(item); paintShots(); },
        });
    });
    /* ---- Clips: the comment box's model, worn by the composer -------------
     * One list holds every clip — files to upload and gallery references —
     * capped at three alongside whatever the record button holds. Tiles sit
     * in their own strip with a ✕ apiece. */
    const MAX_CLIPS = 3;
    const clips = [];
    const clipsRow = document.getElementById('dashClips');
    /* The record button's slot lives on the composer element; asked for by
     * id, because this block runs before the submit handler names it. */
    const clipTally = () => {
        const h = document.getElementById('dashComposer');
        return clips.length + ((h && window.plazaVideoFile && window.plazaVideoFile(h)) ? 1 : 0);
    };
    function paintClips() {
        if (!clipsRow) return;
        clipsRow.classList.toggle('hidden', clips.length === 0);
        clipsRow.innerHTML = clips.map((c, i) =>
            '<span class="comp-shot-one is-clip">' + (c.url ? '<img src="' + c.url + '" alt="">' : '')
            + '<button type="button" data-clip="' + i + '" aria-label="Remove video">✕</button></span>').join('');
    }
    clipsRow?.addEventListener('click', (e) => {
        const rm = e.target.closest('[data-clip]');
        if (!rm) return;
        const gone = clips.splice(Number(rm.dataset.clip), 1)[0];
        if (gone && gone.file) { try { URL.revokeObjectURL(gone.url); } catch (_) {} }
        paintClips();
    });
    function addClipFile(f) {
        if (!f) return;
        if (clipTally() >= MAX_CLIPS) { toast('A post can have up to 3 videos.', 'error'); return; }
        clips.push({ file: f, url: '' });
    }
    function addClipPick(item) {
        if (!item || !item.path) return;
        if (clipTally() >= MAX_CLIPS) { toast('A post can have up to 3 videos.', 'error'); return; }
        if (clips.some((c) => c.path === item.path)) return;
        clips.push({ path: item.path, url: item.posterUrl || item.url || '' });
    }
    function clearClips() {
        clips.length = 0;
        const vf = document.getElementById('dashVideoFiles');
        if (vf) vf.value = '';
        paintClips();
    }
    document.getElementById('dashVideoBtn')?.addEventListener('click', () => window.openSheet?.('dashVideoSheet'));
    document.getElementById('dashVSrcUpload')?.addEventListener('click', () => {
        window.closeSheet?.('dashVideoSheet');
        document.getElementById('dashVideoFiles')?.click();
    });
    document.getElementById('dashVideoFiles')?.addEventListener('change', (e) => {
        [...(e.target.files || [])].forEach(addClipFile);
        e.target.value = '';
        paintClips();
    });
    document.getElementById('dashVSrcGallery')?.addEventListener('click', () => {
        window.closeSheet?.('dashVideoSheet');
        if (typeof window.smPickMedia !== 'function') { toast('The gallery is not available here.', 'error'); return; }
        window.smPickMedia({
            allSchedules: true, kinds: 'video', title: 'From your gallery',
            multiple: true,
            max: Math.max(1, MAX_CLIPS - clipTally()),
            onPick: (item) => { addClipPick(item); paintClips(); },
        });
    });


    // Grow the textarea with content.
    body?.addEventListener('input', () => { body.style.height = 'auto'; body.style.height = Math.min(body.scrollHeight, 200) + 'px'; });

    /* The door. The composer lives in a sheet now, so writing a post starts
       with saying you want to — and the cursor is in the box by the time the
       sheet has finished coming up. */
    document.getElementById('dashWriteBtn')?.addEventListener('click', () => {
        window.openSheet?.('dashComposerSheet');
        window.smFocus?.(body, { delay: 140 });
    });

    btn?.addEventListener('click', async () => {
        const text = body.value.trim();
        const vid = window.plazaVideoFile ? window.plazaVideoFile(host) : null;
        if (!text && !shots.length && !clips.length && !vid) { toast('Write something or add a photo or video.', 'error'); return; }
        const prev = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = (vid || shots.length > 2) ? 'Uploading…' : 'Posting…';
        try {
            const fd = new FormData();
            if (text) fd.append('body', text);
            // Files go up; a picture the app already keeps travels as its path.
            shots.forEach((sh) => {
                if (sh.file) fd.append('images[]', sh.file);
                else if (sh.path) fd.append('galleryPaths[]', sh.path);
            });
            if (vid) fd.append('video', vid);
            // The clip list splits the way a comment's does.
            clips.forEach((c) => {
                if (c.file) fd.append('videos[]', c.file);
                else if (c.path) fd.append('galleryVideoPaths[]', c.path);
            });
            fd.append('render', 'feed');
            const res = await fetch(POST_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' }, body: fd });
            const data = await res.json();
            if (!data.success) { toast(data.message || 'Could not post. Please try again.', 'error'); return; }
            if (feed && data.data?.html) {
                feed.insertAdjacentHTML('afterbegin', data.data.html);
                const added = feed.firstElementChild;
                if (added) { added.classList.add('plaza-comment-enter'); added.addEventListener('animationend', () => added.classList.remove('plaza-comment-enter'), { once: true }); }
            }
            if (empty) empty.classList.add('hidden');
            body.value = ''; body.style.height = 'auto';
            clearPhoto();
            window.plazaClearVideo && window.plazaClearVideo(host);
            clearClips();
            window.closeSheet?.('dashComposerSheet');
            toast('Posted to your wall.');
        } catch (_) { toast('Could not connect. Please try again.', 'error'); }
        finally { btn.disabled = false; btn.innerHTML = prev; }
    });
})();
</script>

@endif

{{-- Every sky the app can draw, and the colours that go with them. --}}
@include('partials.weather-scenes')
{{-- The calendar on the Cropping Schedules heading. --}}
@include('partials.farm-scenes')

{{-- Per-schedule weather: one deduped fetch fills every schedule card's
     [data-weather-for] slot. Fetched after paint so Open-Meteo never blocks the
     dashboard; each card degrades to nothing on failure. --}}
<script>
(() => {
    /* The greeting is held until this runs.
     *
     * "Magandang umaga" is true at six on any morning, and the forecast can
     * arrive a second later and make it "Mabagyong umaga" — which is a better
     * greeting and a worse thing to watch happen. So the card sits invisible
     * until the answer is in, and is uncovered whatever the answer turns out
     * to be, including no answer at all. */
    const hero = document.getElementById('dashHero');
    let shown = false;
    const showHero = () => {
        if (shown) return;
        shown = true;
        hero && hero.classList.remove('is-waiting');
    };
    /* A slow network is not a reason to withhold somebody's own name. Three
       and a half seconds is longer than this call has ever taken and short
       enough that nobody is left looking at a gap. */
    setTimeout(showHero, 3500);
    /* No plan: no forecast is asked for (2026-11-30), so there is nothing to wait for. */
    if (!@json($wxPaid)) { showHero(); return; }

    const slots = Array.from(document.querySelectorAll('[data-weather-for]'));
    /* The greeting looks out of the window whether or not a season's card
       is on the page to show the days. It used to ask only when there was
       a card to fill, so a farmer with a located lot and nothing planned
       today was greeted by the clock; the ask is cheap, and answers at
       once for an account with no located lot at all. */
    const esc = window.escapeHtml || ((s) => String(s == null ? '' : s));

    // The forecast always starts on today, so day index 0 is today — mark it by
    // index rather than a (possibly cached) flag, so the green marker is reliable.
    /* Which sky each day is. The forecast hands over the WMO code and the
       day's high, which is all wxKeyFor needs — and a thirty-six degree
       clear day is a different working day from a twenty-eight degree one,
       which is the distinction an emoji cannot make. */
    const skyOf = (d) => (window.wxKeyFor ? window.wxKeyFor(d.code, false, d.max) : 'cloudy');

    function dayCell(d, isToday) {
        // A day past the tier's horizon arrives as a locked husk: name and
        // date, no forecast. It stands in the row greyed with a lock, and
        // tapping it opens the upgrade sheet — the missing days SELL.
        if (d.locked) {
            return `<div class="flex-1 min-w-0 text-center rounded-lg px-1 py-1.5 wx-locked-day" data-tier-lock="{{ \App\Support\Tier::unlocksAt('weatherDays') }}" data-lock-say="{{ \App\Support\Tier::say(\App\Support\Tier::unlocksAt('weatherDays'), 'The full 5 day forecast comes with {plan}. Your plan shows today and tomorrow.') }}">
                <p class="text-[0.625rem] font-bold text-gray-400 truncate">${esc(d.dow || '')}</p>
                <div class="dash-wx-art" style="display:flex;align-items:center;justify-content:center;opacity:.55"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:1.1rem;height:1.1rem;color:var(--color-gray-400)"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></div>
                <p class="text-[0.562rem] font-bold text-gray-400">Locked</p>
            </div>`;
        }
        const today = isToday || d.isToday;
        const key = skyOf(d);
        const name = window.wxName ? window.wxName(key, (window.ANEE_REGION || {}).ph !== false) : (d.text || '');
        // The drawing replaces the emoji: a rain cell now actually rains.
        const art = window.wxSky ? window.wxSky(key, 42) : `<div class="text-xl">${d.emoji}</div>`;
        return `<div class="flex-1 min-w-0 text-center rounded-lg px-1 py-1.5">
            <p class="text-[0.625rem] font-bold ${today ? 'wx-today-label' : 'text-gray-500'} truncate">${esc(today ? 'Today' : d.dow)}</p>
            <div class="dash-wx-art" title="${esc(name)}">${art}</div>
            <p class="text-[0.688rem] font-bold ${today ? 'wx-today-label' : 'text-gray-800'}">${d.max != null ? d.max + '°' : ''}<span class="text-gray-400 font-medium">${d.min != null ? (d.max != null ? '/' : '') + d.min + '°' : ''}</span></p>
            ${d.pop != null ? `<p class="text-[0.562rem] font-semibold text-blue-500">${d.pop}%</p>` : ''}
        </div>`;
    }

    function locBlock(loc) {
        if (!loc) return '';
        if (loc.ok === false) {
            return `<p class="text-[0.688rem] text-gray-400 mt-2 pt-2 border-t border-gray-100">Could not get the weather for ${esc(loc.place || 'this place')}</p>`;
        }
        /* The panel takes today's colour and today's advice.
         *
         * A row of temperatures says what the sky will do; it does not say
         * what to do about it, which is the only reason anybody opens a
         * forecast. The line underneath is the answer — hold the spraying,
         * bring the grain in, do the heavy work before ten — and the tint
         * behind the whole panel is the same sky said in colour, so a
         * farmer knows what kind of week it is before reading a number. */
        const todayKey = loc.days && loc.days.length ? skyOf(loc.days[0]) : 'cloudy';
        const hue = window.wxHue ? window.wxHue(todayKey) : '';
        const advice = window.wxAdvice ? window.wxAdvice(todayKey) : '';
        const name = window.wxName ? window.wxName(todayKey, (window.ANEE_REGION || {}).ph !== false) : '';
        /* The sky right now, where the plan reads it (paid tiers): the
           temperature and the word for it, ahead of the day's summary. And
           how fresh the days are -- a forecast is re-asked on load once an
           hour has passed, and the stamp is how you can tell it did. */
        const nowBit = loc.now && loc.now.temp != null
            ? ` · <b>${esc(String(loc.now.temp))}°</b> ${esc(String(loc.now.text || '').toLowerCase())} now`
            : (name ? ` · <b>${esc(name)}</b>` : '');
        const asOf = loc.fetchedAt ? window.wxAsOf?.(loc.fetchedAt) : '';
        return `<div class="dash-wx-panel ${hue} mt-2">
            <p class="dash-wx-place truncate">${esc(loc.place)}${nowBit}${asOf ? ` <span class="dash-wx-asof">${esc(asOf)}</span>` : ''}</p>
            <div class="flex gap-1">${loc.days.map((d, i) => dayCell(d, i === 0)).join('')}</div>
            ${advice ? `<p class="dash-wx-advice">${esc(advice)}</p>` : ''}
        </div>`;
    }

    async function load() {
        let data;
        try {
            const res = await fetch(@json(route('app.weather')), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            data = await res.json();
        } catch (_) { slots.forEach((s) => { s.style.display = 'none'; }); return; }

        if (!data || !data.success || !data.data) { slots.forEach((s) => { s.style.display = 'none'; }); return; }
        const locations = data.data.locations || {};
        const schedules = data.data.schedules || {};

        /* The greeting looks out of the window.
         *
         * Only when the sky is actually worth naming: a twenty percent
         * chance of rain does not make it a maulang umaga, so a wet key has
         * to come with a real probability behind it before it takes the
         * word. Everything else — a clear sky, a hot day, a windy one — is
         * the code the forecast gave us and needs no second opinion.
         *
         * The first location on the list is the one that speaks. A farmer
         * with two farms is standing in one of them, and the alternative is
         * a greeting that hedges. */
        (function greetByWeather() {
            const mark = document.getElementById('dashHeroMark');
            const word = document.getElementById('dashGreetWord');
            if (!mark || !word || !window.wxKeyFor) return;
            const first = Object.values(locations).find((l) => l && l.ok !== false && (l.days || []).length);
            if (!first) return;
            const today = first.days[0];
            /* The sky as it is right now, where the plan reads it (paid
               tiers, at most twenty minutes old): what is actually out of
               the window beats the day's summary, and a wet reading needs
               no probability behind it -- it is raining. Without it, the
               day's forecast speaks as before. */
            const now = first.now && first.now.code != null ? first.now : null;
            const night = now ? !now.isDay : mark.getAttribute('data-night') === '1';
            const key = now
                ? window.wxKeyFor(now.code, night, now.feels != null ? now.feels : now.temp)
                : window.wxKeyFor(today.code, night, today.max);
            const wet = ['rain', 'heavy_rain', 'showers', 'drizzle', 'storm'].includes(key);
            if (!now && wet && (today.pop == null || today.pop < 60)) return;
            const meta = (window.WX_SKIES || {})[key];
            if (!meta || !meta.greeting) return;

            word.textContent = meta.greeting + ' ' + (mark.getAttribute('data-time-word') || '');
            // The hour's own scene steps aside for the weather's.
            mark.classList.add('is-weather');
            mark.innerHTML = window.wxSky(key);
            mark.setAttribute('title', meta.label);
        })();

        slots.forEach((slot) => {
            const id = slot.getAttribute('data-weather-for');
            const keys = schedules[id] || [];
            if (!keys.length) { slot.style.display = 'none'; return; }
            const html = keys.map((k) => locBlock(locations[k])).join('');
            if (html) { slot.innerHTML = html; slot.classList.add('wx-ready'); }   // fades the forecast up
            else slot.style.display = 'none';
        });
    }
    // Every ending — answered, refused, thrown — ends with the greeting on
    // screen. There is no path through this function that may leave it hidden.
    load().catch(() => {}).then(showHero);
})();
</script>
@endpush


@if ($plazaOn)
@push('sheets')
{{-- The homepage's composer, in the same sheet the community wall's lives in.
     Moved here rather than rewritten: the ids the dashboard's JS binds to are
     exactly the ones it had when it sat open on the page. --}}
<div class="sheet hidden" id="dashComposerSheet" style="--sheet-width:36rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Write a post</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    {{-- A shade more headroom than the wall's sheet: this cloud rides
         higher over its avatar, and at 1rem its top edge sat under the
         header rule. --}}
    <div class="sheet-body" style="padding-top:2.3rem;padding-bottom:1.1rem">
        <div id="dashComposer" data-video-host>
            {{-- The wall form's head: the cloud over your face (still the
                 button that sets what is on your mind), your name beside it,
                 the fields full-width below — the same shape the community
                 wall and a discussion's Start-a-topic now share. --}}
            <div class="comp-top">
                <button type="button" id="dashMe" class="dash-me status-cloud-wrap shrink-0" title="Set what's on your mind" data-status-bubble>
                    <span class="status-cloud dash-me-cloud{{ filled(auth()->user()?->statusBubble) ? '' : ' is-empty' }}" id="dashMeBubble">
                        <span class="status-cloud-text" data-status-text data-empty-label="💭 What's on your mind?">{{ auth()->user()?->statusBubble ?: "💭 What's on your mind?" }}</span>
                    </span>
                    <span class="avatar avatar-md {{ \App\Support\CommunityAvatar::hue(auth()->user()->full_name ?? '?') }} overflow-hidden"
                          data-me-avatar data-initials="{{ auth()->user()->initials ?? '?' }}">
                        @if (auth()->user()?->avatarPath)
                            <img src="{{ \App\Support\MediaStore::url(auth()->user()->avatarPath) }}" alt="" class="w-full h-full object-cover">
                        @else
                            {{ auth()->user()->initials ?? '?' }}
                        @endif
                    </span>
                </button>
                <div class="min-w-0 grow">
                    <p class="text-sm leading-tight font-semibold text-gray-900">{{ auth()->user()->full_name }}</p>
                    <p class="text-xs text-gray-400">Posting to your wall</p>
                </div>
            </div>
            <textarea id="dashPostBody" data-mentionable data-preview="#dashPreview" rows="4" maxlength="5000" class="form-textarea w-full dash-comp-box" placeholder="Ask a question or share news from your farm"></textarea>
            <div id="dashPreview" class="cp-preview" style="display:none"><span class="cp-label">Preview</span><div class="cp-body"></div></div>

            {{-- What is coming with the post, shown as itself — the wall's
                 strip of tiles, one ✕ apiece. --}}
            <div class="comp-shots hidden" id="dashShots"></div>
            <div class="comp-shots hidden" id="dashClips"></div>
            <span class="js-video-chip mt-2 items-center gap-2 text-xs font-semibold text-gray-600" style="display:none">
                <span class="js-video-name"></span>
                <button type="button" class="js-video-clear text-red-600 font-bold">Remove</button>
            </span>

            {{-- The ways to add to it, said out loud — the wall's bar. --}}
            <div class="comp-add comp-add-box">
                <span class="comp-add-lbl">Add to your post</span>
                <div class="comp-add-row">
                    {{-- One door to three ways in — this device, the camera,
                         or the pictures the app already keeps, exactly as the
                         wall's composer offers them. --}}
                    <button type="button" class="wall-act" id="dashPhotoBtn" title="Add a photo" aria-label="Add a photo">
                        <svg class="w-5 h-5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </button>
                    <input type="file" id="dashImage" accept="image/jpeg,image/png,image/webp" class="hidden" multiple>
                    {{-- capture= asks the phone for its camera rather than its files. --}}
                    <input type="file" id="dashCamera" accept="image/*" capture="environment" class="hidden">
                    {{-- Two doors behind one icon — upload or the gallery —
                         the same pair a comment's video button offers. --}}
                    <button type="button" class="wall-act" id="dashVideoBtn" title="Add a video" aria-label="Add a video">
                        <svg class="w-5 h-5 text-blue-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    </button>
                    <input type="file" id="dashVideoFiles" accept="video/*" class="hidden" multiple>
                    <button type="button" class="wall-act js-video-record" title="Record a video" aria-label="Record a video">
                        <svg class="w-5 h-5 text-red-500 shrink-0" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4.5" fill="currentColor"/></svg>
                    </button>
                    <input type="file" class="js-video-file hidden" accept="video/*">
                    <button type="button" class="wall-act js-emoji-btn" data-target="dashPostBody" title="Add an emoji" aria-label="Add an emoji">
                        <svg class="w-5 h-5 text-amber-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </button>
                </div>
            </div>

            <button type="button" id="dashPostBtn" class="btn btn-primary comp-send">Post</button>
        </div>
    </div>
</div>


{{-- Where a clip comes from — the comment box's two doors, in a sheet.
     Filming stays its own button beside the icon, because a phone already
     looking at the thing should not have to read a menu first. --}}
<div class="sheet hidden" id="dashVideoSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Add a video</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1.1rem">
        <div class="plaza-srcs">
            <button type="button" class="plaza-src" id="dashVSrcUpload">
                <span class="plaza-src-ic"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 17v1.5A2.5 2.5 0 006.5 21h11a2.5 2.5 0 002.5-2.5V17"/></svg></span>
                <span class="plaza-src-t"><b>Upload from phone</b><small>One or more clips, up to 1 minute each.</small></span>
                <svg class="plaza-src-go" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
            </button>
            <button type="button" class="plaza-src" id="dashVSrcGallery">
                <span class="plaza-src-ic"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v9a2 2 0 01-2 2H6a2 2 0 01-2-2V6z"/><path stroke-linecap="round" stroke-linejoin="round" d="M10 10.5v5l4.5-2.5-4.5-2.5z"/></svg></span>
                <span class="plaza-src-t"><b>From my gallery</b><small>Videos saved in your seasons.</small></span>
                <svg class="plaza-src-go" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
            </button>
        </div>
    </div>
</div>
{{-- Where a picture comes from — the same three doors the wall's composer
     opens, in the same words. --}}
<div class="sheet hidden" id="dashPhotoSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Add a photo</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1.1rem">
        <div class="plaza-srcs">
            <button type="button" class="plaza-src" id="dashSrcUpload">
                <span class="plaza-src-ic"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 17v1.5A2.5 2.5 0 006.5 21h11a2.5 2.5 0 002.5-2.5V17"/></svg></span>
                <span class="plaza-src-t"><b>Upload from this device</b><small>Pick a photo from this phone or computer.</small></span>
                <svg class="plaza-src-go" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
            </button>
            <button type="button" class="plaza-src" id="dashSrcCamera">
                <span class="plaza-src-ic"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8a2 2 0 012-2h1.4l1-1.6h7.2l1 1.6H18a2 2 0 012 2v9a2 2 0 01-2 2H6a2 2 0 01-2-2V8z"/><circle cx="12" cy="13" r="3.4"/></svg></span>
                <span class="plaza-src-t"><b>Take a photo now</b><small>Open the camera and shoot what you see.</small></span>
                <svg class="plaza-src-go" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
            </button>
            <button type="button" class="plaza-src" id="dashSrcGallery">
                <span class="plaza-src-ic"><svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h4l2 2h6a2 2 0 012 2v9a2 2 0 01-2 2H6a2 2 0 01-2-2V6z"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 15l3-3.5 2.4 2.8L15 11l3 4"/></svg></span>
                <span class="plaza-src-t"><b>From my gallery</b><small>Photos saved in your seasons.</small></span>
                <svg class="plaza-src-go" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>
            </button>
        </div>
    </div>
</div>
@endpush
@endif

@push('scripts')
<script>
/* The introduction plays on a press, and our chrome gets out of the way.
 *
 * preload="none" on the element means nothing is fetched until this runs, so
 * a homepage opened on mobile data costs a poster and not a film. */
(() => {
    const film = document.getElementById('dashAneeFilm');
    const vid = document.getElementById('dashAneeVid');
    if (!film || !vid) return;
    const hideDot = () => film.classList.add('is-playing');
    const showDot = () => film.classList.remove('is-playing');

    /* One press, two meanings, and no third control anywhere on the card. */
    document.getElementById('dashAneePlay')?.addEventListener('click', () => {
        if (!vid.paused) { vid.pause(); return; }
        hideDot();
        // A blocked autoplay policy rejects this. Nothing else is listening,
        // so the dot has to come back or the card is left looking pressed.
        vid.play?.().catch(showDot);
    });

    // The album bar (2026-10-14): folded by default, remembered; its play
    // button presses the album's own, and it shows what is playing.
    (() => {
        const wrap = document.getElementById('dashAlbumWrap');
        const album = document.getElementById('dashAlbum');
        if (!wrap || !album) return;
        const KEY = 'dbaOpen';
        const toggles = [...wrap.querySelectorAll('[data-dba-toggle]')];
        const set = (open) => { wrap.classList.toggle('is-open', open); toggles.forEach((t) => t.setAttribute('aria-expanded', open ? 'true' : 'false')); };
        try { set(localStorage.getItem(KEY) === '1'); } catch (_) { set(false); }
        toggles.forEach((t) => t.addEventListener('click', () => {
            const open = !wrap.classList.contains('is-open');
            set(open);
            try { localStorage.setItem(KEY, open ? '1' : '0'); } catch (_) {}
        }));
        const play = wrap.querySelector('[data-dba-play]'), now = wrap.querySelector('[data-dba-now]'), first = now.textContent;
        play.addEventListener('click', () => album.querySelector('[data-ba-play]')?.click());
        const paint = () => {
            const on = album.classList.contains('is-playing');
            wrap.classList.toggle('is-playing', on);
            play.setAttribute('aria-label', on ? 'Pause the album' : 'Play the album');
            const t = album.querySelector('[data-ba-now]')?.textContent;
            now.textContent = on && t ? 'Now playing: ' + t : first;
        };
        new MutationObserver(paint).observe(album, { attributes: true, attributeFilter: ['class'] });
        const nowEl = album.querySelector('[data-ba-now]');
        if (nowEl) new MutationObserver(paint).observe(nowEl, { childList: true, characterData: true, subtree: true });
    })();
    // The album stops when Anee speaks (and stops her when it plays).
    vid.addEventListener('play', () => { hideDot(); document.querySelectorAll('[data-album] audio').forEach((a) => a.pause()); });
    vid.addEventListener('pause', showDot);

    /* Ended: back to the still it started on.
     *
     * currentTime = 0 leaves the FIRST frame on screen, which is not the
     * frame this card is built around. load() drops the decoded film and the
     * poster comes back — the closing salute, exactly as it was before the
     * press, so the card never sits on a frozen tail. */
    vid.addEventListener('ended', () => {
        showDot();
        vid.load();
    });
})();

</script>
@endpush

{{-- The icons' windows (2026-11-30): the day's sliders measure themselves once their window is open, Anee stops
     talking when hers closes, and What's New and the Technician's Blog count what has not been read on this phone
     (the newest week on a first visit) and clear the number once opened. --}}
@push('scripts')
<script>
(() => {
    document.getElementById('dashTodaySheet')?.addEventListener('sheet:open', () => {
        setTimeout(() => window.dispatchEvent(new Event('resize')), 80);
    });
    document.getElementById('dashAutoSheet')?.addEventListener('click', (e) => {
        if (e.target.closest('[data-auto-start], [data-ac-more]')) window.closeSheet?.('dashAutoSheet');
    });
    document.getElementById('dashAneeSheet')?.addEventListener('sheet:close', () => {
        try { document.getElementById('dashAneeVid')?.pause(); } catch (_) {}
    });
    const UID = @json((int) $user->id);
    @php
        $dashFeeds = [
            'news' => collect($newsList ?? [])->map(fn ($p) => optional($p->publishedAt)->timestamp)->filter()->values()->all(),
            'blog' => collect($latestBlog ?? [])->map(fn ($p) => optional($p->publishedAt)->timestamp)->filter()->values()->all(),
            // The tip: one a day, so it reads as new until it is opened today.
            'tip' => [\Illuminate\Support\Carbon::today('Asia/Manila')->timestamp + 1],
        ];
    @endphp
    const FEEDS = @json($dashFeeds);
    const keyOf = (k) => 'dashSeen:' + UID + ':' + k;
    const now = () => Math.floor(Date.now() / 1000);
    document.querySelectorAll('[data-feed-badge]').forEach((b) => {
        const k = b.dataset.feedBadge;
        let seen = 0;
        try { seen = parseInt(localStorage.getItem(keyOf(k)) || '0', 10) || 0; } catch (_) {}
        const since = seen || now() - 7 * 86400;
        const n = (FEEDS[k] || []).filter((t) => t > since).length;
        if (n > 0) { b.textContent = n > 9 ? '9+' : String(n); b.hidden = false; }
    });
    const read = (k) => {
        try { localStorage.setItem(keyOf(k), String(now())); } catch (_) {}
        const b = document.querySelector('[data-feed-badge="' + k + '"]');
        if (b && !b.hidden) { b.classList.add('is-gone'); setTimeout(() => { b.hidden = true; }, 320); }
        window.dispatchEvent(new Event('anee:feeds-read'));
    };
    document.getElementById('dashNewsSheet')?.addEventListener('sheet:open', () => read('news'));
    document.getElementById('dashBlogSheet')?.addEventListener('sheet:open', () => read('blog'));
    document.getElementById('dashTipSheet')?.addEventListener('sheet:open', () => read('tip'));
    // The Music Album's CD turns while the album plays.
    (() => {
        const album = document.getElementById('dashAlbum'), tile = document.getElementById('dashAlbumBtn');
        if (!album || !tile) return;
        const paint = () => tile.classList.toggle('is-playing', album.classList.contains('is-playing'));
        new MutationObserver(paint).observe(album, { attributes: true, attributeFilter: ['class'] });
        paint();
    })();
})();
</script>
@endpush

{{-- A short video about this screen, until the person says they have seen it. --}}
@push('scripts')
@include('partials.tutorial-offer', ['keys' => ['dashboard'], 'auto' => 'dashboard'])
@endpush
