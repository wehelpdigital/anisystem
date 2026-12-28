{{--
    All bottom-sheets for the Activities module.
    Expects: $schedule (lots, workers, materials, services, versions,
    defaultGroupings loaded), $activityTypes, $activeVersion.
--}}
@php
    // The phone's card and day menus are the only way to reach half these
    // actions on a small screen, so the same rule the card buttons follow has
    // to hold here too — otherwise locking the desktop row just moves the 403
    // one tap further in. Same treatment: shown, disabled, greyed.
    $mayEdit = \App\Support\WorkerContext::canEdit();
    // Notes answer for themselves; editing the plan is not permission to
    // write in the notebook.
    $mayNote = \App\Support\WorkerContext::canWriteModule('notes');
    // A separate question from the two above, and asked of every tier: the
    // owner closed the camera, the recorder, the drawing board, the maps and
    // the technician to workers outright, not to the ones who may not write.
    $isWorker = \App\Support\WorkerContext::activeGrant() !== null;
    $sheetLock = $mayEdit ? '' : ' is-locked';
    $sheetNoteLock = $mayNote ? '' : ' is-locked';
    $whyNoEdit = 'You do not have permission to edit this plan';
    $whyNoNote = 'You do not have permission to add notes here';

    /* THREE DOTS WITH NOTHING BEHIND THEM.
     *
     * Every row in the day sheet below answers to one of these. A worker
     * holding none of them opens the menu onto an empty white box, which
     * reads as a broken screen rather than a closed door — so the board
     * stops drawing the dots at all (see syncDayKebabs in activities-js).
     *
     * The saved-weather row is NOT counted here: it is a read, and it is
     * offered per day rather than per farm, so the JS finishes the sentence
     * by asking whether THIS day has a reading stored.
     *
     * Owners are never in a worker context, so this is always true for them. */
    // "Save as image" is a read and is offered to everyone (2026-12-22), so no day's dots open onto nothing.
    $dayMenuStaticRows = true;

    /* The card sheet's twin question, counted rather than asserted so that
     * the day somebody gates the last surviving row, the dots go with it.
     * "Advanced info" — what went on this ground before — is a read and is
     * offered to everyone, so as the sheet stands today this is never zero
     * and an activity keeps its dots at every access level. */
    $cardMenuRows = 2;   // past work here, save as image
    if (! $isWorker || $mayEdit) {
        $cardMenuRows += 7;   // edit, move, duplicate, email, tag, draft, delete
    }
@endphp

{{-- Told to the board here rather than worked out over there, because the
     answer is a count of the rows written below and this is where they are.
     Read by syncDayKebabs in activities-js, which is included after this. --}}
<script>
    window.DAY_MENU_STATIC_ROWS = @json($dayMenuStaticRows);
    window.CARD_MENU_ROWS = @json($cardMenuRows);
</script>

{{-- The variety sheet (partials/variety-pick, 2026-10-16): the quick add
     lot's "Search the records" opens it. It is the shell's copy too: the Lots
     module, when the shell injects it, leans on this one rather than bringing
     a second (whose script would wait for a DOMContentLoaded long gone). --}}
