@extends('layouts.app')

@section('title', 'Checkout')
@section('page-title', 'Checkout')
@section('page-subtitle', $order ? 'Order ' . $order->orderNumber : ($item['name'] ?? ''))
@section('back', ! empty($signup) ? route('plans.choose') : (($item['kind'] ?? $order?->kind) === 'credits' ? route('ai.credits', ['tab' => 'buy']) : (($item['kind'] ?? $order?->kind) === 'addon' ? route('app.dashboard') : route('account.subscription'))))

@php
    /* Orders paid by hand (2026-09-30): one page, four steps -- how to pay,
       pay, send the proof, the outcome. Opened on an item (?item=) it starts
       at step one; opened on an order (?order=) it resumes where that order
       stands. Every write is CheckoutController's; see OrderService. */
    $money = fn ($v) => \App\Support\Region::money((float) $v);
    $isPlan = ($item['kind'] ?? $order?->kind) === 'plan';
    // The field helpers pack (2026-10-14), an add-on bought apart from a plan.
    $isAddon = ($item['kind'] ?? $order?->kind) === 'addon';
    $gcashFee = (float) $pay['gcashFee'];
    $aiPlan = $isPlan && $pay['aiAutoApprove'];
    $tierCfg = $isPlan && $item ? (array) config('tiers.' . $item['tier']) : [];
    $rankNow = \App\Support\ManualPay::rank($current);
    $rankNew = $isPlan && $item ? \App\Support\ManualPay::rank($item['tier']) : 0;
@endphp

