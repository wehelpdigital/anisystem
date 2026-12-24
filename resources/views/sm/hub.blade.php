@extends('layouts.app')

@section('title', $schedule->title)
@section('page-title', $schedule->title)
@section('page-subtitle', 'Schedule modules')
@section('help-key', 'hub')
@section('back', \App\Support\BackTo::url(route('sm.index'), $schedule->id))

@php
    $statusBadges = [
        'draft' => 'bg-gray-100 text-gray-600',
        'setup' => 'bg-blue-100 text-blue-700',
        'generated' => 'bg-indigo-100 text-indigo-700',
        'completed' => 'bg-brand-100 text-brand-800',
        'archived' => 'bg-gray-800 text-white',
    ];

    // The tiles below open the Activities single-page shell with their module
    // already loaded (?module=key), so the module shows with the hamburger nav
    // rather than as its own standalone page.
    // The doors a worker without the note right does not get offered — the
    // owner named this list. Defined up here because the Quick buttons render
    // long before the module grid does.
    // What this worker may open, module by module, as their owner set it in
    // the Workers module. An owner standing on their own farm gets true for
    // all of them, so these read the same for everybody.
    $may = fn (string $key) => \App\Support\WorkerContext::canUseModule($key);
    $mayNotes = $may('notes');
    // The doors no worker gets, whatever their tier. Workers is the roster and
    // the logins that go with it — a worker managing the people they are one of
    // is the wrong way round. The other four are the ones the owner named in
    // the Activities toolbar; the hub is the same door in another coat, and
    // leaving it open here would only make the toolbar's absence look broken.
    $isWorker = \App\Support\WorkerContext::activeGrant() !== null;
    // The roster and its logins stay the owner's: a worker managing the
    // people they are one of is the wrong way round. Everything else below
    // is the owner's answer for this person, not a rule about workers.
    $doorOpen = [
        'workers' => ! $isWorker,
        // What each worker borrowed (the Bale Record, 2026-12-24) is between the owner and that worker.
        'bale' => ! $isWorker,
        // The shed is a grant level now, like Notes: the owner says who may
        // read the stock and who may write the ledger.
        'inventory' => $may('inventory'),
        'notes' => $mayNotes,
        // What the season is documented as is the owner's record of their
        // own farm, not a shelf a worker reads or writes. No grant opens it.
        'documentation' => ! $isWorker,
        // What came off the season is a grant level now, like the shed.
        'post-harvest' => $may('observations'),
        'maps' => $may('maps'),
        'draw' => $may('draw'),
        'ai' => $may('ai'),
        // Tags ride the board's forms, so the door follows the board.
        'tags' => $may('activities'),
    ];
    // The module names carry no Taglish tag (2026-10-20, the owner): a tile's name says itself.
    $dayTl = ['DAS' => 'das', 'DAT' => 'dat', 'DAP' => 'dap', 'DOS' => 'dos', 'AGE' => 'tree-age'];
@endphp

