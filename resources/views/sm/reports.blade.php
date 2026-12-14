{{-- Inside the Activities shell (?partial=1) only the body is wanted;
     the shell already wears the header and the menus. --}}
@extends(request()->boolean('partial') ? 'layouts.partial' : 'layouts.app')

@section('title', 'Reports: ' . $schedule->title)
@section('page-title', 'Reports')
@section('page-subtitle', $schedule->title)
@section('help-key', 'reports')
@section('back', \App\Support\BackTo::url(route('sm.hub', ['id' => $schedule->id]), $schedule->id))

@section('content')
    {{-- The free plan carries an advertisement here; a paid plan sees nothing. --}}
    @include('partials.ad-slot', ['placement' => 'modules'])
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
    @php
        /* The tier wall, worn openly: on Libre every report card stays on
           the shelf, but only Labor opens — the rest wear a lock where the
           chevron sat and the tap opens the upgrade sheet. Judged by the
           schedule OWNER's plan, like every schedule-scoped limit. */
        $shelfOpen = \App\Support\Tier::scheduleCan($schedule, 'reportsAll');
        $reports = [
            [
                'label' => 'Labor Report',
                'tl' => 'labor-report',
                'desc' => 'Worker days and labor cost for the season.',
                'url' => route('sm.labor.report', ['id' => $schedule->id]),
                'img' => asset('images/icons/tea.png'),
                'badge' => null,
            ],
            [
                'label' => 'Expenses Report',
                'tl' => 'expenses-report',
                'desc' => 'Every ' . (\App\Support\Region::ph() ? 'peso' : 'dollar') . ' spent this season.',
                'url' => route('sm.expenses.report', ['id' => $schedule->id]),
                'img' => asset('images/icons/money-bag.png'),
                'badge' => null,
            ],
            [
                'label' => 'Profit Report',
                'tl' => 'profit-report',
                'desc' => 'What your harvest earned against all you spent.',
                'url' => route('sm.profit.report', ['id' => $schedule->id]),
                'img' => asset('images/icons/profit.png'),
                'badge' => null,
            ],
            [
                'label' => 'Anee Season Report',
                'tl' => 'season-report',
                'desc' => 'Anee reads your finished season and shows what went well, what went wrong and what to improve.',
                'url' => route('sm.anee.season', ['id' => $schedule->id]),
                'img' => asset('images/anee/emoji/thinking.png'),
                'badge' => null,
            ],
            [
                'label' => 'Analyze So Far',
                'tl' => 'analyze-so-far',
                'desc' => 'Where your crop stands now, the risks ahead and what to do next.',
                'url' => route('sm.anee.sofar', ['id' => $schedule->id]),
                'img' => asset('images/icons/calendar.png'),
                'badge' => null,
            ],
            [
                'label' => 'View as Protocol',
                'tl' => 'protocol-report',
                'desc' => 'One lot\'s finished work as a step by step recipe.',
                'url' => route('sm.protocol.report', ['id' => $schedule->id]),
                'img' => asset('images/icons/checklist.png'),
                'badge' => null,
            ],
            // Compare Reports moved out to the Quick Tools (/app/compare,
            // 2026-09-25): it compares any season's saved reports with any
            // other's, so it is no longer one season's door.
            // Post Harvest Observations lived here too, but it was only a link
            // to the module that already has its own tile in the hub — the
            // same screen offered twice.
        ];
        // Every report but View as Protocol is money: a worker kept from the farm's money
        // (MoneyView, 2026-10-22) is offered only that one; the others' addresses refuse anyway.
        // View as Protocol is resting for now (2026-12-15, the owner).
        if (\App\Support\Tier::retired('viewAsProtocol')) {
            $reports = array_values(array_filter($reports, fn ($r) => $r['tl'] !== 'protocol-report'));
        }
        if (\App\Support\MoneyView::hidden()) {
            $reports = array_values(array_filter($reports, fn ($r) => $r['tl'] === 'protocol-report'));
        }
    @endphp
    @foreach ($reports as $r)
        @php $rLocked = ! $shelfOpen && empty($r['free']); $rRung = $rLocked ? \App\Support\Tier::scheduleUnlocksAt($schedule, 'reportsAll') : ''; @endphp
        <a href="{{ $r['url'] }}" class="card card-hover block"
           @if ($rLocked) data-tier-lock="{{ $rRung }}" data-lock-say="The {{ $r['label'] }} comes with {{ \App\Support\Tier::withPlan($rRung) }}. Choose a plan above yours to open it." @endif>
            <div class="p-4 flex items-start gap-3">
                <div class="w-11 h-11 rounded-xl bg-brand-50 flex items-center justify-center shrink-0 {{ $rLocked ? 'tl-dim' : '' }}">
                    <img src="{{ $r['img'] }}" alt="" class="w-7 h-7" style="object-fit:contain" loading="lazy">
                </div>
                <div class="min-w-0 grow {{ $rLocked ? 'tl-dim' : '' }}">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-gray-900">{{ $r['label'] }}{{ \App\Support\Tagalog::flag($r['tl'] ?? '') }}</span>
                        @if ($r['badge'] !== null && $r['badge'] > 0)<span class="badge badge-green">{{ $r['badge'] }}</span>@endif
                    </div>
                    <p class="text-sm text-gray-500 mt-0.5">{{ $r['desc'] }}</p>
                </div>
                @if ($rLocked)
                    <span class="tl-lock shrink-0 mt-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>
                @else
                    <svg class="w-4 h-4 text-gray-300 shrink-0 mt-1" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                @endif
            </div>
        </a>
    @endforeach
</div>
@endsection

{{-- A short video about this screen, until the person says they have seen it. --}}
@push('scripts')
@include('partials.tutorial-offer', ['keys' => ['module.reports'], 'auto' => 'module.reports'])
@endpush
