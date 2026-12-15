@extends('layouts.app')

@section('title', 'My Subscription')
@section('page-title', 'My Subscription')
@section('page-subtitle', 'Your plan, all plans and your payments')
@section('back', route('account.index'))

@php
    use App\Support\ManualPay;
    use App\Support\Region;

    $currentTier = $user->planTier();
    $rankNow = ManualPay::rank($currentTier);
    $isAdmin = $currentTier === 'admin';
    $isWorker = \App\Support\WorkerContext::inWorkerContext();
    $status = $active ? 'active' : $subscription?->effective_status;
    $daysRemaining = $active?->daysRemaining();
    $expiringSoon = $active && $daysRemaining !== null && $daysRemaining <= 7 && $upcoming->isEmpty();

    $badgeFor = fn (?string $s) => match ($s) {
        'active' => ['badge-green', 'Active'],
        'pending' => ['badge-yellow', 'Being checked'],
        'suspended' => ['badge-orange', 'Suspended'],
        'cancelled' => ['badge-gray', 'Cancelled'],
        'rejected' => ['badge-red', 'Payment rejected'],
        'expired' => ['badge-red', 'Expired'],
        default => ['badge-gray', ucfirst((string) $s)],
    };
    $orderBadge = fn (string $s) => match ($s) {
        'approved' => 'badge-green',
        'review' => 'badge-yellow',
        'awaiting' => 'badge-gray',
        'rejected', 'revoked' => 'badge-red',
        default => 'badge-gray',
    };
@endphp

