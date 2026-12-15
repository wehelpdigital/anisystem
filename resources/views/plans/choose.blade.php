@extends('layouts.public')

@section('title', 'Choose your anee.io plan')
@section('meta_description', \App\Support\Plans::line())

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    $plGrants = \App\Support\WorkerContext::grants();
    $plMine = \App\Support\WorkerContext::inWorkerContext();
@endphp
<div class="pl-wrap">
    <div class="pl-col">
        @if (session('success'))
            <div class="pl-note pl-ok" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="pl-note pl-err" role="alert">{{ session('error') }}</div>
        @endif

        @if ($waiting)
            {{-- Paid already: the check comes first. --}}
            <div class="pl-note pl-wait" role="status">
                <b>Your payment for {{ $waiting->itemName ?? 'your plan' }} is being checked.</b>
                Your farm opens as soon as it is confirmed, and we email you too.
                <a href="{{ route('checkout', ['order' => $waiting->orderNumber]) }}">See your payment</a>
            </div>
        @elseif ($grace)
            <div class="pl-note pl-wait" role="status">
                <b>Your free week on {{ \App\Support\Plans::name('binhi') }} ends {{ $grace->expiresAt->timezone('Asia/Manila')->format('F j, g:i A') }}.</b>
                Choose your plan now to keep your farm open after that. Everything you saved stays with you.
            </div>
        @elseif ($now === 'none')
            <div class="pl-head">
                <h1 class="pl-h1">{{ $ended ? 'Your plan has ended' : 'Open your farm' }}</h1>
                <p class="pl-lead">{{ $ended ? 'Your seasons, records and photos are all kept, safe and waiting. Choose a plan to open them again.' : 'Choose your plan to start. Your seasons, records and photos stay yours on every plan.' }}</p>
            </div>
        @else
            <div class="pl-head">
                <h1 class="pl-h1">You are on {{ $nowName }}</h1>
                <p class="pl-lead">Upgrade to open more tools. You pay only for the plan you choose.</p>
            </div>
        @endif

        @if ($plGrants->isNotEmpty() && ! $plMine)
            {{-- A worker on their own farm space: the farm they work at may have its plan. --}}
            <div class="pl-note pl-work">
                <span>You also work at {{ $plGrants->count() === 1 ? ($plGrants->first()->boss?->name ?? 'a farm') . '\'s farm' : $plGrants->count() . ' farms' }}.</span>
                <form method="POST" action="{{ route('worker.switch') }}">
                    @csrf
                    <input type="hidden" name="bossId" value="{{ $plGrants->first()->bossUserId }}">
                    <button type="submit">Open that farm</button>
                </form>
            </div>
        @endif

        @include('partials.plan-wizard', ['pwStart' => $start, 'pwMode' => 'member', 'pwCurrent' => $now])

        <p class="pl-foot">
            No contract, and nothing renews by itself. Questions? <a href="{{ route('support.index') }}">Ask our team</a> or see <a href="{{ route('account.subscription') }}">your subscription</a>.
        </p>
        <form method="POST" action="{{ route('logout') }}" class="pl-out">@csrf<button type="submit">Log out</button></form>
    </div>
</div>
<style>
    .pl-wrap { background: linear-gradient(180deg, #f6f9f1 0%, #fff 60%); padding: 1.5rem 1rem 3rem; min-height: 70vh; }
    .pl-col { max-width: 34rem; margin: 0 auto; }
    .pl-head { text-align: center; margin: .5rem 0 1.25rem; animation: plIn .4s cubic-bezier(.22, 1, .36, 1) both; }
    @keyframes plIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .pl-h1 { font-family: var(--font-heading, inherit); font-size: 1.75rem; font-weight: 900; color: #14210c; margin: 0 0 .35rem; }
    .pl-lead { color: #4b5563; font-size: 1rem; line-height: 1.5; margin: 0; }
    .pl-note { border-radius: 1rem; padding: .85rem 1rem; margin-bottom: 1rem; font-size: .92rem; line-height: 1.5; animation: plIn .4s cubic-bezier(.22, 1, .36, 1) both; }
    .pl-note b { display: block; }
    .pl-note a { font-weight: 800; color: #2d5016; text-decoration: underline; }
    .pl-ok { background: #ecfdf3; color: #14532d; border: 1px solid #bbf7d0; }
    .pl-err { background: #fef2f2; color: #7f1d1d; border: 1px solid #fecaca; }
    .pl-wait { background: #fff8e1; color: #5b4200; border: 1px solid #f5d76e; }
    .pl-work { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; background: #eef6ff; color: #1e3a5f; border: 1px solid #cfe3fb; }
    .pl-work button { background: #fff; border: 1px solid #93c5fd; border-radius: .6rem; padding: .4rem .8rem; font-weight: 800; color: #1e3a8a; cursor: pointer; }
    .pl-foot { text-align: center; color: #6b7280; font-size: .85rem; margin-top: 1.25rem; line-height: 1.7; }
    .pl-foot a { color: #2d5016; font-weight: 700; }
    .pl-out { text-align: center; margin: .25rem 0 0; }
    .pl-out button { background: none; border: 0; color: #9ca3af; font-size: .8rem; text-decoration: underline; cursor: pointer; }
    html.dark .pl-wrap { background: #0b1220; }
    html.dark .pl-h1 { color: #f3f4f6; }
    html.dark .pl-lead { color: #cbd5e1; }
</style>
@endsection
