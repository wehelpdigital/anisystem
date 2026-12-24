@extends('layouts.app')
@section('title', 'Equipment')
{{-- A tool page: no bottom tab bar on a phone and no footer, like Global Workers. --}}
@section('body-class', 'hide-tabbar no-footer')
@section('page-title', 'Equipment')
@section('page-subtitle', 'What your farm owns')
@section('back', \App\Support\BackTo::url(route('app.dashboard')))

{{-- Equipment (2026-12-24), the owner: "the equipment inventory (this is for your farm or account as a whole) ...
     so that you can easily check if something was stolen or count the inventory every cropping ... asign these
     equipments to your workers so that they are responsible to it (have a logger when it was given, and option that it
     is returned, etc)." The farm's own list above the seasons; see App\Http\Controllers\EquipmentController. --}}
@push('head')
@include('partials.tag-sheet-css')
<style>
    .eq-wrap { max-width: 64rem; margin: 0 auto; }
    .eq-hero { position: relative; overflow: hidden; display: flex; flex-wrap: wrap; align-items: center; gap: .9rem 1rem; padding: 1.05rem 1.15rem;
        border-radius: 1.3rem; color: #e3edf7; background: radial-gradient(120% 140% at 100% 0%, #2f6f9f 0%, #173a57 55%, #0c1f30 100%); }
    .eq-hero img { flex: none; width: 3.2rem; height: 3.2rem; padding: .3rem; border-radius: 1rem; background: rgb(255 255 255 / .12); animation: eqBob 4s ease-in-out infinite; }
    @keyframes eqBob { 50% { transform: translateY(-3px) rotate(-2deg); } }
    .eq-hero-t { flex: 1 1 14rem; min-width: 0; }
    .eq-hero-t h2 { font-family: var(--font-heading); font-weight: 800; font-size: 1.15rem; color: #fff; }
    .eq-hero-t p { margin-top: .2rem; font-size: .84rem; line-height: 1.5; color: #c4d7e8; }
    .eq-hero-acts { display: flex; flex-wrap: wrap; gap: .5rem; flex: 1 1 100%; }
    @media (min-width: 720px) { .eq-hero-acts { flex: none; } }
    .eq-cta { display: inline-flex; align-items: center; gap: .4rem; padding: .6rem 1rem; border-radius: 999px; font-weight: 800; font-size: .88rem;
        color: #2b2300; background: #f5c518; box-shadow: 0 10px 22px -14px rgb(245 197 24 / .9);
        transition: transform .28s cubic-bezier(.22,1,.36,1), background-color .28s cubic-bezier(.22,1,.36,1); }
    .eq-cta:hover { transform: translateY(-1px); background: #ffd23f; }
    .eq-cta svg { width: 1.05rem; height: 1.05rem; }
    .eq-cta.is-ghost { color: #fff; background: rgb(255 255 255 / .14); box-shadow: none; }
    .eq-cta.is-ghost:hover { background: rgb(255 255 255 / .22); }

    .eq-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; margin: .9rem 0 .4rem; }
    @media (min-width: 720px) { .eq-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .eq-stat { padding: .75rem .85rem; border-radius: 1.1rem; background: var(--color-white); border: 1px solid var(--color-gray-200); text-align: left;
        animation: eqRise .34s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 45ms);
        transition: border-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    button.eq-stat:hover { border-color: #9cc3e2; box-shadow: 0 14px 28px -24px rgb(15 23 42 / .5); }
    .eq-stat small { display: block; font-size: .7rem; font-weight: 700; color: var(--color-gray-500); }
    .eq-stat b { display: block; margin-top: .15rem; font-size: 1.12rem; font-weight: 800; color: var(--color-gray-900); font-variant-numeric: tabular-nums;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .eq-stat i { display: block; margin-top: .1rem; font-style: normal; font-size: .68rem; line-height: 1.35; color: var(--color-gray-500); overflow-wrap: anywhere; }
    .eq-stat i.is-warn { color: #b42318; font-weight: 700; }
    .eq-stat i.is-ok { color: var(--color-brand-700); font-weight: 700; }
    @keyframes eqRise { from { opacity: 0; transform: translateY(8px); } }
    .eq-open { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .8rem; margin: .6rem 0 0; padding: .7rem .9rem; border-radius: 1rem;
        color: #173a57; background: #e7f1fa; border: 1px solid #c3dbef; animation: eqRise .3s cubic-bezier(.22,1,.36,1) both; }
    .eq-open[hidden] { display: none; }
    .eq-open span { flex: 1 1 12rem; font-size: .84rem; font-weight: 700; }
    .eq-open button { padding: .42rem .85rem; border-radius: 999px; font-size: .8rem; font-weight: 800; color: #2b2300; background: #f5c518; }

    .eq-tabs { display: flex; gap: .25rem; margin: 1rem 0 .75rem; padding: .25rem; border-radius: 999px; background: var(--color-gray-100); overflow-x: auto; scrollbar-width: none; width: max-content; max-width: 100%; }
    .eq-tabs::-webkit-scrollbar { display: none; }
    .eq-tab { flex: none; padding: .42rem .9rem; border-radius: 999px; font-size: .82rem; font-weight: 800; color: var(--color-gray-600); white-space: nowrap;
        transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .eq-tab[aria-selected="true"] { color: var(--color-gray-900); background: var(--color-white); box-shadow: 0 4px 14px -8px rgb(15 23 42 / .4); }
    .eq-tab em { font-style: normal; margin-left: .3rem; padding: 0 .38rem; border-radius: 999px; font-size: .68rem; color: #fff; background: #2f6f9f; }
    .eq-pane[hidden] { display: none; }
    .eq-pane { animation: eqRise .3s cubic-bezier(.22,1,.36,1) both; }

    .eq-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .6rem; }
    .eq-search { flex: 1 1 14rem; position: relative; }
    .eq-search input { width: 100%; padding-left: 2.3rem; }
    .eq-search svg { position: absolute; left: .75rem; top: 50%; translate: 0 -50%; width: 1rem; height: 1rem; color: var(--color-gray-400); pointer-events: none; }
    .eq-pills { display: flex; flex-wrap: wrap; gap: .35rem; margin-bottom: .8rem; }
    .eq-pill { display: inline-flex; align-items: center; gap: .3rem; padding: .34rem .7rem; border-radius: 999px; font-size: .76rem; font-weight: 700;
        color: var(--color-gray-600); background: var(--color-gray-100); transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .eq-pill svg { width: .95rem; height: .95rem; }
    .eq-pill[aria-pressed="true"] { color: #fff; background: #2f6f9f; }

    .eq-group { margin-bottom: 1.1rem; }
    .eq-group-h { display: flex; align-items: center; gap: .5rem; margin: 0 0 .5rem; font-size: .8rem; font-weight: 800; color: var(--color-gray-700); }
    .eq-group-h small { font-weight: 700; color: var(--color-gray-400); }
    .eq-badge { flex: none; display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border-radius: .8rem; color: var(--c); background: var(--b); }
    .eq-badge svg { width: 1.3rem; height: 1.3rem; }
    .eq-badge.is-sm { width: 1.6rem; height: 1.6rem; border-radius: .55rem; }
    .eq-badge.is-sm svg { width: 1rem; height: 1rem; }
    .eq-grid { display: grid; gap: .6rem; }
    @media (min-width: 720px) { .eq-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .eq-card { display: flex; flex-direction: column; gap: .55rem; padding: .8rem .9rem; border-radius: 1.15rem; background: var(--color-white); border: 1px solid var(--color-gray-200);
        animation: eqRise .32s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 28ms); cursor: pointer;
        transition: border-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .eq-card:hover { border-color: #9cc3e2; box-shadow: 0 16px 32px -26px rgb(15 23 42 / .5); }
    .eq-card:active { transform: scale(.995); }
    .eq-top { display: flex; align-items: flex-start; gap: .7rem; }
    .eq-pic { flex: none; width: 2.4rem; height: 2.4rem; border-radius: .8rem; object-fit: cover; background: var(--color-gray-100); }
    .eq-who { flex: 1; min-width: 0; }
    .eq-who b { display: block; font-weight: 800; font-size: .92rem; color: var(--color-gray-900); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .eq-who small { display: block; font-size: .74rem; color: var(--color-gray-500); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .eq-qty { flex: none; text-align: right; }
    .eq-qty b { display: block; font-size: 1.05rem; font-weight: 800; color: var(--color-gray-900); font-variant-numeric: tabular-nums; }
    .eq-qty small { display: block; font-size: .68rem; font-weight: 700; color: var(--color-gray-500); }
    .eq-chips { display: flex; flex-wrap: wrap; gap: .3rem; }
    .eq-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .16rem .55rem; border-radius: 999px; font-size: .68rem; font-weight: 700; color: var(--color-gray-700); background: var(--color-gray-100); max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .eq-chip.is-out { color: #173a57; background: #e2eef9; }
    .eq-chip.is-late { color: #b42318; background: #fde7e5; }
    .eq-chip.is-repair { color: #8a4b00; background: #fff0d6; }
    .eq-chip.is-broken { color: #b42318; background: #fde7e5; }
    .eq-chip.is-fair { color: #5b5f00; background: #f6f5d2; }
    .eq-chip.is-zero { color: #6b7280; background: #f1f2f4; }
    .eq-acts { display: flex; flex-wrap: wrap; gap: .4rem; }
    .eq-acts .btn { padding: .34rem .75rem; font-size: .78rem; }
    .eq-empty { padding: 2rem 1rem; text-align: center; border-radius: 1.2rem; border: 1px dashed var(--color-gray-300); color: var(--color-gray-500); font-size: .88rem; line-height: 1.5; }
    .eq-empty b { display: block; margin-bottom: .25rem; color: var(--color-gray-800); font-size: .95rem; }
    .eq-empty .eq-cta { margin-top: .8rem; }
    .eq-empty[hidden] { display: none; }

    .eq-person { margin-bottom: .9rem; padding: .8rem .9rem; border-radius: 1.15rem; background: var(--color-white); border: 1px solid var(--color-gray-200); animation: eqRise .32s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 40ms); }
    .eq-person-h { display: flex; align-items: center; gap: .6rem; margin-bottom: .5rem; }
    .eq-av { flex: none; width: 2.3rem; height: 2.3rem; border-radius: 999px; display: grid; place-items: center; font-weight: 800; color: #fff; background: hsl(var(--h) 42% 40%); }
    .eq-person-h b { display: block; font-weight: 800; color: var(--color-gray-900); }
    .eq-person-h small { display: block; font-size: .74rem; color: var(--color-gray-500); }
    .eq-line { display: flex; align-items: center; gap: .6rem; padding: .5rem 0; border-top: 1px solid var(--color-gray-100); }
    .eq-line-b { flex: 1; min-width: 0; }
    .eq-line-b b { display: block; font-size: .85rem; font-weight: 800; color: var(--color-gray-900); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .eq-line-b small { display: block; font-size: .72rem; color: var(--color-gray-500); }
    .eq-line-b small.is-late { color: #b42318; font-weight: 700; }
    .eq-line .btn { flex: none; padding: .32rem .7rem; font-size: .76rem; }

    .eq-row { display: flex; align-items: flex-start; gap: .65rem; padding: .7rem .85rem; border-radius: 1.05rem; background: var(--color-white); border: 1px solid var(--color-gray-200);
        animation: eqRise .3s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 24ms); }
    .eq-list { display: grid; gap: .45rem; }
    .eq-row-b { flex: 1; min-width: 0; }
    .eq-row-b b { display: block; font-size: .86rem; font-weight: 800; color: var(--color-gray-900); overflow-wrap: anywhere; }
    .eq-row-b small { display: block; margin-top: .1rem; font-size: .73rem; color: var(--color-gray-500); overflow-wrap: anywhere; }
    .eq-row-b p { margin-top: .2rem; font-size: .78rem; color: var(--color-gray-700); overflow-wrap: anywhere; }
    .eq-act { flex: none; width: 2rem; height: 2rem; border-radius: .7rem; display: grid; place-items: center; }
    .eq-act svg { width: 1rem; height: 1rem; }
    .eq-act.a-add, .eq-act.a-found, .eq-act.a-counted, .eq-act.a-returned, .eq-act.a-restored { color: #3f6d1f; background: #e6f2da; }
    .eq-act.a-given { color: #1f5f8f; background: #e2eef9; }
    .eq-act.a-edited { color: #4b5563; background: #eef0f3; }
    .eq-act.a-lost, .eq-act.a-missing, .eq-act.a-deleted, .eq-act.a-damaged { color: #b42318; background: #fde7e5; }
    .eq-count { cursor: pointer; transition: border-color .28s cubic-bezier(.22,1,.36,1); }
    .eq-count:hover { border-color: #9cc3e2; }
    .eq-tagc { display: inline-block; margin-top: .3rem; padding: .12rem .5rem; border-radius: 999px; font-size: .68rem; font-weight: 800; }
    .eq-tagc.is-ok { color: #2d5016; background: #eef6e4; }
    .eq-tagc.is-bad { color: #b42318; background: #fde7e5; }
    .eq-tagc.is-open { color: #173a57; background: #e2eef9; }

    /* Sheets. */
    .eq-2 { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; }
    .eq-step { display: inline-flex; align-items: stretch; border-radius: .8rem; border: 1px solid var(--color-gray-200); background: var(--color-white); overflow: hidden; }
    .eq-step button { width: 2.5rem; display: grid; place-items: center; color: var(--color-gray-700); background: var(--color-gray-50); transition: background-color .2s ease; }
    .eq-step button:hover { background: var(--color-gray-100); }
    .eq-step button:disabled { opacity: .4; }
    .eq-step button svg { width: 1rem; height: 1rem; }
    .eq-step input { width: 4.2rem; border: 0; text-align: center; font-weight: 800; font-size: 1rem; font-variant-numeric: tabular-nums; background: transparent; color: var(--color-gray-900); }
    .eq-step input:focus { outline: none; box-shadow: none; }
    .eq-step-row { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
    .eq-step-row .eq-units { flex: 1 1 auto; }
    .eq-units, .eq-conds, .eq-seg { display: flex; flex-wrap: wrap; gap: .35rem; }
    .eq-units button, .eq-conds button, .eq-seg button { padding: .38rem .72rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: var(--color-gray-700); background: var(--color-white);
        border: 1px solid var(--color-gray-200); transition: background-color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .eq-units button[aria-pressed="true"], .eq-conds button[aria-pressed="true"], .eq-seg button[aria-pressed="true"] { color: #fff; background: #2f6f9f; border-color: #2f6f9f; }
    .eq-conds button[data-cond="repair"][aria-pressed="true"] { background: #b45309; border-color: #b45309; }
    .eq-conds button[data-cond="broken"][aria-pressed="true"], .eq-seg button[data-v="lost"][aria-pressed="true"], .eq-seg button[data-v="damaged"][aria-pressed="true"] { background: #b42318; border-color: #b42318; }
    .eq-hint { margin-top: .3rem; font-size: .74rem; color: var(--color-gray-500); }
    .eq-hint b { color: var(--color-gray-800); }
    .eq-hint[hidden] { display: none; }
    .eq-more { display: grid; grid-template-rows: 0fr; transition: grid-template-rows .3s cubic-bezier(.22,1,.36,1); }
    .eq-more.is-open { grid-template-rows: 1fr; }
    .eq-more > div { min-height: 0; overflow: hidden; }
    .eq-more-btn { display: inline-flex; align-items: center; gap: .3rem; font-size: .8rem; font-weight: 800; color: #1f5f8f; }
    .eq-more-btn svg { width: .9rem; height: .9rem; transition: transform .3s cubic-bezier(.22,1,.36,1); }
    .eq-more-btn[aria-expanded="true"] svg { transform: rotate(180deg); }
    .eq-ph { display: grid; grid-template-columns: repeat(auto-fill, minmax(4.6rem, 1fr)); gap: .45rem; }
    .eq-ph-t { position: relative; aspect-ratio: 1; border-radius: .8rem; overflow: hidden; background: var(--color-gray-100); border: 1px solid var(--color-gray-200); animation: eqRise .28s cubic-bezier(.22,1,.36,1) both; }
    .eq-ph-t img { width: 100%; height: 100%; object-fit: cover; }
    .eq-ph-t button { position: absolute; top: .25rem; right: .25rem; width: 1.6rem; height: 1.6rem; border-radius: 999px; display: grid; place-items: center; color: #fff; background: rgb(15 23 42 / .65); font-size: .85rem; line-height: 1; }
    .eq-ph-t.is-up::after { content: ''; position: absolute; inset: 0; margin: auto; width: 1.4rem; height: 1.4rem; border-radius: 999px; border: 2.5px solid #2f6f9f; border-right-color: transparent; animation: eqSpin .8s linear infinite; }
    @keyframes eqSpin { to { transform: rotate(360deg); } }
    .eq-ph-add { aspect-ratio: 1; border-radius: .8rem; display: grid; place-items: center; text-align: center; font-size: .7rem; font-weight: 800; color: var(--color-gray-500);
        border: 1.5px dashed var(--color-gray-300); background: var(--color-gray-50); cursor: pointer; transition: border-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .eq-ph-add:hover { border-color: #2f6f9f; color: #1f5f8f; }
    .eq-ph-add svg { width: 1.3rem; height: 1.3rem; margin: 0 auto .2rem; }
    .eq-ph-add[hidden] { display: none; }
    .eq-tsearch { position: sticky; top: 0; z-index: 1; padding-bottom: .5rem; background: var(--color-white); }
    .eq-tcat { margin: .7rem 0 .35rem; display: flex; align-items: center; gap: .45rem; font-size: .76rem; font-weight: 800; color: var(--color-gray-600); }
    .eq-trow .dt-row-e { display: grid; place-items: center; }
    .eq-big { display: block; width: 100%; max-height: 75vh; object-fit: contain; border-radius: .9rem; background: #000; }

    /* The item view. */
    .eq-v-top { display: flex; align-items: center; gap: .75rem; }
    .eq-v-top b { display: block; font-size: 1.02rem; font-weight: 800; color: var(--color-gray-900); }
    .eq-v-top small { display: block; font-size: .78rem; color: var(--color-gray-500); }
    .eq-v-n { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .45rem; margin-top: .8rem; }
    .eq-v-n div { padding: .55rem .6rem; border-radius: .9rem; background: var(--color-gray-50); border: 1px solid var(--color-gray-100); }
    .eq-v-n small { display: block; font-size: .66rem; font-weight: 700; color: var(--color-gray-500); }
    .eq-v-n b { display: block; font-size: 1rem; font-weight: 800; color: var(--color-gray-900); font-variant-numeric: tabular-nums; }
    .eq-facts { display: grid; grid-template-columns: auto 1fr; gap: .3rem .8rem; margin-top: .8rem; font-size: .8rem; }
    .eq-facts dt { color: var(--color-gray-500); font-weight: 700; }
    .eq-facts dd { color: var(--color-gray-800); overflow-wrap: anywhere; }
    .eq-v-h { margin: 1rem 0 .4rem; font-size: .78rem; font-weight: 800; color: var(--color-gray-600); }
    .eq-thumbs { display: flex; flex-wrap: wrap; gap: .35rem; }
    .eq-thumb { width: 3.6rem; height: 3.6rem; border-radius: .6rem; overflow: hidden; background: var(--color-gray-100); border: 1px solid var(--color-gray-200); cursor: zoom-in; }
    .eq-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .eq-tl { display: grid; gap: .1rem; }
    .eq-tl .eq-row { border: 0; padding: .45rem 0; border-radius: 0; background: transparent; border-bottom: 1px solid var(--color-gray-100); }
    .eq-wait { padding: .8rem 0; font-size: .8rem; color: var(--color-gray-500); }

    /* The count. */
    .eq-c-prog { position: relative; height: .45rem; margin-top: .5rem; border-radius: 999px; background: var(--color-gray-100); overflow: hidden; }
    .eq-c-prog i { position: absolute; inset: 0 auto 0 0; width: 0; border-radius: inherit; background: linear-gradient(90deg, #4a8cc0, #2f6f9f); transition: width .5s cubic-bezier(.22,1,.36,1); }
    .eq-c-say { margin-top: .35rem; font-size: .76rem; font-weight: 700; color: var(--color-gray-600); }
    .eq-c-line { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .7rem; padding: .65rem .2rem; border-bottom: 1px solid var(--color-gray-100); transition: background-color .3s ease; }
    .eq-c-line.is-ok { background: linear-gradient(90deg, rgb(110 168 60 / .08), transparent 60%); }
    .eq-c-line.is-short { background: linear-gradient(90deg, rgb(180 35 24 / .07), transparent 60%); }
    .eq-c-line.is-extra { background: linear-gradient(90deg, rgb(47 111 159 / .08), transparent 60%); }
    .eq-c-b { flex: 1 1 10rem; min-width: 0; }
    .eq-c-b b { display: block; font-size: .86rem; font-weight: 800; color: var(--color-gray-900); }
    .eq-c-b small { display: block; font-size: .72rem; color: var(--color-gray-500); }
    .eq-c-st { font-size: .7rem; font-weight: 800; }
    .eq-c-st.is-ok { color: #3f6d1f; }
    .eq-c-st.is-short { color: #b42318; }
    .eq-c-st.is-extra { color: #1f5f8f; }
    .eq-c-all { padding: .3rem .62rem; border-radius: 999px; font-size: .72rem; font-weight: 800; color: #2d5016; background: #eef6e4; transition: background-color .2s ease; }
    .eq-c-all:hover { background: #dcedc8; }
    .eq-c-step { display: flex; align-items: center; gap: .4rem; }
    .eq-res { padding: 1rem; border-radius: 1.1rem; text-align: center; }
    .eq-res.is-ok { color: #2d5016; background: #eef6e4; }
    .eq-res.is-bad { color: #7f1d1d; background: #fdecea; }
    .eq-res b { display: block; font-size: 1.05rem; font-weight: 800; }
    .eq-res small { display: block; margin-top: .2rem; font-size: .8rem; }
    .eq-fix { display: flex; align-items: center; gap: .6rem; padding: .55rem 0; border-bottom: 1px solid var(--color-gray-100); }
    .eq-fix span { flex: 1; min-width: 0; font-size: .84rem; color: var(--color-gray-800); }
    .eq-fix span b { font-weight: 800; }
    .eq-fix .btn { flex: none; padding: .3rem .7rem; font-size: .76rem; }
    .eq-fix em { flex: none; font-style: normal; font-size: .72rem; font-weight: 800; color: var(--color-gray-500); }
    .eq-seasons { display: flex; flex-wrap: wrap; gap: .35rem; }

    html.dark .eq-stat, html.dark .eq-card, html.dark .eq-row, html.dark .eq-person { background: #151b12; border-color: #2b3a1c; }
    html.dark .eq-badge { color: color-mix(in srgb, var(--c) 45%, #fff); background: color-mix(in srgb, var(--c) 24%, #151b12); }
    html.dark .eq-chip { background: #20271a; color: #cbd5c0; }
    html.dark .eq-chip.is-out { background: #13263a; color: #b9d6f0; }
    html.dark .eq-chip.is-late, html.dark .eq-chip.is-broken { background: #3a1512; color: #f6b2aa; }
    html.dark .eq-chip.is-repair { background: #33240c; color: #f3c784; }
    html.dark .eq-open { background: #13263a; border-color: #24435f; color: #d5e7f7; }
    html.dark .eq-units button, html.dark .eq-conds button, html.dark .eq-seg button, html.dark .eq-step { background: #1c2416; border-color: #2b3a1c; color: #cbd5c0; }
    html.dark .eq-step button { background: #20291a; color: #cbd5c0; }
    html.dark .eq-step input { color: #eef3e8; }
    html.dark .eq-v-n div { background: #1a2115; border-color: #2b3a1c; }
    html.dark .eq-tsearch { background: var(--color-white); }
    html.dark .eq-line, html.dark .eq-c-line, html.dark .eq-fix, html.dark .eq-tl .eq-row { border-color: #2b3a1c; }
    html.dark .eq-act.a-given, html.dark .eq-tagc.is-open { background: #13263a; color: #b9d6f0; }
    html.dark .eq-act.a-lost, html.dark .eq-act.a-missing, html.dark .eq-act.a-deleted, html.dark .eq-act.a-damaged, html.dark .eq-tagc.is-bad, html.dark .eq-res.is-bad { background: #3a1512; color: #f6b2aa; }
    html.dark .eq-act.a-add, html.dark .eq-act.a-found, html.dark .eq-act.a-counted, html.dark .eq-act.a-returned, html.dark .eq-tagc.is-ok, html.dark .eq-res.is-ok, html.dark .eq-c-all { background: #1c2616; color: #c5e09f; }
    html.dark .eq-c-st.is-short, html.dark .eq-stat i.is-warn, html.dark .eq-line-b small.is-late { color: #f19a91; }
    html.dark .eq-c-st.is-ok, html.dark .eq-stat i.is-ok { color: #9fd17a; }
    html.dark .eq-c-st.is-extra { color: #9cc8ee; }
    @media (prefers-reduced-motion: reduce) {
        .eq-hero img, .eq-stat, .eq-card, .eq-row, .eq-pane, .eq-person, .eq-open, .eq-ph-t { animation: none; }
        .eq-tab, .eq-pill, .eq-cta, .eq-card, .eq-more, .eq-c-prog i, .eq-more-btn svg { transition: none; }
    }
    html.sm-still .eq-hero img, html.sm-still .eq-stat, html.sm-still .eq-card, html.sm-still .eq-row, html.sm-still .eq-pane, html.sm-still .eq-person { animation: none; }
</style>
@endpush

@section('content')
@php $sym = \App\Support\Region::symbol(); @endphp
<div class="eq-wrap" id="eqRoot">
    <div class="eq-hero">
        <img src="{{ asset('images/icons/equipment.svg') }}" alt="" width="52" height="52">
        <div class="eq-hero-t">
            <h2>Equipment</h2>
            <p>Every pump, hose, drum and tractor your farm owns, who is holding each one, and a quick count every season, so a missing thing is noticed early.</p>
        </div>
        <div class="eq-hero-acts">
            <button type="button" class="eq-cta" data-eq-add>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Add equipment
            </button>
            <button type="button" class="eq-cta is-ghost" data-eq-count>Count now</button>
        </div>
    </div>

    <div class="eq-stats">
        <button type="button" class="eq-stat" style="--i:0" data-go="items"><small>Things you own</small><b data-st="items">0</b><i data-st-say="items">&nbsp;</i></button>
        <button type="button" class="eq-stat" style="--i:1" data-go="out"><small>With workers</small><b data-st="out">0</b><i data-st-say="out">&nbsp;</i></button>
        <button type="button" class="eq-stat" style="--i:2" data-go="repair"><small>Needs repair</small><b data-st="repair">0</b><i data-st-say="repair">&nbsp;</i></button>
        <button type="button" class="eq-stat" style="--i:3" data-go="counts"><small>Last count</small><b data-st="count">Never</b><i data-st-say="count">&nbsp;</i></button>
    </div>
    <div class="eq-open" id="eqOpenCount" hidden>
        <span id="eqOpenSay">A count is open.</span>
        <button type="button" data-eq-count>Carry on counting</button>
    </div>

    <div class="eq-tabs" role="tablist">
        <button type="button" class="eq-tab" role="tab" aria-selected="true" data-eq-tab="items">Items</button>
        <button type="button" class="eq-tab" role="tab" aria-selected="false" data-eq-tab="out">With workers<em id="eqOutN" hidden></em></button>
        <button type="button" class="eq-tab" role="tab" aria-selected="false" data-eq-tab="counts">Counts</button>
        <button type="button" class="eq-tab" role="tab" aria-selected="false" data-eq-tab="history">History</button>
    </div>

    <div class="eq-pane" data-eq-pane="items">
        <div class="eq-bar" id="eqBar">
            <label class="eq-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="search" id="eqSearch" class="form-input" placeholder="Find a pump, a drum, a serial number" aria-label="Find equipment">
            </label>
        </div>
        <div class="eq-pills" id="eqCats"></div>
        <div id="eqGroups"></div>
        <div class="eq-empty" id="eqItemsEmpty" hidden>
            <b>Nothing on the list yet</b>
            Add what your farm owns: pumps, hoses, sprayers, drums, gallons, tractors and tools. Then you can hand them to workers and count them every season.
            <div><button type="button" class="eq-cta" data-eq-add>Add your first item</button></div>
        </div>
        <div class="eq-empty" id="eqNoMatch" hidden><b>Nothing matches</b>Try another word, or show every kind.</div>
    </div>

    <div class="eq-pane" data-eq-pane="out" hidden>
        <div id="eqOut"></div>
        <div class="eq-empty" id="eqOutEmpty" hidden><b>Nothing is with a worker</b>Open an item and tap Give to a worker. The day it was given is kept, and you mark it returned when it comes back.</div>
    </div>

    <div class="eq-pane" data-eq-pane="counts" hidden>
        <div class="eq-list" id="eqCounts"></div>
        <div class="eq-empty" id="eqCountsEmpty" hidden>
            <b>No counts yet</b>
            Count your equipment at the start or end of every season. Go through the list, type how many you see, and the app tells you what is missing.
            <div><button type="button" class="eq-cta" data-eq-count>Start a count</button></div>
        </div>
    </div>

    <div class="eq-pane" data-eq-pane="history" hidden>
        <div class="eq-list" id="eqHistory"></div>
        <div class="eq-empty" id="eqHistoryEmpty" hidden><b>No history yet</b>Every item added, given, returned, lost or counted shows here with its date.</div>
    </div>
</div>
@endsection

@push('sheets')
{{-- Add or edit an item. --}}
<div class="sheet hidden" id="eqItemSheet" style="--sheet-width:32rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="eqItemTitle">Add equipment</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body space-y-4">
        <div>
            <span class="form-label">What kind <span class="text-red-500">*</span></span>
            <button type="button" class="crop-tag" id="eqTypeBtn">
                <span class="crop-tag-e" id="eqTypeIco">🧰</span>
                <span class="crop-tag-t is-none" id="eqTypeNow">Pick a kind, like water pump or drum</span>
                <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
            </button>
        </div>
        <div>
            <label class="form-label" for="eqName">Name <span class="text-red-500">*</span></label>
            <input type="text" id="eqName" class="form-input" maxlength="160" placeholder="Like Honda pump or Blue drum">
        </div>
        <div>
            <span class="form-label">How many</span>
            <div class="eq-step-row">
                <div class="eq-step" data-step-for="eqQty">
                    <button type="button" data-step="-1" aria-label="One less"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 12h12"/></svg></button>
                    <input type="number" id="eqQty" min="1" max="100000" inputmode="numeric" value="1" aria-label="How many">
                    <button type="button" data-step="1" aria-label="One more"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
                </div>
                <div class="eq-units" id="eqUnits"></div>
            </div>
            <p class="eq-hint" id="eqQtyHint" hidden></p>
        </div>
        <div>
            <label class="form-label" for="eqSpec" id="eqSpecLabel">Size</label>
            <input type="text" id="eqSpec" class="form-input" maxlength="160" placeholder="Like 3 inch, 6.5 HP">
        </div>
        <div>
            <label class="form-label" for="eqSerial" id="eqSerialLabel">Serial number <span class="text-gray-400 font-normal">(optional)</span></label>
            <input type="text" id="eqSerial" class="form-input" maxlength="120" placeholder="Helps prove it is yours if it is stolen">
        </div>
        <div>
            <label class="form-label" for="eqKept">Where it is kept <span class="text-gray-400 font-normal">(optional)</span></label>
            <input type="text" id="eqKept" class="form-input" maxlength="160" placeholder="Like the bodega, the pump house, the house">
        </div>
        <div>
            <span class="form-label">Condition</span>
            <div class="eq-conds" id="eqConds">
                @foreach ($conditions as $key => $label)
                    <button type="button" data-cond="{{ $key }}" aria-pressed="{{ $key === 'good' ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <div>
            <span class="form-label">Photos <span class="text-gray-400 font-normal">(optional)</span></span>
            <div class="eq-ph" id="eqItemPhotos">
                <label class="eq-ph-add" id="eqItemPhotoAdd">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="3"/><circle cx="12" cy="13" r="3.4"/><path d="M8.5 6l1.4-2.2h4.2L15.5 6"/></svg>Add photo</span>
                    <input type="file" id="eqItemPhotoInput" accept="image/*" multiple hidden>
                </label>
            </div>
            <p class="form-hint">A clear photo of the thing and its serial or plate. Up to 6.</p>
        </div>
        <div>
            <button type="button" class="eq-more-btn" id="eqMoreBtn" aria-expanded="false">More details: brand, price, bought on, notes
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg></button>
            <div class="eq-more" id="eqMore"><div>
                <div class="space-y-4 pt-3">
                    <div class="eq-2">
                        <div><label class="form-label" for="eqBrand">Brand</label><input type="text" id="eqBrand" class="form-input" maxlength="120" placeholder="Like Honda"></div>
                        <div><label class="form-label" for="eqModel">Model</label><input type="text" id="eqModel" class="form-input" maxlength="120" placeholder="Like WB30"></div>
                    </div>
                    <div class="eq-2">
                        <div><label class="form-label" for="eqPrice">Price each</label><input type="number" id="eqPrice" class="form-input" min="0" step="0.01" inputmode="decimal" placeholder="{{ $sym }}"></div>
                        <div><span class="form-label">Bought on</span>@include('partials.date-tag', ['id' => 'eqBought', 'empty' => 'Pick a date'])</div>
                    </div>
                    <div><label class="form-label" for="eqNotes">Notes</label><textarea id="eqNotes" class="form-input" rows="2" maxlength="4000" placeholder="Like comes with a 3 inch suction hose"></textarea></div>
                </div>
            </div></div>
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost text-red-600 mr-auto" id="eqItemDelete" hidden>Delete</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="eqItemSave">Save</button>
    </div>
</div>

{{-- The kinds, grouped the way a farmer walks the shed. --}}
<div class="sheet hidden" id="eqTypeSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">What kind of thing?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <div class="eq-tsearch"><input type="search" id="eqTypeSearch" class="form-input" placeholder="Search, like hose, drum, kuliglig" aria-label="Search kinds"></div>
        <div id="eqTypeList" class="dt-rows"></div>
    </div>
</div>

{{-- One item: its facts, who holds it, what can be done, and its story. --}}
<div class="sheet hidden" id="eqViewSheet" style="--sheet-width:32rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Item</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" id="eqView"></div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost mr-auto" id="eqViewLost">Report lost</button>
        <button type="button" class="btn btn-white" id="eqViewEdit">Edit</button>
        <button type="button" class="btn btn-primary" id="eqViewGive">Give to a worker</button>
    </div>
</div>

{{-- Hand something to a worker. --}}
<div class="sheet hidden" id="eqGiveSheet" style="--sheet-width:28rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="eqGiveTitle">Give to a worker</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <div>
            <span class="form-label">Worker <span class="text-red-500">*</span></span>
            <button type="button" class="crop-tag" id="eqWhoBtn">
                <span class="crop-tag-e">👷</span>
                <span class="crop-tag-t is-none" id="eqWhoNow">Choose the worker</span>
                <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
            </button>
        </div>
        <div id="eqGiveQtyWrap">
            <span class="form-label">How many</span>
            <div class="eq-step" data-step-for="eqGiveQty">
                <button type="button" data-step="-1" aria-label="One less"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 12h12"/></svg></button>
                <input type="number" id="eqGiveQty" min="1" inputmode="numeric" value="1" aria-label="How many">
                <button type="button" data-step="1" aria-label="One more"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
            </div>
            <p class="eq-hint" id="eqGiveHere"></p>
        </div>
        <div class="eq-2">
            <div><span class="form-label">Given on</span>@include('partials.date-tag', ['id' => 'eqGiveOn', 'empty' => 'Today'])</div>
            <div><span class="form-label">Due back <span class="text-gray-400 font-normal">(optional)</span></span>@include('partials.date-tag', ['id' => 'eqGiveDue', 'empty' => 'No due date'])</div>
        </div>
        <div>
            <label class="form-label" for="eqGiveNote">Note <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="eqGiveNote" class="form-input" rows="2" maxlength="2000" placeholder="Like for the irrigation of Lot 2, with the 3 inch hose"></textarea>
        </div>
        <div>
            <span class="form-label">Photo when given <span class="text-gray-400 font-normal">(optional)</span></span>
            <div class="eq-ph" id="eqGivePhotos">
                <label class="eq-ph-add" id="eqGivePhotoAdd">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="3"/><circle cx="12" cy="13" r="3.4"/><path d="M8.5 6l1.4-2.2h4.2L15.5 6"/></svg>Add photo</span>
                    <input type="file" id="eqGivePhotoInput" accept="image/*" multiple hidden>
                </label>
            </div>
            <p class="form-hint">Its state on the day it was given, so you both agree.</p>
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="eqGiveSave">Give</button>
    </div>
</div>

<div class="sheet hidden" id="eqWhoSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Which worker?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dt-rows" id="eqWhoList"></div>
</div>

{{-- It came back (or some of it did). --}}
<div class="sheet hidden" id="eqReturnSheet" style="--sheet-width:28rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Mark as returned</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <p class="text-sm text-gray-600" id="eqRetSay"></p>
        <div>
            <span class="form-label">Returned on</span>
            @include('partials.date-tag', ['id' => 'eqRetOn', 'empty' => 'Today'])
        </div>
        <div id="eqRetQtyWrap">
            <span class="form-label">How many came back</span>
            <div class="eq-step" data-step-for="eqRetQty">
                <button type="button" data-step="-1" aria-label="One less"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 12h12"/></svg></button>
                <input type="number" id="eqRetQty" min="0" inputmode="numeric" value="1" aria-label="How many came back">
                <button type="button" data-step="1" aria-label="One more"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
            </div>
        </div>
        <div id="eqRetStateWrap">
            <span class="form-label">How it came back</span>
            <div class="eq-seg" id="eqRetState">
                <button type="button" data-v="good" aria-pressed="true">Good</button>
                <button type="button" data-v="damaged" aria-pressed="false">Damaged</button>
            </div>
        </div>
        <div id="eqRetRestWrap" hidden>
            <span class="form-label" id="eqRetRestLabel">The rest</span>
            <div class="eq-seg" id="eqRetRest">
                <button type="button" data-v="keep" aria-pressed="true">Still with them</button>
                <button type="button" data-v="lost" aria-pressed="false">Lost</button>
            </div>
        </div>
        <div>
            <label class="form-label" for="eqRetNote">Note <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="eqRetNote" class="form-input" rows="2" maxlength="2000" placeholder="Like the hose has a small leak"></textarea>
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="eqRetSave">Save</button>
    </div>
</div>

{{-- Lost or stolen from the farm. --}}
<div class="sheet hidden" id="eqLostSheet" style="--sheet-width:26rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Report lost or stolen</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <p class="text-sm text-gray-600" id="eqLostSay"></p>
        <div>
            <span class="form-label">How many are gone</span>
            <div class="eq-step" data-step-for="eqLostQty">
                <button type="button" data-step="-1" aria-label="One less"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 12h12"/></svg></button>
                <input type="number" id="eqLostQty" min="1" inputmode="numeric" value="1" aria-label="How many are gone">
                <button type="button" data-step="1" aria-label="One more"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
            </div>
        </div>
        <div>
            <label class="form-label" for="eqLostNote">What happened <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="eqLostNote" class="form-input" rows="2" maxlength="500" placeholder="Like gone from the pump house, last seen Monday"></textarea>
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="eqLostSave">Take off the list</button>
    </div>
</div>

{{-- Start a count. --}}
<div class="sheet hidden" id="eqStartSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Count your equipment</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <p class="text-sm text-gray-600">Walk the farm with this list. For each item, type how many you see. What is with a worker is shown, and not counted as missing.</p>
        <div>
            <span class="form-label">Counted on</span>
            @include('partials.date-tag', ['id' => 'eqStartOn', 'empty' => 'Today'])
        </div>
        <div>
            <span class="form-label">For which season <span class="text-gray-400 font-normal">(optional)</span></span>
            <div class="eq-seasons eq-seg" id="eqStartSeason"></div>
        </div>
        <div>
            <label class="form-label" for="eqStartTitle">Name <span class="text-gray-400 font-normal">(optional)</span></label>
            <input type="text" id="eqStartTitle" class="form-input" maxlength="160" placeholder="Like before planting">
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="eqStartGo">Start counting</button>
    </div>
</div>

{{-- The count itself, and its result. --}}
<div class="sheet hidden" id="eqCountSheet" style="--sheet-width:36rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <div class="min-w-0">
            <h3 class="sheet-title" id="eqCountTitle">Count</h3>
            <p class="text-xs text-gray-500" id="eqCountSub"></p>
        </div>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" id="eqCountBody"></div>
    <div class="sheet-footer" id="eqCountFoot">
        <button type="button" class="btn btn-ghost text-red-600 mr-auto" id="eqCountDrop">Cancel count</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Later</button>
        <button type="button" class="btn btn-primary" id="eqCountFinish">Finish count</button>
    </div>
</div>

<div class="sheet hidden" id="eqPhotoSheet" style="--sheet-width:44rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Photo</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body"><img class="eq-big" id="eqBig" alt=""></div>
</div>
@endpush

@push('scripts')
<script>
(() => {
const __init = () => {
    const root = document.getElementById('eqRoot');
    if (!root) return;
    const $id = (i) => document.getElementById(i);
    const esc = window.escapeHtml || ((s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]));
    const KIT = @json($kit);
    const CONDS = @json($conditions);
    const WORKERS = @json($workers);
    const SEASONS = @json($seasons->map(fn ($s) => ['id' => (int) $s->id, 'title' => $s->title])->values());
    const SYM = @json($sym);
    const U = {
        list: @json(route('equipment.list')),
        store: @json(route('equipment.store')),
        photo: @json(route('equipment.photo')),
        one: (id) => @json(url('/app/equipment')) + '/' + id,
        give: (id) => @json(url('/app/equipment')) + '/' + id + '/give',
        lost: (id) => @json(url('/app/equipment')) + '/' + id + '/lost',
        log: (id) => @json(url('/app/equipment')) + '/' + id + '/log',
        ret: (id) => @json(url('/app/equipment/assignment')) + '/' + id + '/return',
        counts: @json(route('equipment.count.start')),
        count: (id) => @json(url('/app/equipment/counts')) + '/' + id,
        workers: @json(route('workers.global')),
    };
    const MAX_PHOTOS = 6;
    const MONTH = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const sayDate = (v) => { if (!v) return ''; const [y, m, d] = String(v).slice(0, 10).split('-').map(Number); return MONTH[m - 1] + ' ' + d + (y !== new Date().getFullYear() ? ', ' + y : ''); };
    const today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    const money = (n) => SYM + Number(n || 0).toLocaleString('en-PH', { maximumFractionDigits: 0 });
    const units = (u, n) => { const p = KIT.units[u] || KIT.units.piece; return Number(n).toLocaleString('en-PH') + ' ' + (Number(n) === 1 ? p[0] : p[1]); };
    const cat = (k) => KIT.cats[k] || KIT.cats.other;
    const badge = (k, sm) => { const c = cat(k); return `<span class="eq-badge${sm ? ' is-sm' : ''}" style="--c:${c.c};--b:${c.b}">${c.svg}</span>`; };
    const hue = (s) => { let h = 0; for (const ch of String(s || '')) h = (h * 31 + ch.charCodeAt(0)) % 360; return h; };
    const plural = (n, one, many) => n + ' ' + (n === 1 ? one : many);
    const ACT_ICO = {
        added: '<path d="M12 5v14M5 12h14"/>', edited: '<path d="M4 20h4L19 9l-4-4L4 16z"/>', given: '<path d="M5 12h12M13 6l6 6-6 6"/>',
        returned: '<path d="M19 12H7M11 6l-6 6 6 6"/>', damaged: '<path d="M12 8v5M12 16.5v.5"/><circle cx="12" cy="12" r="9"/>',
        lost: '<path d="M6 6l12 12M18 6L6 18"/>', found: '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4-4"/>',
        counted: '<path d="M5 13l4 4L19 7"/>', missing: '<path d="M12 8v5M12 16.5v.5"/><circle cx="12" cy="12" r="9"/>',
        deleted: '<path d="M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12"/>', restored: '<path d="M4 12a8 8 0 1 0 3-6.2M4 4v4h4"/>',
    };
    const actIco = (a) => `<span class="eq-act a-${a === 'added' ? 'add' : esc(a)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">${ACT_ICO[a] || ACT_ICO.edited}</svg></span>`;

    let DATA = { items: [], out: [], counts: [], logs: [], stats: {} };
    let CAT = 'all';
    let TAB = 'items';
    let REPAIR_ONLY = false;

    async function load() {
        try { DATA = (await api(U.list)).data; paint(); }
        catch (err) { toast(err.message, 'error'); }
    }
    function take(res) { if (res && res.data && res.data.items) { DATA = res.data; paint(); } }

    /* ---- painting ---- */
    function paint() {
        const s = DATA.stats || {};
        const st = (k) => root.querySelector(`[data-st="${k}"]`);
        const say = (k, text, cls) => { const el = root.querySelector(`[data-st-say="${k}"]`); el.textContent = text; el.className = cls || ''; };
        st('items').textContent = s.items || 0;
        say('items', s.items ? plural(s.pieces, 'piece', 'pieces') + ' in all' + (s.worth > 0 ? ', worth ' + money(s.worth) : '') : 'Add what you own');
        st('out').textContent = s.outPieces || 0;
        if (s.overdue) say('out', s.overdue + (s.overdue === 1 ? ' is' : ' are') + ' past due back', 'is-warn');
        else say('out', s.holders ? 'Held by ' + plural(s.holders, 'person', 'people') : 'Nothing out');
        st('repair').textContent = s.repair || 0;
        say('repair', s.repair ? 'Needs repair or broken' : 'All in working order', s.repair ? '' : 'is-ok');
        if (s.lastCount) {
            st('count').textContent = sayDate(s.lastCount.date);
            say('count', s.lastCount.missing ? plural(s.lastCount.missing, 'piece', 'pieces') + ' missing' : 'Everything was there', s.lastCount.missing ? 'is-warn' : 'is-ok');
        } else {
            st('count').textContent = 'Never';
            say('count', 'Count once a season');
        }
        const open = s.openCount ? DATA.counts.find((c) => c.id === s.openCount) : null;
        $id('eqOpenCount').hidden = !open;
        if (open) $id('eqOpenSay').textContent = 'A count from ' + sayDate(open.countedOn) + ' is still open.';
        const outN = $id('eqOutN');
        outN.hidden = !(s.outPieces > 0);
        outN.textContent = s.outPieces || '';
        paintItems();
        paintOut();
        paintCounts();
        paintHistory();
    }

    function itemCard(e, i) {
        const chips = [];
        if (e.qty === 0) chips.push('<span class="eq-chip is-zero">None left</span>');
        if (e.condition && e.condition !== 'good') chips.push(`<span class="eq-chip is-${esc(e.condition)}">${esc(CONDS[e.condition] || e.condition)}</span>`);
        e.holders.forEach((h) => chips.push(`<span class="eq-chip ${h.overdue ? 'is-late' : 'is-out'}">${h.qty > 1 || e.qty > 1 ? h.qty + ' with ' : 'With '}${esc(h.name)}${h.overdue ? ', past due' : ''}</span>`));
        if (e.keptAt) chips.push(`<span class="eq-chip">${esc(e.keptAt)}</span>`);
        if (e.serialNo) chips.push(`<span class="eq-chip">${KIT.types[e.type] && KIT.types[e.type].id === 'plate' ? 'Plate' : 'Serial'} ${esc(e.serialNo)}</span>`);
        const sub = [e.typeName !== e.name ? e.typeName : '', e.spec, e.brand].filter(Boolean).join(' · ');
        const pic = e.images.length ? `<img class="eq-pic" src="${esc(e.images[0].url)}" alt="" loading="lazy">` : badge(e.cat);
        return `<div class="eq-card" style="--i:${Math.min(i, 14)}" data-eq-open="${e.id}" role="button" tabindex="0">
            <div class="eq-top">
                ${pic}
                <span class="eq-who"><b>${esc(e.name)}</b><small>${esc(sub || cat(e.cat).name)}</small></span>
                <span class="eq-qty"><b>${e.qty}</b><small>${esc((KIT.units[e.unit] || KIT.units.piece)[e.qty === 1 ? 0 : 1])}${e.out ? ', ' + e.here + ' here' : ''}</small></span>
            </div>
            ${chips.length ? `<div class="eq-chips">${chips.join('')}</div>` : ''}
            <div class="eq-acts">
                ${e.here > 0 ? `<button type="button" class="btn btn-white" data-eq-give="${e.id}">Give to a worker</button>` : ''}
                ${e.holders.length === 1 ? `<button type="button" class="btn btn-white" data-eq-ret="${e.holders[0].assignmentId}">Returned</button>` : ''}
                <button type="button" class="btn btn-ghost" data-eq-open="${e.id}">History</button>
            </div>
        </div>`;
    }

    function paintItems() {
        const q = $id('eqSearch').value.trim().toLowerCase();
        const has = [...new Set(DATA.items.map((e) => e.cat))];
        if (CAT !== 'all' && !has.includes(CAT)) CAT = 'all';
        const order = Object.keys(KIT.cats);
        $id('eqCats').innerHTML = DATA.items.length ? [`<button type="button" class="eq-pill" data-cat="all" aria-pressed="${CAT === 'all' && !REPAIR_ONLY}">Every kind</button>`]
            .concat(order.filter((k) => has.includes(k)).map((k) => `<button type="button" class="eq-pill" data-cat="${k}" aria-pressed="${CAT === k && !REPAIR_ONLY}">${cat(k).svg}${esc(cat(k).name)}</button>`))
            .concat(DATA.items.some((e) => e.condition === 'repair' || e.condition === 'broken') ? [`<button type="button" class="eq-pill" data-cat="repair" aria-pressed="${REPAIR_ONLY}">Needs repair</button>`] : []).join('') : '';
        const rows = DATA.items.filter((e) => {
            if (REPAIR_ONLY && !(e.condition === 'repair' || e.condition === 'broken')) return false;
            if (!REPAIR_ONLY && CAT !== 'all' && e.cat !== CAT) return false;
            if (!q) return true;
            const t = KIT.types[e.type] || {};
            return [e.name, e.typeName, t.local, e.brand, e.model, e.serialNo, e.spec, e.keptAt, e.notes, ...e.holders.map((h) => h.name)].some((v) => v && String(v).toLowerCase().includes(q));
        });
        $id('eqItemsEmpty').hidden = DATA.items.length > 0;
        $id('eqBar').hidden = $id('eqCats').hidden = DATA.items.length === 0;
        $id('eqNoMatch').hidden = !(DATA.items.length > 0 && rows.length === 0);
        let i = 0;
        $id('eqGroups').innerHTML = order.filter((k) => rows.some((e) => e.cat === k)).map((k) => {
            const mine = rows.filter((e) => e.cat === k);
            return `<section class="eq-group">
                <h3 class="eq-group-h">${badge(k, true)}${esc(cat(k).name)} <small>${mine.length}</small></h3>
                <div class="eq-grid">${mine.map((e) => itemCard(e, i++)).join('')}</div>
            </section>`;
        }).join('');
    }

    function paintOut() {
        const byPerson = new Map();
        DATA.out.forEach((a) => { if (!byPerson.has(a.personId)) byPerson.set(a.personId, []); byPerson.get(a.personId).push(a); });
        $id('eqOutEmpty').hidden = DATA.out.length > 0;
        $id('eqOut').innerHTML = [...byPerson.values()].map((list, i) => {
            const n = list.reduce((t, a) => t + a.qty, 0);
            const late = list.filter((a) => a.overdue).length;
            return `<div class="eq-person" style="--i:${i}">
                <div class="eq-person-h"><span class="eq-av" style="--h:${hue(list[0].name)}">${esc((list[0].name || '?').trim().charAt(0).toUpperCase())}</span>
                    <span><b>${esc(list[0].name)}</b><small>Holds ${plural(n, 'thing', 'things')}${late ? ', ' + late + ' past due' : ''}</small></span></div>
                ${list.map((a) => `<div class="eq-line">
                    ${badge(a.cat, true)}
                    <span class="eq-line-b"><b>${a.qty > 1 ? esc(units(a.unit, a.qty)) + ': ' : ''}${esc(a.item)}</b>
                        <small class="${a.overdue ? 'is-late' : ''}">Given ${esc(sayDate(a.givenOn))}${a.dueOn ? (a.overdue ? ', was due ' : ', due back ') + esc(sayDate(a.dueOn)) : ''}</small></span>
                    <button type="button" class="btn btn-white" data-eq-ret="${a.id}">Returned</button>
                </div>`).join('')}
            </div>`;
        }).join('');
    }

    function countTag(c) {
        if (c.status === 'open') return '<span class="eq-tagc is-open">Still open</span>';
        const s = c.summary || {};
        if (s.missingPieces > 0) return `<span class="eq-tagc is-bad">${plural(s.missingPieces, 'piece', 'pieces')} missing</span>`;
        return '<span class="eq-tagc is-ok">' + (s.allHere ? 'Everything was there' : 'Nothing missing of what was counted') + '</span>';
    }
    function paintCounts() {
        $id('eqCountsEmpty').hidden = DATA.counts.length > 0;
        $id('eqCounts').innerHTML = DATA.counts.map((c, i) => {
            const s = c.summary || {};
            const bits = [c.season ? c.season.title : '', c.status === 'done' ? plural(s.checked || 0, 'item', 'items') + ' counted' + (s.notChecked ? ', ' + s.notChecked + ' skipped' : '') : ''].filter(Boolean);
            return `<div class="eq-row eq-count" style="--i:${i}" data-eq-countopen="${c.id}" role="button" tabindex="0">
                ${actIco(c.status === 'open' ? 'found' : ((s.missingPieces || 0) > 0 ? 'missing' : 'counted'))}
                <span class="eq-row-b"><b>${esc(c.title || 'Count on ' + sayDate(c.countedOn))}</b><small>${esc([sayDate(c.countedOn), ...bits].join(' · '))}</small>${countTag(c)}</span>
            </div>`;
        }).join('');
    }

    function logLine(l, withItem) {
        let words;
        const n = l.qty !== null && l.qty !== undefined ? Math.abs(l.qty) : null;
        const u = n ? units(l.unit, n) : '';
        const who = l.person || 'a worker';
        switch (l.action) {
            case 'given': words = (u ? u + ' given to ' : 'Given to ') + who; break;
            case 'returned': words = (u ? u + ' returned by ' : 'Returned by ') + who; break;
            case 'damaged': words = (u ? u + ' came back damaged from ' : 'Came back damaged from ') + who; break;
            case 'lost': words = (u ? u + ' lost' : 'Lost') + (l.person ? ', was with ' + l.person : ''); break;
            case 'found': words = (u ? u : 'Some') + ' more found'; break;
            case 'missing': words = (u ? u : 'Some') + ' missing in a count'; break;
            case 'counted': words = 'Counted, ' + (n !== null ? units(l.unit, n) : 'nothing') + ' seen'; break;
            case 'added': words = 'Added to the list' + (u ? ', ' + u : ''); break;
            case 'deleted': words = 'Moved to the Trash'; break;
            default: words = l.says || 'Changed';
        }
        return `<div class="eq-row">
            ${actIco(l.action)}
            <span class="eq-row-b"><b>${withItem ? esc(l.item) + ': ' : ''}${esc(words)}</b><small>${esc(sayDate(l.at))}${l.at && l.at.length > 10 ? ', ' + esc(l.at.slice(11, 16)) : ''}</small>${l.note ? `<p>${esc(l.note)}</p>` : ''}</span>
        </div>`;
    }
    function paintHistory() {
        $id('eqHistoryEmpty').hidden = DATA.logs.length > 0;
        $id('eqHistory').innerHTML = DATA.logs.map((l, i) => logLine(l, true).replace('class="eq-row"', `class="eq-row" style="--i:${Math.min(i, 16)}"`)).join('');
    }

    function setTab(which) {
        TAB = which;
        root.querySelectorAll('[data-eq-tab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.eqTab === which ? 'true' : 'false'));
        root.querySelectorAll('[data-eq-pane]').forEach((p) => { p.hidden = p.dataset.eqPane !== which; });
    }
    root.querySelectorAll('[data-eq-tab]').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.eqTab)));
    $id('eqSearch').addEventListener('input', paintItems);

    /* ---- photos (one helper for each grid) ---- */
    function photoGrid(hostId, addId, inputId, list) {
        const g = { list, busy: 0 };
        g.paint = () => {
            const host = $id(hostId);
            host.querySelectorAll('.eq-ph-t').forEach((n) => n.remove());
            g.list.forEach((p, i) => {
                const t = document.createElement('div');
                t.className = 'eq-ph-t' + (p.up ? ' is-up' : '');
                t.innerHTML = (p.url ? `<img src="${esc(p.url)}" alt="">` : '') + (p.up ? '' : `<button type="button" data-ph-del="${i}" aria-label="Remove photo">✕</button>`);
                host.insertBefore(t, $id(addId));
            });
            $id(addId).hidden = g.list.length >= MAX_PHOTOS;
        };
        g.set = (arr) => { g.list = arr; g.paint(); };
        $id(inputId).addEventListener('change', async (e) => {
            const files = [...(e.target.files || [])].slice(0, MAX_PHOTOS - g.list.length);
            e.target.value = '';
            for (const file of files) {
                const slot = { up: true, url: URL.createObjectURL(file) };
                g.list.push(slot);
                g.busy++;
                g.paint();
                try {
                    const small = await (window.aneeShrinkPhoto ? window.aneeShrinkPhoto(file) : file);
                    const fd = new FormData();
                    fd.append('image', small);
                    const res = await api(U.photo, { method: 'POST', body: fd });
                    Object.assign(slot, { path: res.data.path, url: res.data.url, up: false });
                } catch (err) {
                    g.list.splice(g.list.indexOf(slot), 1);
                    toast(err.message || 'The photo did not upload.', 'error');
                } finally { g.busy--; g.paint(); }
            }
        });
        $id(hostId).addEventListener('click', (e) => {
            const d = e.target.closest('[data-ph-del]');
            if (!d) return;
            e.preventDefault();
            g.list.splice(Number(d.dataset.phDel), 1);
            g.paint();
        });
        g.paths = () => g.list.filter((p) => p.path).map((p) => p.path);
        return g;
    }
    const itemPhotos = photoGrid('eqItemPhotos', 'eqItemPhotoAdd', 'eqItemPhotoInput', []);
    const givePhotos = photoGrid('eqGivePhotos', 'eqGivePhotoAdd', 'eqGivePhotoInput', []);

    /* ---- steppers ---- */
    document.addEventListener('click', (e) => {
        const b = e.target.closest('.eq-step [data-step]');
        if (!b) return;
        const input = b.closest('.eq-step').querySelector('input');
        const min = input.min !== '' ? Number(input.min) : 0;
        const max = input.max !== '' ? Number(input.max) : Infinity;
        input.value = Math.max(min, Math.min(max, (parseInt(input.value, 10) || 0) + Number(b.dataset.step)));
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

    /* ---- add or edit ---- */
    const F = { id: 0, type: '', unit: 'piece', cond: 'good', autoName: '' };
    function paintType() {
        const t = KIT.types[F.type];
        $id('eqTypeNow').textContent = t ? t.name + (t.local && t.local !== t.name ? ' (' + t.local + ')' : '') : 'Pick a kind, like water pump or drum';
        $id('eqTypeNow').classList.toggle('is-none', !t);
        $id('eqTypeIco').innerHTML = t ? badge(t.cat, true) : '🧰';
        $id('eqSerialLabel').firstChild.textContent = (t && t.id === 'plate' ? 'Plate number ' : 'Serial number ');
        $id('eqSerial').placeholder = t && t.id === 'plate' ? 'Like ABC 1234' : 'Helps prove it is yours if it is stolen';
        $id('eqSpec').placeholder = (t && t.hint) ? t.hint : 'Like color, size or length';
        $id('eqSpecLabel').textContent = t && t.hint ? t.hint.split(',')[0] : 'Size or color';
    }
    function paintUnits() {
        $id('eqUnits').innerHTML = Object.keys(KIT.units).map((u) => `<button type="button" data-unit="${u}" aria-pressed="${u === F.unit}">${esc(KIT.units[u][1])}</button>`).join('');
    }
    function paintConds() {
        $id('eqConds').querySelectorAll('[data-cond]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.cond === F.cond ? 'true' : 'false'));
    }
    function openItem(e) {
        F.id = e ? e.id : 0;
        F.type = e ? e.type : '';
        F.unit = e ? e.unit : 'piece';
        F.cond = e ? e.condition : 'good';
        F.autoName = '';
        $id('eqItemTitle').textContent = e ? 'Edit ' + e.name : 'Add equipment';
        $id('eqName').value = e ? e.name : '';
        $id('eqQty').value = e ? e.qty : 1;
        $id('eqQty').min = e && e.out ? Math.max(1, e.out) : 1;
        $id('eqQtyHint').hidden = !(e && e.out);
        if (e && e.out) $id('eqQtyHint').innerHTML = `<b>${e.out}</b> ${e.out === 1 ? 'is' : 'are'} with workers now.`;
        $id('eqSpec').value = e ? (e.spec || '') : '';
        $id('eqSerial').value = e ? (e.serialNo || '') : '';
        $id('eqKept').value = e ? (e.keptAt || '') : '';
        $id('eqBrand').value = e ? (e.brand || '') : '';
        $id('eqModel').value = e ? (e.model || '') : '';
        $id('eqPrice').value = e && e.price !== null ? e.price : '';
        $id('eqBought').value = e ? (e.boughtOn || '') : '';
        $id('eqNotes').value = e ? (e.notes || '') : '';
        const more = !!(e && (e.brand || e.model || e.price !== null || e.boughtOn || e.notes));
        $id('eqMore').classList.toggle('is-open', more);
        $id('eqMoreBtn').setAttribute('aria-expanded', String(more));
        $id('eqItemDelete').hidden = !e;
        itemPhotos.set(e ? e.images.map((im) => ({ path: im.path, url: im.url })) : []);
        paintType(); paintUnits(); paintConds();
        window.smDateTags?.();
        openSheet('eqItemSheet');
        if (!e) setTimeout(() => openTypes(), 260);
    }
    $id('eqMoreBtn').addEventListener('click', () => {
        const open = !$id('eqMore').classList.contains('is-open');
        $id('eqMore').classList.toggle('is-open', open);
        $id('eqMoreBtn').setAttribute('aria-expanded', String(open));
    });
    $id('eqUnits').addEventListener('click', (e) => { const b = e.target.closest('[data-unit]'); if (b) { F.unit = b.dataset.unit; paintUnits(); } });
    $id('eqConds').addEventListener('click', (e) => { const b = e.target.closest('[data-cond]'); if (b) { F.cond = b.dataset.cond; paintConds(); } });

    function openTypes() {
        $id('eqTypeSearch').value = '';
        paintTypes();
        openSheet('eqTypeSheet');
    }
    function paintTypes() {
        const q = $id('eqTypeSearch').value.trim().toLowerCase();
        const html = Object.keys(KIT.cats).map((k) => {
            const list = Object.entries(KIT.types).filter(([key, t]) => t.cat === k && (!q || t.name.toLowerCase().includes(q) || (t.local || '').toLowerCase().includes(q) || cat(k).name.toLowerCase().includes(q)));
            if (!list.length) return '';
            return `<div class="eq-tcat">${badge(k, true)}${esc(cat(k).name)}</div>` + list.map(([key, t]) => `
                <button type="button" class="dt-row eq-trow${key === F.type ? ' is-on' : ''}" data-type="${key}">
                    <span class="dt-row-body"><b>${esc(t.name)}</b><i>${esc(t.local && t.local !== t.name ? t.local : (KIT.units[t.unit] || KIT.units.piece)[1])}</i></span>
                    <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </button>`).join('');
        }).join('');
        $id('eqTypeList').innerHTML = html || '<p class="text-sm text-gray-500 p-2">No kind by that name. Pick Something else under Other things.</p>';
    }
    $id('eqTypeBtn').addEventListener('click', openTypes);
    $id('eqTypeSearch').addEventListener('input', paintTypes);
    $id('eqTypeList').addEventListener('click', (e) => {
        const b = e.target.closest('[data-type]');
        if (!b) return;
        const t = KIT.types[b.dataset.type];
        const name = $id('eqName');
        // The name follows the kind until the farmer types one of their own.
        if (!name.value.trim() || name.value === F.autoName) { name.value = b.dataset.type === 'other' ? '' : t.name; F.autoName = name.value; }
        F.type = b.dataset.type;
        if (!F.id) F.unit = t.unit;
        paintType(); paintUnits();
        closeSheet('eqTypeSheet');
    });

    $id('eqItemSave').addEventListener('click', async () => {
        if (itemPhotos.busy) { toast('Wait for the photos to finish uploading.', 'error'); return; }
        if (!F.type) { toast('Pick what kind of thing it is.', 'error'); openTypes(); return; }
        const name = $id('eqName').value.trim();
        if (!name) { toast('Give it a name.', 'error'); $id('eqName').focus(); return; }
        const qty = parseInt($id('eqQty').value, 10);
        if (!(qty >= 1)) { toast('Type how many you have.', 'error'); return; }
        const body = {
            type: F.type, name, qty, unit: F.unit, condition: F.cond,
            spec: $id('eqSpec').value, serialNo: $id('eqSerial').value, keptAt: $id('eqKept').value,
            brand: $id('eqBrand').value, model: $id('eqModel').value, price: $id('eqPrice').value === '' ? null : $id('eqPrice').value,
            boughtOn: $id('eqBought').value || null, notes: $id('eqNotes').value, images: itemPhotos.paths(),
        };
        const btn = $id('eqItemSave');
        btn.disabled = true;
        try {
            const res = await api(F.id ? U.one(F.id) : U.store, { method: F.id ? 'PUT' : 'POST', body });
            take(res);
            closeSheet('eqItemSheet');
            toast(res.message || 'Saved.');
            if (VIEW && F.id === VIEW) openView(VIEW, true);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });
    $id('eqItemDelete').addEventListener('click', async () => {
        if (!F.id || !window.confirmAction) return;
        const ok = await window.confirmAction({ title: 'Delete this item?', message: 'It goes to the Trash. You can put it back within 30 days.', confirmText: 'Delete' });
        if (!ok) return;
        try {
            const res = await api(U.one(F.id), { method: 'DELETE' });
            take(res);
            closeSheet('eqItemSheet');
            if (VIEW === F.id) closeSheet('eqViewSheet');
            toast(res.message || 'Deleted.');
        } catch (err) { toast(err.message, 'error'); }
    });

    /* ---- one item ---- */
    let VIEW = 0;
    const itemOf = (id) => DATA.items.find((e) => e.id === Number(id));
    async function openView(id, quiet) {
        const e = itemOf(id);
        if (!e) return;
        VIEW = e.id;
        const t = KIT.types[e.type] || {};
        const facts = [
            ['Kind', e.typeName + (t.local && t.local !== e.typeName ? ' (' + t.local + ')' : '')],
            [t.hint ? t.hint.split(',')[0] : 'Size', e.spec], ['Brand', [e.brand, e.model].filter(Boolean).join(' ')],
            [t.id === 'plate' ? 'Plate' : 'Serial', e.serialNo], ['Kept at', e.keptAt], ['Condition', CONDS[e.condition] || e.condition],
            ['Bought', [e.boughtOn ? sayDate(e.boughtOn) : '', e.price !== null ? money(e.price) + ' each' : ''].filter(Boolean).join(', ')], ['Notes', e.notes],
        ].filter(([, v]) => v);
        $id('eqView').innerHTML = `
            <div class="eq-v-top">${badge(e.cat)}<span><b>${esc(e.name)}</b><small>${esc(cat(e.cat).name)}</small></span></div>
            <div class="eq-v-n">
                <div><small>On the list</small><b>${esc(units(e.unit, e.qty))}</b></div>
                <div><small>At the farm</small><b>${e.here}</b></div>
                <div><small>With workers</small><b>${e.out}</b></div>
            </div>
            <dl class="eq-facts">${facts.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
            ${e.images.length ? `<div class="eq-v-h">Photos</div><div class="eq-thumbs">${e.images.map((im) => `<button type="button" class="eq-thumb" data-eq-big="${esc(im.url)}" aria-label="Open photo"><img src="${esc(im.url)}" alt="" loading="lazy"></button>`).join('')}</div>` : ''}
            ${e.holders.length ? `<div class="eq-v-h">With workers now</div>${e.holders.map((h) => `<div class="eq-line"><span class="eq-av" style="--h:${hue(h.name)}">${esc(h.name.trim().charAt(0).toUpperCase())}</span>
                <span class="eq-line-b"><b>${esc(h.name)}${h.qty > 1 || e.qty > 1 ? ': ' + esc(units(e.unit, h.qty)) : ''}</b><small class="${h.overdue ? 'is-late' : ''}">${h.dueOn ? (h.overdue ? 'Was due ' : 'Due back ') + esc(sayDate(h.dueOn)) : 'No due date'}</small></span>
                <button type="button" class="btn btn-white" data-eq-ret="${h.assignmentId}">Returned</button></div>`).join('')}` : ''}
            <div class="eq-v-h">History</div>
            <div class="eq-tl" id="eqViewLog"><p class="eq-wait">Loading its history</p></div>`;
        $id('eqViewGive').hidden = !(e.here > 0);
        $id('eqViewLost').hidden = !(e.here > 0);
        if (!quiet) openSheet('eqViewSheet');
        try {
            const res = await api(U.log(e.id));
            if (VIEW !== e.id) return;
            const logs = res.data.logs || [];
            $id('eqViewLog').innerHTML = logs.length ? logs.map((l) => logLine(l, false)).join('') : '<p class="eq-wait">Nothing yet.</p>';
        } catch (err) { $id('eqViewLog').innerHTML = `<p class="eq-wait">${esc(err.message)}</p>`; }
    }
    $id('eqViewEdit').addEventListener('click', () => { const e = itemOf(VIEW); if (e) openItem(e); });
    $id('eqViewGive').addEventListener('click', () => openGive(VIEW));
    $id('eqViewLost').addEventListener('click', () => openLost(VIEW));

    /* ---- give ---- */
    const G = { id: 0, who: 0 };
    function paintWho() {
        const w = WORKERS.find((x) => x.id === G.who);
        $id('eqWhoNow').textContent = w ? w.name : 'Choose the worker';
        $id('eqWhoNow').classList.toggle('is-none', !w);
    }
    function openGive(id) {
        const e = itemOf(id);
        if (!e) return;
        if (!WORKERS.length) {
            window.confirmAction?.({ title: 'Add your workers first', message: 'Things are given to people on your Global Workers list. Add your crew there, then come back.', confirmText: 'Open Global Workers' })
                .then((ok) => { if (ok) location.href = U.workers; });
            return;
        }
        G.id = e.id;
        G.who = WORKERS.length === 1 ? WORKERS[0].id : 0;
        $id('eqGiveTitle').textContent = 'Give ' + e.name;
        $id('eqGiveQty').value = 1;
        $id('eqGiveQty').max = e.here;
        $id('eqGiveQtyWrap').hidden = e.here <= 1 && e.qty <= 1;
        $id('eqGiveHere').textContent = e.here + ' at the farm, not with anyone.';
        $id('eqGiveOn').value = today();
        $id('eqGiveDue').value = '';
        $id('eqGiveNote').value = '';
        givePhotos.set([]);
        paintWho();
        window.smDateTags?.();
        openSheet('eqGiveSheet');
    }
    $id('eqWhoBtn').addEventListener('click', () => {
        const holding = (pid) => DATA.out.filter((a) => a.personId === pid).reduce((t, a) => t + a.qty, 0);
        $id('eqWhoList').innerHTML = WORKERS.map((w) => `
            <button type="button" class="dt-row${w.id === G.who ? ' is-on' : ''}" data-who="${w.id}">
                <span class="dt-row-e">👷</span>
                <span class="dt-row-body"><b>${esc(w.name)}</b><i>${holding(w.id) ? 'Holds ' + plural(holding(w.id), 'thing', 'things') + ' now' : 'Holds nothing now'}</i></span>
                <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </button>`).join('') + `<a class="text-sm font-bold text-brand-700 p-2" href="${esc(U.workers)}">Someone else? Add them in Global Workers</a>`;
        openSheet('eqWhoSheet');
    });
    $id('eqWhoList').addEventListener('click', (e) => {
        const r = e.target.closest('[data-who]');
        if (!r) return;
        G.who = Number(r.dataset.who);
        paintWho();
        closeSheet('eqWhoSheet');
    });
    $id('eqGiveSave').addEventListener('click', async () => {
        if (givePhotos.busy) { toast('Wait for the photo to finish uploading.', 'error'); return; }
        if (!G.who) { toast('Choose the worker.', 'error'); return; }
        const qty = parseInt($id('eqGiveQty').value, 10) || 1;
        const btn = $id('eqGiveSave');
        btn.disabled = true;
        try {
            const res = await api(U.give(G.id), { method: 'POST', body: { globalWorkerId: G.who, qty, givenOn: $id('eqGiveOn').value || today(), dueOn: $id('eqGiveDue').value || null, note: $id('eqGiveNote').value.trim(), images: givePhotos.paths() } });
            take(res);
            closeSheet('eqGiveSheet');
            toast(res.message || 'Given.');
            if (VIEW === G.id && document.getElementById('eqViewSheet').classList.contains('is-open')) openView(VIEW, true);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /* ---- returned ---- */
    const R = { id: 0, qty: 1, state: 'good', rest: 'keep' };
    function paintReturn() {
        const back = Math.max(0, Math.min(R.qty, parseInt($id('eqRetQty').value, 10) || 0));
        const rest = R.qty - back;
        $id('eqRetStateWrap').hidden = back === 0;
        $id('eqRetRestWrap').hidden = rest === 0;
        $id('eqRetRestLabel').textContent = 'The other ' + rest;
        if (back === 0) R.rest = 'lost';
        $id('eqRetState').querySelectorAll('[data-v]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.v === R.state ? 'true' : 'false'));
        $id('eqRetRest').querySelectorAll('[data-v]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.v === R.rest ? 'true' : 'false'));
        $id('eqRetSave').textContent = back === 0 ? 'Mark as lost' : 'Save';
    }
    function openReturn(assignmentId) {
        const a = DATA.out.find((x) => x.id === Number(assignmentId));
        if (!a) return;
        Object.assign(R, { id: a.id, qty: a.qty, state: 'good', rest: 'keep' });
        $id('eqRetSay').textContent = a.name + ' has ' + (a.qty > 1 ? units(a.unit, a.qty) + ' of ' : '') + a.item + ', given ' + sayDate(a.givenOn) + '.';
        $id('eqRetQty').max = a.qty;
        $id('eqRetQty').value = a.qty;
        $id('eqRetQtyWrap').hidden = a.qty <= 1;
        $id('eqRetOn').value = today();
        $id('eqRetNote').value = '';
        paintReturn();
        window.smDateTags?.();
        openSheet('eqReturnSheet');
    }
    $id('eqRetQty').addEventListener('input', paintReturn);
    $id('eqRetState').addEventListener('click', (e) => { const b = e.target.closest('[data-v]'); if (b) { R.state = b.dataset.v; paintReturn(); } });
    $id('eqRetRest').addEventListener('click', (e) => { const b = e.target.closest('[data-v]'); if (b) { R.rest = b.dataset.v; paintReturn(); } });
    // One thing that did not come back: offer "Lost" in one tap.
    $id('eqRetSave').addEventListener('click', async () => {
        const back = Math.max(0, Math.min(R.qty, parseInt($id('eqRetQty').value, 10) || 0));
        if (back === 0 && R.qty > 0 && window.confirmAction) {
            const ok = await window.confirmAction({ title: 'Mark as lost?', message: 'None came back. They are taken off your list, and the history keeps who had them.', confirmText: 'Mark as lost' });
            if (!ok) return;
        }
        const btn = $id('eqRetSave');
        btn.disabled = true;
        try {
            const res = await api(U.ret(R.id), { method: 'POST', body: { returnedOn: $id('eqRetOn').value || today(), returnedQty: back, state: R.state, rest: back === 0 ? 'lost' : R.rest, note: $id('eqRetNote').value.trim() } });
            take(res);
            closeSheet('eqReturnSheet');
            toast(res.message || 'Saved.');
            if (VIEW && document.getElementById('eqViewSheet').classList.contains('is-open')) openView(VIEW, true);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /* ---- lost ---- */
    const L = { id: 0, countId: null };
    function openLost(id, n, countId) {
        const e = itemOf(id);
        if (!e) return;
        L.id = e.id;
        L.countId = countId || null;
        $id('eqLostSay').textContent = e.here + ' of ' + e.name + ' at the farm. What is gone is taken off the list, and the history keeps the day and your note.';
        $id('eqLostQty').max = Math.max(1, e.here);
        $id('eqLostQty').value = Math.max(1, Math.min(e.here, n || 1));
        $id('eqLostNote').value = countId ? 'Missing in a count' : '';
        openSheet('eqLostSheet');
    }
    $id('eqLostSave').addEventListener('click', async () => {
        const qty = parseInt($id('eqLostQty').value, 10) || 0;
        if (qty < 1) { toast('Type how many.', 'error'); return; }
        const btn = $id('eqLostSave');
        btn.disabled = true;
        try {
            const res = await api(U.lost(L.id), { method: 'POST', body: { qty, mode: 'lost', countId: L.countId, note: $id('eqLostNote').value.trim() } });
            take(res);
            closeSheet('eqLostSheet');
            toast(res.message || 'Saved.');
            if (L.countId && C) showCount(L.countId);
            if (VIEW && document.getElementById('eqViewSheet').classList.contains('is-open')) openView(VIEW, true);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /* ---- counts ---- */
    let C = null;
    const START = { season: 0 };
    function openCountStart() {
        if (DATA.stats.openCount) { showCount(DATA.stats.openCount); return; }
        if (!DATA.items.length) { toast('Add your equipment first. Then count it.', 'error'); return; }
        START.season = SEASONS.length ? SEASONS[0].id : 0;
        $id('eqStartOn').value = today();
        $id('eqStartTitle').value = '';
        paintStartSeasons();
        window.smDateTags?.();
        openSheet('eqStartSheet');
    }
    function paintStartSeasons() {
        $id('eqStartSeason').innerHTML = SEASONS.slice(0, 8).map((s) => `<button type="button" data-v="${s.id}" aria-pressed="${s.id === START.season}">${esc(s.title)}</button>`).join('')
            + `<button type="button" data-v="0" aria-pressed="${!START.season}">No season</button>`;
    }
    $id('eqStartSeason').addEventListener('click', (e) => { const b = e.target.closest('[data-v]'); if (b) { START.season = Number(b.dataset.v); paintStartSeasons(); } });
    $id('eqStartGo').addEventListener('click', async () => {
        const btn = $id('eqStartGo');
        btn.disabled = true;
        try {
            const res = await api(U.counts, { method: 'POST', body: { countedOn: $id('eqStartOn').value || today(), scheduleId: START.season || null, title: $id('eqStartTitle').value.trim() } });
            closeSheet('eqStartSheet');
            C = res.data;
            paintCount();
            openSheet('eqCountSheet');
            load();
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });
    async function showCount(id) {
        try {
            C = (await api(U.count(id))).data;
            paintCount();
            if (!document.getElementById('eqCountSheet').classList.contains('is-open')) openSheet('eqCountSheet');
        } catch (err) { toast(err.message, 'error'); }
    }
    function lineState(l) {
        if (l.found === null || l.found === undefined) return '';
        if (l.found < l.expected) return 'short';
        if (l.found > l.expected) return 'extra';
        return 'ok';
    }
    function lineSay(l) {
        const s = lineState(l);
        if (s === 'short') return `<span class="eq-c-st is-short">${l.expected - l.found} missing</span>`;
        if (s === 'extra') return `<span class="eq-c-st is-extra">${l.found - l.expected} more than the list</span>`;
        if (s === 'ok') return '<span class="eq-c-st is-ok">All here</span>';
        return '';
    }
    function paintCount() {
        if (!C) return;
        const c = C.count;
        const open = c.status === 'open';
        $id('eqCountTitle').textContent = c.title || (open ? 'Counting' : 'Count on ' + sayDate(c.countedOn));
        $id('eqCountSub').textContent = [sayDate(c.countedOn), c.season ? c.season.title : ''].filter(Boolean).join(' · ');
        $id('eqCountDrop').textContent = open ? 'Cancel count' : 'Delete count';
        $id('eqCountFinish').hidden = !open;
        const lines = C.lines;
        const done = lines.filter((l) => l.found !== null && l.found !== undefined).length;
        if (open) {
            const byCat = Object.keys(KIT.cats).filter((k) => lines.some((l) => l.cat === k));
            $id('eqCountBody').innerHTML = `
                <div class="eq-c-prog"><i style="width:${lines.length ? (done / lines.length * 100).toFixed(1) : 0}%"></i></div>
                <p class="eq-c-say" id="eqCountSay">${done} of ${lines.length} counted</p>
                ${byCat.map((k) => `<div class="eq-tcat">${badge(k, true)}${esc(cat(k).name)}</div>` + lines.filter((l) => l.cat === k).map((l) => countLine(l)).join('')).join('')}`;
        } else {
            const s = c.summary || {};
            const missing = (s.missing || []);
            const extra = (s.extra || []);
            const lineOf = (id) => lines.find((l) => l.equipmentId === id) || {};
            $id('eqCountBody').innerHTML = `
                <div class="eq-res ${s.missingPieces ? 'is-bad' : 'is-ok'}"><b>${s.missingPieces ? plural(s.missingPieces, 'piece is', 'pieces are') + ' missing' : (s.allHere ? 'Everything is there' : 'Nothing missing of what was counted')}</b>
                    <small>${plural(s.checked || 0, 'item', 'items')} counted${s.notChecked ? ', ' + s.notChecked + ' not counted' : ''}${s.extraPieces ? ', ' + s.extraPieces + ' more than the list' : ''}</small></div>
                ${missing.length ? `<div class="eq-v-h">Missing</div>` + missing.map((m) => {
                    const settled = (lineOf(m.equipmentId).settled || {}).lost || 0;
                    const item = itemOf(m.equipmentId);
                    return `<div class="eq-fix"><span><b>${esc(m.name)}</b>: ${esc(units(m.unit, m.n))} not found</span>${settled >= m.n ? '<em>Taken off the list</em>' : (item && item.here > 0 ? `<button type="button" class="btn btn-white" data-eq-lostc="${m.equipmentId}" data-n="${m.n - settled}">Mark as lost</button>` : '')}</div>`;
                }).join('') : ''}
                ${extra.length ? `<div class="eq-v-h">More than the list</div>` + extra.map((m) => {
                    const settled = (lineOf(m.equipmentId).settled || {}).found || 0;
                    return `<div class="eq-fix"><span><b>${esc(m.name)}</b>: ${esc(units(m.unit, m.n))} more</span>${settled >= m.n ? '<em>Added to the list</em>' : `<button type="button" class="btn btn-white" data-eq-foundc="${m.equipmentId}" data-n="${m.n - settled}">Add to the list</button>`}</div>`;
                }).join('') : ''}
                <div class="eq-v-h">Every item</div>
                ${lines.map((l) => `<div class="eq-c-line ${lineState(l) ? 'is-' + lineState(l) : ''}"><span class="eq-c-b"><b>${esc(l.name)}</b><small>${l.found === null || l.found === undefined ? 'Not counted' : 'Found ' + l.found + ' of ' + l.expected}${l.out ? ', ' + l.out + ' with workers' : ''}</small></span>${lineSay(l)}</div>`).join('')}`;
        }
    }
    function countLine(l) {
        const st = lineState(l);
        const withSay = l.with.length ? ', and ' + l.with.map((w) => (w.qty > 1 ? w.qty + ' with ' : 'with ') + w.name).join(', ') : '';
        return `<div class="eq-c-line ${st ? 'is-' + st : ''}" data-line="${l.equipmentId}">
            <span class="eq-c-b"><b>${esc(l.name)}</b><small>Should be ${esc(units(l.unit, l.expected))} here${esc(withSay)}${l.keptAt ? ' · ' + esc(l.keptAt) : ''}</small><span data-line-say>${lineSay(l)}</span></span>
            <span class="eq-c-step">
                ${st === 'ok' ? '' : `<button type="button" class="eq-c-all" data-all="${l.expected}">All here</button>`}
                <span class="eq-step">
                    <button type="button" data-step="-1" aria-label="One less"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 12h12"/></svg></button>
                    <input type="number" min="0" max="100000" inputmode="numeric" value="${l.found === null || l.found === undefined ? '' : l.found}" placeholder="?" data-found aria-label="How many of ${esc(l.name)} you see">
                    <button type="button" data-step="1" aria-label="One more"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg></button>
                </span>
            </span>
        </div>`;
    }
    const lineTimers = {};
    function setFound(id, value) {
        const l = C.lines.find((x) => x.equipmentId === id);
        if (!l) return;
        l.found = value === '' || value === null ? null : Math.max(0, parseInt(value, 10) || 0);
        const row = $id('eqCountBody').querySelector(`[data-line="${id}"]`);
        if (row) {
            const st = lineState(l);
            row.className = 'eq-c-line' + (st ? ' is-' + st : '');
            row.querySelector('[data-line-say]').innerHTML = lineSay(l);
            const all = row.querySelector('.eq-c-all');
            if (all) all.hidden = st === 'ok';
            const input = row.querySelector('[data-found]');
            if (document.activeElement !== input) input.value = l.found === null ? '' : l.found;
        }
        const done = C.lines.filter((x) => x.found !== null && x.found !== undefined).length;
        const bar = $id('eqCountBody').querySelector('.eq-c-prog i');
        if (bar) bar.style.width = (C.lines.length ? done / C.lines.length * 100 : 0).toFixed(1) + '%';
        const say = $id('eqCountSay');
        if (say) say.textContent = done + ' of ' + C.lines.length + ' counted';
        clearTimeout(lineTimers[id]);
        lineTimers[id] = setTimeout(() => saveLine(id), 450);
    }
    async function saveLine(id) {
        const l = C && C.lines.find((x) => x.equipmentId === id);
        if (!l) return;
        try { await api(U.count(C.count.id) + '/line', { method: 'POST', body: { equipmentId: id, found: l.found } }); }
        catch (err) { toast(err.message, 'error'); }
    }
    $id('eqCountBody').addEventListener('input', (e) => {
        const input = e.target.closest('[data-found]');
        if (!input) return;
        setFound(Number(input.closest('[data-line]').dataset.line), input.value);
    });
    $id('eqCountBody').addEventListener('click', (e) => {
        const all = e.target.closest('[data-all]');
        if (all) {
            const row = all.closest('[data-line]');
            row.querySelector('[data-found]').value = all.dataset.all;
            setFound(Number(row.dataset.line), all.dataset.all);
            return;
        }
        const lc = e.target.closest('[data-eq-lostc]');
        if (lc) { openLost(Number(lc.dataset.eqLostc), Number(lc.dataset.n), C.count.id); return; }
        const fc = e.target.closest('[data-eq-foundc]');
        if (fc) { foundFromCount(Number(fc.dataset.eqFoundc), Number(fc.dataset.n)); }
    });
    async function foundFromCount(id, n) {
        try {
            const res = await api(U.lost(id), { method: 'POST', body: { qty: n, mode: 'found', countId: C.count.id } });
            take(res);
            toast(res.message || 'Added.');
            showCount(C.count.id);
        } catch (err) { toast(err.message, 'error'); }
    }
    $id('eqCountFinish').addEventListener('click', async () => {
        if (!C) return;
        // Wait for the last typed number to be kept first.
        await Promise.all(Object.keys(lineTimers).map((id) => { clearTimeout(lineTimers[id]); delete lineTimers[id]; return saveLine(Number(id)); }));
        const left = C.lines.filter((l) => l.found === null || l.found === undefined).length;
        if (left && window.confirmAction) {
            const ok = await window.confirmAction({ title: 'Finish with ' + plural(left, 'item', 'items') + ' not counted?', message: 'They are left out of this count, not counted as missing.', confirmText: 'Finish count' });
            if (!ok) return;
        }
        const btn = $id('eqCountFinish');
        btn.disabled = true;
        try {
            const res = await api(U.count(C.count.id) + '/finish', { method: 'POST' });
            C = { count: res.data.count, lines: res.data.lines };
            if (res.data.page) { DATA = res.data.page; paint(); }
            paintCount();
            $id('eqCountBody').scrollTop = 0;
            toast(res.message || 'Count finished.');
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });
    $id('eqCountDrop').addEventListener('click', async () => {
        if (!C || !window.confirmAction) return;
        const open = C.count.status === 'open';
        const ok = await window.confirmAction({ title: open ? 'Cancel this count?' : 'Delete this count?', message: open ? 'What you typed so far is thrown away. Nothing on your list changes.' : 'Only the count goes. Your list and its history stay.', confirmText: open ? 'Cancel count' : 'Delete' });
        if (!ok) return;
        try {
            const res = await api(U.count(C.count.id), { method: 'DELETE' });
            take(res);
            C = null;
            closeSheet('eqCountSheet');
            toast(res.message || 'Done.');
        } catch (err) { toast(err.message, 'error'); }
    });

    /* ---- clicks on the page ---- */
    root.querySelectorAll('[data-eq-add]').forEach((b) => b.addEventListener('click', () => openItem(null)));
    document.querySelectorAll('[data-eq-count]').forEach((b) => b.addEventListener('click', openCountStart));
    root.addEventListener('click', (e) => {
        const go = e.target.closest('[data-go]');
        if (go) {
            const k = go.dataset.go;
            if (k === 'repair') { REPAIR_ONLY = DATA.items.some((x) => x.condition === 'repair' || x.condition === 'broken'); CAT = 'all'; setTab('items'); paintItems(); }
            else { if (k === 'items') REPAIR_ONLY = false; setTab(k); if (k === 'items') paintItems(); }
            return;
        }
        const pill = e.target.closest('[data-cat]');
        if (pill) { REPAIR_ONLY = pill.dataset.cat === 'repair'; CAT = REPAIR_ONLY ? 'all' : pill.dataset.cat; paintItems(); return; }
        const give = e.target.closest('[data-eq-give]');
        if (give) { e.stopPropagation(); openGive(Number(give.dataset.eqGive)); return; }
        const ret = e.target.closest('[data-eq-ret]');
        if (ret) { e.stopPropagation(); openReturn(Number(ret.dataset.eqRet)); return; }
        const op = e.target.closest('[data-eq-open]');
        if (op) { openView(Number(op.dataset.eqOpen)); return; }
        const co = e.target.closest('[data-eq-countopen]');
        if (co) { showCount(Number(co.dataset.eqCountopen)); }
    });
    root.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const card = e.target.closest('[data-eq-open][role="button"], [data-eq-countopen]');
        if (!card || e.target !== card) return;
        e.preventDefault();
        card.click();
    });
    $id('eqView').addEventListener('click', (e) => {
        const ret = e.target.closest('[data-eq-ret]');
        if (ret) { openReturn(Number(ret.dataset.eqRet)); return; }
        const big = e.target.closest('[data-eq-big]');
        if (big) { $id('eqBig').src = big.dataset.eqBig; openSheet('eqPhotoSheet'); }
    });

    load();
};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', __init, { once: true });
    else __init();
})();
</script>
@endpush