@push('head')
<style>
    /* Your plan renewed, and the plan above it (2026-12-15: no pricing tables, the plans are chosen on /plans). */
    .sp-grid { display: grid; gap: .8rem; }
    @media (min-width: 640px) { .sp-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .sp-card { display: flex; flex-direction: column; padding: 1.1rem 1.1rem 1rem; animation: spIn .45s cubic-bezier(.22,1,.36,1) both; }
    .sp-card + .sp-card { animation-delay: .06s; }
    @keyframes spIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .sp-card .price { margin-top: .35rem; display: flex; align-items: baseline; flex-wrap: wrap; gap: .1rem .4rem; }
    .sp-card .price b { font-size: 1.55rem; font-weight: 900; color: #14210c; }
    .sp-card .price small { font-size: .78rem; font-weight: 700; color: #9ca3af; }
    .sp-card .price s { font-size: .85rem; font-weight: 700; color: #9ca3af; }
    .sp-adds { margin-top: .75rem; display: grid; gap: .45rem; }
    .sp-adds li { display: flex; align-items: center; gap: .55rem; font-size: .82rem; color: #374151; line-height: 1.35; }
    .sp-adds img { flex: none; width: 1.7rem; height: 1.7rem; object-fit: contain; }
    .sp-cr { margin-left: .3rem; font-style: normal; font-size: .66rem; font-weight: 800; color: #8a5a00; background: #fff4d6; border: 1px solid #f5dc8a; padding: 0 .4rem; border-radius: 999px; white-space: nowrap; }
    .sp-crnote { margin-top: .6rem; font-size: .76rem; color: #6b5b2a; line-height: 1.4; }
    .sp-buy { margin-top: auto; padding-top: 1rem; }
    .sp-buy .btn { width: 100%; }
    .sp-buy .btn.sp-go { background: #f5c518; border-color: #f5c518; color: #3b2f00; font-weight: 900; }
    .sp-buy .btn.sp-go:hover { background: #ffd23f; border-color: #ffd23f; }
    .sp-buy p { margin-top: .45rem; font-size: .74rem; color: #6b7280; text-align: center; line-height: 1.4; }
    .sp-note { display: flex; gap: .6rem; align-items: flex-start; padding: .85rem 1rem; border-radius: 1rem; font-size: .9rem; line-height: 1.5; }
    .sp-note svg { flex: none; width: 1.2rem; height: 1.2rem; margin-top: .1rem; }
    .sp-note.is-wait { background: #fff7e0; border: 1px solid #f6dc9a; color: #7a5200; }
    .sp-order { display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; transition: background .28s cubic-bezier(.22,1,.36,1); }
    .sp-order:hover { background: #f8faf5; }
    .sp-order + .sp-order { border-top: 1px solid #eef2ea; }
    html.dark .sp-card .price b { color: #f3f4f6; }
    html.dark .sp-order:hover { background: #1b2616; }
    html.dark .sp-adds li { color: #d1d5db; }
    html.dark .sp-cr { background: #3a2e05; border-color: #6b5410; color: #f5d77a; }
    html.dark .sp-crnote { color: #e8d79c; }
    html.dark .sp-order + .sp-order { border-color: #2d3a27; }
    @media (prefers-reduced-motion: reduce) { .sp-card { animation: none; } .sp-order { transition: none; } }

</style>
@endpush

@section('content')
    {{-- The free plan carries an advertisement here too: the page that ends them. --}}
    @include('partials.ad-slot', ['placement' => 'upgrade'])

<div class="max-w-5xl mx-auto space-y-5">

    @if ($locked)
        <div class="rounded-2xl border-2 border-red-300 bg-red-50 p-4 sm:p-5">
            <h2 class="font-bold text-red-800">Your access is locked</h2>
            <p class="text-sm text-red-700 mt-1">
                @if ($status === 'suspended')
                    Your plan was suspended. Email support@anee.io and we will help you get back in.
                @else
                    Pick a plan below to unlock the app. Your data is safe.
                @endif
            </p>
        </div>
    @endif

    {{-- A plan payment waiting for a person. --}}
    @if ($reviewPlan)
        <a href="{{ route('checkout', ['order' => $reviewPlan->orderNumber]) }}" class="sp-note is-wait block">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span><b>We are checking your payment for {{ $reviewPlan->itemName }}.</b> Usually done within {{ ManualPay::settings()['reviewHours'] }} hours. Your plan turns on once approved. Tap to see the order.</span>
        </a>
    @endif

    {{-- ============ YOUR PLAN ============ --}}
    <div class="card">
        <div class="card-body">
            <div class="flex items-start justify-between gap-3 mb-3">
                <h2 class="text-lg font-bold text-gray-900">Your plan</h2>
                @if ($active)<span class="badge badge-green">Active</span>@elseif ($isAdmin)<span class="badge badge-green">Admin</span>@else<span class="badge badge-gray">No plan</span>@endif
            </div>
            @if ($isAdmin)
                <p class="text-sm text-gray-600">This account runs the platform. Everything is open and never charged.</p>
            @elseif ($active)
                @php
                    $totalDays = max(1, (int) ($active->startsAt?->copy()->startOfDay()->diffInDays($active->expiresAt) ?? $active->durationDays));
                    $pct = max(0, min(100, (int) round(($daysRemaining ?? 0) / $totalDays * 100)));
                @endphp
                <div class="flex items-end justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xl font-bold text-gray-900">{{ \App\Support\Plans::name($currentTier) ?: $active->planName }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $active->planName }}@if ($active->orderNumber) · {{ $active->orderNumber }}@endif</p>
                    </div>
                    <p class="text-sm font-bold {{ $expiringSoon ? 'text-orange-600' : 'text-brand-700' }} whitespace-nowrap">{{ $daysRemaining }} {{ \Illuminate\Support\Str::plural('day', (int) $daysRemaining) }} left</p>
                </div>
                <div class="h-2.5 rounded-full bg-gray-100 overflow-hidden mt-3">
                    <div class="h-full rounded-full {{ $expiringSoon ? 'bg-orange-500' : 'bg-brand-600' }}" style="width: {{ $pct }}%"></div>
                </div>
                <p class="text-xs text-gray-500 mt-2">Until {{ $active->expiresAt?->format('M j, Y') }}.@if ($expiringSoon) <b class="text-orange-600">Renew below so you keep access during the season.</b>@endif</p>
                @foreach ($upcoming as $next)
                    <div class="mt-3 rounded-xl bg-brand-50 border border-brand-100 px-3 py-2.5 text-sm">
                        <span class="font-semibold text-brand-800">Next: {{ $next->planName }}</span>
                        <span class="text-gray-600">· {{ $next->startsAt->format('M j') }} to {{ $next->expiresAt->format('M j, Y') }}</span>
                    </div>
                @endforeach
            @else
                <p class="text-xl font-bold text-gray-900">No plan yet</p>
                <p class="text-sm text-gray-500 mt-0.5">Choose your plan to open your farm. Everything you saved is kept for you.</p>
                @if ($status === 'expired' && $subscription?->expiresAt)
                    <p class="text-xs text-gray-500 mt-2">Your {{ $subscription->planName }} ended {{ $subscription->expiresAt->format('M j, Y') }}. Your data is still here.</p>
                @endif
            @endif

            {{-- Storage: the tier's cap and what the account's uploads (farm AND community) claim. --}}
            @php
                $storageCapGb = \App\Support\Tier::limit('storageGb');
                $storageUsedGb = round(\App\Support\Tier::storageUsed() / 1073741824, 2);
                $storagePct = $storageCapGb ? min(100, (int) round($storageUsedGb / $storageCapGb * 100)) : 0;
            @endphp
            @if ($storageCapGb !== 0)
            <div class="rounded-xl bg-gray-50 px-3 py-2.5 mt-4 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">Storage used <span class="text-gray-400">(farm and community photos, clips and files)</span></p>
                    <p class="font-semibold text-gray-800 whitespace-nowrap">{{ $storageUsedGb }} GB <span class="text-gray-400 font-medium">/ {{ $storageCapGb === null ? 'unlimited' : $storageCapGb . ' GB' }}</span></p>
                </div>
                @if ($storageCapGb !== null)
                    <div class="mt-2 h-2 rounded-full bg-gray-200 overflow-hidden">
                        <div class="h-full rounded-full {{ $storagePct >= 90 ? 'bg-red-500' : 'bg-brand-600' }}" style="width: {{ max(2, $storagePct) }}%"></div>
                    </div>
                @endif
            </div>
            @endif
        </div>
    </div>

    {{-- ============ RENEW, AND THE PLAN ABOVE ============ --}}
    {{-- No pricing tables since 2026-12-15 (the owner): your own plan, renewed by the month, and the plan above it,
         chosen on /plans where its tools slide past. Monthly only. --}}
    @php
        $Plans = \App\Support\Plans::class;
        $paidNow = $rankNow > 0 && ! $isAdmin;
        $nextTier = $isAdmin ? null : $Plans::next($paidNow ? $currentTier : 'none');
        $priceCard = function (string $tier) use ($Plans, $user) {
            $now = $Plans::priceFor($tier, $user);
            $was = $Plans::was($tier);

            return [$now, $was > $now ? $was : 0];
        };
    @endphp
    @if (! $isAdmin)
        <div>
            <div class="mb-3 px-1">
                <h2 class="text-base font-bold text-gray-900">{{ $paidNow ? 'Keep your farm open' : 'Choose your plan' }}</h2>
                <p class="text-sm text-gray-500">{{ Region::ph() ? 'Pay from any bank or wallet app.' : 'Pay by PayPal.' }} By the month, nothing renews by itself.</p>
            </div>
            @if ($isWorker)
                <div class="card sp-card"><p class="text-sm text-gray-600">You work on someone else's farm. Only the owner can buy a plan.</p></div>
            @else
                <div class="sp-grid">
                    @if ($paidNow)
                        @php
                            [$rNow, $rWas] = $priceCard($currentTier);
                            // The free week (2026-12-15) is Binhi not paid for yet: its card keeps Binhi rather than renewing it.
                            $onGrace = $active && str_starts_with((string) $active->planKey, 'grace-');
                            $rVerb = $onGrace ? 'Keep ' : 'Renew ';
                        @endphp
                        <div class="card sp-card">
                            <span class="font-bold text-gray-900" style="font-family:var(--font-heading)">{{ $rVerb . $Plans::name($currentTier) }}</span>
                            <div class="price"><b>{{ $Plans::money($rNow) }}</b><small>a month</small>@if ($rWas)<s>{{ $Plans::money($rWas) }}</s>@endif</div>
                            <p class="text-xs text-gray-500 mt-1">{{ $onGrace ? 'Pay now and your first month starts when the free week ends.' : 'Thirty more days of everything you have now.' }}</p>
                            <div class="sp-buy">
                                @if ($reviewPlan)
                                    <button type="button" class="btn btn-outline" disabled>Payment being checked</button>
                                @else
                                    <a href="{{ route('checkout', ['item' => $currentTier . ':month']) }}" class="btn {{ $onGrace ? 'sp-go' : 'btn-primary' }}">{{ $onGrace ? 'Pay for ' : 'Renew ' }}{{ $Plans::name($currentTier) }}</a>
                                    @if ($active)<p>{{ $onGrace ? 'Starts' : 'Adds time' }} after {{ ($upcoming->last() ?? $active)->expiresAt?->format('M j, Y') }}.</p>@endif
                                @endif
                            </div>
                        </div>
                    @endif
                    @if ($nextTier)
                        @php
                            [$nNow, $nWas] = $priceCard($nextTier);
                            $nAdds = $Plans::adds($nextTier);
                        @endphp
                        <div class="card sp-card">
                            <span class="font-bold text-gray-900" style="font-family:var(--font-heading)">{{ $paidNow ? 'Upgrade to ' : 'Start with ' }}{{ $Plans::name($nextTier) }}</span>
                            <div class="price"><b>{{ $Plans::money($nNow) }}</b><small>a month</small>@if ($nWas)<s>{{ $Plans::money($nWas) }}</s>@endif</div>
                            @if ($nWas)<div class="mt-1">@include('partials.offer-clock', ['label' => 'This price ends in'])</div>@endif
                            <ul class="sp-adds">
                                @foreach (array_slice($nAdds, 0, 5) as $t)
                                    <li><img src="{{ $t['icon'] }}" alt="" loading="lazy"><span><b>{{ $t['name'] }}</b>@if ($t['credits']) <em class="sp-cr">Uses credits</em>@endif</span></li>
                                @endforeach
                                @if (count($nAdds) > 5)<li class="text-gray-500">and {{ count($nAdds) - 5 }} more {{ count($nAdds) - 5 === 1 ? 'tool' : 'tools' }}</li>@endif
                            </ul>
                            @if (collect($nAdds)->contains('credits', true))<p class="sp-crnote">{{ $Plans::CREDITS_NOTE }}</p>@endif
                            <div class="sp-buy">
                                @if ($reviewPlan)
                                    <button type="button" class="btn btn-outline" disabled>Payment being checked</button>
                                @else
                                    <a href="{{ route('plans.choose', ['to' => $nextTier]) }}" class="btn sp-go">{{ $paidNow ? 'See what ' . $Plans::name($nextTier) . ' adds' : 'Choose my plan' }}</a>
                                    @if ($paidNow)<p>Starts as soon as it is approved.</p>@endif
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- ============ YOUR PAYMENTS ============ --}}
    @if ($orders->isNotEmpty())
        <div>
            <h2 class="text-base font-bold text-gray-900 mb-3 px-1">Your payments</h2>
            <div class="card overflow-hidden">
                @foreach ($orders as $o)
                    <a href="{{ route('checkout', ['order' => $o->orderNumber]) }}" class="sp-order">
                        <div class="min-w-0 grow">
                            <p class="font-semibold text-gray-900 truncate">{{ $o->itemName }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $o->orderNumber }} · {{ $o->methodLabel() }} · {{ $o->created_at?->timezone('Asia/Manila')->format('M j, Y') }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="badge {{ $orderBadge($o->status) }}">{{ $o->statusLabel() }}</span>
                            <p class="text-xs font-semibold text-gray-600 mt-1">{{ Region::money((float) $o->total) }}</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Plans from before the checkout (and any given by an admin). --}}
    @if ($history->count() > 0)
        <details class="card">
            <summary class="card-body !py-3.5 cursor-pointer font-bold text-gray-900">Plan history <span class="text-gray-400 font-medium">({{ $history->count() }})</span></summary>
            <div class="px-4 pb-4 space-y-2">
                @foreach ($history as $row)
                    @php [$hBadge, $hLabel] = $badgeFor($row->effective_status); @endphp
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-gray-50 px-3 py-2.5">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900 truncate text-sm">{{ $row->planName }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">
                                @if ($row->orderNumber) {{ $row->orderNumber }} · @endif
                                @if ($row->startsAt && $row->expiresAt) {{ $row->startsAt->format('M j, Y') }} to {{ $row->expiresAt->format('M j, Y') }} @else {{ $row->created_at?->format('M j, Y') }} @endif
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="badge {{ $hBadge }}">{{ $hLabel }}</span>
                            <p class="text-xs font-semibold text-gray-600 mt-1">{{ Region::money($row->price) }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>
@endsection