@push('head')
<style>
    .co { max-width: 34rem; margin: 0 auto; }
    .co-dots { display: flex; align-items: center; justify-content: center; gap: .45rem; margin: .25rem 0 1rem; }
    .co-dots i { width: .5rem; height: .5rem; border-radius: 999px; background: #d6e0cc; transition: width .28s cubic-bezier(.22,1,.36,1), background .28s cubic-bezier(.22,1,.36,1); }
    .co-dots i.is-on { width: 1.6rem; background: #4a7c2a; }
    .co-dots i.is-done { background: #8fbf5f; }
    .co-sum { display: flex; align-items: center; gap: .85rem; padding: 1rem 1.1rem; }
    .co-sum .ic { flex: none; width: 2.8rem; height: 2.8rem; border-radius: .9rem; display: grid; place-items: center; background: #eef6e6; font-size: 1.35rem; }
    .co-sum b { display: block; color: #14210c; font-weight: 800; line-height: 1.25; }
    .co-sum small { display: block; color: #6b7280; font-size: .8rem; margin-top: .1rem; }
    .co-sum .amt { margin-left: auto; text-align: right; font-weight: 900; color: #14210c; white-space: nowrap; }
    .co-step { display: none; }
    /* One motion only: the next step fades in where it stands. It used to
       slide in sideways while the page scrolled up to it, two movements at
       once, which on a phone read as the screen lurching left then up. The
       page now jumps to the top while the step is still invisible (see
       show()), so all anybody sees is the step appearing. */
    .co-step.is-on { display: block; animation: coIn .26s cubic-bezier(.22,1,.36,1); }
    @keyframes coIn { from { opacity: 0; } to { opacity: 1; } }
    @media (prefers-reduced-motion: reduce) { .co-step.is-on { animation: none; } }
    .co-h { font-family: var(--font-heading); font-weight: 800; font-size: 1.2rem; color: #14210c; }
    .co-sub { color: #6b7280; font-size: .9rem; margin-top: .2rem; }
    /* The ways to pay */
    .co-methods { display: grid; gap: .65rem; margin-top: 1rem; }
    .co-method { display: flex; align-items: center; gap: .85rem; width: 100%; text-align: left; padding: .95rem 1rem; border-radius: 1.1rem;
        background: #fff; border: 2px solid #e5ebdf; transition: border-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .co-method:hover:not(:disabled) { transform: translateY(-1px); box-shadow: 0 12px 26px -20px rgb(20 33 12 / .5); }
    .co-method.is-picked { border-color: #4a7c2a; box-shadow: 0 0 0 4px rgb(74 124 42 / .12); }
    .co-method:disabled { opacity: .6; cursor: not-allowed; background: #f9fafb; }
    .co-method:disabled .logo { filter: grayscale(1); opacity: .7; }
    .co-lock { margin-left: auto; flex: none; display: inline-flex; align-items: center; gap: .25rem; padding: .2rem .55rem; border-radius: 999px;
        background: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; font-size: .7rem; font-weight: 800; letter-spacing: .02em; }
    .co-lock svg { width: .8rem; height: .8rem; }
    html.dark .co-method:disabled { background: #111827; }
    html.dark .co-lock { background: #1f2937; border-color: #374151; color: #9ca3af; }
    .co-method .logo { flex: none; width: 2.8rem; height: 2.8rem; border-radius: .85rem; display: grid; place-items: center; font-weight: 900; color: #fff; font-size: 1.15rem; }
    .co-method .logo.gcash { background: #1f6f8b; }
    .co-method .logo.bank { background: #2d5016; }
    .co-method .logo.paypal { background: #003087; }
    .co-method b { display: block; color: #14210c; font-weight: 800; }
    .co-method small { display: block; color: #6b7280; font-size: .8rem; line-height: 1.4; margin-top: .1rem; }
    .co-method .tick { margin-left: auto; flex: none; width: 1.5rem; height: 1.5rem; border-radius: 999px; border: 2px solid #cfd8c7; display: grid; place-items: center;
        transition: background .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1); }
    .co-method.is-picked .tick { background: #4a7c2a; border-color: #4a7c2a; }
    .co-method .tick svg { width: .9rem; height: .9rem; color: #fff; opacity: 0; transition: opacity .2s; }
    .co-method.is-picked .tick svg { opacity: 1; }
    .co-lines { margin-top: 1rem; border-radius: 1rem; background: #f7faf3; padding: .8rem 1rem; font-size: .92rem; }
    .co-lines div { display: flex; justify-content: space-between; gap: 1rem; padding: .2rem 0; color: #4b5563; }
    .co-lines .tot { border-top: 1px dashed #cfdcc2; margin-top: .35rem; padding-top: .55rem; color: #14210c; font-weight: 900; font-size: 1.05rem; }
    .co-lines [hidden] { display: none !important; }
    /* Paying */
    .co-amount { text-align: center; margin-top: .8rem; }
    .co-amount .n { font-family: var(--font-heading); font-weight: 900; font-size: clamp(2.2rem, 9vw, 2.8rem); color: #14210c; line-height: 1.05; letter-spacing: -.02em; }
    .co-warn { display: flex; gap: .6rem; align-items: flex-start; margin-top: .9rem; padding: .75rem .9rem; border-radius: .95rem; background: #fff7e6; border: 1px solid #f6d58e; color: #7a4b00; font-size: .87rem; line-height: 1.45; }
    .co-warn svg { flex: none; width: 1.2rem; height: 1.2rem; margin-top: .05rem; }
    .co-acct { margin-top: 1rem; border-radius: 1.1rem; border: 1px solid #e5ebdf; background: #fff; }
    .co-acct-row { display: flex; align-items: center; gap: .75rem; padding: .8rem 1rem; }
    .co-acct-row + .co-acct-row { border-top: 1px solid #eef2ea; }
    .co-acct-row small { display: block; font-size: .72rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #9ca3af; }
    .co-acct-row b { display: block; color: #14210c; font-weight: 800; font-size: 1.02rem; word-break: break-word; }
    .co-copy { margin-left: auto; flex: none; display: inline-flex; align-items: center; gap: .3rem; padding: .4rem .7rem; border-radius: .7rem; font-size: .8rem; font-weight: 800;
        color: #2d5016; background: #eef6e6; transition: background .28s cubic-bezier(.22,1,.36,1); }
    .co-copy:hover { background: #dfeecf; }
    .co-copy.is-done { background: #4a7c2a; color: #fff; }
    .co-copy svg { width: .95rem; height: .95rem; }
    .co-qr { display: flex; flex-direction: column; align-items: center; gap: .6rem; padding: 1rem; }
    .co-qr img { width: min(15rem, 70vw); border-radius: 1rem; box-shadow: 0 14px 30px -22px rgb(0 0 0 / .45); cursor: zoom-in; }
    .co-how { margin-top: 1rem; display: grid; gap: .5rem; counter-reset: h; }
    .co-how li { display: flex; gap: .65rem; align-items: flex-start; font-size: .9rem; color: #374151; line-height: 1.5; }
    .co-how li::before { counter-increment: h; content: counter(h); flex: none; width: 1.45rem; height: 1.45rem; border-radius: 999px; display: grid; place-items: center;
        background: #eef6e6; color: #2d5016; font-size: .78rem; font-weight: 900; margin-top: .05rem; }
    /* PayPal paid on the spot: its buttons, a soft wait while its script loads, a retry if it does not. */
    /* The tray: the checkout's own soft panel, the buttons in our large button's shape on it. */
    .co-pp { position: relative; margin-top: 1rem; padding: .9rem; border-radius: 1.25rem; background: #f7faf3; border: 1px solid #e5ebdf; }
    .co-pp-btn:empty { display: none; }
    .co-pp-btn { animation: coIn .3s cubic-bezier(.22,1,.36,1); }
    .co-pp-or { display: flex; align-items: center; gap: .7rem; margin: .75rem .2rem; font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #8a9a7c; }
    .co-pp-or::before, .co-pp-or::after { content: ''; flex: 1; height: 1px; background: #dfe7d6; }
    .co-pp-or[hidden], .co-pp-cards[hidden] { display: none; }
    .co-pp-cards { display: flex; align-items: center; justify-content: center; gap: .45rem; margin-top: .6rem; font-size: .76rem; font-weight: 600; color: #6b7280; text-align: center; }
    .co-pp-cards svg { width: 1.05rem; height: 1.05rem; flex: none; color: #4a7c2a; }
    .co-pp-wait { display: grid; gap: .75rem; }
    .co-pp-wait[hidden] { display: none; }
    .co-pp-wait i { display: block; height: 52px; border-radius: 16px; background: linear-gradient(100deg, #e9eee3 30%, #f6f9f2 50%, #e9eee3 70%); background-size: 220% 100%; animation: coShim 1.2s linear infinite; }
    .co-pp-wait i.is-gold { background: linear-gradient(100deg, #f9e7a6 30%, #fdf3cf 50%, #f9e7a6 70%); background-size: 220% 100%; }
    .co-pp-wait b { display: flex; align-items: center; gap: .7rem; font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #b4c2a6; }
    .co-pp-wait b::before, .co-pp-wait b::after { content: ''; flex: 1; height: 1px; background: #e5ebdf; }
    @keyframes coShim { from { background-position: 220% 0; } to { background-position: -220% 0; } }
    html.dark .co-pp { background: #172112; border-color: #2c3b24; }
    html.dark .co-pp-or { color: #8fa37c; }
    html.dark .co-pp-or::before, html.dark .co-pp-or::after, html.dark .co-pp-wait b::before, html.dark .co-pp-wait b::after { background: #2c3b24; }
    html.dark .co-pp-cards { color: #a8bd93; }
    html.dark .co-pp-cards svg { color: #86b556; }
    html.dark .co-pp-wait i.is-gold { background: linear-gradient(100deg, #4a3f12 30%, #5c4f1a 50%, #4a3f12 70%); background-size: 220% 100%; }
    .co-pp-fail { display: flex; flex-direction: column; align-items: center; gap: .6rem; padding: 1rem; border-radius: 1rem; text-align: center; font-size: .88rem; color: #7a4b00; background: #fff7e6; border: 1px solid #f6d58e; animation: coIn .26s cubic-bezier(.22,1,.36,1); }
    .co-pp-fail[hidden] { display: none; }
    /* PayPal's frames are light pages: in dark mode a frame of another colour scheme gets a white backdrop, so the
       box says light too and the buttons sit straight on the card. */
    #coPaypal { color-scheme: light; animation: coIn .3s cubic-bezier(.22,1,.36,1); }
    html.dark .co-pp-wait i:not(.is-gold) { background: linear-gradient(100deg, #1f2b19 30%, #2a3922 50%, #1f2b19 70%); background-size: 220% 100%; }
    html.dark .co-pp-fail { background: #241d10; border-color: #5c4a24; color: #f5c77a; }
    html.dark .co-hint { background: #1b2616; color: #cfe3b9; }
    @media (prefers-reduced-motion: reduce) { .co-pp-wait i, .co-pp-fail, #coPaypal, .co-pp-btn { animation: none; } }
    /* The proof */
    .co-seg { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .3rem; padding: .3rem; border-radius: 1rem; background: #f1f5ec; margin-top: 1rem; }
    .co-seg button { padding: .6rem .3rem; border-radius: .75rem; font-size: .84rem; font-weight: 800; color: #4b5563; transition: background .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .co-seg button.is-on { background: #fff; color: #14210c; box-shadow: 0 6px 16px -10px rgb(20 33 12 / .5); }
    .co-drop { margin-top: .9rem; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .45rem; min-height: 11rem; padding: 1.2rem;
        border: 2px dashed #cfdcc2; border-radius: 1.2rem; background: #fbfdf8; text-align: center; cursor: pointer; transition: border-color .28s cubic-bezier(.22,1,.36,1), background .28s cubic-bezier(.22,1,.36,1); }
    .co-drop:hover, .co-drop.is-over { border-color: #4a7c2a; background: #f3f9ec; }
    .co-drop svg { width: 2.2rem; height: 2.2rem; color: #4a7c2a; }
    .co-drop b { color: #14210c; }
    .co-drop small { color: #6b7280; }
    .co-prev { display: none; margin-top: .9rem; position: relative; border-radius: 1.1rem; overflow: hidden; border: 1px solid #e5ebdf; background: #fff; }
    .co-prev.is-on { display: block; animation: coIn .32s cubic-bezier(.22,1,.36,1); }
    .co-prev img { display: block; width: 100%; max-height: 22rem; object-fit: contain; background: #f4f6f2; }
    .co-prev .pdf { display: flex; align-items: center; gap: .7rem; padding: 1rem; }
    .co-prev .pdf span { width: 2.6rem; height: 2.6rem; border-radius: .8rem; display: grid; place-items: center; background: #fee2e2; color: #b91c1c; font-weight: 900; font-size: .75rem; }
    .co-prev .x { position: absolute; top: .5rem; right: .5rem; width: 2rem; height: 2rem; border-radius: 999px; background: rgb(0 0 0 / .55); color: #fff; display: grid; place-items: center; }
    .co-field { margin-top: .9rem; }
    .co-field label { display: block; font-size: .82rem; font-weight: 800; color: #374151; margin-bottom: .35rem; }
    .co-hint { margin-top: .9rem; display: flex; gap: .55rem; align-items: flex-start; padding: .7rem .85rem; border-radius: .95rem; background: #eef6e6; color: #2d5016; font-size: .86rem; line-height: 1.45; }
    .co-hint svg { flex: none; width: 1.15rem; height: 1.15rem; margin-top: .05rem; }
    .co-actions { display: grid; gap: .55rem; margin-top: 1.25rem; }
    /* The outcome */
    .co-out { text-align: center; padding: 1.5rem 1.1rem 1.25rem; }
    .co-badge { width: 5rem; height: 5rem; margin: 0 auto; border-radius: 999px; display: grid; place-items: center; }
    .co-badge svg { width: 2.6rem; height: 2.6rem; }
    .co-badge.ok { background: #e6f4da; color: #2f7a1d; animation: coPop .5s cubic-bezier(.22,1.6,.36,1); }
    .co-badge.wait { background: #fff4d6; color: #b7791f; }
    .co-badge.no { background: #fde8e8; color: #c0392b; }
    .co-badge.wait svg { animation: coTurn 2.4s ease-in-out infinite; }
    @keyframes coPop { from { transform: scale(.4); opacity: 0; } to { transform: none; opacity: 1; } }
    @keyframes coTurn { 0%, 40% { transform: rotate(0); } 55%, 100% { transform: rotate(180deg); } }
    .co-out h2 { font-family: var(--font-heading); font-weight: 800; font-size: 1.35rem; color: #14210c; margin-top: 1rem; line-height: 1.25; }
    .co-out p { color: #4b5563; margin-top: .45rem; line-height: 1.55; }
    .co-facts { margin: 1.1rem auto 0; max-width: 22rem; text-align: left; border-radius: 1rem; background: #f7faf3; padding: .75rem 1rem; font-size: .9rem; }
    .co-facts div { display: flex; justify-content: space-between; gap: 1rem; padding: .22rem 0; color: #4b5563; }
    .co-facts b { color: #14210c; text-align: right; }
    .co-lightbox { position: fixed; inset: 0; z-index: 90; display: grid; place-items: center; background: rgb(0 0 0 / .8); padding: 1.2rem; opacity: 0; pointer-events: none; transition: opacity .28s cubic-bezier(.22,1,.36,1); }
    .co-lightbox.is-on { opacity: 1; pointer-events: auto; }
    .co-lightbox img { max-width: 100%; max-height: 88vh; border-radius: 1rem; background: #fff; }
    html.dark .co-method, html.dark .co-acct, html.dark .co-prev { background: var(--tl-surface, #1f2937); border-color: #374151; }
    html.dark .co-lines, html.dark .co-facts, html.dark .co-drop { background: #1b2616; border-color: #3b4a33; }
    html.dark .co-h, html.dark .co-sum b, html.dark .co-method b, html.dark .co-acct-row b, html.dark .co-amount .n, html.dark .co-out h2, html.dark .co-lines .tot, html.dark .co-facts b, html.dark .co-drop b, html.dark .co-sum .amt { color: #f3f4f6; }
    html.dark .co-seg { background: #1b2616; }
    html.dark .co-sub, html.dark .co-out p, html.dark .co-how li, html.dark .co-lines div, html.dark .co-facts div, html.dark .co-method small, html.dark .co-sum small { color: #cbd5c0; }
    html.dark .co-acct-row + .co-acct-row { border-color: #374151; }
    html.dark .co-seg button.is-on { background: #2c3b24; color: #f3f4f6; }
    @media (prefers-reduced-motion: reduce) {
        .co-step.is-on, .co-prev.is-on, .co-badge.ok, .co-badge.wait svg { animation: none; }
        .co-method, .co-dots i, .co-copy, .co-seg button, .co-drop, .co-lightbox { transition: none; }
    }
</style>
@endpush

@section('content')
<div class="co" id="co">
    {{-- A signup not finished yet (2026-12-15, the owner: "user pays first before registration"): this is its third
         step, the code to the email is the last. --}}
    @if (! empty($signup))
        @include('auth.partials.signup-steps', ['at' => 3, 'reading' => null])
    @endif
    <div class="co-dots" aria-hidden="true"><i></i><i></i><i></i><i></i></div>

    {{-- What is being bought, always in view. --}}
    @php
        $showName = $order?->shownName() ?? $item['name'];
        $showPrice = $order ? (float) $order->price : (float) $item['price'];
    @endphp
    <div class="card co-sum" id="coSum">
        <span class="ic" aria-hidden="true">{{ $isPlan ? '🌾' : ($isAddon ? '🔓' : '🪙') }}</span>
        <div class="min-w-0">
            <b>{{ $showName }}</b>
            <small>
                @if ($isPlan && $item)
                    @php $coGrace = $user->activeSubscription(); $coGrace = $coGrace && str_starts_with((string) $coGrace->planKey, 'grace-') ? $coGrace : null; @endphp
                    @if ($coGrace && $rankNew === $rankNow)
                        Starts when your free week ends on {{ $coGrace->expiresAt?->format('M j') }}.
                    @elseif ($rankNew > $rankNow && $rankNow > 0)
                        An upgrade from your {{ \App\Support\Plans::name($current) }} plan. Starts once approved.
                    @elseif ($rankNew === $rankNow)
                        Adds 30 days after your current plan ends.
                    @elseif ($rankNew < $rankNow)
                        Starts when your current {{ \App\Support\Plans::name($current) }} plan ends.
                    @else
                        Starts once approved.
                    @endif
                    @if (($item['credits'] ?? 0) > 0) Comes with {{ number_format($item['credits']) }} AI credits. @else AI credits are sold separately. @endif
                @elseif ($isAddon)
                    The Weed Control Helper, Pest Finder, Disease Finder, Nutrient Deficiency Finder and Variety Finder for 30 days. That is {{ \App\Support\FieldPack::perDay() }}.
                @elseif ($item)
                    AI credits never expire.
                @endif
            </small>
        </div>
        {{-- The plans' regular price (2026-12-15): the offer price shows beside the price it came down from. --}}
        @php $showWas = $isPlan && $item ? (float) \App\Support\Plans::was($item['tier']) : 0; @endphp
        <span class="amt">@if ($showWas > $showPrice)<s style="display:block;font-size:.75rem;font-weight:700;color:#9ca3af">{{ $money($showWas) }}</s>@endif{{ $money($showPrice) }}</span>
    </div>

    {{-- ============ 1. HOW WILL YOU PAY ============ --}}
    <section class="co-step" data-step="1">
        <div class="card p-5 mt-4">
            <h2 class="co-h">How will you pay?</h2>
            <p class="co-sub">{{ $paypalOnline
                ? ($isPh ? 'Pay from any bank or wallet app, or with PayPal or a debit or credit card.' : 'Pay with PayPal or a debit or credit card.')
                : ($isPh ? 'No card payments yet. Pay from any bank or wallet app, then send us the receipt.' : 'Pay by PayPal, then send us the receipt.') }}</p>
            <div class="co-methods" role="radiogroup" aria-label="How you will pay">
                @foreach ($methods as $key => $m)
                    <button type="button" class="co-method" role="radio" aria-checked="false" data-method="{{ $key }}" @disabled(! $m['ready'])>
                        {{-- The 'gcash' key is the QR: a QR Ph code any bank or wallet app pays. A buyer never reads which wallet it is (the owner, 2026-10-17). --}}
                        <span class="logo {{ $key }}" aria-hidden="true">@if ($key === 'gcash')<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path stroke-linecap="round" d="M14 14h3v3M21 14v.01M14 21h.01M17.5 21H21v-3.5"/></svg>@elseif ($key === 'paypal' && ! empty($m['online']))<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path stroke-linecap="round" d="M2.5 10h19M6.5 15h4"/></svg>@else{{ ['bank' => '🏦', 'paypal' => 'P'][$key] ?? '₱' }}@endif</span>
                        <span class="min-w-0">
                            <b>{{ $m['label'] }}</b>
                            <small>
                                @if (! $m['ready'])
                                    Locked for now. Please use {{ $isPh ? 'the QR code, any bank or wallet app scans it' : 'another way' }}.
                                @elseif (! empty($m['online']))
                                    {{-- PayPal paid on the spot (2026-12-02): no receipt, nobody checking by hand. --}}
                                    Your PayPal account, or a debit or credit card. {{ $isPlan ? 'Your plan starts' : ($isAddon ? 'They open' : 'Your credits land') }} the moment it goes through.
                                    @if (($fees[$key] ?? 0) > 0) Plus a {{ $money($fees[$key]) }} processing fee. @endif
                                @elseif ($key === 'gcash')
                                    Scan it with any bank or wallet app.
                                    @if ($aiPlan) Anee checks it in about a minute, so your plan starts right away. @else A person checks it, usually within {{ $pay['reviewHours'] }} hours. @endif
                                    Plus a {{ $money($gcashFee) }} processing fee.
                                @else
                                    A person checks it, usually within {{ $pay['reviewHours'] }} hours.
                                @endif
                            </small>
                        </span>
                        @if ($m['ready'])
                            <span class="tick" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                        @else
                            {{-- Not set up yet (2026-12-15, the owner: "if it is not yet setup (bank and paypal) then just lock it"). --}}
                            <span class="co-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg>Soon</span>
                        @endif
                    </button>
                @endforeach
            </div>
            <div class="co-lines">
                <div><span>{{ $isPlan ? 'Plan' : ($isAddon ? 'Field helpers, 30 days' : 'Credits') }}</span><span>{{ $money($showPrice) }}</span></div>
                <div id="coFeeLine" hidden><span>Processing fee</span><span id="coFeeAmt">{{ $money($gcashFee) }}</span></div>
                <div class="tot"><span>You pay</span><span id="coTotal">{{ $money($showPrice) }}</span></div>
            </div>
            <div class="co-actions">
                <button type="button" class="btn btn-primary btn-lg" id="coStart" disabled>Continue</button>
            </div>
            @include('partials.pay-trust')
        </div>
    </section>

    {{-- ============ 2. PAY ============ --}}
    <section class="co-step" data-step="2">
        <div class="card p-5 mt-4">
            <h2 class="co-h" id="coPayTitle">Send your payment</h2>
            <div class="co-amount">
                <p class="n" id="coPayAmount"></p>
                <button type="button" class="co-copy mt-2" data-copy-from="coPayAmountRaw" data-manual><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>Copy amount</button>
                <span id="coPayAmountRaw" hidden></span>
            </div>
            <div class="co-warn" role="note" data-manual>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                <span><b>Send exactly this amount.</b> A wrong amount delays your {{ $isPlan ? 'plan' : ($isAddon ? 'field helpers' : 'credits') }}. Check the amount and the name twice before you send.</span>
            </div>

            {{-- The QR. It is a QR Ph code, so any bank or wallet app that
                 scans QR Ph pays it (InstaPay). The account behind it is a
                 GCash wallet, which only staff screens say. --}}
            <div data-pay="gcash" hidden>
                <div class="co-acct">
                    <div class="co-qr">
                        <small class="text-xs font-extrabold uppercase tracking-wider text-gray-400">Scan this QR code</small>
                        <img src="{{ $qrUrl }}" alt="QR code for paying anee.io" id="coQr" width="482" height="641" loading="lazy">
                        <a href="{{ $qrUrl }}" download="anee-io-qr.png" class="co-copy"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>Save QR</a>
                    </div>
                    <div class="co-acct-row"><div class="min-w-0"><small>Account name</small><b>{{ $pay['gcashName'] }}</b></div></div>
                    <div class="co-acct-row"><div class="min-w-0"><small>Mobile number</small><b>{{ \App\Support\ManualPay::spacedNumber() }}</b></div>
                        <button type="button" class="co-copy" data-copy="{{ preg_replace('/\D/', '', $pay['gcashNumber']) }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>Copy</button></div>
                </div>
                <ol class="co-how">
                    <li><span>Open your bank or wallet app and scan the QR code. Most apps call it <b>Scan QR</b> or <b>QR Ph</b>. You can also upload the saved QR from your photos.</span></li>
                    <li><span>Send exactly <b data-total-text></b>. Before you pay, check that your app shows this name: <b>{{ $pay['gcashName'] }}</b></span></li>
                    <li><span>Screenshot the receipt screen. That is what we check.</span></li>
                </ol>
                <p class="co-sub mt-3">If your bank or wallet adds its own transfer fee, that is fine. What must arrive is exactly <b data-total-text></b>.</p>
            </div>

            {{-- Bank --}}
            <div data-pay="bank" hidden>
                <div class="co-acct">
                    <div class="co-acct-row"><div class="min-w-0"><small>Bank</small><b>{{ $pay['bankName'] }}</b></div></div>
                    <div class="co-acct-row"><div class="min-w-0"><small>Account name</small><b>{{ $pay['bankAccountName'] }}</b></div></div>
                    <div class="co-acct-row"><div class="min-w-0"><small>Account number</small><b>{{ $pay['bankAccountNumber'] }}</b></div>
                        <button type="button" class="co-copy" data-copy="{{ preg_replace('/\s+/', '', $pay['bankAccountNumber']) }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>Copy</button></div>
                    @if (trim($pay['bankBranch']) !== '')<div class="co-acct-row"><div class="min-w-0"><small>Branch</small><b>{{ $pay['bankBranch'] }}</b></div></div>@endif
                </div>
                @if (trim($pay['bankNote']) !== '')<p class="co-sub mt-3">{{ $pay['bankNote'] }}</p>@endif
                <ol class="co-how">
                    <li><span>Transfer exactly <b data-total-text></b> to the account above, from your bank app or at the branch.</span></li>
                    <li><span>Keep the receipt or the confirmation screen. That is what we check.</span></li>
                </ol>
            </div>

            {{-- PayPal paid on the spot (2026-12-02): PayPal's own buttons, a PayPal account or a card in PayPal's
                 window. The money is checked by PaypalCheckout when PayPal hands it over; nothing is typed here. --}}
            @if ($paypalOnline)
            <div data-pay="paypal" hidden>
                <p class="co-sub text-center mt-1">Pay with your PayPal account, or with a debit or credit card.</p>
                {{-- PayPal's two buttons drawn apart in our shape (2026-12-02, the owner: "make sure ... the button ...
                     still looks great and follows the theme feel"): our large button's height and corners, the
                     PayPal one gold like our yellow calls to action, the card one quiet like our white buttons (dark
                     at night), with our own "or" between them, on a soft tray. --}}
                <div class="co-pp" id="coPaypal">
                    <div class="co-pp-wait" id="coPpWait" aria-hidden="true"><i class="is-gold"></i><b><span>or</span></b><i></i></div>
                    <div class="co-pp-btn" id="coPpPaypal"></div>
                    <div class="co-pp-or" id="coPpOr" hidden><span>or pay by card</span></div>
                    <div class="co-pp-btn" id="coPpCard"></div>
                    <p class="co-pp-cards" id="coPpCards" hidden>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path stroke-linecap="round" d="M2.5 10h19M6.5 15h4"/></svg>
                        No PayPal account needed for a card
                    </p>
                    <div class="co-pp-fail" id="coPpFail" hidden>
                        <span>PayPal did not load. Check your connection, then try again.</span>
                        <button type="button" class="co-copy" id="coPpRetry">Try again</button>
                    </div>
                </div>
                <div class="co-hint">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg>
                    <span>You pay in PayPal's own window. Your card number goes to PayPal and never to anee.io. {{ $isPlan ? 'Your plan starts' : ($isAddon ? 'They open' : 'Your credits land') }} as soon as PayPal confirms the payment.</span>
                </div>
            </div>
            @else
            <div data-pay="paypal" hidden>
                <div class="co-acct">
                    @if (filled($paypal['email'] ?? null))<div class="co-acct-row"><div class="min-w-0"><small>PayPal</small><b>{{ $paypal['email'] }}</b></div>
                        <button type="button" class="co-copy" data-copy="{{ $paypal['email'] }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>Copy</button></div>@endif
                    @if (filled($paypal['link'] ?? null))<div class="co-acct-row"><div class="min-w-0"><small>Pay link</small><b><a href="{{ $paypal['link'] }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ $paypal['link'] }}</a></b></div></div>@endif
                </div>
                <ol class="co-how">
                    <li><span>Send exactly <b data-total-text></b> by PayPal ("Friends and family" if you can).</span></li>
                    <li><span>Keep the receipt or the confirmation email. That is what we check.</span></li>
                </ol>
            </div>
            @endif

            <p class="co-sub mt-4" data-manual>Your order number is <b id="coPayNumber"></b>. You can type it as the message.</p>
            <div class="co-actions">
                <button type="button" class="btn btn-primary btn-lg" data-go="3" data-manual>I have sent it</button>
                <button type="button" class="btn btn-white" id="coChange">Change how I pay</button>
            </div>
        </div>
    </section>

    {{-- ============ 3. THE PROOF ============ --}}
    <section class="co-step" data-step="3">
        <form class="card p-5 mt-4" id="coProof" novalidate>
            <h2 class="co-h">Send us your receipt</h2>
            <p class="co-sub" id="coProofSub">Send one of these. A person checks it, usually within {{ $pay['reviewHours'] }} hours.</p>
            <div class="co-seg" role="tablist">
                <button type="button" class="is-on" data-proof="image" role="tab" aria-selected="true">Screenshot</button>
                <button type="button" data-proof="pdf" role="tab" aria-selected="false">PDF receipt</button>
                <button type="button" data-proof="ref" role="tab" aria-selected="false">Reference no.</button>
            </div>

            <div data-proof-pane="file">
                <label class="co-drop" id="coDrop">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M14 8h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <b id="coDropSay">Tap to choose the screenshot</b>
                    <small id="coDropSmall">JPG, PNG or WebP, up to 8 MB</small>
                    <input type="file" id="coFile" class="sr-only" accept="image/jpeg,image/png,image/webp,image/heic">
                </label>
                <div class="co-prev" id="coPrev">
                    <img id="coPrevImg" alt="Your receipt" hidden>
                    <div class="pdf" id="coPrevPdf" hidden><span>PDF</span><b id="coPrevName"></b></div>
                    <button type="button" class="x" id="coPrevX" aria-label="Remove file"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
                </div>
            </div>
            <div class="co-field" data-proof-pane="ref">
                <label for="coRef" id="coRefLabel">Reference number <span class="font-medium text-gray-400">(optional)</span></label>
                <input type="text" id="coRef" class="form-input" autocomplete="off" autocapitalize="characters" maxlength="40" placeholder="{{ $isPh ? 'As printed on your receipt' : 'The transaction ID' }}">
            </div>
            <div class="co-hint" id="coRefOnlyHint" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>With just the number, a person checks it by hand, usually within {{ $pay['reviewHours'] }} hours. A screenshot is faster.</span>
            </div>
            <div class="co-field">
                <label for="coNote">A note for us <span class="font-medium text-gray-400">(optional)</span></label>
                <input type="text" id="coNote" class="form-input" maxlength="500" placeholder="e.g. paid from my wife's account">
            </div>
            <div class="co-actions">
                <button type="submit" class="btn btn-primary btn-lg" id="coSend">Send receipt</button>
                <button type="button" class="btn btn-white" data-go="2" data-back>Back</button>
            </div>
        </form>
    </section>

    {{-- ============ 4. THE OUTCOME ============ --}}
    <section class="co-step" data-step="4">
        <div class="card co-out mt-4" id="coOut"></div>
    </section>

    <div class="co-lightbox" id="coLightbox" role="dialog" aria-label="QR code"><img src="{{ $qrUrl }}" alt=""></div>
</div>
@endsection

@push('sheets')
    @include('sm.partials.anee-wait')
@endpush

@push('scripts')
<script>
(() => {
    const ITEM = @json($item['key'] ?? null);
    const IS_PLAN = @json($isPlan);
    const IS_ADDON = @json($isAddon);
    const AI_PLAN = @json($aiPlan);
    const PRICE = {{ $showPrice }};
    const FEE = @json($fees);
    const PAYPAL_SDK = @json($paypalSdk);
    const REVIEW_HOURS = {{ (int) $pay['reviewHours'] }};
    const START_URL = @json(route('checkout.start'));
    const LINKS = {
        farm: @json(route('app.dashboard')),
        plans: @json(route('plans.choose')),
        credits: @json(route('ai.credits')),
        helpers: @json(route('fh.page', 'pests')),
        again: @json($item ? route('checkout', ['item' => $item['key']]) : route('account.subscription')),
        next: @json(route('verify.notice')),
    };
    // A signup not finished yet: once the receipt is in, the last step is the code to the email.
    const SIGNUP = @json(! empty($signup));
    const toCode = () => SIGNUP && order && order.kind === 'plan' && ['review', 'approved'].includes(order.status);
    const money = (n) => new Intl.NumberFormat('en-PH', { style: 'currency', currency: @json($order->currency ?? ($item['currency'] ?? 'PHP')), minimumFractionDigits: 2 }).format(n);
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];

    let order = @json($orderJson);
    let method = order?.method || null;
    let proofKind = 'image';
    let step = 1;
    let poll = null;

    // ---- steps
    function show(n, back = false) {
        step = n;
        $$('.co-step').forEach((s) => { const on = +s.dataset.step === n; s.classList.toggle('is-on', on); s.classList.toggle('is-back', on && back); });
        $$('.co-dots i').forEach((d, i) => { d.classList.toggle('is-on', i === n - 1); d.classList.toggle('is-done', i < n - 1); });
        // Straight to the top, not a smooth scroll: the new step starts
        // invisible, so the jump is never seen and its fade is the only move.
        if (window.scrollY > 0) window.scrollTo({ top: 0, behavior: 'auto' });
    }
    $$('[data-go]').forEach((b) => b.addEventListener('click', () => show(+b.dataset.go, b.hasAttribute('data-back'))));

    // ---- 1. how to pay
    function pick(m) {
        method = m;
        $$('.co-method').forEach((b) => { const on = b.dataset.method === m; b.classList.toggle('is-picked', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
        const fee = +FEE[m] || 0;
        $('#coFeeLine').hidden = !fee;
        $('#coFeeAmt').textContent = money(fee);
        $('#coTotal').textContent = money(PRICE + fee);
        $('#coStart').disabled = false;
    }
    $$('.co-method').forEach((b) => b.addEventListener('click', () => !b.disabled && pick(b.dataset.method)));
    const firstReady = $('.co-method:not(:disabled)');
    if (firstReady && !method) pick(firstReady.dataset.method);

    $('#coStart').addEventListener('click', async () => {
        const btn = $('#coStart');
        btn.disabled = true;
        btn.textContent = 'One moment…';
        try {
            const res = await window.api(START_URL, { method: 'POST', body: { item: ITEM, method } });
            order = res.data;
            paintPay();
            history.replaceState(null, '', order.urls.self);
            show(2);
        } catch (e) {
            window.toast?.(e.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Continue';
        }
    });

    // ---- 2. pay
    function paintPay() {
        $$('[data-pay]').forEach((p) => { p.hidden = p.dataset.pay !== order.method; });
        $('#coPayAmount').textContent = order.totalText;
        $('#coPayAmountRaw').textContent = order.total.toFixed(2);
        $$('[data-total-text]').forEach((e) => { e.textContent = order.totalText; });
        $('#coPayNumber').textContent = order.number;
        // Paid on the spot through PayPal: its buttons instead of an account to send to and a receipt to send back.
        const online = !!order.online;
        $$('[data-manual]').forEach((e) => { e.hidden = online; });
        $('#coPayTitle').textContent = online ? 'Pay with PayPal or a card' : 'Send ' + order.totalText + ' by ' + order.methodLabel;
        if (online) mountPaypal();
        // The proof step speaks the method's language. The QR's receipt may
        // come from any bank or wallet app, so its reference has no one shape.
        const qr = order.method === 'gcash';
        $('#coRef').placeholder = qr ? 'As printed on your receipt' : (order.method === 'paypal' ? 'The PayPal transaction ID' : 'The bank reference number');
        $('#coProofSub').textContent = 'Send one of these. ' + (AI_PLAN && qr
            ? 'A screenshot of the receipt is fastest: Anee checks it in about a minute.'
            : 'A person checks it, usually within ' + REVIEW_HOURS + ' hours.');
    }
    // ---- 2b. PayPal paid on the spot
    // PayPal's script is fetched only when this step shows, once. Its buttons open PayPal's order for ours, and on
    // approval our server takes the money and approves; the page only reports what the server says.
    let ppScript = null;
    function loadPaypal() {
        if (window.paypal?.Buttons) return Promise.resolve(window.paypal);
        if (ppScript) return ppScript;
        ppScript = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = PAYPAL_SDK;
            s.async = true;
            s.onload = () => (window.paypal?.Buttons ? resolve(window.paypal) : reject(new Error('PayPal did not load')));
            s.onerror = () => { ppScript = null; s.remove(); reject(new Error('PayPal did not load')); };
            document.head.appendChild(s);
        });
        return ppScript;
    }
    let ppDrawn = false;
    async function mountPaypal() {
        const box = $('#coPaypal');
        if (!box || !PAYPAL_SDK || ppDrawn) return;
        $('#coPpFail').hidden = true;
        $('#coPpWait').hidden = false;
        try {
            const paypal = await loadPaypal();
            ['#coPpPaypal', '#coPpCard'].forEach((s) => { $(s).innerHTML = ''; });
            // The same handlers for both buttons; only their look differs.
            const handlers = {
                createOrder: async () => {
                    try {
                        const res = await window.api(order.urls.paypalOpen, { method: 'POST' });
                        return res.data.paypalId;
                    } catch (e) {
                        window.toast?.(e.message, 'error');
                        throw e;
                    }
                },
                onApprove: async (data, actions) => {
                    window.aneeWait?.show({ title: 'Confirming your payment', lines: ['PayPal is sending the payment…', 'Matching the amount…', IS_PLAN ? 'Turning on your plan…' : 'Adding it to your account…'],
                        sub: 'This takes a few seconds.', stay: 'Please keep this page open. If you leave, your payment is safe and we finish it for you.' });
                    try {
                        const res = await window.api(order.urls.paypalCapture, { method: 'POST', body: { paypalId: data.orderID, funding: data.paymentSource || '' } });
                        if (res.restart) {
                            window.aneeWait?.fail?.();
                            window.toast?.('That card was declined. Try another card or your PayPal account.', 'error');
                            return actions.restart();
                        }
                        order = res.data;
                        if (window.aneeWait) {
                            await window.aneeWait.done(order.status === 'approved'
                                ? { title: 'Payment confirmed', line: IS_PLAN ? 'Your plan is ready.' : 'It is in your account.' }
                                : { title: 'Payment received', line: 'A person will check it.' });
                        }
                        if (toCode()) { location.href = LINKS.next; return; }
                        paintOutcome();
                        show(4);
                    } catch (e) {
                        window.aneeWait?.fail?.();
                        window.toast?.(e.message, 'error');
                    }
                },
                onCancel: () => window.toast?.('You closed PayPal. Nothing was taken. You can try again.', 'info'),
                onError: () => window.toast?.('PayPal ran into a problem. Nothing was taken. Please try again.', 'error'),
            };
            // Our large button's shape: 52px tall, 16px corners, the full width of the tray. PayPal's in its gold (our
            // calls to action are yellow); the card one white like our quiet buttons, black at night.
            const shape = { height: 52, borderRadius: 16, disableMaxWidth: true };
            const night = document.documentElement.classList.contains('dark');
            const payBtn = paypal.Buttons({ ...handlers, fundingSource: paypal.FUNDING.PAYPAL, style: { ...shape, color: 'gold', label: 'pay' } });
            const cardBtn = paypal.Buttons({ ...handlers, fundingSource: paypal.FUNDING.CARD, style: { ...shape, color: night ? 'black' : 'white' } });
            const drawn = [];
            if (payBtn.isEligible()) drawn.push(payBtn.render('#coPpPaypal'));
            // The card button only where PayPal offers it to this buyer; the "or" and the card line go with it.
            const card = cardBtn.isEligible();
            if (card) drawn.push(cardBtn.render('#coPpCard'));
            if (!drawn.length) throw new Error('PayPal offers no way to pay here');
            await Promise.all(drawn);
            $('#coPpOr').hidden = !(card && payBtn.isEligible());
            $('#coPpCards').hidden = !card;
            ppDrawn = true;
            $('#coPpWait').hidden = true;
        } catch (e) {
            $('#coPpWait').hidden = true;
            $('#coPpFail').hidden = false;
        }
    }
    $('#coPpRetry')?.addEventListener('click', mountPaypal);

    $('#coChange').addEventListener('click', async () => {
        if (order?.status === 'awaiting') {
            try { await window.api(order.urls.cancel, { method: 'POST' }); } catch (e) { /* the next start lets it go anyway */ }
            order = null;
            history.replaceState(null, '', LINKS.again);
        }
        show(1, true);
    });
    document.addEventListener('click', async (e) => {
        const c = e.target.closest('[data-copy], [data-copy-from]');
        if (!c) return;
        const text = c.dataset.copy ?? $('#' + c.dataset.copyFrom)?.textContent ?? '';
        try {
            await navigator.clipboard.writeText(text);
            const was = c.innerHTML;
            c.classList.add('is-done');
            c.lastChild.textContent = 'Copied';
            setTimeout(() => { c.classList.remove('is-done'); c.innerHTML = was; }, 1600);
        } catch (err) { window.toast?.('Copy did not work here. Please type it.', 'info'); }
    });
    $('#coQr')?.addEventListener('click', () => $('#coLightbox').classList.add('is-on'));
    $('#coLightbox').addEventListener('click', () => $('#coLightbox').classList.remove('is-on'));

    // ---- 3. the proof
    const file = $('#coFile');
    function setProof(kind) {
        proofKind = kind;
        $$('.co-seg button').forEach((b) => { const on = b.dataset.proof === kind; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
        $('[data-proof-pane="file"]').hidden = kind === 'ref';
        $('#coRefOnlyHint').hidden = kind !== 'ref';
        $('#coRefLabel').innerHTML = kind === 'ref' ? 'Reference number' : 'Reference number <span class="font-medium text-gray-400">(optional)</span>';
        file.accept = kind === 'pdf' ? 'application/pdf' : 'image/jpeg,image/png,image/webp,image/heic';
        $('#coDropSay').textContent = kind === 'pdf' ? 'Tap to choose the PDF receipt' : 'Tap to choose the screenshot';
        $('#coDropSmall').textContent = kind === 'pdf' ? 'PDF, up to 5 MB' : 'JPG, PNG or WebP, up to 8 MB';
        const f = file.files[0];
        if (f && ((kind === 'pdf') !== (f.type === 'application/pdf'))) clearFile();
        if (kind === 'ref') setTimeout(() => $('#coRef').focus(), 50);
    }
    $$('.co-seg button').forEach((b) => b.addEventListener('click', () => setProof(b.dataset.proof)));
    function clearFile() {
        file.value = '';
        $('#coPrev').classList.remove('is-on');
        $('#coDrop').hidden = false;
    }
    function paintFile() {
        const f = file.files[0];
        if (!f) return clearFile();
        const isPdf = f.type === 'application/pdf';
        const limit = isPdf ? 5 : 8;
        if (f.size > limit * 1048576) { window.toast?.('That file is over ' + limit + ' MB.', 'error'); return clearFile(); }
        $('#coPrevImg').hidden = isPdf;
        $('#coPrevPdf').hidden = !isPdf;
        if (isPdf) $('#coPrevName').textContent = f.name;
        else $('#coPrevImg').src = URL.createObjectURL(f);
        $('#coDrop').hidden = true;
        $('#coPrev').classList.add('is-on');
    }
    file.addEventListener('change', paintFile);
    $('#coPrevX').addEventListener('click', clearFile);
    const drop = $('#coDrop');
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('is-over'); }));
    drop.addEventListener('drop', (e) => { if (e.dataTransfer.files[0]) { file.files = e.dataTransfer.files; paintFile(); } });
    // A reference is letters and digits; anything else typed is dropped.
    // Its length is the paying app's own, so it is not grouped or cut.
    $('#coRef').addEventListener('input', (e) => {
        const v = e.target.value.replace(/[^A-Za-z0-9 ]/g, '');
        if (v !== e.target.value) e.target.value = v;
    });

    $('#coProof').addEventListener('submit', async (e) => {
        e.preventDefault();
        const f = proofKind === 'ref' ? null : file.files[0];
        const ref = $('#coRef').value.trim();
        if (!f && !ref) {
            window.toast?.(proofKind === 'ref' ? 'Type the reference number.' : 'Choose the receipt first, or type the reference number.', 'error');
            return;
        }
        if (proofKind === 'ref' && ref.replace(/[^A-Za-z0-9]/g, '').length < 6) {
            window.toast?.('Type the whole reference number, as printed on your receipt.', 'error');
            return;
        }
        const fd = new FormData();
        if (f) fd.append('file', f);
        if (ref) fd.append('refNumber', ref);
        if ($('#coNote').value.trim()) fd.append('note', $('#coNote').value.trim());

        const willCheck = AI_PLAN && order.method === 'gcash' && !!f;
        const btn = $('#coSend');
        btn.disabled = true;
        btn.textContent = 'Sending…';
        if (willCheck && window.aneeWait) {
            window.aneeWait.show({ title: 'Anee is checking your receipt', lines: ['Reading the receipt…', 'Matching the amount…', 'Checking the reference number…', 'Almost there…'], sub: 'This takes about a minute.',
                stay: 'Please keep this page open. If you leave, your payment is safe and a person will check it.' });
        }
        try {
            const res = await window.api(order.urls.proof, { method: 'POST', body: fd });
            order = res.data;
            if (willCheck && window.aneeWait) {
                await window.aneeWait.done(order.status === 'approved'
                    ? { title: 'Payment confirmed', line: SIGNUP ? 'Last step: verify your account.' : 'Your plan is ready.' }
                    : { title: 'Received', line: SIGNUP ? 'Last step: verify your account.' : 'A person will check it.' });
            }
            if (toCode()) { location.href = LINKS.next; return; }
            paintOutcome();
            show(4);
        } catch (err) {
            window.aneeWait?.fail?.();
            window.toast?.(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Send receipt';
        }
    });

    // ---- 4. the outcome
    const ICON = {
        ok: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>',
        wait: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 2h12M6 22h12M7 2v4.5a5 5 0 002 4L12 12l3-1.5a5 5 0 002-4V2M7 22v-4.5a5 5 0 012-4L12 12l3 1.5a5 5 0 012 4V22"/></svg>',
        no: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>',
    };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    function facts(rows) {
        return '<div class="co-facts">' + rows.filter((r) => r[1]).map((r) => `<div><span>${esc(r[0])}</span><b>${esc(r[1])}</b></div>`).join('') + '</div>';
    }
    const NEXT_BTN = `<div class="co-actions"><a class="btn btn-accent btn-lg" href="${LINKS.next}">Last step: verify your account</a></div>`;
    function paintOutcome() {
        const o = order;
        const box = $('#coOut');
        const base = [['Order', o.number], ['For', o.itemName], ['Paid', o.totalText + ' by ' + (o.online && o.paidWith === 'card' ? 'card, through PayPal' : o.methodLabel)]];
        let html;
        if (o.status === 'approved') {
            const plan = o.kind === 'plan', addon = o.kind === 'addon';
            html = addon ? `<div class="co-badge ok">${ICON.ok}</div>
                <h2>Your field helpers are open</h2>
                <p>The Weed Control Helper, Pest Finder, Disease Finder, Nutrient Deficiency Finder and Variety Finder are yours until ${esc(o.expiresAt || '')}.${o.decidedByAi ? ' Anee checked your receipt.' : ''}</p>
                ${facts(base.concat([['Open until', o.expiresAt]]))}
                <div class="co-actions"><a class="btn btn-primary btn-lg" href="${LINKS.helpers}">Open the Pest Finder</a><a class="btn btn-white btn-lg" href="${LINKS.farm}">Back to my farm</a></div>`
                : `<div class="co-badge ok">${ICON.ok}</div>
                <h2>${plan ? (o.queued ? 'Approved. Your plan is next in line' : esc(o.itemName) + ' is active') : esc(o.credits.toLocaleString()) + ' credits added'}</h2>
                <p>${plan ? (o.queued ? 'It starts ' + esc(o.startsAt) + ', right after your current plan ends.' : 'Your plan is open now until ' + esc(o.expiresAt) + '.') : 'They are in your account now and never expire.'}
                ${o.decidedByAi ? ' Anee checked your receipt.' : ''}</p>
                ${facts(base.concat(plan ? [['Active until', o.expiresAt]] : []))}
                ${toCode() ? NEXT_BTN : `<div class="co-actions"><a class="btn btn-primary btn-lg" href="${plan ? LINKS.farm : LINKS.credits}">${plan ? 'Open my farm' : 'See my credits'}</a></div>`}`;
        } else if (o.status === 'review') {
            html = `<div class="co-badge wait">${ICON.wait}</div>
                <h2>${o.online ? 'PayPal is finishing your payment' : 'We are checking your payment'}</h2>
                <p>${o.online ? 'PayPal holds some payments for a short check. ' : ''}A person checks it, usually within {{ $pay['reviewHours'] }} hours. We will email and notify you once it is approved. It turns on by itself.</p>
                ${facts(base.concat([['Sent', o.submittedAt]]))}
                ${toCode() ? NEXT_BTN : `<div class="co-actions"><a class="btn btn-white btn-lg" href="${o.kind === 'plan' ? LINKS.plans : (o.kind === 'addon' ? LINKS.farm : LINKS.credits)}">Done</a></div>`}`;
            startPoll();
        } else if (o.status === 'rejected' || o.status === 'revoked') {
            html = `<div class="co-badge no">${ICON.no}</div>
                <h2>${o.status === 'revoked' ? 'This purchase was cancelled' : 'We could not confirm this payment'}</h2>
                <p>${o.reason ? esc(o.reason) + ' ' : ''}If you paid, email <a class="text-brand-700 underline" href="mailto:support@anee.io">support@anee.io</a> with your receipt. A person will help you.</p>
                ${facts(base)}
                <div class="co-actions"><a class="btn btn-primary btn-lg" href="${LINKS.again}">Try again</a></div>`;
        } else {
            html = `<div class="co-badge no">${ICON.no}</div>
                <h2>This order was not paid</h2>
                <p>It closed before any payment came in. Start again when you are ready.</p>
                <div class="co-actions"><a class="btn btn-primary btn-lg" href="${LINKS.again}">Start again</a></div>`;
        }
        box.innerHTML = html;
    }
    function startPoll() {
        if (poll) return;
        poll = setInterval(async () => {
            if (document.hidden) return;
            try {
                const res = await window.api(order.urls.status);
                if (res.data.status !== order.status) {
                    order = res.data;
                    clearInterval(poll);
                    poll = null;
                    paintOutcome();
                    if (order.status === 'approved') window.toast?.('Your payment was approved.', 'success');
                }
            } catch (e) { /* try again next time */ }
        }, 20000);
    }

    // ---- where to begin
    if (order) {
        method = order.method;
        if (order.status === 'awaiting') { paintPay(); show(2); } else { paintOutcome(); show(4); }
    } else {
        show(1);
    }
})();
</script>
@endpush