@include('partials.variety-pick')
<style>
    .qal-var-find { display: inline-flex; align-items: center; gap: .35rem; margin-top: .4rem; padding: .2rem 0; font-size: .78rem; font-weight: 800;
        color: var(--color-brand-700, #3d6823); text-decoration: underline; text-underline-offset: 3px; transition: color .28s cubic-bezier(.22,1,.36,1); }
    .qal-var-find:hover { color: var(--color-brand-600, #4a7c2a); }
    .qal-var-find svg { width: .95rem; height: .95rem; flex: none; }
    html.dark .qal-var-find { color: #a5c97e; }
    #qalVariety.qal-var-flash { animation: qalVarFlash .9s cubic-bezier(.22,1,.36,1); }
    @keyframes qalVarFlash { 25% { box-shadow: 0 0 0 4px rgb(107 159 61 / .35); border-color: #86b556; } }
    @media (prefers-reduced-motion: reduce) { .qal-var-find { transition: none; } #qalVariety.qal-var-flash { animation: none; } }
</style>
{{-- How a control this viewer may not use looks. It lives here, beside the
     first thing that needs it, because the board is drawn by three partials
     and none of them owns the page's stylesheet. The component classes below
     set their own cursor and hover in an unlayered block, so Tailwind's
     utilities lose to them — this has to say it in the same voice. --}}
<style>
    /* OUT OF SIGNAL, NOT OUT OF PERMISSION.
     *
     * A different grey from .is-locked because it is a different sentence:
     * that one says the farm owner has not given you this, and this one says
     * come back when you have a bar. The row keeps its place in the menu -
     * hiding it would make somebody hunt for a thing they know is there -
     * and the tap still explains itself. */
    .btn.needs-line, .day-menu-action.needs-line { opacity: .45; }
    .btn.needs-line:hover, .day-menu-action.needs-line:hover { background: transparent; }
    .btn.needs-line::after, .day-menu-action.needs-line::after {
        content: 'offline'; margin-left: auto; font-size: .62rem; font-weight: 800;
        letter-spacing: .06em; text-transform: uppercase; color: #a08a3c;
        background: #fdf3d6; border-radius: 999px; padding: .1rem .4rem;
    }
    html.dark .btn.needs-line::after, html.dark .day-menu-action.needs-line::after {
        color: #eec155; background: rgb(180 83 9 / .2);
    }

    .icon-btn.is-locked, .done-check.is-locked, .date-header-btn.is-locked,
    .btn.is-locked, .day-menu-action.is-locked,
    .note-kebab.is-locked,
    /* The families the gate reached last: the day's expense strip, the phone's
       floating +, the Versions sheet rows and the strip's own "+ Version". */
    .dx-btn.is-locked, .act-fab-add.is-locked,
    .version-sheet-row.is-locked, .chip.is-locked { opacity: .4; cursor: not-allowed; }
    /* No hover lift and no press bounce: nothing is going to happen. */
    .icon-btn.is-locked:hover, .done-check.is-locked:hover, .date-header-btn.is-locked:hover,
    .btn.is-locked:hover, .day-menu-action.is-locked:hover { background: transparent; }
    .done-check.is-locked:hover { border-color: var(--color-gray-300); }
    .icon-btn.is-locked:active, .done-check.is-locked:active { transform: none; background: transparent; }
    /* A note's three dots pay for their own hover tint, so `disabled` alone
       leaves a locked one looking live. Take the tint away too. */
    .note-kebab.is-locked:hover { background: transparent; }
    /* A reminder tick is locked in two shapes: the renderers put the class on
       the row, the sweep puts it on the checkbox it matched. Both mean the same
       thing, and neither meant anything at all until now — the row kept its
       finger cursor and the greying was whatever the browser felt like doing to
       a disabled checkbox. Twin of .act-check-row.is-locked. */
    .act-rem-row.is-locked { cursor: default; }
    .act-rem-row.is-locked input, .act-rem-row input.is-locked { opacity: .4; cursor: not-allowed; }
    .act-rem-row.is-locked .act-rem-name { opacity: .6; }
</style>

{{-- ============================ ADD / EDIT ACTIVITY ============================ --}}
<div class="sheet hidden" id="activitySheet" style="--sheet-width:44rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="activitySheetTitle">Add Activity</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <input type="hidden" id="activityId">
        <div class="space-y-4">
            {{-- Task / Irrigation / Service — each saved as an activity of the
                 matching type and shown on the timeline like any other. --}}
            <div class="activity-mode-tabs" id="activityModeTabs" role="tablist">
                <button type="button" class="activity-mode-tab is-active" data-mode="task" aria-selected="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                    Task
                </button>
                <button type="button" class="activity-mode-tab" data-mode="irrigation" aria-selected="false">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3s6 6.686 6 11a6 6 0 11-12 0c0-4.314 6-11 6-11z"/></svg>
                    Irrigation
                </button>
                <button type="button" class="activity-mode-tab" data-mode="service" aria-selected="false">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5a4 4 0 105.03 5.03l4.35 4.35a2 2 0 11-2.83 2.83l-4.35-4.35A4 4 0 0111 5zM5 19l4-4"/></svg>
                    Service
                </button>
                {{-- Alongside the three kinds, not underneath one of them: who
                     is on the job is asked the same way as what the job is. It
                     does not change the activity's type — that stays whatever
                     was picked to its left. --}}
                @php $tierWorkers = \App\Support\Tier::scheduleCan($schedule, 'workers'); $tierInventory = \App\Support\Tier::scheduleCan($schedule, 'inventory');
                     $rungWorkers = \App\Support\Tier::scheduleUnlocksAt($schedule, 'workers'); $rungInventory = \App\Support\Tier::scheduleUnlocksAt($schedule, 'inventory'); @endphp
                <button type="button" class="activity-mode-tab" data-mode="payroll" data-act-tab="workers" aria-selected="false"
                    @unless ($tierWorkers) data-tier-lock="{{ $rungWorkers }}" data-lock-say="{{ \App\Support\Tier::say($rungWorkers, 'Workers come with {plan}. Track the crew, their days and their pay on every activity.') }}" @endunless>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>
                    Worker checklist
                    <span class="act-pane-count" id="activityWorkerCount" hidden>0</span>
                </button>
                {{-- The day's errands: things that are nobody's task and
                     nobody's wage, but still have to happen — and some of
                     which cost or bring in money once they do. --}}
                <button type="button" class="activity-mode-tab" data-mode="reminders" aria-selected="false">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l1.5 1.5L15 12"/></svg>
                    Reminder checklist
                    <span class="act-pane-count" id="activityReminderCount" hidden>0</span>
                </button>
            </div>

            <div id="activityDraftHint" class="hidden rounded-lg bg-blue-50 border border-blue-200 text-blue-800 text-xs px-3 py-2">
                Saves to <strong>Drafts</strong> for the date below. It stays off the board until you restore it.
            </div>
            <div class="keep-on-workers">
                <label class="form-label" for="activityTitle">Title <span class="text-red-500">*</span></label>
                <input type="text" id="activityTitle" class="form-input" maxlength="255" placeholder="e.g. Basal Fertilizer Application"
                       autocomplete="off" aria-autocomplete="list" aria-controls="ctrMenu" aria-expanded="false">
                {{-- Counters in the name ("Apartado 1 - Irrigation 1 Day 1", the owner, 2026-12-21).
                     Typing @ opens the list under the box, a name in it opens #counterSheet for the
                     number. Counters already in the title stand below as tags: tap one to change it. --}}
                <div class="ctr-menu" id="ctrMenu"><div class="ctr-menu-in" id="ctrMenuIn" role="listbox" aria-label="Counters"></div></div>
                <div class="ctr-bar">
                    <span class="ctr-tags" id="ctrTags"></span>
                    <button type="button" class="ctr-add" id="ctrAddBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>Add a counter</button>
                    <span class="ctr-hint">or type <b>@</b> in the title, like <b>@irrigation</b></span>
                </div>
            </div>

            {{-- When: choose between calendar dates and day-number (DAS/DAP/DAT) planning.
                 Both write the same date inputs — the date is what gets saved.
                 Stays on the worker checklist too: a day's pay is pay for a
                 particular day, and saving used to fail on a date field that
                 tab was hiding. --}}
            {{-- THE LOT COMES FIRST, and there is one of it.

                 Everything below this depends on the answer. Which counter
                 the day-number lens is in (DAS on a field, DOS on an
                 orchard), whether a Day-0 anchor makes any sense, whether
                 there is a transplant to mark at all — every one of those is
                 a fact about the ground, and asking them above the question
                 that decides them meant the form could contradict itself in
                 front of somebody.

                 One lot, because those answers have to come from somewhere.
                 Two lots on different crops keep different counters, and a
                 single "DAS day" field cannot mean both. A task that is not
                 about any lot, like getting the equipment ready, says N/A:
                 that is where a new activity starts (the owner, 2026-11-06),
                 and it saves as no lot. --}}
            <div id="activityLotsWrap">
                {{-- An irrigation may take several lots (board.js fitLotsToMode says so here). --}}
                <span class="form-label"><span id="activityLotsWord">Lot</span>
                    <span class="text-gray-400 font-normal" id="activityLotsHint">(N/A when the task is not about a lot, like preparing equipment)</span>
                </span>
                <div id="activityLotsContainer" class="flex flex-wrap gap-2">
                    <button type="button" class="chip is-selected" id="activityLotNa" aria-pressed="true" data-chip-manual title="Not applicable">N/A</button>
                    {{-- The name alone. The variety made every chip a sentence,
                         and a row of sentences is not a row you can scan. It is
                         on the tooltip for anyone who needs it. --}}
                    @foreach ($schedule->lots as $lot)
                        <button type="button" class="chip lot-chip" data-lot-id="{{ $lot->id }}" aria-pressed="false"
                            @if(!empty($lot->variety)) title="{{ $lot->variety }}" @endif>
                            {{ $lot->lotName }}
                        </button>
                    @endforeach
                    {{-- Lots are the owner's to add (sm.lots.store is owner only, 2026-10-22). --}}
                    @unless (\App\Support\WorkerContext::inWorkerContext())
                    <button type="button" class="chip chip-dashed" id="quickAddLotBtn" data-chip-manual>+ New lot</button>
                    @endunless
                </div>
                {{-- Said only when it matters: an activity with several lots
                     that is not an irrigation is about to keep one. --}}
                <p class="form-hint act-lot-warn hidden" id="activityLotNarrow"></p>
                {{-- A lot made here is the same lot the Lots module makes.

                     It used to ask four things — name, variety, size, unit —
                     and leave the rest blank, which meant a lot created in
                     the middle of planning an activity had no crop, so the
                     growth stages knew nothing about it, and no day type, so
                     the day-number lens right above could not count from it.
                     A shortcut that quietly makes a worse row is not a
                     shortcut. It asks what the module asks, and posts to the
                     same endpoint. --}}
                <div id="quickAddLotForm" class="hidden mt-2 p-3 rounded-xl border border-dashed border-gray-300 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">New lot</span>
                        <button type="button" class="btn-ghost rounded-full w-7 h-7 flex items-center justify-center text-gray-400 hover:text-gray-700 js-quick-form-close" data-form="quickAddLotForm" aria-label="Close">✕</button>
                    </div>

                    <input type="text" id="qalName" class="form-input bg-white!" placeholder="Lot name *" maxlength="255">

                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" id="qalSize" class="form-input bg-white!" placeholder="Size" value="1" min="0" step="0.0001" inputmode="decimal">
                        <select id="qalUnit" class="form-select bg-white!">
                            <option value="ha">hectares</option>
                            <option value="sqm">square metres</option>
                            <option value="acre">acres</option>
                        </select>
                    </div>

                    {{-- The crop, from the same catalogue the Lots module
                         picks from — grouped, so a farmer finds rice under
                         Cereals rather than scrolling eighty-five names. --}}
                    <div>
                        <label class="form-label text-xs! mb-1!" for="qalCrop">Crop</label>
                        <select id="qalCrop" class="form-select bg-white!">
                            <option value="">Not set (no growth stage help)</option>
                            @foreach (\App\Support\CropStages::grouped() as $group => $rows)
                                <optgroup label="{{ $group }}">
                                    @foreach ($rows as $c)
                                        <option value="{{ $c['value'] }}"
                                                data-tree="{{ $c['perennial'] ? '1' : '' }}"
                                                data-maturity="{{ $c['maturity'] ?? '' }}"
                                                data-counters="{{ implode(',', \App\Support\CropCatalog::countersFor($c['value'])) }}"
                                                data-counter="{{ $c['counter'] }}">{{ $c['icon'] }} {{ $c['label'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>

                    {{-- The box stays (a name typed as sold); the button under it
                         searches the crop's varieties on record and writes the
                         chosen name into it (partials/variety-pick, 2026-10-16). --}}
                    <div>
                        <input type="text" id="qalVariety" class="form-input bg-white!" placeholder="Variety (optional), e.g. IR64" maxlength="255">
                        <button type="button" class="qal-var-find" id="qalVarFind"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>Search the records</button>
                    </div>

                    {{-- How this lot counts its days. Rebuilt from the crop
                         above, exactly as the Lots module does it, so a
                         cassava lot is never offered a sowing it never had. --}}
                    <div id="qalDayTypeWrap">
                        <label class="form-label text-xs! mb-1!" for="qalDayType">Day counter</label>
                        <select id="qalDayType" class="form-select bg-white!">
                            <option value="DAT">DAS → DAT (sown, then transplanted)</option>
                            <option value="DAS">DAS only (direct seeded)</option>
                            <option value="DAP">DAP (planted)</option>
                            <option value="TREE">Mature trees (by age, no day count)</option>
                        </select>
                        <p class="form-hint" id="qalDayTypeHint"></p>
                    </div>

                    {{-- Only for a crop that has one. A day count on an
                         orchard is a number about a seedling; an age on a
                         rice lot is nothing at all. --}}
                    <div id="qalMaturityWrap" class="hidden">
                        <label class="form-label text-xs! mb-1!" for="qalMaturity">Days to maturity</label>
                        <input type="number" id="qalMaturity" min="1" max="999" class="form-input bg-white!" placeholder="">
                    </div>
                    <div id="qalTreeWrap" class="hidden grid grid-cols-2 gap-2">
                        <div>
                            <label class="form-label text-xs! mb-1!" for="qalTreeYears">Tree age (years)</label>
                            <input type="number" id="qalTreeYears" min="0" max="120" class="form-input bg-white!" placeholder="0">
                        </div>
                        <div>
                            <label class="form-label text-xs! mb-1!" for="qalTreeMonths">And months</label>
                            <input type="number" id="qalTreeMonths" min="0" max="11" class="form-input bg-white!" placeholder="0">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" id="qalBarangay" class="form-input bg-white!" placeholder="{{ \App\Support\Region::lot()['barangay']['label'] ?? 'Area' }}" maxlength="120">
                        <input type="text" id="qalZone" class="form-input bg-white!" placeholder="Zone" maxlength="60">
                    </div>

                    <textarea id="qalNotes" rows="2" maxlength="2000" class="form-textarea bg-white!" placeholder="Notes (optional)"></textarea>

                    <button type="button" id="qalSave" class="btn btn-primary btn-sm w-full">Add lot</button>
                </div>
            </div>


            {{-- WHEN. Open from the start: a new activity already says N/A above,
                 and a task on no lot still happens on a day. With no lot picked,
                 By-DAS counts from any lot that has a Day 0. --}}
            <div class="keep-on-workers" id="activityWhenWrap">
                <div class="when-tabs" id="whenTabs" role="tablist">
                    <button type="button" class="when-tab is-active" id="whenTabDate" aria-selected="true">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Date
                    </button>
                    <button type="button" class="when-tab" id="whenTabDas" aria-selected="false">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
                        {{-- The counter belongs to the LOT, not the season: a
                             mango orchard beside a rice field keeps no DAT.
                             activities-js repaints this from whichever
                             reference lot is chosen. --}}
                        By <span class="act-day-label">{{ $schedule->dayType }}</span>
                    </button>
                </div>
                <div id="whenPaneDate" class="when-pane">
                    <div>
                        <label class="form-label" for="activityTargetDate">Date <span class="text-red-500">*</span></label>
                        {{-- A date is one short fact, and a full-width dropdown
                             box announced it like a paragraph. The real input is
                             still here, laid over the pill and invisible, so a
                             tap opens the phone's own picker exactly as before
                             — only the reading of it changed. --}}
                        <div class="date-pill is-empty" id="activityDateField">
                            <svg class="dp-ico" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a1 1 0 001-1V6a1 1 0 00-1-1H5a1 1 0 00-1 1v14a1 1 0 001 1z"/></svg>
                            <span class="dp-text" id="activityTargetDateText">Pick a date</span>
                            <input type="date" id="activityTargetDate" class="dp-input cal-only" inputmode="none" aria-label="Date">
                        </div>
                    </div>
                    {{-- An activity happens on a day. The end date is kept in the
                         markup, unasked, so work already saved as a range keeps
                         its span instead of silently losing it on the next
                         save. --}}
                    <input type="hidden" id="activityTargetEndDate">
                </div>
            {{-- DAS day-number lens over the date inputs (second pane of the chooser above) --}}
            <div id="activityDasRow" class="das-panel when-pane hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label" for="activityDasRefLot">Count from lot</label>
                        <select id="activityDasRefLot" class="form-select"></select>
                    </div>
                    <div>
                        <label class="form-label" for="activityStartDas"><span class="act-day-label">{{ $schedule->dayType }}</span> day</label>
                        <input type="number" id="activityStartDas" class="form-input" step="1" placeholder="e.g. 21">
                    </div>
                </div>
                {{-- Same reasoning as the end date: still here, never asked. --}}
                <input type="hidden" id="activityEndDas">
                <p class="text-xs text-blue-800 mt-2" id="activityDasAnchorNote"></p>
            </div>
            </div>

            <div id="activityTypeWrap">
                <label class="form-label">Task type</label>
                {{-- Tags, not a dropdown, because one tank is often two
                     chemicals: a fungicide and an insecticide go out together
                     in the same knapsack all the time, and a single-choice
                     list forced that into two tasks or a half-truth. The first
                     one picked leads — it is what colours the card and what
                     the filters read — and the rest ride with it. --}}
                {{-- One tag that says what is chosen, and opens the rest.
                     Sixteen kinds laid out here filled a third of the sheet
                     with things nobody was going to pick, and pushed the
                     fields under them off the screen. The picking happens in
                     a box of its own; this button is the answer. --}}
                <button type="button" class="tt-open" id="activityTypeBtn" aria-haspopup="dialog">
                    <svg class="tt-open-ico" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M3 11V4a1 1 0 011-1h7l9 9-8 8-9-9z"/></svg>
                    <span class="tt-open-val" id="activityTypeBtnText">Choose a task type</span>
                </button>
                <p class="form-hint" id="activityTypeHint">Pick one, or several if they go in the same tank.</p>
                <p class="tt-warn" id="activityTypeWarn" hidden></p>
                {{-- Kept, hidden, as the single source of the primary type:
                     everything from card colour to the DAS filters reads it. --}}
                <select id="activityType" class="hidden" tabindex="-1" aria-hidden="true">
                    <option value=""></option>
                    @foreach ($activityTypes as $slug => $label)
                        <option value="{{ $slug }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Where the spray goes (2026-10-07): asked only when a picked
                 type is one a sprayer carries. Tags, several allowed. --}}
            <div id="activitySprayWrap" class="spray-wrap" hidden>
                <span class="form-label">Spray direction</span>
                <div class="spray-tags" id="activitySprayTags" role="group" aria-label="Spray direction">
                    @foreach (\App\Models\AsScheduleActivity::SPRAY_DIRECTIONS as $k => $label)
                        <button type="button" class="spray-tag" data-dir="{{ $k }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                </div>
                <p class="form-hint">Pick where the spray should reach. Your workers see it on the task.</p>
            </div>
            <div id="activityWaterTaskWrap" class="hidden">
                <span class="form-label">Water task</span>
                <button type="button" class="crop-tag" id="activityWaterTaskBtn">
                    <span class="crop-tag-e">💧</span>
                    <span class="crop-tag-t" id="activityWaterTaskNow">Irrigate</span>
                    <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </button>
                {{-- The select stays as the value store the save path reads. --}}
                <select id="activityWaterTask" class="form-select hidden" aria-hidden="true" tabindex="-1">
                    @foreach ($waterTasks as $slug => $label)
                        <option value="{{ $slug }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div id="activityServicePriceWrap" class="hidden">
                <label class="form-label" for="activityServicePrice">Service price ({{ \App\Support\Region::symbol() }})</label>
                <input type="number" id="activityServicePrice" class="form-input" min="0" step="any" placeholder="0.00" inputmode="decimal">
                <p class="form-hint">What you pay for this hired service.</p>
            </div>

            {{-- Priority stays on the worker checklist too: a crew day can be
                 the critical one of the week, and its length cannot — which is
                 why the field beside it is not offered there. --}}
            {{-- Two short answers, asked the way every other short answer on
                 this form is asked: a tag that says what was chosen and opens
                 a list. A native select on a phone is an operating-system
                 wheel that looks like nothing else here, and four options do
                 not need one. The selects stay, hidden, because everything
                 downstream — the save, the card's colour, the filters —
                 already reads them. --}}
            <div class="grid grid-cols-2 gap-3 keep-on-workers">
                <div>
                    <label class="form-label">Priority</label>
                    <button type="button" class="tt-open is-set" id="activityPriorityBtn" aria-haspopup="dialog">
                        <svg class="tt-open-ico" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 21V4m0 0h11l-1.5 3.5L15 11H4"/></svg>
                        <span class="tt-open-val" id="activityPriorityText">Medium</span>
                    </button>
                    <select id="activityPriority" class="hidden" tabindex="-1" aria-hidden="true">
                        <option value="critical">Critical</option>
                        <option value="high">High</option>
                        <option value="medium" selected>Medium</option>
                        <option value="low">Low</option>
                    </select>
                </div>
                <div class="js-time-required">
                    <label class="form-label">Time required</label>
                    <button type="button" class="tt-open is-set" id="activityTimeBtn" aria-haspopup="dialog">
                        <svg class="tt-open-ico" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="tt-open-val" id="activityTimeText">Half day</span>
                    </button>
                    <select id="activityTimeRequired" class="hidden" tabindex="-1" aria-hidden="true">
                        <option value="half" selected>Half day</option>
                        <option value="whole">Whole day</option>
                        <option value="n/a">No set time</option>
                    </select>
                </div>
            </div>

            {{-- What the task costs, and what its day then comes to — right
                 under the length, because the length is what moves it. Worked
                 out as the form is filled in (paintSheetCost), so half a day to
                 a whole one shows its price before Save. Shut on a payroll day
                 (its own total is in the checklist) and a reminder list. --}}
            <div class="act-cost is-off" id="activityCostSay" aria-live="polite" aria-hidden="true">
                <div class="act-cost-in">
                    <span class="act-cost-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8a2 2 0 012-2h12a2 2 0 012 2M3 8v9a2 2 0 002 2h13a2 2 0 002-2v-2M3 8h16a2 2 0 012 2v1h-4a2 2 0 100 4h4"/></svg></span>
                    <span class="act-cost-body">
                        <span class="act-cost-task"><b id="activityCostTask"></b> <span id="activityCostWhat"></span></span>
                        <span class="act-cost-day" id="activityCostDay"></span>
                    </span>
                </div>
            </div>

            <div class="day-zero-panel" id="activityDayZeroPanel">
                <label class="flex items-start gap-3 cursor-pointer select-none">
                    <input type="checkbox" id="activityIsDayZero" class="mt-1 w-5 h-5 rounded border-amber-400 text-amber-600 focus:ring-amber-300">
                    <span class="text-sm text-amber-900">
                        {{-- Both lines are rewritten in JS when the lots this
                             activity covers are standing trees: an orchard
                             keeps no day count, so day zero there is the Day
                             of Start rather than DAS 0. --}}
                        <strong>Mark this activity as Day 0</strong><br>
                        <span class="text-amber-800/80 day-zero-say">Its date becomes Day 0 for every lot it covers: DAS 0 on DAS and DAT lots, DAP 0 on DAP lots. If several activities are Day 0, the earliest date wins.</span>
                    </span>
                </label>
            </div>

            <div class="transplant-panel" id="activityTransplantPanel">
                <label class="flex items-start gap-3 cursor-pointer select-none">
                    <input type="checkbox" id="activityIsTransplant" class="mt-1 w-5 h-5 rounded border-green-400 text-green-600 focus:ring-green-300">
                    <span class="text-sm text-green-900">
                        <strong>Mark this activity as the transplant (DAT 0)</strong><br>
                        <span class="text-green-800/80">For transplanted crops like rice. Before this date, days count as DAS from sowing. From this date on, they count as DAT, starting again at 0.</span>
                    </span>
                </label>
            </div>

            {{-- Reminder checklist builder. One line per errand: what it is,
                 and — only if it involves money — whether ticking it costs or
                 earns, and how much. --}}
            <div id="activityRemindersPane" class="hidden">
                <span class="form-label">Reminders
                    <span class="text-gray-400 font-normal">(tick them on the day)</span>
                </span>
                <div id="reminderRows" class="rem-rows"></div>
                <button type="button" id="addReminderRow" class="btn btn-white btn-sm mt-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Add a reminder
                </button>
                <p class="form-hint">Money only counts once you tick the line. An expense adds to the cash to prepare. Income adds to the day's earnings.</p>
            </div>

            <div id="activityWorkersPane">
                <span class="form-label">Workers</span>
                <button type="button" class="crop-tag" id="activityWorkersBtn"
                    @unless ($tierWorkers) data-tier-lock="{{ $rungWorkers }}" data-lock-say="{{ \App\Support\Tier::say($rungWorkers, 'Workers come with {plan}. Track the crew, their days and their pay on every activity.') }}" @endunless>
                    <span class="crop-tag-e {{ $tierWorkers ? '' : 'tl-dim' }}">👷</span>
                    <span class="crop-tag-t is-none {{ $tierWorkers ? '' : 'tl-dim' }}" id="activityWorkersNow">{{ $tierWorkers ? 'Nobody assigned' : 'Workers: ' . \App\Support\Tier::planName($rungWorkers) . ' plan' }}</span>
                    @unless ($tierWorkers)<span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></span>@endunless
                    <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </button>
                {{-- Who is on this, for how much of the day, and at what rate.
                     It appears once someone is picked: an empty checklist is
                     just a heading in the way. --}}
                <div id="workerPayPanel" class="hidden mt-2 rounded-xl border border-gray-200 overflow-hidden">
                    <div class="flex items-center justify-between px-3 py-2 bg-gray-50">
                        <span class="text-xs font-bold text-gray-500 uppercase">Who will work on this</span>
                        <span class="text-sm font-bold text-gray-800" id="workerPayTotal">{{ \App\Support\Region::symbol() }}0.00</span>
                    </div>
                    <div id="workerPayRows" class="p-2 space-y-1.5"></div>
                </div>
                {{-- Two questions about the roster, asked where the roster is.
                     They only appear once somebody is on the task, because
                     neither means anything about an empty list. --}}
                <div id="workerChecklistPane" class="hidden mt-2 space-y-2">
                    <label for="actWorkerChecklist" class="flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-3 cursor-pointer select-none">
                        <input type="checkbox" id="actWorkerChecklist" class="w-5 h-5 rounded border-gray-300 mt-0.5 shrink-0">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-900">Keep a worker checklist</span>
                            <span class="block text-xs text-gray-500">The card shows the list. Tick a name to record that they worked and count their pay.</span>
                        </span>
                    </label>
                    <label for="actWorkerSelfCheck" class="flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-3 cursor-pointer select-none">
                        <input type="checkbox" id="actWorkerSelfCheck" class="w-5 h-5 rounded border-gray-300 mt-0.5 shrink-0">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-900">Let workers tick their own name</span>
                            <span class="block text-xs text-gray-500">Workers with a login can tick their own name here, and no one else's.</span>
                        </span>
                    </label>
                </div>
                {{-- Part of the pay goes to the bale (2026-12-24). Shown by board.js beside each worker on the task who
                     owes on the Bale Record; the owner's alone, so a worker's sheet never draws it. --}}
                @unless (\App\Support\WorkerContext::inWorkerContext())
                <div id="activityBalePane" class="act-bale hidden">
                    <div class="act-bale-head">
                        <span class="act-bale-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="12" rx="2.5" fill="currentColor" fill-opacity=".18"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5v5M18 9.5v5"/></svg></span>
                        <span class="act-bale-t"><b>Part of their pay goes to their bale</b><i>How much of this task's pay pays back what they borrowed. It counts as paid once the task is marked done.</i></span>
                    </div>
                    <div id="activityBaleRows" class="act-bale-rows"></div>
                </div>
                @endunless
                {{-- A worker added here is the same worker the Workers
                     module adds. Skills and notes were the two things this
                     form left out, and skills are not decoration: they are
                     what the board reads to say who is right for a job. An
                     email is asked for plainly rather than as an afterthought,
                     because without one this person cannot be sent the day's
                     work — which is the first thing somebody tries after
                     adding them. --}}
            </div>

            <div class="keep-on-workers">
                <div class="mb-1.5">
                    <label class="form-label mb-0!" for="activityDescription">Description</label>
                </div>
                <div class="sm-quill-wrap" id="activityDescriptionWrap">
                    <div class="quill-host-wrap"><div id="activityDescription"></div></div>
                    <textarea id="activityDescriptionSource" class="form-textarea quill-source font-mono text-xs" rows="8" placeholder="Raw HTML…"></textarea>
                </div>
            </div>

            {{-- Materials & Items — same dashed quick-add pattern as lots and
                 workers. Items are free-form: name + price + quantity + unit,
                 with names/prices remembered per schedule (datalists).

                 Hidden, not absent, for a worker without the Inventory pen:
                 the JS keeps its handles either way, and the server ignores
                 item payloads from a hand this section was closed to. --}}
            <div id="activityItemsSection" @unless(\App\Support\WorkerContext::canWriteModule('inventory')) hidden @endunless>
                <span class="form-label"><span id="itemsSectionLabel" class="{{ $tierInventory ? '' : 'tl-dim' }}">Materials &amp; items</span> <span class="text-gray-400 font-normal">(optional)</span>
                    @unless ($tierInventory)<span class="tl-lock ml-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></span>@endunless</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <div id="itemsContainer" class="contents"></div>
                    {{-- On a plan without the Inventory the button stays and opens the upgrade sheet. --}}
                    <button type="button" id="itemsToggleBtn" class="chip chip-dashed {{ $tierInventory ? '' : 'tl-dim' }}" aria-expanded="false" data-chip-manual
                        @unless ($tierInventory) data-tier-lock="{{ $rungInventory }}" data-lock-say="{{ \App\Support\Tier::say($rungInventory, 'The Inventory comes with {plan}. Track your stock and what each activity uses.') }}" @endunless>
                        <span id="itemsToggleLabel">+ Add item</span>
                    </button>
                </div>
                <p id="itemsContainerEmpty" class="text-xs text-gray-400 mt-1.5">No items added yet.</p>

                {{-- The fold animates (grid-rows trick); the panel inside
                     keeps its chrome, so nothing shows as a collapsed sliver.
                     Visibility rides the transition so a shut panel is not
                     tabbed into. --}}
                <div class="ipp-fold is-shut" id="itemPanelFold">
                <div class="ipp-clip">
                <div id="itemPickerPanel" class="mt-2 p-3 rounded-xl border border-dashed border-gray-300 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">New item</span>
                        <button type="button" class="btn-ghost rounded-full w-7 h-7 flex items-center justify-center text-gray-400 hover:text-gray-700 js-quick-form-close" data-form="itemPickerPanel" aria-label="Close">✕</button>
                    </div>

                    {{-- FROM THE SHED, OR JUST A NAME.
                         A line that names something on the inventory comes off
                         the count when this activity is ticked done; a line
                         that is only a name is a note to yourself and moves
                         nothing. The difference is worth making obvious, so it
                         is the first thing asked rather than a checkbox after
                         the fact. Hidden entirely when the shelf is empty —
                         a picker with nothing in it is a question with no
                         answers. --}}
                    <div id="itemStockWrap" class="hidden">
                        <label class="form-label text-xs! mb-1!">Take it from the inventory?</label>
                        {{-- The select holds the VALUE (everything downstream
                             reads it); the tag is its face, and the sheet its
                             list — the lot form's idiom. --}}
                        <select id="itemStockPick" class="hidden" aria-hidden="true" tabindex="-1">
                            <option value="">No, just list it on this activity</option>
                        </select>
                        <button type="button" class="crop-tag" id="itemStockBtn">
                            <span class="crop-tag-e" id="itemStockIcon">🎒</span>
                            <span class="crop-tag-t is-none" id="itemStockNow">No, just list it on this activity</span>
                            <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </button>
                        <p class="form-hint" id="itemStockHint"></p>
                    </div>

                    {{-- Hidden while a shed item is chosen above: the shelf
                         already named it, and a second name box invites a
                         second name. --}}
                    <div id="itemNameWrap">
                        <label class="form-label text-xs! mb-1!" for="itemNameInput">Item name</label>
                        <input type="text" id="itemNameInput" class="form-input bg-white!" list="itemNameList" maxlength="255" placeholder="e.g. Urea 46-0-0" autocomplete="off">
                        <datalist id="itemNameList"></datalist>
                    </div>
                    {{-- Against a shed item the price is a DECLARATION, not
                         a note: empty spends the stock already there at the
                         book's price; filled means a fresh purchase, logged
                         into the inventory at this price so old and new
                         stock keep their own costs. --}}
                    {{-- Side by side for a plain line; a shed line stacks
                         them (is-stock) — the quantity first on its own row,
                         then the price and its note behind a dashed rule as
                         their own little section, because there the price is
                         a purchase declaration, not just a number. --}}
                    <div class="grid grid-cols-2 gap-2" id="itemMoneyRow">
                        <div id="itemQtyCell">
                            <label class="form-label text-xs! mb-1!" for="itemQtyInput">Quantity</label>
                            <input type="number" id="itemQtyInput" class="form-input bg-white!" value="1" min="0" step="any" placeholder="1" inputmode="decimal">
                        </div>
                        <div id="itemPriceCell">
                            <label class="form-label text-xs! mb-1!" for="itemPriceInput" id="itemPriceLabel">Price ({{ \App\Support\Region::symbol() }})</label>
                            <input type="number" id="itemPriceInput" class="form-input bg-white!" list="itemPriceList" min="0" step="any" placeholder="0.00" inputmode="decimal">
                            <datalist id="itemPriceList"></datalist>
                            <p class="form-hint hidden" id="itemBuyHint">Leave it empty to use stock you already have. Enter a price to record a <b>new purchase</b> at that price. Old and new stock keep their own costs.</p>
                        </div>
                    </div>
                    <p class="hidden text-xs font-bold" id="itemShortWarn" style="color:#b45309"></p>
                    <div>
                        <span class="form-label text-xs! mb-1!">Unit <span class="text-red-500">*</span></span>
                        {{-- One tag, two sheets behind it: a shed line opens
                             the item's kin (units the tick can convert), a
                             plain line opens the whole catalogue. The hidden
                             input and select are the value stores. --}}
                        <input type="text" id="itemUnitInput" class="hidden" aria-hidden="true" tabindex="-1" maxlength="30">
                        <select id="itemUnitSelect" class="hidden" aria-hidden="true" tabindex="-1" aria-label="Unit"></select>
                        <button type="button" class="crop-tag" id="itemUnitBtn">
                            <span class="crop-tag-e">⚖️</span>
                            <span class="crop-tag-t is-none" id="itemUnitNow">Pick a unit</span>
                            <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </button>
                    </div>
                    {{-- The "also add it to the inventory" tick is gone (the
                         owner's call, 2026-09-15): a material bought for
                         this work is bought here, and the shed is stocked
                         from the day menu or the Inventory module. The JS
                         still reads the box null-safely, so an old form
                         without it simply never marks a line to-shed. --}}
                    <button type="button" id="addItemBtn" class="btn btn-primary btn-sm w-full">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add to list
                    </button>
                </div>
                </div>
                </div>{{-- /.ipp-fold --}}
            </div>

            {{-- Reference files — at the bottom, multiple allowed.

                 Two headings, because a photo and a clip answer different
                 questions: "this is the pest" and "this is how you do it".
                 One button each, because the three ways of getting there
                 belong inside the sheet that follows, not on this form. --}}
            {{-- Each attachment kind asks the tool that makes it, the same
                 question the day menu and the note editor ask. --}}
            @php
                $actMayShoot = \App\Support\WorkerContext::canWriteModule('camera');
                $actMayFilm = \App\Support\WorkerContext::canWriteModule('video');
                $actMaySpeak = \App\Support\WorkerContext::canWriteModule('voice');
            @endphp
            <div id="activityImagesSection">
                @if ($actMayShoot)
                <span class="form-label">Photos <span class="text-gray-400 font-normal">(optional, up to 8 MB each)</span></span>
                <div id="activityImagesGrid" class="grid grid-cols-3 sm:grid-cols-4 gap-2 mb-2"></div>
                <button type="button" id="activityImageUploadBtn" class="btn btn-white w-full">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span id="activityImageUploadLabel">Add photos</span>
                </button>
                @endif

                @if ($actMayFilm)
                <span class="form-label mt-4">Videos <span class="text-gray-400 font-normal">(optional, up to 100 MB each)</span></span>
                <div id="activityVideosGrid" class="grid grid-cols-3 sm:grid-cols-4 gap-2 mb-2"></div>
                <button type="button" id="activityVideoUploadBtn" class="btn btn-white w-full">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    <span id="activityVideoUploadLabel">Add videos</span>
                </button>
                @endif

                @if ($actMaySpeak)
                {{-- Spoken instructions ride with the task the same way a
                     photo does: tap, talk, tap to stop, and the clip joins
                     the activity's attachments. --}}
                <span class="form-label mt-4">Voice notes <span class="text-gray-400 font-normal">(optional)</span></span>
                <div id="activityVoiceGrid" class="act-voice-rows mb-2"></div>
                <button type="button" id="activityVoiceBtn" class="btn btn-white w-full">
                    <img src="{{ asset('images/voice-recorder.png') }}" alt="" style="width:1.1rem;height:1.1rem;object-fit:contain">
                    <span id="activityVoiceLabel">Record a voice note</span>
                </button>
                @endif
            </div>

            {{-- Tags: a word or two tied to this activity, findable later in
                 the Tags module and the board's filters. --}}
            <div class="tp-mount" id="activityTagsMount" data-tags data-tags-kind="activity"></div>
        </div>
    </div>
    {{-- No Cancel. The ✕ in the header and the tap outside both already
         close this sheet, and a third way to leave was taking half the width
         of the one way to finish. --}}
    <div class="sheet-footer">
        {{-- The sheet itself refuses to open for a viewer; if it is ever reached
             another way, the Save is the last door and it is shut too. --}}
        <button type="button" id="saveActivityBtn" class="btn btn-primary w-full{{ $sheetLock }}"
                @disabled(! $mayEdit) @if (! $mayEdit) title="{{ $whyNoEdit }}" @endif>Save Activity</button>
    </div>
</div>

{{-- Who is on this task. The chips and the quick-add form moved here
     whole, so every listener they had still finds them. --}}
<div class="sheet hidden" id="activityWorkersSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Workers on this task</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">×</button>
    </div>
    <div class="sheet-body">
        <p class="form-hint mt-0 mb-2">Pick no one to leave this task unassigned.</p>
                <div id="activityWorkersContainer" class="flex flex-wrap gap-2">
                    @foreach ($schedule->workers as $w)
                        <button type="button" class="chip worker-chip" data-worker-id="{{ $w->id }}" aria-pressed="false">
                            {{ $w->workerName }}
                        </button>
                    @endforeach
                    {{-- The roster is the owner's: WorkerController refuses a worker, so the chip is not drawn. --}}
                    @unless (\App\Support\WorkerContext::inWorkerContext())
                    <button type="button" class="chip chip-dashed" id="quickAddWorkerBtn" data-chip-manual>+ New worker</button>
                    @endunless
                    {{-- The farm's own roster (Global Workers, 2026-10-12), for the owner. --}}
                    @if ((int) $schedule->anisystemUserId === (int) auth()->id() && ! \App\Support\WorkerContext::inWorkerContext())
                        <button type="button" class="chip chip-dashed" id="quickRosterBtn" data-chip-manual>+ From my workers</button>
                    @endif
                </div>
                <div id="quickRosterForm" class="hidden mt-2 p-3 rounded-xl border border-dashed border-gray-300 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">From my workers</span>
                        <button type="button" class="btn-ghost rounded-full w-7 h-7 flex items-center justify-center text-gray-400 hover:text-gray-700 js-quick-form-close" data-form="quickRosterForm" aria-label="Close">✕</button>
                    </div>
                    <p class="text-xs text-gray-500">People from your other seasons. A tap adds them to this season with their pay, skills and weekdays off, and puts them on this task.</p>
                    <div id="qrList" class="flex flex-wrap gap-2"></div>
                </div>
                <div id="quickAddWorkerForm" class="hidden mt-2 p-3 rounded-xl border border-dashed border-gray-300 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">New worker</span>
                        <button type="button" class="btn-ghost rounded-full w-7 h-7 flex items-center justify-center text-gray-400 hover:text-gray-700 js-quick-form-close" data-form="quickAddWorkerForm" aria-label="Close">✕</button>
                    </div>

                    <input type="text" id="qawName" class="form-input bg-white!" placeholder="Worker name *" maxlength="255">

                    <div class="grid grid-cols-2 gap-2">
                        <input type="email" id="qawEmail" class="form-input bg-white!" placeholder="Email (to send the day's work)" maxlength="255">
                        <input type="tel" id="qawPhone" class="form-input bg-white!" placeholder="Phone (optional)" maxlength="32">
                    </div>

                    <div>
                        <label class="form-label text-xs! mb-1!" for="qawRate">Rate per half day ({{ \App\Support\Region::symbol() }})</label>
                        <input type="number" id="qawRate" class="form-input bg-white!" placeholder="0.00" min="0" step="0.01" inputmode="decimal">
                    </div>

                    <div>
                        <span class="form-label text-xs! mb-1!">Skills</span>
                        <div id="qawSkills" data-chip-group class="flex flex-wrap gap-2">
                            @foreach (\App\Models\AsScheduleWorker::SKILLS as $slug => $label)
                                <button type="button" class="chip" data-value="{{ $slug }}">{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>

                    <textarea id="qawNotes" rows="2" maxlength="2000" class="form-textarea bg-white!" placeholder="Notes (optional)"></textarea>

                    <button type="button" id="qawSave" class="btn btn-primary btn-sm w-full">Add worker</button>
                </div>
    </div>
</div>

{{-- Which water errand an irrigation task is. --}}
<div class="sheet hidden" id="waterTaskSheet" style="--sheet-width:22rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Water task</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">×</button>
    </div>
    <div class="sheet-body dt-rows" id="waterTaskList">
        @foreach ($waterTasks as $slug => $label)
            <button type="button" class="dt-row" data-water-task="{{ $slug }}">
                <span class="dt-row-e">💧</span>
                <span class="dt-row-body"><b>{{ $label }}</b></span>
                <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </button>
        @endforeach
    </div>
</div>

{{-- Whether one reminder line moves money, and which way. --}}
<div class="sheet hidden" id="remKindSheet" style="--sheet-width:22rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Money on this line?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">×</button>
    </div>
    <div class="sheet-body dt-rows" id="remKindList">
        <button type="button" class="dt-row" data-rem-kind="none">
            <span class="dt-row-e">🛇</span>
            <span class="dt-row-body"><b>No money involved</b><i>Just a thing to remember</i></span>
            <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button type="button" class="dt-row" data-rem-kind="expense">
            <span class="dt-row-e">💸</span>
            <span class="dt-row-body"><b>Costs money</b><i>Spends on the day it is ticked</i></span>
            <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button type="button" class="dt-row" data-rem-kind="income">
            <span class="dt-row-e">💰</span>
            <span class="dt-row-body"><b>Brings money in</b><i>Earns on the day it is ticked</i></span>
            <svg class="dt-row-tick" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        </button>
    </div>
</div>

{{-- ============================ MOBILE CARD ACTION MENU ============================ --}}
{{-- Module switcher — opened by the toolbar hamburger. Rows are handled by the
     SPA engine, which fetches the module as a partial and injects it. --}}
<div class="sheet hidden" id="modulesSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Modules</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body space-y-1">
        @php
            // Rows whose icon is a drawn picture — the twin of the hub's
            // $modulePics, kept in step by hand.
            $modNavPics = [
                'activities' => 'thunder.png',
                'settings' => 'gear.png',
                'lots' => 'treasure-map.png',
                'workers' => 'tractor.png',
                'bale' => 'icons/bale.svg',
                'inventory' => 'sack.png',
                'documentation' => 'document.png',
                'post-harvest' => 'pencil.png',
                'tags' => 'label.png',
                'notes' => 'sticky-note.png',
                'weather' => 'weather.png',
                'growth' => 'plant.png',
                'gallery' => 'gallery.png',
                'maps' => 'location-marker.png',
                'draw' => 'writting.png',
                'reports' => 'pie-chart.png',
            ];
            $modNav = [
                ['activities', 'Activities', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
                ['settings', 'Settings', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
                ['lots', 'Lots', 'M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2'],
                ['workers', 'Workers', 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4z'],
                ['bale', 'Bale Record', 'M3 7h18v10H3zM12 9.5a2.5 2.5 0 100 5 2.5 2.5 0 000-5z'],
                ['inventory', 'Inventory', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                ['documentation', 'Documentation', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['post-harvest', 'Observations', 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z'],
                ['notes', 'Notes', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['tags', 'Tags', 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-5 5a2 2 0 01-2.828 0l-7-7A2 2 0 013 11V5a2 2 0 012-2h2z'],
                ['gallery', 'Gallery', 'M4 6a2 2 0 012-2h5l2 2h5a2 2 0 012 2v9a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM8 14l2.5-3 2 2.5L15 10l3 4'],
                // Maps and Draw are pages of their own (/app/maps, /app/draw),
                // opened for this season: links, not panes of the shell.
                ['maps', 'Maps', 'M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2'],
                ['draw', 'Draw', 'M15.232 5.232l3.536 3.536M9 13l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 16.536 8 18l1-4.464z'],
                ['growth', 'Growth Stages', 'M12 21c0-4 1-7 4-9M12 21c0-5-2-8-6-9m6 9V8m0 0c0-2.5 1.5-4 4-4 0 2.5-1.5 4-4 4zm0 0C12 5.5 10.5 4 6.5 4c0 2.5 1.5 4 5.5 4z'],
                ['weather', 'Weather', 'M3 15a4 4 0 004 4h9a5 5 0 10-.9-9.95A5.5 5.5 0 006.5 8 4.5 4.5 0 003 15z'],
                ['reports', 'Reports', 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055zM20.488 9H15V3.512A9.025 9.025 0 0120.488 9z'],
                ['ai', 'Chat Anee', 'M12 3v2m0 0a7 7 0 017 7v3a3 3 0 01-3 3H8a3 3 0 01-3-3v-3a7 7 0 017-7zM9 12h.01M15 12h.01M9.5 17h5'],
            ];
            // Filtered by the same doors the shell's MODULES table answers,
            // permission by permission: a row pointing at a module the table
            // dropped opens onto nothing at all, and a row for a module the
            // owner granted must not vanish just because the visitor is a
            // worker.
            $navDoor = [
                'workers' => ! $isWorker,
                'bale' => ! $isWorker,
                'documentation' => ! $isWorker,
                'post-harvest' => $may('observations'),
                'inventory' => $may('inventory'),
                'tags' => $may('activities'),
                'notes' => $may('notes'),
                'maps' => $may('maps'),
                'draw' => $may('draw'),
                'reports' => $may('reports'),
                'ai' => $may('ai'),
            ];
            $modNav = array_values(array_filter($modNav, fn ($m) => $navDoor[$m[0]] ?? true));
        @endphp
        <a href="{{ route('sm.index') }}" class="w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-500 hover:bg-gray-50">
            <span class="w-9 h-9 rounded-xl bg-gray-100 text-gray-500 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </span>
            All seasons
        </a>
        @php
            $tierShut = fn (string $k) => in_array($k, ['workers', 'inventory', 'maps'], true) && ! \App\Support\Tier::scheduleCan($schedule, $k);
            $navHref = fn (string $k) => match ($k) {
                'maps' => route('maps.page', ['season' => $schedule->id]),
                'draw' => route('draw.page', ['season' => $schedule->id]),
                default => null,
            };
            $navSay = fn (string $k) => match ($k) {
                'workers' => 'Workers come with {plan}. Track the crew, their days and their pay on every activity.',
                'maps' => 'Maps come with {plan}. Draw your fields, measure them and pin your lots.',
                default => 'The Inventory comes with {plan}. Track your stock and what each activity uses.',
            };
        @endphp
        @foreach ($modNav as [$key, $label, $icon])
            {{-- A module the farm's plan lacks keeps its row, locked: the tap
                 opens the upgrade sheet instead of the module. --}}
            {{-- A page of its own is a plain link (module-nav-go, not
                 module-nav-row, so the shell does not try to swap it in). --}}
            @php $rowTag = $navHref($key) ? 'a' : 'button'; @endphp
            <{{ $rowTag }} @if ($navHref($key)) href="{{ $navHref($key) }}" @unless ($tierShut($key)) data-nav-loader @endunless class="module-nav-go @else type="button" class="module-nav-row @endif w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50"
                    data-module="{{ $key }}"
                    @if ($tierShut($key)) data-tier-lock="{{ \App\Support\Tier::scheduleUnlocksAt($schedule, $key) }}" data-lock-say="{{ \App\Support\Tier::say(\App\Support\Tier::scheduleUnlocksAt($schedule, $key), $navSay($key)) }}" @endif>
                <span class="w-9 h-9 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center shrink-0">
                    @if ($key === 'ai')
                        <img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt="" class="w-6 h-6 rounded-full object-cover">
                    @elseif (isset($modNavPics[$key]))
                        <img src="{{ asset('images/' . $modNavPics[$key]) }}" alt="" class="w-5 h-5 object-contain">
                    @else
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    @endif
                </span>
                <span class="grow {{ $tierShut($key) ? 'tl-dim' : '' }}">{{ $label }}</span>
                @if ($tierShut($key))<span class="tl-lock"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg></span>@endif
                <svg class="w-4 h-4 text-gray-300 module-nav-check hidden" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </{{ $rowTag }}>
        @endforeach
    </div>
</div>

{{-- Which shed line an activity item spends from — the stock picker's list. --}}
<div class="sheet hidden" id="itemStockSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Take it from the inventory?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dt-rows" id="itemStockList"></div>
</div>

{{-- Every unit the house knows — for plain lines that spend nothing. --}}
<div class="sheet hidden" id="itemUnitAllSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Measured in what?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dt-rows" id="itemUnitAllList">
        @foreach (\App\Models\AsInventoryItem::UNITS as $uk => $u)
            @php $usays = \App\Models\AsInventoryItem::unitSays($uk, false); @endphp
            <button type="button" class="dt-row" data-unit-all="{{ $usays }}">
                <span class="dt-row-e">⚖️</span>
                <span class="dt-row-body"><b>{{ $usays }}</b>@if (!empty($u['long']))<i>{{ $u['long'] }}</i>@endif</span>
            </button>
        @endforeach
    </div>
</div>

{{-- The unit a shed line is measured in — only units its book can convert. --}}
<div class="sheet hidden" id="itemUnitSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Measured in what?</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dt-rows" id="itemUnitList2"></div>
</div>

{{-- Tools menu: one sheet holding the toolbar actions (Drafts, Report, Search,
     Calendar, Weather, …). Each row forwards to the real button, so every
     handler is reused. Opens on every screen size. --}}
{{-- What the board shows (phones): both day filters behind one eye button,
     so the toolbar carries one control instead of two toggles. Rows forward
     to the real toolbar buttons and the sheet stays open, so you can set both
     and watch the board change behind it. --}}
{{-- What the crop is doing, and what it wants, on one day. Opened from the
     plant pill in a day header and from Tools. --}}
<div class="sheet sheet-full hidden" id="growthStageSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <div class="min-w-0">
            <h3 class="sheet-title">Growth stage</h3>
            <p class="text-xs text-gray-500" id="growthStageDate"></p>
        </div>
        <button type="button" id="gsFoldAll" class="btn btn-white btn-sm shrink-0 mr-1">Collapse all</button>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body" id="growthStageList" style="padding-bottom:1rem"></div>
</div>
{{-- Realign by Anee: the sheets and the block the lots above carry. --}}
@include('sm.partials.growth-realign', ['schedule' => $schedule])

<div class="sheet hidden" id="viewFilterSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">What the board shows</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        {{-- The board's whole shape, first: list or month grid. Lived in the
             Tools menu, where "Calendar" next to Drafts and Weather read as
             a place rather than a way of seeing — this sheet is exactly the
             "how do I see the board" question. The name is the view a tap
             switches TO, mirrored from the real toolbar toggle by paint(). --}}
        <button type="button" class="view-filter-row" data-view-filter="view">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name" id="vfViewName">Calendar view</span>
                <span class="vf-sub" id="vfViewSub">See the days on a month grid</span>
            </span>
            <span class="vf-go">Switch</span>
        </button>
        <button type="button" class="view-filter-row" data-view-filter="empty">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name">Empty dates</span>
                <span class="vf-sub">Days with nothing scheduled</span>
            </span>
            <span class="vf-state" id="vfEmptyState">Shown</span>
        </button>
        <button type="button" class="view-filter-row" data-view-filter="done">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name">Finished days</span>
                <span class="vf-sub">Days where every activity is done</span>
            </span>
            <span class="vf-state" id="vfDoneState">Shown</span>
        </button>
        {{-- Only worth offering when something is actually hidden; the JS
             folds this row away when the count is zero. --}}
        <button type="button" class="view-filter-row is-gone" data-view-filter="hidden" id="vfHiddenRow">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name">Hidden activities</span>
                <span class="vf-sub" id="vfHiddenSub">Kept out of prints and exports</span>
            </span>
            <span class="vf-state is-off" id="vfHiddenState">Hidden</span>
        </button>
        {{-- The anchors the whole calendar counts from. Seeing them alone
             answers "where does this schedule actually start?" without
             scrolling the board looking for a badge. --}}
        <button type="button" class="view-filter-row" data-view-filter="dayzero">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4L4.2 8.7l5.4-.8L12 3z"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name">Day 0 activities only</span>
                <span class="vf-sub" id="vfDayZeroSub">The DAS 0, DAP 0 and DAT 0 days</span>
            </span>
            <span class="vf-state is-off" id="vfDayZeroState">Off</span>
        </button>
        <button type="button" class="view-filter-row" data-view-filter="contract">
            <span class="vf-ico">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 11l7-7 7 7M5 19l7-7 7 7"/></svg>
            </span>
            <span class="grow min-w-0">
                <span class="vf-name">Collapse all</span>
                <span class="vf-sub">Close every day and card</span>
            </span>
            <span class="vf-go">Fold</span>
        </button>
    </div>
</div>

{{-- Plan versions (phones): pick one or start a new one; rows forward to
     the real chips in #versionStrip so all the existing logic runs. --}}
<div class="sheet hidden" id="versionsSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Plan versions</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body" id="versionsSheetList" style="padding-bottom:1rem"></div>
</div>

{{-- THE MIRROR — the whole plan held up to be read.

     Its purpose is a question the working board answers badly: "is that one
     done?" To ask it there you re-filter, un-hide, unfold, look, and then put
     all three back the way they were. Here every day and every activity is
     already showing — hidden ones included, done ones ticked — and nothing
     can be changed, so nothing has to be put back.

     The list is built from the board's own DOM rather than fetched again, so
     what it shows is exactly what the board holds, down to the lot tags and
     the day numbers. Everything that acts is stripped out of the copy, and a
     capture-phase listener stops any click reaching the delegated handlers
     underneath (see the mirror block in activities.blade.php). --}}
<div class="mirror-panel" id="mirrorPanel" hidden aria-hidden="true">
    <div class="mir-bar">
        <div class="min-w-0">
            <h2 class="mir-title">Mirror view</h2>
            <p class="mir-sub" id="mirrorCount">Every activity, for reading only</p>
        </div>
        <button type="button" class="mir-x" id="mirrorCloseBtn" aria-label="Close the mirror">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    {{-- One card for the asking, folded away until it is wanted. Open, it is
         every way of narrowing the plan; shut, it is one line saying what is
         currently being asked, so the answer gets the screen. --}}
    <div class="mir-find is-shut" id="mirrorFind">
        <button type="button" class="mir-find-head" id="mirrorFindHead" aria-expanded="false" aria-controls="mirrorFindBody">
            <svg class="mir-find-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
            <span class="mir-find-say" id="mirrorFindSay">Search &amp; filters</span>
            <span class="mir-find-n hidden" id="mirrorFindN">1</span>
            <svg class="mir-find-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
        </button>
        <div class="mir-find-body" id="mirrorFindBody">
            {{-- The padding lives on this inner wrapper rather than on the
                 fields: a .form-input is width:100%, and 100% of the card
                 PLUS a margin either side is wider than the card. --}}
            <div class="mir-find-in"><div class="mir-find-pad">
                {{-- Three sections, because they are three different acts:
                     FIND something, NARROW what came back, then MOVE about in
                     it. Run together they read as one long form of unrelated
                     controls, which is how a search card stops being used. --}}
                <div class="mir-sec">
                    <p class="mir-sec-h">Find</p>
                    {{-- Three ways to ask, because there are three ways people
                         remember a job: what it is called, the day it falls
                         on, or how far into the crop it is. --}}
                    <div class="mir-modes" role="tablist" aria-label="Search by">
                        <button type="button" class="mir-mode is-on" data-mir-mode="all">All</button>
                        <button type="button" class="mir-mode" data-mir-mode="text">Text</button>
                        <button type="button" class="mir-mode" data-mir-mode="date">Date</button>
                        <button type="button" class="mir-mode" data-mir-mode="day">Day no.</button>
                    </div>
                    <input type="search" id="mirrorQuery" class="form-input mir-input hidden"
                           placeholder="Search activities, lots or items…" autocomplete="off">
                    {{-- A range rather than a single day: "that week" and
                         "since transplanting" are the questions actually asked
                         of a plan. Either end may be left open — a start alone
                         means "from then on", an end alone "up to then".

                         Each end is a tag that summons the calendar rather
                         than a field sitting open: two date fields side by
                         side dominate a card that is mostly tags, and say
                         "type something" when the answer is always picked. --}}
                    <div class="mir-range mir-input hidden" id="mirrorRange">
                        <button type="button" class="mir-datebtn" id="mirrorFromBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span class="mir-datebtn-t" id="mirrorFromT">From</span>
                        </button>
                        <span class="mir-range-to" aria-hidden="true">→</span>
                        <button type="button" class="mir-datebtn" id="mirrorToBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span class="mir-datebtn-t" id="mirrorToT">To</span>
                        </button>
                        <button type="button" class="mir-datex hidden" id="mirrorDateClear" aria-label="Clear the dates">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                        </button>
                        {{-- The real fields, kept out of sight. The tags call
                             showPicker() on them, so the calendar is the
                             browser's own — the one the phone already knows. --}}
                        <input type="date" id="mirrorFrom" class="mir-datehide" aria-label="From date" tabindex="-1">
                        <input type="date" id="mirrorTo" class="mir-datehide" aria-label="To date" tabindex="-1">
                    </div>
                </div>

                <div class="mir-sec">
                    <p class="mir-sec-h">Filter</p>
                    {{-- Lot and activity type both narrow whatever else is
                         being asked rather than replacing it — "herbicide, on
                         Apartado 1" is one question, not two. Each is a tag
                         that opens its own picker: a farm can run a dozen lots
                         and a plan a dozen types, and two dozen tags laid out
                         here would bury the card they were meant to fit in. --}}
                    <div class="mir-picks">
                        <button type="button" class="mir-pickbtn" id="mirrorLotsBtn" data-pick="lots">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2"/></svg>
                            <span class="mir-pickbtn-t">Every lot</span>
                        </button>
                        <button type="button" class="mir-pickbtn" id="mirrorTypesBtn" data-pick="types">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a2 2 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 10V5a2 2 0 012-2z"/></svg>
                            <span class="mir-pickbtn-t">Activity type</span>
                        </button>
                        <button type="button" class="mir-pickbtn" id="mirrorTagsBtn" data-pick="tags">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-5 5a2 2 0 01-2.828 0l-7-7A2 2 0 013 11V5a2 2 0 012-2h2z"/></svg>
                            <span class="mir-pickbtn-t">Tags</span>
                        </button>
                    </div>
                </div>

                <div class="mir-sec">
                    <p class="mir-sec-h">View</p>
                    <div class="mir-tools">
                        <button type="button" class="mir-tool" id="mirrorTodayBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-5-5m5 5l5-5M5 20h14"/></svg>
                            Today
                        </button>
                        <button type="button" class="mir-tool" id="mirrorFoldBtn" data-folded="0">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 11l7-7 7 7M5 19l7-7 7 7"/></svg>
                            <span id="mirrorFoldLabel">Collapse all</span>
                        </button>
                        {{-- What a stretch of days costs used to be a button
                             here. It is asked at the day's own money now, the
                             way it is on the board: tap the figure and the
                             chooser offers that day's longhand or a range
                             starting there. A tool that duplicates a thing
                             already sitting in the content is a tool people
                             have to be told about. --}}
                    </div>
                </div>
            </div></div>
        </div>
    </div>
    {{-- Copying a long season takes a moment; an empty screen reads as
         broken, so the wait says it is working. --}}
    <div class="mir-load" id="mirrorLoad" role="status" aria-label="Loading the plan"><i></i><i></i><i></i></div>
    <div class="mir-body" id="mirrorBody"></div>
    <p class="mir-none hidden" id="mirrorNone">Nothing matches that.</p>

    {{-- One picker, lent to whichever tag asked for it. Both lists are the
         same shape — a set of names, any number of them chosen — so they are
         the same box with a different title and a different set poured in. --}}
    <div class="mir-pick" id="mirrorPick" hidden aria-hidden="true">
        <div class="mir-pick-card" role="dialog" aria-modal="true" aria-labelledby="mirrorPickTitle">
            <div class="mir-pick-head">
                <h3 class="mir-pick-title" id="mirrorPickTitle">Lots</h3>
                <button type="button" class="mir-x" id="mirrorPickClose" aria-label="Close">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="mir-pick-body" id="mirrorPickBody"></div>
            <div class="mir-pick-foot">
                <button type="button" class="mir-tool" id="mirrorPickClear">Clear</button>
                <button type="button" class="mir-tool is-go" id="mirrorPickDone">Done</button>
            </div>
        </div>
    </div>
</div>

<div class="sheet hidden" id="activityActionsSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Tools</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body space-y-1">
        @php
            $actRows = [
                // The way back from a mistake, each on its own row. They used
                // to stand in the toolbar; they are the rarer answer, so the
                // board's daily controls have that space now.
                ['activityUndoBtn', 'Undo', 'M3 10h10a5 5 0 015 5v1m-15-6l4-4m-4 4l4 4', 'actUndoBadge', ''],
                ['activityRedoBtn', 'Redo', 'M21 10H11a5 5 0 00-5 5v1m15-6l-4-4m4 4l-4 4', 'actRedoBadge', ''],
                ['openDraftsBtn', 'Drafts', 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4', 'actDraftsBadge', ''],
                ['weatherBtn', 'Weather', 'M3 15a4 4 0 004 4h9a5 5 0 10-.9-9.95A5.5 5.5 0 006.5 8 4.5 4.5 0 003 15z', '', ''],
                // The same view the plant pill in a day header opens, for
                // today — so it can be reached without hunting for the day.
                ['growthStageBtn', 'Growth stage', 'M12 21c0-4 1-7 4-9M12 21c0-5-2-8-6-9m6 9V8m0 0c0-2.5 1.5-4 4-4 0 2.5-1.5 4-4 4zm0 0C12 5.5 10.5 4 6.5 4c0 2.5 1.5 4 5.5 4z', '', ''],
                ['openNotesBtn', 'Notes', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', '', ''],
                // Today's camera, without first finding today on the board.
                ['captureTodayPhotoBtn', 'Take a photo', 'M3 9a2 2 0 012-2h.93a2 2 0 001.66-.9l.82-1.2A2 2 0 0110.07 4h3.86a2 2 0 011.66.9l.82 1.2a2 2 0 001.66.9H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9zm12 4a3 3 0 11-6 0 3 3 0 016 0z', '', ''],
                ['recordTodayVideoBtn', 'Record a video', 'M15 10l4.55-2.28A1 1 0 0121 8.62v6.76a1 1 0 01-1.45.9L15 14M5 6h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z', '', ''],
                ['collabRoomBtn', 'Collab Room', 'M3 4h18M5 4v11a2 2 0 002 2h10a2 2 0 002-2V4M8 9h8M8 12h5M12 17v4m-3 0h6', '', ''],
                ['contractAllBtn', 'Collapse all', 'M5 11l7-7 7 7M5 19l7-7 7 7', '', ''],
                ['toggleHiddenBtn', 'Show hidden', 'M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21', '', 'actHiddenLabel'],
            ];
            // The AI chat bubble is hidden on phones (it covered the board), so
            // the menu is how it opens there. Forwarding to the bubble's own
            // launcher keeps a single open/close code path.
            if (\App\Models\AiSetting::current()?->isUsable() && $may('ai')) {
                $actRows[] = ['aiFloatFab', 'Chat Anee', 'M12 3v2m0 0a7 7 0 017 7v3a3 3 0 01-3 3H8a3 3 0 01-3-3v-3a7 7 0 017-7zM9 12h.01M15 12h.01M9.5 17h5', '', ''];
            }
            // Each row only forwards a click to a real toolbar button, and
            // those render per permission — a row left standing without its
            // button would be a tap that does nothing, which reads as a
            // broken menu rather than a closed door. So the rows follow the
            // same grants the buttons do.
            $toolDoor = [
                'captureTodayPhotoBtn' => $may('camera'),
                'recordTodayVideoBtn' => $may('video'),
                'openNotesBtn' => $may('notes'),
            ];
            $actRows = array_values(array_filter($actRows, fn ($r) => $toolDoor[$r[0]] ?? true));
            // The tools that have a drawn face elsewhere wear the same one
            // here; Undo/Redo/Drafts and the view toggles keep their glyphs.
            $actPics = [
                'openDraftsBtn' => 'card-index.png',
                'weatherBtn' => 'weather.png',
                'growthStageBtn' => 'plant.png',
                'openNotesBtn' => 'sticky-note.png',
                'captureTodayPhotoBtn' => 'camera.png',
                'recordTodayVideoBtn' => 'video-camera-b.png',
                'collabRoomBtn' => 'united.png',
            ];
        @endphp
        @foreach ($actRows as [$target, $label, $icon, $badgeId, $labelId])
            <button type="button" class="activity-action-row w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-40 disabled:pointer-events-none"
                    data-forward="{{ $target }}">
                <span class="w-9 h-9 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center shrink-0">
                    @if ($target === 'aiFloatFab')
                        <img src="{{ \App\Models\AiSetting::current()->faceUrl() }}" alt="" class="w-6 h-6 rounded-full object-cover">
                    @elseif (isset($actPics[$target]))
                        <img src="{{ asset('images/' . $actPics[$target]) }}" alt="" class="w-5 h-5 object-contain">
                    @else
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    @endif
                </span>
                <span class="grow"@if ($labelId) id="{{ $labelId }}"@endif>{{ $label }}</span>
                @if ($badgeId)
                    <span id="{{ $badgeId }}" class="badge badge-gray" style="display:none">0</span>
                @endif
            </button>
        @endforeach
    </div>
</div>

{{-- Day actions (phones): mirrors the desktop-only date-header buttons. Each row
     forwards to the real button so all existing handlers are reused as-is. --}}
<div class="sheet hidden" id="dayMenuSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="dayMenuTitle">This day</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    {{-- Writing on the day — a note, a photo, a clip, a drawing, a map — is
         exactly what "notes only" buys, so those rows follow $mayNote. Money,
         markers and moving the day are the plan, and follow $mayEdit. --}}
    <div class="sheet-body space-y-1">
        {{-- A picture of the day to send to a worker (day-image.js). A read: anybody who sees the day may keep it. --}}
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="save-image">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3.5" y="4" width="17" height="16" rx="2.5"/><circle cx="8.8" cy="9.2" r="1.6"/><path stroke-linecap="round" stroke-linejoin="round" d="M4 17l4.8-4.8a1.5 1.5 0 012.1 0L18 19.3M14 15.2l1.6-1.6a1.5 1.5 0 012.1 0l2.8 2.8"/></svg>
            Save as image
        </button>
        @if (! \App\Support\WorkerContext::activeGrant() || $mayNote)
        {{-- Telling people about a day is not writing on it. This row follows
             $mayEdit like the money rows do: speaking to the farm in its own
             name is the plan's business, not the notebook's. --}}
        @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="email-day" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            Email this day
        </button>
        @endif
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetNoteLock }}" data-action="date-note-btn" @disabled(! $mayNote) @if(! $mayNote) title="{{ $whyNoNote }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.5 20H7a2 2 0 01-2-2V5a2 2 0 012-2h6l4 4v3M9 8h3M9 12h3"/><path stroke-linecap="round" stroke-linejoin="round" d="M17 15v5m2.5-2.5h-5"/></svg>
            Add a note to this day
        </button>
        @endif
        {{-- The camera is the fastest note anyone writes. Standing in front of
             the thing you want to record, opening a note and hunting for an
             attach button is three steps too many — so the picture and the
             clip are offered where the day is, and become a note once they
             exist. --}}
        {{-- Each answers to the tool that makes it, the way the drawing and
             the map below answer to theirs. They were hidden from every
             worker by a blanket flag, so an owner could hand somebody the
             camera and they would never find it on the day they were
             standing in. --}}
        @php
            $mayShoot = \App\Support\WorkerContext::canWriteModule('camera');
            $mayFilm = \App\Support\WorkerContext::canWriteModule('video');
            $maySpeak = \App\Support\WorkerContext::canWriteModule('voice');
        @endphp
        @if ($mayShoot)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="capture-photo">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.66-.9l.82-1.2A2 2 0 0110.07 4h3.86a2 2 0 011.66.9l.82 1.2a2 2 0 001.66.9H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Take a photo
        </button>
        @endif
        @if ($mayFilm)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="record-video">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.55-2.28A1 1 0 0121 8.62v6.76a1 1 0 01-1.45.9L15 14M5 6h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z"/></svg>
            Record a video
        </button>
        @endif
        {{-- The spoken note: tap, talk, tap to stop — it lands on the day
             exactly the way a captured photo does. Its own switch: speaking
             is not filming, and a farm may want the one without the other. --}}
        @if ($maySpeak)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="record-voice">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15a3 3 0 003-3V6a3 3 0 10-6 0v6a3 3 0 003 3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-14 0M12 18v3m-3 0h6"/></svg>
            Record a voice note
        </button>
        @endif
        {{-- A drawing and a map are things a day has, like a note — not things
             buried inside the note editor, which is where they used to hide. --}}
        {{-- These two answer to the module each one belongs to, and to it
             alone. Drawing on a day is the Drawing module's act and pinning a
             map to one is the Maps module's; the day note they land in is the
             file cabinet, not a second permission to ask for. A worker handed
             the Drawing pen and no notebook was being shown a button their
             own permission had already opened, greyed out by somebody else's.
             The save follows the same rule — see the inline-note.save line in
             WorkerModuleAccess. --}}
        @php
            $mayDrawHere = \App\Support\WorkerContext::canWriteModule('draw');
            $mayMapHere = \App\Support\WorkerContext::canWriteModule('maps');
        @endphp
        @if ($mayDrawHere)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="add-drawing">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 20l4-1L20 7a2 2 0 00-3-3L5 16l-1 4zM14 6l4 4"/></svg>
            Add a drawing
        </button>
        @endif
        @if ($mayMapHere)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="add-map">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2"/></svg>
            Add a map
        </button>
        @endif
        {{-- THE SHED, FROM THE DAY IT HAPPENED ON.
             Most stock moves by an activity being ticked done. These two are
             for everything else: the bag opened without a task against it,
             and the delivery that arrived on a Tuesday. Logging them from the
             day means the date is already right, which is the part people get
             wrong when they come back to it on Friday.

             These doors follow the INVENTORY grant, not the worker flag: a
             worker handed the shed's pen may log a delivery from the day it
             arrived on, and one holding only the board's pen may not. --}}
        @if (\App\Support\WorkerContext::canWriteModule('inventory'))
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="iv-out" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            {{-- Spending is a box LEAVING: an arrow out of the shed. --}}
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4H6a2 2 0 00-2 2v12a2 2 0 002 2h5"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 8l4 4-4 4M20 12H10"/></svg>
            Use from inventory
        </button>
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="iv-in" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            {{-- Shelving is a box ARRIVING: an arrow into the shed, and the box
                 kept whole so the pair reads as one errand in two directions. --}}
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 4h5a2 2 0 012 2v12a2 2 0 01-2 2h-5"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 8l-4 4 4 4M4 12h10"/></svg>
            Add to inventory
        </button>
        @endif
        {{-- Money is its own pen (MoneyView, 2026-10-22): the board's pen says whether the day can change at all. --}}
        @if ((! \App\Support\WorkerContext::activeGrant() || $mayEdit) && \App\Support\MoneyView::writable())
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="day-expense-btn" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v10M14.4 9.4a2.3 2.3 0 00-2.4-1.3c-1.3.1-2.3.8-2.3 1.9s1 1.7 2.5 1.9 2.6.8 2.6 2-1.1 1.9-2.5 1.9a2.4 2.4 0 01-2.4-1.3"/></svg>
            Add extra expense
        </button>
        @endif
        {{-- Only shown for days the forecast store actually holds a reading
             for; the board hides it otherwise (see savedWeatherDates). --}}
        <button type="button" id="daySavedWxRow" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50 hidden" data-action="view-saved-weather">
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 15a4 4 0 004 4h9a5 5 0 10-.9-9.95A5.5 5.5 0 006.5 8 4.5 4.5 0 003 15z"/></svg>
            View saved weather
        </button>
        @if ((! \App\Support\WorkerContext::activeGrant() || $mayEdit) && \App\Support\MoneyView::writable())
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="add-income" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="2.5" y="7.5" width="19" height="11" rx="2"/>
                <circle cx="12" cy="13" r="2.4"/>
                <path stroke-linecap="round" d="M6 11.5v3M18 11.5v3"/>
            </svg>
            Add income
        </button>
        @endif
        @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="date-marker-btn" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>
            Resume here marker
        </button>
        @endif
        {{-- "Share this day" lived here too; sharing kept its own button on
             the day's header row, so the menu row was a second door. --}}
        @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="change-group-date-btn" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Move this day to a date
        </button>
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50{{ $sheetLock }}" data-action="move-group-das-btn" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
            Move this day to a day number
        </button>
        @endif
        {{-- Which days the workers see (WorkerDays). Every day has its own switch on the board; these say it for a
             run of days: nothing planned past here yet, planned up to here, or all of it. The owner's only. --}}
        @if (! \App\Support\WorkerContext::inWorkerContext())
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50" data-action="wk-from">
            <svg class="w-5 h-5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/><path stroke-linecap="round" d="M4.5 4.5l15 15"/></svg>
            Hide from workers from this day on
        </button>
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50 hidden" data-action="wk-upto" data-wk-any>
            <svg class="w-5 h-5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/></svg>
            Show to workers up to this day
        </button>
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50 hidden" data-action="wk-all" data-wk-any>
            <svg class="w-5 h-5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/></svg>
            Show every day to workers
        </button>
        @endif
        {{-- "Move this day to <day number>" lived here too. Moving a day by
             its date is the same move said in the way people actually think
             about it, and two doors to one action only invited the wrong
             one. --}}
        @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
        <button type="button" class="day-menu-action w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-red-600 hover:bg-red-50{{ $sheetLock }}" data-action="delete-group-date-btn" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>
            Delete all activities on this day
        </button>
        @endif
    </div>
</div>

{{-- What the forecast said for one day, as it was last saved. Read-only: it
     is the record a report or the AI technician would look back at. --}}
<div class="sheet hidden" id="savedWeatherSheet" style="--sheet-width:34rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="savedWeatherTitle">Saved weather</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body" id="savedWeatherBody">
        <p class="text-sm text-gray-500 text-center py-6">Loading…</p>
    </div>
</div>

{{-- Activity details (phones). Cards clamp their title and description to one
     line to stay scannable, so tapping one opens the whole thing here. The body
     is filled with a clone of the card itself, which keeps this in step with
     whatever a card shows without a third copy of that markup to maintain. --}}
<div class="sheet hidden" id="activityInfoSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="activityInfoTitle">Activity details</h3>
        <button type="button" class="icon-btn" data-sheet-close aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
    <div class="sheet-body activity-info-body" id="activityInfoBody"></div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Close</button>
        <button type="button" class="btn btn-primary" id="activityInfoEdit">Edit</button>
    </div>
</div>

<div class="sheet hidden" id="cardMenuSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        {{-- Not truncated: this sheet exists to act on one activity, so which
             one it is has to be legible. Two lines, then an ellipsis. --}}
        <h3 class="sheet-title card-menu-title" id="cardMenuTitle">Activity</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <div class="grid gap-1">
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="edit" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Edit</button>
            @endif
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="move" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Move to a date</button>
            @endif
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="duplicate" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Duplicate</button>
            @endif
            <button type="button" class="btn btn-ghost justify-start!" data-card-menu-action="image">Save as image</button>
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="email" data-needs-line="Emailing this activity" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Email this activity</button>
            @endif
            {{-- Reading what went on this ground before is a read. It stays. --}}
            <button type="button" class="btn btn-ghost justify-start!" data-card-menu-action="advanced" data-needs-line="What went on this ground before">Past work here</button>
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="tag" data-needs-line="Tagging a drawing, map or note" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Tag a drawing, map or note</button>
            @endif
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start!{{ $sheetLock }}" data-card-menu-action="draft" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Move to drafts</button>
            @endif
            @if (! \App\Support\WorkerContext::activeGrant() || $mayEdit)
            <button type="button" class="btn btn-ghost justify-start! text-red-600!{{ $sheetLock }}" data-card-menu-action="delete" @disabled(! $mayEdit) @if(! $mayEdit) title="{{ $whyNoEdit }}" @endif>Delete</button>
            @endif
        </div>
    </div>
</div>

{{-- ============== SAVE AS IMAGE: a day, or one task, to send (day-image.js) ============== --}}
<div class="sheet hidden" id="dayImageSheet" style="--sheet-width:34rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate">Save as image</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <div class="di-parts" id="dayImageParts" role="group" aria-label="What the picture shows"></div>
        <p class="di-say" id="dayImageSay" aria-live="polite"></p>
        <div class="di-stage" id="dayImageStage"></div>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-white hidden" id="dayImageCopy">Copy image</button>
        <button type="button" class="btn btn-white" id="dayImageSave">Save image</button>
        <button type="button" class="btn btn-primary hidden" id="dayImageSend">Send</button>
    </div>
</div>

{{-- ============== WHAT WENT ON THIS GROUND BEFORE, AND WHEN ============== --}}
<div class="sheet hidden" id="advInfoSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="advInfoTitle">Past work here</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        <p class="text-xs text-gray-500 mb-2" id="advInfoSub"></p>
        <div id="advInfoBody"><p class="text-sm text-gray-500 text-center py-6">Loading…</p></div>
    </div>
</div>

{{-- ==================== WHY THE DAY COSTS WHAT IT COSTS ==================== --}}
{{-- Tapping a day's money asks what you meant by it. One day's cash and a
     stretch of days are two different questions, and the pill was only ever
     able to answer the first — the other lived behind a menu nobody found. --}}
<div class="sheet hidden" id="dayCashChooseSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="dayCashChooseTitle">Cash for this day</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        <button type="button" class="cash-pick" data-cash-choice="day">
            <span class="cash-pick-ico cash-pick-ico-day">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m4 10V4m4 13v-6M4 21h16"/></svg>
            </span>
            <span class="cash-pick-txt">
                <span class="cash-pick-name">Day details</span>
                <span class="cash-pick-sub" id="cashPickDaySub">What this day costs, line by line</span>
            </span>
            <svg class="cash-pick-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </button>
        <button type="button" class="cash-pick" data-cash-choice="range">
            <span class="cash-pick-ico cash-pick-ico-range">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16"/></svg>
            </span>
            <span class="cash-pick-txt">
                <span class="cash-pick-name">Total for several days</span>
                <span class="cash-pick-sub">Total from this day to another day</span>
            </span>
            <svg class="cash-pick-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </button>
    </div>
</div>

{{-- What the stretch came to, once both ends are picked: the figure, the
     span it covers, and every day inside it that cost anything. --}}
<div class="sheet hidden" id="cashRangeSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="cashRangeTitle">Cash to prepare</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        <div id="cashRangeBody"></div>
    </div>
    {{-- One way out, whichever is tapped: Done and the X both let go of the
         stretch (the owner's ask, 2026-09-29). "Pick another stretch" is gone;
         tapping Range total again starts a new one. --}}
    <div class="sheet-footer">
        <button type="button" class="btn btn-primary w-full" id="cashRangeDone">Done</button>
    </div>
</div>

{{-- Date difference: how far apart two picks are, days or activities
     (activities-js, DATE DIFF). Closing it, however, lets both go. --}}
<div class="sheet hidden" id="dateDiffSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="dateDiffTitle">Days between</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body dd-body" id="dateDiffBody"></div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-primary w-full" id="dateDiffDone">Done</button>
    </div>
</div>

<div class="sheet hidden" id="dayCashSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="dayCashTitle">Cash for this day</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        <div id="dayCashBody"></div>
    </div>
</div>

{{-- ==================== TAG A DRAWING, MAP OR NOTE ONTO AN ACTIVITY ==================== --}}
<div class="sheet hidden" id="activityTagSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="activityTagTitle">Tag this activity</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3" style="padding-bottom:1rem">
        <div id="activityTagCurrent"></div>
        <div class="flex gap-1 p-1 rounded-xl bg-gray-100" id="activityTagTabs">
            <button type="button" class="btn btn-sm grow is-on" data-tag-tab="drawing">Drawings</button>
            <button type="button" class="btn btn-sm grow" data-tag-tab="map">Maps</button>
            <button type="button" class="btn btn-sm grow" data-tag-tab="note">Notes</button>
        </div>
        <div id="activityTagList" class="space-y-1"></div>
    </div>
</div>

{{-- ============================ SHARE A DAY (public link) ============================ --}}
<div class="sheet hidden" id="dayShareSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="dayShareTitle">Share this day</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <p class="text-sm text-gray-600">Anyone with this link can see this day's plan. No login needed. Good for Facebook, Messenger or email.</p>
        <div class="flex gap-2">
            <input type="text" id="dayShareLink" class="form-input grow" readonly onclick="this.select()">
            <button type="button" id="dayShareCopy" class="btn btn-secondary shrink-0">Copy</button>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <a id="dayShareFb" href="#" target="_blank" rel="noopener" class="btn btn-ghost justify-start!">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12a10 10 0 10-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.78-3.89 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.78l-.44 2.89h-2.34v6.99A10 10 0 0022 12z"/></svg>
                Facebook
            </a>
            <a id="dayShareWa" href="#" target="_blank" rel="noopener" class="btn btn-ghost justify-start!">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.47-1.75-1.64-2.05-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5l-.57-.01c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.87 1.22 3.07.15.2 2.1 3.2 5.08 4.49.71.3 1.26.49 1.69.62.71.23 1.36.2 1.87.12.57-.08 1.75-.72 2-1.4.25-.7.25-1.28.17-1.4-.07-.13-.27-.2-.57-.35zM12 2a10 10 0 00-8.5 15.3L2 22l4.8-1.5A10 10 0 1012 2z"/></svg>
                WhatsApp
            </a>
            <a id="dayShareEmail" href="#" class="btn btn-ghost justify-start!">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                Email
            </a>
            <button type="button" id="dayShareNative" class="btn btn-ghost justify-start!" style="display:none">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.68 13.34a3 3 0 100-2.68m0 2.68l6.64 3.86m-6.64-6.54l6.64-3.86m0 0a3 3 0 105.32-2.68 3 3 0 00-5.32 2.68zm0 13.08a3 3 0 105.32 2.68 3 3 0 00-5.32-2.68z"/></svg>
                More…
            </button>
        </div>
        {{-- Send this day straight to a community connection (only while the Community is open, App\Support\Community). --}}
        @if (\App\Support\Community::open())
        <div>
            <label class="form-label">Send to a cofarmer</label>
            <div class="js-share-cofarmers space-y-1 max-h-52 overflow-y-auto rounded-xl border border-gray-100 p-1" data-link-input="dayShareLink">
                <p class="text-sm text-gray-400 px-2 py-3 text-center">Loading…</p>
            </div>
            <p class="form-hint">Only your accepted connections show here. They open the public link with no login.</p>
        </div>
        @endif
    </div>
</div>

{{-- ============================ QUICK SHARE (whole plan / email workers) ============================ --}}
<div class="sheet hidden" id="quickShareSheet" style="--sheet-width:27rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Quick Share</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-5">
        <div>
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Share the whole plan</p>
            <p class="text-sm text-gray-600 mb-2">A public page anyone can open. No login needed. Good for Facebook or Messenger.</p>
            <div class="flex gap-2">
                <input type="text" id="quickShareLink" class="form-input grow" readonly onclick="this.select()">
                <button type="button" id="quickShareCopy" class="btn btn-secondary shrink-0">Copy</button>
            </div>
            <div class="grid grid-cols-3 gap-2 mt-2">
                <a id="quickShareFb" href="#" target="_blank" rel="noopener" class="btn btn-ghost">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M22 12a10 10 0 10-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.78-3.89 1.09 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.78l-.44 2.89h-2.34v6.99A10 10 0 0022 12z"/></svg>
                    Facebook
                </a>
                <a id="quickShareWa" href="#" target="_blank" rel="noopener" class="btn btn-ghost">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.47-1.75-1.64-2.05-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5l-.57-.01c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.87 1.22 3.07.15.2 2.1 3.2 5.08 4.49.71.3 1.26.49 1.69.62.71.23 1.36.2 1.87.12.57-.08 1.75-.72 2-1.4.25-.7.25-1.28.17-1.4-.07-.13-.27-.2-.57-.35zM12 2a10 10 0 00-8.5 15.3L2 22l4.8-1.5A10 10 0 1012 2z"/></svg>
                    WhatsApp
                </a>
                <a id="quickShareEmail" href="#" class="btn btn-ghost">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    Email
                </a>
            </div>
        </div>

        @if (\App\Support\Community::open())
        <div class="border-t border-gray-200"></div>

        <div>
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Send to a cofarmer</p>
            <p class="text-sm text-gray-600 mb-2">Send the public plan link as a message to one of your community connections.</p>
            <div class="js-share-cofarmers space-y-1 max-h-52 overflow-y-auto rounded-xl border border-gray-100 p-1" data-link-input="quickShareLink">
                <p class="text-sm text-gray-400 px-2 py-3 text-center">Loading…</p>
            </div>
        </div>
        @endif

        <div class="border-t border-gray-200"></div>

        <div>
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email the plan</p>
            {{-- The parenthesis is directions to a module a worker no longer
                 has, so it is dropped for them rather than left pointing at a
                 door that is not there. --}}
            @php $emailHint = $isWorker ? '' : ' (add emails in the Workers module)'; @endphp
            <p class="text-sm text-gray-600 mb-2">Send the day's activities to workers with an email{{ $emailHint }}, or to any address you type.</p>
            <div class="grid gap-2">
                {{-- Copying the link is reading; posting the day to every worker
                     on the roster is not, so these two follow $mayEdit while the
                     rest of the sheet stays open to anyone. --}}
                <button type="button" class="btn btn-white justify-start! quick-email-btn{{ $sheetLock }}" data-scope="today"
                        @disabled(! $mayEdit) @if (! $mayEdit) title="{{ $whyNoEdit }}" @endif>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    Email <strong class="mx-1">today's</strong> plan
                </button>
                <button type="button" class="btn btn-white justify-start! quick-email-btn{{ $sheetLock }}" data-scope="tomorrow"
                        @disabled(! $mayEdit) @if (! $mayEdit) title="{{ $whyNoEdit }}" @endif>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    Email <strong class="mx-1">tomorrow's</strong> plan
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ============================ MOVE SINGLE CARD TO DATE ============================ --}}
{{-- THE DELAY COUNTER: the crop in a lot stands so many days behind the
     calendar. Opened by a tap on a card's day count; with a delay already
     set it offers to change or remove it. --}}
<div class="sheet hidden" id="lotDelaySheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="delaySheetTitle">Add a delay counter?</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <p class="text-sm text-gray-600" id="delayAsk">Is the crop in <strong id="delayLotName" class="text-gray-900"></strong> behind the calendar? Enter how many days. Each activity will then show both counts, like <span class="whitespace-nowrap">DAT+20 | DELAY DAT+10</span>.</p>
        <p class="text-sm text-gray-600" id="delayHave" hidden>This lot has a delay of <strong id="delayHaveDays" class="text-gray-900"></strong>. Change it or remove it.</p>
        <div>
            <label class="form-label" for="delayDaysInput">Days behind the calendar</label>
            <input type="number" id="delayDaysInput" class="form-input" min="0" max="365" step="1" inputmode="numeric" placeholder="e.g. 10">
        </div>
    </div>
    <div class="sheet-footer flex gap-2">
        <button type="button" class="btn btn-white flex-1" data-sheet-close>Cancel</button>
        <button type="button" class="btn btn-white flex-1 text-red-600!" id="delayRemoveBtn" hidden>Remove</button>
        <button type="button" class="btn btn-primary flex-1" id="delaySaveBtn">Add the delay</button>
    </div>
</div>

<div class="sheet hidden" id="moveDateSheet" style="--sheet-width:24rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Move activity</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <p class="text-sm text-gray-600">Move <strong id="moveDateName" class="text-gray-900"></strong> to a new day.</p>

        {{-- The same two ways of saying "when" the add-activity sheet offers.
             A move is the same question — and a grower who plans by day number
             had to work out the calendar date themselves before they could
             answer it. --}}
        <div class="when-tabs" id="moveWhenTabs" role="tablist">
            <button type="button" class="when-tab is-active" id="moveTabDate" aria-selected="true">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Date
            </button>
            <button type="button" class="when-tab" id="moveTabDas" aria-selected="false">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
                By day number
            </button>
        </div>

        <div class="when-pane" id="moveWhenDate">
            <label class="form-label" for="moveDateInput">New date</label>
            {{-- A pill you tap, with the real input laid over it invisibly, so
                 the phone opens its own picker — the same control the add
                 sheet uses. --}}
            <div class="date-pill is-empty" id="moveDateField">
                <svg class="dp-ico" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a1 1 0 001-1V6a1 1 0 00-1-1H5a1 1 0 00-1 1v14a1 1 0 001 1z"/></svg>
                <span class="dp-text" id="moveDateText">Pick a date</span>
                <input type="date" id="moveDateInput" class="dp-input cal-only" inputmode="none" aria-label="New date">
            </div>
        </div>

        <div class="when-pane hidden das-panel" id="moveWhenDas">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="form-label" for="moveDasLot">Count from lot</label>
                    <select id="moveDasLot" class="form-select"></select>
                </div>
                <div>
                    <label class="form-label" for="moveDasDay"><span id="moveDasLabel">Day</span></label>
                    <input type="number" id="moveDasDay" class="form-input" step="1" placeholder="e.g. 21">
                </div>
            </div>
            {{-- Which count, when the lot keeps two: a transplanted lot is DAS
                 until the transplant and DAT after it, and the same number
                 means a different day in each. --}}
            <div class="move-counters" id="moveCounters"></div>
            <p class="text-xs text-blue-800 mt-2" id="moveDasNote"></p>
        </div>

        <p class="form-hint">Activities that run for several days keep their length. The end date moves by the same number of days.</p>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="confirmMoveDateBtn" class="btn btn-primary">Move</button>
    </div>
</div>

{{-- ============================ CHANGE GROUP DATE ============================ --}}
<div class="sheet hidden" id="changeGroupDateSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Move this day</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="changeGroupDateOld">
        <p class="text-sm text-gray-600">
            Move all <strong id="changeGroupDateCount" class="text-gray-900">0</strong> activities on
            <strong id="changeGroupDateCurrent" class="text-gray-900"></strong> to:
        </p>
        @include('partials.date-tag', ['id' => 'changeGroupDateNew', 'empty' => 'Pick a date'])
        <p class="form-hint">Activities that run for several days keep their length. End dates move by the same number of days.</p>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="confirmChangeGroupDateBtn" class="btn btn-primary">Move Activities</button>
    </div>
</div>

{{-- ==================== CALENDAR: ONE DAY ==================== --}}
<div class="sheet hidden" id="calDaySheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <div class="min-w-0">
            <h3 class="sheet-title" id="calDayTitle"></h3>
            <p class="text-xs text-gray-500" id="calDayMeta"></p>
        </div>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-2" id="calDayList"></div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Close</button>
        <button type="button" class="btn btn-primary" id="calDayAddBtn">Add activity here</button>
    </div>
</div>

{{-- ======================== SETUP / READINESS ======================== --}}
<div class="sheet hidden" id="readinessSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Finish setting up</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        <p class="text-sm text-gray-600 mb-2" id="readinessIntro"></p>
        <div id="readinessList"></div>
        {{-- Dismiss: silences the pulsing Notice without hiding it. Re-arms
             itself if the outstanding items later change. --}}
        <div id="readinessMuteBar" class="hidden mt-4 pt-3 border-t border-gray-100 items-center justify-between gap-3">
            <span class="text-xs text-gray-500" id="readinessMuteHint"></span>
            <button type="button" id="readinessMuteBtn" class="btn btn-white btn-sm shrink-0"></button>
        </div>
        <div id="readinessAllClear" class="hidden text-center py-8">
            <div class="w-14 h-14 mx-auto rounded-full bg-brand-50 text-brand-600 flex items-center justify-center mb-3">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>
            <p class="font-bold text-gray-900">Nothing left to set up</p>
            <p class="text-sm text-gray-500 mt-1">This plan has everything it needs.</p>
        </div>
    </div>
</div>

{{-- ==================== MOVE DAY TO DAS/DAT ==================== --}}
<div class="sheet hidden" id="moveGroupDasSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Move day to <span class="day-type-label">{{ $schedule->dayType }}</span></h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="moveGroupDasOld">
        <p class="text-sm text-gray-600">
            Move all <strong id="moveGroupDasCount" class="text-gray-900">0</strong> activities on
            <strong id="moveGroupDasCurrent" class="text-gray-900"></strong> to a day number instead of a calendar date.
        </p>
        <div>
            <label class="form-label" for="moveGroupDasRefLot">Count from which lot's Day 0</label>
            <select id="moveGroupDasRefLot" class="form-select"></select>
        </div>
        <div>
            <label class="form-label" for="moveGroupDasValue">
                <span class="day-type-label">{{ $schedule->dayType }}</span> number
            </label>
            <input type="number" id="moveGroupDasValue" class="form-input" step="1" placeholder="e.g. 21">
        </div>
        <p class="form-hint" id="moveGroupDasPreview"></p>
        <p class="form-hint">Activities that run for several days keep their length. End dates move by the same number of days.</p>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="confirmMoveGroupDasBtn" class="btn btn-primary">Move Activities</button>
    </div>
</div>

{{-- ============================ DATE NOTE ============================ --}}
<div class="sheet sheet-full hidden" id="dateNoteSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="dateNoteSheetTitle">Note for this day</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="dateNoteDate">
        <div>
            <label class="form-label" for="dateNoteDatePicker">Date</label>
            <input type="date" id="dateNoteDatePicker" class="form-input cal-only" inputmode="none">
        </div>
        <div>
            <div class="flex items-center justify-between gap-2">
                <label class="form-label mb-0">Note</label>
                <button type="button" id="dateNoteDrawBtn" class="btn btn-white btn-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 20l4-1 10-10-3-3L5 16l-1 4z"/></svg>
                    Draw
                </button>
            </div>
            <div class="rich-editor mt-1.5">
                <div id="dateNoteEditor" style="min-height: 8rem;"></div>
            </div>
        </div>
        <p class="form-hint">Notes belong to this plan version, and each version keeps its own. They also show on printouts. Tap <b>Draw</b> to add a sketch.</p>
        <div class="tp-mount" id="dateNoteTagsMount" data-tags data-tags-kind="daynote"></div>
    </div>
    <div class="sheet-footer">
        <button type="button" id="dateNoteClearBtn" class="btn btn-danger-outline mr-auto hidden">Clear Note</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="dateNoteSaveBtn" class="btn btn-primary">Save Note</button>
    </div>
</div>

{{-- ============================ DAY EXPENSE ============================ --}}
<div class="sheet hidden" id="dayExpenseSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="dayExpenseSheetTitle">Add extra expense</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="dayExpenseDate">
        <input type="hidden" id="dayExpenseId">
        <p class="text-sm text-gray-600" id="dayExpenseForDate"></p>
        <div>
            <label class="form-label" for="dayExpenseAmount">Amount ({{ \App\Support\Region::symbol() }})</label>
            <input type="number" id="dayExpenseAmount" class="form-input" inputmode="decimal" step="0.01" min="0" placeholder="0.00">
        </div>
        <div>
            <label class="form-label" for="dayExpenseNote">Description</label>
            <input type="text" id="dayExpenseNote" class="form-input" maxlength="500" placeholder="e.g. Fuel for the water pump">
        </div>
        <p class="form-hint">Costs other than materials and labour. Saved on this date and added to your reports.</p>
        <div class="tp-mount" id="dayExpenseTagsMount" data-tags data-tags-kind="expense"></div>
    </div>
    <div class="sheet-footer">
        <button type="button" id="dayExpenseDeleteBtn" class="btn btn-danger-outline mr-auto hidden">Delete</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="dayExpenseSaveBtn" class="btn btn-primary">Save Expense</button>
    </div>
</div>

{{-- Money the day brought in: the mirror of the expense sheet above, for
     the services a farm sells alongside the crop. --}}
<div class="sheet hidden" id="dayMapPickSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Add a map to this day</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body" style="padding-bottom:1rem">
        <div id="dayMapList" class="space-y-1.5"></div>
        <a href="#" id="dayMapNew" class="btn btn-white w-full mt-3">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
            Draw a new map
        </a>
    </div>
</div>

<div class="sheet hidden" id="dayIncomeSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="dayIncomeSheetTitle">Add income</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="dayIncomeDate">
        <input type="hidden" id="dayIncomeId">
        <p class="text-sm text-gray-600" id="dayIncomeForDate"></p>
        <div>
            <label class="form-label" for="dayIncomeAmount">Amount ({{ \App\Support\Region::symbol() }})</label>
            <input type="number" id="dayIncomeAmount" class="form-input" inputmode="decimal" step="0.01" min="0" placeholder="0.00">
        </div>
        <div>
            <label class="form-label" for="dayIncomeTitle">Title</label>
            <input type="text" id="dayIncomeTitle" class="form-input" maxlength="191" placeholder="e.g. Tractor rental to a neighbour">
        </div>
        <div>
            <label class="form-label" for="dayIncomeNote">Description (optional)</label>
            <textarea id="dayIncomeNote" class="form-input" maxlength="500" rows="3" style="min-height:5rem; resize:vertical" placeholder="Anything worth remembering about it"></textarea>
        </div>
        <div id="dayIncomeList" class="space-y-1"></div>
        <p class="form-hint">Money earned this season that is not from the harvest. Saved on this date.</p>
        <div class="tp-mount" id="dayIncomeTagsMount" data-tags data-tags-kind="income"></div>
    </div>
    <div class="sheet-footer">
        <button type="button" id="dayIncomeDeleteBtn" class="btn btn-danger-outline mr-auto hidden">Delete</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="dayIncomeSaveBtn" class="btn btn-primary">Save income</button>
    </div>
</div>

{{-- ============================ PROGRESS MARKER ============================ --}}
<div class="sheet hidden" id="markerSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="markerSheetTitle">Resume here marker</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3">
        <input type="hidden" id="progressMarkerDate">
        <input type="hidden" id="progressMarkerId">
        <p class="text-sm text-gray-600">A dashed yellow "Resume here" line will show after <strong id="markerSheetDate" class="text-gray-900"></strong>.</p>
        <textarea id="progressMarkerNote" class="form-textarea" rows="4" maxlength="5000" placeholder="Optional note: where you stopped, what is next"></textarea>
    </div>
    <div class="sheet-footer">
        <button type="button" id="progressMarkerClearBtn" class="btn btn-danger-outline mr-auto hidden">Remove Marker</button>
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="progressMarkerSaveBtn" class="btn btn-primary">Save Marker</button>
    </div>
</div>

{{-- ============================ DRAFTS ============================ --}}
<div class="sheet hidden" id="draftsSheet" style="--sheet-width:36rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Drafts</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body">
        {{-- Typing filters the shelf live — title, lot, date, priority. --}}
        <div id="draftsSearchWrap" class="draft-search hidden">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
            <input type="text" id="draftsSearch" class="form-input" placeholder="Search drafts…" autocomplete="off" aria-label="Search drafts">
        </div>
        <div id="draftsListContainer" class="space-y-2"></div>
        <div id="draftsEmpty" class="text-center text-gray-500 py-8 hidden">
            <p class="font-bold text-gray-800 mb-1">No drafts.</p>
            <p class="text-sm">Tap <b>Move to drafts</b> on an activity to keep it here without deleting it.</p>
        </div>
    </div>
</div>
<style>
    /* The day-voice recorder's floating pill: the whole recorder while a
       spoken note is being taken — the red dot says live, tapping stops. */
    #dayVoicePill { position: fixed; left: 50%; bottom: 5.5rem; transform: translateX(-50%); z-index: 260;
        display: inline-flex; align-items: center; gap: .5rem; padding: .6rem 1.1rem; border-radius: 999px;
        border: 0; background: #131a10; color: #fff; font-weight: 800; font-size: .85rem; cursor: pointer;
        box-shadow: 0 12px 30px rgb(0 0 0 / .35); }
    @media (min-width: 1024px) { #dayVoicePill { bottom: 2rem; } }
    #dayVoicePill .dv-dot { width: .6rem; height: .6rem; border-radius: 999px; background: #ef4444;
        animation: dvBlink 1.1s ease-in-out infinite; }
    @keyframes dvBlink { 0%, 100% { opacity: 1; } 50% { opacity: .25; } }
    @media (prefers-reduced-motion: reduce) { #dayVoicePill .dv-dot { animation: none; } }

    #draftsSheet .draft-search { position: relative; margin-bottom: .75rem; }
    #draftsSheet .draft-search svg { position: absolute; left: .7rem; top: 50%; transform: translateY(-50%);
        width: 1rem; height: 1rem; color: var(--color-gray-400); pointer-events: none; }
    #draftsSheet .draft-search .form-input { padding-left: 2.1rem; width: 100%; }
</style>

{{-- ============================ REPORT PICKER ============================ --}}
<div class="sheet hidden" id="reportPickerSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Make a report</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-2">
        <p class="text-sm text-gray-500 mb-1">Which report do you want?</p>
        <button type="button" id="reportLaborBtn"
            class="w-full flex items-center gap-3 rounded-xl px-3 py-3 text-left font-semibold text-gray-700 hover:bg-gray-50 border border-gray-200">
            <span class="w-9 h-9 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </span>
            <span class="grow">
                <span class="block">Labor Report</span>
                <span class="block text-xs font-normal text-gray-400">Costs, busiest months and worker earnings</span>
            </span>
            <svg class="w-4 h-4 text-gray-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </button>
    </div>
</div>

{{-- ============================ NEW VERSION ============================ --}}
<div class="sheet hidden" id="versionSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">New Version</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <div>
            <label class="form-label" for="newVersionName">Version name <span class="text-red-500">*</span></label>
            <input type="text" id="newVersionName" class="form-input" maxlength="120" placeholder='e.g. "Budget Cut V1"'>
        </div>
        <div>
            <label class="form-label" for="newVersionDescription">Description <span class="text-gray-400 font-normal">(optional)</span></label>
            <textarea id="newVersionDescription" class="form-textarea" rows="3" maxlength="5000" placeholder="Why you made this version"></textarea>
        </div>
        <div>
            <label class="form-label" for="newVersionSource">Copy from</label>
            <select id="newVersionSource" class="form-select">
                @foreach ($schedule->versions as $v)
                    <option value="{{ $v->id }}" @if($v->isActive) selected @endif>{{ $v->versionName }}@if($v->isOriginal) (Original)@endif</option>
                @endforeach
                <option value="">Blank (no activities)</option>
            </select>
            <p class="form-hint">Copies every activity (items, lots, workers) and the date notes from that version.</p>
        </div>
        <label class="flex items-center gap-3 cursor-pointer select-none">
            <input type="checkbox" id="newVersionSetActive" class="w-5 h-5 rounded border-gray-300 text-brand-600 focus:ring-brand-300" checked>
            <span class="text-sm text-gray-700">Switch to this version after creating</span>
        </label>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="saveNewVersionBtn" class="btn btn-primary">Create Version</button>
    </div>
</div>

{{-- ============================ MANAGE (RENAME / DELETE) CURRENT VERSION ============================ --}}
<div class="sheet hidden" id="manageVersionSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Manage Version</h3>
        <button data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4">
        <input type="hidden" id="renameVersionId">
        <div>
            <label class="form-label" for="renameVersionName">Version name <span class="text-red-500">*</span></label>
            <input type="text" id="renameVersionName" class="form-input" maxlength="120">
        </div>
        <div>
            <label class="form-label" for="renameVersionDescription">Description</label>
            <textarea id="renameVersionDescription" class="form-textarea" rows="3" maxlength="5000"></textarea>
        </div>
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-3" id="duplicateVersionZone">
            <p class="text-sm text-gray-600 mb-2">Make a full copy of this version: every activity (items, lots, workers) and its date notes.</p>
            <button type="button" id="duplicateVersionBtn" class="btn btn-white btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                Duplicate This Version
            </button>
        </div>
        <div id="deleteVersionZone" class="rounded-xl border border-red-200 bg-red-50 p-3 hidden">
            <p class="text-sm text-red-800 mb-2">Deleting this version also removes every activity in it. If it is the active one, the Original version becomes active again.</p>
            <button type="button" id="deleteVersionBtn" class="btn btn-danger-outline btn-sm">Delete This Version</button>
        </div>
        <p id="originalVersionHint" class="form-hint hidden">The Original version is the base plan. It cannot be deleted.</p>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-ghost" data-sheet-close>Cancel</button>
        <button type="button" id="saveRenameVersionBtn" class="btn btn-primary">Save Changes</button>
    </div>
</div>

{{-- ============================ TASK TYPE PICKER ============================
     The kinds an activity can be, in a box of its own. Several may be picked
     — a fungicide and an insecticide go out in the same knapsack all the time
     — and the FIRST one leads: it colours the card and it is what the filters
     read. Tapping a chosen one again drops it.

     The tags keep the ids and classes activities-js already binds to; only
     the room they stand in has changed. --}}
<div class="sheet hidden" id="taskTypeSheet" style="--sheet-width:26rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Task type</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body">
        <div class="tt-tags" id="activityTypeTags" role="group" aria-label="Task type">
            @foreach ($activityTypes as $slug => $label)
                {{-- The kinds with a tab of their own are chosen there, and the
                     reminder checklist is not a task type at all. --}}
                @if (!in_array($slug, ['irrigation', 'service', 'worker_payroll', 'reminder_checklist'], true))
                    <button type="button" class="tt-tag" data-type="{{ $slug }}" aria-pressed="false">{{ $label }}</button>
                @endif
            @endforeach
        </div>
        <p class="form-hint" id="taskTypeSheetHint">The first one you pick sets the card colour. Tap a chosen one again to remove it.</p>
    </div>
    <div class="sheet-footer">
        <button type="button" class="btn btn-primary w-full" data-sheet-close>Done</button>
    </div>
</div>

{{-- ======================= WHO TO SEND THIS TO =======================
     One sheet for both errands — a whole day, or one activity. What it is
     about is set when it opens.

     A worker with no address on file is SHOWN and locked rather than left
     out: "why is Nena not in this list" is a worse question than "why is
     Nena greyed out", which answers itself, and it tells an owner exactly
     what to go and fix.

     Four plain cards, in the order the errand is thought through: what is
     going out, who gets it (the people on it, and any other address typed
     in as chips), a line from the sender, and the send itself with a count
     of who it will reach. A job with nobody on it says so in one tidy note
     instead of an empty list with a "Select all" over nothing. --}}
<div class="sheet hidden" id="emailWhoSheet" style="--sheet-width:28rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title truncate" id="emailWhoTitle">Send to</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full -mr-1" aria-label="Close">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    <div class="sheet-body ew-body">
        {{-- What is being sent --}}
        <section class="ew-card ew-what" aria-labelledby="ewWhatHead">
            <span class="ew-what-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.5 7.5l8.5 6 8.5-6M4.5 5.5h15a1 1 0 011 1v11a1 1 0 01-1 1h-15a1 1 0 01-1-1v-11a1 1 0 011-1z"/></svg>
            </span>
            <div class="ew-what-text">
                <span class="ew-kicker" id="ewWhatHead">What you are sending</span>
                <b id="emailWhoWhat">Loading…</b>
                <i id="emailWhoWhen"></i>
            </div>
        </section>

        {{-- Who gets it --}}
        <section class="ew-card" aria-labelledby="ewWhoHead">
            <div class="ew-card-head">
                <span class="ew-kicker" id="ewWhoHead">Who gets it</span>
                <button type="button" id="emailWhoAll" class="ew-all is-gone">Select all</button>
            </div>

            <div id="emailWhoList" class="ew-list">
                <p class="ew-loading">Loading…</p>
            </div>
            <p class="ew-hint ew-warn" id="emailWhoNote"></p>

            <div class="ew-sub">
                <label class="ew-sublabel" for="emailWhoExtraInput">Other email addresses <span>optional</span></label>
                <div class="ew-chips" id="emailWhoChips">
                    <input type="text" id="emailWhoExtraInput" class="ew-chip-input" inputmode="email"
                           autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="done"
                           placeholder="name@example.com" aria-describedby="emailWhoExtraSay">
                </div>
                <p class="ew-hint" id="emailWhoExtraSay">Type or paste, then press Enter. Up to 10.</p>
            </div>
        </section>

        {{-- A message --}}
        <section class="ew-card" aria-labelledby="ewMsgHead">
            <div class="ew-card-head">
                <label class="ew-kicker" id="ewMsgHead" for="emailWhoMsg">A message</label>
                <span class="ew-opt">optional</span>
            </div>
            <textarea id="emailWhoMsg" class="form-input ew-msg" rows="3" maxlength="1000"
                      placeholder="A line for everyone. e.g. Bring the knapsack sprayer."></textarea>
            <div class="ew-count"><span id="emailWhoMsgCount">0</span> / 1000</div>
        </section>
    </div>

    {{-- Send --}}
    <div class="sheet-footer ew-foot">
        <p class="ew-tally" id="emailWhoTally" aria-live="polite">Nobody chosen yet</p>
        <button type="button" class="btn btn-primary" id="emailWhoSend" disabled>Send</button>
    </div>
</div>

{{-- ======================= A COUNTER FOR THE NAME =======================
     What is being counted, then which number. The numbers this season already
     used in the same place of a title are marked, and the next one is lit, so
     "Irrigation 4" is one tap and never a second "Irrigation 3". --}}
<div class="sheet hidden" id="counterSheet" style="--sheet-width:25rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="ctrTitle">Add a counter</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body">
        <div class="ctr-step" id="ctrKindStep">
            <span class="form-label">What are you counting?</span>
            <div class="ctr-kinds" id="ctrKinds" role="group" aria-label="What are you counting"></div>
            <div class="ctr-own">
                <input type="text" id="ctrOwnName" class="form-input" maxlength="40" placeholder="Or type your own word" autocomplete="off">
            </div>
        </div>
        <div class="ctr-step ctr-num" id="ctrNumStep">
            <div class="ctr-num-in">
                <span class="form-label" id="ctrNumLabel">Which number?</span>
                <div class="ctr-grid" id="ctrGrid" role="group" aria-label="Number"></div>
                <p class="ctr-said" id="ctrSaid"></p>
                <div class="ctr-other" id="ctrOther">
                    <input type="number" id="ctrOtherNo" class="form-input" min="1" max="999" step="1" inputmode="numeric" placeholder="Other number">
                    <button type="button" class="btn btn-outline" id="ctrOtherBtn">Use it</button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ================= PRIORITY, AND HOW LONG IT TAKES =================
     Two short lists, in the shape every other pick on this form uses. The
     hidden selects remain the source of truth; these only write into them,
     so nothing downstream had to learn a new place to look. --}}
<div class="sheet hidden" id="priorityPickSheet" style="--sheet-width:22rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Priority</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body">
        <div class="pick-list" data-pick-for="activityPriority">
            <button type="button" class="pick-row" data-value="critical"><b>Critical</b><i>Must be done on time. The season depends on it.</i></button>
            <button type="button" class="pick-row" data-value="high"><b>High</b><i>Do it on the day if you can.</i></button>
            <button type="button" class="pick-row" data-value="medium"><b>Medium</b><i>Normal work.</i></button>
            <button type="button" class="pick-row" data-value="low"><b>Low</b><i>When there is time.</i></button>
        </div>
    </div>
</div>

{{-- The star's colours, with their names.

     The star used to cycle: tap, tap, tap until the right colour came round.
     That is fine for two states and silly for nine — and it meant the
     colours had no names, so two people marking the same board could not
     agree on one out loud. Naming them is the whole point of this sheet;
     picking one is just what you do while you are here.

     The line under the title says what a marker IS, because the board's
     other marks all mean something the app enforces and this one does not.
     Somebody arriving at a coloured star needs to be told that before they
     go looking for the rule behind it. --}}
<div class="sheet hidden" id="markerPickSheet" style="--sheet-width:23rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Marker</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body">
        <p class="form-hint mb-3">A colour you pick for your own reasons. The app does not ask what
            it means. Use one for a field, a crew, or “check this one”.</p>
        <div class="mark-grid" id="markerPickGrid">
            <button type="button" class="mark-swatch" data-mark="0">
                <span class="mark-star" data-star="0"><svg viewBox="0 0 24 24" stroke-linejoin="round"><path d="m12 3.4 2.63 5.33 5.88.86-4.25 4.15 1 5.86L12 16.85l-5.26 2.75 1-5.86-4.25-4.15 5.88-.86z"/></svg></span>
                <span class="mark-name">None</span>
            </button>
            @foreach ([1 => 'Leaf', 2 => 'Sun', 3 => 'Ember', 4 => 'Rose', 5 => 'Orchid', 6 => 'Dusk', 7 => 'Sky', 8 => 'Tide'] as $ink => $inkName)
                <button type="button" class="mark-swatch" data-mark="{{ $ink }}">
                    <span class="mark-star" data-star="{{ $ink }}"><svg viewBox="0 0 24 24" stroke-linejoin="round"><path d="m12 3.4 2.63 5.33 5.88.86-4.25 4.15 1 5.86L12 16.85l-5.26 2.75 1-5.86-4.25-4.15 5.88-.86z"/></svg></span>
                    <span class="mark-name">{{ $inkName }}</span>
                </button>
            @endforeach
        </div>
    </div>
</div>

<div class="sheet hidden" id="timePickSheet" style="--sheet-width:22rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Time required</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">&#10005;</button>
    </div>
    <div class="sheet-body">
        <div class="pick-list" data-pick-for="activityTimeRequired">
            <button type="button" class="pick-row" data-value="half"><b>Half day</b><i>A morning or an afternoon.</i></button>
            <button type="button" class="pick-row" data-value="whole"><b>Whole day</b><i>Morning and afternoon, with full day pay.</i></button>
            <button type="button" class="pick-row" data-value="n/a"><b>No set time</b><i>A job not measured in days.</i></button>
        </div>
    </div>
</div>