@section('content')
    {{-- The free plan carries an advertisement here; a paid plan sees nothing. --}}
    @include('partials.ad-slot', ['placement' => 'modules'])

    {{-- An Anee Auto season (2026-10-12): its plan lives in Anee Auto. --}}
    @php $hubAuto = (int) ($schedule->aneeAuto ?? 0) === 1 && ! \App\Support\WorkerContext::inWorkerContext() ? \App\Models\AsAutoSeason::where('croppingScheduleId', $schedule->id)->where('deleteStatus', 1)->first(['id', 'status']) : null; @endphp
    @if ($hubAuto)
        <a href="{{ route('auto.show', $hubAuto->id) }}" class="flex items-center gap-3 mb-4 p-3 rounded-2xl text-white" style="background:linear-gradient(115deg,#24410f,#10200a)">
            <span class="flex-none rounded-full" aria-hidden="true" style="width:2.6rem;height:2.6rem;padding:2px;background:linear-gradient(140deg,#fde68a,#f5c518 55%,#c99a06);box-shadow:0 6px 16px -8px rgb(245 197 24 / .7)"><img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt="" style="width:100%;height:100%;border-radius:999px;object-fit:cover;background:#fff"></span>
            <span class="min-w-0 flex-1"><b class="block text-sm" style="color:#f5d34a">This is an Anee Auto season</b><span class="block text-xs" style="color:#cfe3b9">{{ $hubAuto->status === 'setting_up' ? 'Finish setting it up' : "Today's work, the plan and the chat with Anee" }}</span></span>
            <span class="text-xs font-extrabold px-3 py-1 rounded-full" style="background:#f5c518;color:#1d330d">Open</span>
        </a>
    @endif

    {{-- The season's own card. It used to be a plain white box with the
         title, some badges and a button that said "Mark completed" — which
         reads like a checkbox rather than the end of a season. It now looks
         like the top of something, says what state the season is in on its
         own line, and names the crops growing under it (which live on the
         lots now, so a season with two crops says both). --}}
    <div class="sched-head mb-4">
        <div class="sched-head-top">
            <div class="min-w-0 grow">
                <div class="flex items-start gap-2">
                    <h2 class="sched-title" id="schedTitleText">{{ $schedule->title }}</h2>
                    {{-- The season's name is the owner's setting (sm.update is owner only, 2026-10-22). --}}
                    @unless ($isWorker)
                    <button type="button" id="schedRenameBtn" class="sched-pen" title="Edit name and description" aria-label="Edit name and description">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    @endunless
                </div>
                <p class="sched-desc" id="schedDescText">{{ $schedule->description ?: ($isWorker ? 'No description yet.' : 'No description yet. Tap the pencil to add one.') }}</p>
            </div>
            <span class="sched-state sched-state-{{ $schedule->status }}">{{ ['setup' => 'Open', 'completed' => 'Closed', 'archived' => 'Archived'][$schedule->status] ?? ucfirst($schedule->status) }}</span>
        </div>

        <div class="sched-facts">
            @php
                $cropLabels = $schedule->lots->pluck('crop')->filter()
                    ->map(fn ($c) => \App\Support\CropStages::label($c))->filter()->unique()->values();
            @endphp
            @foreach ($cropLabels as $c)
                <span class="sched-fact"><span class="sf-emoji">{{ \App\Support\CropStages::icon($c) }}</span>{{ $c }}</span>
            @endforeach
            <span class="sched-fact"><span class="sf-emoji">📐</span>{{ $schedule->lots_count }} {{ \Illuminate\Support\Str::plural('lot', $schedule->lots_count) }}</span>
            <span class="sched-fact"><span class="sf-emoji">👷</span>{{ $schedule->workers_count }} {{ \Illuminate\Support\Str::plural('worker', $schedule->workers_count) }}</span>
            <span class="sched-fact"><span class="sf-emoji">🗓️</span><span>{{ $schedule->dayType ?: 'DAS' }} counting{{ \App\Support\Tagalog::flag($dayTl[strtoupper($schedule->dayType ?: 'DAS')] ?? '') }}</span></span>
            {{-- When the crop's clock starts: the earliest lot's day zero
                 (a ported season is made days before its lots begin), and
                 only when no lot has one, the day the season was made. --}}
            @php
                $dayZeroFirst = \App\Models\AsScheduleLot::where('croppingScheduleId', $schedule->id)->where('deleteStatus', 1)->whereNotNull('dayZeroDate')->min('dayZeroDate');
                $startsOn = $dayZeroFirst ? \Illuminate\Support\Carbon::parse($dayZeroFirst) : $schedule->created_at;
                $startsAhead = $dayZeroFirst && $startsOn->isAfter(now('Asia/Manila')->startOfDay());
            @endphp
            <span class="sched-fact"><span class="sf-emoji">🌱</span>{{ $startsAhead ? 'Starts' : 'Started' }} {{ $startsOn->format('M j, Y') }}</span>
        </div>

        {{-- The share-to-community switch used to stand here. Sharing a whole
             plan into the community is retired — the community talks in posts
             and discussions now — so the toggle and the "View in Community"
             link it turned on have both gone. The row keeps its shape by
             pushing the one remaining control to the right. --}}
        {{-- Closing a season and shelving it belong to whoever owns it —
             sm.status refuses a worker now, the way sm.destroy always has, so
             a worker was being shown two buttons that could only answer no.
             The row itself goes with them: an empty bar under the facts is a
             gap where something used to be. --}}
        @if (! $isWorker)
        <div class="sched-foot sched-foot-end">
            <div class="sched-acts">
                {{-- "Mark completed" sounded like ticking a task off. What the
                     button does is close the season and lock it, and the way
                     back is Reopen — so it says that. --}}
                {{-- Closing a season drifts like every other filled button in
                     the app — in the green this one has always been, whatever
                     the utility that paints it is called. Reopening stays a
                     plain white button: undoing is not an event. --}}
                {{-- Closing and archiving are two different acts: a closed
                     season stays on the shelf with its reports one tap away,
                     and this button is the only thing that moves it out of
                     the lists — or brings it back. --}}
                <button type="button" id="archiveToggleBtn"
                        data-archived="{{ $schedule->status === \App\Models\AsCroppingSchedule::STATUS_ARCHIVED ? 1 : 0 }}"
                        class="btn btn-sm btn-white">
                    {{ $schedule->status === \App\Models\AsCroppingSchedule::STATUS_ARCHIVED ? 'Restore from Archives' : 'Move to Archives' }}
                </button>
                <button type="button" id="statusToggleBtn" data-locked="{{ $schedule->isLocked() ? 1 : 0 }}"
                        class="btn btn-sm {{ $schedule->isLocked() ? 'btn-white' : 'btn-accent sweep-fill sweep-green' }}"
                        style="--sw-t:{{ 9 + ($schedule->id % 7) }}s;--sw-d:-{{ $schedule->id % 11 }}s">
                    {{ $schedule->isLocked() ? 'Reopen this season' : 'Close this season' }}
                </button>
            </div>
        </div>
        @endif
    </div>

    {{-- Rename / describe. Small on purpose: two fields and a save. --}}
    <div class="sheet hidden" id="schedRenameSheet" style="--sheet-width:28rem">
        <div class="sheet-handle"></div>
        <div class="sheet-header">
            <h3 class="sheet-title">Name and description</h3>
            <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="sheet-body">
            <label class="form-label" for="schedTitleInput">Season name <span class="text-red-500">*</span></label>
            <input type="text" id="schedTitleInput" class="form-input" maxlength="255" value="{{ $schedule->title }}">
            <label class="form-label mt-3" for="schedDescInput">Description <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="schedDescInput" class="form-input" rows="4" maxlength="5000">{{ $schedule->description }}</textarea>
        </div>
        <div class="sheet-footer">
            <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
            <button type="button" class="btn btn-primary" id="schedRenameSave">Save</button>
        </div>
    </div>

    <style>
        /* A card, not a poster. The season's name has to be the most legible
           thing on the hub, and a full-bleed green panel fought everything
           placed on it — a light button vanished into it, a dark one looked
           like a hole. The colour is a band across the top instead, and the
           card itself is the same surface as every other card on the page, so
           text and buttons keep the contrast they were designed with. */
        .sched-head { position: relative; border-radius: 1.35rem; overflow: hidden;
            background: var(--color-white, #fff);
            border: 1px solid var(--color-gray-200, #e5e7eb);
            box-shadow: 0 12px 32px -26px rgb(15 23 42 / .5); }
        .sched-head::before { content: ''; position: absolute; inset: 0 0 auto 0; height: .35rem;
            background: linear-gradient(90deg, #3d6823, #6b9f3d 55%, #a8cc7e);
            /* Drifts on the shared gradSweep tide (layout); the oversize is
               what gives the band room to move. */
            background-size: 220% 100%;
            animation: gradSweep 12s ease-in-out infinite alternate; }
        @media (prefers-reduced-motion: reduce) { .sched-head::before { animation: none; } }
        .sched-head-top { display: flex; align-items: flex-start; gap: .75rem; padding: 1.05rem 1.1rem .35rem; }
        .sched-title { font-size: 1.3rem; font-weight: 800; line-height: 1.2;
            color: var(--color-gray-900, #111827); word-break: break-word; }
        /* Centred on the title's FIRST LINE, not hung below it: the line box
           is 1.56rem and the button is 2rem, so it lifts by half the
           difference. A long title wrapping to two lines keeps the pencil
           beside the first, which is where the name starts. */
        .sched-pen { flex: 0 0 auto; width: 2rem; height: 2rem; border-radius: 999px; margin-top: -.22rem;
            display: inline-flex; align-items: center; justify-content: center;
            background: #f3f8ec; color: #3d6823; cursor: pointer;
            transition: background .25s ease, color .25s ease; }
        .sched-pen:hover { background: #4a7c2a; color: #fff; }
        .sched-pen svg { width: 1rem; height: 1rem; }
        .sched-desc { font-size: .85rem; line-height: 1.5; color: var(--color-gray-500, #6b7280); margin-top: .3rem; }
        .sched-state { flex: 0 0 auto; font-size: .64rem; font-weight: 800; text-transform: uppercase;
            letter-spacing: .05em; padding: .2rem .55rem; border-radius: 999px;
            background: #e4efd4; color: #3d6823; }
        .sched-state-completed { background: #fde68a; color: #78350f; }
        .sched-facts { display: flex; flex-wrap: wrap; gap: .35rem; padding: .65rem 1.1rem 0; }
        /* A worker's card has no button row under the facts, so the facts end
           the card: without room below, the last chip sat on the bottom edge
           and the rounded corner cut it off (2026-11-05). */
        .sched-facts:last-child { padding-bottom: 1.05rem; }
        .sched-fact { display: inline-flex; align-items: center; gap: .3rem; font-size: .72rem; font-weight: 700;
            padding: .24rem .6rem; border-radius: 999px;
            background: var(--color-gray-50, #f9fafb); border: 1px solid var(--color-gray-200, #e5e7eb);
            color: var(--color-gray-700, #374151); }
        .sf-emoji { font-size: .85rem; line-height: 1; }
        /* With the share switch gone the row has one child; space-between
           would leave it hard against the left edge of a full-width bar. */
        .sched-foot-end { justify-content: flex-end !important; }
        .sched-foot { display: flex; align-items: center; justify-content: space-between; gap: .75rem;
            flex-wrap: wrap; margin-top: .9rem; padding: .7rem 1.1rem;
            background: var(--color-gray-50, #f9fafb);
            border-top: 1px solid var(--color-gray-100, #f3f4f6); }
        /* The one button on this card, and it closes a season — it should read
           as deliberate in both themes rather than blending into the strip. */
        /* background-COLOR, not the shorthand: the shorthand resets
           background-image, and this button carries a drifting gradient over
           its fill (sweep-fill, in the layout). The colour underneath still
           does its job for anything that is not sweeping. */
        .sched-foot .btn-primary, .sched-foot .btn-accent {
            background-color: #4a7c2a; border-color: #4a7c2a; color: #fff;
        }
        .sched-foot .btn-primary:hover, .sched-foot .btn-accent:hover { background-color: #3d6823; border-color: #3d6823; }
        /* The two season buttons, small. The group used to be shrink-0 and
           pushed right, so on a phone it ran out past the card's left edge;
           now it may wrap, and on a phone the two share the row. */
        .sched-acts { display: flex; align-items: center; justify-content: flex-end; flex-wrap: wrap; gap: .5rem; min-width: 0; }
        .sched-acts .btn { min-height: 2rem; padding: .3rem .75rem; font-size: .78rem; line-height: 1.2; border-radius: .6rem; white-space: nowrap; }
        @media (max-width: 639px) {
            .sched-foot { padding: .6rem .8rem; }
            .sched-acts { width: 100%; }
            .sched-acts .btn { flex: 1 1 auto; padding: .3rem .55rem; }
        }

        html.dark .sched-head { background: #151b12; border-color: #2b3a1c; }
        html.dark .sched-title { color: #e8efe1; }
        html.dark .sched-desc { color: #9fb08e; }
        html.dark .sched-state { background: rgb(107 159 61 / .22); color: #a8cc7e; }
        html.dark .sched-fact { background: rgb(255 255 255 / .04); border-color: #2b3a1c; color: #cdd8c0; }
        html.dark .sched-foot { background: rgb(255 255 255 / .03); border-top-color: #2b3a1c; }
        html.dark .sched-pen { background: rgb(107 159 61 / .2); color: #a8cc7e; }
        html.dark .sched-pen:hover { background: #4a7c2a; color: #fff; }
        html.dark .sched-foot .btn-primary, html.dark .sched-foot .btn-accent {
            /* White, now the fill is a gradient: dark ink was legible on one
               flat bright green and is not on the deep end of a sweep. */
            background-color: #6b9f3d; border-color: #6b9f3d; color: #fff;
        }
        html.dark .sched-foot .btn-primary:hover, html.dark .sched-foot .btn-accent:hover {
            background: #86b556; border-color: #86b556;
        }
        @media (prefers-reduced-motion: reduce) { .sched-pen { transition: none; } }
    </style>

    {{-- The season's doors as the dashboard's icons (2026-12-01, the owner: "do that as well in the cropping schedule
         where icons like activities should be simplified as well. that whole page to look better with small
         notification number if needed on the corner of the icons"). Four framed groups of icon tiles, in the
         dashboard's look (partials/qa-grid-css): Today, Capture, The field, Manage. Activities and the quick doors were
         wide cards and the tip a dark panel; each is an icon now, the tip opening in its window. A red number on an
         icon's corner is only what needs this person (today's tasks not done, team messages not seen, the tip until it
         is opened today); how many of a thing there are is the quiet line under the name. Worker doors, tier locks and
         the quick doors' ids are as they were. --}}
    @include('partials.qa-grid-css')
    @if (\App\Support\ScheduleTeam::hasTeam($schedule))
        @include('sm.partials.collab-enter-modal', ['schedule' => $schedule])
    @endif
    @php
        $hubImg = fn (string $file) => '<img src="' . e(asset('images/' . $file)) . '" alt="">';
        $hubLockSvg = '<span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg></span>';
        $hubCount = fn (int $n, string $one, ?string $many = null) => $n > 0 ? $n . ' ' . ($n === 1 ? $one : ($many ?? \Illuminate\Support\Str::plural($one))) : '';
        $hubModule = fn (string $key) => route('sm.activities', ['id' => $schedule->id, 'module' => $key]);
        // A season tile locked by the owner's plan: it stays, and opens the upgrade sheet.
        $hubLock = function (string $key, string $say) use ($schedule) {
            if (\App\Support\Tier::scheduleCan($schedule, $key)) {
                return null;
            }
            $rung = \App\Support\Tier::scheduleUnlocksAt($schedule, $key);

            return ['rung' => $rung, 'say' => \App\Support\Tier::say($rung, $say)];
        };
        // Video is the owner's plan's (a worker rides it): locked, the tile stays and sells.
        $hubVidLocked = ! \App\Support\Tier::scheduleCan($schedule, 'videoRecording');
        $hubVidRung = \App\Support\Tier::scheduleUnlocksAt($schedule, 'videoRecording');
        $collabLocked = $hubLock('collab', 'The Collab Room comes with {plan}. It has team chat, a whiteboard and calls.');
        $hubTipKey = 'hubSeen:' . (int) auth()->id() . ':' . (int) $schedule->id . ':tip';
        // What this season's crew still owes on the Bale Record, all seasons together (one statement).
        $hubBaleOwed = 0.0;
        if ($doorOpen['bale']) {
            try {
                $hubBalePeople = \App\Support\Bale::people((int) $schedule->anisystemUserId);
                $hubBaleKeys = \App\Models\AsScheduleWorker::active()->where('croppingScheduleId', $schedule->id)->get(['id', 'globalWorkerId'])
                    ->map(fn ($c) => \App\Support\Bale::personKey($c->globalWorkerId ? (int) $c->globalWorkerId : null, (int) $c->id))->unique();
                $hubBaleOwed = (float) $hubBaleKeys->sum(fn ($k) => max(0, $hubBalePeople[$k]['owed'] ?? 0));
            } catch (\Throwable $e) {
                $hubBaleOwed = 0.0;
            }
        }

        // [id, name, line, icon html, href | button | sheet, badge | feed, count line, lock, extra attributes, face]
        $hubGroups = [
            ['today', 'Today', 'Your work for today, and Anee beside you.',
             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="13" r="4.2" fill="currentColor" fill-opacity=".28"/><path d="M11 4.5v1.6M11 19.9v1.6M2.5 13h1.6M17.9 13h1.6M5 7l1.1 1.1M15.9 17.9 17 19M5 19l1.1-1.1"/><path d="M18.5 3.5l.7 1.6 1.6.7-1.6.7-.7 1.6-.7-1.6-1.6-.7 1.6-.7z" fill="currentColor"/></svg>',
             array_filter([
                ['name' => 'Activities', 'line' => 'Your day by day plan, goals and milestones.', 'icon' => $hubImg('icons/checklist.png'),
                 'href' => route('sm.activities', ['id' => $schedule->id]), 'badge' => (int) ($dueToday ?? 0),
                 'count' => $hubCount((int) $schedule->activities_count, 'task')],
                $tip ? ['name' => 'Tip of the Day', 'line' => "Anee's one thing worth knowing today, for this season.", 'icon' => $hubImg('idea.png'),
                 'sheet' => 'hubTipSheet', 'feed' => 'hubtip'] : null,
                $doorOpen['ai'] ? ['name' => 'Chat Anee', 'line' => 'Ask Anee about this season, even with a photo.', 'face' => true,
                 'icon' => '<img class="qa-face" src="' . e(\App\Models\AiSetting::current()->faceUrl()) . '" alt="">', 'href' => $hubModule('ai')] : null,
                \App\Support\Tier::retired('collab') ? null : ($collabLocked ? ['name' => 'Collab Room', 'line' => 'Team chat, a whiteboard and calls.', 'icon' => $hubImg('united.png'),
                 'href' => route('sm.collab', ['id' => $schedule->id]), 'lock' => $collabLocked]
                 : (\App\Support\ScheduleTeam::hasTeam($schedule) ? ['name' => 'Collab Room', 'line' => 'Team chat, a whiteboard and calls with your team.', 'icon' => $hubImg('united.png'),
                 'href' => route('sm.collab', ['id' => $schedule->id]), 'badge' => (int) ($chatUnread ?? 0), 'attrs' => 'data-collab-open', 'noLoader' => true] : null)),
             ])],
            ['harvest', 'Capture', 'Keep what you see in the field.',
             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="3" fill="currentColor" fill-opacity=".2"/><path d="M8.5 7l1.4-2.2c.2-.3.5-.5.9-.5h2.4c.4 0 .7.2.9.5L15.5 7"/><circle cx="12" cy="13.3" r="3.4"/></svg>',
             array_filter([
                $may('camera') ? ['name' => 'Quick Capture', 'line' => 'Take a photo and save it fast.', 'icon' => $hubImg('camera.png'), 'button' => 'quickCaptureBtn'] : null,
                $may('video') ? ['name' => 'Quick Record', 'line' => 'Record a short video.', 'icon' => $hubImg('video-camera-b.png'), 'button' => 'quickRecordBtn',
                 'lock' => $hubVidLocked ? ['rung' => $hubVidRung, 'say' => \App\Support\Tier::say($hubVidRung, 'Video recording comes with {plan}. Photos and voice notes work on every plan.')] : null] : null,
                $may('voice') ? ['name' => 'Quick Voice', 'line' => 'Speak and it saves as a note.', 'icon' => $hubImg('voice-recorder.png'), 'button' => 'quickVoiceBtn'] : null,
                $doorOpen['notes'] ? ['name' => 'Notes', 'line' => 'What you noticed, in words.', 'icon' => $hubImg('sticky-note.png'),
                 'href' => $hubModule('notes'), 'count' => $hubCount((int) $notesCount, 'note')] : null,
                ['name' => 'Gallery', 'line' => 'Every photo, video and drawing of this season.', 'icon' => $hubImg('gallery.png'),
                 'href' => $hubModule('gallery'), 'count' => $hubCount((int) $mediaCount, 'item')],
                $doorOpen['post-harvest'] ? ['name' => 'Observations', 'line' => 'What the season gave: yields, quality and more.', 'icon' => $hubImg('pencil.png'),
                 'href' => $hubModule('post-harvest'), 'count' => $hubCount((int) $postHarvestCount, 'record')] : null,
             ])],
            ['grow', 'The field', 'Your lots, and how the crop is doing.',
             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21c0-4 1-7 4-9M12 21c0-5-2-8-6-9m6 9V9"/><path d="M12 9c0-2.6 1.6-4.3 4.3-4.3 0 2.6-1.6 4.3-4.3 4.3zM12 9C12 6.4 10.4 4.7 7.7 4.7c0 2.6 1.6 4.3 4.3 4.3z" fill="currentColor" fill-opacity=".3"/></svg>',
             array_filter([
                ['name' => 'Lots', 'line' => 'The fields in this season, each with its own crop and day count.', 'icon' => $hubImg('treasure-map.png'),
                 'href' => $hubModule('lots'), 'count' => $hubCount((int) $schedule->lots_count, 'lot')],
                ['name' => 'Growth Stages', 'line' => 'What the crop is doing today, lot by lot.', 'icon' => $hubImg('plant.png'), 'href' => $hubModule('growth')],
                ['name' => 'Weather', 'line' => 'The forecast for your lots.', 'icon' => $hubImg('weather.png'), 'href' => $hubModule('weather')],
                $doorOpen['maps'] ? ['name' => 'Maps', 'line' => "This season's maps of your fields.", 'icon' => $hubImg('location-marker.png'),
                 'href' => route('maps.page', ['season' => $schedule->id]), 'lock' => $hubLock('maps', 'Maps come with {plan}. Draw your fields, measure them and pin your lots.')] : null,
                $doorOpen['draw'] ? ['name' => 'Draw', 'line' => "This season's drawings and field sketches.", 'icon' => $hubImg('writting.png'),
                 'href' => route('draw.page', ['season' => $schedule->id])] : null,
             ])],
            ['plan', 'Manage', 'People, supplies and the season\'s records.',
             '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4.5" width="14" height="16.5" rx="2.6" fill="currentColor" fill-opacity=".2"/><path d="M9 4.5V3.6c0-.6.5-1.1 1.1-1.1h3.8c.6 0 1.1.5 1.1 1.1v.9"/><path d="M8.6 11.2l1.5 1.5 2.7-2.9M8.6 16.3h6.8"/></svg>',
             array_filter([
                $doorOpen['workers'] ? ['name' => 'Workers', 'line' => 'Your crew on this season: their days and their pay.', 'icon' => $hubImg('tractor.png'),
                 'href' => $hubModule('workers'), 'count' => $hubCount((int) $schedule->workers_count, 'worker'),
                 'lock' => $hubLock('workers', 'Workers come with {plan}. Track your crew, their days and their pay.')] : null,
                $doorOpen['bale'] ? ['name' => 'Bale Record', 'line' => 'Salary advances: what each worker borrowed, paid back and still owes.', 'icon' => $hubImg('icons/bale.svg'),
                 'href' => $hubModule('bale'), 'count' => $hubBaleOwed > 0.004 ? \App\Support\Region::symbol() . number_format($hubBaleOwed, 2) . ' owed' : '',
                 'lock' => $hubLock('workers', 'The Bale Record comes with {plan}. Keep what each worker borrowed and paid back.')] : null,
                $doorOpen['inventory'] ? ['name' => 'Inventory', 'line' => 'Your stock, and what each activity uses.', 'icon' => $hubImg('sack.png'),
                 'href' => $hubModule('inventory'), 'lock' => $hubLock('inventory', 'Inventory comes with {plan}. Track your stock and what each activity uses.')] : null,
                $doorOpen['documentation'] ? ['name' => 'Documentation', 'line' => 'The rules and records this season is kept by.', 'icon' => $hubImg('document.png'),
                 'href' => $hubModule('documentation'), 'count' => $hubCount((int) $documentationCount, 'entry', 'entries')] : null,
                $may('reports') ? ['name' => 'Reports', 'line' => 'Costs, labor, profit and the season in numbers.', 'icon' => $hubImg('pie-chart.png'),
                 'href' => route('sm.reports', ['id' => $schedule->id])] : null,
                $doorOpen['tags'] ? ['name' => 'Tags', 'line' => 'The words you tie to this season\'s things.', 'icon' => $hubImg('label.png'), 'href' => $hubModule('tags')] : null,
                ['name' => 'Settings', 'line' => 'How this season counts its days, and more.', 'icon' => $hubImg('gear.png'), 'href' => $hubModule('settings')],
             ])],
        ];
    @endphp
    <style>
        /* The season's groups: the dashboard's frames and tiles, two groups to a row on a wide screen. */
        .hub-tools { margin-bottom: 1.5rem; }
        /* A folded group keeps its red numbers in view: their sum, beside the group's name. */
        .hub-tools .hub-group-num { display: none; min-width: 1.25rem; height: 1.25rem; padding: 0 .32rem; border-radius: 999px;
            place-items: center; font-size: .68rem; font-weight: 800; line-height: 1; color: #fff; background: #e11d48; }
        .hub-tools .qa-sub.is-folded .hub-group-num:not(:empty) { display: inline-grid; animation: qaBadgeIn .45s cubic-bezier(.22,1,.36,1) both; }
        @media (prefers-reduced-motion: reduce) { .hub-tools .hub-group-num { animation: none !important; } }
        .hub-tools .qa-tile .qa-ico { background: var(--gb); }
        .hub-tools .qa-tile .qa-ico img:not(.qa-face) { object-fit: contain; }
        .hub-tools .qa-tile .qa-ico.is-face { background: #fdf3c4; }
        html.dark .hub-tools .qa-tile .qa-ico:not(.is-face) { background: rgb(255 255 255 / .06); }
        /* How many there are: a quiet line under the name, never a red number. */
        .hub-tools .qa-txt small { display: block; margin-top: .1rem; font-size: .66rem; font-weight: 600; line-height: 1.2; color: var(--color-gray-500); }
        html.dark .hub-tools .qa-txt small { color: #93a684; }
        @media (min-width: 1024px) {
            .hub-tools .qa-stack { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
            .hub-tools.qa-panel.is-grid .qa-sub-in { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
    </style>
    <div class="qa-panel is-grid is-flat hub-tools" id="hubTools">
        <div class="qa-stack">
        @foreach ($hubGroups as [$gKey, $gName, $gLine, $gIcon, $gTiles])
            @continue(empty($gTiles))
            <div class="qa-sub" data-sub="{{ $gKey }}">
                <button type="button" class="qa-group{{ $loop->first ? ' is-first' : '' }}" aria-expanded="true" aria-controls="hubFold-{{ $gKey }}">
                    <span class="qa-group-dot" aria-hidden="true">{!! $gIcon !!}</span>
                    <b>{{ $gName }}</b>
                    <span class="hub-group-num"></span>
                    <svg class="qa-group-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                    <i>{{ $gLine }}</i>
                </button>
                <div class="qa-sub-fold" id="hubFold-{{ $gKey }}"><div class="qa-sub-in">
                @foreach ($gTiles as $t)
                    @php
                        $tLock = $t['lock'] ?? null;
                        $tTag = isset($t['href']) ? 'a' : 'button';
                        $tBadge = (int) ($t['badge'] ?? 0);
                    @endphp
                    <{{ $tTag }} @if ($tTag === 'a') href="{{ $t['href'] }}" @if (! $tLock && empty($t['noLoader'])) data-nav-loader @endif @else type="button" @endif
                        @if (! empty($t['button'])) id="{{ $t['button'] }}" @endif
                        @if (! empty($t['sheet'])) data-sheet-open="{{ $t['sheet'] }}" @endif
                        class="qa-tile" title="{{ $t['line'] }}" aria-description="{{ $t['line'] }}"
                        @if ($tLock) data-tier-lock="{{ $tLock['rung'] }}" data-lock-say="{{ $tLock['say'] }}" @endif
                        {!! $t['attrs'] ?? '' !!}>
                        <span class="qa-ico{{ ! empty($t['face']) ? ' is-face' : '' }}{{ $tLock ? ' tl-dim' : '' }}">{!! $t['icon'] !!}@if (! empty($t['feed']))<span class="qa-badge" data-feed-badge="{{ $t['feed'] }}" hidden></span>@elseif ($tBadge > 0 && ! $tLock)<span class="qa-badge" title="{{ $tBadge }} waiting">{{ $tBadge > 99 ? '99+' : $tBadge }}</span>@endif</span>
                        <span class="qa-txt{{ $tLock ? ' tl-dim' : '' }}">
                            <b>{{ $t['name'] }}</b>
                            <i>{{ $t['line'] }}</i>
                            @if (! empty($t['count']))<small>{{ $t['count'] }}</small>@endif
                        </span>
                        @if ($tLock){!! $hubLockSvg !!}@endif
                    </{{ $tTag }}>
                @endforeach
                </div></div>
            </div>
        @endforeach
        </div>
    </div>
    {{-- Run here, before the first frame: the tip's number, then each group open or folded as this person left it
         (2026-12-01, the owner: "make the today, capture, the field, and manage expandable contractable"). One memory
         per person for every season. A folded group carries the sum of its red numbers beside its name. --}}
    <script>
    (() => {
        const panel = document.getElementById('hubTools');
        if (!panel) return;
        const tip = panel.querySelector('[data-feed-badge="hubtip"]');
        if (tip) {
            let seen = 0;
            try { seen = parseInt(localStorage.getItem(@json($hubTipKey)) || '0', 10) || 0; } catch (_) {}
            if (seen <= @json(\Illuminate\Support\Carbon::today('Asia/Manila')->timestamp)) { tip.textContent = '1'; tip.hidden = false; }
        }
        const KEY = 'hubFold:' + @json((int) auth()->id()) + ':';
        const waiting = (sub) => [...sub.querySelectorAll('.qa-sub-in .qa-badge')]
            .filter((b) => !b.hidden && !b.classList.contains('is-gone'))
            .reduce((n, b) => n + (parseInt(b.textContent, 10) || 0), 0);
        panel.querySelectorAll('.qa-sub').forEach((sub) => {
            const btn = sub.querySelector('.qa-group');
            const num = sub.querySelector('.hub-group-num');
            if (!btn) return;
            const set = (f) => {
                sub.classList.toggle('is-folded', f);
                btn.setAttribute('aria-expanded', f ? 'false' : 'true');
                const n = f ? waiting(sub) : 0;
                num.textContent = n ? (n > 99 ? '99+' : String(n)) : '';
                num.title = n ? n + ' waiting inside' : '';
            };
            let f = false;
            try { f = localStorage.getItem(KEY + sub.dataset.sub) === '1'; } catch (_) {}
            set(f);
            btn.addEventListener('click', () => {
                const nf = !sub.classList.contains('is-folded');
                set(nf);
                try { localStorage.setItem(KEY + sub.dataset.sub, nf ? '1' : '0'); } catch (_) {}
            });
        });
    })();
    </script>

    {{-- The tip of the day, in its window. --}}
    @if ($tip)
        <div class="sheet hidden" id="hubTipSheet" style="--sheet-width:40rem">
            <div class="sheet-handle"></div>
            <div class="sheet-header">
                <h3 class="sheet-title">Tip of the Day</h3>
                <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
            </div>
            <div class="sheet-body">
                @include('sm.partials.tip-of-day', ['tip' => $tip, 'aiHref' => $doorOpen['ai'] ? route('sm.ai', ['id' => $schedule->id]) : null])
            </div>
        </div>
    @endif

    {{-- Danger zone. Ending a season belongs to whoever owns it: sm.destroy
         has always refused a worker, so the card was a red button that could
         only ever answer no. --}}
    @if (! $isWorker)
    <style>
        /* The one card that can end a season (2026-12-01): a quiet row under the groups, in their rounded frame, the
           words on the left and a small red button on the right; on a phone the button goes under the words. */
        .danger-row { display: flex; align-items: center; gap: .9rem 1.2rem; flex-wrap: wrap; padding: .95rem 1.1rem;
            border-radius: 1.35rem; background: var(--color-white, #fff); border: 1.5px solid #f6d5d5;
            box-shadow: 0 14px 30px -28px rgb(20 33 12 / .35); }
        .danger-row-txt { flex: 1 1 18rem; min-width: 0; }
        .danger-row h3 { font-size: .82rem; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: #b91c1c; }
        .danger-row p { margin-top: .2rem; font-size: .78rem; line-height: 1.45; color: var(--color-gray-500, #6b7280); }
        .danger-row .btn { min-height: 2.2rem; padding: .35rem .9rem; font-size: .8rem; border-radius: .7rem; }
        .danger-row .btn svg { width: 1rem; height: 1rem; }
        html.dark .danger-row { background: #121a0e; border-color: rgb(185 28 28 / .35); box-shadow: none; }
        html.dark .danger-row h3 { color: #f87171; }
        html.dark .danger-row p { color: #93a684; }
    </style>
    <div class="danger-row">
        <div class="danger-row-txt">
            <h3>Danger zone</h3>
            <p>Delete this season and everything in it. It waits in the Trash for 30 days, so you can still restore it.</p>
        </div>
        <button type="button" id="deleteScheduleBtn" class="btn btn-danger-outline">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>
            Delete season
        </button>
    </div>
    @endif

    @include('sm.partials.share-sheet', ['schedule' => $schedule])
    {{-- The camera and the recorder come with their own sheets and pickers;
         with a door gone there is nothing left to open its sheet. --}}
    @include('sm.partials.tag-picker', ['schedule' => $schedule])
    @include('partials.user-tags')
    @if ($may('camera'))
    @include('sm.partials.quick-capture', ['fixedScheduleId' => $schedule->id])
    @endif
    {{-- Both quick doors are fixed to this schedule, so neither asks which
         one you meant. Quick Record borrows the shared recorder. --}}
    @if ($may('video'))
    @include('sm.partials.quick-record', ['fixedScheduleId' => $schedule->id, 'allSchedules' => collect()])
    @endif
    @if ($may('voice'))
    @include('sm.partials.quick-voice', ['fixedScheduleId' => $schedule->id, 'allSchedules' => collect()])
    @endif
    @include('community.partials.video-js')
    {{-- The bubble is the AI technician wearing a different hat: removing its
         tile and leaving the bubble floating over it would only teach a worker
         that the tile was the broken half. --}}
    @if ($may('ai'))
    @include('sm.partials.ai-float', ['schedule' => $schedule])
    @endif
    {{-- Team chat + whiteboard now live in the Collab Room. --}}
@endsection

@push('scripts')

<script>
document.addEventListener('DOMContentLoaded', () => {
    /* The tip's number reads as new until it is opened today, on this phone, for this season (shown under the
       groups, before the first frame); opening the tip takes it away. */
    (() => {
        const b = document.querySelector('[data-feed-badge="hubtip"]');
        if (!b) return;
        document.getElementById('hubTipSheet')?.addEventListener('sheet:open', () => {
            try { localStorage.setItem(@json($hubTipKey), String(Math.floor(Date.now() / 1000))); } catch (_) {}
            if (!b.hidden) { b.classList.add('is-gone'); setTimeout(() => { b.hidden = true; }, 320); }
        });
    })();

    document.getElementById('deleteScheduleBtn')?.addEventListener('click', async () => {
        const ok = await confirmAction({
            title: 'Delete this season?',
            message: @json('"' . $schedule->title . '" and everything in it go to the Trash.'),
            detail: 'Restore it from the Trash within 30 days. After that it is deleted for good.',
            confirmText: 'Delete',
        });
        if (!ok) return;

        try {
            const res = await api(`{{ route('sm.destroy') }}?id={{ $schedule->id }}`, { method: 'DELETE' });
            toast(res.message);
            window.location.href = @json(route('sm.index'));
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    /* Rename and describe, from the pencil on the header card. */
    document.getElementById('schedRenameBtn')?.addEventListener('click', () => {
        openSheet('schedRenameSheet');
        window.smFocus('schedTitleInput', { delay: 150 });
    });
    document.getElementById('schedRenameSave')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const title = document.getElementById('schedTitleInput').value.trim();
        const description = document.getElementById('schedDescInput').value.trim();
        if (!title) { toast('Please add a season name.', 'error'); return; }
        btn.disabled = true;
        try {
            // The endpoint reads the schedule from the query, not the body.
            const res = await api(@json(route('sm.update')) + '?id={{ $schedule->id }}', {
                method: 'PUT',
                body: { title, description: description || null },
            });
            // No reload: the two places the name shows are right here.
            document.getElementById('schedTitleText').textContent = title;
            document.getElementById('schedDescText').textContent =
                description || 'No description yet. Tap the pencil to add one.';
            document.querySelectorAll('[data-page-subtitle]').forEach((el) => { el.textContent = title; });
            closeSheet('schedRenameSheet');
            toast(res.message || 'Saved.');
        } catch (err) {
            toast(err.message || 'Could not save.', 'error');
        } finally { btn.disabled = false; }
    });

    // To the Archives / back to the shelf. Archiving is its own act — the
    // season keeps its status story (closed stays closed on return).
    document.getElementById('archiveToggleBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const archived = btn.getAttribute('data-archived') === '1';
        if (!archived) {
            const ok = await confirmAction({
                title: 'Move this season to the Archives?',
                message: 'It leaves your season list and home screen. Nothing is deleted. You can open it and its reports from Archives any time.',
                confirmText: 'Move to Archives',
                confirmClass: 'btn-primary',
            });
            if (!ok) return;
        }
        btn.disabled = true;
        try {
            const res = await api(@json(route('sm.status')), { method: 'POST', body: { id: {{ $schedule->id }}, status: archived ? 'completed' : 'archived' } });
            toast(res.message);
            setTimeout(() => window.location.reload(), 500);
        } catch (err) { toast(err.message || 'Could not update the season. Please try again.', 'error'); btn.disabled = false; }
    });

    // Close the season (lock) / reopen it.
    document.getElementById('statusToggleBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const locked = btn.getAttribute('data-locked') === '1';
        if (!locked) {
            const ok = await confirmAction({
                title: 'Close this season?',
                message: 'It becomes read only. Nothing can be added or changed until you reopen it. Everything is kept.',
                confirmText: 'Close season',
            });
            if (!ok) return;
        }
        btn.disabled = true;
        try {
            const res = await api(@json(route('sm.status')), { method: 'POST', body: { id: {{ $schedule->id }}, status: locked ? 'setup' : 'completed' } });
            toast(res.message);
            setTimeout(() => window.location.reload(), 500);
        } catch (err) { toast(err.message || 'Could not update the season. Please try again.', 'error'); btn.disabled = false; }
    });
});
</script>
@endpush

{{-- A short video about this screen, until the person says they have seen it. --}}
@push('scripts')
@include('partials.tutorial-offer', ['keys' => ['hub'], 'auto' => 'hub'])
@endpush
