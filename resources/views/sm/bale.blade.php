@extends(request()->boolean('partial') ? 'layouts.partial' : 'layouts.app')

@section('title', 'Bale Record · ' . $schedule->title)
@section('page-title', 'Bale Record')
@section('page-subtitle', $schedule->title)
@section('help-key', 'workers')
@section('back', \App\Support\BackTo::url(route('sm.hub', ['id' => $schedule->id]), $schedule->id))

{{-- The Bale Record (salary advance), 2026-12-24, the owner: "record the cash advances of your workers ... how much
     per cropping season is usually being advanced and add how much is paid ... an option to upload images for
     evidences". What a person owes follows them from season to season (App\Support\Bale); this page shows the
     season's own lending and paying beside it. A task that takes part of the pay writes its own payment, counted
     once the task is done. The owner's alone, like Workers. --}}
@push('head')
@include('partials.tag-sheet-css')
<style>
    .bl-wrap { max-width: 60rem; margin: 0 auto; }
    .bl-hero { position: relative; overflow: hidden; display: flex; flex-wrap: wrap; align-items: center; gap: .9rem 1rem; padding: 1.05rem 1.15rem;
        border-radius: 1.3rem; color: #e8f1de; background: radial-gradient(120% 140% at 100% 0%, #4a7c2a 0%, #1d3310 55%, #0f1d08 100%); }
    .bl-hero-ico { flex: none; width: 3rem; height: 3rem; border-radius: 1rem; display: grid; place-items: center; background: rgb(255 255 255 / .12); color: #f5d34a;
        animation: blBob 4s ease-in-out infinite; }
    .bl-hero-ico svg { width: 1.6rem; height: 1.6rem; }
    @keyframes blBob { 50% { transform: translateY(-3px) rotate(-2deg); } }
    .bl-hero-t { flex: 1 1 14rem; min-width: 0; }
    .bl-hero-t h2 { font-family: var(--font-heading); font-weight: 800; font-size: 1.15rem; color: #fff; }
    .bl-hero-t p { margin-top: .2rem; font-size: .84rem; line-height: 1.5; color: #c9dcb5; }
    .bl-hero-acts { display: flex; flex-wrap: wrap; gap: .5rem; flex: 1 1 100%; }
    @media (min-width: 720px) { .bl-hero-acts { flex: none; } }
    .bl-cta { display: inline-flex; align-items: center; gap: .4rem; padding: .6rem 1rem; border-radius: 999px; font-weight: 800; font-size: .88rem;
        color: #2b2300; background: #f5c518; box-shadow: 0 10px 22px -14px rgb(245 197 24 / .9);
        transition: transform .28s cubic-bezier(.22,1,.36,1), background-color .28s cubic-bezier(.22,1,.36,1); }
    .bl-cta:hover { transform: translateY(-1px); background: #ffd23f; }
    .bl-cta svg { width: 1.05rem; height: 1.05rem; }
    .bl-cta.is-ghost { color: #fff; background: rgb(255 255 255 / .14); box-shadow: none; }
    .bl-cta.is-ghost:hover { background: rgb(255 255 255 / .22); }
    .bl-cta[disabled] { opacity: .55; pointer-events: none; }

    .bl-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; margin: .9rem 0 .4rem; }
    @media (min-width: 720px) { .bl-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .bl-stat { padding: .75rem .85rem; border-radius: 1.1rem; background: var(--color-white); border: 1px solid var(--color-gray-200);
        animation: blRise .34s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 45ms); }
    .bl-stat small { display: block; font-size: .7rem; font-weight: 700; color: var(--color-gray-500); }
    .bl-stat b { display: block; margin-top: .15rem; font-size: 1.12rem; font-weight: 800; color: var(--color-gray-900); font-variant-numeric: tabular-nums;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .bl-stat i { display: block; margin-top: .1rem; font-style: normal; font-size: .68rem; color: var(--color-gray-500); }
    .bl-stat.is-owed b { color: #b45309; }
    .bl-stat.is-paid b { color: var(--color-brand-700); }
    @keyframes blRise { from { opacity: 0; transform: translateY(8px); } }
    .bl-wait { display: flex; align-items: flex-start; gap: .5rem; margin: .5rem 0 0; padding: .6rem .8rem; border-radius: .95rem; font-size: .8rem; line-height: 1.45;
        color: #7a5200; background: #fff7df; border: 1px solid #f3dc9b; }
    .bl-wait[hidden] { display: none; }
    .bl-wait svg { flex: none; width: 1rem; height: 1rem; margin-top: .1rem; }
    .bl-lock { margin: .6rem 0 0; padding: .65rem .85rem; border-radius: .95rem; font-size: .8rem; color: var(--color-gray-600); background: var(--color-gray-50); border: 1px solid var(--color-gray-200); }
    .bl-lock[hidden] { display: none; }

    .bl-tabs { display: inline-flex; gap: .25rem; margin: 1rem 0 .75rem; padding: .25rem; border-radius: 999px; background: var(--color-gray-100); }
    .bl-tab { padding: .42rem .95rem; border-radius: 999px; font-size: .82rem; font-weight: 800; color: var(--color-gray-600);
        transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .bl-tab[aria-selected="true"] { color: var(--color-gray-900); background: var(--color-white); box-shadow: 0 4px 14px -8px rgb(15 23 42 / .4); }
    .bl-pane[hidden] { display: none; }
    .bl-pane { animation: blRise .3s cubic-bezier(.22,1,.36,1) both; }

    .bl-grid { display: grid; gap: .75rem; }
    @media (min-width: 720px) { .bl-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .bl-card { padding: .9rem 1rem; border-radius: 1.2rem; background: var(--color-white); border: 1px solid var(--color-gray-200);
        animation: blRise .34s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 40ms);
        transition: border-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .bl-card:hover { border-color: var(--color-brand-300, #a8cc7e); box-shadow: 0 16px 32px -26px rgb(15 23 42 / .5); }
    .bl-card.is-off { opacity: .78; }
    .bl-top { display: flex; align-items: center; gap: .7rem; }
    .bl-av { flex: none; width: 2.6rem; height: 2.6rem; border-radius: 999px; display: grid; place-items: center; font-weight: 800; color: #fff; background: hsl(var(--h) 45% 38%); }
    .bl-who { flex: 1; min-width: 0; }
    .bl-who b { display: block; font-weight: 800; color: var(--color-gray-900); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .bl-who small { display: block; font-size: .74rem; color: var(--color-gray-500); }
    .bl-owe { flex: none; text-align: right; }
    .bl-owe small { display: block; font-size: .66rem; font-weight: 700; color: var(--color-gray-500); }
    .bl-owe b { display: block; font-size: 1.05rem; font-weight: 800; color: #b45309; font-variant-numeric: tabular-nums; }
    .bl-owe.is-clear b { color: var(--color-brand-700); }
    .bl-bar { position: relative; height: .5rem; margin-top: .75rem; border-radius: 999px; background: #fde9c7; overflow: hidden; }
    .bl-bar i { position: absolute; inset: 0 auto 0 0; width: 0; border-radius: inherit; background: linear-gradient(90deg, #6b9f3d, #3d6823);
        transition: width .6s cubic-bezier(.22,1,.36,1); }
    .bl-bar.is-none { background: var(--color-gray-100); }
    .bl-facts { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .6rem; }
    .bl-fact { padding: .18rem .55rem; border-radius: 999px; font-size: .7rem; font-weight: 700; color: var(--color-gray-700); background: var(--color-gray-100); }
    .bl-fact.is-wait { color: #8a5a00; background: #fff4d6; }
    .bl-fact.is-old { color: #7c2d12; background: #ffedd5; }
    .bl-fact.is-usual { color: #2d5016; background: #eef6e4; }
    .bl-acts { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .75rem; }
    .bl-acts .btn { padding: .35rem .75rem; font-size: .78rem; }
    .bl-empty { padding: 2rem 1rem; text-align: center; border-radius: 1.2rem; border: 1px dashed var(--color-gray-300); color: var(--color-gray-500); font-size: .88rem; line-height: 1.5; }
    .bl-empty b { display: block; margin-bottom: .25rem; color: var(--color-gray-800); font-size: .95rem; }

    .bl-filter { display: flex; flex-wrap: wrap; gap: .35rem; margin-bottom: .7rem; }
    .bl-pill { padding: .36rem .7rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: var(--color-gray-600); background: var(--color-gray-100);
        transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .bl-pill[aria-pressed="true"] { color: #fff; background: var(--color-brand-600); }
    .bl-list { display: grid; gap: .5rem; }
    .bl-row { display: flex; align-items: flex-start; gap: .7rem; padding: .75rem .85rem; border-radius: 1.05rem; background: var(--color-white); border: 1px solid var(--color-gray-200);
        animation: blRise .3s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i, 0) * 30ms); }
    .bl-row-ico { flex: none; width: 2.2rem; height: 2.2rem; border-radius: .8rem; display: grid; place-items: center; }
    .bl-row-ico svg { width: 1.1rem; height: 1.1rem; }
    .bl-row-ico.is-advance { color: #b45309; background: #fff1d6; }
    .bl-row-ico.is-payment { color: #3f6d1f; background: #e6f2da; }
    .bl-row-ico.is-wait { color: #8a5a00; background: #fff7df; }
    .bl-row-b { flex: 1; min-width: 0; }
    .bl-row-b b { display: block; font-size: .88rem; font-weight: 800; color: var(--color-gray-900); }
    .bl-row-b small { display: block; margin-top: .1rem; font-size: .74rem; color: var(--color-gray-500); overflow-wrap: anywhere; }
    .bl-row-b p { margin-top: .25rem; font-size: .8rem; line-height: 1.45; color: var(--color-gray-700); overflow-wrap: anywhere; }
    .bl-tagw { display: inline-block; margin-top: .3rem; padding: .12rem .5rem; border-radius: 999px; font-size: .66rem; font-weight: 800; color: #8a5a00; background: #fff4d6; }
    .bl-tagw.is-done { color: #2d5016; background: #eef6e4; }
    .bl-amt { flex: none; text-align: right; font-weight: 800; font-size: .92rem; font-variant-numeric: tabular-nums; }
    .bl-amt.is-advance { color: #b45309; }
    .bl-amt.is-payment { color: var(--color-brand-700); }
    .bl-amt button { display: block; margin: .35rem 0 0 auto; padding: .2rem .55rem; border-radius: 999px; font-size: .7rem; font-weight: 800; color: var(--color-gray-600);
        background: var(--color-gray-100); transition: background-color .28s cubic-bezier(.22,1,.36,1); }
    .bl-amt button:hover { background: var(--color-gray-200); }
    .bl-thumbs { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .45rem; }
    .bl-thumb { width: 3.2rem; height: 3.2rem; border-radius: .6rem; overflow: hidden; background: var(--color-gray-100); border: 1px solid var(--color-gray-200); cursor: zoom-in; }
    .bl-thumb img { width: 100%; height: 100%; object-fit: cover; }

    /* The form. */
    .bl-seg { display: grid; grid-template-columns: 1fr 1fr; gap: .3rem; padding: .25rem; border-radius: .9rem; background: var(--color-gray-100); }
    .bl-seg button { padding: .55rem .5rem; border-radius: .7rem; font-size: .86rem; font-weight: 800; color: var(--color-gray-600);
        transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .bl-seg button[aria-pressed="true"] { color: var(--color-gray-900); background: var(--color-white); box-shadow: 0 4px 14px -8px rgb(15 23 42 / .4); }
    .bl-seg button[aria-pressed="true"][data-kind="advance"] { color: #92400e; }
    .bl-seg button[aria-pressed="true"][data-kind="payment"] { color: #2d5016; }
    .bl-money { position: relative; }
    .bl-money span { position: absolute; left: .8rem; top: 50%; translate: 0 -50%; font-weight: 800; color: var(--color-gray-500); }
    .bl-money input { padding-left: 2rem; font-size: 1.1rem; font-weight: 800; font-variant-numeric: tabular-nums; }
    .bl-quick { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .45rem; }
    .bl-quick button { padding: .3rem .65rem; border-radius: 999px; font-size: .76rem; font-weight: 800; color: #2d5016; background: #eef6e4;
        transition: background-color .28s cubic-bezier(.22,1,.36,1); }
    .bl-quick button:hover { background: #dcedc8; }
    .bl-quick[hidden] { display: none; }
    .bl-methods { display: flex; flex-wrap: wrap; gap: .35rem; }
    .bl-methods button { padding: .4rem .75rem; border-radius: 999px; font-size: .8rem; font-weight: 700; color: var(--color-gray-700); background: var(--color-white);
        border: 1px solid var(--color-gray-200); transition: background-color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .bl-methods button[aria-pressed="true"] { color: #fff; background: var(--color-brand-600); border-color: var(--color-brand-600); }
    .bl-methods button[hidden] { display: none; }
    .bl-ph { display: grid; grid-template-columns: repeat(auto-fill, minmax(4.6rem, 1fr)); gap: .45rem; }
    .bl-ph-t { position: relative; aspect-ratio: 1; border-radius: .8rem; overflow: hidden; background: var(--color-gray-100); border: 1px solid var(--color-gray-200);
        animation: blRise .28s cubic-bezier(.22,1,.36,1) both; }
    .bl-ph-t img { width: 100%; height: 100%; object-fit: cover; }
    .bl-ph-t button { position: absolute; top: .25rem; right: .25rem; width: 1.6rem; height: 1.6rem; border-radius: 999px; display: grid; place-items: center;
        color: #fff; background: rgb(15 23 42 / .65); font-size: .85rem; line-height: 1; }
    .bl-ph-t.is-up::after { content: ''; position: absolute; inset: 0; margin: auto; width: 1.4rem; height: 1.4rem; border-radius: 999px;
        border: 2.5px solid var(--color-brand-500); border-right-color: transparent; animation: blSpin .8s linear infinite; }
    @keyframes blSpin { to { transform: rotate(360deg); } }
    .bl-ph-add { aspect-ratio: 1; border-radius: .8rem; display: grid; place-items: center; text-align: center; font-size: .7rem; font-weight: 800; color: var(--color-gray-500);
        border: 1.5px dashed var(--color-gray-300); background: var(--color-gray-50); cursor: pointer; transition: border-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .bl-ph-add:hover { border-color: var(--color-brand-500); color: var(--color-brand-700); }
    .bl-ph-add svg { width: 1.3rem; height: 1.3rem; margin: 0 auto .2rem; }
    .bl-ph-add[hidden] { display: none; }
    .bl-owes-now { margin-top: .45rem; font-size: .78rem; color: var(--color-gray-500); }
    .bl-owes-now b { color: #b45309; }
    .bl-big { display: block; width: 100%; max-height: 75vh; object-fit: contain; border-radius: .9rem; background: #000; }

    html.dark .bl-stat, html.dark .bl-card, html.dark .bl-row { background: #151b12; border-color: #2b3a1c; }
    html.dark .bl-stat.is-owed b, html.dark .bl-owe b, html.dark .bl-amt.is-advance, html.dark .bl-owes-now b { color: #f3b55b; }
    html.dark .bl-bar { background: #3a2a10; }
    html.dark .bl-fact { background: #20271a; color: #cbd5c0; }
    html.dark .bl-fact.is-wait, html.dark .bl-tagw { background: #2a2210; color: #f3d9a4; }
    html.dark .bl-fact.is-old { background: #2c1a10; color: #f6c3a0; }
    html.dark .bl-fact.is-usual, html.dark .bl-tagw.is-done, html.dark .bl-quick button { background: #1c2616; color: #c5e09f; }
    html.dark .bl-row-ico.is-advance { background: #3a2a10; color: #f3b55b; }
    html.dark .bl-row-ico.is-payment { background: #1c2616; color: #c5e09f; }
    html.dark .bl-wait { background: #241d0c; border-color: #4a3a12; color: #f3d9a4; }
    html.dark .bl-methods button { background: #1c2416; border-color: #2b3a1c; color: #cbd5c0; }
    html.dark .bl-methods button[aria-pressed="true"] { background: #4a7c2a; border-color: #4a7c2a; color: #fff; }
    @media (prefers-reduced-motion: reduce) {
        .bl-hero-ico, .bl-stat, .bl-card, .bl-row, .bl-pane, .bl-ph-t { animation: none; }
        .bl-bar i, .bl-tab, .bl-pill, .bl-seg button, .bl-cta { transition: none; }
    }
    html.sm-still .bl-hero-ico, html.sm-still .bl-stat, html.sm-still .bl-card, html.sm-still .bl-row, html.sm-still .bl-pane { animation: none; }
</style>
@endpush

@section('content')
@php $sym = \App\Support\Region::symbol(); @endphp
<div class="bl-wrap" id="blRoot">
    @include('sm.partials.module-header', ['schedule' => $schedule, 'module' => 'bale'])

    <div class="bl-hero">
        <span class="bl-hero-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="12" rx="2.5" fill="currentColor" fill-opacity=".18"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5v5M18 9.5v5"/></svg></span>
        <div class="bl-hero-t">
            <h2>Bale Record (salary advance)</h2>
            <p>What each worker borrowed this season, what they paid back, and what they still owe. What someone owes follows them to your next season.</p>
        </div>
        <div class="bl-hero-acts">
            <button type="button" class="bl-cta" data-bl-new="advance">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Record a bale
            </button>
            <button type="button" class="bl-cta is-ghost" data-bl-new="payment">Record a payment</button>
        </div>
    </div>

    <div class="bl-stats" id="blStats">
        <div class="bl-stat" style="--i:0"><small>Lent this season</small><b data-st="advanced">{{ $sym }}0.00</b><i data-st-say="advanced">&nbsp;</i></div>
        <div class="bl-stat is-paid" style="--i:1"><small>Paid back this season</small><b data-st="paid">{{ $sym }}0.00</b><i data-st-say="paid">&nbsp;</i></div>
        <div class="bl-stat is-owed" style="--i:2"><small>Still owed by this crew</small><b data-st="owed">{{ $sym }}0.00</b><i>All seasons together</i></div>
        <div class="bl-stat" style="--i:3"><small>Usually lent in a season</small><b data-st="usual">None yet</b><i data-st-say="usual">&nbsp;</i></div>
    </div>
    <p class="bl-wait" id="blWait" hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/></svg>
        <span id="blWaitSay"></span>
    </p>
    <p class="bl-lock" id="blLock" hidden>This season is closed, so its records are kept as they are. Record new bales and payments in an open season. What each person owes follows them there.</p>

    <div class="bl-tabs" role="tablist">
        <button type="button" class="bl-tab" role="tab" aria-selected="true" data-bl-tab="crew">Workers</button>
        <button type="button" class="bl-tab" role="tab" aria-selected="false" data-bl-tab="list">All records</button>
    </div>

    <div class="bl-pane" data-bl-pane="crew">
        <div class="bl-grid" id="blCrew"></div>
        <div class="bl-empty" id="blCrewEmpty" hidden><b>No workers on this season yet</b>Add your crew in Workers first. Then record what each one borrows here.</div>
    </div>
    <div class="bl-pane" data-bl-pane="list" hidden>
        <div class="bl-filter" id="blFilter"></div>
        <div class="bl-list" id="blList"></div>
        <div class="bl-empty" id="blListEmpty" hidden><b>No records yet</b>Every bale and payment of this season shows here, with its photos. Payments taken from pay on a task show here too.</div>
    </div>
</div>
@endsection

@push('sheets')
{{-- One form for both: a bale (money lent) and a payment back. --}}
<div class="sheet hidden" id="blEntrySheet" style="--sheet-width:30rem" data-static="true">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="blEntryTitle">Record a bale</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body space-y-4">
        <div class="bl-seg" role="group" aria-label="What happened">
            <button type="button" data-kind="advance" aria-pressed="true">Bale (money lent)</button>
            <button type="button" data-kind="payment" aria-pressed="false">Payment back</button>
        </div>
        <div>
            <span class="form-label">Worker <span class="text-red-500">*</span></span>
            <button type="button" class="crop-tag" id="blWhoBtn">
                <span class="crop-tag-e">👷</span>
                <span class="crop-tag-t is-none" id="blWhoNow">Choose the worker</span>
                <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
            </button>
            <p class="bl-owes-now" id="blOwesNow" hidden></p>
        </div>
        <div>
            <label class="form-label" for="blAmount">How much <span class="text-red-500">*</span></label>
            <div class="bl-money"><span>{{ $sym }}</span><input type="number" id="blAmount" class="form-input" min="0" step="0.01" inputmode="decimal" placeholder="0.00"></div>
            <div class="bl-quick" id="blQuick" hidden></div>
        </div>
        <div>
            <span class="form-label">When</span>
            @include('partials.date-tag', ['id' => 'blDate', 'empty' => 'Pick a date'])
        </div>
        <div>
            <span class="form-label">How it was given</span>
            <div class="bl-methods" id="blMethods">
                @foreach ($methods as $key => $label)
                    <button type="button" data-method="{{ $key }}" aria-pressed="false" @if ($key === 'pay') hidden @endif>{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <div>
            <label class="form-label" for="blNote" id="blNoteLabel">What it is for <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="blNote" class="form-input" rows="2" maxlength="2000" placeholder="Like school fees, medicine, or rice for the family"></textarea>
        </div>
        <div>
            <span class="form-label">Photos for proof <span class="text-gray-400 font-normal">(optional)</span></span>
            <div class="bl-ph" id="blPhotos">
                <label class="bl-ph-add" id="blPhotoAdd">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="3"/><circle cx="12" cy="13" r="3.4"/><path d="M8.5 6l1.4-2.2h4.2L15.5 6"/></svg>Add photo</span>
                    <input type="file" id="blPhotoInput" accept="image/*" multiple hidden>
                </label>
            </div>
            <p class="form-hint">A receipt, a signed note or a photo of the money given. Up to 6.</p>
        </div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost text-red-600 mr-auto" id="blDelete" hidden>Delete</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-primary" id="blSave">Save</button>
    </div>
</div>

<div class="sheet hidden" id="blWhoSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Which worker?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dt-rows" id="blWhoList"></div>
</div>

<div class="sheet hidden" id="blPhotoSheet" style="--sheet-width:44rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Photo</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body"><img class="bl-big" id="blBig" alt=""></div>
</div>
@endpush

@push('scripts')
<script>
(() => {
const __init = () => {
    const root = document.getElementById('blRoot');
    if (!root) return;
    // A sheet opened once is moved to <body> and outlives the pane; keep only this pane's copies.
    const scope = root.closest('[data-module]');
    if (scope) ['blEntrySheet', 'blWhoSheet', 'blPhotoSheet'].forEach((id) => document.querySelectorAll('#' + id).forEach((el) => { if (!scope.contains(el)) el.remove(); }));

    const $id = (i) => document.getElementById(i);
    const esc = window.escapeHtml || ((s) => String(s ?? ''));
    const SYM = @json($sym);
    const SID = {{ (int) $schedule->id }};
    const U = {
        list: @json(route('sm.bale.list', ['id' => $schedule->id])),
        store: @json(route('sm.bale.store')),
        update: (id) => @json(route('sm.bale.update')) + '?id=' + id,
        del: (id) => @json(route('sm.bale.destroy')) + '?id=' + id + '&scheduleId=' + SID,
        photo: @json(route('sm.bale.photo')),
    };
    const METHODS = @json($methods);
    const MAX_PHOTOS = 6;
    const money = (n) => SYM + Math.abs(Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const MONTH = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const sayDate = (v) => { if (!v) return ''; const [y, m, d] = v.split('-').map(Number); return MONTH[m - 1] + ' ' + d + (y !== new Date().getFullYear() ? ', ' + y : ''); };
    const today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    const hue = (s) => [...String(s)].reduce((h, c) => (h * 31 + c.charCodeAt(0)) % 360, 7);
    const ICO = {
        advance: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg>',
        payment: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg>',
        wait: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>',
    };

    let DATA = { crew: [], entries: [], totals: {}, usual: null, locked: false };
    let FILTER = 'all';
    const F = { id: 0, kind: 'advance', card: 0, method: 'cash', photos: [], busy: 0 };

    async function load() {
        try {
            const res = await api(U.list);
            DATA = res.data;
            paint();
        } catch (err) { toast(err.message, 'error'); }
    }

    function paint() {
        const t = DATA.totals || {};
        const st = (k) => root.querySelector(`[data-st="${k}"]`);
        st('advanced').textContent = money(t.advanced);
        st('paid').textContent = money(t.paid);
        st('owed').textContent = money(t.owed);
        const nAdv = DATA.entries.filter((e) => e.kind === 'advance').length;
        root.querySelector('[data-st-say="advanced"]').textContent = nAdv ? nAdv + (nAdv === 1 ? ' bale' : ' bales') : 'Nothing lent yet';
        const nPay = DATA.entries.filter((e) => e.kind === 'payment' && !(e.activity && !e.activity.done)).length;
        root.querySelector('[data-st-say="paid"]').textContent = nPay ? nPay + (nPay === 1 ? ' payment' : ' payments') : 'Nothing paid back yet';
        if (DATA.usual && DATA.usual.seasons > 0) {
            st('usual').textContent = money(DATA.usual.average);
            root.querySelector('[data-st-say="usual"]').textContent = DATA.usual.seasons === 1 ? 'From 1 season with bales' : 'Average of ' + DATA.usual.seasons + ' seasons with bales';
        } else {
            st('usual').textContent = 'None yet';
            root.querySelector('[data-st-say="usual"]').textContent = 'Shows once bales are recorded';
        }
        $id('blWait').hidden = !(t.waiting > 0);
        $id('blWaitSay').textContent = money(t.waiting) + ' will be taken from pay on tasks that are not done yet. It counts as paid once each task is marked done.';
        $id('blLock').hidden = !DATA.locked;
        root.querySelectorAll('[data-bl-new]').forEach((b) => { b.disabled = !!DATA.locked; });
        paintCrew();
        paintList();
    }

    function paintCrew() {
        const host = $id('blCrew');
        $id('blCrewEmpty').hidden = DATA.crew.length > 0;
        host.innerHTML = DATA.crew.map((p, i) => {
            const owed = p.all.owed;
            const lent = p.all.advanced;
            const pct = lent > 0 ? Math.max(0, Math.min(100, (p.all.paid / lent) * 100)) : 0;
            const facts = [];
            if (p.season.advanced > 0 || p.season.paid > 0) facts.push(`<span class="bl-fact">This season: lent ${money(p.season.advanced)}, paid ${money(p.season.paid)}</span>`);
            if (Math.abs(p.earlier) >= 0.01) facts.push(`<span class="bl-fact is-old">${p.earlier > 0 ? 'From earlier seasons ' + money(p.earlier) : 'Overpaid before ' + money(-p.earlier)}</span>`);
            if (p.season.waiting > 0) facts.push(`<span class="bl-fact is-wait">From pay, waiting: ${money(p.season.waiting)}</span>`);
            if (p.usual) facts.push(`<span class="bl-fact is-usual">Usually borrows ${money(p.usual.average)} a season</span>`);
            const owe = owed > 0.004 ? `<small>Still owes</small><b>${money(owed)}</b>` : (owed < -0.004 ? `<small>Paid more than lent</small><b>${money(-owed)}</b>` : `<small>${lent > 0 ? 'All paid' : 'No bale'}</small><b>${money(0)}</b>`);
            return `<div class="bl-card${p.onSeason ? '' : ' is-off'}" style="--i:${i}">
                <div class="bl-top">
                    <span class="bl-av" style="--h:${hue(p.name)}">${esc((p.name || '?').trim().charAt(0).toUpperCase())}</span>
                    <span class="bl-who"><b>${esc(p.name)}</b><small>${p.onSeason ? (lent > 0 ? money(lent) + ' lent in all, ' + money(p.all.paid) + ' paid' : 'Nothing borrowed yet') : 'No longer on this season'}</small></span>
                    <span class="bl-owe${owed > 0.004 ? '' : ' is-clear'}">${owe}</span>
                </div>
                <div class="bl-bar${lent > 0 ? '' : ' is-none'}" title="${Math.round(pct)}% paid back"><i data-w="${pct.toFixed(1)}"></i></div>
                ${facts.length ? `<div class="bl-facts">${facts.join('')}</div>` : ''}
                <div class="bl-acts">
                    ${p.onSeason && !DATA.locked ? `<button type="button" class="btn btn-white" data-bl-add="advance" data-card="${p.cardId}">+ Bale</button>
                    <button type="button" class="btn btn-white" data-bl-add="payment" data-card="${p.cardId}">Payment</button>` : ''}
                    <button type="button" class="btn btn-ghost" data-bl-history="${esc(p.key)}">History</button>
                </div>
            </div>`;
        }).join('');
        // The bars fill on the next frame, so a change is seen moving.
        requestAnimationFrame(() => host.querySelectorAll('.bl-bar i').forEach((b) => { b.style.width = b.dataset.w + '%'; }));
    }

    function paintList() {
        const people = DATA.crew.filter((p) => DATA.entries.some((e) => e.personKey === p.key));
        if (FILTER !== 'all' && !people.some((p) => p.key === FILTER)) FILTER = 'all';
        $id('blFilter').innerHTML = [`<button type="button" class="bl-pill" data-bl-filter="all" aria-pressed="${FILTER === 'all'}">Everyone</button>`]
            .concat(people.map((p) => `<button type="button" class="bl-pill" data-bl-filter="${esc(p.key)}" aria-pressed="${FILTER === p.key}">${esc(p.name)}</button>`)).join('');
        const rows = DATA.entries.filter((e) => FILTER === 'all' || e.personKey === FILTER);
        $id('blListEmpty').hidden = rows.length > 0;
        const nameOf = (e) => e.name || (DATA.crew.find((p) => p.key === e.personKey) || {}).name || 'Worker';
        $id('blList').innerHTML = rows.map((e, i) => {
            const waiting = e.activity && !e.activity.done;
            const kindCls = waiting ? 'is-wait' : (e.kind === 'advance' ? 'is-advance' : 'is-payment');
            const title = e.kind === 'advance' ? 'Bale to ' + nameOf(e) : (e.activity ? 'From pay: ' + nameOf(e) : 'Payment from ' + nameOf(e));
            const bits = [sayDate(e.date)];
            if (e.activity) bits.push('Task: ' + (e.activity.title || 'Untitled'));
            else if (e.methodSays) bits.push(e.methodSays);
            const thumbs = (e.images || []).length ? `<div class="bl-thumbs">${e.images.map((im) => `<button type="button" class="bl-thumb" data-bl-big="${esc(im.url)}" aria-label="Open photo"><img src="${esc(im.url)}" alt="" loading="lazy"></button>`).join('')}</div>` : '';
            const tag = e.activity ? `<span class="bl-tagw${waiting ? '' : ' is-done'}">${waiting ? 'Counts once the task is done' : 'Task done, counted'}</span>` : '';
            const edit = !e.activity && !DATA.locked ? `<button type="button" data-bl-edit="${e.id}">Edit</button>` : '';
            return `<div class="bl-row" style="--i:${Math.min(i, 12)}">
                <span class="bl-row-ico ${kindCls}">${waiting ? ICO.wait : ICO[e.kind]}</span>
                <span class="bl-row-b"><b>${esc(title)}</b><small>${esc(bits.filter(Boolean).join(' · '))}</small>${e.note && !e.activity ? `<p>${esc(e.note)}</p>` : ''}${tag}${thumbs}</span>
                <span class="bl-amt ${e.kind === 'advance' ? 'is-advance' : 'is-payment'}">${money(e.amount)}${edit}</span>
            </div>`;
        }).join('');
    }

    function setTab(which) {
        root.querySelectorAll('[data-bl-tab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.blTab === which ? 'true' : 'false'));
        root.querySelectorAll('[data-bl-pane]').forEach((p) => { p.hidden = p.dataset.blPane !== which; });
    }
    root.querySelectorAll('[data-bl-tab]').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.blTab)));

    /* ---- The form ---- */
    const crewCard = (cardId) => DATA.crew.find((p) => p.cardId === Number(cardId));
    function paintKind() {
        root.ownerDocument.querySelectorAll('#blEntrySheet .bl-seg button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.kind === F.kind ? 'true' : 'false'));
        $id('blEntryTitle').textContent = F.id ? (F.kind === 'advance' ? 'Edit this bale' : 'Edit this payment') : (F.kind === 'advance' ? 'Record a bale' : 'Record a payment');
        $id('blNoteLabel').firstChild.textContent = F.kind === 'advance' ? 'What it is for ' : 'Note ';
        $id('blNote').placeholder = F.kind === 'advance' ? 'Like school fees, medicine, or rice for the family' : 'Like paid in cash at the bodega';
        const payBtn = $id('blMethods').querySelector('[data-method="pay"]');
        payBtn.hidden = F.kind !== 'payment';
        if (F.kind !== 'payment' && F.method === 'pay') F.method = 'cash';
        paintMethods();
        paintWho();
    }
    function paintMethods() {
        $id('blMethods').querySelectorAll('[data-method]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.method === F.method ? 'true' : 'false'));
    }
    function paintWho() {
        const p = crewCard(F.card);
        const now = $id('blWhoNow');
        now.textContent = p ? p.name : 'Choose the worker';
        now.classList.toggle('is-none', !p);
        const owes = $id('blOwesNow');
        const quick = $id('blQuick');
        if (p && p.all.owed > 0.004) {
            owes.hidden = false;
            owes.innerHTML = `${esc(p.name)} owes <b>${money(p.all.owed)}</b> now${p.all.waiting > 0 ? ', with ' + money(p.all.waiting) + ' waiting from pay' : ''}.`;
        } else if (p) {
            owes.hidden = false;
            owes.textContent = p.name + ' owes nothing now.';
        } else owes.hidden = true;
        if (F.kind === 'payment' && p && p.all.owed > 0.004) {
            const half = Math.round(p.all.owed / 2 * 100) / 100;
            quick.innerHTML = `<button type="button" data-fill="${p.all.owed}">Pays all: ${money(p.all.owed)}</button>` + (half >= 1 ? `<button type="button" data-fill="${half}">Half: ${money(half)}</button>` : '');
            quick.hidden = false;
        } else { quick.hidden = true; quick.innerHTML = ''; }
    }
    function paintPhotos() {
        const host = $id('blPhotos');
        host.querySelectorAll('.bl-ph-t').forEach((n) => n.remove());
        const add = $id('blPhotoAdd');
        F.photos.forEach((p, i) => {
            const t = document.createElement('div');
            t.className = 'bl-ph-t' + (p.up ? ' is-up' : '');
            t.innerHTML = (p.url ? `<img src="${esc(p.url)}" alt="">` : '') + (p.up ? '' : `<button type="button" data-ph-del="${i}" aria-label="Remove photo">✕</button>`);
            host.insertBefore(t, add);
        });
        add.hidden = F.photos.length >= MAX_PHOTOS;
    }

    function openForm(kind, entry, cardId) {
        if (DATA.locked) { toast('This season is closed. Record it in an open season.', 'error'); return; }
        F.id = entry ? entry.id : 0;
        F.kind = entry ? entry.kind : kind;
        F.card = entry ? entry.cardId : (cardId || (DATA.crew.filter((p) => p.onSeason).length === 1 ? DATA.crew.find((p) => p.onSeason).cardId : 0));
        F.method = entry ? (entry.method || 'cash') : 'cash';
        F.photos = entry ? (entry.images || []).map((im) => ({ path: im.path, url: im.url })) : [];
        $id('blAmount').value = entry ? entry.amount : '';
        $id('blDate').value = entry ? entry.date : today();
        $id('blNote').value = entry ? (entry.note || '') : '';
        $id('blDelete').hidden = !entry;
        paintKind();
        paintPhotos();
        window.smDateTags?.();
        openSheet('blEntrySheet');
    }

    root.querySelectorAll('[data-bl-new]').forEach((b) => b.addEventListener('click', () => openForm(b.dataset.blNew)));
    root.addEventListener('click', (e) => {
        const add = e.target.closest('[data-bl-add]');
        if (add) { openForm(add.dataset.blAdd, null, Number(add.dataset.card)); return; }
        const hist = e.target.closest('[data-bl-history]');
        if (hist) { FILTER = hist.dataset.blHistory; paintList(); setTab('list'); return; }
        const fil = e.target.closest('[data-bl-filter]');
        if (fil) { FILTER = fil.dataset.blFilter; paintList(); return; }
        const ed = e.target.closest('[data-bl-edit]');
        if (ed) { const en = DATA.entries.find((x) => x.id === Number(ed.dataset.blEdit)); if (en) openForm(en.kind, en); return; }
        const big = e.target.closest('[data-bl-big]');
        if (big) { $id('blBig').src = big.dataset.blBig; openSheet('blPhotoSheet'); }
    });

    $id('blEntrySheet').querySelector('.bl-seg').addEventListener('click', (e) => {
        const b = e.target.closest('[data-kind]');
        if (!b) return;
        F.kind = b.dataset.kind;
        paintKind();
    });
    $id('blMethods').addEventListener('click', (e) => {
        const b = e.target.closest('[data-method]');
        if (!b) return;
        F.method = b.dataset.method;
        paintMethods();
    });
    $id('blQuick').addEventListener('click', (e) => {
        const b = e.target.closest('[data-fill]');
        if (b) $id('blAmount').value = Number(b.dataset.fill).toFixed(2);
    });
    $id('blWhoBtn').addEventListener('click', () => {
        const people = DATA.crew.filter((p) => p.onSeason);
        $id('blWhoList').innerHTML = people.length ? people.map((p) => `
            <button type="button" class="dt-row${p.cardId === F.card ? ' is-on' : ''}" data-who="${p.cardId}">
                <span class="dt-row-e">👷</span>
                <span class="dt-row-body"><b>${esc(p.name)}</b><i>${p.all.owed > 0.004 ? 'Owes ' + money(p.all.owed) : 'Owes nothing now'}</i></span>
                <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </button>`).join('') : '<p class="text-sm text-gray-500 p-2">No workers on this season yet. Add them in Workers first.</p>';
        openSheet('blWhoSheet');
    });
    $id('blWhoList').addEventListener('click', (e) => {
        const r = e.target.closest('[data-who]');
        if (!r) return;
        F.card = Number(r.dataset.who);
        paintWho();
        closeSheet('blWhoSheet');
    });

    $id('blPhotoInput').addEventListener('change', async (e) => {
        const files = [...(e.target.files || [])].slice(0, MAX_PHOTOS - F.photos.length);
        e.target.value = '';
        for (const file of files) {
            const slot = { up: true, url: URL.createObjectURL(file) };
            F.photos.push(slot);
            F.busy++;
            paintPhotos();
            try {
                const small = await (window.aneeShrinkPhoto ? window.aneeShrinkPhoto(file) : file);
                const fd = new FormData();
                fd.append('image', small);
                fd.append('scheduleId', SID);
                const res = await api(U.photo, { method: 'POST', body: fd });
                slot.path = res.data.path;
                slot.url = res.data.url;
                slot.up = false;
            } catch (err) {
                F.photos.splice(F.photos.indexOf(slot), 1);
                toast(err.message || 'The photo did not upload.', 'error');
            } finally {
                F.busy--;
                paintPhotos();
            }
        }
    });
    $id('blPhotos').addEventListener('click', (e) => {
        const d = e.target.closest('[data-ph-del]');
        if (!d) return;
        e.preventDefault();
        F.photos.splice(Number(d.dataset.phDel), 1);
        paintPhotos();
    });

    $id('blSave').addEventListener('click', async () => {
        if (F.busy) { toast('Wait for the photos to finish uploading.', 'error'); return; }
        const amount = parseFloat($id('blAmount').value);
        if (!F.card) { toast('Choose the worker.', 'error'); return; }
        if (!(amount > 0)) { toast('Type how much.', 'error'); $id('blAmount').focus(); return; }
        const body = {
            scheduleId: SID, scheduleWorkerId: F.card, kind: F.kind, amount,
            entryDate: $id('blDate').value || today(), method: F.method, note: $id('blNote').value.trim(),
            images: F.photos.filter((p) => p.path).map((p) => p.path),
        };
        const btn = $id('blSave');
        btn.disabled = true;
        try {
            const res = await api(F.id ? U.update(F.id) : U.store, { method: 'POST', body });
            DATA = res.data;
            paint();
            closeSheet('blEntrySheet');
            toast(res.message || 'Saved.');
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });
    $id('blDelete').addEventListener('click', async () => {
        if (!F.id || !window.confirmAction) return;
        const ok = await window.confirmAction({ title: F.kind === 'advance' ? 'Delete this bale?' : 'Delete this payment?', message: 'It goes to the Trash. You can put it back within 30 days.', confirmText: 'Delete' });
        if (!ok) return;
        try {
            const res = await api(U.del(F.id), { method: 'DELETE' });
            DATA = res.data;
            paint();
            closeSheet('blEntrySheet');
            toast(res.message || 'Deleted.');
        } catch (err) { toast(err.message, 'error'); }
    });

    // Tasks change what is taken from pay: read again whenever this pane comes back into view.
    if (window.__blShown) document.removeEventListener('sm:module-shown', window.__blShown);
    window.__blShown = (e) => { if (e.detail && e.detail.key === 'bale' && root.isConnected) load(); };
    document.addEventListener('sm:module-shown', window.__blShown);

    load();
};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', __init, { once: true });
    else __init();
})();
</script>
@endpush
