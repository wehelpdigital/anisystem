/* The season's board. Until 2026-11-26 this stood inside the page (sm/partials/activities-js.blade.php), half a megabyte
   of it sent again on every opening; as a file the phone keeps it, compiled. What changes from season to season is
   window.__BOARD, written by that partial: a value the server knows is added there and read here as SRV.name. Loaded as
   a plain script (Vite::asset), not a module, so it runs where it stands: no import and no export in it. */
/*
    Activities module page JS. Vanilla JS against the global helpers in
    resources/js/app.js (api, toast, openSheet/closeSheet, confirmAction,
    chipValues, escapeHtml, fmtPeso, fmtNumber).

    Sections:
      1. Constants, lookups, URL map, tiny helpers
      2. Day-0 / DAS machinery (recomputeLotDayZero, computeDasLabel)
      3. Undo stack (10-step LIFO + Ctrl+Z)
      4. Card renderer + timeline rebuild (dual-render twin of the blade partials)
      5. Filters (search / type chips / hide-lots chips / show-hidden toggle)
      6. Add–edit activity sheet (lots, workers, DAS lens, Day-0, Quill, image, items)
      7. Per-card actions (edit, duplicate, draft, delete, hide, mobile menu, move-to-date)
      8. Date-group actions (add-to-date, change date, delete group)
      9. Date notes
     10. Progress markers
     11. Drag & drop
     12. Drafts
     13. Labor report (navigates to the full report page)
     14. Versions
*/
document.addEventListener('DOMContentLoaded', () => {
    'use strict';

    // What the server says about this season (sm/partials/activities-js.blade.php). Nothing of Blade's reaches this file.
    const SRV = window.__BOARD;

    /* ================================================================
     * 1. CONSTANTS + LOOKUPS
     * ================================================================ */

    const SCHEDULE_ID = SRV.SCHEDULE_ID;
    // The Maps module and what it has already saved — the day's "Add a map"
    // attaches one of those rather than making the day draw its own.
    // Maps are Global and Quick Tools now (2026-09-30). A day picks from the
    // maps this season uses and the grower's own, and attaching one links it
    // to the season (MapAccess) so the whole team can open it.
    const MAPS_URL = SRV.MAPS_URL;
    const MAP_SAVES_URL = SRV.MAP_SAVES_URL + '?scheduleId=' + SRV.SCHEDULE_ID;
    const DAY_TYPE_DEFAULT = SRV.DAY_TYPE_DEFAULT;
    // The farm's own day, settled by the server. The board's first paint is
    // Blade's and every later render is this file's; both must ring the same
    // card, and a phone set to another timezone must not move which day that
    // is (see .date-group.is-today).
    const TODAY_KEY = SRV.TODAY_KEY;

    /* THE ONE ROAD FOR A WRITE MADE IN THE FIELD.
     *
     * A drop-in for api(): same arguments, same returned shape, so a call
     * site changes by its name alone. The difference is the failure it
     * treats as recoverable. A server that ANSWERS - even to refuse - is a
     * real answer and is thrown on. A server that could not be reached at
     * all is the field, and the change goes in the outbox instead of into a
     * red toast.
     *
     * This is the fix for "sometimes it does not sync": the old test was
     * navigator.onLine, which answers true for a phone attached to a router
     * with nothing behind it, so the change was discarded before the outbox
     * ever saw it.
     *
     * `says` is what the sync screen calls it on the way back; `key`
     * collapses repeats, so five drags of one card sync as one move. */
    async function apiQ(url, opts = {}, says = 'A change', key = null, optimistic = null) {
        try {
            return await api(url, opts);
        } catch (err) {
            if (!err.offline || !window.aneeOffline?.on()) throw err;
            /* A form goes to the outbox taken apart, blobs and all. Handing
             * it to enqueue() as `json` stored nothing at all and then
             * replayed an empty POST on the way back in - the farmer told
             * "saved on this phone" and the change quietly dropped by the
             * server as malformed. Nothing calls apiQ with a form today; the
             * day something does, it must not lose it. */
            if (opts.body instanceof FormData) {
                await window.aneeOffline.enqueueForm(url, opts.body, { says, key, method: opts.method || 'POST' });
            } else {
                await window.aneeOffline.enqueue({
                    url,
                    method: opts.method || 'POST',
                    json: opts.body || null,
                    says,
                    key,
                });
            }
            window.aneeOffline.markDown?.();

            /* `optimistic` is what the caller knows the row will look like once
             * this reaches the server. Without it every caller that repaints
             * from res.data threw on undefined - so the change WAS kept, and
             * the board and the mirror went on showing the old title and the
             * old lot until a sync. Saved but showing something else is the
             * worst of both. */
            return {
                success: true,
                queued: true,
                data: optimistic,
                message: 'Saved on this phone. It will sync when you are back online.',
            };
        }
    }
    /* A MOVE IS KEYED BY WHICH CARDS MOVED, NEVER BY THE ACT OF MOVING.
     *
     * Every reorder used to queue under the one key 'reorder', and the outbox
     * collapses by key - so dragging one card and then dragging a second one
     * threw the first drag away before it ever reached the server. The board
     * showed both moves right up until the sync, and then the first snapped
     * back to where it started. That is the worst shape a bug can have: it
     * looks saved until the moment it is lost.
     *
     * Keyed by the ids instead, the same card dragged five times still
     * collapses to where it was finally left, and two different cards keep
     * two rows that replay in the order they were moved. The endpoint only
     * touches the ids it is sent, so replaying them one after another lands
     * exactly where the board is standing. */
    const moveKey = (items) => 'reorder:'
        + (items || []).map((it) => Number(it.id) || 0).sort((a, b) => a - b).join(',');

    const STORAGE_BASE = SRV.STORAGE_BASE;

    const ACTIVITY_TYPE_LABELS = SRV.ACTIVITY_TYPE_LABELS;
    const SPRAY_TYPES = SRV.SPRAY_TYPES;
    const SPRAY_DIR_LABELS = SRV.SPRAY_DIR_LABELS;
    const WATER_TASK_LABELS = SRV.WATER_TASK_LABELS;
    const WATER_TASK_COLORS = SRV.WATER_TASK_COLORS;
    let activityMode = 'task';   // 'task' | 'irrigation' — the add-activity sheet mode
    // Who is looking, in the two terms a checklist cares about: may they
    // change the plan at all, and which roster row is theirs. An owner has no
    // roster row and needs none — CAN_EDIT already covers them.
    const CAN_EDIT = SRV.CAN_EDIT;
    const ME_WORKER_ID = SRV.ME_WORKER_ID;
    // A worker context at all — the visibility rule keys on this. For owners a
    // locked control stays visible and greyed (their own mid-states teach
    // them); for a worker it is not rendered: an offer you may never accept is
    // not an offer, it is clutter with a padlock.
    const IS_WORKER = SRV.IS_WORKER;
    /* MONEY (2026-10-22): a worker kept from the farm's money was sent none of it (MoneyView), so the
       board's own sums come to nothing; the stylesheet takes away the empty money chrome, and the day
       book is never asked for. One who may look but not write sees it all with the money fields shut. */
    const MONEY_HIDDEN = SRV.MONEY_HIDDEN;
    const MONEY_RO = SRV.MONEY_RO;
    document.documentElement.classList.toggle('money-off', MONEY_HIDDEN);
    document.documentElement.classList.toggle('money-ro', MONEY_RO && !MONEY_HIDDEN);
    // The third answer the board needs: a worker can be trusted with the day's
    // notes without being trusted with the plan. Anyone who may edit may write
    // notes, so the two are folded into one question for the note controls.
    const CAN_ADD_NOTES = SRV.CAN_ADD_NOTES;
    const MAY_NOTE = CAN_EDIT || CAN_ADD_NOTES;
    /* Dragging is asked separately from writing, and the answer is no for every
       worker. Rearranging a season by thumb is the one write with no name on
       it: nothing says what moved or why, and a worker who may edit a day
       through a sheet still should not be able to reshuffle the plan by
       brushing the board. Both the affordance and the handler read these, so
       the gesture is never armed rather than being refused once it lands.
       Twin of $boardMayDrag / $boardMayDragNote in activities.blade.php. */
    const MAY_DRAG = CAN_EDIT && ! IS_WORKER;
    const MAY_DRAG_NOTE = MAY_NOTE && ! IS_WORKER;
    /* A control a viewer may not use is drawn where everyone else has it,
       greyed and inert, rather than left out: a board whose buttons come and
       go per person is one nobody can be told how to use, and a missing button
       reads as a bug. Twin of $mayEdit/$editTitle in activity-card.blade.php.
       An activity note is an edit (appendNote goes through the write gate) —
       only the DAY's note is what "notes-only" buys. */
    const WHY_NO_EDIT = 'You do not have permission to edit this plan';
    const WHY_NO_NOTE = 'You do not have permission to add notes here';
    const LOCK_EDIT = CAN_EDIT ? '' : ' disabled';
    const LOCK_EDIT_CLS = CAN_EDIT ? '' : ' is-locked';
    const LOCK_NOTE = MAY_NOTE ? '' : ' disabled';
    const LOCK_NOTE_CLS = MAY_NOTE ? '' : ' is-locked';
    const editTitle = (plain) => (CAN_EDIT ? plain : WHY_NO_EDIT);
    const noteTitle = (plain) => (MAY_NOTE ? plain : WHY_NO_NOTE);
    const LOT_NAMES = SRV.LOT_NAMES;
    const LOT_VARIETIES = SRV.LOT_VARIETIES;
    // How each lot counts: 'DAT' sown-then-transplanted (DAS, then a fresh
    // DAT count from the transplant date), 'DAS' direct seeded and never
    // flipping, 'DAP' planted. The lot answers this, not the crop — the same
    // rice is a different calendar depending on how the field was established.
    const LOT_DAY_TYPE = SRV.LOT_DAY_TYPE;
    const lotDayType = (lotId) => {
        const v = String(LOT_DAY_TYPE[lotId] || 'DAT').toUpperCase();
        return (v === 'DAP' || v === 'DAS' || v === 'TREE') ? v : 'DAT';
    };
    /** A standing crop, read by the age of its trees rather than a day count. */
    const lotIsTree = (lotId) => lotDayType(lotId) === 'TREE';
    // What a lot's count is called while it is still before any transplant.
    const lotBaseCounter = (lotId) => (lotDayType(lotId) === 'DAP' ? 'DAP' : 'DAS');
    const WORKER_NAMES = SRV.WORKER_NAMES;
    // The half-day rate each worker is normally paid; a whole day is two of
    // them, and a custom amount on the activity overrides both.
    const WORKER_RATES = SRV.WORKER_RATES;
    // Days off, from Workers → Rules: a weekday they never work, and one-off
    // dates. The board needs them to say who cannot be put on a given day.
    const WORKER_OFF = SRV.WORKER_OFF;
    /** Is this worker marked off on that date? dateStr is 'YYYY-MM-DD'. */
    function workerOffOn(workerId, dateStr) {
        const off = WORKER_OFF[workerId];
        if (!off || !dateStr) return false;
        if ((off.dates || []).includes(dateStr)) return true;
        const d = parseLocalDate(dateStr);
        return !!d && (off.days || []).includes(d.getDay());
    }
    // What is planted where, and what each crop does at each age. The stage
    // tables come from the server so one catalogue serves the board, the
    // sheet, the reports and anything added later.
    const LOT_CROP = SRV.LOT_CROP;
    const CROP_STAGES = SRV.CROP_STAGES;
    /* Which table each lot reads — its crop AND its maturity, because two
       lots of the same crop can be two different varieties. */
    const LOT_STAGE_KEY = SRV.LOT_STAGE_KEY;
    // How old the trees on a lot are, in months, for the crops that are read
    // by age rather than by a day count.
    const LOT_TREE_AGE = SRV.LOT_TREE_AGE;
    /* Realign by Anee: a signed shift in days a lot's STAGE is read at,
       and what she found. The count a day shows is still the calendar's. */
    const LOT_STAGE_SHIFT = SRV.LOT_STAGE_SHIFT;
    const LOT_REALIGN = SRV.LOT_REALIGN;
    const LOT_MANUAL_DAY_ZERO = SRV.LOT_MANUAL_DAY_ZERO;
    const LOT_MANUAL_TRANSPLANT = SRV.LOT_MANUAL_TRANSPLANT;
    // The farmer's delay counter per lot: days the crop is behind the calendar.
    const LOT_DELAY = SRV.LOT_DELAY;

    const U = {
        store:            ()  => `${SRV.u_store}?scheduleId=${SCHEDULE_ID}`,
        show:             (id) => `${SRV.u_show}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        update:           (id) => `${SRV.u_update}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        destroy:          (id) => `${SRV.u_destroy}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        imageUpload:      ()  => `${SRV.u_imageUpload}?scheduleId=${SCHEDULE_ID}`,
        lotStore:         ()  => `${SRV.u_lotStore}?scheduleId=${SCHEDULE_ID}`,
        workerStore:      ()  => `${SRV.u_workerStore}?scheduleId=${SCHEDULE_ID}`,
        toggleHidden:     (id) => `${SRV.u_toggleHidden}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        marker:           ()  => `${SRV.u_marker}?scheduleId=${SCHEDULE_ID}`,
        toggleDone:       (id) => `${SRV.u_toggleDone}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        appendNote:       (id) => `${SRV.u_appendNote}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        duplicate:        (id) => `${SRV.u_duplicate}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        reorder:          ()  => `${SRV.u_reorder}?scheduleId=${SCHEDULE_ID}`,
        restore:          (id) => `${SRV.u_restore}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        toDraft:          (id) => `${SRV.u_toDraft}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        fromDraft:        (id) => `${SRV.u_fromDraft}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        drafts:           ()  => `${SRV.u_drafts}?scheduleId=${SCHEDULE_ID}`,
        labor:            ()  => `${SRV.u_labor}?scheduleId=${SCHEDULE_ID}`,
        dateNoteSave:     ()  => `${SRV.u_dateNoteSave}?scheduleId=${SCHEDULE_ID}`,
        dateNoteDelete:   ()  => `${SRV.u_dateNoteDelete}?scheduleId=${SCHEDULE_ID}`,
        inlineNoteSave:   ()  => `${SRV.u_inlineNoteSave}?scheduleId=${SCHEDULE_ID}`,
        noteCapture:      ()  => `${SRV.u_noteCapture}?scheduleId=${SCHEDULE_ID}`,
        inlineNoteDelete: (id) => `${SRV.u_inlineNoteDelete}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        noteImageUpload:  ()  => `${SRV.u_noteImageUpload}?scheduleId=${SCHEDULE_ID}`,
        noteVideoUpload:  ()  => `${SRV.u_noteVideoUpload}?scheduleId=${SCHEDULE_ID}`,
        noteAudioUpload:  ()  => `${SRV.u_noteAudioUpload}?scheduleId=${SCHEDULE_ID}`,
        weather:          ()  => `${SRV.u_weather}?scheduleId=${SCHEDULE_ID}`,
        attendance:       (d) => `${SRV.u_attendance}?scheduleId=${SCHEDULE_ID}&date=${encodeURIComponent(d)}`,
        attendanceMark:   ()  => `${SRV.u_attendanceMark}?scheduleId=${SCHEDULE_ID}`,
        reminderToggle:   ()  => `${SRV.u_reminderToggle}?scheduleId=${SCHEDULE_ID}`,
        taggables:        ()  => `${SRV.u_taggables}?scheduleId=${SCHEDULE_ID}`,
        tag:              ()  => `${SRV.u_tag}?scheduleId=${SCHEDULE_ID}`,
        untag:            ()  => `${SRV.u_untag}?scheduleId=${SCHEDULE_ID}`,
        dayIncomeList:    ()  => `${SRV.u_dayIncomeList}?id=${SCHEDULE_ID}`,
        dayIncomeSave:    ()  => `${SRV.u_dayIncomeSave}?scheduleId=${SCHEDULE_ID}`,
        dayIncomeDelete:  (id) => `${SRV.u_dayIncomeDelete}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        dayExpenseList:   (d) => `${SRV.u_dayExpenseList}?id=${SCHEDULE_ID}&expenseDate=${encodeURIComponent(d)}`,
        dayExpenseSave:   ()  => `${SRV.u_dayExpenseSave}?scheduleId=${SCHEDULE_ID}`,
        dayExpenseDelete: ()  => `${SRV.u_dayExpenseDelete}?scheduleId=${SCHEDULE_ID}`,
        dayExpenseOrder:  ()  => `${SRV.u_dayExpenseOrder}?scheduleId=${SCHEDULE_ID}`,
        dayIncomeOrder:   ()  => `${SRV.u_dayIncomeOrder}?scheduleId=${SCHEDULE_ID}`,
        dayMoneyBlockMove: () => `${SRV.u_dayMoneyBlockMove}?scheduleId=${SCHEDULE_ID}`,
        markerSave:       ()  => `${SRV.u_markerSave}?scheduleId=${SCHEDULE_ID}`,
        markerDelete:     (id) => `${SRV.u_markerDelete}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        versionStore:     ()  => `${SRV.u_versionStore}?scheduleId=${SCHEDULE_ID}`,
        versionUpdate:    (id) => `${SRV.u_versionUpdate}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        versionDelete:    (id) => `${SRV.u_versionDelete}?scheduleId=${SCHEDULE_ID}&id=${id}`,
        versionSetActive: (id) => `${SRV.u_versionSetActive}?scheduleId=${SCHEDULE_ID}&id=${id}`,
    };

    const MONTH_SHORT = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const DAY_SHORT = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    const MONTH_LONG = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    const DAY_LONG = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

    const $id = (i) => document.getElementById(i);
    const $qs = (sel, root) => (root || document).querySelector(sel);
    const $qsa = (sel, root) => Array.from((root || document).querySelectorAll(sel));
    const money = (n) => ((window.ANEE_REGION || {}).symbol || '₱') + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = window.escapeHtml;
    /* A reading, said the way a farmer says it — the twin of
       LotCalendar::says() in PHP. A tree counts in months underneath, but
       "AGE 24" is twenty-four of nothing; two years is what anybody holds. */
    const saysAge = (r) => {
        if (!r) return '';
        if (r.counter !== 'AGE') return ((r.counter || '') + ' ' + (r.day ?? '')).trim();
        const m = Math.max(0, parseInt(r.day, 10) || 0);
        const y = Math.floor(m / 12), rest = m % 12;
        if (y < 1) return m + (m === 1 ? ' Month' : ' Months');
        return y + (y === 1 ? ' Year' : ' Years') + (rest ? ' ' + rest + (rest === 1 ? ' Month' : ' Months') : '');
    };

    const dayType = () => ($qs('.day-type-label')?.textContent || DAY_TYPE_DEFAULT).trim() || DAY_TYPE_DEFAULT;

    function parseLocalDate(s) {
        if (!s) return null;
        const [y, m, d] = String(s).slice(0, 10).split('-').map((n) => parseInt(n, 10));
        if (!y || !m || !d) return null;
        return new Date(y, m - 1, d);
    }
    function isoFromDate(d) {
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }
    function isoAddDays(iso, days) {
        const d = parseLocalDate(iso);
        if (!d) return '';
        d.setDate(d.getDate() + days);
        return isoFromDate(d);
    }
    function isoDaysBetween(a, b) {
        const da = parseLocalDate(a);
        const db = parseLocalDate(b);
        if (!da || !db) return 0;
        return Math.round((db - da) / 86400000);
    }
    function prettyDate(iso) {   // "Mar 5, 2026"
        const d = parseLocalDate(iso);
        return d ? `${MONTH_SHORT[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}` : iso;
    }
    function prettyDateFull(iso) {   // "Thu, Mar 5, 2026"
        const d = parseLocalDate(iso);
        return d ? `${DAY_SHORT[d.getDay()]}, ${MONTH_SHORT[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}` : iso;
    }
    function prettyDateLong(iso) {   // "Thursday, March 5, 2026"
        const d = parseLocalDate(iso);
        return d ? `${DAY_LONG[d.getDay()]}, ${MONTH_LONG[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}` : iso;
    }
    function prettyDateRest(iso) {   // "Thu, Mar 5, 26": a quiet day's row on a phone
        const d = parseLocalDate(iso);
        return d ? `${DAY_SHORT[d.getDay()]}, ${MONTH_SHORT[d.getMonth()]} ${d.getDate()}, ${String(d.getFullYear()).slice(-2)}` : iso;
    }
    /* "August 22, 2029" — a date the way it is said out loud, for the toasts.
     *
     * A toast is read once, in passing, and often while the thumb is still
     * moving. "2029-08-22" makes the reader do the parsing; the month's own
     * name does not. The weekday is left off here on purpose: it is the one
     * part nobody needs to confirm a move landed where they meant. */
    function prettyDateWords(iso) {
        const d = parseLocalDate(iso);
        return d ? `${MONTH_LONG[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}` : iso;
    }
    function timeRequiredLabel(v) {
        if (v === 'whole') return 'Whole day';
        if (v === 'n/a') return 'No set time';
        return 'Half day';
    }
    function timeRequiredShortLabel(v) {
        if (v === 'whole') return 'Whole';
        if (v === 'n/a') return 'No set time';
        return 'Half';
    }
    function trimQty(q) {
        const n = Number(q);
        return isFinite(n) ? String(n) : String(q || '1');
    }
    function boolFlag(v) {
        return (v === true || v === 1 || v === '1') ? 1 : 0;
    }
    async function copyToClipboard(txt) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(txt);
        }
        const ta = document.createElement('textarea');
        ta.value = txt;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
    }

    // ---- Shared inline SVG snippets (identical to the blade partials) ----
    const SVG = {
        reminder: '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l1.5 1.5L15 12"/></svg>',
        moon: '<svg class="w-5 h-5 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>',
        plus: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>',
        note: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
        notePlus: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.5 20H7a2 2 0 01-2-2V5a2 2 0 012-2h6l4 4v3M9 8h3M9 12h3"/><path stroke-linecap="round" stroke-linejoin="round" d="M17 15v5m2.5-2.5h-5"/></svg>',
        coin: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v10M14.4 9.4a2.3 2.3 0 00-2.4-1.3c-1.3.1-2.3.8-2.3 1.9s1 1.7 2.5 1.9 2.6.8 2.6 2-1.1 1.9-2.5 1.9a2.4 2.4 0 01-2.4-1.3"/></svg>',
        bookmark: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>',
        bookmarkSolid: '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>',
        calendarEdit: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
        trash: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>',
        edit: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
        eye: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>',
        tag: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M3 11V4a1 1 0 011-1h7l9 9-8 8-9-9z"/></svg>',
        people: '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>',
        wallet: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8a2 2 0 012-2h12a2 2 0 012 2M3 8v9a2 2 0 002 2h13a2 2 0 002-2v-2M3 8h16a2 2 0 012 2v1h-4a2 2 0 100 4h4"/></svg>',
        duplicate: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>',
        archive: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>',
        kebab: '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>',
        // No class and no fill here: the stylesheet paints it from the
        // button's data-star, which is the only place the colour lives.
        star: '<svg viewBox="0 0 24 24" stroke-linejoin="round"><path d="m12 3.4 2.63 5.33 5.88.86-4.25 4.15 1 5.86L12 16.85l-5.26 2.75 1-5.86-4.25-4.15 5.88-.86z"/></svg>',
        star: '<svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>',
        clock: '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
        water: '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3s6 6.686 6 11a6 6 0 11-12 0c0-4.314 6-11 6-11z"/></svg>',
        service: '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5a4 4 0 105.03 5.03l4.35 4.35a2 2 0 11-2.83 2.83l-4.35-4.35A4 4 0 0111 5zM5 19l4-4"/></svg>',
        task: '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>',
        spinner: '<svg class="w-4 h-4 btn-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" opacity=".25"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>',
        dayNumber: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
        share: '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.68 13.34a3 3 0 100-2.68m0 2.68l6.64 3.86m-6.64-6.54l6.64-3.86m0 0a3 3 0 105.32-2.68 3 3 0 00-5.32 2.68zm0 13.08a3 3 0 105.32 2.68 3 3 0 00-5.32-2.68z"/></svg>',
    };

    /* ================================================================
     * 2. DAY-0 / DAS MACHINERY
     * Effective anchor per lot = manual lot dayZeroDate overridden by the
     * EARLIEST isDayZero activity covering that lot.
     * ================================================================ */

    let LOT_DAY_ZERO_DATES = Object.assign({}, LOT_MANUAL_DAY_ZERO);
    let LOT_TRANSPLANT_DATES = Object.assign({}, LOT_MANUAL_TRANSPLANT);
    let LOT_DAY_ZERO_SOURCE = {};
    let LOT_TRANSPLANT_SOURCE = {};

    /* "DAT+7 | DAS+12 | DELAY DAT-3 | DELAY DAS+2" on a chip: the parts after
       the first bar keep their bar, and the delayed counts wear their own
       colour. The chip itself opens the delay counter sheet. */
    function dasHtml(das) {
        const parts = String(das || '').split(' | ');
        const main = parts.shift();
        // A space before each piece: inline-blocks with nothing between them
        // have no place to wrap, and the chip ran off a phone's card.
        return esc(main) + parts.map((p) => ` <i class="lot-tag-das-alt${p.startsWith('DELAY') ? ' is-delay' : ''}">● ${esc(p)}</i>`).join('');
    }
    const sg = (n) => (n > 0 ? '+' : '') + n;
    const lotDelay = (lotId) => Math.max(0, Number(LOT_DELAY[lotId]) || 0);

    function computeDasLabel(lotId, targetDate) {
        if (!targetDate) return '';
        const b = parseLocalDate(targetDate);
        if (!b) return '';
        const delay = lotDelay(lotId);
        const mode = lotDayType(lotId);   // 'DAT' | 'DAS' | 'DAP'
        // Only a sown-then-transplanted lot flips to a fresh DAT count. A
        // direct-seeded lot keeps one count even if a transplant activity
        // exists on the board, and a planted lot never had one to flip.
        if (mode === 'DAT') {
            const tp = LOT_TRANSPLANT_DATES[lotId];
            if (tp) {
                const t = parseLocalDate(tp);
                if (t && b >= t) {
                    const datDelta = Math.round((b - t) / 86400000);
                    if (datDelta === 0) {
                        // At the pivot, show the DAS it converts from → DAT0.
                        const z = LOT_DAY_ZERO_DATES[lotId] ? parseLocalDate(LOT_DAY_ZERO_DATES[lotId]) : null;
                        if (z) { const dd = Math.round((b - z) / 86400000); return ' · DAS' + (dd > 0 ? '+' : '') + dd + ' → DAT0'; }
                    }
                    // After the pivot the DAT leads and the count from
                    // sowing rides beside it: "DAT+7 | DAS+12"; a delay
                    // counter adds the delayed counts after them.
                    const z2 = LOT_DAY_ZERO_DATES[lotId] ? parseLocalDate(LOT_DAY_ZERO_DATES[lotId]) : null;
                    const dd = z2 ? Math.round((b - z2) / 86400000) : null;
                    let out = ' · DAT' + sg(datDelta) + (dd !== null ? ' | DAS' + sg(dd) : '');
                    if (delay > 0) {
                        out += ' | DELAY DAT' + sg(datDelta - delay) + (dd !== null ? ' | DELAY DAS' + sg(dd - delay) : '');
                    }
                    return out;
                }
            }
        }
        // Base phase (DAS before transplant, or DAP throughout).
        const anchor = LOT_DAY_ZERO_DATES[lotId];
        if (!anchor) return '';
        const a = parseLocalDate(anchor);
        if (!a) return '';
        const delta = Math.round((b - a) / 86400000);
        const base = lotBaseCounter(lotId);
        return ' · ' + base + sg(delta) + (delay > 0 ? ' | DELAY ' + base + sg(delta - delay) : '');
    }

    /* ---- Growth stages ----------------------------------------------------
     * The board has always known how old a lot is; it never said what that
     * age means for the plant. Day 21 of rice is active tillering and wants
     * its second nitrogen — growers know it, and the app made them hold it in
     * their heads while reading a screen that only counted days.
     *
     * Rice is read from transplanting where a lot transplants, and from
     * sowing where it does not; everything else counts from planting. That is
     * the same rule the counters on the cards already follow. */
    function lotDayNumberOn(lotId, dateStr) {
        const b = parseLocalDate(dateStr);
        if (!b) return null;
        // A tree has no day number at all. Returning one would put "DAS 340"
        // on a card standing in a mango orchard.
        if (lotIsTree(lotId)) return null;
        // The lot says how it was established; the crop only says what the
        // calendars are. A lot that was direct seeded is read against the
        // direct-seeded table for the whole season even though the same crop
        // transplants elsewhere on the farm.
        if (lotDayType(lotId) === 'DAT') {
            const tp = LOT_TRANSPLANT_DATES[lotId];
            const t = tp ? parseLocalDate(tp) : null;
            if (t && b >= t) return { day: Math.round((b - t) / 86400000), counter: 'DAT' };
        }
        const anchor = LOT_DAY_ZERO_DATES[lotId];
        const a = anchor ? parseLocalDate(anchor) : null;
        if (!a) return null;
        const delta = Math.round((b - a) / 86400000);
        if (delta < 0) return null;   // before day zero there is no plant yet
        return { day: delta, counter: lotBaseCounter(lotId) };
    }

    /**
     * @param {string} counter which count `day` is in. Rice in DAS was direct
     *   seeded — no transplant, and every stage lands on a different day of
     *   its own count than it does for a transplanted crop.
     */
    function stageOf(stageKey, day, counter) {
        // Keyed by the LOT's table now, not by the crop name: two lots of the
        // same crop can be two varieties with different durations, and they
        // do not reach the same stage on the same day.
        const table = CROP_STAGES[stageKey];
        if (!table || day === null || day === undefined) return null;
        const stages = (counter && String(counter).toUpperCase() !== 'DAT' && table.stagesDirect)
            ? table.stagesDirect
            : table.stages;
        let at = -1;
        stages.forEach((st, i) => { if (day >= st.from) at = i; });
        if (at < 0) return null;
        const cur = stages[at];
        const next = stages[at + 1] || null;
        const length = next ? next.from - cur.from : null;
        const inStage = day - cur.from;
        return {
            index: at, label: cur.label, what: cur.what, needs: cur.needs,
            dayInStage: inStage, lengthDays: length,
            progress: length ? Math.min(1, Math.max(0, inStage / length)) : null,
            next: next ? { label: next.label, inDays: next.from - day } : null,
            counter: table.counter, icon: table.icon, cropLabel: table.label,
            stages,
        };
    }

    /** Which lots have activities on this day, or all of them if none do. */
    function lotsOnDay(group) {
        const ids = new Set();
        // The lot chips on each card are where a card says which ground it
        // covers — there is no separate attribute, and adding one would give
        // the two renderers something else to keep in step.
        $qsa('.activity-card .lot-tag[data-lot-id]', group).forEach((tag) => {
            const n = parseInt(tag.getAttribute('data-lot-id'), 10);
            if (!Number.isNaN(n)) ids.add(n);
        });
        if (!ids.size) Object.keys(LOT_CROP).forEach((id) => ids.add(parseInt(id, 10)));
        return [...ids];
    }

    /** One pill per day: what the crop is doing, or nothing if we cannot say. */
    function paintDayStage(group) {
        const pill = group.querySelector('.date-header-stage');
        if (!pill) return;
        const dateKey = (group.getAttribute('data-date') || '').trim();
        const header = group.querySelector('.date-header');
        const rows = dayStageRows(dateKey, group);
        if (!rows.length) {
            if (!pill.hidden) pill.hidden = true;
            if (pill.firstChild) pill.textContent = '';
            delete pill.dataset.stageSig;
            syncRowBreak(header);
            return;
        }

        // One lot: name the stage. Several: say how many, because a header is
        // not the place to list four different answers. A bare icon was tried
        // and read as decoration — the word is what makes it information.
        const first = rows[0];
        const label = rows.length === 1
            ? first.stage.label
            : rows.length + ' lots';
        const detail = rows.length === 1
            ? rows[0].stage.label
            : rows.map((r) => r.lotName + ': ' + r.stage.label).join(' · ');
        /* REWRITTEN ONLY WHEN IT SAYS SOMETHING DIFFERENT — the rule the
         * cost pill already keeps, and for the same reason. This painter
         * runs inside paintAllDayCash, which runs whenever the board's list
         * changes; writing the same words back WAS a change, which repainted
         * every day again 120ms later, for ever. On a season of 120 days it
         * held the main thread at ~8 full repaints a second, so a saved edit
         * reached its day's pill late, and the mirror, which rebuilds only
         * once the board has been still for 220ms, never rebuilt at all. */
        const sig = dateKey + '|' + (first.stage.icon || '') + '|' + label + '|' + detail;
        if (pill.dataset.stageSig !== sig || pill.hidden) {
            pill.dataset.stageSig = sig;
            pill.hidden = false;
            pill.innerHTML = `<span class="dhs-emoji">${first.stage.icon || '🌱'}</span><span>${esc(label)}</span>`;
            pill.title = detail;
            pill.setAttribute('aria-label', 'Growth stage: ' + detail);
            pill.setAttribute('data-date', dateKey);
            // Remembered so the cost pill, which repaints on its own schedule,
            // can re-fit the line without re-deriving what this one stands for.
            pill.dataset.lots = String(rows.length);
        }
        // Now that it is showing, the second line is wanted.
        syncRowBreak(header);
        fitDayStage(pill, rows.length);
    }

    /** The stage of every lot with a crop on a given day. */
    function dayStageRows(dateKey, group) {
        const ids = group ? lotsOnDay(group) : Object.keys(LOT_CROP).map(Number);
        return ids.map((id) => {
            const crop = LOT_CROP[id];
            const key = LOT_STAGE_KEY[id];
            if (!crop || !key) return null;
            /* A tree keeps no day count. Its age in months is the number its
               stages are read against, so that is what is asked for — and if
               nobody has said how old it is, there is nothing to read. */
            const tree = CROP_STAGES[key]?.isTree;
            const age = tree
                ? (LOT_TREE_AGE[id] != null ? { day: Number(LOT_TREE_AGE[id]), counter: 'AGE' } : null)
                : lotDayNumberOn(id, dateKey);
            if (!age) return null;
            // Read at the realigned day, shown at the calendar's.
            const shift = Number(LOT_STAGE_SHIFT[id] || 0);
            const stage = stageOf(key, Math.max(0, age.day + shift), age.counter);
            if (!stage) return null;
            return {
                lotId: id, lotName: LOT_NAMES[id] || ('Lot #' + id),
                day: age.day, counter: age.counter, crop, stage, isTree: !!tree,
                shift, realign: LOT_REALIGN[id] || null,
            };
        }).filter(Boolean);
    }

    let GS_LAST = null;   // what the sheet last showed, so a realignment can redraw it
    function openDayStage(dateKey, group) {
        GS_LAST = { dateKey, group };
        const rows = dayStageRows(dateKey, group);
        const box = $id('growthStageList');
        if (!box) return;
        const scope = group ? '' : ' · every lot';
        $id('growthStageDate').textContent = prettyDateFull(dateKey) + scope;

        // Lots with no crop or no day zero are named rather than dropped —
        // "nothing here" is confusing when you know you own three lots.
        const quiet = group ? [] : Object.keys(LOT_CROP).map(Number)
            .filter((id) => !rows.some((r) => r.lotId === id))
            .map((id) => ({ id, name: LOT_NAMES[id] || ('Lot #' + id), crop: LOT_CROP[id] }));

        box.innerHTML = rows.length ? rows.map((r) => {
            const st = r.stage;
            const steps = (st.stages || CROP_STAGES[r.crop].stages).map((step, i) => `
                <div class="gs-step${i === st.index ? ' is-now' : (i < st.index ? ' is-past' : '')}">
                    <span class="gs-dot"></span>
                    <span class="grow">${esc(step.label)}</span>
                    <span class="gs-when">${r.counter} ${step.from}+</span>
                </div>`).join('');
            /* Which of the eight this lot is in. By fraction, not by name:
             * rice has eight stages and a mango tree has five, and the point
             * of the colour is "how far through is this", which is the same
             * question either way. */
            const allSteps = (st.stages || CROP_STAGES[r.crop].stages);
            const band = allSteps.length > 1
                ? Math.round((st.index / (allSteps.length - 1)) * 7)
                : 0;
            return `<div class="gs-lot gs-c${band}" data-lot="${r.lotId}">
                <div class="gs-head" title="Tap to fold or open this lot">
                    <svg class="gs-chev" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    <span class="gs-emoji">${st.icon || '🌱'}</span>
                    <span class="grow min-w-0">
                        <span class="gs-lotname">${esc(r.lotName)}</span>
                        <span class="gs-day block">${esc(st.cropLabel)} · ${saysAge(r)}<span class="gs-fold-stage"> · ${esc(st.label)}</span></span>
                    </span>
                </div>
                <div class="gs-fold"><div class="gs-fold-inner">
                <div class="gs-body">
                    <div class="gs-now">${esc(st.label)}</div>
                    <div class="gs-what">${esc(st.what)}</div>
                    <div class="gs-needs"><b>What it needs now</b>${esc(st.needs)}</div>
                    ${st.progress !== null ? `<div class="gs-bar"><span style="width:${Math.round(st.progress * 100)}%"></span></div>` : ''}
                    <div class="gs-next">${st.next
                        ? `Day ${st.dayInStage + 1} of this stage · ${esc(st.next.label)} in about ${st.next.inDays} day${st.next.inDays === 1 ? '' : 's'}`
                        : 'The last stage: time to harvest.'}</div>
                    <div class="gs-steps">${steps}</div>
                    ${(() => {
                        // Realign by Anee: her button, and her note once she has spoken.
                        if (!window.growthRealign || r.isTree) return '';
                        window.growthRealign.known[r.lotId] = r.realign;
                        window.growthRealign.names[r.lotId] = r.lotName;
                        return window.growthRealign.block({ lotId: r.lotId, lotName: r.lotName, realign: r.realign,
                            calendar: `${r.counter} ${r.day}: ${(r.stage && r.stage.label) || '?'}` });
                    })()}
                </div>
                </div></div>
            </div>`;
        }).join('') + (quiet.length ? `<div class="gs-quiet"><b>Not readable yet</b>${quiet.map((q) => `
            <span>${esc(q.name)}: ${q.crop ? 'no day zero yet' : 'no crop set'}</span>`).join('')}</div>` : '')
        + '<p class="gs-foot">These stages come from the calendar, not the plant. Weather, pests, poor soil, the variety and how it was planted can all make a crop run early or late. Walk the field and trust what you see there.</p>'
        : `<p class="gs-none">No lot here has a crop, or its count has not started.
            Set the crop in the Lots module and give it a day zero.</p>`;

        gsApplyFolds();
        $id('gsFoldAll')?.classList.toggle('hidden', !rows.length);
        openSheet('growthStageSheet');
    }

    /* Her answer lands: the lot reads at its new day everywhere on the
       board -- every day header's pill, and the sheet if it is open. */
    if (window.growthRealign) {
        window.growthRealign.onApplied = (lotId, realign) => {
            LOT_STAGE_SHIFT[lotId] = Number(realign?.shiftDays || 0);
            LOT_REALIGN[lotId] = realign || null;
            $qsa('#activitiesList .date-group').forEach((g) => paintDayStage(g));
            if (GS_LAST && !$id('growthStageSheet')?.classList.contains('hidden')) openDayStage(GS_LAST.dateKey, GS_LAST.group);
        };
    }

    /* The lots fold here exactly as they do in the Growth Stages module —
       same accordion, same remembered set per schedule, so a lot folded in
       one place arrives folded in the other. */
    const GS_FOLD_KEY = 'growthFolded:' + SCHEDULE_ID;
    const gsFolded = () => {
        try { return new Set(JSON.parse(localStorage.getItem(GS_FOLD_KEY) || '[]')); } catch (_) { return new Set(); }
    };
    const gsSaveFolded = (set) => { try { localStorage.setItem(GS_FOLD_KEY, JSON.stringify([...set])); } catch (_) { /* private mode */ } };
    const gsLots = () => Array.from(document.querySelectorAll('#growthStageList .gs-lot[data-lot]'));
    function gsSayBtn() {
        const b = $id('gsFoldAll');
        if (b) b.textContent = gsLots().some((c) => !c.classList.contains('is-folded')) ? 'Collapse all' : 'Expand all';
    }
    function gsApplyFolds() {
        const box = $id('growthStageList');
        if (!box) return;
        const folded = gsFolded();
        // Restoring is not a change — no wave of closing animations.
        box.classList.add('no-fold-anim');
        gsLots().forEach((c) => c.classList.toggle('is-folded', folded.has(c.getAttribute('data-lot'))));
        void box.offsetWidth;
        requestAnimationFrame(() => box.classList.remove('no-fold-anim'));
        gsSayBtn();
    }
    document.addEventListener('click', (e) => {
        const head = e.target.closest('#growthStageList .gs-head');
        if (head) {
            const lot = head.closest('.gs-lot[data-lot]');
            if (!lot) return;
            const set = gsFolded();
            const id = lot.getAttribute('data-lot');
            if (lot.classList.toggle('is-folded')) set.add(id);
            else set.delete(id);
            gsSaveFolded(set);
            gsSayBtn();
            return;
        }
        if (e.target.closest('#gsFoldAll')) {
            const fold = gsLots().some((c) => !c.classList.contains('is-folded'));
            const set = gsFolded();
            gsLots().forEach((c) => {
                c.classList.toggle('is-folded', fold);
                const id = c.getAttribute('data-lot');
                if (fold) set.add(id);
                else set.delete(id);
            });
            gsSaveFolded(set);
            gsSayBtn();
        }
    });

    // Tools → Growth stage: every lot, read today.
    //
    // It used to hand over today's date-group, which scopes the answer to the
    // lots that happen to have an activity on that day — a farm with three
    // lots and one job today saw one lot and thought the other two had gone
    // missing. Asking the tool is asking about the farm, so it answers for the
    // whole farm, the way the Growth Stages module does. (A day header's own
    // pill still answers for that day, which is the question it was asked.)
    $id('growthStageBtn')?.addEventListener('click', () => {
        const today = new Date();
        const key = today.getFullYear() + '-'
            + String(today.getMonth() + 1).padStart(2, '0') + '-'
            + String(today.getDate()).padStart(2, '0');
        openDayStage(key, null);
    });

    document.addEventListener('click', (e) => {
        const pill = e.target.closest('.date-header-stage');
        if (!pill) return;
        e.stopPropagation();
        const group = pill.closest('.date-group');
        openDayStage((group?.getAttribute('data-date') || '').trim(), group);
    });

    // Painted alongside the day's money, from the same hook: both read the
    // cards, and a board that repaints one without the other tells two
    // different stories about the same day.

    function refreshActivityCardDasLabels() {
        $qsa('#activitiesList .activity-card[data-id]').forEach((card) => {
            const targetDate = (card.getAttribute('data-target-date') || '').trim();
            /* The head chip carries the day count, so it is the thing that has
             * to be rebuilt when a card lands on a different day - the number
             * is a distance from the lot's day zero, and moving the card moves
             * the far end of it. innerHTML rather than textContent: the count
             * is its own element inside the chip. */
            const headTags = $qsa('.activity-card-lothead .lot-tag[data-lot-id]', card);
            headTags.forEach((tag) => {
                const lotId = parseInt(tag.getAttribute('data-lot-id'), 10);
                const name = tag.getAttribute('data-lot-name') || '';
                const das = computeDasLabel(lotId, targetDate).replace(/^\s*·\s*/, '');
                tag.innerHTML = esc(name) + (das ? `<span class="lot-tag-das" data-lot-delay="${lotId}" title="Tap to set a delay counter">${dasHtml(das)}</span>` : '');
            });
            // The meta row below the title is the variety alone now, and a
            // variety does not change when a card moves - but it is still
            // rebuilt here so a card that arrived without one catches up.
            const metaBox = card.querySelector('.activity-card-lotmeta');
            if (!metaBox) return;
            const multi = headTags.length > 1;
            let html = '';
            headTags.forEach((tag) => {
                const name = tag.getAttribute('data-lot-name') || '';
                const variety = tag.getAttribute('data-lot-variety') || '';
                if (variety) html += `<span class="item-tag lot-meta-tag">${esc((multi ? name + ' · ' : '') + variety)}</span>`;
            });
            metaBox.innerHTML = html;
        });
    }

    function recomputeLotDayZero() {
        const map = Object.assign({}, LOT_MANUAL_DAY_ZERO || {});
        const source = {};
        Object.keys(map).forEach((lotId) => {
            if (map[lotId]) source[lotId] = 'manual';
        });
        // Transplant (DAT 0) anchors: manual lot dates, then earliest isTransplant.
        const tmap = Object.assign({}, LOT_MANUAL_TRANSPLANT || {});
        const tsource = {};
        Object.keys(tmap).forEach((lotId) => { if (tmap[lotId]) tsource[lotId] = 'manual'; });
        $qsa('#activitiesList .activity-card').forEach((card) => {
            const targetDate = (card.getAttribute('data-target-date') || '').trim();
            if (!targetDate) return;
            const isDz = card.getAttribute('data-is-day-zero') === '1';
            const isTp = card.getAttribute('data-is-transplant') === '1';
            if (!isDz && !isTp) return;
            const activityId = parseInt(card.getAttribute('data-id'), 10);
            $qsa('.activity-card-lots .item-tag[data-lot-id]', card).forEach((tag) => {
                const lotId = parseInt(tag.getAttribute('data-lot-id'), 10);
                if (!lotId) return;
                if (isDz && (!map[lotId] || targetDate < map[lotId])) { map[lotId] = targetDate; source[lotId] = activityId; }
                if (isTp && (!tmap[lotId] || targetDate < tmap[lotId])) { tmap[lotId] = targetDate; tsource[lotId] = activityId; }
            });
        });
        LOT_DAY_ZERO_DATES = map;
        LOT_DAY_ZERO_SOURCE = source;
        LOT_TRANSPLANT_DATES = tmap;
        LOT_TRANSPLANT_SOURCE = tsource;
        refreshActivityCardDasLabels();
    }

    /* ================================================================
     * 3. UNDO / REDO STACKS — 10-step LIFO each, Ctrl+Z / Ctrl+Shift+Z
     * ================================================================ */

    const UNDO_STACK = [];
    const REDO_STACK = [];
    const UNDO_MAX = 10;

    /**
     * @param {string}    label
     * @param {Function}  undoFn  reverts the action
     * @param {Function} [redoFn] re-applies it. Omit for actions that only move
     *                            cards around: the board state as it stands right
     *                            now (i.e. after the action) is captured and
     *                            replayed instead. Actions that create or destroy
     *                            activities must pass their own — a board replay
     *                            cannot resurrect a row that no longer exists.
     */
    function pushUndo(label, undoFn, redoFn, persist) {
        if (!redoFn) {
            const after = captureBoardSnapshot();
            redoFn = () => restoreBoardSnapshot(after);
        }
        UNDO_STACK.push({ label, undoFn, redoFn, persist: persist || null });
        if (UNDO_STACK.length > UNDO_MAX) UNDO_STACK.shift();
        REDO_STACK.length = 0;   // a fresh action abandons the redo branch
        refreshHistoryBtns();
        persistBoardHist();
    }

    /* ================================================================
     * The kept way back. Steps whose inverse is a plain API call carry a
     * `persist` descriptor; those mirror to the undo journal and come back
     * as working steps on the next visit — so deleting an activity, walking
     * away and returning still leaves Ctrl+Z able to bring it back. Steps
     * that only replay the board's layout stay session-local.
     * ================================================================ */
    const JOURNAL_CALLS = {
        restore: async (id) => {
            const r = await api(U.restore(id), { method: 'POST' });
            if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
            _renderCardOrReplace(r.data);
        },
        destroy: async (id) => {
            const r = await apiQ(U.destroy(id), { method: 'DELETE' }, 'Deleted an activity', 'del:' + id);
            if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
            _removeCardById(id);
        },
        fromDraft: async (id) => {
            const r = await api(U.fromDraft(id), { method: 'POST' });
            if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
            _renderCardOrReplace(r.data);
            bumpDraftsBadge(-1);
        },
        toDraft: async (id) => {
            const r = await api(U.toDraft(id), { method: 'POST' });
            if (!r || !r.success) throw new Error((r && r.message) || 'move failed');
            _removeCardById(id);
            bumpDraftsBadge(1);
        },
    };
    const UNDO_JOURNAL_URL = SRV.UNDO_JOURNAL_URL + '?scheduleId=' + SCHEDULE_ID + '&module=activities';
    function stepFromPersist(p) {
        return {
            label: p.label,
            undoFn: () => JOURNAL_CALLS[p.undo.call](p.undo.id),
            redoFn: () => JOURNAL_CALLS[p.redo.call](p.redo.id),
            persist: p,
        };
    }
    function persistBoardHist() {
        clearTimeout(persistBoardHist._t);
        persistBoardHist._t = setTimeout(() => {
            api(UNDO_JOURNAL_URL, {
                method: 'POST',
                body: {
                    undo: UNDO_STACK.map((a) => a.persist).filter(Boolean).slice(-15),
                    redo: REDO_STACK.map((a) => a.persist).filter(Boolean).slice(-15),
                },
            }).catch(() => {});
        }, 900);
    }
    (async function seedBoardHist() {
        try {
            const res = await api(UNDO_JOURNAL_URL);
            if (!UNDO_STACK.length && Array.isArray(res.data.undo)) {
                res.data.undo.forEach((p) => { if (p && p.undo && JOURNAL_CALLS[p.undo.call]) UNDO_STACK.push(stepFromPersist(p)); });
            }
            if (!REDO_STACK.length && Array.isArray(res.data.redo)) {
                res.data.redo.forEach((p) => { if (p && p.undo && JOURNAL_CALLS[p.undo.call]) REDO_STACK.push(stepFromPersist(p)); });
            }
            refreshHistoryBtns();
        } catch (_) { /* a blank journal reads the same as none */ }
    })();

    function refreshHistoryBtns() {
        [['activityUndoBtn', 'activityUndoCount', UNDO_STACK, 'undo', 'Ctrl+Z'],
         ['activityRedoBtn', 'activityRedoCount', REDO_STACK, 'redo', 'Ctrl+Shift+Z']]
        .forEach(([btnId, countId, stack, verb, keys]) => {
            const btn = $id(btnId);
            const count = $id(countId);
            if (!btn || !count) return;
            const n = stack.length;
            btn.disabled = n === 0;
            if (n === 0) {
                btn.title = 'Nothing to ' + verb;
                count.classList.add('hidden');
                count.classList.remove('inline-flex');
            } else {
                btn.title = verb[0].toUpperCase() + verb.slice(1) + ': ' + stack[n - 1].label
                    + ' (' + n + ' available, ' + keys + ')';
                count.textContent = n;
                count.classList.remove('hidden');
                count.classList.add('inline-flex');
            }
        });
    }

    /** Shared body for undo and redo — they differ only in direction. */
    async function travelHistory(from, to, key, verb, doneWord) {
        const action = from.pop();
        refreshHistoryBtns();
        if (!action) {
            toast('Nothing to ' + verb, 'info');
            return;
        }
        try {
            await action[key]();
            to.push(action);
            if (to.length > UNDO_MAX) to.shift();
            toast(doneWord + ': ' + action.label);
            persistBoardHist();
        } catch (err) {
            // Put it back so the user can retry rather than silently losing a step.
            from.push(action);
            toast(verb[0].toUpperCase() + verb.slice(1) + ' failed: '
                + (err && err.message ? err.message : 'unknown error'), 'error');
        }
        refreshHistoryBtns();
    }

    const performUndo = () => travelHistory(UNDO_STACK, REDO_STACK, 'undoFn', 'undo', 'Undone');
    const performRedo = () => travelHistory(REDO_STACK, UNDO_STACK, 'redoFn', 'redo', 'Redone');

    $id('activityUndoBtn')?.addEventListener('click', () => {
        if (!$id('activityUndoBtn').disabled) performUndo();
    });
    $id('activityRedoBtn')?.addEventListener('click', () => {
        if (!$id('activityRedoBtn').disabled) performRedo();
    });

    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey)) return;
        const k = (e.key || '').toLowerCase();
        const isUndo = k === 'z' && !e.shiftKey;
        const isRedo = (k === 'z' && e.shiftKey) || k === 'y';
        if (!isUndo && !isRedo) return;
        const tag = (e.target.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
        e.preventDefault();
        (isUndo ? performUndo : performRedo)();
    });

    /* ================================================================
     * 4. CARD RENDERER + TIMELINE REBUILD
     * renderActivityCard(a) emits markup IDENTICAL to
     * sm/partials/activity-card.blade.php; reorderAndRenumberActivities()
     * rebuilds the whole timeline (groups, colors, rest days, notes,
     * markers, all-hidden substitutes) from the DOM cards.
     * ================================================================ */

    function renderActivityCard(a) {
        const priority = a.priority || 'medium';
        const priorityCap = priority.charAt(0).toUpperCase() + priority.slice(1);
        const targetDateStr = (a.targetDate || '').slice(0, 10);
        const targetEndDateStr = (a.targetEndDate || '').slice(0, 10);
        const startObj = parseLocalDate(targetDateStr);
        const endObj = parseLocalDate(targetEndDateStr);
        const isRange = !!(startObj && endObj && endObj > startObj);
        const rangeDays = isRange ? Math.round((endObj - startObj) / 86400000) + 1 : 0;
        const typeLabel = a.activityType && ACTIVITY_TYPE_LABELS[a.activityType] ? ACTIVITY_TYPE_LABELS[a.activityType] : '';
        const dt = dayType();
        const isDayZeroFlag = boolFlag(a.isDayZero);
        const isTransplantFlag = boolFlag(a.isTransplant);
        const isHiddenFlag = boolFlag(a.isHidden);
        const seqOrder = (a.sequenceOrder !== undefined && a.sequenceOrder !== null) ? parseInt(a.sequenceOrder, 10) || 0 : 0;

        const lotIds = (a.lotIds || (a.lots || []).map((l) => l.id ?? l)).map(Number);
        // Left accent = the (first) lot's auto colour, matching the server render.
        const lotAccentStyle = lotIds.length ? ` style="--lot-accent: hsl(${(lotIds[0] * 137) % 360}, 55%, 40%)"` : '';
        const workerIds = (a.workerIds || (a.workers || []).map((w) => w.id ?? w)).map(Number);
        const lotSig = lotIds.slice().sort((x, y) => x - y).join(',');

        // data-search: lowercased title + type + lots(name variety) + workers + items
        const searchBits = [String(a.activityTitle || '').toLowerCase(), typeLabel.toLowerCase()];
        lotIds.forEach((id) => searchBits.push(((LOT_NAMES[id] || '') + ' ' + (LOT_VARIETIES[id] || '')).toLowerCase()));
        workerIds.forEach((id) => searchBits.push((WORKER_NAMES[id] || '').toLowerCase()));
        (a.tagList || []).forEach((t) => searchBits.push(String(t.name || '').toLowerCase()));
        (a.items || []).forEach((it) => {
            searchBits.push(String(it.itemName || it.material?.materialName || it.service?.serviceName || '').toLowerCase());
        });
        const searchText = searchBits.filter(Boolean).join(' ').trim();

        // Lots row
        // Starts empty, not undefined: a payroll card has no lot row at all,
        // and an unassigned variable printed the word "undefined" straight into
        // the card, right above the title.
        const isReminderCard = a.activityType === 'reminder_checklist';
        let lotsRow = '';
        if (lotIds.length) {
            lotsRow = lotIds.map((id) => {
                const name = LOT_NAMES[id] || ('Lot #' + id);
                const variety = LOT_VARIETIES[id] || '';
                /* THE CHIP THAT NAMES THE GROUND NOW SAYS HOW OLD IT IS.
                 *
                 * The day number is the first thing a grower checks against
                 * the work in front of them - DAT 24 is when rice wants its
                 * second nitrogen - and it used to sit in the grey row under
                 * the title, a line away from the lot it belongs to. On a
                 * card covering two lots that meant reading the name at the
                 * top and matching it to a number at the bottom. It rides
                 * the lot's own chip now, where the question is asked.
                 *
                 * Kept as its own element rather than concatenated, so the
                 * count can be dimmed against the name without dimming the
                 * name, and so the day search can still find it. */
                const das = computeDasLabel(id, targetDateStr).replace(/^\s*·\s*/, '');
                const hue = (id * 137) % 360;   // golden-angle → distinct, stable per lot
                return `<span class="item-tag lot-tag" data-lot-id="${id}" data-lot-name="${esc(name)}" data-lot-variety="${esc(variety)}" style="background:hsl(${hue}, 55%, 40%)">${esc(name)}${das ? `<span class="lot-tag-das" data-lot-delay="${id}" title="Tap to set a delay counter">${dasHtml(das)}</span>` : ''}</span>`;
            }).join('');
        } else if (a.activityType !== 'worker_payroll') {
            // A payroll day has no lot by nature, so saying so is noise.
            lotsRow = '<span class="item-tag activity-na-tag" title="Not tied to any lot">No lot</span>';
        }
        // The variety below the title, as a regular neutral tag. The day
        // count that used to sit beside it has gone up to the lot's own chip.
        let lotMetaRow = '';
        if (lotIds.length) {
            const metas = lotIds.map((id) => {
                const name = LOT_NAMES[id] || ('Lot #' + id);
                const variety = LOT_VARIETIES[id] || '';
                return variety ? { name, text: variety } : null;
            }).filter(Boolean);
            const multi = metas.length > 1;
            const inner = metas.map((m) => `<span class="item-tag lot-meta-tag">${esc((multi ? m.name + ' · ' : '') + m.text)}</span>`).join('');
            // Always render the box (even empty) so the DAS refresh can fill it.
            lotMetaRow = `<div class="activity-card-lots activity-card-lotmeta">${inner}</div>`;
        }

        // Badges — irrigation activities show a water-task badge instead of
        // the generic type badge.
        let typeBadge;
        if (a.activityType === 'irrigation') {
            const wt = (a.waterTask && WATER_TASK_LABELS[a.waterTask]) ? a.waterTask : 'irrigate';
            const color = WATER_TASK_COLORS[wt] || '#2f8fd8';
            typeBadge = `<span class="badge water-task-badge" style="--wt:${color}">${SVG.water || '💧'} ${esc(WATER_TASK_LABELS[wt])}</span>`;
        } else if (a.activityType === 'service') {
            const priceTxt = (a.servicePrice != null && a.servicePrice !== '') ? ` <span class="item-tag-price">${((window.ANEE_REGION || {}).symbol || '₱')}${esc(fmtMoney(a.servicePrice))}</span>` : '';
            typeBadge = `<span class="badge service-badge">${SVG.service || '🛠'} Service${priceTxt}</span>`;
        } else if (a.activityType === 'worker_payroll') {
            typeBadge = '';        // it lives beside the kebab now
        } else if (a.activityType === 'reminder_checklist') {
            typeBadge = '';        // the ticked list says what this is
        } else {
            typeBadge = typeLabel ? `<span class="badge badge-green activity-type-badge">${esc(typeLabel)}</span>` : '';
            const dirs = (Array.isArray(a.sprayDirections) ? a.sprayDirections : []).map((d) => SPRAY_DIR_LABELS[d]).filter(Boolean);
            if (dirs.length) typeBadge += `<span class="badge spray-badge" title="Spray direction">${esc(dirs.join(', '))}</span>`;
        }
        // Type chip before the title — keep in sync with activity-card.blade.php.
        const typeIcoClass = a.activityType === 'irrigation' ? 'type-ico-irrigation'
            : (a.activityType === 'service' ? 'type-ico-service'
            : (a.activityType === 'reminder_checklist' ? 'type-ico-reminder' : 'type-ico-task'));
        const typeIcoSvg = a.activityType === 'irrigation' ? SVG.water
            : (a.activityType === 'service' ? SVG.service
            : (a.activityType === 'reminder_checklist' ? SVG.reminder : SVG.task));
        const typeIco = `<span class="type-ico ${typeIcoClass}" aria-hidden="true">${typeIcoSvg}</span>`;
        // Day-0 badge label follows the covered lots: DAP 0 only if every lot is
        // DAP, otherwise DAS 0 (the seeding anchor for DAS/DAT lots).
        const dzMode = (lotIds.length && lotIds.every((id) => lotDayType(id) === 'TREE')) ? 'DOS' : ((lotIds.length && lotIds.every((id) => lotDayType(id) === 'DAP')) ? 'DAP' : 'DAS');
        const dayZeroBadge = isDayZeroFlag
            ? `<span class="badge day-zero-badge" title="This start date is ${dzMode} 0 for its lots">${SVG.star} ${dzMode} 0</span>`
            : '';
        const transplantBadge = isTransplantFlag
            ? `<span class="badge transplant-badge" title="Transplant day. Starts a new DAT count for its lots.">${SVG.star} DAT 0</span>`
            : '';
        const rangeBadge = isRange
            ? `<span class="badge badge-gray range-badge" title="Runs for several days">&rarr; ${esc(MONTH_SHORT[endObj.getMonth()] + ' ' + endObj.getDate())} (${rangeDays}d)</span>`
            : '';
        const hiddenTag = `<span class="badge badge-gray hide-activity-tag"${isHiddenFlag ? '' : ' style="display:none;"'}>Hidden</span>`;

        // Meta strip: workers then materials/services (time chip is added inline below).
        // Not on a payroll card: its checklist above is the roster, and the
        // half/whole chip beside these means nothing for attendance.
        const workerTags = a.activityType === 'worker_payroll' ? '' : workerIds
            .map((id) => `<span class="item-tag worker-tag">${esc(WORKER_NAMES[id] || ('Worker #' + id))}`
                + (workerOffOn(Number(id), (a.targetDate || '').slice(0, 10))
                    ? '<span class="w-forced" title="Day off, but working anyway">on day off</span>' : '')
                + '</span>')
            .join('');

        let itemTags = '';
        (a.items || []).forEach((it) => {
            const name = it.itemName || it.material?.materialName || it.service?.serviceName || 'Item';
            const unit = it.unitOfMeasure || it.material?.unitOfMeasure || '';
            const qty = (it.quantity != null && it.quantity !== '') ? ' &times;' + esc(trimQty(it.quantity)) + (unit ? ' ' + esc(unit) : '') : '';
            const price = (it.unitPrice != null && it.unitPrice !== '') ? ` <span class="item-tag-price">@ ${((window.ANEE_REGION || {}).symbol || '₱')}${esc(fmtMoney(it.unitPrice))}</span>` : '';
            itemTags += `<span class="item-tag material-tag">${esc(name)}${qty}${price}</span>`;
        });

        const descHtml = a.description || '';
        // The day-length chip and the roster, built once and worn twice: on
        // the title's own line from md up, in the meta strip on phones.
        const dayWorkerChips = ((hasChecklist(a) || a.activityType === 'reminder_checklist') ? ''
            : `<span class="meta-time">${SVG.clock} ${esc(timeRequiredLabel(a.timeRequired))}</span>`) + workerTags;
        const imageUrl = a.imageUrl || (a.imagePath ? STORAGE_BASE + '/' + String(a.imagePath).replace(/^\/+/, '') : '');
        const cardImages = (a.images && a.images.length) ? a.images : (imageUrl ? [{ url: imageUrl }] : []);
        const imagesHtml = cardImages.length
            ? `<div class="activity-card-images mt-2" data-lightbox>${cardImages.map((im) => (
                // A voice note is a chip that unfolds its player; a clip
                // plays where it sits; an <img> pointed at an .mp4 is a
                // broken-image glyph. Mirrors activity-card.blade.php.
                (im.kind === 'audio' || /\.(weba|m4a|mp3|ogg|oga|wav|aac|opus)(\?|$)/i.test(im.path || im.url || ''))
                    ? `<button type="button" class="act-voice-chip" data-audio-url="${esc(im.url)}"><img src="${SRV.x_images_voice_recorder_png}" alt="" style="width:.95rem;height:.95rem;object-fit:contain"> Voice note</button>`
                    : (im.kind === 'video' || /\.(mp4|mov|m4v|webm|ogv|3gp)(\?|$)/i.test(im.path || im.url || ''))
                    ? `<video src="${esc(im.url)}" controls playsinline preload="metadata"></video>`
                    : `<img src="${esc(im.url)}" alt="Activity photo" loading="lazy">`)).join('')}</div>`
            : '';
        const nameAttr = esc(a.activityTitle || '');

        const isDoneFlag = boolFlag(a.isDone) ? 1 : 0;
        return `<div class="activity-card prio-${esc(priority)}${isHiddenFlag ? ' is-hidden' : ''}${isDoneFlag ? ' is-done' : ''}" draggable="${(isDoneFlag || !MAY_DRAG) ? 'false' : 'true'}"
     data-id="${a.id}"
     data-is-done="${isDoneFlag}"
     data-tags="${esc(JSON.stringify(Array.isArray(a.tags) ? a.tags : []))}"
     data-labour="${Number(a.labourTotal || 0)}"
     data-labour-parts="${esc(hasChecklist(a) ? '' : labourParts(a.workerPay))}"
     data-materials="${cardGoods(a)}"
     data-errands="${cardErrands(a)}"
     data-target-date="${esc(targetDateStr)}"
     data-target-end-date="${esc(targetEndDateStr)}"
     data-lot-signature="${esc(lotSig)}"
     data-sequence-order="${seqOrder}"
     data-is-day-zero="${isDayZeroFlag}"
     data-is-transplant="${isTransplantFlag}"
     data-activity-type="${esc(a.activityType || '')}"
     data-activity-types="${esc([a.activityType, ...(Array.isArray(a.extraTypes) ? a.extraTypes : [])].filter(Boolean).join(','))}"
     data-is-hidden="${isHiddenFlag}"
     data-search="${esc(searchText)}"
     data-tag-ids="${(a.tagList || []).map((t) => t.id).join(',')}"${lotAccentStyle}>
    <div class="flex items-start justify-between gap-2">
        <div class="flex items-start gap-2.5 min-w-0 grow">
            <!-- The chips and the cost are one run that cannot be broken up;
                 see the twin of this span in partials/activity-card.blade. -->
            <span class="act-head-chips">
            <button type="button" class="done-check${isDoneFlag ? ' is-checked' : ''}${LOCK_EDIT_CLS}" data-id="${a.id}"${LOCK_EDIT}
                title="${esc(editTitle(isDoneFlag ? 'Mark as not done (unlocks editing)' : 'Mark this activity as done'))}"
                aria-pressed="${isDoneFlag ? 'true' : 'false'}" aria-label="Mark activity as done">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </button>
            ${typeIco}
            <button type="button" class="icon-btn star-btn${LOCK_EDIT_CLS}" data-star-btn data-id="${a.id}" data-star="${starOf(a)}"${LOCK_EDIT} title="${esc(editTitle(starOf(a) ? `Marker: ${starName(starOf(a))}` : 'Marker: tap to pick a colour'))}" aria-label="Marker: ${esc(starName(starOf(a)))}">${SVG.star}</button>
            <button type="button" class="icon-btn dd-act-btn${window.__ddPickedAct === String(a.id) ? ' is-picked' : ''}" data-dd-act="${a.id}" title="Count the days from this activity to another one" aria-label="Count days from this activity"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16"/></svg></button>
            <button type="button" class="icon-btn card-menu-btn" data-id="${a.id}" data-name="${nameAttr}" title="Actions"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
            <span class="act-fold-chip" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg></span>
            ${hasChecklist(a) ? '' : costTag(a.labourTotal, a.workerPay)}
            </span>
            <div class="min-w-0 grow">
            <div class="activity-card-lots activity-card-lothead">${isReminderCard
                ? '<span class="badge reminder-head-badge">Reminder checklist</span>'
                : lotsRow}</div>
            <div class="act-title-line">
                <h3 class="activity-card-title">${esc(a.activityTitle || '')}</h3>
                <span class="act-inline-meta">${dayWorkerChips}</span>
            </div>
            <div class="activity-card-badges">
                <span class="pill pill-${esc(priority)}">${esc(priorityCap)}</span>
                ${isReminderCard && lotIds.length ? lotsRow : ''}
                ${typeBadge}
                ${dayZeroBadge}
                ${transplantBadge}
                ${rangeBadge}
                ${hiddenTag}
            </div>
            ${lotMetaRow}
            </div>
        </div>
        <div class="flex items-center shrink-0">
            ${hasChecklist(a) ? '<span class="badge payroll-badge mr-1">Worker checklist</span>' : ''}
            <div class="hidden md:flex items-center gap-0.5 done-hide">
                <button type="button" class="icon-btn hide-activity-toggle${LOCK_EDIT_CLS}" data-id="${a.id}"${LOCK_EDIT} title="${esc(editTitle('Show or hide in presentations and exports'))}" aria-pressed="${isHiddenFlag ? 'true' : 'false'}">${SVG.eye}</button>
                <button type="button" class="icon-btn edit-activity-btn${LOCK_EDIT_CLS}" data-id="${a.id}"${LOCK_EDIT} title="${esc(editTitle('Edit'))}">${SVG.edit}</button>
                <button type="button" class="icon-btn tag-activity-btn${LOCK_EDIT_CLS}" data-id="${a.id}" data-name="${nameAttr}"${LOCK_EDIT} title="${esc(editTitle('Tag a drawing, map or note'))}">${SVG.tag}</button>
                <button type="button" class="icon-btn duplicate-activity-btn${LOCK_EDIT_CLS}" data-id="${a.id}" data-name="${nameAttr}"${LOCK_EDIT} title="${esc(editTitle('Duplicate'))}">${SVG.duplicate}</button>
                <button type="button" class="icon-btn to-draft-activity-btn${LOCK_EDIT_CLS}" data-id="${a.id}" data-name="${nameAttr}"${LOCK_EDIT} title="${esc(editTitle('Move to drafts (hide without deleting)'))}">${SVG.archive}</button>
                <button type="button" class="icon-btn icon-btn-danger delete-activity-btn${LOCK_EDIT_CLS}" data-id="${a.id}" data-name="${nameAttr}"${LOCK_EDIT} title="${esc(editTitle('Delete'))}">${SVG.trash}</button>
            </div>
        </div>
    </div>
    ${descHtml ? `<div class="activity-description-content text-sm text-gray-700 mt-2" data-lightbox>${descHtml}</div>` : ''}
    ${imagesHtml}
    <div class="activity-meta">
        <span class="am-phone">${dayWorkerChips}</span>
        ${itemTags}
    </div>
    ${payrollChecklist(a)}
    ${reminderChecklist(a)}
    <div class="activity-tags">${activityTagChips(a.tags)}</div>
</div>`;
    }

    /* Things an activity points at — a drawing, a map, a note. The chip holds
       only a name and a way in; the thing itself stays where it lives. */
    const TAG_ICON = {
        drawing: 'M4 20l4-1L20 7a2 2 0 00-3-3L5 16l-1 4zM14 6l4 4',
        map: 'M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2',
        note: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    };
    /* A payroll day's roster, on the card. Same markup as the Blade renderer:
       tick who turned up without opening anything. */
    /** A reminder checklist on the card. Mirrors activity-card.blade.php. */
    function reminderChecklist(a) {
        if (a.activityType !== 'reminder_checklist') return '';
        const rows = (a.reminders || []).filter((r) => r && r.text);
        if (!rows.length) return '';
        let spend = 0, earn = 0;
        const body = rows.map((r, i) => {
            const kind = r.kind === 'expense' || r.kind === 'income' ? r.kind : 'none';
            const amt = Number(r.amount) || 0;
            if (r.done && kind === 'expense') spend += amt;
            if (r.done && kind === 'income') earn += amt;
            const money = kind === 'none' || !amt ? ''
                : `<span class="act-rem-amt is-${kind}">${kind === 'income' ? '+' : '−'}${esc(money2(amt))}</span>`;
            /* Ticking an errand writes a money row, so it takes the same right
               as any other change to the plan — no per-worker exception like
               the payroll roster has. Drawn greyed rather than dropped, and
               mirrored in activity-card.blade.php. */
            return `<label class="act-rem-row${r.done ? ' is-done' : ''}${LOCK_EDIT_CLS}" data-rem-index="${i}" title="${esc(editTitle('Tick when done'))}">
                <input type="checkbox"${r.done ? ' checked' : ''}${LOCK_EDIT}>
                <span class="act-rem-name">${esc(r.text)}</span>
                ${money}
            </label>`;
        }).join('');
        const totals = [];
        if (spend > 0) totals.push(`<span>To spend</span><span class="act-rem-amt is-expense">${esc(money2(spend))}</span>`);
        if (earn > 0) totals.push(`<span>To collect</span><span class="act-rem-amt is-income">${esc(money2(earn))}</span>`);
        const totalRow = totals.map((t) => `<div class="act-rem-total">${t}</div>`).join('');
        return `<div class="act-rem" data-rem-activity="${esc(a.id)}">${body}${totalRow}</div>`;
    }
    const money2 = (n) => money(n);

    const hasChecklist = (a) => a.activityType === 'worker_payroll' || !!a.workerChecklist;

    function payrollChecklist(a) {
        // A payroll day always keeps a roster; any other task keeps one if it
        // was asked to. Mirrors hasWorkerChecklist() on the model.
        if (a.activityType !== 'worker_payroll' && !a.workerChecklist) return '';
        const pay = a.workerPay || {};
        const ids = Object.keys(pay);
        if (!ids.length) return '';
        const date = (a.targetDate || '').slice(0, 10);
        return `<div class="act-check" data-att-date="${esc(date)}">`
            + ids.map((id) => {
                const w = pay[id];
                const here = w.present !== false;
                const forced = workerOffOn(Number(id), date)
                    ? '<span class="w-forced" title="Marked off this day">on day off</span>' : '';
                // Anyone who can edit may move any tick; a worker may move
                // only their own, and only where the task allows it.
                const mine = ME_WORKER_ID && Number(ME_WORKER_ID) === Number(id);
                const mayTick = CAN_EDIT || (mine && a.workerSelfCheck);
                return `<label class="act-check-row${here ? '' : ' is-out'}${mine ? ' is-me' : ''}${mayTick ? '' : ' is-locked'}" data-att-worker="${esc(id)}">
                    <input type="checkbox"${here ? ' checked' : ''}${mayTick ? '' : ' disabled'}>
                    <span class="act-check-name">${esc(w.name || 'Worker')}${forced}</span>
                    <span class="act-check-pay">${esc(money(w.total || 0))}</span>
                </label>`;
            }).join('')
            + `<div class="act-check-total"><span>To pay</span><span data-att-total>${esc(money(
                ids.reduce((t, id) => t + (pay[id].present === false ? 0 : (pay[id].total || 0)), 0)
            ))}</span></div>`
            + '</div>';
    }

    /* Ticking on the card is the same act as ticking in the attendance sheet,
       so it goes through the same endpoint and the day's figure follows. */
    document.addEventListener('change', async (e) => {
        const box = e.target.closest('.act-check input[type=checkbox]');
        if (!box) return;
        const row = box.closest('[data-att-worker]');
        const date = box.closest('[data-att-date]')?.getAttribute('data-att-date');
        if (!row || !date) return;
        row.classList.toggle('is-out', !box.checked);

        // Move the day's figure now, not when the server answers. The card
        // carries what this person costs, so the sum can be adjusted here and
        // the header follows in the same breath as the tick.
        const card = row.closest('.activity-card');
        const worth = Number((row.querySelector('.act-check-pay')?.textContent || '').replace(/[^0-9.]/g, '')) || 0;
        const retotal = () => {
            const block = row.closest('.act-check');
            const out = block?.querySelector('[data-att-total]');
            if (!out) return;
            let sum = 0;
            block.querySelectorAll('.act-check-row').forEach((r) => {
                if (r.querySelector('input')?.checked) {
                    sum += Number((r.querySelector('.act-check-pay')?.textContent || '').replace(/[^0-9.]/g, '')) || 0;
                }
            });
            out.textContent = money(sum);
        };
        if (card) {
            const was = Number(card.getAttribute('data-labour')) || 0;
            card.setAttribute('data-labour', String(Math.max(0, was + (box.checked ? worth : -worth))));
            retotal();
            paintAllDayCash();
        }

        try {
            await api(U.attendanceMark(), {
                method: 'POST',
                body: { date, workerId: parseInt(row.getAttribute('data-att-worker'), 10), present: box.checked ? 1 : 0 },
            });
        } catch (err) {
            // Put the tick and the figure back exactly as they were.
            box.checked = !box.checked;
            row.classList.toggle('is-out', !box.checked);
            if (card) {
                const now = Number(card.getAttribute('data-labour')) || 0;
                card.setAttribute('data-labour', String(Math.max(0, now + (box.checked ? worth : -worth))));
                retotal();
                paintAllDayCash();
            }
            toast(err.message || 'Could not save that.', 'error');
        }
    });

    /* ---- Ticking a reminder off the card ----------------------------------
     * The tick is the point of a reminder checklist, so it happens on the
     * card, and the money follows straight away: the server turns a ticked
     * line into an ordinary day expense or day income row, which is what the
     * day header is reading. The board reloads that day's cash from the
     * server rather than guessing at it here. */
    document.addEventListener('change', async (e) => {
        const box = e.target.closest('.act-rem-row input[type=checkbox]');
        if (!box) return;
        const row = box.closest('[data-rem-index]');
        const wrap = box.closest('[data-rem-activity]');
        if (!row || !wrap) return;

        row.classList.toggle('is-done', box.checked);
        try {
            const res = await api(U.reminderToggle(), {
                method: 'POST',
                body: {
                    activityId: parseInt(wrap.getAttribute('data-rem-activity'), 10),
                    index: parseInt(row.getAttribute('data-rem-index'), 10),
                    done: box.checked ? 1 : 0,
                },
            });
            paintReminderTotals(wrap, res.data);
            // The errands still to buy move with the tick: a ticked one becomes the day's expense.
            const remCard = box.closest('.activity-card');
            if (remCard && res.data && res.data.errandSpend !== undefined) remCard.setAttribute('data-errands', String(Number(res.data.errandSpend) || 0));
            // A ticked line may have added money to the day; ask the server
            // what the day costs now rather than adding it up twice.
            await refreshDayMoney((box.closest('.date-group')?.getAttribute('data-date') || '').trim());
        } catch (err) {
            box.checked = !box.checked;
            row.classList.toggle('is-done', box.checked);
            toast(err.message || 'Could not save that.', 'error');
        }
    });

    /** Re-read one day's expenses, so the header pill and the expense strip
     *  catch up with a tick that just added or removed money. */
    async function refreshDayMoney(dateKey) {
        if (!dateKey || MONEY_HIDDEN) return;
        try {
            const res = await api(U.dayExpenseList(dateKey));
            DAY_EXPENSES[dateKey] = (res && res.data) || [];
            renderExpenseBlockFor(dateKey);
            paintAllDayCash();
        } catch (err) { /* the tick still stands; the pill catches up on reload */ }
    }

    /** Redraw the "to spend" / "to collect" lines under one checklist. */
    function paintReminderTotals(wrap, data) {
        $qsa('.act-rem-total', wrap).forEach((el) => el.remove());
        const add = (label, amount, tone) => {
            if (!(amount > 0)) return;
            wrap.insertAdjacentHTML('beforeend',
                `<div class="act-rem-total"><span>${label}</span><span class="act-rem-amt is-${tone}">${esc(money(amount))}</span></div>`);
        };
        add('To spend', Number(data?.expenseTotal) || 0, 'expense');
        add('To collect', Number(data?.incomeTotal) || 0, 'income');
    }

    /* WHAT THIS ACTIVITY COSTS, and who it is spent on.
     *
     * Both used to be printed in a line at the bottom of the card. The figure
     * has moved up beside the fold chevron, where it can be read without
     * opening the card; the breakdown has no room up there, so it rides the
     * tag's tooltip and an attribute on the card.
     *
     * That attribute is what the day's cash sheet reads. It used to scrape
     * the text out of the line at the bottom, so taking the line away would
     * have emptied the "who" column of every wage row in that sheet. A fact
     * the page needs belongs in an attribute, not in a sentence somebody else
     * is parsing.
     *
     * Twin of $labourParts / $showCost in partials/activity-card.blade.php. */
    function labourParts(pay) {
        return Object.values(pay || {})
            .map((p) => {
                const len = p.effectivePart === 'half' ? '½d' : (p.effectivePart === 'whole' ? '1d' : '');

                return `${p.name || 'Worker'}${len ? ' ' + len : ''} ${money(p.total)}`;
            })
            .join(' · ');
    }
    /* What a card hands the day's cash pill besides its wages (2026-10-22): its priced lines and a
       service task's own price, and an errand list's expense errands not ticked yet. The server says
       both (goodsTotal, errandSpend); a card drawn from older data works them out the same way. */
    function cardGoods(a) {
        if (a.goodsTotal !== undefined && a.goodsTotal !== null) return Number(a.goodsTotal) || 0;
        return (Number(a.materialsTotal) || 0) + (a.activityType === 'service' ? (Number(a.servicePrice) || 0) : 0);
    }
    function cardErrands(a) {
        if (a.errandSpend !== undefined && a.errandSpend !== null) return Number(a.errandSpend) || 0;
        if (a.activityType !== 'reminder_checklist' || !Array.isArray(a.reminders)) return 0;
        return a.reminders.reduce((t, r) => t + (r && r.kind === 'expense' && !r.done ? (Number(r.amount) || 0) : 0), 0);
    }
    function costTag(total, pay) {
        if (!total || Number(total) <= 0) return '';

        /* Both figures, and CSS picks. The tag stands in a row of five chips
         * and on a 360px phone the exact peso pushed it off that row onto a
         * line of its own; the short form fits where the long one cannot.
         * Decided by the stylesheet rather than by measuring, so it costs
         * nothing per card on a board with two hundred of them. */
        return `<span class="act-cost-tag" title="${esc(labourParts(pay))}">`
            + `<span class="acx-full">${esc(money(total))}</span>`
            + `<span class="acx-short">${esc(moneyShort(total))}</span></span>`;
    }

    function activityTagChips(tags) {
        return (Array.isArray(tags) ? tags : []).map((t) => {
            const kind = t.kind || 'note';
            return `<a class="act-tag" href="${esc(t.url || '#')}" data-kind="${esc(kind)}" data-url="${esc(t.url || '')}" title="Open this ${esc(kind)}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="${TAG_ICON[kind] || TAG_ICON.note}"/></svg>
                ${esc(t.label || kind)}
            </a>`;
        }).join('');
    }

    /* ---- Tagging an activity --------------------------------------------
     * The drawing, the map and the note already exist somewhere. Tagging
     * points at one; it never copies it, so editing it later is still done in
     * the one place it lives. */
    let TAG_FOR = null, TAGGABLES = null, TAG_TAB = 'drawing';

    function paintCardTags(id, tags) {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        const row = card && card.querySelector('.activity-tags');
        if (row) row.innerHTML = activityTagChips(tags);
    }

    function paintTagCurrent(tags) {
        const box = $id('activityTagCurrent');
        if (!box) return;
        box.innerHTML = (tags && tags.length)
            ? '<p class="text-xs font-bold text-gray-400 mb-1">On this activity</p>'
                + tags.map((t, i) => `<div class="flex items-center gap-2 py-1">
                        <span class="act-tag" style="cursor:default">${esc(t.label || t.kind)}</span>
                        <button type="button" class="icon-btn icon-btn-danger ml-auto" data-untag="${i}" title="Remove this tag">${SVG.trash}</button>
                    </div>`).join('')
            : '';
    }

    /* What is already on this activity, by kind and ref, so a row can say
       "tagged" instead of offering the same thing twice. */
    let TAG_CURRENT = [];
    const TG_ICON = {
        drawing: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l4-1L20 7a2 2 0 0 0-3-3L5 16l-1 4zM14 6l4 4"/></svg>',
        map: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 20l-5-2V6l5 2m0 12l6-2m-6 2V8m6 10l5 2V8l-5-2m0 12V6M9 8l6-2"/></svg>',
        note: '📝',
    };
    const TICK_SVG = '<span class="tg-tick" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></span>';
    function paintTagList() {
        const box = $id('activityTagList');
        if (!box) return;
        const rows = (TAGGABLES && TAGGABLES[TAG_TAB === 'drawing' ? 'drawings' : (TAG_TAB === 'map' ? 'maps' : 'notes')]) || [];
        const on = (ref) => TAG_CURRENT.some((t) => t && t.kind === TAG_TAB && String(t.ref) === String(ref));
        if (!rows.length) {
            const word = TAG_TAB === 'drawing' ? 'drawing' : (TAG_TAB === 'map' ? 'map' : 'note');
            box.innerHTML = `<div class="tg-empty"><span class="e">${TAG_TAB === 'note' ? '📝' : (TAG_TAB === 'map' ? '🗺️' : '✏️')}</span>Nothing to tag yet. Make a ${word} first and it shows up here.</div>`;
            return;
        }
        // A picture that fails to arrive leaves the stamp's own glyph showing,
        // not a broken frame: the file may be gone; the thing it stood for is not.
        const shot = (r, kind) => `<span class="tg-shot">${r.thumb ? `<img src="${esc(r.thumb)}" alt="" loading="lazy" onload="this.classList.add('is-loaded')" onerror="this.remove()">` : ''}<span class="tg-ph">${TG_ICON[kind]}</span>${TICK_SVG}</span>`;
        if (TAG_TAB === 'drawing' || TAG_TAB === 'map') {
            box.innerHTML = `<div class="tg-grid">${rows.map((r) => `
                <button type="button" class="tg-card${on(r.ref) ? ' is-on' : ''}" data-pick="${esc(r.ref)}" title="${on(r.ref) ? 'Already tagged. Tap to tag again.' : 'Tag this ' + TAG_TAB}">
                    ${shot(r, TAG_TAB)}
                    <span class="tg-meta"><b>${esc(r.label || 'Untitled')}</b><small>${esc([r.when, r.meta].filter(Boolean).join(' · '))}</small></span>
                </button>`).join('')}</div>`;
            return;
        }
        box.innerHTML = `<div class="tg-rows">${rows.map((r) => `
            <button type="button" class="tg-row${on(r.ref) ? ' is-on' : ''}" data-pick="${esc(r.ref)}">
                <span class="tg-row-e">${r.thumb ? `<img src="${esc(r.thumb)}" alt="" loading="lazy" onerror="this.remove()">` : TG_ICON.note}</span>
                <span class="tg-row-body"><b>${esc(r.label || 'Untitled')}</b>${r.excerpt ? `<p>${esc(r.excerpt)}</p>` : ''}<small>${esc([r.when, r.meta].filter(Boolean).join(' · '))}</small></span>
                ${TICK_SVG}
            </button>`).join('')}</div>`;
    }

    /* ---- Advanced info: what went on this ground before ---------------
     * The question in front of a task is nearly always "when did this lot
     * last get a herbicide" — and the board held the answer while making a
     * person scroll weeks of it to find out. */
    const ADV_URL = SRV.ADV_URL + '?scheduleId=' + SCHEDULE_ID;

    function advGap(n) {
        // Counted back from this task's own date, so "ago" would be a lie for
        // anything planned. "Before" is true whichever side of today it sits.
        if (n === 0) return 'same day';
        return n + ' day' + (n === 1 ? '' : 's') + ' before';
    }

    function advRow(r) {
        const none = r.daysBefore === null || r.daysBefore === undefined;
        return `<div class="adv-row${none ? ' is-none' : ''}">
            <span class="adv-lbl">${esc(r.label)}</span>
            ${none
                ? '<span class="adv-none">never on this ground</span>'
                : `<span class="adv-n">${r.daysBefore}</span>
                   <span class="adv-when">${esc(advGap(r.daysBefore))}<small>${esc(r.when || '')}${r.title ? ' · ' + esc(r.title) : ''}</small></span>`}
        </div>`;
    }

    function advList(rows) {
        return '<div class="adv-list">' + rows.map(advRow).join('') + '</div>';
    }

    /* A section wears its own card — head inside it, rows on its ground. */
    function advCard(title, inner, extraCls) {
        return `<div class="adv-card${extraCls ? ' ' + extraCls : ''}"><p class="adv-head">${esc(title)}</p>${inner}</div>`;
    }

    /* The answer, in words, before the table says it again in numbers. The
     * person opening this sheet has one question and it is nearly always this
     * one; making them read a table to find it was the whole complaint. */
    function advLede(r) {
        const none = r.daysBefore === null || r.daysBefore === undefined;
        return `<div class="adv-lede${none ? ' is-none' : ''}">
            <div class="adv-lede-k">Last ${esc(String(r.label).toLowerCase())} on this ground</div>
            <div class="adv-lede-a">${none ? 'Never. This is the first.' : esc(advGap(r.daysBefore))}</div>
            ${none ? '' : `<div class="adv-lede-s">${esc(r.when || '')}${r.title ? ' · ' + esc(r.title) : ''}</div>`}
        </div>`;
    }

    async function openAdvancedInfo(id, name) {
        $id('advInfoTitle').textContent = name || 'Past work here';
        $id('advInfoBody').innerHTML = '<p class="text-sm text-gray-500 text-center py-6">Loading…</p>';
        $id('advInfoSub').textContent = '';
        openSheet('advInfoSheet');
        try {
            const res = await api(ADV_URL + '&id=' + id);
            const d = res.data || {};
            const lots = (d.lots || []).length ? d.lots.join(', ') : 'every lot';
            $id('advInfoSub').textContent = `${d.activity?.date || ''} · ${lots}`
                + (d.activity?.types?.length ? ' · ' + d.activity.types.join(' + ') : '');
            /* Three tiers, and only the first two are shown. A foliar spray
             * raises questions about what else has been on those leaves; the
             * last granular answers a different question, so it waits behind
             * a button instead of crowding the one they asked. */
            const rows = d.rows || [];
            /* Only ground with a history. A list padded with "never on this
             * ground" rows answered questions nobody asked — the lede keeps
             * its honest "Never — this is the first" for the kind the task
             * itself is, and everything listed under it actually happened. */
            const happened = (r) => r.daysBefore !== null && r.daysBefore !== undefined;
            const own = rows.filter((r) => r.own);
            const kin = rows.filter((r) => !r.own && r.related && happened(r));
            const rest = rows.filter((r) => !r.own && !r.related && happened(r));

            let html = '';
            if (own.length) html += advLede(own[0]);
            const ownMore = own.slice(1).filter(happened);
            if (ownMore.length) html += advCard('Also this kind of work', advList(ownMore));
            if (kin.length) {
                html += advCard(d.narrowed ? 'Worth knowing before you mix' : 'On this ground', advList(kin));
            }
            if (rest.length) {
                // The count rides the button as a badge and the chevron says
                // which way this goes, so the label can stay the same words in
                // both states instead of rewriting itself.
                html += `<div class="adv-card">`
                    + `<button type="button" class="adv-more" id="advMore" aria-expanded="false" aria-controls="advRest">`
                    + `<span>From other kinds of work</span>`
                    + `<span class="adv-more-n">${rest.length}</span>`
                    + `<svg class="adv-more-chev" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>`
                    + `</button>`
                    + `<div class="adv-rest" id="advRest" aria-hidden="true"><div class="adv-rest-in">${advList(rest)}</div></div>`
                    + `</div>`;
            }
            // All quiet is an answer too — say it, rather than showing a
            // sheet of nothing but the footnote.
            if (!html) {
                html = '<div class="adv-card"><p class="adv-empty">No earlier work on this ground before this task.</p></div>';
            }
            html += '<p class="adv-foot">Counted from this task’s date, for the lots it covers. Only work that really happened is listed. Drafts do not count.</p>';
            $id('advInfoBody').innerHTML = html;

            const more = $id('advMore');
            if (more) {
                more.addEventListener('click', () => {
                    const box = $id('advRest');
                    const open = !box.classList.contains('is-open');
                    // Armed only for this fold, then disarmed — the sheet
                    // relayouts constantly and 1fr resolves against content.
                    box.classList.add('is-folding');
                    box.classList.toggle('is-open', open);
                    box.setAttribute('aria-hidden', open ? 'false' : 'true');
                    more.setAttribute('aria-expanded', open ? 'true' : 'false');
                    setTimeout(() => box.classList.remove('is-folding'), 300);
                });
            }
        } catch (err) {
            $id('advInfoBody').innerHTML = `<p class="text-sm text-red-600 text-center py-6">${esc(err.message || 'Could not read that.')}</p>`;
        }
    }

    async function openActivityTagSheet(id, name) {
        TAG_FOR = id;
        $id('activityTagTitle').textContent = name ? `Tag: ${name}` : 'Tag this activity';
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        let current = [];
        try { current = JSON.parse(card?.getAttribute('data-tags') || '[]'); } catch (_) { current = []; }
        TAG_CURRENT = current;
        paintTagCurrent(current);
        $id('activityTagList').innerHTML = '<p class="text-sm text-gray-400 py-2">Loading…</p>';
        openSheet('activityTagSheet');
        try {
            const res = await api(U.taggables());
            TAGGABLES = res.data || {};
            paintTagList();
        } catch (err) {
            $id('activityTagList').innerHTML = '<p class="text-sm text-red-500 py-2">Could not load what there is to tag.</p>';
        }
    }

    function rememberTags(id, tags) {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        if (card) card.setAttribute('data-tags', JSON.stringify(tags || []));
        paintCardTags(id, tags);
        TAG_CURRENT = tags || [];
        paintTagCurrent(tags || []);
        paintTagList();
    }

    document.addEventListener('click', async (e) => {
        const tab = e.target.closest('[data-tag-tab]');
        if (tab) {
            TAG_TAB = tab.getAttribute('data-tag-tab');
            $qsa('#activityTagTabs [data-tag-tab]').forEach((b) => b.classList.toggle('is-on', b === tab));
            paintTagList();
            return;
        }
        const pick = e.target.closest('[data-pick]');
        if (pick && TAG_FOR) {
            if (!mayEditBoard()) return;   // the sheet's own door is greyed; this is the second lock
            const ref = pick.getAttribute('data-pick');
            const rows = (TAGGABLES && TAGGABLES[TAG_TAB === 'drawing' ? 'drawings' : (TAG_TAB === 'map' ? 'maps' : 'notes')]) || [];
            const row = rows.find((r) => String(r.ref) === ref);
            if (!row) return;
            try {
                const res = await api(U.tag(), { method: 'POST', body: { activityId: TAG_FOR, kind: TAG_TAB, ref, label: row.label || TAG_TAB, url: row.url } });
                rememberTags(TAG_FOR, res.data.tags);
                toast('Tagged.');
            } catch (err) { toast(err.message || 'Could not tag that.', 'error'); }
            return;
        }
        const untag = e.target.closest('[data-untag]');
        if (untag && TAG_FOR) {
            if (!mayEditBoard()) return;
            try {
                const res = await api(U.untag(), { method: 'DELETE', body: { activityId: TAG_FOR, index: parseInt(untag.getAttribute('data-untag'), 10) } });
                rememberTags(TAG_FOR, res.data.tags);
            } catch (err) { toast(err.message || 'Could not remove that tag.', 'error'); }
            return;
        }
        // A drawing opens where it can be looked at; a map and a note are
        // modules, so their chip is a plain link the shell already handles.
        const chip = e.target.closest('.act-tag[data-kind="drawing"]');
        if (chip && chip.getAttribute('data-url')) {
            e.preventDefault();
            if (typeof window.openNoteLightbox === 'function') window.openNoteLightbox('image', chip.getAttribute('data-url'));
            else window.open(chip.getAttribute('data-url'), '_blank', 'noopener');
        }
    });

    /* ---- What to bring to the field that day ------------------------------
     * Wages for everyone on the day's activities plus any extra expense logged
     * against it. Read off the board rather than recomputed: each card already
     * carries the total the server worked out for it, so the pill can never
     * disagree with the lines under the cards. */
    /* STOCK BOUGHT BY HAND ON A DAY: the shed's own lines for the day
       (a delivery or an opening count with a price), never a purchase an
       activity declared -- that one is on the activity's own materials. */
    function _stockBuysFor(dateKey) {
        const rows = (dateKey && Array.isArray(DAY_IV_NOTES[dateKey])) ? DAY_IV_NOTES[dateKey] : [];
        return rows.filter((r) => !r.activityId && Number(r.amount) > 0);
    }
    function dayCashTotal(group) {
        const dateKey = (group.getAttribute('data-date') || '').trim();
        const labour = $qsa('.activity-card[data-labour]', group)
            .reduce((t, c) => t + (Number(c.getAttribute('data-labour')) || 0), 0);
        // Materials and services priced on the day's activities, and stock
        // bought by hand that day (the owner's ask, 2026-09-15: the shed's
        // money is the day's money too).
        const materials = $qsa('.activity-card[data-materials]', group)
            .reduce((t, c) => t + (Number(c.getAttribute('data-materials')) || 0), 0);
        const stock = _stockBuysFor(dateKey).reduce((t, r) => t + (Number(r.amount) || 0), 0);
        const extra = _expenseRowsFor(dateKey).reduce((t, r) => t + (Number(r.amount) || 0), 0);
        // Errands still to buy that day (a ticked one is an extra expense already).
        const errands = $qsa('.activity-card[data-errands]', group)
            .reduce((t, c) => t + (Number(c.getAttribute('data-errands')) || 0), 0);
        return labour + materials + stock + extra + errands;
    }
    /** What a day's cash pill says now: its total, 0 when it has none. */
    function dayCashNow(dateKey) {
        const g = $qs(`#activitiesList .date-group[data-date="${dateKey}"]`);
        return g ? dayCashTotal(g) : 0;
    }
    /** A day's pill, pulsed once when its figure is no longer `was`. */
    function bumpDayCash(dateKey, was) {
        if (dayCashNow(dateKey) === Number(was || 0)) return;
        $qsa(`#activitiesList .date-group[data-date="${dateKey}"] .date-header-cash`).forEach((pill) => {
            pill.classList.remove('is-bumped');
            void pill.offsetWidth;
            pill.classList.add('is-bumped');
            clearTimeout(pill.__bumpT);
            pill.__bumpT = setTimeout(() => pill.classList.remove('is-bumped'), 1100);
        });
    }
    function paintDayCash(group) {
        const pill = group.querySelector('.date-header-cash');
        if (!pill) return;
        const total = dayCashTotal(group);
        /* WHILE A STRETCH IS BEING TOTALLED, EVERY DATED DAY OFFERS AN END.
         *
         * The pill normally stays out of the way on a day that costs nothing.
         * But "what did this week cost" is a question about a week, not about
         * whichever days happened to have money at its edges - and with the
         * free days unpickable, a Monday-to-Sunday answer was only available
         * if Monday and Sunday both had wages on them. They go away again
         * with the mode. */
        const dateKey = (group.getAttribute('data-date') || '').trim();
        const picking = document.body.classList.contains('cash-range-on')
            && !!dateKey && dateKey !== '__no-date__';

        // Each written only when it differs: an attribute set to what it
        // already says is still a mutation, and this runs for every day.
        const gone = total <= 0 && !picking;
        if (pill.hidden !== gone) pill.hidden = gone;
        pill.classList.toggle('is-free', total <= 0 && picking);
        if (total > 0 || picking) {
            // The exact figure is kept on the element, because when the line
            // will not hold it the pill is rewritten short and the number it
            // was rounded from would otherwise be gone.
            if (pill.dataset.total !== String(total)) pill.dataset.total = String(total);
            /* REWRITTEN ONLY WHEN IT SAYS SOMETHING DIFFERENT.
             *
             * The board watches its own list for changes and repaints these
             * pills whenever it sees one - so a pill rewritten with the very
             * same figure was a change, which caused a repaint, which caused
             * a change. Measured at about eight rounds a second once anything
             * set it off, and the mirror, whose rebuild waits for the board to
             * go quiet for 220ms, never once got its turn: it sat showing the
             * days as they were before.
             *
             * Compared by a signature rather than by the HTML, because the
             * browser re-serialises what it parsed and the string that went in
             * is not always the string that comes back out.
             *
             * A day that costs nothing says so with a dash rather than a
             * ledger-perfect zero: it is only on the board at all so it can be
             * picked as an end of a stretch, and eight of them reading "0.00"
             * turns a row of facts into a row of noise. */
            const sig = total > 0 ? 'm' + total : 'free';
            if (pill.dataset.cashSig !== sig) {
                pill.dataset.cashSig = sig;
                delete pill.dataset.short;
                pill.innerHTML = total > 0
                    ? `${SVG.wallet}<span>${esc(money(total))}</span>`
                    : `${SVG.wallet}<span>0</span>`;
            }
            const tip = total > 0
                ? 'Cash to prepare for this day: wages, materials, services, stock bought, errands and extra expenses'
                : 'Nothing costed on this day';
            if (pill.title !== tip) pill.title = tip;
        } else {
            if (pill.firstChild) pill.textContent = '';
            delete pill.dataset.total;
            delete pill.dataset.short;
            delete pill.dataset.cashSig;
        }

        // The forecast, the cost and the growth stage share a second line.
        // CSS order puts them after everything else; the break is what makes
        // "after" mean "next line" — and the header itself is asked what is
        // down there, so no one painter has to know about the others.
        const header = group.querySelector('.date-header');
        syncRowBreak(header);
        // The cost is the widest thing on that line, so it is the arrival
        // most likely to push it over. Re-fit with what is there now.
        fitDayFacts(header, dayStageLots(group));
    }

    /** How many lots the day's stage pill is standing for, if it has one. */
    function dayStageLots(group) {
        const pill = group?.querySelector('.date-header-stage:not([hidden])');
        const n = Number(pill?.dataset.lots);
        return Number.isFinite(n) ? n : NaN;
    }
    /* A number nobody can check is a number nobody trusts. Tapping it shows
       the same arithmetic in longhand: one line per activity with who is on
       it, one line per extra expense, and the total they add up to. */
    function openDayCash(group) {
        const dateKey = (group.getAttribute('data-date') || '').trim();
        const wages = [];
        $qsa('.activity-card[data-labour]', group).forEach((card) => {
            const amount = Number(card.getAttribute('data-labour')) || 0;
            if (amount <= 0) return;
            wages.push({
                name: (card.querySelector('.activity-card-title')?.textContent || 'Activity').trim(),
                // From the card's own attribute: the line this used to be
                // scraped out of has moved up into a tag beside the chevron.
                detail: (card.getAttribute('data-labour-parts') || '').trim(),
                amount,
            });
        });
        const extras = _expenseRowsFor(dateKey).map((r) => ({
            name: r.note || 'Extra expense', detail: '', amount: Number(r.amount) || 0,
        }));
        // Materials and services on the day's activities, then stock bought
        // by hand that day from the shed.
        const goods = [];
        $qsa('.activity-card[data-materials]', group).forEach((card) => {
            const amount = Number(card.getAttribute('data-materials')) || 0;
            if (amount <= 0) return;
            goods.push({
                name: (card.querySelector('.activity-card-title')?.textContent || 'Activity').trim(),
                detail: 'materials and services on this activity',
                amount,
            });
        });
        _stockBuysFor(dateKey).forEach((r) => {
            goods.push({
                name: (r.reason === 'open' ? 'Opening stock: ' : 'Stock bought: ') + (r.name || 'item'),
                detail: (r.says || '') + (r.note ? ' · ' + r.note : ''),
                amount: Number(r.amount) || 0,
            });
        });

        // Errand lists: the expense errands not ticked yet.
        $qsa('.activity-card[data-errands]', group).forEach((card) => {
            const amount = Number(card.getAttribute('data-errands')) || 0;
            if (amount <= 0) return;
            extras.push({
                name: (card.querySelector('.activity-card-title')?.textContent || 'Errands').trim(),
                detail: 'errands still to buy on this list',
                amount,
            });
        });

        const wageSum = wages.reduce((t, r) => t + r.amount, 0);
        const goodsSum = goods.reduce((t, r) => t + r.amount, 0);
        const extraSum = extras.reduce((t, r) => t + r.amount, 0);
        const grand = wageSum + goodsSum + extraSum;
        const share = grand > 0 ? Math.round((wageSum / grand) * 100) : 0;

        const line = (r, tone) => `<div class="dc-row">
            <span class="dc-dot dc-dot-${tone}"></span>
            <span class="dc-name">${esc(r.name)}${r.detail ? `<span class="dc-detail">${esc(r.detail)}</span>` : ''}</span>
            <span class="dc-amt">${esc(money(r.amount))}</span>
        </div>`;

        const section = (title, tone, icon, list, sum) => !list.length ? '' : `
            <div class="dc-sec dc-sec-${tone}">
                <div class="dc-sec-head">
                    <span class="dc-sec-ico">${icon}</span>
                    <span class="dc-sec-title">${esc(title)}</span>
                    <span class="dc-sec-sum">${esc(money(sum))}</span>
                </div>
                <div class="dc-sec-body">${list.map((r) => line(r, tone)).join('')}</div>
            </div>`;

        const ICON_WAGES = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-1a4 4 0 00-4-4h-1M9 11a4 4 0 100-8 4 4 0 000 8zm8 0a3 3 0 100-6M2 20v-1a5 5 0 015-5h4a5 5 0 015 5v1H2z"/></svg>';
        const ICON_EXTRA = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v10M14.4 9.4a2.3 2.3 0 00-2.4-1.3c-1.3.1-2.3.8-2.3 1.9s1 1.7 2.5 1.9 2.6.8 2.6 2-1.1 1.9-2.5 1.9a2.4 2.4 0 01-2.4-1.3"/></svg>';

        const ICON_GOODS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>';
        const counts = [
            wages.length ? wages.length + (wages.length === 1 ? ' activity' : ' activities') : '',
            goods.length ? goods.length + (goods.length === 1 ? ' purchase' : ' purchases') : '',
            extras.length ? extras.length + (extras.length === 1 ? ' expense' : ' expenses') : '',
        ].filter(Boolean).join(' · ');

        $id('dayCashTitle').textContent = 'Cash for ' + prettyDateFull(dateKey);
        $id('dayCashBody').innerHTML = `
            <div class="dc-hero">
                <span class="dc-hero-label">Cash to prepare</span>
                <span class="dc-hero-amt">${esc(money(grand))}</span>
                <span class="dc-hero-sub">${esc(prettyDateFull(dateKey))}${counts ? ' · ' + esc(counts) : ''}</span>
                ${wageSum > 0 && extraSum > 0 ? `<span class="dc-split" title="Wages ${share}% · expenses ${100 - share}%"><span class="dc-split-wages" style="width:${share}%"></span></span>` : ''}
            </div>
            ${section('Wages', 'wages', ICON_WAGES, wages, wageSum)}
            ${section('Materials, services and stock', 'goods', ICON_GOODS, goods, goodsSum)}
            ${section('Errands and extra expenses', 'extra', ICON_EXTRA, extras, extraSum)}
            <p class="dc-foot">${wages.length
                ? 'Wages come from each activity. A worker with no half or whole day set is paid for as long as the task takes.'
                : 'No wages yet. Nobody is assigned to this day.'}</p>`;
        openSheet('dayCashSheet');
    }
    /* ---- What a stretch of days costs ---------------------------------
     *
     * The day pill answers "what do I bring on Tuesday". The question under
     * it is "what does this week cost", and the only way to ask it was to
     * open eight days one at a time and add them up on paper.
     *
     * Built the way Date Diff in the mirror is built, because it is the same
     * gesture: turn it on, tap two ends, and the answer appears on BOTH of
     * them so it is there whichever end you are looking at. Tapping a third
     * lets the older of the two go rather than refusing the tap - what people
     * mean by a third tap is "now compare THIS one to that one".
     *
     * Picks are DATE KEYS, not elements. The mirror holds copies of the
     * board's days, so a day picked in one has to be the same day picked in
     * the other; keyed by element they would have been two different picks of
     * the same Tuesday.
     *
     * Painted through classes and data attributes, with the text supplied by
     * CSS rather than written into the pill. The board watches its own list
     * for changes and repaints the day figures whenever it sees any, and that
     * observer is looking at child nodes: rewriting a pill here would set it
     * off, which repaints the pill, which sets it off. Attributes are not
     * watched. It also leaves fitDayFacts - which measures these pills and
     * shortens them when the line will not hold them - with exactly the
     * content its own painter put there.
     *
     * Nothing here asks the server. The wages are already on the cards as
     * data-labour and the extra expenses are already in DAY_EXPENSES, both
     * put there when the page was built, so this answers out in the field off
     * the shelf with no signal at all.
     */
    const CASH_RANGE = { on: false, picks: [], painted: false };

    /** Every day in the stretch that has money on it, and what it has. */
    function cashRangeRows(from, to) {
        const rows = [];
        const seen = new Set();
        $qsa('#activitiesList .date-group').forEach((g) => {
            const d = (g.getAttribute('data-date') || '').trim();
            // ISO dates compare correctly as strings, which is the whole
            // reason this board speaks in them.
            if (!d || d === '__no-date__' || d < from || d > to) return;
            seen.add(d);
            const t = dayCashTotal(g);
            if (t > 0) rows.push({ date: d, total: t });
        });
        /* A day can carry an expense without carrying a card - somebody logs
         * the fuel for a trip on a day nothing was planned - and that day has
         * no group on the board to read it off. It is still money spent
         * inside the stretch, so it is counted. */
        Object.keys(DAY_EXPENSES || {}).forEach((d) => {
            if (seen.has(d) || d < from || d > to) return;
            seen.add(d);
            const t = _expenseRowsFor(d).reduce((sum, r) => sum + (Number(r.amount) || 0), 0)
                + _stockBuysFor(d).reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
            if (t > 0) rows.push({ date: d, total: t });
        });
        // And stock bought on a quiet day: a delivery lands on a rest-day
        // marker, which is not a group on the board either.
        Object.keys(DAY_IV_NOTES || {}).forEach((d) => {
            if (seen.has(d) || d < from || d > to) return;
            const t = _stockBuysFor(d).reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
            if (t > 0) rows.push({ date: d, total: t });
        });
        rows.sort((a, b) => (a.date < b.date ? -1 : 1));

        return rows;
    }

    function paintCashRange() {
        /* Nothing has ever been picked and the mode is off: there is nothing
         * to paint and nothing to undo, so the board is not walked for it.
         * This also keeps the very first run off DAY_EXPENSES, which is a
         * const declared thousands of lines below here. */
        if (!CASH_RANGE.on && !CASH_RANGE.painted) return;

        const picks = CASH_RANGE.picks.slice().sort();
        const [from, to] = picks;
        let say = null;
        let title = '';
        if (picks.length === 2) {
            const rows = cashRangeRows(from, to);
            const total = rows.reduce((t, r) => t + r.total, 0);
            const span = Math.round((new Date(to + 'T00:00:00') - new Date(from + 'T00:00:00')) / 86400000) + 1;
            say = moneyShort(total);
            /* THE ARITHMETIC TRAVELS WITH THE ANSWER.
             * A number nobody can check is a number nobody trusts - the same
             * reason the day pill opens its own longhand. There is no room on
             * a pill for eight lines, so they ride the tooltip. */
            title = money(total) + ' over ' + span + (span === 1 ? ' day' : ' days')
                + ' (' + prettyDateWords(from) + ' → ' + prettyDateWords(to) + ')'
                + (rows.length
                    ? '\n' + rows.map((r) => prettyDateWords(r.date) + '  ' + money(r.total)).join('\n')
                    : '\nNothing costed in these days yet.');
        }

        const days = $qsa('#activitiesList .date-group').concat($qsa('#mirrorBody .date-group'));
        days.forEach((g) => {
            const pill = g.querySelector('.date-header-cash');
            if (!pill) return;
            if (!CASH_RANGE.on) {
                pill.classList.remove('is-cash-pick', 'in-cash-range');
                pill.removeAttribute('data-range-say');

                return;
            }
            const d = (g.getAttribute('data-date') || '').trim();
            const picked = picks.includes(d);
            pill.classList.toggle('is-cash-pick', picked);
            pill.classList.toggle('in-cash-range', !picked && picks.length === 2 && d > from && d < to);
            if (picked && say !== null) {
                pill.setAttribute('data-range-say', say);
                pill.title = title;
            } else if (picked) {
                pill.setAttribute('data-range-say', 'Pick the other end');
                pill.title = 'Now tap the last day to total';
            } else {
                pill.removeAttribute('data-range-say');
                pill.title = 'Tap to total this day with another';
            }
        });
        CASH_RANGE.painted = true;
    }
    window.__paintCashRange = paintCashRange;

    function cashRangePick(dateKey) {
        if (!dateKey || dateKey === '__no-date__') return;
        const at = CASH_RANGE.picks.indexOf(dateKey);
        if (at > -1) CASH_RANGE.picks.splice(at, 1);
        else {
            CASH_RANGE.picks.push(dateKey);
            if (CASH_RANGE.picks.length > 2) CASH_RANGE.picks.shift();
        }
        paintCashRange();

        /* Both ends chosen, so the question is answered — and the answer is a
         * sheet rather than a number on a chip, because what a week costs is
         * only worth having if you can see which days made it up. */
        if (CASH_RANGE.picks.length === 2) {
            cashHintGone();
            openCashRangeSheet();
        } else {
            cashHint(CASH_RANGE.picks.length === 1 ? 'Now tap the other end' : 'Tap a day to start');
        }
    }

    /* What the stretch came to, and every day inside it that cost anything. */
    function openCashRangeSheet() {
        const picks = CASH_RANGE.picks.slice().sort();
        const [from, to] = picks;
        if (!from || !to) return;
        const rows = cashRangeRows(from, to);
        const total = rows.reduce((t, r) => t + r.total, 0);
        const span = Math.round((new Date(to + 'T00:00:00') - new Date(from + 'T00:00:00')) / 86400000) + 1;

        $id('cashRangeTitle').textContent = 'Cash to prepare';
        $id('cashRangeBody').innerHTML = `
            <div class="dc-hero">
                <span class="dc-hero-label">Cash to prepare</span>
                <span class="dc-hero-amt">${esc(money(total))}</span>
                <span class="dc-hero-sub">${esc(prettyDateWords(from))} → ${esc(prettyDateWords(to))} &middot; ${span} ${span === 1 ? 'day' : 'days'}${rows.length ? ' &middot; ' + rows.length + ' with money on ' + (rows.length === 1 ? 'it' : 'them') : ''}</span>
            </div>
            <div class="dc-sec dc-sec-extra">
                <div class="dc-sec-head">
                    <span class="dc-sec-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></span>
                    <span class="dc-sec-title">Day by day</span>
                    <span class="dc-sec-sum">${esc(money(total))}</span>
                </div>
                <div class="dc-sec-body">${rows.length
                    ? rows.map((r) => `<div class="cr-day${picks.includes(r.date) ? ' is-end' : ''}">
                        <span class="cr-day-dot"></span>
                        <span class="cr-day-name">${esc(prettyDateWords(r.date))}</span>
                        <span class="cr-day-amt">${esc(money(r.total))}</span>
                    </div>`).join('')
                    : '<p class="cr-none">Nothing is costed in these days yet.</p>'}</div>
            </div>
            <p class="dc-foot">Wages for each day, plus any extra expenses. Tap a day’s amount to see the details.</p>`;
        openSheet('cashRangeSheet');
    }

    $id('cashRangeDone')?.addEventListener('click', () => closeSheet('cashRangeSheet'));
    /* However the sheet goes (Done, the X, the backdrop, a swipe, Escape),
     * the stretch goes with it: both ends let go and the mode off. Every
     * close runs through closeSheet, which says so on the sheet. */
    $id('cashRangeSheet')?.addEventListener('sheet:close', () => {
        if (CASH_RANGE.on) cashRangeSetMode(false);
    });

    function cashRangeSetMode(on) {
        CASH_RANGE.on = !!on;
        // One question at a time: a Date Diff half-picked is let go.
        if (CASH_RANGE.on) window.dateDiff?.cancel();
        CASH_RANGE.picks.length = 0;
        document.body.classList.toggle('cash-range-on', CASH_RANGE.on);
        /* Cleared while it still remembers it painted something, or the early
         * return would leave the last answer sitting on two pills. */
        paintCashRange();
        if (!CASH_RANGE.on) CASH_RANGE.painted = false;
        /* Both ways round: entering puts a pill on the free days so they can
         * be picked, leaving takes them off again. The day figures come back
         * exactly as their own painter wrote them, because their own painter
         * is what writes them. */
        paintAllDayCash();
        $qsa('#cashRangeBtn').forEach((b) => {
            b.setAttribute('aria-pressed', CASH_RANGE.on ? 'true' : 'false');
            b.classList.toggle('is-on', CASH_RANGE.on);
        });
        /* No button carries a label for this any more: the board and the
         * mirror both ask the question at a day's cost pill, and the strip
         * below says how to stop. The selectors stay for any label that is
         * ever put back. */
        $qsa('#cashRangeLabel, #actCashRangeLabel').forEach((l) => {
            l.textContent = CASH_RANGE.on ? 'Stop totalling' : 'Total two days';
        });
        /* The mirror keeps copies of the board's days, and entering the mode
         * puts a pill on the free ones. It would catch up on its own - it
         * watches the board and rebuilds - but only after its own debounce,
         * so a farmer who turned this on from inside the mirror would tap a
         * free day and find nothing there to tap. Asked directly instead. */
        window.mirrorRefresh?.();
        /* The strip says it instead of a toast: this is a state the board is
         * in until somebody finishes or cancels it, and a message that fades
         * after three seconds leaves a board full of dashed pills with
         * nothing saying why. */
        if (CASH_RANGE.on) cashHint('Tap a day to start');
        else cashHintGone();
    }

    window.cashRange = {
        toggle: () => cashRangeSetMode(!CASH_RANGE.on),
        stop: () => { if (CASH_RANGE.on) cashRangeSetMode(false); },
        on: () => CASH_RANGE.on,
        // The mirror holds copies of these days and cannot reach in here, so
        // it hands the date over and the one set of picks answers for both.
        pick: cashRangePick,
        // And the same two questions, asked of a copy. The chooser reads the
        // group it is given — its date, its cards, its expenses — so a mirror
        // copy answers exactly as the board's own day does.
        choose: openDayCashChooser,
        paint: paintCashRange,
    };
    $id('cashRangeBtn')?.addEventListener('click', () => cashRangeSetMode(!CASH_RANGE.on));

    document.addEventListener('click', (e) => {
        const pill = e.target.closest('.date-header-cash');
        if (!pill) return;
        e.preventDefault();
        e.stopPropagation();          // not a fold of the day
        const group = pill.closest('.date-group');
        if (!group) return;
        /* Already picking ends: the pill is an end, not a door. */
        if (CASH_RANGE.on) {
            cashRangePick((group.getAttribute('data-date') || '').trim());

            return;
        }
        /* Otherwise it asks what you meant by it.
         *
         * One day's cash and a stretch of days are two different questions and
         * the pill could only ever answer the first; the other lived behind a
         * menu row nobody went looking for. Both are offered here, where the
         * money is, and the day's own longhand is still one tap from the pill
         * exactly as it was. */
        openDayCashChooser(group);
    });

    /* ---- which of the two ---------------------------------------------- */
    let CASH_CHOICE_GROUP = null;
    function openDayCashChooser(group) {
        CASH_CHOICE_GROUP = group;
        const dateKey = (group.getAttribute('data-date') || '').trim();
        const total = dayCashTotal(group);
        $id('dayCashChooseTitle').textContent = prettyDateFull(dateKey);
        const sub = $id('cashPickDaySub');
        if (sub) {
            sub.textContent = total > 0
                ? money(total) + ' on this day, line by line'
                : 'Nothing costed on this day yet';
        }
        openSheet('dayCashChooseSheet');
    }

    document.addEventListener('click', (e) => {
        const row = e.target.closest('[data-cash-choice]');
        if (!row) return;
        const group = CASH_CHOICE_GROUP;
        closeSheet('dayCashChooseSheet');
        if (!group) return;
        if (row.getAttribute('data-cash-choice') === 'day') {
            openDayCash(group);

            return;
        }
        /* The stretch starts here: the mode comes on with this day already
         * chosen, so the farmer's next tap is the second end and not a
         * repeat of the one they just made. */
        cashRangeSetMode(true);
        cashRangePick((group.getAttribute('data-date') || '').trim());
    });

    /* ---- the line that waits with you ---------------------------------
     * A toast says its piece and goes; this has to stay up for as long as
     * the board is waiting for a second tap, and it has to be able to call
     * the whole thing off. */
    function cashHint(say) {
        cashHintGone();
        if (!say) return;
        const el = document.createElement('div');
        el.className = 'cr-hint';
        el.id = 'cashRangeHint';
        el.setAttribute('role', 'status');
        el.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">'
            + '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16"/></svg>'
            + '<span>' + esc(say) + '</span>'
            + '<button type="button" data-cash-hint-stop>Cancel</button>';
        document.body.appendChild(el);
    }
    function cashHintGone() {
        document.getElementById('cashRangeHint')?.remove();
    }
    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-cash-hint-stop]')) return;
        cashRangeSetMode(false);
    });

    /* ---- DATE DIFF ----------------------------------------------------------
     * How far apart two things are, in days. The owner, 2026-09-29: the
     * arrows after each date, and the same arrows on every activity after its
     * star, so a gap can be measured between two days, two activities, or an
     * activity and a day. Tap one, then the other; the sheet says the
     * difference and nothing more: the days, the weeks, both ends counted,
     * each lot's day count at the two ends, and the two ends themselves.
     * Closing the sheet, however it is closed, lets both go (the Range total
     * rule); the hint's Cancel lets the first go. */
    const DD = { a: null, b: null };
    window.__ddPicked = null;      // a picked day, for the JS header twin
    window.__ddPickedAct = null;   // a picked activity, for the JS card twin
    const DD_COLOR = {
        herbicide: '#b45309', pesticide: '#b91c1c', pest_control: '#b91c1c', fungicide: '#7c3aed', copper_fungicide: '#7c3aed',
        foliar_spray: '#0891b2', fertilizer: '#15803d', fertilization: '#15803d', fertilizer_granular: '#15803d',
        irrigation: '#2563eb', planting: '#ca8a04', seed_treatment: '#ca8a04', harvest: '#ca8a04', harvesting: '#ca8a04',
    };
    const ddNum = (key) => { const [y, m, d] = String(key).split('-').map(Number); return Math.round(Date.UTC(y, m - 1, d) / 86400000); };
    const ddSay = (key, opts) => new Date(key + 'T00:00:00').toLocaleDateString('en-US', opts || { month: 'short', day: 'numeric' });
    const ddDays = (n) => n + (n === 1 ? ' day' : ' days');
    const ddTypeName = (slug) => (typeof ACTIVITY_TYPE_LABELS !== 'undefined' && ACTIVITY_TYPE_LABELS[slug]) || (slug ? slug.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()) : 'Activity');
    const ddLotsOf = (card) => {
        const out = [];
        const seen = new Set();
        card.querySelectorAll('.lot-tag[data-lot-id]').forEach((l) => {
            const id = l.getAttribute('data-lot-id');
            if (seen.has(id)) return;
            seen.add(id);
            // "DAS+10" or "DAS0" off the tag, said "DAS 10" / "DAS 0".
            const das = (((l.querySelector('.lot-tag-das') || {}).firstChild || {}).textContent || '').trim().replace(/^([A-Za-z]+)\s*\+?\s*/, '$1 ');
            out.push({ id, name: l.getAttribute('data-lot-name') || l.textContent.trim(), das });
        });
        return out;
    };
    const ddCardsOn = (date) => [...document.querySelectorAll('#activitiesList .activity-card[data-id]')]
        .filter((c) => (c.getAttribute('data-target-date') || c.closest('.date-group')?.getAttribute('data-date')) === date);

    function ddDay(date) {
        // A day's lots and their counts, off the cards that day holds.
        const lots = new Map();
        const cards = ddCardsOn(date);
        cards.forEach((c) => ddLotsOf(c).forEach((l) => { if (l.das && !lots.has(l.id)) lots.set(l.id, l); }));
        return { kind: 'day', key: 'd:' + date, date, count: cards.length, lots: [...lots.values()] };
    }
    function ddAct(card) {
        const date = card.getAttribute('data-target-date') || card.closest('.date-group')?.getAttribute('data-date') || '';
        const types = (card.getAttribute('data-activity-types') || card.getAttribute('data-activity-type') || '').split(',').map((s) => s.trim()).filter(Boolean);
        return {
            kind: 'act', key: 'a:' + card.getAttribute('data-id'), id: card.getAttribute('data-id'), date,
            title: (card.querySelector('.activity-card-title')?.textContent || 'Untitled').trim(),
            type: types[0] || '', done: card.getAttribute('data-is-done') === '1', lots: ddLotsOf(card),
        };
    }

    function ddPaint() {
        const on = [DD.a, DD.b].filter(Boolean);
        window.__ddPicked = on.find((p) => p.kind === 'day')?.date || null;
        window.__ddPickedAct = on.find((p) => p.kind === 'act')?.id || null;
        document.querySelectorAll('#activitiesList .dd-btn').forEach((b) => {
            const d = b.getAttribute('data-dd-date');
            b.classList.toggle('is-picked', on.some((p) => p.kind === 'day' && p.date === d));
        });
        document.querySelectorAll('#activitiesList .dd-act-btn').forEach((b) => {
            const id = b.getAttribute('data-dd-act');
            const hit = on.some((p) => p.kind === 'act' && p.id === id);
            b.classList.toggle('is-picked', hit);
            b.closest('.activity-card')?.classList.toggle('dd-card-picked', hit);
        });
    }
    function ddHint(say) {
        ddHintGone();
        const el = document.createElement('div');
        el.className = 'cr-hint is-dd';
        el.id = 'ddHint';
        el.setAttribute('role', 'status');
        el.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">'
            + '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16"/></svg>'
            + '<span>' + esc(say) + '</span><button type="button" data-dd-stop>Cancel</button>';
        document.body.appendChild(el);
    }
    function ddHintGone() { document.getElementById('ddHint')?.remove(); }
    function ddCancel() {
        DD.a = null;
        DD.b = null;
        ddPaint();
        ddHintGone();
    }
    window.dateDiff = { cancel: ddCancel, on: () => !!DD.a };

    function ddPick(p) {
        if (!p.date || !/^\d{4}-\d{2}-\d{2}$/.test(p.date)) { toast('This has no date yet, so there is nothing to count from.', 'error'); return; }
        if (!DD.a) {
            // One question at a time: a stretch being totalled is let go.
            if (typeof CASH_RANGE !== 'undefined' && CASH_RANGE.on) cashRangeSetMode(false);
            DD.a = p;
            ddPaint();
            ddHint('Now tap ↔ on another day or activity');
            return;
        }
        if (DD.a.key === p.key) { ddCancel(); return; }
        DD.b = p;
        ddPaint();
        ddHintGone();
        ddOpen();
    }
    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-dd-stop]')) { ddCancel(); return; }
        const day = e.target.closest('#activitiesList .dd-btn');
        const act = e.target.closest('#activitiesList .dd-act-btn');
        if (!day && !act) return;
        e.preventDefault();
        e.stopPropagation();
        if (day) ddPick(ddDay(day.getAttribute('data-dd-date')));
        else {
            const card = act.closest('.activity-card[data-id]');
            if (card) ddPick(ddAct(card));
        }
    });
    $id('dateDiffDone')?.addEventListener('click', () => closeSheet('dateDiffSheet'));
    $id('dateDiffSheet')?.addEventListener('sheet:close', ddCancel);

    function ddEnd(p) {
        const when = ddSay(p.date, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
        const lots = p.lots.filter((l) => l.das).map((l) => `<span class="dd-end-lot"><b>${esc(l.name)}</b> ${esc(l.das)}</span>`).join('');
        if (p.kind === 'act') {
            const c = DD_COLOR[p.type] || '#6b7280';
            return `<div class="dd-end">
                <span class="dd-end-ico" style="background:${c}"></span>
                <div class="dd-end-t"><small>${esc(when)}</small><b>${esc(p.title)}</b>
                    <span>${esc(ddTypeName(p.type))}${p.done ? ' · done' : ''}</span>
                    ${lots ? `<div class="dd-end-lots">${lots}</div>` : ''}</div>
            </div>`;
        }
        return `<div class="dd-end is-day">
            <span class="dd-end-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></span>
            <div class="dd-end-t"><small>The day</small><b>${esc(when)}</b>
                <span>${p.count ? `${p.count} ${p.count === 1 ? 'activity' : 'activities'} that day` : 'Nothing planned that day'}</span>
                ${lots ? `<div class="dd-end-lots">${lots}</div>` : ''}</div>
        </div>`;
    }

    function ddOpen() {
        // The earlier one first; on the same day, in the order they were tapped.
        const [A, B] = ddNum(DD.a.date) <= ddNum(DD.b.date) ? [DD.a, DD.b] : [DD.b, DD.a];
        const span = ddNum(B.date) - ddNum(A.date);
        const weeks = Math.floor(span / 7);
        const rest = span % 7;
        const today = typeof TODAY_KEY !== 'undefined' ? TODAY_KEY : '';
        // Each lot's count at both ends, where both ends name it.
        const counts = A.lots.filter((l) => l.das).map((l) => {
            const m = B.lots.find((x) => x.id === l.id && x.das);
            return m ? `<span class="dd-chip"><b>${esc(l.name)}</b> ${esc(l.das)} → ${esc(m.das)}</span>` : '';
        }).join('');
        const html = `
            <div class="dd-hero">
                <div class="dd-hero-n">${span ? `<b>${span}</b><span>${span === 1 ? 'day' : 'days'} apart</span>` : '<b>0</b><span>days apart, same day</span>'}</div>
                <p class="dd-hero-when">${esc(ddSay(A.date, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }))}${span ? ` <span>→</span> ${esc(ddSay(B.date, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }))}` : ''}</p>
                <div class="dd-chips">
                    ${weeks ? `<span class="dd-chip">${weeks} ${weeks === 1 ? 'week' : 'weeks'}${rest ? ' and ' + ddDays(rest) : ''}</span>` : ''}
                    ${span ? `<span class="dd-chip">${ddDays(span + 1)} counting both</span>` : ''}
                    ${today && span && today > A.date && today < B.date ? '<span class="dd-chip is-today">Today falls between</span>' : ''}
                    ${counts}
                </div>
            </div>
            <div class="dd-ends">
                ${ddEnd(A)}
                <div class="dd-link"><span>${span ? ddDays(span) + ' later' : 'Same day'}</span></div>
                ${ddEnd(B)}
            </div>`;
        $id('dateDiffTitle').textContent = 'Days between';
        $id('dateDiffBody').innerHTML = html;
        openSheet('dateDiffSheet');
    }

    /* True when a mutation record only moved our own decorations around — the
       cash line's break, the forecast strip, or the button it collapses into. */
    function ownBookkeeping(rec) {
        /* Inside one of the day's own pills is always ours: a pill rewording
           itself (the stage folding to "3 lots", the cost to "₱1.2k") is
           never a card that changed, and answering it with another repaint
           is how the board once repainted itself forever. */
        const t = rec.target && (rec.target.nodeType === 1 ? rec.target : rec.target.parentElement);
        if (t && t.closest && t.closest('.date-header-stage, .date-header-cash, .date-header-weather, .wx-mini-btn')) return true;
        const ours = (n) => n.nodeType === 1 && (
            n.classList.contains('dh-rowbreak')
            || n.classList.contains('date-header-weather')
            || n.classList.contains('wx-mini-btn')
            || n.classList.contains('date-header-cash')
            || n.classList.contains('wk-switch')
        );
        const added = Array.from(rec.addedNodes);
        const removed = Array.from(rec.removedNodes);
        return (added.length + removed.length) > 0 && added.every(ours) && removed.every(ours);
    }
    window.__ownBookkeeping = ownBookkeeping;

    /* The zero-height item that starts the header's second row. Both the
       forecast and the day's cost need it there before they can be measured
       or placed, so it has one owner and is safe to ask for twice. */
    /* Two lines, and no more.
     *
     * The day's facts — the growth stage, the forecast, the day's cost —
     * share the second line. A stage with a long name ("Reproductive ·
     * booting") pushed the cost onto a third, which is a row of the board
     * spent on saying one thing twice. When the line will not hold the name,
     * the pill says how many lots instead: the number is the part nobody can
     * read off the board, and the name is one tap away in the sheet the pill
     * opens.
     *
     * Measured rather than guessed at a character count: the same name fits
     * on a tablet and does not on a phone, and neither does it fit or not
     * according to how long the weather chip happens to be that morning.
     */
    /**
     * A sum in as few characters as it can be said in.
     *
     * ₱1.2k rather than ₱1,200.00. Only ever used when the exact figure will
     * not fit on the line — the pill opens a sheet with the arithmetic in
     * longhand, so nothing is lost by rounding the headline.
     */
    function moneyShort(n) {
        const v = Math.round(Number(n) || 0);
        // The thresholds sit just under the round number, not on it, because
        // the rounding happens after: ₱999,999 is a million to one decimal
        // place, and testing against 1,000,000 would have called it ₱1000k.
        if (v >= 999500) {
            const m = v / 1000000;
            return ((window.ANEE_REGION || {}).symbol || '₱') + (m >= 10 ? Math.round(m) : m.toFixed(1).replace(/\.0$/, '')) + 'M';
        }
        if (v >= 1000) {
            const k = v / 1000;
            return ((window.ANEE_REGION || {}).symbol || '₱') + (k >= 10 ? Math.round(k) : k.toFixed(1).replace(/\.0$/, '')) + 'k';
        }
        return ((window.ANEE_REGION || {}).symbol || '₱') + v;
    }

    function fitDayFacts(header, lots) {
        if (!header) return;

        const stage = () => header.querySelector('.date-header-stage:not([hidden])');
        const cash = () => header.querySelector('.date-header-cash:not([hidden])');
        const wx = () => header.querySelector('.date-header-weather, .wx-mini-btn');
        const facts = () => [stage(), header.querySelector('.day-warn-btn'), wx(), cash(), header.querySelector('.wk-switch')].filter(Boolean);

        /* One line, or two?
         *
         * By the middle of each pill, not by its top: the header centres what
         * it holds, so a tall chip and a short one on the SAME line start at
         * different heights and comparing tops would call every row wrapped. */
        const middle = (el) => el.offsetTop + el.offsetHeight / 2;
        const wrapped = () => {
            const rows = facts();
            if (rows.length < 2) return false;
            const m = middle(rows[0]);
            return rows.some((el) => Math.abs(middle(el) - m) > 8);
        };

        /* The facts give way in the order of what is least worth reading off
         * the board.
         *
         * The stage's NAME goes first: "Booting & heading" is one tap away in
         * the sheet the pill opens, and the count of lots is the part nobody
         * can work out by looking. The exact peso goes next, for the same
         * reason — ₱1.2k answers "roughly how much" and the sheet answers the
         * rest. The forecast folds last, because it is the only one of the
         * three that is about what is going to happen rather than what is
         * already recorded.
         *
         * Nothing is ever dropped. Each step is a shorter way of saying the
         * same thing, and each is checked before the next is spent. */
        const steps = [
            () => {
                const pill = stage();
                if (!pill) return false;
                /* Told, or read off the pill. The cost repaints on its own
                 * and does not know what the stage stands for; the day's
                 * first paint runs the cost before the stage. Either way the
                 * pill itself knows, so this never depends on who called. */
                const n = Number.isFinite(lots) ? lots : Number(pill.dataset.lots);
                if (!Number.isFinite(n)) return false;
                const short = n + ' lot' + (n === 1 ? '' : 's');
                const word = pill.querySelector('span:last-child');
                if (!word || word.textContent === short) return false;
                if (!pill.title) pill.title = 'Crop stage on this day';
                word.textContent = short;
                return true;
            },
            () => {
                const pill = cash();
                if (!pill || pill.dataset.short === '1') return false;
                const total = Number(pill.dataset.total || 0);
                const word = pill.querySelector('span:last-child');
                if (!word || !total) return false;
                word.textContent = moneyShort(total);
                pill.dataset.short = '1';
                return true;
            },
            () => {
                const strip = header.querySelector('.date-header-weather');
                if (!strip) return false;   // already a button, or no forecast
                const n = strip.querySelectorAll('.js-wx-chip').length;
                // One forecast is never worth folding: "1 lot" says less than
                // the chip it replaced.
                if (n <= 1) return false;
                const first = strip.querySelector('.wx-emoji');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wx-mini-btn';
                btn.title = 'Weather for each lot';
                btn.setAttribute('aria-label', 'Weather for each lot');
                btn.innerHTML = '<span class="wx-emoji">' + (first ? first.textContent : '⛅') + '</span>'
                    + '<span>' + n + ' lots</span>';
                btn.dataset.wxFor = strip.dataset.wxFor || '';
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();          // not a fold of the day
                    $id('weatherBtn')?.click();
                });
                strip.replaceWith(btn);
                return true;
            },
        ];

        const settle = () => {
            for (const step of steps) {
                if (!wrapped()) return;
                // A step that had nothing left to give does not count as an
                // attempt: fall straight through to the next one.
                step();
            }
        };
        /* Measured twice: once now, because reading offsetTop has already
         * forced the layout the pill was just written into, and once on the
         * next frame, for the case where the thing beside it (a forecast
         * strip, the day's cost) has not landed yet. */
        settle();
        requestAnimationFrame(settle);
    }

    /** Kept for the stage painter, which knows the lot count. */
    function fitDayStage(pill, lots) {
        if (pill && !pill.hidden) fitDayFacts(pill.closest('.date-header'), lots);
    }
    window.__fitDayFacts = fitDayFacts;

    /* Which of the three second-line facts are actually showing decides
       whether the break belongs there at all. Asked of the header rather
       than told by whichever painter ran last: a day with a growth stage
       and no forecast used to keep the pill up on the control line, where
       the date is the only thing that can give way — so a long stage name
       ("Reproductive · booting") ate the date down to an ellipsis. The
       stage is a fact about the day, like the other two; it belongs on
       their line. */
    function syncRowBreak(header) {
        if (!header) return;
        const wx = header.querySelector('.date-header-weather, .wx-mini-btn');
        const cash = header.querySelector('.date-header-cash:not([hidden])');
        const stage = header.querySelector('.date-header-stage:not([hidden])');
        const warn = header.querySelector('.day-warn-btn');
        ensureRowBreak(header, !!(wx || cash || stage || warn || header.querySelector('.wk-switch')));
    }
    window.__syncRowBreak = syncRowBreak;

    function ensureRowBreak(header, want) {
        if (!header) return;
        let brk = header.querySelector('.dh-rowbreak');
        if (want && !brk) {
            brk = document.createElement('span');
            brk.className = 'dh-rowbreak';
            header.appendChild(brk);
        } else if (!want && brk) {
            brk.remove();
        }
    }
    window.__ensureRowBreak = ensureRowBreak;

    /* ---- The veil -----------------------------------------------------------
     * Two things have to land before the board reads correctly: the day
     * figures (drawn from what is already on the cards, so effectively
     * immediate) and the forecast (a real round trip). The veil lifts when
     * both report in, and lifts anyway after four seconds — a board you can
     * read with one pill missing beats a spinner that never goes away. */
    const boardReady = { cash: false, weather: false };
    let veilLifted = false;
    function liftVeil(why) {
        if (veilLifted) return;
        veilLifted = true;
        const veil = $id('boardVeil');
        if (!veil) return;
        /* The reminder gets its second before the board arrives. This veil
         * is up from the first paint, so on a warm cache the figures can
         * land in under a tenth of a second — long enough to see a card
         * appear and vanish, not long enough to read one. */
        const go = () => {
            veil.classList.add('is-done');
            setTimeout(() => { veil.hidden = true; }, 320);
        };
        if (window.waitCardRelease) window.waitCardRelease(veil, go);
        else go();
    }
    window.boardVeilStep = (what) => {
        boardReady[what] = true;
        // The wait keeps talking: when the figures land and the sky has not,
        // the card turns over to another line rather than announcing which
        // internal step it is on — nobody waiting on a board cares which.
        if (what === 'cash' && !boardReady.weather) {
            // Name the card. Three of them can be on this page now — the
            // board's veil, the module loader and the app's own navigation
            // card — and rollWaitLine defaults to the first one it finds.
            // Turning it over does not start its four seconds again: one wait, however many lines it read out.
            const bvCard = $id('boardVeil')?.querySelector('.bv-card');
            const since = bvCard?.__shownAt;
            if (bvCard) window.rollWaitLine?.(bvCard);
            if (since) bvCard.__shownAt = since;
        }
        if (boardReady.cash && boardReady.weather) liftVeil('both');
    };
    // Nothing may ever answer — no network, no API key, an empty board. The
    // veil is a courtesy, not a gate.
    setTimeout(() => liftVeil('timeout'), 4000);
    document.addEventListener('DOMContentLoaded', () => setTimeout(() => {
        if (!$qs('#activitiesList .date-group')) liftVeil('nothing to wait for');
    }, 400));

    function paintAllDayCash() {
        // The forecast goes first: a day that changed lots is about different
        // ground now, and the cash line's break depends on whether a forecast
        // ends up on that second row.
        window.__wxRepaint?.();
        $qsa('#activitiesList .date-group').forEach((g) => { paintDayCash(g); paintDayStage(g); });
        // The day figures have just been rewritten; if a stretch is being
        // totalled, its answer goes back over the top of them.
        window.__paintCashRange?.();
    }
    // The weather arrives on its own schedule; when it lands, the second line
    // has to be recomputed so the break exists for it too.
    window.__repaintCash = paintAllDayCash;
    // One hook instead of a call at every render site: cards are rebuilt by
    // saves, deletes, reorders, version switches and the live board feed, and
    // a total that only updates on some of those is worse than none.
    (() => {
        // Never during this script's own run: the day's expenses are a const
        // declared thousands of lines below, and touching it early throws
        // before it exists — taking every listener after this point with it.
        const start = () => {
            const list = document.getElementById('activitiesList');
            if (!list) return;
            paintAllDayCash();
            window.boardVeilStep?.('cash');
            if (!window.MutationObserver) return;
            let pending = null;
            new MutationObserver((records) => {
                if (records.every(ownBookkeeping)) return;
                if (pending) return;
                pending = setTimeout(() => { pending = null; paintAllDayCash(); }, 120);
            }).observe(list, { childList: true, subtree: true });
        };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
        else setTimeout(start, 0);
    })();

    window.__renderCardForTest = renderActivityCard;

    /* A day with nothing planned can still carry its note and its money.
     *
     * The owner (2026-12-21): "add expenses, add notes, in dates with no
     * activity yet set". The rest row holds the same day note block and the
     * same expense and income strips a planned day does, so every reader of
     * `#activitiesList .date-note-block[data-date]` (the note editor's
     * refresh, the note menu, the snapshot before a rebuild) finds it there
     * without knowing it is a quiet day. Twin of the rest row in
     * activities.blade.php. The substitute row (a day whose cards are all
     * hidden) stays bare: its group below already holds that day's blocks,
     * and two blocks for one date would split every refresh. */
    function restNoteBlockHtml(dateKey, html, mediaJson) {
        let arr = [];
        try { arr = JSON.parse(mediaJson || '[]') || []; } catch (_) { arr = []; }
        const chips = arr.length ? inlineAttachments(arr) : '';
        const has = (html || '') !== '' || chips !== '';
        return `<div class="date-note-block" data-date="${esc(dateKey)}" data-content="${esc(html || '')}" data-media="${esc(JSON.stringify(arr))}" title="${esc(noteTitle('Tap the note to read it · tap the dots for options'))}"${has ? '' : ' style="display:none;"'}><div class="date-note-inner rich-text">${html || ''}</div>${chips ? `<div class="date-note-media">${chips}</div>` : ''}${NOTE_KEBAB}</div>`;
    }

    function buildRestDayHtml(dateKey, substitute, noteInfo, running) {
        const d = esc(dateKey);
        const items = substitute ? '' : `<div class="rest-day-items">
                    ${restNoteBlockHtml(dateKey, noteInfo ? noteInfo.html : '', noteInfo ? noteInfo.media : '[]')}
                    <div class="rest-notes" data-date="${d}"></div>
                    <div class="day-expense-block" data-date="${d}" hidden></div>
                    <div class="day-income-block" data-date="${d}" hidden></div>
                </div>`;
        const icons = substitute ? '' : `
                <button type="button" class="rest-day-icon rest-day-note-btn${LOCK_NOTE_CLS}" data-date="${d}"${LOCK_NOTE} title="${esc(noteTitle('Add a note to this day'))}" aria-label="Add a note to this day">${SVG.notePlus}</button>
                <button type="button" class="rest-day-icon day-expense-btn${LOCK_EDIT_CLS}" data-date="${d}"${LOCK_EDIT} title="${esc(editTitle('Add an expense for this day'))}" aria-label="Add an expense for this day">${SVG.coin}</button>`;
        // The note, the strips and the shed's lines sit under the date line
        // at the row's full width: beside the buttons a phone squeezed them
        // to a word a line.
        return `<div class="rest-day-marker${substitute ? ' rest-day-substitute' : ''}" data-date="${d}">
            ${SVG.moon}
            <div class="grow min-w-0">
                <span class="rest-day-date"><span class="rd-long">${esc(prettyDateLong(dateKey))}</span><span class="rd-short">${esc(prettyDateRest(dateKey))}</span></span>
                <span class="rest-day-tag">${running ? 'Activity still running' : 'No activities<span class="rd-word"> scheduled</span>'}</span>
            </div>
            <div class="rest-day-actions shrink-0">${icons}
                <button type="button" class="btn btn-white btn-sm rest-day-add-btn${LOCK_EDIT_CLS}" data-date="${d}"${LOCK_EDIT} title="${esc(editTitle('Add an activity to this day'))}" aria-label="Add an activity to this day">+<span class="rd-word"> Add</span></button>
            </div>
            ${items}
            <div class="day-ivnotes" data-date="${d}" hidden></div>
        </div>`;
    }

    /** Paint a freshly built rest row's money strips from what is in hand. */
    function paintRestMoney(row) {
        if (!row) return;
        const ex = row.querySelector('.day-expense-block');
        if (ex && typeof renderExpenseBlock === 'function') renderExpenseBlock(ex);
        const inc = row.querySelector('.day-income-block');
        const dk = row.getAttribute('data-date') || '';
        if (inc && !MONEY_HIDDEN && !paintIncomeInto(inc, dk)) setTimeout(() => drawDayIncome(dk), 0);
        const iv = row.querySelector('.day-ivnotes');
        if (iv && typeof renderIvNotes === 'function') renderIvNotes(iv);
        if (typeof dressNote === 'function') { const n = row.querySelector('.date-note-block'); if (n && n.style.display !== 'none') dressNote(n); }
    }

    /* ---- WHICH DAYS THE WORKERS SEE ------------------------------------
     *
     * The owner (2026-12-21): "for each date, have an easy toggle switch to
     * show or hide the day activities or everything by all workers so that
     * you can easily show only days that are complete in planning". Every day
     * and every quiet day wears one switch, painted here onto whatever drew
     * the row (Blade's first paint or a rebuild), so there is one place that
     * says what it looks like. The rule is App\Support\WorkerDays: a day's
     * own answer, else the "from this day on" line, else shown.
     *
     * A worker gets no switch. Their season arrives without the hidden days,
     * and a hidden day inside it says it is still being planned rather than
     * claiming there is nothing to do. */
    let WORKER_DAYS = SRV.WORKER_DAYS || { from: null, days: {} };
    const WORKER_DAYS_HIDE = !!SRV.WORKER_DAYS_HIDE;
    const WORKER_DAYS_SWITCH = !!SRV.WORKER_DAYS_SWITCH;
    const WK_EYE = '<svg class="wk-eye" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/><path class="wk-slash" stroke-linecap="round" d="M4.5 4.5l15 15"/></svg>';

    function workersMiss(dateKey) {
        if (!dateKey || dateKey === '__no-date__') return false;
        const own = (WORKER_DAYS.days || {})[dateKey];
        if (own !== undefined) return !!own;
        return !!WORKER_DAYS.from && dateKey >= WORKER_DAYS.from;
    }

    function paintWorkerDays(root) {
        const list = root || $id('activitiesList');
        if (!list) return;
        if (WORKER_DAYS_HIDE) {
            $qsa('.rest-day-marker[data-date]', list).forEach((row) => {
                if (!workersMiss(row.getAttribute('data-date')) || row.classList.contains('is-planning')) return;
                row.classList.add('is-planning');
                const tag = $qs('.rest-day-tag', row);
                if (tag) tag.textContent = 'Still being planned';
                $qs('.rest-day-actions', row)?.remove();
            });
            return;
        }
        if (!WORKER_DAYS_SWITCH) return;
        const fresh = [];
        $qsa('.date-group[data-date], .rest-day-marker[data-date]:not(.rest-day-substitute)', list).forEach((day) => {
            const key = (day.getAttribute('data-date') || '').trim();
            if (!/^\d{4}-\d{2}-\d{2}$/.test(key)) return;
            const isRest = day.classList.contains('rest-day-marker');
            const home = isRest ? $qs('.rest-day-actions', day) : $qs('.date-header', day);
            if (!home) return;
            let sw = $qs('.wk-switch', home);
            if (!sw) {
                sw = document.createElement('button');
                sw.type = 'button';
                sw.className = 'wk-switch';
                sw.setAttribute('role', 'switch');
                sw.setAttribute('data-date', key);
                sw.innerHTML = WK_EYE + '<span class="wk-word">Workers</span><span class="wk-track"><span class="wk-knob"></span></span>';
                if (isRest) home.insertBefore(sw, home.firstChild);
                else { home.appendChild(sw); window.__syncRowBreak?.(home); fresh.push(home); }
            }
            const shown = !workersMiss(key);
            day.classList.toggle('wk-off', !shown);
            if (sw.getAttribute('aria-checked') !== String(shown)) {
                sw.setAttribute('aria-checked', String(shown));
                sw.title = shown ? 'Workers can see this day. Tap to hide it from them.' : 'Hidden from workers. Tap to show it to them.';
                sw.setAttribute('aria-label', (shown ? 'Workers can see ' : 'Workers cannot see ') + prettyDate(key));
            }
        });
        // The switch shares the facts line, so the facts are fitted again
        // around it. All the switches first, then the measuring, or a long
        // season would lay itself out once a day.
        if (fresh.length) requestAnimationFrame(() => fresh.forEach((h) => { if (h.isConnected) window.__fitDayFacts?.(h); }));
    }

    async function saveWorkerDays(body, before = WORKER_DAYS) {
        try {
            const res = await api(`${SRV.u_workerDays}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body });
            if (res && res.data) WORKER_DAYS = res.data;
            paintWorkerDays();
            toast((res && res.message) || 'Saved');
        } catch (err) {
            WORKER_DAYS = before;
            paintWorkerDays();
            toast((err && err.message) || 'That did not save. Try again.', 'error');
        }
    }

    document.addEventListener('click', (e) => {
        const sw = e.target.closest && e.target.closest('.wk-switch');
        if (!sw) return;
        e.preventDefault();
        const date = sw.getAttribute('data-date');
        const hidden = sw.getAttribute('aria-checked') === 'true';
        // The knob moves with the finger; the server's answer settles it.
        const kept = WORKER_DAYS;
        WORKER_DAYS = { from: kept.from, days: Object.assign({}, kept.days, { [date]: hidden ? 1 : 0 }) };
        paintWorkerDays();
        saveWorkerDays({ action: 'day', date, hidden }, kept);
    });
    document.addEventListener('activities:rendered', () => paintWorkerDays());
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => paintWorkerDays(), { once: true });
    else setTimeout(paintWorkerDays, 0);

    function buildMarkerHtml(dateKey, info) {
        const noteRaw = info.note || '';
        return `<div class="progress-marker" data-marker-id="${esc(String(info.id || ''))}" data-date="${esc(dateKey)}"${MAY_DRAG ? ' draggable="true"' : ''} title="${esc(MAY_DRAG ? 'Drag to move this marker to another day' : WHY_NO_EDIT)}">
            <div class="progress-marker-line">
                <span class="progress-marker-bookmark">${SVG.bookmarkSolid} Resume here: ${esc(prettyDate(dateKey))}</span>
                <span class="flex items-center gap-0.5">
                    <button type="button" class="icon-btn progress-marker-edit-btn" data-date="${esc(dateKey)}" title="Edit marker note">${SVG.edit}</button>
                    <button type="button" class="icon-btn icon-btn-danger progress-marker-delete-btn" data-marker-id="${esc(String(info.id || ''))}" data-date="${esc(dateKey)}" title="Remove marker">${SVG.trash}</button>
                </span>
            </div>
            ${noteRaw ? `<div class="progress-marker-note">${esc(noteRaw)}</div>` : ''}
        </div>`;
    }

    const EMPTY_STATE_HTML = `<div id="activitiesEmpty" class="card card-body text-center text-gray-500 py-10">
        <p class="font-bold text-gray-800 mb-1">No activities yet</p>
        <p class="text-sm">Tap <strong>Add Activity</strong> to add your first one.</p>
    </div>`;

    function buildDateGroupShell(dateKey, colorIdx, cards, noteContent, hasMarker, allHidden, noteMediaJson) {
        const isNoDate = dateKey === '__no-date__';
        const dateObj = isNoDate ? null : parseLocalDate(dateKey);
        const count = cards.length;

        // Latest end-date across the group's cards → range badge.
        let latestEndObj = null;
        if (dateObj) {
            cards.forEach((el) => {
                const endStr = (el.getAttribute('data-target-end-date') || '').trim();
                if (!endStr) return;
                const end = parseLocalDate(endStr);
                if (end && end > dateObj && (!latestEndObj || end > latestEndObj)) latestEndObj = end;
            });
        }
        let rangeBadge = '';
        if (latestEndObj) {
            const spanDays = Math.round((latestEndObj - dateObj) / 86400000) + 1;
            const showYear = latestEndObj.getFullYear() !== dateObj.getFullYear();
            const endLabel = `${MONTH_SHORT[latestEndObj.getMonth()]} ${latestEndObj.getDate()}${showYear ? ', ' + latestEndObj.getFullYear() : ''}`;
            rangeBadge = `<span class="date-header-range" title="At least one activity runs until ${esc(prettyDate(isoFromDate(latestEndObj)))}">&rarr; ${esc(endLabel)} (${spanDays}d)</span>`;
        }

        // Two spellings of the same date, picked by CSS rather than a resize
        // listener. On a phone the full year plus the word "activities" pushed
        // the kebab onto a second line, so the short forms carry the mobile
        // header: "Jun 17, 26" and a bare count.
        const yy = dateObj ? String(dateObj.getFullYear()).slice(-2) : '';
        const dateShort = dateObj
            ? `${MONTH_SHORT[dateObj.getMonth()]} ${dateObj.getDate()}, ${yy}`
            : '';
        // A multi-day group spelled as one range — "Sep 25–28, 26" — instead of
        // the start date plus an arrow badge repeating it. Same information in
        // roughly half the width, which is what kept pushing the kebab off the
        // line. The month is repeated only when the range crosses one.
        const rangeShort = (dateObj && latestEndObj)
            ? (latestEndObj.getMonth() === dateObj.getMonth() && latestEndObj.getFullYear() === dateObj.getFullYear()
                ? `${MONTH_SHORT[dateObj.getMonth()]} ${dateObj.getDate()} to ${latestEndObj.getDate()}, ${yy}`
                : `${MONTH_SHORT[dateObj.getMonth()]} ${dateObj.getDate()} to ${MONTH_SHORT[latestEndObj.getMonth()]} ${latestEndObj.getDate()}, ${yy}`)
            : '';
        const headerDate = dateObj
            ? `<span class="date-header-day">${DAY_SHORT[dateObj.getDay()]}</span><span class="date-header-date${rangeShort ? ' has-range' : ''}"><span class="dh-long">${esc(prettyDate(dateKey))}</span><span class="dh-short">${esc(dateShort)}</span>${rangeShort ? `<span class="dh-rangeshort">${esc(rangeShort)}</span>` : ''}</span>${rangeBadge}`
                // Date Diff: twin of the Blade button (see DATE DIFF below).
                + `<button type="button" class="dd-btn${window.__ddPicked === dateKey ? ' is-picked' : ''}" data-dd-date="${esc(dateKey)}" title="Count the days from this day to another one" aria-label="Count days from this day"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7l-4 4 4 4M16 7l4 4-4 4M4 11h16"/></svg></button>`
            : '<span class="date-header-date">No date</span>';

        // A day note can be attachments alone — chips with no words are
        // still a note, and hiding the block would hide them with it. The
        // chips are built first so "has a note" can mean "has something to
        // SHOW": media that renders no chip must not leave a blank block.
        let noteMediaArr = [];
        try { noteMediaArr = JSON.parse(noteMediaJson || '[]') || []; } catch (_) { noteMediaArr = []; }
        const noteChipsHtml = noteMediaArr.length ? inlineAttachments(noteMediaArr) : '';
        const hasNote = !isNoDate && ((noteContent || '') !== '' || noteChipsHtml !== '');
        // Sharing a day is a read, so it stays live for everyone; the kebab
        // stays live too because the sheet behind it holds read-only rows and
        // gates its own actions. Everything else here writes.
        const buttons = isNoDate ? '' : `
            <button type="button" class="date-header-btn group-add-activity-btn${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Add an activity to this day'))}">${SVG.plus}</button>
            <span class="hidden items-center gap-0.5">
                <button type="button" class="date-header-btn date-note-btn${LOCK_NOTE_CLS}" data-date="${esc(dateKey)}"${LOCK_NOTE} title="${esc(noteTitle('Add a note to this day'))}">${SVG.notePlus}</button>
                <button type="button" class="date-header-btn day-expense-btn${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Add an extra expense for this day'))}">${SVG.coin}</button>
                <button type="button" class="date-header-btn date-marker-btn${hasMarker ? ' has-marker' : ''}${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle(hasMarker ? 'Edit the resume here marker' : 'Add a resume here marker after this day'))}">${SVG.bookmark}</button>
                ${dateObj ? `<button type="button" class="date-header-btn share-day-btn" data-date="${esc(dateKey)}" title="Share this day (public link)">${SVG.share}</button>` : ''}
                <button type="button" class="date-header-btn change-group-date-btn${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Change the date of this whole day'))}">${SVG.calendarEdit}</button>
                <button type="button" class="date-header-btn move-group-das-btn${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Move this whole day to a day number'))}">${SVG.dayNumber}</button>
                <button type="button" class="date-header-btn date-header-delete-btn delete-group-date-btn${LOCK_EDIT_CLS}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Delete all activities on this day'))}">${SVG.trash}</button>
            </span>
            <button type="button" class="date-header-btn day-menu-btn" data-date="${esc(dateKey)}" title="More actions for this day">${SVG.kebab}</button>`;

        // Chips sit BESIDE the inner, not in it — the phone clamps the inner
        // to one line and chips inside it were trimmed away with the words.
        // Twin of the date-note-block markup in activities.blade.php.
        const noteChips = noteChipsHtml ? `<div class="date-note-media">${noteChipsHtml}</div>` : '';
        const noteBlock = isNoDate ? ''
            : `<div class="date-note-block" data-date="${esc(dateKey)}" data-content="${esc(noteContent || '')}" data-media="${esc(JSON.stringify(noteMediaArr))}" title="${esc(noteTitle('Drag to place it between activities · tap the dots for options'))}"${hasNote ? '' : ' style="display:none;"'}><div class="date-note-inner rich-text">${noteContent || ''}</div>${noteChips}${NOTE_KEBAB}</div>`;
        const expenseBlock = isNoDate ? ''
            : `<div class="day-expense-block" data-date="${esc(dateKey)}" data-block-sort="${esc(blockSortAttr(dateKey, 'expense'))}"></div>`
              + `<div class="day-income-block" data-date="${esc(dateKey)}" data-block-sort="${esc(blockSortAttr(dateKey, 'income'))}" hidden></div>`
              // The twin of the Blade host div. Every day-card thing in this
              // module has two renderers, and the one that forgets is the one
              // whose strip vanishes on the next redraw.
              + `<div class="day-ivnotes" data-date="${esc(dateKey)}" hidden></div>`;

        const wrap = document.createElement('div');
        // Today's card wears a ring that breathes, so the eye finds the day
        // it is standing in without reading down the dates.
        const isToday = dateKey === TODAY_KEY;
        wrap.innerHTML = `<div class="date-group date-color-${colorIdx}${allHidden ? ' all-hidden' : ''}${isToday ? ' is-today' : ''}${OPEN_DAYS.has(dateKey) ? '' : ' is-folded'}" data-date="${esc(dateKey)}">
            <div class="date-header" style="--sw-t:${9 + (beat(dateKey) % 7)}s;--sw-d:-${beat(dateKey) % 11}s"${(dateObj && MAY_DRAG) ? ' draggable="true" title="Drag to move this whole day to another date"' : ''}>
                <svg class="date-chevron" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                ${headerDate}
                <span class="date-header-count">${count}<span class="dh-word"> ${count === 1 ? 'activity' : 'activities'}</span></span>
                ${buttons}
                <span class="date-header-stage" hidden title="Crop stage on this day"></span>
                <span class="date-header-cash" hidden></span>
            </div>
            <div class="date-body"><div class="date-body-inner">
                ${noteBlock}
                ${expenseBlock}
                <div class="date-activities" data-date="${esc(dateKey)}"></div>
            </div></div>
        </div>`;
        const el = wrap.firstElementChild;
        const exBlock = el.querySelector('.day-expense-block');
        if (exBlock && typeof renderExpenseBlock === 'function') renderExpenseBlock(exBlock);
        // The income strip: painted straight into this not-yet-attached group
        // from the copy in hand, and only asked for when there is none. Before
        // this, reordering a day's cards made that day's income disappear
        // until the next reload.
        const inBlock = el.querySelector('.day-income-block');
        if (!isNoDate && inBlock && !paintIncomeInto(inBlock, dateKey)) {
            setTimeout(() => drawDayIncome(dateKey), 0);
        }
        // The shed strip vanished on every rebuild before this: the shell was
        // built with an empty hidden host and nobody repainted it.
        const ivHost = el.querySelector('.day-ivnotes');
        if (ivHost && typeof renderIvNotes === 'function') renderIvNotes(ivHost);
        return el;
    }

    /* The same number the server takes from a date, so a day drawn here and
       a day drawn there keep the same rhythm: a small string hash, which is
       all crc32 is being used for on the other side. */
    function beat(key) {
        let n = 0;
        const s = String(key || '');
        for (let i = 0; i < s.length; i++) n = (n * 31 + s.charCodeAt(i)) >>> 0;
        return n;
    }

    // Accordion: days start folded; the set of opened days persists per
    // schedule, so a reload shows the same days expanded.
    const OPEN_DAYS_KEY = 'openDays:' + SRV.SCHEDULE_ID;
    const OPEN_DAYS = new Set((() => {
        try { return JSON.parse(localStorage.getItem(OPEN_DAYS_KEY) || '[]'); } catch (_) { return []; }
    })());
    function saveOpenDays() {
        try { localStorage.setItem(OPEN_DAYS_KEY, JSON.stringify([...OPEN_DAYS])); } catch (_) { /* private mode */ }
    }
    // Apply the remembered state to the server-rendered board — without the
    // fold animation, so restoring doesn't play a wave of transitions on load.
    function restoreOpenDays() {
        const list = document.getElementById('activitiesList');
        if (!list) return;
        list.classList.add('no-fold-anim');
        $qsa('.date-group', list).forEach((g) => {
            g.classList.toggle('is-folded', !OPEN_DAYS.has((g.getAttribute('data-date') || '').trim()));
        });
        void list.offsetWidth;
        requestAnimationFrame(() => list.classList.remove('no-fold-anim'));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', restoreOpenDays, { once: true });
    else restoreOpenDays();

    /* ---- What this viewer may not touch ---------------------------------
     * The two renderers above already draw their own controls locked, but the
     * board arrives server-rendered first and its DAY HEADER is built in
     * sm/activities.blade.php — a third place the rule would have to be
     * repeated and would eventually drift out of. So sweep the live list
     * instead: whatever a renderer already locked is skipped, and whatever
     * the page shipped gets the same treatment. */
    const WRITE_CONTROLS = [
        '.done-check', '.edit-activity-btn', '.duplicate-activity-btn', '.to-draft-activity-btn',
        '.delete-activity-btn', '.tag-activity-btn', '.hide-activity-toggle',
        '.group-add-activity-btn', '.rest-day-add-btn', '.day-expense-btn', '.date-marker-btn',
        '.change-group-date-btn', '.move-group-das-btn', '.delete-group-date-btn',
        // The resume-here marker's own pencil and bin. They carry .icon-btn so
        // they LOOKED locked already — but nothing disabled them, and the
        // handlers below reached markerSave/markerDelete with no check.
        '.progress-marker-edit-btn', '.progress-marker-delete-btn',
        // A reminder tick is a write like any other: it books the errand's
        // money. Not a button, but `disabled` greys a checkbox just as well.
        '.act-rem-row input[type=checkbox]',
        // The per-day expense strip's pencil and ✕. renderExpenseBlock draws
        // them locked itself now; this catches a strip painted before the
        // sweep ran, the same way it catches the server-rendered day header.
        '.dx-edit', '.dx-del',
    ].join(', ');
    // Writing on the day itself — which is exactly what "notes only" buys.
    // The inline notes belong here too: their ✕ and pencil write the same
    // rows the per-day note's do.
    const NOTE_CONTROLS = '.date-note-btn, .rest-day-note-btn, .note-kebab';
    /* Not every write lives on the board. The version strip sits in
       #actHeaderBar and the drafts rows are injected into a sheet, so a sweep
       that starts at #activitiesList walks straight past both — which is
       exactly how they shipped unlocked. These get swept from the document. */
    const OUTSIDE_WRITE_CONTROLS = [
        '#addVersionBtn', '#manageVersionBtn',
        '.restore-draft-btn', '.delete-draft-btn',
        // Mailing the whole worker roster is not a view-only act, whatever the
        // rest of the Quick Share sheet (copy link, Facebook, WhatsApp) is.
        '.quick-email-btn',
    ].join(', ');
    function lockBoardControls() {
        if (CAN_EDIT && MAY_NOTE) return;
        const list = $id('activitiesList');
        const lock = (sel, why, root) => $qsa(sel, root).forEach((el) => {
            // Workers do not get greyed offers — the control goes entirely.
            if (IS_WORKER) { el.remove(); return; }
            if (el.disabled) return;   // a renderer already said this
            el.disabled = true;
            el.title = why;
            el.classList.add('is-locked');
        });
        if (!CAN_EDIT) {
            if (list) lock(WRITE_CONTROLS, WHY_NO_EDIT, list);
            lock(OUTSIDE_WRITE_CONTROLS, WHY_NO_EDIT, document);
        }
        if (!MAY_NOTE && list) lock(NOTE_CONTROLS, WHY_NO_NOTE, list);
    }
    document.addEventListener('activities:rendered', lockBoardControls);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', lockBoardControls, { once: true });
    else lockBoardControls();

    /* The board is drawn twice — once by the server on first paint, once here
       on every rebuild — and only this half knows the drag rule. An editing
       worker's server cards therefore arrive draggable="true" wearing a grab
       cursor, and the CSS that paints that cursor keys off the attribute. So
       the attribute is what comes off; the grip goes with it, since a handle
       for a gesture that no longer exists is just a smaller lie. */
    function dropDragAffordances() {
        if (MAY_DRAG && MAY_DRAG_NOTE) return;
        const list = $id('activitiesList');
        if (!list) return;
        if (!MAY_DRAG) {
            $qsa('.activity-card[draggable="true"], .date-header[draggable="true"], .progress-marker[draggable="true"]', list)
                .forEach((el) => el.setAttribute('draggable', 'false'));
        }
        if (!MAY_DRAG_NOTE) {
            $qsa('.inline-note-grip', list).forEach((el) => el.remove());
            $qsa('.inline-note[title], .date-note-block[title]', list).forEach((el) => {
                if (/^Drag/.test(el.getAttribute('title') || '')) {
                    el.setAttribute('title', MAY_NOTE ? 'Tap the dots for options' : WHY_NO_NOTE);
                }
            });
        }
    }
    document.addEventListener('activities:rendered', dropDragAffordances);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', dropDragAffordances, { once: true });
    else dropDragAffordances();

    /* A note's body is words, not a button, so nothing above can grey it out —
       and clicking the words is the usual way into the editor. Without this the
       gate only catches the pencil: a viewer clicks the note, gets the whole
       editor, writes a paragraph, hits Save and meets the 403 there. Ask
       before the editor opens instead. */
    function mayWriteNotes() {
        if (MAY_NOTE) return true;
        toast(WHY_NO_NOTE, 'error');
        return false;
    }

    /* Drawing on a day is the Drawing module's act wearing the board's clothes,
       so it asks the Drawing module's question. Without this a worker given
       Notes but not Drawing got the whole pad, drew, and met the 403 on save. */
    const MAY_DRAW = SRV.MAY_DRAW;
    function mayDraw() {
        if (MAY_DRAW) return true;
        toast('The farm owner has not let you use Drawing.', 'error');
        return false;
    }
    /* And the same for a map pinned to a day. Both of these used to ask the
       notebook's question, which greyed the button out for the very worker
       whose permission had opened it. */
    const MAY_MAP = SRV.MAY_MAP;
    function mayMap() {
        if (MAY_MAP) return true;
        toast('The farm owner has not let you use Maps.', 'error');
        return false;
    }
    /* The camera and the recorder, same rule: a picture or a clip on a day is
       the tool's act, and the note it becomes is where it is filed. */
    const MAY_SHOOT = SRV.MAY_SHOOT;
    function mayShoot() {
        if (MAY_SHOOT) return true;
        toast('The farm owner has not let you use the camera.', 'error');
        return false;
    }
    const MAY_FILM = SRV.MAY_FILM;
    function mayFilm() {
        if (MAY_FILM) return true;
        toast('The farm owner has not let you record video.', 'error');
        return false;
    }
    const MAY_SPEAK = SRV.MAY_SPEAK;
    function maySpeak() {
        if (MAY_SPEAK) return true;
        toast('The farm owner has not let you record voice notes.', 'error');
        return false;
    }

    /* THREE DOTS WITH NOTHING BEHIND THEM.
     *
     * Every row in the day sheet answers to one of the pens above. A worker
     * holding none of them was still shown the dots, and tapping them opened
     * a white box with a title and no rows — which reads as a broken screen,
     * not as a closed door. The flags are counted next to the rows themselves
     * (see the @php block at the top of activities-sheets).
     *
     * The day's answer is finished here rather than there because one row —
     * saved weather — is offered per DAY, not per farm: it is a read, so a
     * worker who may do nothing else still gets the dots on the days that
     * have a reading stored, and only on those.
     *
     * A sweep rather than a condition at each render site: the day header is
     * built in two places (Blade for the first paint, JS for every rebuild)
     * and cloned into the mirror by a third, and one function passed over the
     * result keeps all three honest. */
    function dayMenuHasSomething(dateKey) {
        if (window.DAY_MENU_STATIC_ROWS !== false) return true;

        return !!(window.SAVED_WX_DATES && window.SAVED_WX_DATES.has(dateKey));
    }
    function syncDayKebabs(root) {
        const scope = root || document;
        $qsa('.day-menu-btn', scope).forEach((b) => {
            b.hidden = !dayMenuHasSomething(b.getAttribute('data-date') || '');
        });
        // The card sheet keeps "Advanced info" for everyone, so this is only
        // ever reached if that row is gated one day too.
        if (window.CARD_MENU_ROWS === 0) {
            $qsa('.card-menu-btn', scope).forEach((b) => { b.hidden = true; });
        }
    }
    window.syncDayKebabs = syncDayKebabs;

    /* The same door for the plan itself. A drag is the one write with no button
       to grey out, so it has to be turned away where it lands. */
    function mayEditBoard() {
        if (CAN_EDIT) return true;
        toast(WHY_NO_EDIT, 'error');
        return false;
    }

    document.addEventListener('click', (e) => {
        const header = e.target.closest && e.target.closest('#activitiesList .date-header');
        if (!header || e.target.closest('.date-header-btn, .date-header-weather, .day-warn-btn, .date-header-cash, .dd-btn, .wk-switch')) return;
        const group = header.closest('.date-group');
        if (!group) return;
        const key = (group.getAttribute('data-date') || '').trim();
        quietTheBoard(340);
        if (group.classList.toggle('is-folded')) OPEN_DAYS.delete(key);
        else OPEN_DAYS.add(key);
        saveOpenDays();
    });

    /* THE DAYS THAT KEEP THEIR ROW WITH NO ACTIVITY ON THEM.
     *
     * The board used to run from the first activity to the last and skip the
     * days a longer activity runs across. So moving the only task off the
     * first or the last day took that day's stock lines, notes and money off
     * the board with it (the owner, 2026-12-22: "it dissappears... it should
     * still be there"). A day holding any record of its own keeps its row,
     * wherever it falls. Twin of $keptDays in activities.blade.php. */
    function daysWithRecords(notesByDate, inlineByDate) {
        const kept = new Set();
        const add = (d) => { if (/^\d{4}-\d{2}-\d{2}$/.test(d)) kept.add(d); };
        [DAY_IV_NOTES, MONEY_HIDDEN ? {} : DAY_EXPENSES, inlineByDate || {}].forEach((byDay) => {
            Object.keys(byDay).forEach((d) => { if ((byDay[d] || []).length) add(d); });
        });
        if (!MONEY_HIDDEN) Object.keys(DAY_INCOMES).forEach((d) => { if ((DAY_INCOMES[d].rows || []).length) add(d); });
        Object.keys(notesByDate || {}).forEach(add);
        return kept;
    }

    function reorderAndRenumberActivitiesCore() {
        const list = $id('activitiesList');
        if (!list) return;
        const cards = $qsa('.activity-card[data-id]', list);

        // Group by date (sentinel key sorts last).
        const groups = {};
        cards.forEach((el) => {
            const key = (el.getAttribute('data-target-date') || '').trim() || '__no-date__';
            (groups[key] = groups[key] || []).push(el);
        });

        // Within a date: manual sequenceOrder → lot signature → id.
        Object.values(groups).forEach((arr) => arr.sort((a, b) => {
            const seqA = parseInt(a.getAttribute('data-sequence-order'), 10) || 0;
            const seqB = parseInt(b.getAttribute('data-sequence-order'), 10) || 0;
            if (seqA !== seqB) return seqA - seqB;
            const sa = a.getAttribute('data-lot-signature') || '';
            const sb = b.getAttribute('data-lot-signature') || '';
            if (sa !== sb) return sa.localeCompare(sb);
            return (parseInt(a.getAttribute('data-id'), 10) || 0) - (parseInt(b.getAttribute('data-id'), 10) || 0);
        }));

        // Covered-day set + overall span for rest-day interleaving.
        const covered = new Set();
        let firstDate = null;
        let lastDate = null;
        cards.forEach((el) => {
            const startStr = (el.getAttribute('data-target-date') || '').trim();
            if (!startStr) return;
            const endStr = (el.getAttribute('data-target-end-date') || '').trim() || startStr;
            const start = parseLocalDate(startStr);
            const end = parseLocalDate(endStr);
            if (!start || !end) return;
            const cur = new Date(start.getTime());
            while (cur <= end) {
                covered.add(isoFromDate(cur));
                cur.setDate(cur.getDate() + 1);
            }
            if (!firstDate || start < firstDate) firstDate = new Date(start.getTime());
            if (!lastDate || end > lastDate) lastDate = new Date(end.getTime());
        });

        // Snapshot notes + markers BEFORE the wipe.
        const notesByDate = {};
        $qsa('.date-note-block[data-date]', list).forEach((el) => {
            const key = (el.getAttribute('data-date') || '').trim();
            // The note's BODY, not the block's innerHTML — that also holds the
            // edit and delete buttons, and feeding them back in nested a copy
            // of the note inside itself and doubled its buttons every reorder.
            const content = (el.querySelector('.date-note-inner')?.innerHTML || '').trim();
            // Attachments count as content: a chips-only note that was kept
            // out of the snapshot vanished from the board on every reorder.
            const media = el.getAttribute('data-media') || '[]';
            let hasMedia = false;
            try { hasMedia = (JSON.parse(media) || []).length > 0; } catch (_) { hasMedia = false; }
            if (key && el.style.display !== 'none' && (content !== '' || hasMedia)) {
                notesByDate[key] = { html: content, media };
                _dateNoteIdsFor(key);
            }
        });
        // Inline notes sit BETWEEN the cards, so the wipe below takes them with
        // it — nothing rebuilt them, which is why a note vanished the moment
        // its day was reordered. Remember each one with the card it sits above,
        // so it can land back in the same slot whatever the new order is.
        const inlineByDate = {};
        $qsa('.inline-note', list).forEach((el) => {
            const key = (el.closest('.date-activities, .rest-notes')?.getAttribute('data-date') || '').trim();
            if (!key) return;
            let anchor = el.nextElementSibling;
            while (anchor && !anchor.matches('.activity-card[data-id]')) anchor = anchor.nextElementSibling;
            (inlineByDate[key] = inlineByDate[key] || []).push({
                el, beforeId: anchor ? anchor.getAttribute('data-id') : null,
            });
        });
        const markersByDate = snapshotMarkers(list);

        // Seated shed notes ride the rebuild the way sticky notes do: the
        // element survives, anchored to the card it sat above.
        const ivnByDate = {};
        $qsa('.date-activities .ivn-row[data-move-id]', list).forEach((el) => {
            const key = (el.closest('.date-activities')?.getAttribute('data-date') || '').trim();
            if (!key) return;
            let anchor = el.nextElementSibling;
            while (anchor && !anchor.matches('.activity-card[data-id]')) anchor = anchor.nextElementSibling;
            (ivnByDate[key] = ivnByDate[key] || []).push({ el, beforeId: anchor ? anchor.getAttribute('data-id') : null });
        });

        // Every day from the first activity to the last, and any day before,
        // after or in the middle of a longer activity that holds a record.
        const kept = daysWithRecords(notesByDate, inlineByDate);
        const days = new Set(kept);
        if (firstDate && lastDate) {
            const cur = new Date(firstDate.getTime());
            while (cur <= lastDate) {
                days.add(isoFromDate(cur));
                cur.setDate(cur.getDate() + 1);
            }
        }
        const timeline = [];
        let colorCursor = 0;
        [...days].sort().forEach((key) => {
            if (groups[key]) {
                timeline.push({ type: 'group', key, color: colorCursor });
                colorCursor = (colorCursor + 1) % 8;
            } else if (!covered.has(key) || kept.has(key)) {
                timeline.push({ type: 'rest', key, running: covered.has(key) });
            }
        });
        if (groups['__no-date__']) timeline.push({ type: 'group', key: '__no-date__', color: 0 });

        // Wipe + rebuild.
        list.innerHTML = cards.length ? '' : EMPTY_STATE_HTML;
        timeline.forEach((item) => {
            if (item.type === 'rest') {
                list.insertAdjacentHTML('beforeend', buildRestDayHtml(item.key, false, notesByDate[item.key] || null, item.running));
                const row = list.lastElementChild;
                paintRestMoney(row);
                // Its notes stay with it: they had no place on a quiet day
                // and left the board until a task came back.
                const pad = $qs('.rest-notes', row);
                (inlineByDate[item.key] || []).forEach((n) => pad.appendChild(n.el));
                delete inlineByDate[item.key];
                if (markersByDate[item.key]) {
                    list.insertAdjacentHTML('beforeend', buildMarkerHtml(item.key, markersByDate[item.key]));
                    delete markersByDate[item.key];
                }
                return;
            }
            const key = item.key;
            const groupCards = groups[key];
            const allHidden = key !== '__no-date__'
                && groupCards.length > 0
                && groupCards.every((el) => el.classList.contains('is-hidden'));
            if (allHidden) {
                list.insertAdjacentHTML('beforeend', buildRestDayHtml(key, true));
                renderIvNotes($qs('.day-ivnotes', list.lastElementChild));
            }
            const markerInfo = key !== '__no-date__' ? (markersByDate[key] || null) : null;
            const noteInfo = notesByDate[key] || null;
            const groupEl = buildDateGroupShell(key, item.color, groupCards, noteInfo ? noteInfo.html : '', !!markerInfo, allHidden, noteInfo ? noteInfo.media : '[]');
            const holder = $qs('.date-activities', groupEl);
            groupCards.forEach((el) => holder.appendChild(el));
            // The day's inline notes go back between the cards they belonged
            // to; one whose card left the day lands at the end of it.
            (inlineByDate[key] || []).forEach((n) => {
                const anchor = n.beforeId ? $qs(`.activity-card[data-id="${n.beforeId}"]`, holder) : null;
                holder.insertBefore(n.el, anchor);
            });
            // A note's stored key is derived from its neighbours' order, so a
            // reorder can leave it pointing at the wrong slot — persist the new
            // one, or a reload would show the note somewhere else.
            if (/^\d{4}-\d{2}-\d{2}$/.test(key)) {
                (inlineByDate[key] || []).forEach((n) => {
                    if (!n.el.getAttribute('data-inline-note')) return;
                    const fresh = inlineNoteKey(n.el);
                    if (fresh === (parseInt(n.el.getAttribute('data-sort-key') || '0', 10) || 0)) return;
                    n.el.setAttribute('data-sort-key', String(fresh));
                    saveInlineNote(n.el, key, fresh);
                });
            }
            delete inlineByDate[key];
            (ivnByDate[key] || []).forEach((n) => {
                const anchor = n.beforeId ? $qs(`.activity-card[data-id="${n.beforeId}"]`, holder) : null;
                holder.insertBefore(n.el, anchor);
            });
            // A seat is derived from its neighbours' order; a reorder can
            // leave it pointing at the wrong slot, so the fresh one persists.
            if (/^\d{4}-\d{2}-\d{2}$/.test(key)) {
                (ivnByDate[key] || []).forEach((n) => {
                    const fresh = ivnFlowKey(n.el);
                    if (fresh === (parseInt(n.el.getAttribute('data-sort-key') || '0', 10) || 0)) return;
                    n.el.setAttribute('data-sort-key', String(fresh));
                    saveIvnSlot(n.el.getAttribute('data-move-id'), fresh, true);
                });
            }
            delete ivnByDate[key];
            list.appendChild(groupEl);
            if (markerInfo) {
                list.insertAdjacentHTML('beforeend', buildMarkerHtml(key, markerInfo));
                delete markersByDate[key];
            }
        });

        // Orphan markers (no matching group) at the bottom.
        Object.keys(markersByDate).forEach((k) => list.insertAdjacentHTML('beforeend', buildMarkerHtml(k, markersByDate[k])));
        // A stock line with a seat on a day that has just become a day of
        // cards again: it had no element to carry over, so it is drawn.
        placeIvnFlowRows(true);
        // Which days the workers see, put back on the fresh headers.
        paintWorkerDays(list);
        // Fresh day headers: take the dots off any day whose menu is empty.
        syncDayKebabs(list);
        // If the mirror is open, its copies were made before this rebuild.
        window.mirrorRefresh?.();
    }

    function snapshotMarkers(list) {
        const map = {};
        $qsa('.progress-marker[data-date]', list).forEach((el) => {
            const key = (el.getAttribute('data-date') || '').trim();
            if (!key) return;
            map[key] = {
                id: el.getAttribute('data-marker-id') || '',
                note: ($qs('.progress-marker-note', el)?.textContent || '').trim(),
            };
        });
        return map;
    }

    // FLIP: the rebuild reuses the same card nodes, so measuring each card's box
    // before and after lets us slide it from its old spot to the new one — a
    // moved activity glides into its date instead of snapping. Honors
    // reduced-motion. `mutate` is the DOM-rewriting rebuild.
    const REORDER_EASE = 'cubic-bezier(.22,1,.36,1)';
    function flipReorder(mutate) {
        const list = $id('activitiesList');
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!list || reduce) { mutate(); return; }

        // First: where every card sits right now.
        const before = new Map();
        $qsa('.activity-card[data-id]', list).forEach((el) => {
            before.set(el.getAttribute('data-id'), el.getBoundingClientRect());
        });

        mutate();   // Last: the reused nodes land in their new positions.

        // Invert: park each moved card back at its old spot, transition off.
        const moved = [];
        $qsa('.activity-card[data-id]', list).forEach((el) => {
            const prev = before.get(el.getAttribute('data-id'));
            if (!prev) return;   // brand-new card — leave its own enter effect
            const now = el.getBoundingClientRect();
            const dx = prev.left - now.left;
            const dy = prev.top - now.top;
            if (Math.abs(dx) < 1 && Math.abs(dy) < 1) return;
            el.style.transition = 'none';
            el.style.transform = `translate(${dx}px, ${dy}px)`;
            moved.push(el);
        });
        if (!moved.length) return;

        // Play: flush the inverted positions, then release them to ease home.
        void list.offsetWidth;
        moved.forEach((el) => {
            el.style.transition = `transform .28s ${REORDER_EASE}`;
            el.style.transform = '';
            el.addEventListener('transitionend', function done() {
                el.style.transition = '';
                el.removeEventListener('transitionend', done);
            }, { once: true });
        });
    }

    // Wrapped so the active filters re-apply after every rebuild. Pass
    // animate=true (drag drops) to slide cards to their new places via FLIP.
    function reorderAndRenumberActivities(animate) {
        if (animate) flipReorder(reorderAndRenumberActivitiesCore);
        else reorderAndRenumberActivitiesCore();
        // The groups were rebuilt from the cards; the strips have to be shown
        // back to their places among them.
        if (typeof placeMoneyBlocks === 'function') placeMoneyBlocks();
        refreshHiddenActivityCount();
        if (hasActiveFilters()) applyActivityFilter();
        else announceBoardChange();
        refreshDayWarnings();   // date groups changed → recompute per-day reminders
    }

    /* ---- Task types: several at once ---------------------------------
     * The order is the record: the first one picked leads, and leading means
     * colouring the card, answering the filters and deciding which tab the
     * task belongs to. The rest are what else went in the tank.
     *
     * Some things must not share one: copper burns leaves when it meets an
     * oil or an acidic partner, and a herbicide in a knapsack that later
     * sprays a crop is a mistake you only make once. Saying so here is
     * cheaper than saying it after the field turns. */
    const TT_SOLO = { copper_fungicide: 'Copper products', herbicide: 'Herbicide' };
    const TT_SOLO_WHY = {
        copper_fungicide: 'Copper burns leaves when mixed with oils or acids, and it kills most biologicals. Spray it on its own.',
        herbicide: 'Do not mix a herbicide with anything meant to help the crop. Rinse the sprayer well before using it for anything else.',
    };

    let TASK_TYPES = [];   // slugs, in the order they were picked
    let SPRAY_DIRS = [];   // where the spray goes, for a spray task (2026-10-07)

    const taskTypes = () => TASK_TYPES.slice();

    function paintTaskTypes() {
        const tags = $qsa('#activityTypeTags .tt-tag');
        tags.forEach((t) => {
            const slug = t.getAttribute('data-type');
            const at = TASK_TYPES.indexOf(slug);
            t.classList.toggle('is-on', at >= 0);
            t.classList.toggle('is-lead', at === 0);
            t.setAttribute('aria-pressed', at >= 0 ? 'true' : 'false');
        });
        // The hidden select stays the primary type for everything downstream.
        const sel = $id('activityType');
        if (sel) sel.value = TASK_TYPES[0] || '';

        const warn = $id('activityTypeWarn');
        if (warn) {
            const clash = TASK_TYPES.length > 1 ? TASK_TYPES.find((t) => TT_SOLO[t]) : null;
            warn.hidden = !clash;
            if (clash) {
                warn.innerHTML = '<b>' + esc(TT_SOLO[clash]) + ' should go out alone.</b> ' + esc(TT_SOLO_WHY[clash]);
            }
        }
        paintSpray();
        const hint = $id('activityTypeHint');
        if (hint) {
            hint.textContent = TASK_TYPES.length > 1
                ? 'Main type: ' + (ACTIVITY_TYPE_LABELS[TASK_TYPES[0]] || TASK_TYPES[0]) + '. Tap it again to remove it.'
                : 'Pick one, or more if they go in the same tank.';
        }

        /* The tag on the form is the answer, so it has to say the answer: the
         * leading kind by name, and how many are riding with it. "2 selected"
         * would make somebody open the box again to find out which. */
        const btn = $id('activityTypeBtn');
        const btnText = $id('activityTypeBtnText');
        if (btn && btnText) {
            const lead = TASK_TYPES[0];
            btn.classList.toggle('is-set', !!lead);
            btnText.textContent = !lead
                ? 'Choose a task type'
                : (ACTIVITY_TYPE_LABELS[lead] || lead)
                    + (TASK_TYPES.length > 1 ? ' +' + (TASK_TYPES.length - 1) + ' more' : '');
        }
    }

    /* Spray direction: shown when a picked type is a spray, kept in a set. */
    function paintSpray() {
        const wrap = $id('activitySprayWrap');
        if (!wrap) return;
        const show = TASK_TYPES.some((t) => SPRAY_TYPES.includes(t));
        if (show && wrap.hidden) { wrap.hidden = false; wrap.classList.remove('is-in'); void wrap.offsetWidth; wrap.classList.add('is-in'); }
        if (!show) wrap.hidden = true;
        $qsa('#activitySprayTags .spray-tag').forEach((b) => b.setAttribute('aria-pressed', String(SPRAY_DIRS.includes(b.getAttribute('data-dir')))));
    }
    function setSprayDirs(list) { SPRAY_DIRS = (list || []).filter((d) => SPRAY_DIR_LABELS[d]); paintSpray(); }
    function sprayDirsForSave() { return TASK_TYPES.some((t) => SPRAY_TYPES.includes(t)) ? SPRAY_DIRS.slice() : []; }
    $id('activitySprayTags')?.addEventListener('click', (e) => {
        const b = e.target.closest('.spray-tag');
        if (!b) return;
        const d = b.getAttribute('data-dir');
        SPRAY_DIRS = SPRAY_DIRS.includes(d) ? SPRAY_DIRS.filter((x) => x !== d) : SPRAY_DIRS.concat(d);
        paintSpray();
    });

    function setTaskTypes(list) {
        const known = new Set($qsa('#activityTypeTags .tt-tag').map((t) => t.getAttribute('data-type')));
        TASK_TYPES = (list || []).filter((t) => t && known.has(t))
            .filter((t, i, a) => a.indexOf(t) === i);
        paintTaskTypes();
    }

    /* ---- Priority, and how long it takes ------------------------------
     * Two short lists behind two tags. The hidden selects are still the
     * source of truth — the save, the card's colour and the filters all read
     * them — so these only write into them and repaint the tag. Anything that
     * sets the select programmatically (loading an activity to edit) fires a
     * change, which is what keeps the words on the tag honest. */
    function paintPick(selectId, textId) {
        const sel = $id(selectId);
        const out = $id(textId);
        if (!sel || !out) return;
        out.textContent = sel.options[sel.selectedIndex]?.textContent.trim() || '';
        // The row that is chosen says so when the list is next opened.
        const list = $qs(`.pick-list[data-pick-for="${selectId}"]`);
        list?.querySelectorAll('.pick-row').forEach((r) => {
            r.classList.toggle('is-on', r.getAttribute('data-value') === sel.value);
        });
    }

    $id('activityPriorityBtn')?.addEventListener('click', () => window.openSheet?.('priorityPickSheet'));
    $id('activityTimeBtn')?.addEventListener('click', () => window.openSheet?.('timePickSheet'));

    document.addEventListener('click', (e) => {
        const row = e.target.closest('.pick-list .pick-row');
        if (!row) return;
        const forId = row.closest('.pick-list').getAttribute('data-pick-for');
        const sel = $id(forId);
        if (!sel) return;
        sel.value = row.getAttribute('data-value');
        sel.dispatchEvent(new Event('change', { bubbles: true }));
        paintPick(forId, forId === 'activityPriority' ? 'activityPriorityText' : 'activityTimeText');
        window.closeSheet?.(forId === 'activityPriority' ? 'priorityPickSheet' : 'timePickSheet');
    });

    // Anything that writes the select — including loading an activity to edit
    // — repaints its tag, so the two can never say different things.
    $id('activityPriority')?.addEventListener('change', () => paintPick('activityPriority', 'activityPriorityText'));
    $id('activityTimeRequired')?.addEventListener('change', () => paintPick('activityTimeRequired', 'activityTimeText'));
    paintPick('activityPriority', 'activityPriorityText');
    paintPick('activityTimeRequired', 'activityTimeText');

    // The tag opens the box; the box writes back through paintTaskTypes.
    $id('activityTypeBtn')?.addEventListener('click', () => window.openSheet?.('taskTypeSheet'));

    $id('activityTypeTags')?.addEventListener('click', (e) => {
        const tag = e.target.closest('.tt-tag');
        if (!tag) return;
        const slug = tag.getAttribute('data-type');
        const at = TASK_TYPES.indexOf(slug);
        if (at >= 0) TASK_TYPES.splice(at, 1);
        else TASK_TYPES.push(slug);
        paintTaskTypes();
    });

    /* ================================================================
     * DAY REMINDERS — advisory "double-check this" flags per date group.
     * Pure client-side: reads each card's date / type / lots (+ the weather
     * feed for rain), renders an amber pill in the date header, and lists the
     * reasons in a sheet where each can be marked as read (localStorage).
     * ================================================================ */
    // Chemical groupings by activityType slug.
    const WARN_SPRAYS_ALL   = new Set(['foliar_spray', 'herbicide', 'pesticide', 'copper_fungicide', 'fungicide']);
    const WARN_TODAY_STRONG = new Set(['herbicide', 'copper_fungicide']);                       // herbicide / bactericide today
    const WARN_PREV_SPRAY   = new Set(['herbicide', 'pesticide', 'fungicide', 'copper_fungicide']); // any spray yesterday (foliar is fine)
    const WARN_GRANULAR     = new Set(['fertilizer']);
    const WARN_HERB         = new Set(['herbicide']);
    const WARN_HERB_WINDOW_DAYS = 4;   // clear days a herbicide pass wants after it
    const WARN_RAIN_CODES   = new Set([51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82, 95, 96, 99]);
    const WARN_ICON = '<svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>';

    const WARN_READ_KEY = 'warnRead:' + SRV.SCHEDULE_ID;
    function loadWarnRead() {
        try { return new Set(JSON.parse(localStorage.getItem(WARN_READ_KEY) || '[]')); } catch (_) { return new Set(); }
    }
    function saveWarnRead(set) {
        try { localStorage.setItem(WARN_READ_KEY, JSON.stringify([...set])); } catch (_) { /* private mode */ }
    }

    // Per-lot, per-date rain forecast, filled in by the weather IIFE once its
    // fetch resolves. { lotId: { 'YYYY-MM-DD': dayObj } }.
    let WX_BY_LOT_DATE = {};
    function warnIsRainy(d) {
        if (!d) return false;
        if (d.code != null && WARN_RAIN_CODES.has(Number(d.code))) return true;
        return d.pop != null && Number(d.pop) >= 60;
    }
    const warnChem = (type) => (ACTIVITY_TYPE_LABELS[type] || type || 'spray');
    const warnLotName = (lotId) => (LOT_NAMES[lotId] || ('Lot #' + lotId));
    function warnTodayKey() {
        const n = new Date();
        return `${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}-${String(n.getDate()).padStart(2, '0')}`;
    }

    let DAY_WARNINGS = {};   // dateKey → [{ sig, ico, title, lots:[ids], detail }]
    function computeDayWarnings() {
        const out = {};
        const list = $id('activitiesList');
        if (!list) return out;

        // Index cards: date → lot → [{type,id,title}], and date → [acts].
        const byDateLot = {};   // byDateLot[date][lotId] = [{type,id,title}]
        const byDate = {};      // byDate[date] = [{type,id,title,lots:[ids]}]
        $qsa('.activity-card[data-id]', list).forEach((card) => {
            const date = (card.getAttribute('data-target-date') || '').trim();
            if (!date) return;
            const type = card.getAttribute('data-activity-type') || '';
            // A task can be several things at once; the rules ask about all of
            // them, not just the one that colours the card.
            const types = (card.getAttribute('data-activity-types') || type)
                .split(',').map((t) => t.trim()).filter(Boolean);
            const id = card.getAttribute('data-id');
            const title = ($qs('.activity-card-title', card)?.textContent || 'Activity').trim();
            const lots = $qsa('.activity-card-lothead .lot-tag[data-lot-id]', card)
                .map((t) => parseInt(t.getAttribute('data-lot-id'), 10)).filter(Boolean);
            (byDate[date] = byDate[date] || []).push({ type, types, id, title, lots });
            (byDateLot[date] = byDateLot[date] || {});
            lots.forEach((lid) => { (byDateLot[date][lid] = byDateLot[date][lid] || []).push({ type, types, id, title }); });
        });

        // "Is this task any of these?" — a task carrying a fungicide and an
        // insecticide answers yes to both.
        const actIs = (a, set) => (a.types || [a.type]).some((t) => set.has(t));
        const actTypes = (a) => (a.types && a.types.length ? a.types : [a.type]).filter(Boolean);

        const seen = new Set();
        const push = (date, w) => {
            if (seen.has(date + '|' + w.sig)) return;
            seen.add(date + '|' + w.sig);
            (out[date] = out[date] || []).push(w);
        };
        const today = warnTodayKey();

        Object.keys(byDate).forEach((date) => {
            const prev = isoFromDate(new Date(parseLocalDate(date).getTime() - 86400000));
            const lotsToday = byDateLot[date] || {};
            const lotsPrev = byDateLot[prev] || {};

            // What is in one tank. This is about the task itself rather than
            // the ground it lands on, so it is asked once per task and names
            // every lot that task covers.
            (byDate[date] || []).forEach((a) => {
                const mine = actTypes(a);
                if (mine.length < 2) return;
                const solo = mine.find((t) => t === 'copper_fungicide' || t === 'herbicide');
                if (!solo) return;
                const others = mine.filter((t) => t !== solo).map((t) => warnChem(t)).join(', ');
                const where = (a.lots || []).length
                    ? a.lots.map((l) => warnLotName(l)).join(', ')
                    : 'the whole farm';
                push(date, {
                    sig: `tank|${date}|${a.id}`,
                    ico: '🧪',
                    title: warnChem(solo) + ' is mixed with something else',
                    lots: a.lots || [],
                    detail: `"${a.title}" on ${where} puts ${warnChem(solo)} in the same tank as ${others}. `
                        + (solo === 'copper_fungicide'
                            ? 'Copper burns leaves when mixed with oils or acids, and it kills most biologicals. Spray it on its own.'
                            : 'Do not mix a herbicide with anything meant to help the crop. Rinse the sprayer well before its next job.'),
                });
            });

            Object.keys(lotsToday).forEach((lidStr) => {
                const lid = parseInt(lidStr, 10);
                const todays = lotsToday[lid];
                const prevs = lotsPrev[lid] || [];

                // Rule 2 — two+ activities on the same lot, same day.
                if (todays.length >= 2) {
                    const ids = todays.map((a) => a.id).sort().join(',');
                    push(date, {
                        sig: `sameday|${date}|${lid}|${ids}`,
                        ico: '🔁',
                        title: 'Two activities on the same lot today',
                        lots: [lid],
                        detail: `${warnLotName(lid)} has ${todays.length} activities today (${todays.map((a) => a.title).join(', ')}). Check that they do not clash (e.g. spraying while irrigating) and are not duplicates.`,
                    });
                }

                // Rules that need yesterday on the same lot.
                if (prevs.length) {
                    // Rule 1 — herbicide/bactericide today after any spray yesterday.
                    const strongToday = todays.find((a) => actIs(a, WARN_TODAY_STRONG));
                    const sprayPrev = prevs.find((a) => actIs(a, WARN_PREV_SPRAY));
                    if (strongToday && sprayPrev) {
                        push(date, {
                            sig: `overload|${date}|${lid}|${strongToday.type}>${sprayPrev.type}`,
                            ico: '🧪',
                            title: 'Chemical sprays two days in a row',
                            lots: [lid],
                            detail: `${warnLotName(lid)} got ${warnChem(sprayPrev.type)} yesterday, and today you are applying ${warnChem(strongToday.type)}. Strong sprays two days in a row can stress the crop or burn its leaves. Space them a few days apart.`,
                        });
                    }
                    // Rule 3 — granular fertilizer two days running.
                    const granToday = todays.find((a) => actIs(a, WARN_GRANULAR));
                    const granPrev = prevs.find((a) => actIs(a, WARN_GRANULAR));
                    if (granToday && granPrev) {
                        push(date, {
                            sig: `granular2|${date}|${lid}`,
                            ico: '🧂',
                            title: 'Granular fertilizer two days in a row',
                            lots: [lid],
                            detail: `${warnLotName(lid)} got granular fertilizer yesterday and again today. Two days in a row can burn the crop or build up salt. Check the rates.`,
                        });
                    }
                }

                /* Rule 5 — a herbicide pass wants clear days after it.
                 * Any spray landing on a lot within four days of a herbicide
                 * application there gets flagged — herbicide again included.
                 * The closest pass is the one named (back = 1 first, and the
                 * sig dedupes the rest). Yesterday's herbicide-after-spray
                 * case is Rule 1's when today's spray is itself strong; this
                 * rule covers the gentler sprays and the longer window. */
                const sprayToday = todays.find((a) => actIs(a, WARN_SPRAYS_ALL));
                if (sprayToday) {
                    for (let back = 1; back <= 4; back++) {
                        if (back === 1 && actIs(sprayToday, WARN_TODAY_STRONG)) continue;   // Rule 1's ground
                        const past = isoFromDate(new Date(parseLocalDate(date).getTime() - back * 86400000));
                        const herbPast = ((byDateLot[past] || {})[lid] || []).find((a) => actIs(a, WARN_HERB));
                        if (!herbPast) continue;
                        const chemNow = actTypes(sprayToday).find((t) => WARN_SPRAYS_ALL.has(t)) || sprayToday.type;
                        push(date, {
                            sig: `herbwindow|${date}|${lid}`,
                            ico: '🌿',
                            title: 'Herbicide sprayed ' + (back === 1 ? 'yesterday' : back + ' days ago'),
                            lots: [lid],
                            detail: `${warnLotName(lid)} had herbicide ("${herbPast.title}") ${back === 1 ? 'yesterday' : back + ' days ago'}, and today you are spraying ${warnChem(chemNow)}. Wait at least ${WARN_HERB_WINDOW_DAYS} clear days after a herbicide. The crop is still stressed, and another chemical can burn its leaves. Move this one later.`,
                        });
                        break;
                    }
                }
            });

            // Rule 4 — spraying before forecast rain (today + future only).
            // Herbicide included, with its own sentence: washed-off foliar is
            // a wasted pass, but washed-off herbicide also travels — into the
            // paddy water and the lots beside it.
            if (date >= today) {
                byDate[date].forEach((a) => {
                    if (!actIs(a, WARN_SPRAYS_ALL)) return;
                    // Name the spray the rule matched on, not whichever type
                    // happens to colour the card.
                    const chemT = actTypes(a).find((t) => WARN_SPRAYS_ALL.has(t)) || a.type;
                    a.lots.forEach((lid) => {
                        const d = (WX_BY_LOT_DATE[lid] || {})[date];
                        if (!warnIsRainy(d)) return;
                        push(date, {
                            sig: `sprayrain|${date}|${lid}`,
                            ico: '🌧️',
                            title: 'Rain forecast on a spray day',
                            lots: [lid],
                            detail: `${d.emoji || '🌧️'} ${d.text || 'Rain'}${d.pop != null ? ` (${d.pop}% chance)` : ''} is forecast for ${warnLotName(lid)} on this day. `
                                + (chemT === 'herbicide'
                                    ? 'Herbicide needs dry hours to work. Rain can wash it off and carry it into the paddy water and nearby lots. Move it to a drier day.'
                                    : `Rain can wash off ${warnChem(chemT)} and waste the spray. Move it to a drier day.`),
                        });
                    });
                });
            }
        });
        return out;
    }

    function refreshDayWarnings() {
        DAY_WARNINGS = computeDayWarnings();
        const read = loadWarnRead();
        $qsa('#activitiesList .date-group[data-date]').forEach((g) => {
            const date = (g.getAttribute('data-date') || '').trim();
            const header = $qs('.date-header', g);
            if (!header) return;
            const all = DAY_WARNINGS[date] || [];
            let btn = header.querySelector('.day-warn-btn');
            // No reminders at all → no pill. Once acknowledged the pill stays
            // (so it can be reopened) but goes quiet — only unread ones pulse.
            if (!all.length) { if (btn) btn.remove(); return; }
            const unread = all.filter((w) => !read.has(w.sig)).length;
            if (!btn) {
                btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'day-warn-btn';
                btn.setAttribute('data-warn-date', date);
                const count = header.querySelector('.date-header-count');
                if (count) count.insertAdjacentElement('beforebegin', btn);
                else header.appendChild(btn);
            }
            btn.classList.toggle('has-unread', unread > 0);
            btn.innerHTML = WARN_ICON + (unread > 1 ? `<span class="cnt">${unread}</span>` : '');
            btn.title = unread > 0
                ? (unread === 1 ? (all.find((w) => !read.has(w.sig)) || {}).title : `${unread} things to check on this day`)
                : 'All reminders read. Tap to see them again.';
        });
    }

    // ---- Warning sheet: list ALL of a day's reminders, each with a read
    // checkbox. Read ones dim + strike through but stay visible so they can be
    // un-read; the header pill goes quiet once none remain unread.
    let warnSheetDate = null;
    function updateDayWarnMarkAll() {
        const markAll = $id('dayWarnMarkAll');
        if (!markAll || warnSheetDate == null) return;
        const read = loadWarnRead();
        const all = DAY_WARNINGS[warnSheetDate] || [];
        const unread = all.filter((w) => !read.has(w.sig)).length;
        markAll.style.display = all.length > 1 ? '' : 'none';
        markAll.disabled = unread === 0;
        markAll.textContent = unread === 0 ? 'All read' : 'Mark all as read';
    }
    function renderDayWarnSheet() {
        const body = $id('dayWarnBody');
        if (!body || warnSheetDate == null) return;
        const read = loadWarnRead();
        const all = DAY_WARNINGS[warnSheetDate] || [];
        const sub = $id('dayWarnSubtitle');
        if (sub) sub.textContent = prettyDate(warnSheetDate);
        if (!all.length) { closeSheet('dayWarnSheet'); return; }
        body.innerHTML = all.map((w) => {
            const isRead = read.has(w.sig);
            const lots = w.lots.map((lid) => `<span class="lot" style="background:hsl(${(lid * 137) % 360}, 55%, 40%)">${esc(warnLotName(lid))}</span>`).join('');
            return `<div class="warn-item${isRead ? ' is-read' : ''}" data-sig="${esc(w.sig)}">
                <div class="warn-item-ico" aria-hidden="true">${w.ico}</div>
                <div class="min-w-0 grow">
                    <p class="warn-item-title">${esc(w.title)}</p>
                    ${lots ? `<div class="warn-item-lots">${lots}</div>` : ''}
                    <p class="warn-item-detail">${esc(w.detail)}</p>
                    <label class="warn-read-check">
                        <input type="checkbox" data-toggle-read="${esc(w.sig)}"${isRead ? ' checked' : ''}>
                        <span>Mark as read</span>
                    </label>
                </div>
            </div>`;
        }).join('');
        updateDayWarnMarkAll();
    }
    document.addEventListener('click', (e) => {
        const openBtn = e.target.closest('.day-warn-btn');
        if (openBtn) {
            warnSheetDate = openBtn.getAttribute('data-warn-date');
            openSheet('dayWarnSheet');
            renderDayWarnSheet();
        }
    });
    // Per-notification read toggle — update state + row in place (no full re-render
    // so the checkbox doesn't lose focus), then refresh the header pill.
    document.addEventListener('change', (e) => {
        const cb = e.target.closest('[data-toggle-read]');
        if (!cb) return;
        const read = loadWarnRead();
        if (cb.checked) read.add(cb.getAttribute('data-toggle-read'));
        else read.delete(cb.getAttribute('data-toggle-read'));
        saveWarnRead(read);
        cb.closest('.warn-item')?.classList.toggle('is-read', cb.checked);
        refreshDayWarnings();
        updateDayWarnMarkAll();
    });
    $id('dayWarnMarkAll')?.addEventListener('click', () => {
        if (warnSheetDate == null) return;
        const read = loadWarnRead();
        (DAY_WARNINGS[warnSheetDate] || []).forEach((w) => read.add(w.sig));
        saveWarnRead(read);
        refreshDayWarnings();
        renderDayWarnSheet();   // re-render so every checkbox reflects "read"
    });

    function _renderCardOrReplace(activityData) {
        const list = $id('activitiesList');
        const html = renderActivityCard(activityData);
        const existing = $qs(`.activity-card[data-id="${activityData.id}"]`, list);
        if (existing) {
            existing.outerHTML = html;
        } else {
            $id('activitiesEmpty')?.remove();
            list.insertAdjacentHTML('beforeend', html);
        }
        reorderAndRenumberActivities();
        recomputeLotDayZero();
    }

    function _removeCardById(id) {
        const el = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        const finish = () => {
            el?.remove();
            reorderAndRenumberActivities();
            recomputeLotDayZero();
        };
        // Animate the card out so the change is visible rather than instant.
        if (el && window.animateOut) window.animateOut(el, finish);
        else finish();
    }

    function captureBoardSnapshot() {
        return $qsa('#activitiesList .activity-card[data-id]').map((el) => ({
            id: parseInt(el.getAttribute('data-id'), 10),
            targetDate: (el.getAttribute('data-target-date') || '').trim(),
            targetEndDate: (el.getAttribute('data-target-end-date') || '').trim() || null,
            sequenceOrder: parseInt(el.getAttribute('data-sequence-order'), 10) || 0,
        }));
    }

    async function restoreBoardSnapshot(snapshot) {
        const r = await apiQ(U.reorder(), { method: 'POST', body: { items: snapshot } }, 'Moved the plan', moveKey(snapshot));
        if (!r || !r.success) throw new Error((r && r.message) || 'reorder failed');
        snapshot.forEach((it) => {
            const el = $qs(`#activitiesList .activity-card[data-id="${it.id}"]`);
            if (!el) return;
            el.setAttribute('data-target-date', it.targetDate || '');
            el.setAttribute('data-target-end-date', it.targetEndDate || '');
            el.setAttribute('data-sequence-order', it.sequenceOrder);
        });
        reorderAndRenumberActivities();
        recomputeLotDayZero();
    }

    /* ================================================================
     * 5. FILTERS — search, type chips, hide-lots chips, show-hidden
     * ================================================================ */

    // "Quick today & tomorrow" narrows the board to the next two days.
    let ttActive = false;
    function _ttDates() {
        const d = new Date();
        const iso = (x) => x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0');
        const tom = new Date(d.getFullYear(), d.getMonth(), d.getDate() + 1);
        return { today: iso(d), tomorrow: iso(tom) };
    }
    function _cardInTodayTomorrow(card) {
        const start = (card.getAttribute('data-target-date') || '').trim();
        if (!start) return false;
        const end = (card.getAttribute('data-target-end-date') || '').trim() || start;
        const { today, tomorrow } = _ttDates();
        return start <= tomorrow && end >= today;   // overlaps [today, tomorrow]
    }

    function hasActiveFilters() {
        const q = ($id('activitySearchInput')?.value || '').trim();
        const types = $id('typeFilterChips') ? chipValues($id('typeFilterChips')) : [];
        const lots = $id('lotFilterChips') ? chipValues($id('lotFilterChips')) : [];
        const tags = $id('tagFilterChips') ? chipValues($id('tagFilterChips')) : [];
        return q !== '' || types.length > 0 || lots.length > 0 || tags.length > 0 || ttActive;
    }

    // The Tags row of the filter sheet: chips for whatever words the season
    // has coined. Painted when the dictionary answers; absent tags, the row
    // stays hidden and the sheet reads exactly as before.
    async function paintTagFilterChips() {
        const wrap = $id('tagFilterWrap');
        const group = $id('tagFilterChips');
        if (!wrap || !group || !window.smTags) return;
        const all = await smTags.all();
        const keep = new Set(chipValues(group));
        group.innerHTML = (all || []).map((t) =>
            `<button type="button" class="chip min-h-9! py-1! text-xs${keep.has(String(t.id)) ? ' is-selected' : ''}" data-value="${t.id}">\u{1F3F7}\uFE0F ${escapeHtml(t.name)}</button>`).join('');
        wrap.classList.toggle('hidden', !(all || []).length);
    }
    window.__paintTagFilterChips = paintTagFilterChips;
    paintTagFilterChips();

    function _cardAllLotsHidden(card, hiddenLotIds) {
        const sig = String(card.getAttribute('data-lot-signature') || '').trim();
        const lotIds = sig ? sig.split(',').filter(Boolean) : [];
        if (lotIds.length === 0) return hiddenLotIds.includes('__na__');
        return lotIds.every((id) => hiddenLotIds.includes(id));
    }

    function applyActivityFilter() {
        const list = $id('activitiesList');
        if (!list) return;
        const raw = ($id('activitySearchInput')?.value || '').trim().toLowerCase();
        const needle = raw.replace(/\s+/g, ' ');
        const activeTypes = $id('typeFilterChips') ? chipValues($id('typeFilterChips')) : [];
        const hiddenLotIds = $id('lotFilterChips') ? chipValues($id('lotFilterChips')) : [];
        const activeTags = $id('tagFilterChips') ? chipValues($id('tagFilterChips')) : [];
        const hasType = activeTypes.length > 0;
        const hasLots = hiddenLotIds.length > 0;
        const hasTags = activeTags.length > 0;
        const cards = $qsa('.activity-card[data-id]', list);

        $id('lotFilterClearBtn')?.classList.toggle('hidden', !hasLots);

        if (!needle && !hasType && !hasLots && !hasTags && !ttActive) {
            cards.forEach((c) => c.classList.remove('filter-hidden'));
            $qsa('.date-group', list).forEach((g) => {
                g.classList.remove('group-collapsed');
                // Clearing filters restores each day's own accordion state.
                g.classList.toggle('is-folded', !OPEN_DAYS.has((g.getAttribute('data-date') || '').trim()));
            });
            $qsa('.rest-day-marker', list).forEach((r) => r.classList.remove('filters-active'));
            const count = $id('activitySearchCount');
            if (count) count.textContent = '';
            announceBoardChange();   // clearing filters is a change too
            return;
        }

        let visible = 0;
        cards.forEach((card) => {
            const text = ((card.getAttribute('data-search') || '') + ' ' + card.textContent.toLowerCase()).replace(/\s+/g, ' ');
            const cardType = String(card.getAttribute('data-activity-type') || '');
            const cardTags = String(card.getAttribute('data-tag-ids') || '').split(',').filter(Boolean);
            const matches = (!needle || text.includes(needle))
                && (!hasType || activeTypes.includes(cardType))
                && (!hasTags || cardTags.some((id) => activeTags.includes(id)))
                && (!ttActive || _cardInTodayTomorrow(card))
                && (!hasLots || !_cardAllLotsHidden(card, hiddenLotIds));
            card.classList.toggle('filter-hidden', !matches);
            if (matches) visible++;
        });

        // Collapse date groups whose every card is filtered out; hide rest days.
        // Days with matches unfold so the results are actually visible.
        $qsa('.date-group', list).forEach((g) => {
            const hasVisible = $qsa('.activity-card[data-id]:not(.filter-hidden)', g).length > 0;
            g.classList.toggle('group-collapsed', !hasVisible);
            if (hasVisible) g.classList.remove('is-folded');
        });
        $qsa('.rest-day-marker', list).forEach((r) => r.classList.add('filters-active'));

        const count = $id('activitySearchCount');
        if (count) count.textContent = `${visible} shown`;
        announceBoardChange();
    }

    /**
     * The calendar view mirrors whatever the list is currently showing, so it
     * redraws whenever the board is rebuilt or refiltered. Coalesced to one
     * notification per frame — a drag can trigger several in a row.
     */
    let boardChangeQueued = false;
    function announceBoardChange() {
        if (boardChangeQueued) return;
        boardChangeQueued = true;
        requestAnimationFrame(() => {
            boardChangeQueued = false;
            document.dispatchEvent(new CustomEvent('activities:rendered'));
        });
    }

    let searchTimer = null;
    $id('activitySearchInput')?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyActivityFilter, 80);
    });

    document.addEventListener('chips:change', (e) => {
        const group = e.target;
        if (!group || !group.id) return;
        if (group.id === 'typeFilterChips' || group.id === 'lotFilterChips' || group.id === 'tagFilterChips') applyActivityFilter();
        if (group.id === 'laborGroupsContainer' || group.id === 'laborWorkersContainer') updateLaborFilterHint();
    });

    $id('lotFilterAllBtn')?.addEventListener('click', () => {
        $qsa('#lotFilterChips .chip').forEach((c) => c.classList.add('is-selected'));
        applyActivityFilter();
    });
    $id('lotFilterClearBtn')?.addEventListener('click', () => {
        $qsa('#lotFilterChips .chip').forEach((c) => c.classList.remove('is-selected'));
        applyActivityFilter();
    });

    /* THE BOARD DOES NOT MOVE UNDER YOU WHEN YOU CHANGE WHAT IT SHOWS.
     *
     * Showing hidden activities, or bringing back the days where everything
     * is already done, inserts rows ABOVE where you are reading as well as
     * below. A scroll position is a pixel count, so the page keeps the count
     * and the work you were looking at slides down the screen - a couple of
     * hundred pixels in an ordinary season, which reads as the board jumping
     * back towards the first task.
     *
     * Chrome anchors scroll for this by itself some of the time, and not
     * while a sheet is open over the top - which is exactly when these get
     * toggled, because the eye sheet is where they live on a phone.
     *
     * So something on screen is named as the thing that must not move, and
     * the page is scrolled by however far it drifted. The correction is held
     * for the length of the fold rather than applied once at the end, or the
     * slide happens and is then visibly undone.
     */
    function boardAnchorNow() {
        /* Something that will still be there afterwards. A card that is
         * hidden, or one sitting in a day that is all done, is the very
         * thing these two toggles take away - anchoring to it would be
         * measuring against a ruler that is being removed. The sticky
         * toolbar is about 56px deep, so anything above that is behind it. */
        const groups = $qsa('#activitiesList .date-group').filter((g) => {
            const cards = $qsa('.activity-card', g);

            return cards.length && !cards.every((c) => c.getAttribute('data-is-done') === '1');
        });
        for (const g of groups) {
            const card = $qsa('.activity-card', g).find((c) => !c.classList.contains('is-hidden'));
            const el = card || g;
            const r = el.getBoundingClientRect();
            if (r.height > 4 && r.top > 56) return el;
        }

        return null;
    }

    function holdTheBoardStill(change) {
        const el = boardAnchorNow();
        if (!el) { change(); return; }
        const was = el.getBoundingClientRect().top;
        change();
        const settle = () => {
            const r = el.getBoundingClientRect();
            if (r.height < 4) return;           // the ruler went away; leave it alone
            const drift = r.top - was;
            if (Math.abs(drift) > 0.5) window.scrollBy(0, drift);
        };
        settle();
        // Long enough to cover the day fold, which runs for 300ms and then
        // clears its inline styles at 320.
        const until = performance.now() + 420;
        const tick = () => {
            settle();
            if (performance.now() < until) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    }

    // ---- Show-hidden toggle (persisted per schedule) ----
    const HIDDEN_TOGGLE_KEY = 'showHiddenActivities:' + SCHEDULE_ID;

    function refreshHiddenActivityCount() {
        const n = $qsa('#activitiesList .activity-card.is-hidden').length;
        const btn = $id('toggleHiddenBtn');
        if (!btn) return;
        const showing = document.body.classList.contains('show-hidden-activities');
        $id('toggleHiddenLabel').textContent = (showing ? 'Stop showing hidden' : 'Show hidden') + ' (' + n + ')';
        if (window.animToggleHidden) window.animToggleHidden(btn, n === 0);
        else btn.classList.toggle('hidden', n === 0);
        if (n === 0 && showing) {
            document.body.classList.remove('show-hidden-activities');
            localStorage.setItem(HIDDEN_TOGGLE_KEY, '0');
        }
    }

    $id('toggleHiddenBtn')?.addEventListener('click', () => {
        holdTheBoardStill(() => {
            const next = !document.body.classList.contains('show-hidden-activities');
            document.body.classList.toggle('show-hidden-activities', next);
            localStorage.setItem(HIDDEN_TOGGLE_KEY, next ? '1' : '0');
            refreshHiddenActivityCount();
        });
    });

    if (localStorage.getItem(HIDDEN_TOGGLE_KEY) === '1') {
        document.body.classList.add('show-hidden-activities');
    }
    refreshHiddenActivityCount();

    /* ================================================================
     * 6. ADD / EDIT ACTIVITY SHEET
     * ================================================================ */

    /* ---- Lot chips --------------------------------------------------------
     * N/A is the task that is not about any lot, like getting the equipment
     * ready (the owner, 2026-11-06). It is what a new activity starts on, it
     * lights whenever no lot is picked so the two can never disagree, and it
     * is not a lot: getActivityLotIds() never counts it, and it saves as none. */
    function paintLotNa() {
        const na = $id('activityLotNa');
        if (!na) return;
        const on = getActivityLotIds().length === 0;
        na.classList.toggle('is-selected', on);
        na.setAttribute('aria-pressed', on ? 'true' : 'false');
    }
    $id('activityLotsContainer')?.addEventListener('click', (e) => {
        const na = e.target.closest('#activityLotNa');
        const chip = na ? null : e.target.closest('.lot-chip');
        if (!na && !chip) return;
        /* One lot at a time. Every question under this one — which counter
           the lens is in, whether a Day-0 anchor means anything, whether
           there is a transplant to mark — is a fact about the ground, and
           two lots on different crops cannot both be the answer. Tapping the
           chosen one again lets it go, which lands on N/A.
           Irrigation is the exception (the owner, 2026-12-23): one turn of the
           water runs over several lots and asks none of those questions, so
           there every lot turns on and off by itself, and N/A clears them all. */
        const wasOn = !!chip && chip.classList.contains('is-selected');
        if (chip && manyLots()) {
            chip.classList.toggle('is-selected', !wasOn);
            chip.setAttribute('aria-pressed', wasOn ? 'false' : 'true');
        } else {
            markLots(chip && !wasOn ? [parseInt(chip.getAttribute('data-lot-id'), 10)] : []);
        }
        LOTS_LET_GO = [];
        sayLotNarrowed(false);
        refreshActivityModalLotState();
    });

    /** Several lots on one activity: irrigation only. */
    function manyLots() { return activityMode === 'irrigation'; }
    function markLots(ids) {
        $qsa('#activityLotsContainer .lot-chip').forEach((c) => {
            const on = ids.includes(parseInt(c.getAttribute('data-lot-id'), 10));
            c.classList.toggle('is-selected', on);
            c.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }
    /* Leaving Irrigation with several lots picked keeps the first and names the
       rest; coming back brings them all back, as does switching an activity
       saved with several lots to Irrigation. */
    let LOTS_LET_GO = [];
    function fitLotsToMode() {
        const picked = getActivityLotIds();
        if (manyLots()) {
            const back = LOTS_LET_GO.length > 1 ? LOTS_LET_GO : (LOTS_WERE.length > 1 ? LOTS_WERE : []);
            LOTS_LET_GO = [];
            sayLotNarrowed(false);
            if (back.length && picked.every((id) => back.includes(id)) && picked.length < back.length) {
                markLots(back);
                refreshActivityModalLotState();
            }
        } else if (picked.length > 1) {
            LOTS_LET_GO = picked;
            markLots([picked[0]]);
            sayLotNarrowed(true, picked.map((id) => LOT_NAMES[id] || ('Lot #' + id)));
            refreshActivityModalLotState();
        }
        const word = $id('activityLotsWord'), hint = $id('activityLotsHint');
        if (word) word.textContent = manyLots() ? 'Lots' : 'Lot';
        if (hint) {
            if (!hint.dataset.said) hint.dataset.said = hint.textContent;
            hint.textContent = manyLots() ? '(pick every lot this water goes to)' : hint.dataset.said;
        }
    }

    /* An activity saved before this rule keeps all of its lots until somebody
       edits it — at which point the form can only hold one, so it says so
       rather than quietly dropping the rest on save. */
    let LOTS_WERE = [];
    function sayLotNarrowed(show, names) {
        const el = $id('activityLotNarrow');
        if (!el) return;
        el.classList.toggle('hidden', !show);
        if (show) {
            el.textContent = 'This activity has ' + names.length + ' lots ('
                + names.join(', ') + '). Only an irrigation can have several lots. '
                + 'Saving keeps ' + names[0] + '. Pick another lot to keep that one instead.';
        }
    }

    function setActivityLots(lotIds) {
        const ids = (lotIds || []).map(Number).filter((n) => !Number.isNaN(n));
        LOTS_WERE = ids.slice();
        LOTS_LET_GO = [];
        // An irrigation keeps them all. Anything else keeps the first, and the
        // rest are named in a line under the chips so nothing disappears
        // without being mentioned.
        const many = manyLots();
        markLots(many ? ids : ids.slice(0, 1));
        sayLotNarrowed(!many && ids.length > 1, ids.map((id) => LOT_NAMES[id] || ('Lot #' + id)));
        paintLotNa();
    }

    function getActivityLotIds() {
        return $qsa('#activityLotsContainer .lot-chip.is-selected')
            .map((c) => parseInt(c.getAttribute('data-lot-id'), 10))
            .filter((n) => !Number.isNaN(n));
    }

    /* ---- The date pill ----------------------------------------------------
     * One place paints it, and every write to the field goes through
     * setTargetDate so the words never fall behind the value — including the
     * writes the DAS pane makes when you type a day number instead. */
    /** Any date pill: the words follow the value it holds. */
    function paintPill(pill, text, value) {
        if (!pill || !text) return;
        const v = (value || '').trim();
        // "January 25, 2026" — the day name is on the board already, and
        // this is a field, not a sentence.
        const d = parseLocalDate(v);
        text.textContent = d ? (MONTH_LONG[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear()) : 'Pick a date';
        pill.classList.toggle('is-empty', !v);
    }
    function paintDateField() {
        paintPill($id('activityDateField'), $id('activityTargetDateText'), $id('activityTargetDate')?.value);
    }
    function setTargetDate(v) {
        const input = $id('activityTargetDate');
        if (input) input.value = v || '';
        paintDateField();
    }
    $id('activityTargetDate')?.addEventListener('change', paintDateField);
    $id('activityTargetDate')?.addEventListener('input', paintDateField);

    // ---- Worker chips ----
    /** The day this activity is for, as the chips need to know it. */
    function sheetWorkDate() {
        return ($id('activityTargetDate')?.value || '').trim().slice(0, 10);
    }
    /**
     * Grey out whoever is down as off that day, and put a red "forced" on
     * anyone picked anyway. Called whenever the sheet opens or the date moves,
     * because a worker free on Tuesday may be off on Wednesday.
     */
    function markWorkerAvailability() {
        const dateStr = sheetWorkDate();
        $qsa('#activityWorkersContainer .worker-chip[data-worker-id]').forEach((chip) => {
            const id = parseInt(chip.getAttribute('data-worker-id'), 10);
            const off = workerOffOn(id, dateStr);
            const picked = chip.classList.contains('is-selected');
            chip.classList.toggle('is-off', off && !picked);
            // Picked and off means someone said yes to the question below —
            // or the date moved onto a rest day after the fact. Either way the
            // name carries the flag rather than quietly disappearing.
            chip.classList.toggle('is-forced', off && picked);
            let tag = chip.querySelector('.chip-forced');
            if (off && picked && !tag) {
                tag = document.createElement('span');
                tag.className = 'chip-forced';
                tag.textContent = 'on day off';
                chip.appendChild(tag);
            } else if ((!off || !picked) && tag) {
                tag.remove();
            }
            chip.title = off
                ? (picked ? 'Day off, but working anyway' : 'Day off')
                : '';
        });
    }
    $id('activityTargetDate')?.addEventListener('change', markWorkerAvailability);
    $id('activityStartDas')?.addEventListener('change', () => setTimeout(markWorkerAvailability, 0));

    $id('activityWorkersContainer')?.addEventListener('click', async (e) => {
        const chip = e.target.closest('.worker-chip');
        if (!chip) return;

        // A worker down as off that day is not simply unavailable — the farm
        // may still need them. So the chip refuses the ordinary tap and asks
        // first, and a yes leaves the reason visible on the name.
        if (chip.hasAttribute('data-worker-id')
            && !chip.classList.contains('is-selected')
            && workerOffOn(parseInt(chip.getAttribute('data-worker-id'), 10), sheetWorkDate())) {
            const name = chip.textContent.trim();
            const when = prettyDateFull(sheetWorkDate()) || 'that day';
            const ok = await confirmAction({
                title: 'Add ' + name + ' anyway?',
                message: name + ' has a day off on ' + when + '.',
                confirmText: 'Add anyway',
            });
            if (!ok) return;
        }

        chip.classList.toggle('is-selected');
        chip.setAttribute('aria-pressed', chip.classList.contains('is-selected') ? 'true' : 'false');
        markWorkerAvailability();
        renderWorkerPay();
    });

    function setActivityWorkers(workerIds) {
        const ids = (workerIds || []).map(Number);
        $qsa('#activityWorkersContainer .worker-chip').forEach((c) => {
            const on = ids.includes(parseInt(c.getAttribute('data-worker-id'), 10));
            c.classList.toggle('is-selected', on);
            c.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        markWorkerAvailability();
        renderWorkerPay();
    }

    /* The tag on the form says who is on the task, in words. */
    function sayActivityWorkers() {
        const t = $id('activityWorkersNow');
        if (!t) return;
        const names = $qsa('#activityWorkersContainer .worker-chip.is-selected')
            .map((c) => (c.textContent || '').trim()).filter(Boolean);
        // On a plan without the Workers module the tag names the plan instead.
        const shut = !!$id('activityWorkersBtn')?.dataset.tierLock;
        t.textContent = !names.length ? (shut ? 'Workers: ' + (window.aneeTierName?.($id('activityWorkersBtn').dataset.tierLock) || 'a higher') + ' plan' : 'Nobody assigned')
            : (names.length <= 2 ? names.join(', ') : names.length + ' workers');
        t.classList.toggle('is-none', !names.length);
    }
    $id('activityWorkersBtn')?.addEventListener('click', () => openSheet('activityWorkersSheet'));

    function getActivityWorkerIds() {
        return $qsa('#activityWorkersContainer .worker-chip.is-selected')
            .map((c) => parseInt(c.getAttribute('data-worker-id'), 10))
            .filter((n) => !Number.isNaN(n));
    }

    /* ---- Worker checklist -------------------------------------------------
     * Picking a worker says they were there; this says for how much of the day
     * and at what price. Blank means the usual arrangement — a whole day at
     * the worker's own rate — so the common case needs no filling in. */
    let workerPayState = {};
    // No answer in the checklist means "as long as the task" — the same rule
    // the server applies, so the figure in the sheet matches the one saved.
    function inheritedPart() {
        const v = $id('activityTimeRequired')?.value;
        // "N/A" has no length to inherit, so nothing is assumed — the same
        // answer the server gives.
        return (v === 'whole' || v === 'half') ? v : null;
    }
    function defaultPay(id, dayPart) {
        const half = Number(WORKER_RATES[id] || 0);
        // On a checklist, being there is a day — half and whole are a task's
        // idea, not attendance's.
        if (activityMode === 'payroll') return half * 2;
        const part = dayPart || inheritedPart();
        if (!part) return 0;
        return part === 'half' ? half : half * 2;
    }
    function payFor(id) {
        const st = workerPayState[id] || {};
        const amount = st.amount;
        return (amount === null || amount === undefined || amount === '')
            ? defaultPay(id, st.dayPart)
            : Number(amount) || 0;
    }
    /**
     * The checklist.
     *
     * On a payroll activity this is the whole form: every worker on the
     * schedule with a box to tick for "worked today". Ticking one puts them on
     * the activity and their pay into the day's cost; leaving it clear costs
     * nothing. The half/whole choice and the agreed amount belong to a ticked
     * worker only — offering them next to an unticked name reads as though
     * that person is being paid to stay home.
     *
     * For every other kind of activity the panel lists whoever is already on
     * it, because there the crew is picked with the chips above.
     */
    /* The roster questions belong to a roster. An empty task has nobody to
       tick, and a payroll day keeps its list whatever anyone says — so the
       first question hides there and only the second is worth asking. */
    function paintChecklistPane() {
        const pane = $id('workerChecklistPane');
        if (!pane) return;
        const anyone = getActivityWorkerIds().length > 0;
        const payroll = activityMode === 'payroll';
        pane.classList.toggle('hidden', !anyone);
        $id('actWorkerChecklist')?.closest('label')?.classList.toggle('hidden', payroll);
    }

    /* Every road through the roster ends by re-pricing the sheet's cost line. */
    function renderWorkerPay() {
        renderWorkerPayPanel();
        paintSheetCost();
        paintBalePane();
    }
    function renderWorkerPayPanel() {
        const panel = $id('workerPayPanel'), rows = $id('workerPayRows');
        if (!panel || !rows) return;

        const payroll = activityMode === 'payroll';
        paintChecklistPane();

        // Only a payroll day is priced per worker. On a task, an irrigation or
        // a service the crew is already chosen with the chips, and each of
        // them earns their own rate for however long the task takes — so a
        // second panel asking the same question in different words is just a
        // way to disagree with yourself.
        if (!payroll) {
            panel.classList.add('hidden');
            rows.innerHTML = '';
            paintWorkerCount();
            sayActivityWorkers();
            return;
        }

        const on = new Set(getActivityWorkerIds().map(String));
        const listed = Object.keys(WORKER_NAMES);
        paintChecklistPane();

        panel.classList.toggle('hidden', listed.length === 0);
        if (!listed.length) { $id('workerPayTotal').textContent = money(0); paintWorkerCount(); return; }

        rows.innerHTML = listed.map((id) => {
            const st = workerPayState[id] || {};
            const part = st.dayPart || inheritedPart();   // null when N/A
            const ticked = on.has(String(id));
            const rate = money(defaultPay(id, part));
            return `<div class="wp-row${ticked ? ' is-on' : ''}" data-pay-row="${id}">
                ${payroll ? `<label class="wp-tick">
                    <input type="checkbox" data-pay-on ${ticked ? 'checked' : ''}>
                    <span></span>
                </label>` : ''}
                <span class="wp-name">${esc(WORKER_NAMES[id] || 'Worker')}${!ticked ? `<span class="wp-rate">${esc(rate)} if they worked</span>` : ''}</span>
                ${ticked ? `<input type="number" class="form-input wp-amount text-right" data-pay-amount min="0" step="any" inputmode="decimal"
                    value="${st.amount === null || st.amount === undefined ? '' : esc(st.amount)}" placeholder="${defaultPay(id, part).toFixed(2)}">` : ''}
            </div>`;
        }).join('');

        $id('workerPayTotal').textContent = money([...on].reduce((t, id) => t + payFor(id), 0));
        paintWorkerCount();
        sayActivityWorkers();
    }

    /* Ticking a name is the same act as picking that worker — the chips above
       stay the one record of who is on the job, so nothing can disagree. */
    $id('workerPayRows')?.addEventListener('change', (e) => {
        const box = e.target.closest('[data-pay-on]');
        if (!box) return;
        const id = box.closest('[data-pay-row]').getAttribute('data-pay-row');
        const chip = $qs(`#activityWorkersContainer .worker-chip[data-worker-id="${id}"]`);
        if (chip) {
            chip.classList.toggle('is-selected', box.checked);
            chip.setAttribute('aria-pressed', box.checked ? 'true' : 'false');
        }
        renderWorkerPay();
    });
    $id('workerPayRows')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-pay-part]');
        if (!btn) return;
        const id = btn.closest('[data-pay-row]').getAttribute('data-pay-row');
        workerPayState[id] = Object.assign({}, workerPayState[id], { dayPart: btn.getAttribute('data-pay-part') });
        renderWorkerPay();
    });
    $id('workerPayRows')?.addEventListener('input', (e) => {
        const input = e.target.closest('[data-pay-amount]');
        if (!input) return;
        const id = input.closest('[data-pay-row]').getAttribute('data-pay-row');
        workerPayState[id] = Object.assign({}, workerPayState[id], { amount: input.value === '' ? null : input.value });
        $id('workerPayTotal').textContent = money(getActivityWorkerIds().reduce((t, w) => t + payFor(w), 0));
    });
    /* ---- The sheet's two panes ---- */
    function setActPane(which) {
        const host = $qs('#activitySheet .sheet-body > .space-y-4');
        if (!host) return;
        const onWorkers = which === 'workers';
        host.classList.toggle('on-workers', onWorkers);
        // The sheet scrolls; switching pane while halfway down a long form
        // would drop you into the middle of the other one.
        const body = $qs('#activitySheet .sheet-body');
        if (body) body.scrollTop = 0;
    }
    // Re-price anyone still following the task's own length when that changes.
    $id('activityTimeRequired')?.addEventListener('change', () => renderWorkerPay());
    $id('activityServicePrice')?.addEventListener('input', () => paintSheetCost());

    /* ---- WHAT THIS TASK COSTS, SAID WHILE IT IS WRITTEN ----------------
     *
     * Half a day to a whole one changes the wage, and the wage changes the
     * day's cash to prepare - but the form said nothing, and the figure only
     * surfaced on the board after Save. This line answers as the form is
     * filled in: the task's own cost (each worker's rate for however long
     * the task takes, plus priced materials), and what its day will then
     * come to, counted the way the day's cost pill counts it. A payroll day
     * keeps its own total below; a reminder list carries money on its lines. */
    function sheetMaterials() {
        if (activityMode === 'service' || activityMode === 'reminders') return 0;
        return $qsa('#itemsContainer > span').reduce((t, s) =>
            t + (Number(s.getAttribute('data-price')) || 0) * (Number(s.getAttribute('data-qty')) || 0), 0);
    }
    function paintSheetCost() {
        const box = $id('activityCostSay');
        if (!box) return;
        const workers = getActivityWorkerIds();
        // A service task's own price is the task's cost as much as a priced line is (2026-10-22).
        const materials = sheetMaterials() + (activityMode === 'service' ? (Number($id('activityServicePrice')?.value) || 0) : 0);
        const goodsWord = activityMode === 'service' ? 'service' : 'materials';
        const show = activityMode !== 'payroll' && activityMode !== 'reminders'
            && (workers.length > 0 || materials > 0);
        box.classList.toggle('is-off', !show);
        box.setAttribute('aria-hidden', show ? 'false' : 'true');
        if (!show) { box.classList.remove('is-on'); delete box.dataset.fig; return; }

        const wages = workers.reduce((t, id) => t + payFor(id), 0);
        const part = inheritedPart();
        const who = workers.length === 1 ? '1 worker' : workers.length + ' workers';
        /* The bold figure is the TASK'S total (2026-10-22, the owner asked why the costing looked
           out of step). It read "₱3,524.50 wages ... + ₱3,074.50 materials", the total wearing the
           wages' name; each part now carries its own amount when there are two. */
        const pay = part ? 'wages (' + (part === 'whole' ? 'whole day' : 'half day') + ' × ' + who + ')' : 'no wages: no set time';
        const both = workers.length > 0 && part && materials > 0;
        const what = both
            ? 'for this task: ' + money(wages) + ' ' + pay + ' + ' + money(materials) + ' ' + goodsWord
            : (workers.length ? pay + (materials > 0 ? ' + ' + money(materials) + ' ' + goodsWord : '') : goodsWord);
        const figure = money(wages + materials);
        const moved = !!box.dataset.fig && box.dataset.fig !== figure && box.classList.contains('is-on');
        box.dataset.fig = figure;
        $id('activityCostTask').textContent = figure;
        $id('activityCostWhat').textContent = what;
        // A new figure (half a day to a whole one) pulses, so the change is
        // seen where the eye already is.
        if (moved) {
            const inner = box.querySelector('.act-cost-in');
            inner?.classList.remove('is-bumped');
            void inner?.offsetWidth;
            inner?.classList.add('is-bumped');
        }
        box.classList.add('is-on');

        // The day: what its pill says now, less this activity as it was
        // saved (when it is on that day), plus this activity as it stands.
        const date = ($id('activityTargetDate')?.value || '').trim();
        const dayLine = $id('activityCostDay');
        if (!date) { dayLine.textContent = ''; return; }
        const group = $qs(`#activitiesList .date-group[data-date="${date}"]`);
        let base = 0;
        // The day's ledgers are declared further down this script; a sheet
        // painted before they exist says nothing about the day rather than
        // throwing and taking the rest of the board's setup with it.
        try {
            base = group
                ? dayCashTotal(group)
                : _stockBuysFor(date).reduce((t, r) => t + (Number(r.amount) || 0), 0)
                    + _expenseRowsFor(date).reduce((t, r) => t + (Number(r.amount) || 0), 0);
        } catch (_) { dayLine.textContent = ''; return; }
        const editing = ($id('activityId')?.value || '').trim();
        const was = editing && group ? group.querySelector(`.activity-card[data-id="${editing}"]`) : null;
        if (was) base -= (Number(was.getAttribute('data-labour')) || 0) + (Number(was.getAttribute('data-materials')) || 0)
            + (Number(was.getAttribute('data-errands')) || 0);
        const d = parseLocalDate(date);
        const when = d ? MONTH_SHORT[d.getMonth()] + ' ' + d.getDate() : 'that day';
        dayLine.textContent = 'Cash to prepare on ' + when + ': ' + money(Math.max(0, base) + wages + materials);
    }
    $id('activityTargetDate')?.addEventListener('change', paintSheetCost);
    if ($id('itemsContainer') && window.MutationObserver) {
        new MutationObserver(paintSheetCost).observe($id('itemsContainer'), { childList: true });
    }

    function paintWorkerCount() {
        const badge = $id('activityWorkerCount');
        if (!badge) return;
        const n = getActivityWorkerIds().length;
        badge.textContent = n;
        badge.hidden = n === 0;
    }

    function setWorkerPay(pay) {
        workerPayState = {};
        Object.entries(pay || {}).forEach(([id, v]) => {
            // Keep "nothing chosen" as nothing. Reading it as a choice is what
            // froze a worker at half a day on a task that later became whole.
            const part = (v.dayPart === 'half' || v.dayPart === 'whole') ? v.dayPart : null;
            workerPayState[id] = { dayPart: part, amount: v.amount ?? null };
        });
        renderWorkerPay();
    }
    function getWorkerPay() {
        const out = {};
        getActivityWorkerIds().forEach((id) => {
            const st = workerPayState[id] || {};
            // Only send a choice that was actually made; silence means the
            // activity's own length decides.
            out[id] = { dayPart: st.dayPart || null, amount: (st.amount === '' ? null : st.amount) ?? null };
        });
        return out;
    }

    /* ---- PART OF THE PAY GOES TO THE BALE (2026-12-24) ------------------
     * The owner: "in creating tasks or irrigation or anything where a worker
     * is paid, create a feature in there if a part of the payment goes to the
     * payment of bale record". Beside each worker on the task who owes on the
     * Bale Record: how much of this task's pay goes to it. Saved as the task's
     * own payment (App\Support\Bale::syncActivity), counted once the task is
     * marked done. The owner's alone (BALE_ON), and only when the money shows.
     * BALE.cards stays null until the sheet has asked the server; a save
     * before that sends nothing, so what the task already takes is kept. */
    // var, not const/let: renderWorkerPay can run before this line in the script's order.
    var BALE_ON = !!SRV.BALE_ON;
    var BALE = { cards: null, takes: {}, ask: 0 };
    function resetBale() {
        BALE = { cards: null, takes: {}, ask: BALE.ask + 1 };
        paintBalePane();
    }
    async function loadBale(activityId) {
        if (!BALE_ON) return;
        const ask = ++BALE.ask;
        try {
            const res = await api(`${SRV.u_baleOwed}?scheduleId=${SCHEDULE_ID}` + (activityId ? `&activityId=${activityId}` : ''));
            if (ask !== BALE.ask) return;
            BALE.cards = (res.data && res.data.cards) || {};
            Object.entries(BALE.cards).forEach(([id, c]) => { if (Number(c.take) > 0) BALE.takes[id] = String(c.take); });
        } catch (_) {
            if (ask === BALE.ask) BALE.cards = null;   // nothing sent at save: the task keeps what it takes
        }
        paintBalePane();
    }
    function baleLeft(id) {
        const c = BALE.cards && BALE.cards[id];
        return c ? Math.max(0, (Number(c.owed) || 0) - (Number(c.planned) || 0)) : 0;
    }
    function paintBalePane() {
        const pane = $id('activityBalePane'), rows = $id('activityBaleRows');
        if (!pane || !rows) return;
        if (!BALE_ON || !BALE || MONEY_HIDDEN || !BALE.cards || activityMode === 'reminders') { pane.classList.add('hidden'); return; }
        const typing = rows.contains(document.activeElement) ? document.activeElement.closest('[data-bale-row]')?.getAttribute('data-bale-row') : null;
        const ids = getActivityWorkerIds().map(String).filter((id) => baleLeft(id) > 0.004 || Number(BALE.takes[id]) > 0);
        pane.classList.toggle('hidden', !ids.length);
        if (!ids.length) { rows.innerHTML = ''; return; }
        // While a figure is being typed the row is only re-said, never redrawn: a redrawn input loses the caret.
        if (typing && ids.includes(typing) && rows.querySelectorAll('[data-bale-row]').length === ids.length) {
            ids.forEach(sayBaleRow);
            return;
        }
        rows.innerHTML = ids.map((id) => {
            const c = BALE.cards[id] || {};
            const take = BALE.takes[id] ?? '';
            return `<div class="act-bale-row" data-bale-row="${id}">
                <div class="act-bale-top">
                    <span class="act-bale-who"><b>${esc(WORKER_NAMES[id] || 'Worker')}</b><i data-bale-owes></i></span>
                    <label class="act-bale-take"><span>${esc(((window.ANEE_REGION || {}).symbol) || '₱')}</span>
                        <input type="number" class="form-input" data-bale-take min="0" step="any" inputmode="decimal" placeholder="0" value="${esc(take)}" aria-label="Take from ${esc(WORKER_NAMES[id] || 'their')} pay"></label>
                </div>
                <div class="act-bale-foot"><button type="button" class="act-bale-fill" data-bale-fill></button><span class="act-bale-say" data-bale-say></span></div>
            </div>`;
        }).join('');
        ids.forEach(sayBaleRow);
    }
    function sayBaleRow(id) {
        const row = $qs(`#activityBaleRows [data-bale-row="${id}"]`);
        if (!row) return;
        const c = BALE.cards[id] || {};
        const pay = payFor(id);
        const left = baleLeft(id);
        const take = Number(BALE.takes[id]) || 0;
        const owes = row.querySelector('[data-bale-owes]');
        owes.textContent = 'Owes ' + money(c.owed) + (Number(c.planned) > 0 ? ', ' + money(c.planned) + ' planned on other tasks' : '') + (pay > 0 ? ' · Pay here ' + money(pay) : '');
        const most = pay > 0 ? Math.min(pay, left) : left;
        const fill = row.querySelector('[data-bale-fill]');
        fill.hidden = !(most > 0.004) || Math.abs(most - take) < 0.005;
        fill.textContent = 'Take ' + money(most);
        fill.dataset.amount = most.toFixed(2);
        const say = row.querySelector('[data-bale-say]');
        let words = '', warn = false;
        if (take > 0 && pay > 0 && take > pay + 0.004) { words = 'More than their pay here. Only ' + money(pay) + ' can be taken.'; warn = true; }
        else if (take > 0 && take > left + 0.004) { words = 'More than they still owe (' + money(left) + ').'; warn = true; }
        else if (take > 0 && pay > 0) words = 'Takes home ' + money(pay - take);
        say.textContent = words;
        say.classList.toggle('is-warn', warn);
    }
    function getBaleTakes() {
        const out = {};
        const on = new Set(getActivityWorkerIds().map(String));
        Object.entries(BALE.takes).forEach(([id, v]) => {
            const n = Number(v);
            if (on.has(String(id)) && n > 0) out[id] = Math.round(n * 100) / 100;
        });
        return out;
    }
    $id('activityBaleRows')?.addEventListener('input', (e) => {
        const input = e.target.closest('[data-bale-take]');
        if (!input) return;
        const id = input.closest('[data-bale-row]').getAttribute('data-bale-row');
        BALE.takes[id] = input.value;
        sayBaleRow(id);
    });
    $id('activityBaleRows')?.addEventListener('click', (e) => {
        const b = e.target.closest('[data-bale-fill]');
        if (!b) return;
        const row = b.closest('[data-bale-row]');
        const id = row.getAttribute('data-bale-row');
        BALE.takes[id] = b.dataset.amount;
        row.querySelector('[data-bale-take]').value = b.dataset.amount;
        sayBaleRow(id);
    });

    // ---- Day 0 toggle visibility ----
    // Show unless a selected lot is already anchored by ANOTHER source
    // (a different activity or a manual lot date).
    function shouldShowDayZeroToggle() {
        const currentId = parseInt($id('activityId').value, 10);
        const hasCurrentId = !isNaN(currentId) && currentId > 0;
        /* Nothing to anchor until there is ground to anchor it to.
         *
         * Day 0 is a fact about a lot — where its count starts — and the
         * panel's own words change with the crop (DOS on an orchard, DAS on
         * a field). Offering it above the question that decides both meant a
         * reader could tick it, then pick a lot, and watch the sentence they
         * had agreed to rewrite itself. So it waits for a lot: on N/A it
         * would save a mark nothing reads, since a count starts on a lot. */
        const selected = getActivityLotIds();
        if (selected.length === 0) return false;
        for (const lotId of selected) {
            const src = LOT_DAY_ZERO_SOURCE[lotId];
            if (!src) continue;
            if (hasCurrentId && src === currentId) continue;
            return false;
        }
        return true;
    }

    // ---- Transplant (DAT 0) toggle visibility ----
    // A distinct, later anchor. Hidden when it would make no sense to offer it:
    //   • a DAT 0 is already set for a selected lot by ANOTHER source — to move it,
    //     the user unchecks the existing transplant activity first; or
    //   • the lot is already deep in DAS (>= 40) at this activity's date, so the
    //     transplant window has clearly passed.
    const TRANSPLANT_DAS_CUTOFF = 40;
    function shouldShowTransplantToggle() {
        const currentId = parseInt($id('activityId').value, 10);
        const hasCurrentId = !isNaN(currentId) && currentId > 0;
        /* Whether there is a transplant to mark at all is a fact about the
         * crop on the ground: rice has one, corn does not, an orchard cannot.
         * So this waits for the lot question with everything else, rather
         * than offering DAT 0 over a lot nobody has chosen yet. */
        const selected = getActivityLotIds();
        if (selected.length === 0) return false;
        // Transplant (DAT 0) only applies to a sown-then-transplanted lot: DAS and DAP go straight into the field and never flip.
        if (selected.every((id) => lotDayType(id) === 'DAP' || lotDayType(id) === 'DAS')) return false;
        const start = parseLocalDate(($id('activityTargetDate').value || '').trim());
        for (const lotId of selected) {
            const tSrc = LOT_TRANSPLANT_SOURCE[lotId];
            if (tSrc && !(hasCurrentId && tSrc === currentId)) return false;
            const anchor = LOT_DAY_ZERO_DATES[lotId];
            if (anchor && start) {
                const a = parseLocalDate(anchor);
                if (a && Math.round((start - a) / 86400000) >= TRANSPLANT_DAS_CUTOFF) return false;
            }
        }
        return true;
    }

    /**
     * What Day 0 is CALLED for the lots this activity covers.
     *
     * On a field it starts a day count, and the count is named after the way
     * the field was established — DAS, DAP, DAT. An orchard has no such
     * count: the trees were there before this season and will be here after
     * it, so day zero is only the day this plan starts watching them. Calling
     * that "DAS 0" would put a number on a five-year-old mango that reads as
     * a seedling nine weeks out of the nursery.
     *
     * So on a tree lot it is Day of Start — DOS — and the panel says as much.
     */
    function dayZeroWords() {
        const selected = getActivityLotIds();
        const trees = selected.filter((id) => lotIsTree(id));
        // Nothing chosen yet: speak generally rather than guess.
        if (!selected.length) return null;
        if (trees.length === selected.length) {
            return {
                title: 'Mark as Day of Start (DOS 0)',
                say: 'These lots are trees, so there is no sowing date to count from. '
                    + 'This marks the day the plan starts (DOS 0). Growth tips still '
                    + 'follow the age of the trees.',
            };
        }
        if (trees.length) {
            return {
                title: 'Mark as Day 0',
                say: 'Field lots start their day count here (DAS 0 or DAP 0). '
                    + 'Tree lots have no day count, so for them this is the Day of Start (DOS 0). '
                    + 'If two dates clash, the earliest one wins.',
            };
        }
        return null;   // all fields: the panel's own written words already fit
    }

    function refreshDayZeroToggleVisibility() {
        const panel = $id('activityDayZeroPanel');
        if (!panel) return;
        // Day 0 applies to task activities, hidden once a selected lot is already
        // anchored by another activity/manual date (only one Day 0 per lot).
        if (activityMode === 'task' && shouldShowDayZeroToggle()) {
            panel.classList.remove('hidden');
        } else {
            $id('activityIsDayZero').checked = false;
            panel.classList.add('hidden');
        }

        // Say it in the words that fit the ground this activity covers.
        const words = dayZeroWords();
        const strong = panel.querySelector('strong');
        const soft = panel.querySelector('.day-zero-say');
        if (strong && soft) {
            if (!strong.dataset.said) {
                strong.dataset.said = strong.textContent;
                soft.dataset.said = soft.textContent;
            }
            strong.textContent = words ? words.title : strong.dataset.said;
            soft.textContent = words ? words.say : soft.dataset.said;
        }

        const tpPanel = $id('activityTransplantPanel');
        if (tpPanel) {
            // Trees are never transplanted into this plan — offering DAT 0 on
            // an orchard is offering a counter it does not keep.
            const anyField = getActivityLotIds().some((id) => !lotIsTree(id));
            const okHere = getActivityLotIds().length === 0 || anyField;
            if (activityMode === 'task' && okHere && shouldShowTransplantToggle()) {
                tpPanel.classList.remove('hidden');
            } else {
                $id('activityIsTransplant').checked = false;
                tpPanel.classList.add('hidden');
            }
        }
    }

    // ---- Date ↔ DAS chooser (inner tabs above the date fields) ----
    let WHEN_MODE = 'date';
    function setWhenTab(mode, opts = {}) {
        WHEN_MODE = mode;
        const tabs = { date: $id('whenTabDate'), das: $id('whenTabDas') };
        const panes = { date: $id('whenPaneDate'), das: $id('activityDasRow') };
        if (!tabs.date || !panes.date) return;
        Object.keys(tabs).forEach((k) => {
            tabs[k]?.classList.toggle('is-active', k === mode);
            tabs[k]?.setAttribute('aria-selected', k === mode ? 'true' : 'false');
            panes[k]?.classList.toggle('hidden', k !== mode);
        });
        if (!opts.instant) {
            const pane = panes[mode];
            pane.classList.remove('when-pane-in');
            void pane.offsetWidth;
            pane.classList.add('when-pane-in');
        }
    }
    $id('whenTabDate')?.addEventListener('click', () => { if (WHEN_MODE !== 'date') setWhenTab('date'); });
    $id('whenTabDas')?.addEventListener('click', () => {
        if (WHEN_MODE === 'das') return;
        setWhenTab('das');
        refreshActivityDasRow();
    });

    /* ---- What the lens is counting ------------------------------------
     * The counter belongs to the LOT, not to the season. A schedule set to
     * DAT can hold a mango orchard, and "DAT day" over a five-year-old tree
     * is a number about a seedling.
     *
     * The lens always measures from the lot's day zero and never from a
     * transplant date, so what belongs on the label is the BASE counter:
     * DAS or DAP on a field, and on a standing orchard DOS — the day the
     * plan started watching, which is the only thing there is to count from
     * when nothing was sown this season. (The Day-0 panel has said DOS on
     * tree lots since it learned to; this is the same word.) */
    function activityRefCounter() {
        const lotId = parseInt($id('activityDasRefLot')?.value, 10);
        if (!lotId) return dayType();
        return lotIsTree(lotId) ? 'DOS' : lotBaseCounter(lotId);
    }

    function paintActivityCounter() {
        const c = activityRefCounter();
        $qsa('.act-day-label').forEach((el) => { el.textContent = c; });
    }

    // ---- DAS day-number lens over the date inputs ----
    function _activityDasAnchor() {
        const lotId = parseInt($id('activityDasRefLot')?.value, 10);
        if (!lotId) return null;
        return LOT_DAY_ZERO_DATES[lotId] || null;
    }

    function _dasToDateStr(das, anchorStr) {
        const a = parseLocalDate(anchorStr);
        const n = parseInt(das, 10);
        if (!a || isNaN(n)) return '';
        return isoFromDate(new Date(a.getFullYear(), a.getMonth(), a.getDate() + n));
    }

    function _dateStrToDas(dateStr, anchorStr) {
        const a = parseLocalDate(anchorStr);
        const b = parseLocalDate(dateStr);
        if (!a || !b) return '';
        return Math.round((b - a) / 86400000);
    }

    function syncActivityDasFromDates() {
        const anchor = _activityDasAnchor();
        if (!anchor) return;
        $id('activityStartDas').value = _dateStrToDas($id('activityTargetDate').value, anchor);
        $id('activityEndDas').value = _dateStrToDas($id('activityTargetEndDate').value, anchor);
        updateActivityDasNote();
    }

    // The date fields live on the other tab now, so echo the resolved dates here.
    function updateActivityDasNote() {
        const anchor = _activityDasAnchor();
        if (!anchor) return;
        const dt = activityRefCounter();
        const sel = $id('activityDasRefLot');
        const lotName = sel.options[sel.selectedIndex]?.textContent || '';
        const s = $id('activityTargetDate').value;
        const e = $id('activityTargetEndDate').value;
        const dates = s
            ? ` Start: <strong>${esc(prettyDate(s))}</strong>${e ? ` · End: <strong>${esc(prettyDate(e))}</strong>` : ''}. The date is what gets saved.`
            : '';
        $id('activityDasAnchorNote').innerHTML =
            `<strong>${esc(dt)} 0</strong> for <strong>${esc(lotName)}</strong> = ${esc(prettyDate(anchor))}.${dates}`;
    }

    function refreshActivityDasRow() {
        const row = $id('activityDasRow');
        if (!row) return;
        const currentId = parseInt($id('activityId').value, 10);
        const hasCurrentId = !isNaN(currentId) && currentId > 0;

        const anchored = (lotId) => !!LOT_DAY_ZERO_DATES[lotId]
            && !(hasCurrentId && LOT_DAY_ZERO_SOURCE[lotId] === currentId);
        let candidates = getActivityLotIds().filter(anchored);
        // No anchored lot selected (common for irrigation/service on N/A):
        // fall back to any anchored lot on the schedule as the reference.
        if (candidates.length === 0) {
            candidates = Object.keys(LOT_DAY_ZERO_DATES).map(Number).filter(anchored);
        }

        const dasTab = $id('whenTabDas');
        if ($id('activityIsDayZero').checked) {
            // A Day-0 activity IS the anchor — day-number planning doesn't apply.
            $id('activityStartDas').value = '';
            $id('activityEndDas').value = '';
            if (dasTab) { dasTab.disabled = true; dasTab.title = 'Not available for a ' + dayType() + ' 0 activity'; }
            if (WHEN_MODE === 'das') setWhenTab('date');
            row.classList.add('hidden');
            return;
        }
        if (dasTab) { dasTab.disabled = false; dasTab.title = ''; }

        // The lens is always offered; without any anchor it locks with a hint.
        row.classList.toggle('hidden', WHEN_MODE !== 'das');
        const locked = candidates.length === 0;
        row.classList.toggle('das-locked', locked);
        ['activityDasRefLot', 'activityStartDas', 'activityEndDas'].forEach((i) => {
            const el = $id(i);
            if (el) el.disabled = locked;
        });
        if (locked) {
            const dt = dayType();
            $id('activityDasRefLot').innerHTML = '';
            $id('activityStartDas').value = '';
            $id('activityEndDas').value = '';
            $id('activityDasAnchorNote').innerHTML =
                `<strong>No ${esc(dt)} 0 yet.</strong> Mark a planting or sowing activity as ${esc(dt)} 0, `
                + `or give a lot its Day 0 date in Lots. Then you can plan by ${esc(dt)} number here.`;
            return;
        }

        const sel = $id('activityDasRefLot');
        const prev = parseInt(sel.value, 10);
        sel.innerHTML = '';
        candidates.forEach((lotId) => {
            const opt = document.createElement('option');
            opt.value = lotId;
            opt.textContent = LOT_NAMES[lotId] || ('Lot #' + lotId);
            sel.appendChild(opt);
        });
        if (candidates.includes(prev)) sel.value = prev;
        paintActivityCounter();
        syncActivityDasFromDates();
    }

    function refreshActivityModalLotState() {
        paintLotNa();
        refreshDayZeroToggleVisibility();   // may force-uncheck Day 0…
        refreshActivityDasRow();            // …which this then reads
    }

    $id('activityStartDas')?.addEventListener('input', function () {
        const anchor = _activityDasAnchor();
        if (!anchor || this.value === '') return;
        setTargetDate(_dasToDateStr(this.value, anchor));
        updateActivityDasNote();
    });
    $id('activityEndDas')?.addEventListener('input', function () {
        const anchor = _activityDasAnchor();
        if (!anchor) return;
        if (this.value === '') {
            $id('activityTargetEndDate').value = '';
            updateActivityDasNote();
            return;
        }
        $id('activityTargetEndDate').value = _dasToDateStr(this.value, anchor);
        updateActivityDasNote();
    });
    $id('activityTargetDate')?.addEventListener('change', syncActivityDasFromDates);
    $id('activityTargetEndDate')?.addEventListener('change', syncActivityDasFromDates);
    $id('activityDasRefLot')?.addEventListener('change', () => {
        paintActivityCounter();
        syncActivityDasFromDates();
    });
    $id('activityIsDayZero')?.addEventListener('change', refreshActivityDasRow);
    // Start date feeds the transplant cutoff (>= 40 DAS hides the DAT 0 toggle).
    $id('activityTargetDate')?.addEventListener('change', refreshDayZeroToggleVisibility);

    // ---- Calendar-only date fields (.cal-only): open the native picker on
    // click, block manual typing. Bound once at the document level. ----
    if (!window.__calOnlyBound) {
        window.__calOnlyBound = true;
        document.addEventListener('click', (ev) => {
            const inp = ev.target.closest && ev.target.closest('input.cal-only[type="date"]');
            if (inp && typeof inp.showPicker === 'function') { try { inp.showPicker(); } catch (_) {} }
        });
        document.addEventListener('keydown', (ev) => {
            const inp = ev.target.closest && ev.target.closest('input.cal-only[type="date"]');
            if (inp && !['Tab', 'Escape', 'Enter'].includes(ev.key)) ev.preventDefault();
        });
    }

    // ---- Task / Irrigation mode tabs ----
    // Each mode reveals only the fields that apply:
    //   task       → activity type, materials/items, reference images, Day 0
    //   irrigation → water task, materials only (no images, no Day 0)
    //   service    → service price + lot (no type/items/images/Day 0)
    function animateField(el) {
        if (!el || el.classList.contains('hidden')) return;
        el.classList.remove('mode-field-in');
        void el.offsetWidth;            // reflow so the animation re-runs
        el.classList.add('mode-field-in');
    }
    function setActivityMode(mode) {
        activityMode = ['irrigation', 'service', 'payroll', 'reminders'].includes(mode) ? mode : 'task';
        $qsa('#activityModeTabs .activity-mode-tab[data-mode]').forEach((tab) => {
            const on = tab.getAttribute('data-mode') === activityMode;
            tab.classList.toggle('is-active', on);
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        const task = activityMode === 'task';
        const irr = activityMode === 'irrigation';
        const svc = activityMode === 'service';
        const payroll = activityMode === 'payroll';
        const reminders = activityMode === 'reminders';
        // Payroll is its own kind of day's work: the pay is per worker, so the
        // checklist IS the form and the rest of the task fields step aside.
        setActPane(payroll ? 'workers' : 'details');
        // A reminder checklist is a list of errands: no crew, no materials, no
        // lots — the list IS the activity, so everything else steps aside.
        $id('activityRemindersPane')?.classList.toggle('hidden', !reminders);
        $id('activityWorkersPane')?.classList.toggle('hidden', reminders);
        if (reminders && !$qs('#reminderRows .rem-row')) addReminderRow();
        // Its crew is chosen by ticking names, so the chip row would be a
        // second way to say the same thing — and a payroll day is about who
        // turned up, not which patch of ground.
        $id('activityWorkersContainer')?.classList.toggle('hidden', payroll);
        $qs('#activityWorkersPane .form-label')?.classList.toggle('hidden', payroll);
        renderWorkerPay();
        $id('activityTypeWrap')?.classList.toggle('hidden', !task);
        // How much of a day it takes is not a question a list of errands has.
        $qs('#activitySheet .js-time-required')?.classList.toggle('hidden', reminders);
        if (reminders) { $id('activityTimeRequired').value = 'n/a'; paintPick('activityTimeRequired', 'activityTimeText'); }
        $id('activityWaterTaskWrap')?.classList.toggle('hidden', !irr);
        $id('activityServicePriceWrap')?.classList.toggle('hidden', !svc);
        $id('activityImagesSection')?.classList.toggle('hidden', !task);
        $id('activityItemsSection')?.classList.toggle('hidden', svc || reminders);
        const secLabel = $id('itemsSectionLabel');
        if (secLabel) secLabel.textContent = irr ? 'Materials' : 'Materials & items';
        const titleEl = $id('activityTitle');
        if (titleEl) titleEl.setAttribute('placeholder',
            reminders ? 'e.g. Errands for the day'
            : activityMode === 'payroll' ? 'e.g. Weeding crew, Lot B'
            : svc ? 'e.g. Land preparation (tractor)'
            : irr ? 'e.g. Irrigate Lot A, Day 20 to 35'
            : 'e.g. Basal fertilizer');
        if (!task) setActivityImages([]);   // reference images are task-only
        fitLotsToMode();
        refreshDayZeroToggleVisibility();
        // Animate whichever mode-specific field is now visible.
        animateField($id('activityTypeWrap'));
        animateField($id('activityWaterTaskWrap'));
        animateField($id('activityServicePriceWrap'));
    }
    $qsa('#activityModeTabs .activity-mode-tab[data-mode]').forEach((tab) => {
        tab.addEventListener('click', () => setActivityMode(tab.getAttribute('data-mode')));
    });

    /* ---- Counters in the name ---------------------------------------------
     * "Apartado 1 - Irrigation 1 Day 1" (the owner, 2026-12-21). Every number in
     * a name like that is a counter, and nobody remembers whether the last one
     * was 3 or 4. Typing @ lists what can be counted, a finished name such as
     * @irrigation opens the numbers by itself, and the numbers already used in
     * the same place of this season's titles are marked with the next one lit.
     * What is counted is learned from the season: its lots by name, the words
     * its titles already number, then a short list everybody uses. */
    (function titleCounters() {
        const input = $id('activityTitle');
        const menu = $id('ctrMenu');
        const list = $id('ctrMenuIn');
        const sheet = $id('counterSheet');
        if (!input || !menu || !list || !sheet) return;

        const BASE = ['Irrigation', 'Day', 'Week', 'Lot', 'Fertilizer', 'Foliar', 'Spraying', 'Weeding',
            'Land prep', 'Planting', 'Harvest', 'Batch', 'Round', 'Part'];
        const FIRST = { irrigation: ['Irrigation', 'Day'], service: ['Land prep', 'Day'], payroll: ['Day', 'Week'], reminders: ['Day', 'Week'] };
        const FIRST_TYPE = { fertilizer: 'Fertilizer', foliar_spray: 'Foliar', herbicide: 'Spraying', pesticide: 'Spraying',
            fungicide: 'Spraying', copper_fungicide: 'Spraying', land_prep: 'Land prep', planting: 'Planting', harvest: 'Harvest', weeding: 'Weeding' };
        // The farmer's own word finds it too. A word nobody listed is offered as it was typed.
        const ALSO = { irrigation: 'patubig tubig irigasyon', day: 'araw', week: 'linggo', lot: 'lote', fertilizer: 'abono pataba',
            spraying: 'spray bomba', weeding: 'damo', 'land prep': 'araro bungkal', planting: 'tanim', harvest: 'ani' };
        // Words that stand before a number without counting anything.
        const NOT = new Set(('and at to of by on in for the per plus with no approx about until from or after before is are m kg g mg ml l ha '
            + 'jan feb mar apr may jun jul aug sep sept oct nov dec january february march april june july august september october november december '
            + 'npk rc ir nk nsic dk cp complete urea').split(' '));
        const fine = () => window.matchMedia('(pointer: fine)').matches;
        const low = (t) => String(t || '').toLowerCase();
        const cap = (t) => t.charAt(0).toUpperCase() + t.slice(1);
        const flat = (t) => low(t).replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
        const reSafe = (t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');

        let TITLES = null;      // [{ t, lots }] of the season's other activities
        let KINDS = null;
        let SEEN = new Map();   // kind + place -> the numbers used there

        function forget() { TITLES = null; KINDS = null; SEEN = new Map(); }
        function titles() {
            if (TITLES) return TITLES;
            const mine = $id('activityId').value;
            TITLES = $qsa('#activitiesList .activity-card[data-id]')
                .filter((c) => !mine || c.getAttribute('data-id') !== mine)
                .map((c) => ({
                    t: ($qs('.activity-card-title', c)?.textContent || '').trim(),
                    lots: $qsa('.activity-card-lothead .lot-tag[data-lot-id]', c).map((l) => Number(l.getAttribute('data-lot-id'))),
                })).filter((x) => x.t);
            return TITLES;
        }

        function kinds() {
            if (KINDS) return KINDS;
            const out = new Map();   // key -> { name, key, opts, lot }
            const add = (name, more) => { const key = low(name); if (!out.has(key)) out.set(key, Object.assign({ name, key }, more || {})); };

            // The season's own lots: "Apartado 1" and "Apartado 2" are one counter with two answers.
            const lots = $qsa('#activityLotsContainer .lot-chip').map((c) => c.textContent.trim()).filter(Boolean);
            const groups = new Map();
            lots.forEach((name) => {
                const m = name.match(/^(.*\p{L})\s*#?\s*(\d{1,3})$/u);
                if (!m) return;
                const key = low(m[1]);
                if (!groups.has(key)) groups.set(key, { name: cap(m[1]), opts: [] });
                groups.get(key).opts.push({ no: Number(m[2]), text: name });
            });

            // Words the titles already number, the busiest first.
            const learned = new Map();
            const re = /(?:^|[^\p{L}\p{N}])(\p{L}[\p{L}'’]{1,24})\s+(\d{1,3})(?!\p{L}|\d|\s*[-–/.,%]\s*\d|\s*%|\s*(?:kg|g|ml|l|ha|bags?|sacks?|pcs|percent)\b)/giu;
            titles().forEach(({ t }) => {
                for (const m of t.matchAll(re)) {
                    const key = low(m[1]);
                    if (NOT.has(key)) continue;
                    const was = learned.get(key) || { name: cap(m[1]), n: 0, from: 999 };
                    was.n += 1;
                    was.from = Math.min(was.from, Number(m[2]));
                    learned.set(key, was);
                }
            });

            (FIRST[activityMode] || [FIRST_TYPE[taskTypes()[0]]].filter(Boolean)).forEach((n) => add(n));
            groups.forEach((g) => add(g.name, { lot: true, opts: g.opts.sort((a, b) => a.no - b.no) }));
            const inGroups = [...groups.values()].reduce((n, g) => n + g.opts.length, 0);
            if (lots.length && !groups.has('lot') && (groups.size > 1 || inGroups < lots.length)) {
                add('Lot', { lot: true, names: true, opts: lots.map((text) => ({ text })) });
            }
            [...learned.entries()].filter(([, w]) => w.n > 1 && w.from <= 2).sort((a, b) => b[1].n - a[1].n).slice(0, 10)
                .forEach(([key, w]) => add(BASE.find((b) => low(b) === key) || w.name));
            BASE.forEach((n) => add(n));
            KINDS = [...out.values()];
            return KINDS;
        }

        /* The numbers this counter already has in the same place: after the same
           words, or (when nothing stands before it) on the lot picked below. */
        function usedAt(kind, before) {
            const place = flat(before);
            const lotIds = place ? [] : getActivityLotIds();
            const key = kind.key + '|' + place + '|' + lotIds.join();
            if (SEEN.has(key)) return SEEN.get(key);
            const re = new RegExp('(^|[^\\p{L}\\p{N}])' + reSafe(kind.name) + '\\s*#?\\s*(\\d{1,3})(?!\\p{L}|\\d)', 'giu');
            const nos = new Set();
            titles().forEach(({ t, lots }) => {
                if (lotIds.length && !lots.some((id) => lotIds.includes(id))) return;
                for (const m of t.matchAll(re)) {
                    if (place && flat(t.slice(0, m.index + m[1].length)) !== place) continue;
                    nos.add(Number(m[2]));
                }
            });
            const used = [...nos].sort((a, b) => a - b);
            const said = { used, next: Math.min(999, (used[used.length - 1] || 0) + 1),
                where: place ? 'after “' + before.trim().replace(/[\s\-–:,(]+$/u, '') + '”'
                    : (lotIds.length ? 'on ' + lotIds.map((id) => LOT_NAMES[id] || 'this lot').join(', ') : 'in this season') };
            SEEN.set(key, said);
            return said;
        }
        // 1, 2, 3, 5 reads "1 to 3, 5".
        function runs(nos) {
            const out = [];
            for (let i = 0; i < nos.length; i += 1) {
                let j = i;
                while (nos[j + 1] === nos[j] + 1) j += 1;
                out.push(j - i > 1 ? nos[i] + ' to ' + nos[j] : nos.slice(i, j + 1).join(', '));
                i = j;
            }
            return out.join(', ');
        }

        /* ---- The list under the box, while an @ is being typed ---- */
        let AT = null;      // { start, end, q } of the @word being typed
        let ROWS = [];
        let ON = 0;
        const menuOpen = () => menu.classList.contains('is-open');
        function shutMenu() {
            AT = null;
            menu.classList.remove('is-open');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }
        function readAt() {
            const end = input.selectionStart ?? input.value.length;
            const m = input.value.slice(0, end).match(/@(\p{L}[\p{L}'’ ]{0,30})?$/u);
            return m ? { start: end - m[0].length, end, q: low(m[1] || '').replace(/\s+/g, ' ') } : null;
        }
        function rowsFor(q) {
            const all = kinds();
            const w = q.trim();
            if (!w) return all.slice(0, 12);
            const starts = all.filter((k) => k.key.startsWith(q));
            const also = all.filter((k) => !starts.includes(k) && (k.key.split(' ').some((p, i) => i && p.startsWith(w))
                || (ALSO[k.key] || '').split(' ').some((p) => p.startsWith(w))));
            const out = starts.concat(also);
            if (!q.includes(' ') && w.length > 1 && !all.some((k) => k.key === w)) out.push({ name: cap(w), key: w, own: true });
            return out.slice(0, 12);
        }
        function paintMenu() {
            const before = input.value.slice(0, AT.start);
            list.innerHTML = ROWS.map((k, i) => {
                let meta;
                if (k.lot) meta = k.names ? 'Your lots by name' : k.opts.length + (k.opts.length === 1 ? ' lot' : ' lots');
                else if (k.own) meta = 'Use this word';
                else { const u = usedAt(k, before); meta = u.used.length ? 'Next is ' + u.next : 'Starts at 1'; }
                return `<button type="button" class="ctr-row${i === ON ? ' is-on' : ''}" id="ctrRow${i}" role="option" tabindex="-1" aria-selected="${i === ON}" data-i="${i}"><b>${esc(k.name)}</b><i>${esc(meta)}</i></button>`;
            }).join('');
            input.setAttribute('aria-activedescendant', 'ctrRow' + ON);
        }
        function moveOn(by) {
            ON = (ON + by + ROWS.length) % ROWS.length;
            $qsa('.ctr-row', list).forEach((r, i) => { r.classList.toggle('is-on', i === ON); r.setAttribute('aria-selected', String(i === ON)); });
            $qs('.ctr-row.is-on', list)?.scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', 'ctrRow' + ON);
        }
        function pickRow(i) {
            const k = ROWS[i];
            if (!k || !AT) return;
            const at = AT;
            shutMenu();
            openCounter({ start: at.start, end: at.end, kind: k, typed: true });
        }

        input.addEventListener('input', (e) => {
            paintTags();
            const at = readAt();
            if (!at) { if (menuOpen()) shutMenu(); return; }
            if (!menuOpen()) forget();   // a fresh look at the season each time the list opens
            const w = at.q.trim();
            const exact = w && kinds().find((k) => k.key === w);
            // The whole word is there and nothing longer starts with it: straight to the numbers.
            if (exact && String(e.inputType || '').startsWith('insert') && !kinds().some((k) => k !== exact && k.key.startsWith(at.q))) {
                shutMenu();
                openCounter({ start: at.start, end: at.end, kind: exact, typed: true });
                return;
            }
            ROWS = rowsFor(at.q);
            if (!ROWS.length) { shutMenu(); return; }
            AT = at;
            ON = 0;
            paintMenu();
            menu.classList.add('is-open');
            input.setAttribute('aria-expanded', 'true');
            list.scrollTop = 0;
            setTimeout(roomForList, 280);
        });
        // On a phone the keyboard covers half the form: the title moves up so its list is all in sight.
        function roomForList() {
            const body = input.closest('.sheet-body');
            if (!menuOpen() || !body) return;
            const vv = window.visualViewport;
            const floor = Math.min(body.getBoundingClientRect().bottom, vv ? vv.offsetTop + vv.height : window.innerHeight);
            if (menu.getBoundingClientRect().bottom <= floor - 6) return;
            body.scrollTo({ top: body.scrollTop + input.getBoundingClientRect().top - body.getBoundingClientRect().top - 34, behavior: 'smooth' });
        }
        input.addEventListener('keydown', (e) => {
            if (!menuOpen() || !AT || e.isComposing) return;
            const go = { ArrowDown: () => moveOn(1), ArrowUp: () => moveOn(-1), Enter: () => pickRow(ON), Tab: () => pickRow(ON), Escape: shutMenu }[e.key];
            if (!go) return;
            e.preventDefault();
            e.stopPropagation();   // Escape puts the list away, not the whole form
            go();
        });
        input.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== input) shutMenu(); }, 180));
        list.addEventListener('mousedown', (e) => e.preventDefault());   // the box keeps its cursor
        list.addEventListener('click', (e) => {
            const row = e.target.closest('.ctr-row');
            if (row) pickRow(Number(row.getAttribute('data-i')));
        });

        /* ---- The counters already in the title, each a tag that changes it ---- */
        const tags = $id('ctrTags');
        function found() {
            const names = kinds().filter((k) => !k.names).map((k) => k.name).sort((a, b) => b.length - a.length).map(reSafe);
            const re = new RegExp('(^|[^\\p{L}\\p{N}@])((' + names.join('|') + ')\\s*#?\\s*(\\d{1,3}))(?!\\p{L}|\\d)', 'giu');
            return [...input.value.matchAll(re)].slice(0, 8).map((m) => {
                const start = m.index + m[1].length;
                return { start, end: start + m[2].length, text: m[2], no: Number(m[4]), kind: kinds().find((k) => k.key === low(m[3]).replace(/\s+/g, ' ')) };
            }).filter((f) => f.kind);
        }
        function paintTags() {
            const now = found();
            const sig = now.map((f) => f.text).join('|');
            if (tags.getAttribute('data-sig') === sig) return;
            const had = new Set($qsa('.ctr-tag', tags).map((t) => t.getAttribute('data-text')));
            tags.setAttribute('data-sig', sig);
            tags.innerHTML = now.map((f, i) => `<button type="button" class="ctr-tag${had.has(f.text) ? '' : ' is-new'}" data-i="${i}" data-text="${esc(f.text)}" title="Change this number">${esc(f.text)}<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg></button>`).join('');
        }
        tags.addEventListener('click', (e) => {
            const t = e.target.closest('.ctr-tag');
            const f = t && found()[Number(t.getAttribute('data-i'))];
            if (f) { forget(); openCounter({ start: f.start, end: f.end, kind: f.kind, now: f.no, change: true }); }
        });
        $id('ctrAddBtn')?.addEventListener('click', () => {
            forget();
            const end = input.value.length;
            openCounter({ start: end, end, kind: null });
        });

        /* ---- The box: what is counted, then the number ---- */
        let ASK = null;     // { start, end, kind, now, change, typed, done }
        const numStep = $id('ctrNumStep');
        const other = $id('ctrOtherNo');
        const own = $id('ctrOwnName');

        function openCounter(ask) {
            ASK = ask;
            const k = ask.kind;
            $id('ctrKindStep').classList.toggle('hidden', !!k);
            $id('ctrTitle').textContent = !k ? 'Add a counter'
                : (k.lot ? (ask.change ? 'Change the lot' : 'Which lot?') : (ask.change ? 'Change the number' : k.name + ' number'));
            own.value = '';
            other.value = '';
            if (!k) paintKinds();
            numStep.classList.toggle('is-open', !!k);
            if (k) paintNumbers();
            if (document.activeElement === input) input.blur();   // the phone's keyboard makes room for the numbers
            window.openSheet?.('counterSheet');
            if (k && fine()) setTimeout(() => document.activeElement !== other && ($qs('.ctr-no.is-now', sheet) || $qs('.ctr-no.is-next', sheet) || $qs('.ctr-no', sheet))?.focus({ preventScroll: true }), 60);
        }
        function paintKinds() {
            // A lot can be named twice ("Masin 1 + Masin 4"); nothing else is counted twice in one name.
            const have = new Set(found().filter((f) => !f.kind.lot).map((f) => f.kind.key));
            $id('ctrKinds').innerHTML = kinds().filter((k) => !have.has(k.key)).slice(0, 16).map((k) =>
                `<button type="button" class="ctr-kind" data-key="${esc(k.key)}" aria-pressed="false">${esc(k.name)}</button>`).join('');
        }
        function setKind(k) {
            ASK.kind = k;
            $qsa('.ctr-kind', sheet).forEach((b) => {
                const on = !!k && !k.own && b.getAttribute('data-key') === k.key;
                b.classList.toggle('is-on', on);
                b.setAttribute('aria-pressed', String(on));
            });
            if (k) paintNumbers();
            const opens = !!k && !numStep.classList.contains('is-open');
            numStep.classList.toggle('is-open', !!k);
            if (opens) setTimeout(() => { if (ASK) { const body = numStep.closest('.sheet-body'); body.scrollTo({ top: body.scrollHeight, behavior: 'smooth' }); } }, 300);
        }
        function paintNumbers() {
            const k = ASK.kind;
            const grid = $id('ctrGrid');
            const said = $id('ctrSaid');
            $id('ctrNumLabel').textContent = k.lot ? 'Which one?' : k.name + ' number';
            $id('ctrNumLabel').classList.toggle('hidden', $id('ctrKindStep').classList.contains('hidden'));   // the box's own heading says it
            $id('ctrOther').classList.toggle('hidden', !!k.lot);
            grid.classList.toggle('is-names', !!k.lot);
            if (k.lot) {
                grid.innerHTML = k.opts.map((o) => `<button type="button" class="ctr-no${ASK.now && o.no === ASK.now ? ' is-now' : ''}" data-text="${esc(o.text)}">${esc(o.text)}</button>`).join('');
                said.textContent = 'These are the lots in this season.';
                return;
            }
            const u = usedAt(k, input.value.slice(0, ASK.start));
            const last = Math.min(999, Math.ceil(Math.max(12, u.next + 2, ASK.now || 0) / 6) * 6);
            let html = '';
            for (let n = last > 36 ? last - 35 : 1; n <= last; n += 1) {
                const was = u.used.includes(n);
                const cls = (was ? ' is-used' : '') + (n === ASK.now ? ' is-now' : (!ASK.now && n === u.next ? ' is-next' : ''));
                html += `<button type="button" class="ctr-no${cls}" data-text="${esc(k.name)} ${n}"${was ? ' aria-label="' + n + ', already used"' : ''}>${n}</button>`;
            }
            grid.innerHTML = html;
            said.textContent = u.used.length
                ? 'Already used ' + u.where + ': ' + runs(u.used) + '. The next one is ' + u.next + '.'
                : 'Not used yet ' + u.where + '. Start with 1.';
        }
        $id('ctrKinds').addEventListener('click', (e) => {
            const b = e.target.closest('.ctr-kind');
            if (!b || !ASK) return;
            own.value = '';
            setKind(kinds().find((k) => k.key === b.getAttribute('data-key')) || null);
        });
        own.addEventListener('input', () => {
            if (!ASK) return;
            const w = own.value.replace(/[@\d#]+/g, '').replace(/\s+/g, ' ').trim();
            setKind(w.length > 1 ? (kinds().find((k) => k.key === low(w)) || { name: cap(w), key: low(w), own: true }) : null);
        });
        $id('ctrGrid').addEventListener('click', (e) => {
            const b = e.target.closest('.ctr-no');
            if (b) put(b.getAttribute('data-text'));
        });
        function useOther() {
            const n = parseInt(other.value, 10);
            if (!ASK?.kind) return;
            if (!(n >= 1 && n <= 999)) { toast('Type a number from 1 to 999.', 'error'); return; }
            put(ASK.kind.name + ' ' + n);
        }
        $id('ctrOtherBtn').addEventListener('click', useOther);
        // Heard from the page, not the box: somebody typing "@irrigation 12" straight through is still typing
        // while the box comes up. The space does nothing and the digits land in "Other number", none lost.
        document.addEventListener('keydown', (e) => {
            if (!ASK || ASK.done || e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.target === other) { if (e.key === 'Enter') { e.preventDefault(); useOther(); } return; }
            if (e.target.closest?.('input, textarea, select, [contenteditable="true"]')) return;
            const cell = e.target.closest?.('.ctr-no');
            if (e.key === ' ' && (cell || !sheet.contains(e.target))) e.preventDefault();
            else if (/^\d$/.test(e.key) && ASK.kind && !ASK.kind.lot) { e.preventDefault(); other.focus({ preventScroll: true }); other.value += e.key; }
            else if (cell && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) {
                e.preventDefault();
                (e.key === 'ArrowRight' ? cell.nextElementSibling : cell.previousElementSibling)?.focus();
            }
        });
        sheet.addEventListener('keyup', (e) => { if (e.key === ' ' && e.target.closest('.ctr-no')) e.preventDefault(); });
        // Closed without a number: the @ was only the way in, so it does not stay in the name.
        sheet.addEventListener('sheet:close', () => {
            if (ASK?.typed && !ASK.done && input.value.charAt(ASK.start) === '@') {
                input.value = input.value.slice(0, ASK.start) + input.value.slice(ASK.start + 1);
                paintTags();
            }
            ASK = null;
        });

        // What this season puts between a lot and the work on it: "Apartado 1: Irrigate" or "Apartado 1 - Irrigate".
        function between() {
            let colon = 0; let dash = 0;
            titles().forEach(({ t }) => { const m = t.match(/^\p{L}[\p{L} ]*\d{1,3}(\s*:\s|\s+[-–]\s)/u); if (m) { if (m[1].includes(':')) colon += 1; else dash += 1; } });
            return colon > dash ? ': ' : ' - ';
        }
        function put(text) {
            if (!ASK || ASK.done) return;
            ASK.done = true;
            const ask = ASK;
            let before = input.value.slice(0, ask.start);
            let after = input.value.slice(ask.end);
            if (!ask.typed && !ask.change) {
                const lastOne = found().pop();
                before = before.replace(/\s+$/, '');
                const onLot = lastOne && lastOne.kind.lot && lastOne.end === before.length;
                if (before) before += onLot ? (ask.kind.lot ? ' + ' : between()) : ' ';
            } else if (before && !/[\s([{/]$/.test(before)) before += ' ';
            if (ask.typed && !after) after = ' ';
            else if (after && !/^[\s.,:;)\]}/+\-–]/.test(after)) after = ' ' + after;
            input.value = (before + text + after).slice(0, 255);
            const at = Math.min(255, (before + text).length + (ask.typed ? 1 : 0));
            window.closeSheet?.('counterSheet');
            forget();
            paintTags();
            input.classList.remove('ctr-landed');
            void input.offsetWidth;
            input.classList.add('ctr-landed');
            // Back to typing for whoever was typing. A tap on a tag does not raise the phone's keyboard.
            if (ask.typed || fine()) { input.focus({ preventScroll: true }); try { input.setSelectionRange(at, at); } catch (_) { /* not every keyboard */ } }
        }

        $id('activitySheet')?.addEventListener('sheet:open', () => { forget(); shutMenu(); tags.removeAttribute('data-sig'); paintTags(); });
    })();

    /* ---- Reminder checklist builder ---------------------------------------
     * One row per errand. Money is opt-in per line: pick "costs" or "brings
     * in" and an amount appears; leave it alone and the line is just a thing
     * to remember. */
    function reminderRowHtml(r) {
        const kind = (r && r.kind) || 'none';
        const amount = r && r.amount ? r.amount : '';
        return `<div class="rem-row">
            <input type="text" class="form-input rem-text" maxlength="255" placeholder="e.g. Collect the seed permit" value="${esc((r && r.text) || '')}">
            <button type="button" class="btn-ghost rem-del" aria-label="Remove this reminder">✕</button>
            <div class="rem-money${kind === 'none' ? ' is-free' : ''}">
                <button type="button" class="crop-tag rem-kind-btn">
                    <span class="crop-tag-e rem-kind-e">${REM_KIND_FACE[kind] || REM_KIND_FACE.none}</span>
                    <span class="crop-tag-t rem-kind-t">${REM_KIND_SAYS[kind] || REM_KIND_SAYS.none}</span>
                    <svg class="crop-tag-c" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </button>
                <select class="form-select rem-kind hidden" aria-hidden="true" tabindex="-1">
                    <option value="none"${kind === 'none' ? ' selected' : ''}>No money involved</option>
                    <option value="expense"${kind === 'expense' ? ' selected' : ''}>Costs money</option>
                    <option value="income"${kind === 'income' ? ' selected' : ''}>Brings money in</option>
                </select>
                <input type="number" class="form-input rem-amount" step="0.01" min="0" placeholder="Amount" value="${esc(amount)}">
            </div>
        </div>`;
    }
    function addReminderRow(r) {
        const host = $id('reminderRows');
        if (!host) return;
        host.insertAdjacentHTML('beforeend', reminderRowHtml(r));
        paintReminderCount();
    }
    function setActivityReminders(rows) {
        const host = $id('reminderRows');
        if (!host) return;
        host.innerHTML = '';
        (rows || []).forEach((r) => {
            addReminderRow(r);
            // Editing the wording of a line you already ticked off should not
            // untick it, so the row carries that fact through the form.
            if (r && r.done) host.lastElementChild?.setAttribute('data-done', '1');
        });
        if (!host.children.length) addReminderRow();
        paintReminderCount();
    }
    function getActivityReminders() {
        return $qsa('#reminderRows .rem-row').map((row) => {
            const kind = row.querySelector('.rem-kind')?.value || 'none';
            return {
                text: (row.querySelector('.rem-text')?.value || '').trim(),
                kind,
                amount: kind === 'none' ? 0 : parseFloat(row.querySelector('.rem-amount')?.value || '0') || 0,
                // Editing the list never changes what has already been ticked
                // off on the board; that lives on the card.
                done: row.getAttribute('data-done') === '1',
            };
        }).filter((r) => r.text);
    }
    function paintReminderCount() {
        const n = $qsa('#reminderRows .rem-row').filter((r) => (r.querySelector('.rem-text')?.value || '').trim()).length;
        const badge = $id('activityReminderCount');
        if (!badge) return;
        badge.textContent = n;
        badge.hidden = n === 0;
    }
    $id('addReminderRow')?.addEventListener('click', () => {
        addReminderRow();
        $qsa('#reminderRows .rem-text').slice(-1)[0]?.focus();
    });
    $id('reminderRows')?.addEventListener('click', (e) => {
        const del = e.target.closest('.rem-del');
        if (!del) return;
        const row = del.closest('.rem-row');
        if ($qsa('#reminderRows .rem-row').length === 1) {
            row.querySelector('.rem-text').value = '';
        } else if (window.animateOut) {
            window.animateOut(row, () => { row.remove(); paintReminderCount(); });
            return;
        } else {
            row.remove();
        }
        paintReminderCount();
    });
    $id('reminderRows')?.addEventListener('change', (e) => {
        const kind = e.target.closest('.rem-kind');
        if (!kind) return;
        kind.closest('.rem-money')?.classList.toggle('is-free', kind.value === 'none');
    });

    /* ---- the two dropdowns that became tags ---- */
    const REM_KIND_FACE = { none: '\u{1F6AB}', expense: '\u{1F4B8}', income: '\u{1F4B0}' };
    const REM_KIND_SAYS = { none: 'No money involved', expense: 'Costs money', income: 'Brings money in' };

    function sayWaterTask() {
        const sel = $id('activityWaterTask');
        const t = $id('activityWaterTaskNow');
        if (sel && t) t.textContent = WATER_TASK_LABELS[sel.value] || sel.value || 'Irrigate';
    }
    $id('activityWaterTaskBtn')?.addEventListener('click', () => {
        const now = $id('activityWaterTask')?.value;
        $qsa('#waterTaskList [data-water-task]').forEach((r) => r.classList.toggle('is-on', r.dataset.waterTask === now));
        openSheet('waterTaskSheet');
    });
    $id('waterTaskList')?.addEventListener('click', (e) => {
        const row = e.target.closest('[data-water-task]');
        if (!row) return;
        const sel = $id('activityWaterTask');
        if (sel) sel.value = row.dataset.waterTask;
        sayWaterTask();
        closeSheet('waterTaskSheet');
    });

    let REM_KIND_ROW = null;
    $id('reminderRows')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.rem-kind-btn');
        if (!btn) return;
        REM_KIND_ROW = btn.closest('.rem-money');
        const now = REM_KIND_ROW.querySelector('.rem-kind')?.value || 'none';
        $qsa('#remKindList [data-rem-kind]').forEach((r) => r.classList.toggle('is-on', r.dataset.remKind === now));
        openSheet('remKindSheet');
    });
    $id('remKindList')?.addEventListener('click', (e) => {
        const row = e.target.closest('[data-rem-kind]');
        if (!row || !REM_KIND_ROW) return;
        const kind = row.dataset.remKind;
        const sel = REM_KIND_ROW.querySelector('.rem-kind');
        if (sel) {
            sel.value = kind;
            // The existing change listener owns the amount's visibility.
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const face = REM_KIND_ROW.querySelector('.rem-kind-e');
        const says = REM_KIND_ROW.querySelector('.rem-kind-t');
        if (face) face.textContent = REM_KIND_FACE[kind];
        if (says) says.textContent = REM_KIND_SAYS[kind];
        closeSheet('remKindSheet');
    });
    $id('reminderRows')?.addEventListener('input', (e) => {
        if (e.target.closest('.rem-text')) paintReminderCount();
    });

    // ---- Quill description editor (+ HTML source mode) ----
    let descQuill = null;
    let descMode = 'visual';
    let pendingDescription;

    function initDescriptionEditor() {
        if (typeof Quill === 'undefined' || descQuill) return;
        descQuill = new Quill('#activityDescription', {
            theme: 'snow',
            placeholder: 'Describe this activity…',
            // The app's one toolbar (resources/js/app.js), read at build time
            // because this script parses before the module bundle runs.
            modules: { toolbar: window.SM_RICH_TOOLBAR },
        });
        window.smQuillTouch?.(descQuill);
        if (pendingDescription !== undefined) {
            descQuill.clipboard.dangerouslyPasteHTML(pendingDescription || '');
            pendingDescription = undefined;
        }
    }

    function destroyDescriptionEditor() {
        if (!descQuill) return;
        // Quill has no destroy — strip the injected toolbar/container.
        $qs('#activityDescriptionWrap .ql-toolbar')?.remove();
        const host = $id('activityDescription');
        host.innerHTML = '';
        host.classList.remove('ql-container', 'ql-snow');
        host.removeAttribute('style');
        descQuill = null;
    }

    function getDescriptionContent() {
        if (descMode === 'html') return $id('activityDescriptionSource').value || '';
        if (descQuill) {
            const html = descQuill.root.innerHTML;
            return html === '<p><br></p>' ? '' : html;
        }
        return pendingDescription || '';
    }

    function setDescriptionContent(html) {
        if (descMode === 'html') {
            $id('activityDescriptionSource').value = html || '';
            return;
        }
        if (descQuill) {
            descQuill.clipboard.dangerouslyPasteHTML(html || '');
        } else {
            pendingDescription = html || '';
        }
    }

    function setDescriptionMode(mode) {
        if (mode === descMode) return;
        const wrap = $id('activityDescriptionWrap');
        if (mode === 'html') {
            const html = getDescriptionContent();
            descMode = 'html';
            $id('activityDescriptionSource').value = html;
            wrap.classList.add('is-html-mode');
            $id('toggleDescriptionModeLabel').textContent = 'Back to visual editor';
        } else {
            const html = $id('activityDescriptionSource').value || '';
            descMode = 'visual';
            wrap.classList.remove('is-html-mode');
            if (descQuill) descQuill.clipboard.dangerouslyPasteHTML(html);
            $id('toggleDescriptionModeLabel').textContent = 'Edit HTML source';
        }
    }

    $id('toggleDescriptionMode')?.addEventListener('click', (e) => {
        e.preventDefault();
        setDescriptionMode(descMode === 'visual' ? 'html' : 'visual');
    });

    const activitySheetEl = $id('activitySheet');
    activitySheetEl?.addEventListener('sheet:open', () => {
        setTimeout(initDescriptionEditor, 40);   // Quill needs a visible mount
        // Mounting the editor takes focus, which on a phone throws the keyboard
        // up the instant the sheet appears — covering half the form before you
        // have picked a lot or a type. Drop focus on touch devices; tapping the
        // field you actually want still brings the keyboard up.
        if (window.matchMedia('(pointer: coarse)').matches) {
            const drop = () => document.activeElement?.blur?.();
            setTimeout(drop, 90);
            setTimeout(drop, 300);   // after the sheet's open animation settles
        }
    });
    activitySheetEl?.addEventListener('sheet:close', () => {
        destroyDescriptionEditor();
        descMode = 'visual';
        $id('activityDescriptionWrap').classList.remove('is-html-mode');
        const _src = $id('activityDescriptionSource');
        if (_src) _src.value = '';
    });

    /* ---- Reference files: photos and clips ----
     *
     * One list underneath, split into two on screen. A clip is not a
     * different kind of attachment to an activity — it is the same "here is
     * what I mean", moving — so it travels in the same imagePaths list the
     * activity has always had, and what it IS comes off the file ending.
     *
     * Getting one here goes through the shared attach sheet, which is where
     * the three doors (the gallery, this device, the camera) and the naming
     * and the progress bars live. */
    let ACTIVITY_IMAGES = [];   // [{ path, url, kind }]

    const CLIP_ENDINGS = /\.(mp4|mov|m4v|webm|ogv|3gp)(\?|$)/i;
    // Voice clips are saved as .weba on purpose: the activity keeps only
    // paths, so the extension is what carries "this is audio" across a
    // reload — a .webm would come back wearing a video's clothes.
    const VOICE_ENDINGS = /\.(weba|m4a|mp3|ogg|oga|wav|aac|opus)(\?|$)/i;
    const isVoice = (m) => (m.kind || '') === 'audio' || VOICE_ENDINGS.test(m.path || '');
    const isClip = (m) => !isVoice(m) && ((m.kind || '') === 'video' || CLIP_ENDINGS.test(m.path || ''));

    function renderActivityImages() {
        const draw = (grid, rows, empty) => {
            if (!grid) return;
            grid.innerHTML = rows.map(({ m, i }) => `
                <div class="activity-image-thumb">
                    ${isClip(m)
                        ? `<video src="${esc(m.url)}" muted playsinline preload="metadata"></video>
                           <span class="activity-image-play" aria-hidden="true">
                             <svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>`
                        : `<img src="${esc(m.url)}" alt="Activity photo" loading="lazy">`}
                    <button type="button" class="activity-image-x" data-remove-image="${i}" aria-label="Remove">✕</button>
                </div>`).join('');
            grid.classList.toggle('hidden', rows.length === 0);
        };
        // The index carried on the button is the index in the ONE list, so
        // removing a clip from the second grid removes the right thing.
        const all = ACTIVITY_IMAGES.map((m, i) => ({ m, i }));
        draw($id('activityImagesGrid'), all.filter(({ m }) => !isClip(m) && !isVoice(m)));
        draw($id('activityVideosGrid'), all.filter(({ m }) => isClip(m)));
        // Voice rows are chips, not thumbnails — a recording has nothing to
        // look at, only a player to unfold.
        const vg = $id('activityVoiceGrid');
        if (vg) {
            const voices = all.filter(({ m }) => isVoice(m));
            vg.innerHTML = voices.map(({ m, i }) => `
                <span class="act-voice-row">
                    <button type="button" class="act-voice-chip" data-audio-url="${esc(m.url)}">
                        <img src="${SRV.x_images_voice_recorder_png}" alt="" style="width:.95rem;height:.95rem;object-fit:contain"> Voice note
                    </button>
                    <button type="button" class="activity-image-x" data-remove-image="${i}" aria-label="Remove" style="position:static">✕</button>
                </span>`).join('');
            vg.classList.toggle('hidden', voices.length === 0);
        }
    }

    function setActivityImages(list) {
        ACTIVITY_IMAGES = (list || []).filter((x) => x && x.path)
            .map((x) => ({ path: x.path, url: x.url, kind: x.kind || (VOICE_ENDINGS.test(x.path) ? 'audio' : (CLIP_ENDINGS.test(x.path) ? 'video' : 'image')) }));
        renderActivityImages();
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('#activityImagesGrid [data-remove-image], #activityVideosGrid [data-remove-image], #activityVoiceGrid [data-remove-image]');
        if (!btn) return;
        ACTIVITY_IMAGES.splice(Number(btn.dataset.removeImage), 1);
        renderActivityImages();
    });

    /* ---- a spoken attachment on the task: tap to record, tap to stop ----
       The button is the whole recorder, exactly as the notes editor does
       it; the clip uploads through the notes' audio door and joins the
       activity's own attachment list as a voice chip. */
    (() => {
        let vRec = null, vChunks = [], vStream = null, vTimer = null, vT0 = 0;
        const label = () => $id('activityVoiceLabel');
        document.addEventListener('click', async (e) => {
            const btn = e.target.closest('#activityVoiceBtn');
            if (!btn) return;
            if (vRec) {
                const r = vRec;
                vRec = null;
                clearInterval(vTimer);
                r.onstop = async () => {
                    vStream?.getTracks().forEach((t) => t.stop());
                    vStream = null;
                    const type = r.mimeType || 'audio/webm';
                    const blob = new Blob(vChunks, { type });
                    vChunks = [];
                    if (label()) label().textContent = 'Record a voice note';
                    btn.classList.remove('text-red-600');
                    // .weba, deliberately — see VOICE_ENDINGS above.
                    const file = new File([blob], 'voice-note.' + (type.includes('mp4') ? 'm4a' : 'weba'), { type });
                    const fd = new FormData();
                    fd.append('audio', file);
                    try {
                        const res = await api(`${SRV.u_noteAudioUpload}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body: fd });
                        ACTIVITY_IMAGES.push({ path: res.data.path, url: res.data.url, kind: 'audio' });
                        renderActivityImages();
                        toast('Voice note attached.');
                    } catch (err) { toast(err.message, 'error'); }
                };
                try { r.stop(); } catch (_) { }
                return;
            }
            if (!navigator.mediaDevices || !window.MediaRecorder) { toast('This browser cannot record audio.', 'error'); return; }
            try { vStream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
            catch (_) { toast('Microphone blocked. Allow it for this site.', 'error'); return; }
            vChunks = [];
            const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'].find((t) => MediaRecorder.isTypeSupported(t)) || '';
            try { vRec = new MediaRecorder(vStream, mime ? { mimeType: mime } : undefined); }
            catch (_) { vRec = new MediaRecorder(vStream); }
            vRec.ondataavailable = (ev) => { if (ev.data && ev.data.size) vChunks.push(ev.data); };
            vRec.start(250);
            vT0 = Date.now();
            btn.classList.add('text-red-600');
            const tick = () => {
                const s = Math.floor((Date.now() - vT0) / 1000);
                if (label()) label().textContent = 'Stop ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
            };
            tick();
            vTimer = setInterval(tick, 500);
        });
    })();

    function addReference(kind) {
        if (typeof window.smAttachMedia !== 'function') {
            toast('Attachments are not available here.', 'error');
            return;
        }
        const cap = kind === 'video' ? 12 : 12;
        window.smAttachMedia({
            scheduleId: SCHEDULE_ID,
            kind,
            uploadUrl: U.imageUpload(),
            onDone: (items) => {
                for (const it of items || []) {
                    if (ACTIVITY_IMAGES.length >= cap) {
                        toast('An activity can hold up to ' + cap + ' files.', 'error');
                        break;
                    }
                    // The same file twice is a slip, not an intention.
                    if (ACTIVITY_IMAGES.some((m) => m.path === it.path)) continue;
                    ACTIVITY_IMAGES.push({ path: it.path, url: it.url, kind: it.kind || kind });
                }
                renderActivityImages();
            },
        });
    }

    document.addEventListener('click', (e) => {
        if (e.target.closest('#activityImageUploadBtn')) addReference('image');
        else if (e.target.closest('#activityVideoUploadBtn')) addReference('video');
    });

    // ---- Materials & services item picker ----
    function refreshItemsEmptyState() {
        const hasItems = $qsa('#itemsContainer > span').length > 0;
        $id('itemsContainerEmpty').classList.toggle('hidden', hasItems);
    }

    // Reusable per-schedule item catalog: names, prices seen per name, unit.
    const ITEM_CATALOG = Object.assign({ names: [], prices: {}, units: {} }, SRV.x_names);
    if (Array.isArray(ITEM_CATALOG.prices)) ITEM_CATALOG.prices = {};
    if (Array.isArray(ITEM_CATALOG.units)) ITEM_CATALOG.units = {};

    function rememberItem(name, price, unit) {
        name = (name || '').trim();
        if (!name) return;
        if (!ITEM_CATALOG.names.some((n) => n.toLowerCase() === name.toLowerCase())) ITEM_CATALOG.names.push(name);
        if (price !== '' && price != null) {
            const p = String(trimQty(price));
            (ITEM_CATALOG.prices[name] = ITEM_CATALOG.prices[name] || []);
            if (!ITEM_CATALOG.prices[name].includes(p)) ITEM_CATALOG.prices[name].push(p);
        }
        if (unit) ITEM_CATALOG.units[name] = unit;
    }

    function refreshNameDatalist() {
        const dl = $id('itemNameList');
        if (!dl) return;
        dl.innerHTML = ITEM_CATALOG.names.slice().sort((a, b) => a.localeCompare(b))
            .map((n) => `<option value="${esc(n)}"></option>`).join('');
    }

    // When a known item name is picked, offer its past prices + suggest a unit.
    function refreshPriceDatalistFor(name) {
        const dl = $id('itemPriceList');
        if (!dl) return;
        const key = Object.keys(ITEM_CATALOG.prices).find((k) => k.toLowerCase() === (name || '').toLowerCase());
        const prices = (key ? ITEM_CATALOG.prices[key] : []) || [];
        dl.innerHTML = prices.map((p) => `<option value="${esc(p)}"></option>`).join('');
        const ukey = Object.keys(ITEM_CATALOG.units).find((k) => k.toLowerCase() === (name || '').toLowerCase());
        const unitEl = $id('itemUnitInput');
        if (ukey && unitEl && !unitEl.value) unitEl.value = ITEM_CATALOG.units[ukey];
    }

    $id('itemNameInput')?.addEventListener('input', (e) => refreshPriceDatalistFor(e.target.value));

    function appendItemTag(name, price, qty, unit, stockId, toShed, newBuy) {
        const unitSafe = unit || '';
        const priceNum = (price !== '' && price != null && !isNaN(parseFloat(price))) ? parseFloat(price) : null;
        /* A card, not a cramped chip: the name leads, the facts sit under
           it, and the line says in words which of the three things it is —
           a spend off the shelf, a fresh purchase, or a note to yourself.
           Still a <span>, so every selector that reads these lines stands. */
        const buying = !!newBuy && !!stockId;
        const whence = stockId
            ? (buying
                ? '🧾 New purchase. Added to inventory at this price, then used by this work'
                : '📦 Taken from inventory when this is ticked done')
            : (toShed ? '🆕 Added to inventory when you save. Used up when the work is done' : '');
        const html = `<span class="mline${stockId ? ' is-stock' : ''}${buying || (!stockId && toShed) ? ' is-buy' : ''}"
            data-name="${esc(name)}" data-price="${priceNum != null ? esc(String(priceNum)) : ''}" data-qty="${esc(trimQty(qty || 1))}" data-unit="${esc(unitSafe)}" data-stock="${stockId ? esc(String(stockId)) : ''}" data-toshed="${(!stockId && toShed) ? '1' : ''}" data-newbuy="${buying ? '1' : ''}">
            <span class="mline-t">
                <b>${esc(name)}</b>
                <small>×${esc(trimQty(qty || 1))}${unitSafe ? ' ' + esc(unitSafe) : ''}${priceNum != null ? ' · ' + ((window.ANEE_REGION || {}).symbol || '₱') + esc(fmtMoney(priceNum)) + ' each' : ''}</small>
                ${whence ? `<small class="mline-w">${whence}</small>` : ''}
            </span>
            <button type="button" class="remove-item-tag" aria-label="Remove">✕</button>
        </span>`;
        $id('itemsContainer').insertAdjacentHTML('beforeend', html);
        refreshItemsEmptyState();
        refreshShortWarn();
    }

    /* ---- The shelf, offered inside the activity sheet ----
     *
     * Choosing something here is what makes the line spend stock. It is
     * asked before the name, because it is the question that decides what
     * the rest of the form means — and choosing fills the name and unit in,
     * since somebody who picked Urea off the shelf has already said both. */
    function fillStockPicker(waiting) {
        const sel = $id('itemStockPick');
        const wrap = $id('itemStockWrap');
        if (!sel || !wrap) return;
        const items = window.IV_ITEMS || [];

        /* Still reading the shed.
         *
         * The question is SHOWN and says so, rather than staying hidden until
         * the answer lands. Hidden-because-empty and hidden-because-not-here-yet
         * look identical from the outside, and on a board busy enough to make
         * the fetch take eight seconds the second one is what people meet —
         * they open + Item, see no way to spend stock, and reasonably conclude
         * there is none. */
        if (waiting && !items.length) {
            wrap.classList.remove('hidden');
            sel.innerHTML = '<option value="">Loading inventory…</option>';
            sel.disabled = true;
            const hint = $id('itemStockHint');
            if (hint) hint.textContent = 'Checking what this season has in stock.';
            return;
        }

        sel.disabled = false;
        // A picker with nothing in it is a question with no answers.
        wrap.classList.toggle('hidden', items.length === 0);
        sel.innerHTML = '<option value="">No, just list it on this activity</option>'
            + items.map((i) => `<option value="${i.id}" data-unit="${esc(i.unitLabel || i.unit)}" data-name="${esc(i.name)}">${esc(i.icon + ' ' + i.name)}: ${esc(i.says)}</option>`).join('');
        sayStockPick();
        syncToShedVisibility();
    }

    function sayStockPick() {
        const sel = $id('itemStockPick');
        const hint = $id('itemStockHint');
        if (!sel || !hint) return;
        const opt = sel.selectedOptions[0];
        if (!sel.value) {
            hint.textContent = 'Just a note on this activity. Nothing comes off your inventory.';
            /* Choosing "No" again must UNDO the shed's takeover: the name box
               and the free-text unit come back, the kin select stands down,
               the tag speaks quietly again and the price asks again. This
               branch used to return before the reveal code below ever ran,
               leaving a plain line with no name box at all. */
            $id('itemNameWrap')?.classList.remove('hidden');
            const nb = $id('itemNameInput');
            if (nb) nb.value = '';
            const tE = $id('itemStockIcon');
            const tT = $id('itemStockNow');
            if (tE && tT) {
                tE.textContent = '🎒';
                tT.textContent = 'No, just list it on this activity';
                tT.classList.add('is-none');
            }
            const pl0 = $id('itemPriceLabel');
            if (pl0) pl0.textContent = 'Price (' + SRV.x_App_Support_Region_symbol + ')';
            $id('itemBuyHint')?.classList.add('hidden');
            $id('itemMoneyRow')?.classList.remove('is-stock');
            swapUnitControl(null);
            refreshShortWarn();
            return;
        }
        const item = (window.IV_ITEMS || []).find((i) => String(i.id) === sel.value);
        hint.textContent = item
            ? `${item.says} on hand. It comes off when you tick this activity done. Other units are converted.`
            : '';
        /* The shelf already named it. The name box hides rather than
           prefills — a visible second name box is an invitation to type a
           second name — and Add-to-list reads the name from the pick. */
        $id('itemNameWrap')?.classList.toggle('hidden', !!item);
        const nameBox = $id('itemNameInput');
        if (nameBox) nameBox.value = item ? (opt.getAttribute('data-name') || '') : nameBox.value;
        /* The tag wears the pick. */
        const tagE = $id('itemStockIcon');
        const tagT = $id('itemStockNow');
        if (tagE && tagT) {
            tagE.textContent = item ? item.icon : '🎒';
            tagT.textContent = item ? `${item.name}: ${item.says}` : 'No, just list it on this activity';
            tagT.classList.toggle('is-none', !item);
        }
        /* The price against a shed item is a DECLARATION: empty spends the
           stock already there; filled means a fresh purchase at that price.
           It starts empty on every pick — a purchase is typed on purpose. */
        const pi = $id('itemPriceInput');
        if (item && pi) pi.value = '';
        const pl = $id('itemPriceLabel');
        if (pl) pl.textContent = item ? 'Price (' + SRV.x_App_Support_Region_symbol + '), new purchase only' : 'Price (' + SRV.x_App_Support_Region_symbol + ')';
        $id('itemBuyHint')?.classList.toggle('hidden', !item);
        // A shed line stacks the money row: quantity first, price below
        // behind its rule — the layout is the sentence.
        $id('itemMoneyRow')?.classList.toggle('is-stock', !!item);
        swapUnitControl(item);
        refreshShortWarn();
    }

    /* The stock tag opens its sheet; a row sets the hidden select and lets
       the change handler do what it always did. */
    let LINE_KIN = null;
    $id('itemStockBtn')?.addEventListener('click', () => {
        const items = window.IV_ITEMS || [];
        const nowId = $id('itemStockPick')?.value || '';
        $id('itemStockList').innerHTML = `
            <button type="button" class="dt-row${nowId === '' ? ' is-on' : ''}" data-stock-row="">
                <span class="dt-row-e">🏷️</span>
                <span class="dt-row-body"><b>No, just list it on this activity</b>
                    <i>Just a note on this activity. Nothing comes off your inventory.</i></span>
            </button>`
            + items.map((i) => `
            <button type="button" class="dt-row${nowId === String(i.id) ? ' is-on' : ''}" data-stock-row="${i.id}">
                <span class="dt-row-e">${esc(i.icon)}</span>
                <span class="dt-row-body"><b>${esc(i.name)}</b>
                    <i>${esc(i.says)} on hand · counted in ${esc(i.unitLabel || i.unit)}</i></span>
            </button>`).join('');
        openSheet('itemStockSheet');
    });
    $id('itemStockList')?.addEventListener('click', (e) => {
        const row = e.target.closest('[data-stock-row]');
        if (!row) return;
        const sel = $id('itemStockPick');
        sel.value = row.getAttribute('data-stock-row') || '';
        closeSheet('itemStockSheet');
        sayStockPick();
        syncToShedVisibility();
    });

    /* One unit tag, two sheets behind it: a shed line offers the item's
       kin (units the tick can convert), a plain line offers the whole
       catalogue — with the long names beside the terse ones, so "g" reads
       as grams and not a guess. */
    $id('itemUnitBtn')?.addEventListener('click', () => {
        if (!LINE_KIN) { openSheet('itemUnitAllSheet'); return; }
        const now = $id('itemUnitSelect')?.value;
        $id('itemUnitList2').innerHTML = LINE_KIN.map((k) => `
            <button type="button" class="dt-row${k.says === now ? ' is-on' : ''}" data-unit-row="${esc(k.says)}">
                <span class="dt-row-e">⚖️</span>
                <span class="dt-row-body"><b>${esc(k.says)}</b>${k.long ? `<i>${esc(k.long)}</i>` : (k.says === now ? '<i>Chosen now</i>' : '')}</span>
            </button>`).join('');
        openSheet('itemUnitSheet');
    });
    $id('itemUnitList2')?.addEventListener('click', (e) => {
        const row = e.target.closest('[data-unit-row]');
        if (!row) return;
        const says = row.getAttribute('data-unit-row');
        const sel = $id('itemUnitSelect');
        if (sel) sel.value = says;
        const now = $id('itemUnitNow');
        if (now) { now.textContent = says; now.classList.remove('is-none'); }
        closeSheet('itemUnitSheet');
        refreshShortWarn();
    });
    $id('itemUnitAllList')?.addEventListener('click', (e) => {
        const row = e.target.closest('[data-unit-all]');
        if (!row) return;
        const says = row.getAttribute('data-unit-all') || '';
        const box = $id('itemUnitInput');
        if (box) box.value = says;
        const now = $id('itemUnitNow');
        if (now) {
            now.textContent = says || 'Pick a unit';
            now.classList.toggle('is-none', !says);
        }
        closeSheet('itemUnitAllSheet');
        refreshShortWarn();
    });

    /**
     * Free text for a plain line; a select of the item's kin for a shed one.
     * The select stores the unit's WORDS — "bags (50 kg)", "kg" — which the
     * server resolves back to a unit when the tick spends, so the label on
     * the card and the arithmetic in the book are one and the same.
     */
    function swapUnitControl(item) {
        const unitBox = $id('itemUnitInput');
        const unitSel = $id('itemUnitSelect');
        if (!unitBox || !unitSel) return;
        const kin = item && Array.isArray(item.kinSays) && item.kinSays.length ? item.kinSays : null;
        LINE_KIN = kin;
        const now = $id('itemUnitNow');
        if (kin) {
            unitSel.innerHTML = kin.map((k) => `<option value="${esc(k.says)}">${esc(k.says)}</option>`).join('');
            unitSel.value = kin[0].says;   // the item's own unit leads its kin
            if (now) { now.textContent = kin[0].says; now.classList.remove('is-none'); }
        } else {
            unitBox.value = '';
            if (now) { now.textContent = 'Pick a unit'; now.classList.add('is-none'); }
        }
    }

    /** Whatever unit control is on duty, its answer. */
    function lineUnitValue() {
        // The kin select is permanently hidden behind its tag; whether it is
        // on duty is whether a shed item is picked.
        if (LINE_KIN) return $id('itemUnitSelect')?.value || '';
        return ($id('itemUnitInput')?.value || '').trim();
    }

    /* ---- Enough on the shelf? ----
     *
     * A plain spend (shed item picked, no price typed) may not ask for more
     * than the shelf can still promise: what is on hand, minus what OTHER
     * unticked activities already claim (the server's promised figures,
     * this activity's own claim excluded — its lines are the cards in this
     * sheet), minus the no-price cards already added here. A NEW PURCHASE
     * (price typed) skips the guard: it brings its own stock. */
    function unitToItemFactor(item, words) {
        if (!words) return 1;
        const hit = (item.kinSays || []).find((k) => k.says === words);
        return hit && hit.toItem != null ? hit.toItem : 1;
    }
    function shelfAvailable(item) {
        const editing = String($id('activityId')?.value || '');
        let claimed = 0;
        const by = (item.promised && item.promised.by) || {};
        Object.keys(by).forEach((aid) => {
            if (aid !== editing) claimed += Number(by[aid]) || 0;
        });
        $qsa(`#itemsContainer > span[data-stock="${item.id}"]`).forEach((c) => {
            if (c.getAttribute('data-newbuy') === '1') return;
            claimed += (parseFloat(c.getAttribute('data-qty')) || 0) * unitToItemFactor(item, c.getAttribute('data-unit') || '');
        });
        return (Number(item.onHand) || 0) - claimed;
    }
    function refreshShortWarn() {
        const warn = $id('itemShortWarn');
        const btn = $id('addItemBtn');
        if (!warn || !btn) return;
        const stockId = $id('itemStockPick')?.value || '';
        const item = stockId ? (window.IV_ITEMS || []).find((i) => String(i.id) === stockId) : null;
        const priced = ($id('itemPriceInput')?.value || '').trim() !== '';
        let short = false;
        if (item && !priced) {
            const need = (parseFloat($id('itemQtyInput')?.value) || 0) * unitToItemFactor(item, lineUnitValue());
            const avail = shelfAvailable(item);
            if (need > avail + 0.0005) {
                short = true;
                const left = Math.max(0, Math.round(avail * 1000) / 1000);
                warn.textContent = `Not enough in inventory. Only ${left} ${item.unitLabel || item.unit} ${left === 1 ? 'is' : 'are'} free after other planned work. Add a price to make this a new purchase.`;
            }
        }
        warn.classList.toggle('hidden', !short);
        btn.disabled = short;
        btn.classList.toggle('opacity-50', short);
    }
    $id('itemQtyInput')?.addEventListener('input', refreshShortWarn);
    $id('itemPriceInput')?.addEventListener('input', refreshShortWarn);

    /* The two halves of the shed are alternatives, never both: a line taking
       Urea off the shelf cannot also be putting Urea on it. */
    function syncToShedVisibility() {
        const taking = !!($id('itemStockPick')?.value);
        const wrap = $id('itemToShedWrap');
        if (!wrap) return;
        wrap.classList.toggle('hidden', taking);
        if (taking && $id('itemToShed')) $id('itemToShed').checked = false;
    }
    $id('itemStockPick')?.addEventListener('change', () => { sayStockPick(); syncToShedVisibility(); });

    function fmtMoney(n) {
        return Number(n || 0).toLocaleString(((window.ANEE_REGION || {}).locale || 'en-PH'), { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    $id('itemsContainer')?.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-item-tag');
        if (!btn) return;
        const card = btn.closest('.mline, span');
        const after = () => { refreshItemsEmptyState(); refreshShortWarn(); };
        if (window.animateOut) window.animateOut(card, () => { card.remove(); after(); });
        else { card.remove(); after(); }
    });

    // Expand / collapse the add-item panel.
    /* ---- Quick-add lots and workers without leaving the sheet ---- */
    function toggleQuickForm(btnId, formId, focusId) {
        $id(btnId)?.addEventListener('click', () => {
            const form = $id(formId);
            const open = !form.classList.contains('hidden');
            form.classList.toggle('hidden', open);
            if (!open) { animateField(form); window.smFocus($id(focusId), { delay: 60 }); }
        });
    }
    toggleQuickForm('quickAddLotBtn', 'quickAddLotForm', 'qalName');
    toggleQuickForm('quickAddWorkerBtn', 'quickAddWorkerForm', 'qawName');
    document.addEventListener('click', (e) => {
        const x = e.target.closest('.js-quick-form-close');
        if (!x) return;
        const formId = x.getAttribute('data-form');
        if (formId === 'itemPickerPanel') {
            // This panel folds (animated) rather than display-hiding.
            $id('itemPanelFold')?.classList.add('is-shut');
            $id('itemsToggleBtn')?.setAttribute('aria-expanded', 'false');
            if ($id('itemsToggleLabel')) $id('itemsToggleLabel').textContent = '+ Add item';
            return;
        }
        $id(formId)?.classList.add('hidden');
    });

    /* ---- The crop decides what else this lot can be asked --------------
     * The same rule the Lots module follows: the ways a crop can honestly be
     * counted come with it, so a cassava lot is never offered a sowing it
     * never had, and a mango is read by its age rather than a day number. */
    function qalCropChanged() {
        const sel = $id('qalCrop');
        const opt = sel?.selectedOptions[0];
        if (!sel || !opt) return;
        const isTree = opt.getAttribute('data-tree') === '1';
        const allow = (opt.getAttribute('data-counters') || '').split(',').filter(Boolean);
        const want = opt.getAttribute('data-counter') || '';

        // Only the counters this crop keeps, and the usual one chosen.
        const dt = $id('qalDayType');
        if (dt) {
            const keep = new Set(allow.length ? allow : ['DAT', 'DAS', 'DAP']);
            if (want) keep.add(want);
            let shown = 0;
            [...dt.options].forEach((o) => {
                const on = keep.has(o.value);
                o.hidden = !on; o.disabled = !on;
                if (on) shown++;
            });
            dt.value = keep.has(want) ? want : (allow[0] || 'DAT');
            dt.disabled = shown <= 1;
        }

        // A day count belongs to a crop that has one; an age belongs to a
        // tree. Never both, and never neither.
        $id('qalMaturityWrap')?.classList.toggle('hidden', isTree || !sel.value);
        $id('qalTreeWrap')?.classList.toggle('hidden', !isTree);
        const mat = $id('qalMaturity');
        if (mat && !isTree) {
            const days = opt.getAttribute('data-maturity');
            mat.placeholder = days ? 'Usually ' + days + ' for this crop' : '';
            if (!mat.value && days) mat.value = days;
        }

        const hint = $id('qalDayTypeHint');
        if (hint) {
            hint.textContent = isTree
                ? 'Trees have no day count. The plan uses the age above.'
                : (allow.length === 1 ? 'This crop is only counted one way.' : '');
        }
    }
    $id('qalCrop')?.addEventListener('change', qalCropChanged);

    /* The variety, from the records (partials/variety-pick, 2026-10-16): the
       crop's varieties on record, searched, and the chosen name written into
       the box. The box stays as it was, for a name typed as sold. */
    $id('qalVarFind')?.addEventListener('click', async () => {
        const box = $id('qalVariety');
        if (!box || !window.aneeVarietyPick) return;
        const sel = $id('qalCrop'), crop = (sel && sel.value) || '';
        const label = crop && sel.selectedOptions[0] ? sel.selectedOptions[0].textContent.trim().replace(/^\S+\s+/, '').split(' (')[0].split(' — ')[0] : '';
        const res = await window.aneeVarietyPick.open({ crop, cropLabel: label, value: null, ownNote: 'Not on record. The name is kept as you typed it.' });
        if (!res || !res.name) return;
        box.value = res.name;
        box.classList.remove('qal-var-flash'); void box.offsetWidth; box.classList.add('qal-var-flash');
    });

    /** The date a tree of that age would have been planted. */
    function qalPlantedFromAge() {
        const months = (parseInt($id('qalTreeYears')?.value, 10) || 0) * 12
            + (parseInt($id('qalTreeMonths')?.value, 10) || 0);
        if (months <= 0) return null;
        const d = new Date();
        d.setMonth(d.getMonth() - months);
        return isoFromDate(d);
    }

    /* ---- THE GROUND AND THE CREW, LEARNED IN PLACE ----------------------
     *
     * The lots and workers this board reads were written into the page when
     * it loaded — the sheet's chips, the filter's chips, and the maps every
     * day count and wage is worked out from. The Lots and Workers modules
     * live in this same page (the shell swaps them in), so a lot made there
     * used to be missing from the very next activity until a reload. Each
     * change is announced (sm:lot-saved / sm:lot-deleted, sm:worker-saved /
     * sm:worker-deleted / sm:worker-rules) and learned here; the sheet's own
     * "+ Lot" and "+ Worker" come through the same door. */
    function upsertChip(host, attr, id, text, make, before) {
        if (!host) return null;
        let chip = host.querySelector(`[${attr}="${id}"]`);
        if (!chip) {
            chip = make();
            host.insertBefore(chip, before && before.parentNode === host ? before : null);
        }
        if (chip.textContent.trim() !== text) chip.textContent = text;
        return chip;
    }

    function learnLot(lot) {
        if (!lot || !lot.id) return null;
        const id = Number(lot.id);
        LOT_NAMES[id] = lot.lotName;
        LOT_VARIETIES[id] = lot.variety || null;
        LOT_DAY_TYPE[id] = lot.dayType || 'DAT';
        LOT_CROP[id] = lot.crop || null;
        LOT_TREE_AGE[id] = lot.treeAgeMonths ?? null;
        LOT_DELAY[id] = Math.max(0, Number(lot.delayDays) || 0);
        LOT_STAGE_SHIFT[id] = Number(lot.growthShiftDays) || 0;
        LOT_MANUAL_DAY_ZERO[id] = lot.dayZeroDate ? String(lot.dayZeroDate).slice(0, 10) : null;
        LOT_MANUAL_TRANSPLANT[id] = lot.transplantDate ? String(lot.transplantDate).slice(0, 10) : null;
        // The stage table comes with the lot, so a crop this board has never
        // grown still gets its growth pill.
        const board = Array.isArray(lot.boardStages) ? lot.boardStages : null;
        if (board && board[0]) {
            LOT_STAGE_KEY[id] = board[0];
            if (!CROP_STAGES[board[0]]) CROP_STAGES[board[0]] = board[1];
        } else {
            delete LOT_STAGE_KEY[id];
        }

        const pick = upsertChip($id('activityLotsContainer'), 'data-lot-id', id, lot.lotName, () => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'chip lot-chip';
            b.setAttribute('data-lot-id', id);
            b.setAttribute('aria-pressed', 'false');
            return b;
        }, $id('quickAddLotBtn'));
        if (pick) pick.title = lot.variety || '';
        const filterHost = $id('lotFilterChips');
        const filt = upsertChip(filterHost, 'data-value', id,
            lot.lotName + (lot.variety ? ' · ' + lot.variety : ''), () => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'chip min-h-9! py-1! text-xs';
                b.setAttribute('data-value', id);
                return b;
            }, filterHost?.querySelector('[data-value="__na__"]'));
        if (filt) filt.title = 'Hide ' + lot.lotName + '. Activities that also cover a lot you still show will stay.';

        // Its day zero and counter may be new facts for the cards already on
        // the board, and its stage for the day headers.
        recomputeLotDayZero();
        refreshActivityModalLotState();
        window.__repaintCash?.();
        return pick;
    }

    function forgetLot(lotId) {
        const id = Number(lotId);
        if (!id) return;
        [LOT_NAMES, LOT_VARIETIES, LOT_DAY_TYPE, LOT_CROP, LOT_TREE_AGE, LOT_DELAY, LOT_STAGE_SHIFT,
         LOT_MANUAL_DAY_ZERO, LOT_MANUAL_TRANSPLANT, LOT_STAGE_KEY].forEach((m) => { delete m[id]; });
        $qs(`#activityLotsContainer .lot-chip[data-lot-id="${id}"]`)?.remove();
        $qs(`#lotFilterChips [data-value="${id}"]`)?.remove();
        recomputeLotDayZero();
        refreshActivityModalLotState();
        window.__repaintCash?.();
    }

    function learnWorker(w) {
        if (!w || !w.id) return null;
        const id = Number(w.id);
        WORKER_NAMES[id] = w.workerName;
        WORKER_RATES[id] = Number(w.costPerHalfDay) || 0;
        const chip = upsertChip($id('activityWorkersContainer'), 'data-worker-id', id, w.workerName, () => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'chip worker-chip';
            b.setAttribute('data-worker-id', id);
            b.setAttribute('aria-pressed', 'false');
            return b;
        }, $id('quickAddWorkerBtn'));
        // A chip that has just been made has not been through the rules yet,
        // and a new rate re-prices anyone already on the open sheet.
        markWorkerAvailability();
        renderWorkerPay();
        return chip;
    }

    function forgetWorker(workerId) {
        const id = Number(workerId);
        if (!id) return;
        delete WORKER_NAMES[id];
        delete WORKER_RATES[id];
        delete WORKER_OFF[id];
        $qs(`#activityWorkersContainer .worker-chip[data-worker-id="${id}"]`)?.remove();
        renderWorkerPay();
    }

    // The modules' own announcements; the board's own (_from: 'board') are
    // for the modules, and were learned before they were sent.
    document.addEventListener('sm:lot-saved', (e) => { if (e.detail && e.detail._from !== 'board') learnLot(e.detail); });
    document.addEventListener('sm:lot-deleted', (e) => forgetLot(e.detail?.id));
    document.addEventListener('sm:worker-saved', (e) => { if (e.detail && e.detail._from !== 'board') learnWorker(e.detail); });
    document.addEventListener('sm:worker-deleted', (e) => forgetWorker(e.detail?.id));
    document.addEventListener('sm:worker-rules', (e) => {
        const d = e.detail || {};
        if (!d.id) return;
        WORKER_OFF[d.id] = { days: (d.offDays || []).map(Number), dates: (d.offDates || []).filter(Boolean) };
        markWorkerAvailability();
    });

    $id('qalSave')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const lotName = ($id('qalName').value || '').trim();
        if (!lotName) { toast('Give the lot a name.', 'error'); return; }
        const isTree = $id('qalCrop')?.selectedOptions[0]?.getAttribute('data-tree') === '1';
        btn.disabled = true;
        try {
            /* Everything the Lots module sends, to the endpoint it sends it
               to — so a lot made here is not a poorer row than one made
               there, and the day-number lens right above this form can count
               from it the moment it exists. */
            const res = await api(U.lotStore(), { method: 'POST', body: {
                lotName,
                lotSize: parseFloat($id('qalSize').value) || 1,
                lotSizeUnit: ($id('qalUnit').value || 'ha').trim() || 'ha',
                variety: ($id('qalVariety').value || '').trim() || null,
                crop: ($id('qalCrop')?.value || '') || null,
                dayType: $id('qalDayType')?.value || 'DAT',
                // The endpoint's own names: daysToMaturity, and a PLANTED
                // DATE rather than an age — an age would be wrong by a month
                // the moment it was saved, so the Lots module stores the date
                // the age implies and works the age out again on the way back.
                daysToMaturity: (!isTree && $id('qalMaturity')?.value) ? parseInt($id('qalMaturity').value, 10) : null,
                treePlantedAt: isTree ? qalPlantedFromAge() : null,
                locBarangay: ($id('qalBarangay')?.value || '').trim() || null,
                locZone: ($id('qalZone')?.value || '').trim() || null,
                notes: ($id('qalNotes')?.value || '').trim() || null,
            } });
            const lot = res.data;
            // Everything the board knows about a lot, learned in one place;
            // and the Lots module in this shell, if it is open, learns it too.
            const chip = learnLot(lot);
            document.dispatchEvent(new CustomEvent('sm:lot-saved', { detail: Object.assign({ _from: 'board' }, lot) }));
            chip?.click();   // select it right away
            ['qalName', 'qalVariety', 'qalMaturity', 'qalTreeYears', 'qalTreeMonths',
             'qalBarangay', 'qalZone', 'qalNotes'].forEach((i) => { if ($id(i)) $id(i).value = ''; });
            if ($id('qalCrop')) { $id('qalCrop').value = ''; qalCropChanged(); }
            $id('quickAddLotForm').classList.add('hidden');
            toast(res.message);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /* ---- From the farm's own roster (Global Workers, 2026-10-12) ----
     * People on the owner's roster who are not in this season yet. A tap
     * makes their card here (the server copies their pay, skills and
     * weekdays off) and puts them on the open activity. */
    const GW_LIST_URL = SRV.GW_LIST_URL;
    let qrRows = [];
    async function qrLoad() {
        const box = $id('qrList');
        if (!box) return;
        box.innerHTML = '<p class="text-xs text-gray-500">Loading your workers…</p>';
        try {
            const res = await api(GW_LIST_URL);
            qrRows = (res.data || []).filter((g) => !(g.seasons || []).some((s) => Number(s.id) === Number(SCHEDULE_ID)));
            box.innerHTML = qrRows.length
                ? qrRows.map((g) => `<button type="button" class="chip" data-chip-manual data-roster="${g.id}">${esc(g.workerName)}</button>`).join('')
                : '<p class="text-xs text-gray-500">Everyone on your roster is in this season already.</p>';
        } catch (err) { box.innerHTML = `<p class="text-xs text-gray-500">${esc(err.message)}</p>`; }
    }
    $id('quickRosterBtn')?.addEventListener('click', () => {
        const form = $id('quickRosterForm');
        const open = !form.classList.contains('hidden');
        form.classList.toggle('hidden', open);
        if (!open) { animateField(form); qrLoad(); }
    });
    $id('qrList')?.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-roster]');
        if (!b || b.disabled) return;
        b.disabled = true;
        try {
            const res = await api(U.workerStore(), { method: 'POST', body: { globalWorkerId: Number(b.dataset.roster) } });
            const offDays = ((qrRows.find((g) => String(g.id) === b.dataset.roster) || {}).offWeekdays || []).map(Number);
            WORKER_OFF[res.data.id] = { days: offDays, dates: [] };
            const chip = learnWorker(res.data);
            document.dispatchEvent(new CustomEvent('sm:worker-saved', { detail: Object.assign({ _from: 'board', offDays }, res.data) }));
            chip?.click();
            markWorkerAvailability();
            b.remove();
            if (!$id('qrList').querySelector('[data-roster]')) $id('quickRosterForm').classList.add('hidden');
            toast(res.message);
        } catch (err) { toast(err.message, 'error'); b.disabled = false; }
    });

    $id('qawSave')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const workerName = ($id('qawName').value || '').trim();
        if (!workerName) { toast('Give the worker a name.', 'error'); return; }
        btn.disabled = true;
        try {
            /* Everything the Workers module sends. Skills especially: they
               are what the board reads to say who is right for a job, so a
               worker added mid-plan without them is a worker the board has
               nothing to say about. */
            const skills = $qsa('#qawSkills .chip.is-selected').map((c) => c.getAttribute('data-value'));
            const res = await api(U.workerStore(), { method: 'POST', body: {
                workerName,
                email: ($id('qawEmail').value || '').trim() || null,
                phone: ($id('qawPhone').value || '').trim() || null,
                costPerHalfDay: parseFloat($id('qawRate').value) || 0,
                skills,
                notes: ($id('qawNotes')?.value || '').trim() || null,
            } });
            const w = res.data;
            const chip = learnWorker(w);
            document.dispatchEvent(new CustomEvent('sm:worker-saved', { detail: Object.assign({ _from: 'board' }, w) }));
            chip?.click();   // on the activity right away
            // A chip that has just been made has not been through the rules
            // yet — a worker added on a Sunday should look as off as one who
            // was already there.
            markWorkerAvailability();
            ['qawName', 'qawEmail', 'qawPhone', 'qawRate', 'qawNotes'].forEach((f) => { if ($id(f)) $id(f).value = ''; });
            $qsa('#qawSkills .chip.is-selected').forEach((c) => {
                c.classList.remove('is-selected');
                c.setAttribute('aria-pressed', 'false');
            });
            $id('quickAddWorkerForm').classList.add('hidden');
            toast(res.message);
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /**
     * Make sure the shelf is here, and say so while it is not.
     *
     * Called twice: when the activity sheet opens, which is early enough that
     * the round trip usually finishes while somebody is still typing a title,
     * and again when the item panel is expanded, in case it has not. The
     * second call is free when the first has already landed.
     */
    let shelfComing = null;
    function ensureShelf() {
        if (window.IV_ITEMS) { fillStockPicker(); return Promise.resolve(); }
        fillStockPicker(true);
        // One flight at a time: opening the panel while the sheet's own
        // prefetch is still out must not start a second identical request on a
        // board that is already short of connections.
        shelfComing = shelfComing || (window.ivReload?.() ?? Promise.resolve());
        return shelfComing
            .then(() => fillStockPicker())
            .catch(() => fillStockPicker())
            .finally(() => { shelfComing = null; });
    }

    $id('itemsToggleBtn')?.addEventListener('click', () => {
        const shut = $id('itemPanelFold').classList.toggle('is-shut');
        $id('itemsToggleBtn').setAttribute('aria-expanded', shut ? 'false' : 'true');
        $id('itemsToggleLabel').textContent = shut ? '+ Add item' : 'Cancel';
        if (!shut) {
            refreshNameDatalist();
            /* The shelf is fetched the first time somebody opens this, not on
               every board load: most activities never touch the inventory,
               and a farm's whole stock list on every page is a cost paid by
               everyone for the few who need it. */
            ensureShelf();
            window.smFocus($id('itemNameInput'), { delay: 50 });
        }
    });

    $id('addItemBtn')?.addEventListener('click', () => {
        const name = ($id('itemNameInput').value || '').trim();
        if (!name) { toast('Enter an item name.', 'error'); $id('itemNameInput').focus(); return; }
        const stockPre = $id('itemStockPick')?.value || '';
        const stockItem = stockPre ? (window.IV_ITEMS || []).find((i) => String(i.id) === stockPre) : null;
        const qty = parseFloat($id('itemQtyInput').value) || 1;
        const unit = lineUnitValue();
        /* A plain line must say its measure (the owner's call, 2026-09-04):
           "2 of them" reads three ways in a report. The sheet opens so the
           refusal is also the way to comply. */
        if (!stockPre && !unit) {
            toast('Pick a unit for this item.', 'error');
            openSheet('itemUnitAllSheet');
            return;
        }
        /* Against a shed item, a typed price DECLARES a new purchase; empty
           spends the stock already there (the shed's own price does the
           costing later). The guard above has already vetoed a spend the
           shelf cannot cover — this is the belt to that braces. */
        const price = ($id('itemPriceInput').value || '').trim();
        const newBuy = !!stockItem && price !== '';
        if (stockItem && !newBuy) {
            const need = qty * unitToItemFactor(stockItem, unit);
            if (need > shelfAvailable(stockItem) + 0.0005) {
                toast('Not enough in inventory. Add a price to make it a new purchase.', 'error');
                return;
            }
        }
        if ($qs(`#itemsContainer span[data-name="${cssEsc(name)}"]`)) {
            toast('That item is already added. Remove it first to change it.', 'info');
            return;
        }
        const stockId = $id('itemStockPick')?.value || '';
        const toShed = !stockId && !!$id('itemToShed')?.checked;
        appendItemTag(name, price, qty, unit, stockId, toShed, newBuy);
        rememberItem(name, price, unit);
        refreshNameDatalist();
        // Clear the fields for the next item, and fold the form away: the
        // line has joined the list, and "+ Item" is the door to another
        // (the owner's ask, 2026-09-15).
        $id('itemNameInput').value = '';
        $id('itemPriceInput').value = '';
        $id('itemQtyInput').value = '1';
        $id('itemUnitInput').value = '';
        if ($id('itemStockPick')) { $id('itemStockPick').value = ''; sayStockPick(); }
        if ($id('itemToShed')) $id('itemToShed').checked = false;
        syncToShedVisibility();
        const unitNow = $id('itemUnitNow');
        if (unitNow) { unitNow.textContent = 'Pick a unit'; unitNow.classList.add('is-none'); }
        $id('itemPanelFold')?.classList.add('is-shut');
        $id('itemsToggleBtn')?.setAttribute('aria-expanded', 'false');
        if ($id('itemsToggleLabel')) $id('itemsToggleLabel').textContent = '+ Add item';
    });

    // Escape a value for use inside an attribute selector.
    function cssEsc(v) { return String(v).replace(/["\\\]]/g, '\\$&'); }

    // ---- Sheet open/reset/fill ----
    function resetActivitySheet() {
        setActivityReminders([]);
        window.smTags?.clear($id('activityTagsMount'));
        $id('activityId').value = '';
        $id('activityTitle').value = '';
        setTargetDate('');
        $id('activityTargetEndDate').value = '';
        $id('activityPriority').value = 'medium';
        $id('activityType').value = '';
        setTaskTypes([]);
        setSprayDirs([]);
        if ($id('activityWaterTask')) { $id('activityWaterTask').value = 'irrigate'; sayWaterTask(); }
        if ($id('activityServicePrice')) $id('activityServicePrice').value = '';
        setActivityMode('task');
        $id('activityTimeRequired').value = 'half';
        paintPick('activityPriority', 'activityPriorityText');
        paintPick('activityTimeRequired', 'activityTimeText');
        if ($id('actWorkerChecklist')) $id('actWorkerChecklist').checked = false;
        if ($id('actWorkerSelfCheck')) $id('actWorkerSelfCheck').checked = false;
        $id('activityIsDayZero').checked = false;
        if ($id('activityIsTransplant')) $id('activityIsTransplant').checked = false;
        setWhenTab('date', { instant: true });
        setDescriptionContent('');
        pendingDescription = '';
        setActPane('details');
        $id('activityModeTabs')?.classList.remove('is-locked');
        setActivityLots([]);
        resetBale();
        setWorkerPay({});
        setActivityWorkers([]);
        setActivityImages([]);
        $id('itemsContainer').innerHTML = '';
        // Collapse + clear the add-item panel.
        $id('itemPanelFold')?.classList.add('is-shut');
        $id('itemsToggleBtn')?.setAttribute('aria-expanded', 'false');
        if ($id('itemsToggleLabel')) $id('itemsToggleLabel').textContent = '+ Add item';
        ['itemNameInput', 'itemPriceInput', 'itemUnitInput'].forEach((idv) => { if ($id(idv)) $id(idv).value = ''; });
        if ($id('itemQtyInput')) $id('itemQtyInput').value = '1';
        const unitNow = $id('itemUnitNow');
        if (unitNow) { unitNow.textContent = 'Pick a unit'; unitNow.classList.add('is-none'); }
        const pl = $id('itemPriceLabel');
        if (pl) pl.textContent = 'Price (' + SRV.x_App_Support_Region_symbol + ')';
        $id('itemBuyHint')?.classList.add('hidden');
        const warn = $id('itemShortWarn');
        if (warn) warn.classList.add('hidden');
        const addBtn = $id('addItemBtn');
        if (addBtn) { addBtn.disabled = false; addBtn.classList.remove('opacity-50'); }
        refreshItemsEmptyState();
    }

    let BEFORE_SNAPSHOT = null;   // pre-edit payload for the edit-undo path

    // Keep the Drafts counters (toolbar + mobile menu mirror) in step when a
    // draft is added/removed without reopening the drafts list.
    function bumpDraftsBadge(delta) {
        ['draftsBadge', 'actDraftsBadge'].forEach((idv) => {
            const el = $id(idv);
            if (!el) return;
            const n = Math.max(0, (parseInt(el.textContent, 10) || 0) + delta);
            el.textContent = n;
            if (idv === 'actDraftsBadge') el.style.display = n > 0 ? '' : 'none';
        });
    }

    let ADD_AS_DRAFT = false;   // set by the "Add to drafts" menu option
    function openAddActivitySheet(prefillDate, asDraft) {
        // The sheet has three front doors — the toolbar button, the FAB and the
        // calendar's own +. Greying the buttons only shuts the ones that are
        // buttons, so the refusal lives here, where all three arrive.
        if (!mayEditBoard()) return;
        ADD_AS_DRAFT = !!asDraft;
        $id('activitySheetTitle').textContent = ADD_AS_DRAFT ? 'Add to Drafts' : 'Add Activity';
        resetActivitySheet();
        BEFORE_SNAPSHOT = null;
        if (prefillDate) setTargetDate(prefillDate);
        const hint = $id('activityDraftHint');
        if (hint) hint.classList.toggle('hidden', !ADD_AS_DRAFT);
        refreshActivityModalLotState();
        markWorkerAvailability();
        paintSheetCost();
        openSheet('activitySheet');
        // The shed, fetched while the title is still being typed.
        ensureShelf();
        loadBale(null);
    }

    async function openEditActivitySheet(id) {
        // Same again: a desktop click on the card BODY, the info sheet's pencil
        // and the calendar all land here without passing a greyed button.
        if (!mayEditBoard()) return;
        try {
            const res = await api(U.show(id));
            const a = res.data;
            ADD_AS_DRAFT = false;
            $id('activityDraftHint')?.classList.add('hidden');
            $id('activitySheetTitle').textContent = 'Edit Activity';
            resetActivitySheet();
            BEFORE_SNAPSHOT = JSON.parse(JSON.stringify(a));
            $id('activityId').value = a.id;
            window.smTags?.load($id('activityTagsMount'), 'activity', a.id);
            $id('activityTitle').value = a.activityTitle || '';
            setTargetDate((a.targetDate || '').slice(0, 10));
            $id('activityTargetEndDate').value = (a.targetEndDate || '').slice(0, 10);
            $id('activityPriority').value = a.priority || 'medium';
            if (a.activityType === 'irrigation') {
                setActivityMode('irrigation');
                if ($id('activityWaterTask')) { $id('activityWaterTask').value = a.waterTask || 'irrigate'; sayWaterTask(); }
            } else if (a.activityType === 'service') {
                setActivityMode('service');
                if ($id('activityServicePrice')) $id('activityServicePrice').value = a.servicePrice != null ? a.servicePrice : '';
            } else if (a.activityType === 'worker_payroll') {
                setActivityMode('payroll');
            } else if (a.activityType === 'reminder_checklist') {
                setActivityMode('reminders');
                setActivityReminders(a.reminders || []);
            } else {
                setActivityMode('task');
                $id('activityType').value = a.activityType || '';
                setTaskTypes([a.activityType, ...(Array.isArray(a.extraTypes) ? a.extraTypes : [])]);
            }
            setSprayDirs(Array.isArray(a.sprayDirections) ? a.sprayDirections : []);
            $id('activityTimeRequired').value = a.timeRequired || 'half';
            // A value set by script fires no change: the tags are repainted by hand, or a whole day
            // task opened under a "Half day" tag left over from the last sheet (2026-10-22).
            paintPick('activityPriority', 'activityPriorityText');
            paintPick('activityTimeRequired', 'activityTimeText');
            if ($id('actWorkerChecklist')) $id('actWorkerChecklist').checked = !!boolFlag(a.workerChecklist);
            if ($id('actWorkerSelfCheck')) $id('actWorkerSelfCheck').checked = !!boolFlag(a.workerSelfCheck);
            $id('activityIsDayZero').checked = !!boolFlag(a.isDayZero);
            $id('activityIsTransplant').checked = !!boolFlag(a.isTransplant);
            setActivityLots(a.lotIds || (a.lots || []).map((l) => l.id));
            setWorkerPay(a.workerPay || {});
            setActivityWorkers(a.workerIds || (a.workers || []).map((w) => w.id));
            loadBale(a.id);
            if (a.activityType === 'worker_payroll') setActPane('workers');
            // What an activity IS was decided when it was made. Offering to
            // change it here invites turning a day's payroll into an
            // irrigation task by mistake, and the fields behind the two have
            // nothing in common.
            $id('activityModeTabs')?.classList.add('is-locked');
            setDescriptionContent(a.description || '');
            setActivityImages(a.images || (a.imagePath ? [{ path: a.imagePath, url: a.imageUrl }] : []));
            (a.items || []).forEach((it) => {
                const name = it.itemName || it.material?.materialName || it.service?.serviceName;
                if (name) {
                    appendItemTag(name, it.unitPrice != null ? it.unitPrice : '', it.quantity, it.unitOfMeasure || '', it.inventoryItemId || '', false, !!it.newBuy);
                    rememberItem(name, it.unitPrice != null ? it.unitPrice : '', it.unitOfMeasure || '');
                }
            });
            refreshActivityModalLotState();
            paintSheetCost();
            openSheet('activitySheet');
        // The shed, fetched while the title is still being typed.
        ensureShelf();
        } catch (err) {
            /* THE EDITOR IS READ BEFORE IT IS WRITTEN.
             *
             * Opening it asks the server for the whole row - the description,
             * the items, the roster, the reminders. With no signal that ask
             * fails, and the form must NOT open half-loaded: saving it would
             * write back empty every field it never read. A refusal the
             * farmer understands beats quietly erasing a worker roster.
             *
             * It does work out here for any activity already opened once with
             * a signal, because the worker kept that answer on the shelf. */
            if (err.offline && window.aneeOffline?.isDown?.()) {
                window.aneeOffline.sayLocked('Editing this activity',
                    'You need a signal to open this activity for editing. Activities you opened before still work offline. You can still tick done, move a day and write notes.');

                return;
            }
            toast(err.message, 'error');
        }
    }

    // Add Activity opens the sheet directly (a fresh, non-draft activity).
    $id('addActivityBtn')?.addEventListener('click', () => openAddActivitySheet());
    // The FAB (phones) always adds a normal activity.
    $id('fabAddActivity')?.addEventListener('click', () => openAddActivitySheet());

    // Convert an Activity model JSON back into an /update payload — edit-undo path.
    function activityToPayload(a) {
        const lotIds = a.lotIds || (a.lots || []).map((l) => l.id);
        const workerIds = a.workerIds || (a.workers || []).map((w) => w.id);
        const items = (a.items || []).map((it) => ({
            itemName: it.itemName || it.material?.materialName || it.service?.serviceName || '',
            unitPrice: it.unitPrice != null ? it.unitPrice : '',
            quantity: it.quantity,
            unitOfMeasure: it.unitOfMeasure || '',
            notes: it.notes || '',
        })).filter((it) => it.itemName);
        return {
            activityTitle: a.activityTitle,
            targetDate: (a.targetDate || '').slice(0, 10),
            targetEndDate: a.targetEndDate ? a.targetEndDate.slice(0, 10) : null,
            priority: a.priority,
            activityType: a.activityType || '',
            extraTypes: Array.isArray(a.extraTypes) ? a.extraTypes.slice() : [],
            sprayDirections: Array.isArray(a.sprayDirections) ? a.sprayDirections.slice() : [],
            waterTask: a.waterTask || '',
            servicePrice: a.servicePrice != null ? a.servicePrice : '',
            description: a.description || '',
            imagePaths: (a.images && a.images.length ? a.images.map((img) => img.path) : (a.imagePaths || (a.imagePath ? [a.imagePath] : []))).filter(Boolean),
            timeRequired: a.timeRequired,
            workerChecklist: boolFlag(a.workerChecklist),
            workerSelfCheck: boolFlag(a.workerSelfCheck),
            isDayZero: boolFlag(a.isDayZero),
            isTransplant: boolFlag(a.isTransplant),
            lotIds,
            workerIds,
            items,
        };
    }

    $id('saveActivityBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;   // the sheet is shut to viewers; the Save says so too

        /* A line sitting picked in the item panel is a line the person meant.
           They chose Urea, set a quantity, and pressed Save — and the save
           quietly dropped it, because only "Add to list" makes it a line. An
           activity that looked like it would spend stock then spent nothing
           when ticked. What is picked (or named) when Save is pressed is
           added first, through the same button, same rules. */
        const panelOpen = $id('itemPanelFold') && !$id('itemPanelFold').classList.contains('is-shut');
        const pendingLine = panelOpen && (($id('itemStockPick')?.value || '') !== ''
            || ($id('itemNameInput')?.value || '').trim() !== '');
        if (pendingLine) $id('addItemBtn')?.click();

        const btn = e.currentTarget;
        const id = $id('activityId').value;
        const startDateVal = ($id('activityTargetDate').value || '').trim();
        const endDateVal = ($id('activityTargetEndDate').value || '').trim();
        if (endDateVal && startDateVal && endDateVal < startDateVal) {
            toast('The end date cannot be before the start date.', 'error');
            return;
        }
        const items = $qsa('#itemsContainer > span').map((tag) => ({
            itemName: tag.getAttribute('data-name') || '',
            unitPrice: tag.getAttribute('data-price') || '',
            quantity: tag.getAttribute('data-qty'),
            unitOfMeasure: tag.getAttribute('data-unit') || '',
            newBuy: tag.getAttribute('data-newbuy') === '1' ? 1 : 0,
            // The rows are destroyed and recreated on every save, so this
            // has to travel with them or the line quietly stops spending
            // stock the next time the activity is edited.
            inventoryItemId: tag.getAttribute('data-stock') || null,
            // Put it on the shed's list when this saves. The server keys on
            // the name within the season, so an edit that saves the same line
            // again does not shelve it twice.
            toShed: tag.getAttribute('data-toshed') ? 1 : 0,
        })).filter((it) => it.itemName);
        const isIrrigation = activityMode === 'irrigation';
        const isService = activityMode === 'service';
        const isPayroll = activityMode === 'payroll';
        const isReminders = activityMode === 'reminders';
        const activityType = isReminders ? 'reminder_checklist'
            : (isPayroll ? 'worker_payroll'
            : (isIrrigation ? 'irrigation' : (isService ? 'service' : (taskTypes()[0] || ''))));
        const payload = {
            activityTitle: $id('activityTitle').value.trim(),
            targetDate: startDateVal,
            targetEndDate: endDateVal || null,
            priority: $id('activityPriority').value,
            activityType,
            // Everything else in the same tank (empty unless this is a task).
            extraTypes: (isIrrigation || isService || isPayroll || isReminders)
                ? [] : taskTypes().slice(1),
            sprayDirections: (isIrrigation || isService || isPayroll || isReminders) ? [] : sprayDirsForSave(),
            waterTask: isIrrigation ? ($id('activityWaterTask').value || 'irrigate') : '',
            servicePrice: isService ? ($id('activityServicePrice').value || '') : '',
            description: getDescriptionContent(),
            imagePaths: ACTIVITY_IMAGES.map((img) => img.path),
            timeRequired: $id('activityTimeRequired').value,
            // A payroll day always keeps a roster, so the flag is only asked
            // of everything else.
            workerChecklist: (!isPayroll && $id('actWorkerChecklist')?.checked) ? 1 : 0,
            workerSelfCheck: $id('actWorkerSelfCheck')?.checked ? 1 : 0,
            isDayZero: $id('activityIsDayZero').checked ? 1 : 0,
            isTransplant: $id('activityIsTransplant').checked ? 1 : 0,
            isDraft: (!id && ADD_AS_DRAFT) ? 1 : 0,
            lotIds: getActivityLotIds(),   // empty = N/A (not lot-specific)
            workerIds: getActivityWorkerIds(),
            workerPay: getWorkerPay(),
            ...(BALE_ON && BALE.cards && !MONEY_HIDDEN ? { baleTake: getBaleTakes() } : {}),
            items: (isService || isReminders) ? [] : items,
            reminders: isReminders ? getActivityReminders() : null,
            tags: window.smTags ? smTags.value($id('activityTagsMount')) : [],
        };
        if (isReminders && !payload.reminders.length) {
            toast('Add at least one reminder to the checklist.', 'error');
            return;
        }
        if (!payload.activityTitle) {
            toast('Give the activity a title.', 'error');
            return;
        }
        if (!payload.targetDate) {
            toast('Pick a start date.', 'error');
            return;
        }

        btn.disabled = true;
        const _saveLabel = btn.innerHTML;
        btn.innerHTML = '<svg class="w-4 h-4 animate-spin inline-block align-[-3px] mr-1.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>Saving…';
        try {
            /* EDITING WITH NO SIGNAL STILL SHOWS WHAT YOU TYPED.
             *
             * Queued, the server sends nothing back - so the card is repainted
             * from the payload just submitted, laid over what the row was
             * before. That is the truth until the sync, and it is what the
             * board and the mirror must show; without it the change was kept
             * but both went on displaying the old title and the old lot. */
            const optimistic = id
                ? Object.assign({}, BEFORE_SNAPSHOT || {}, payload, { id: Number(id) })
                : null;
            // What the day (and the day it left, if it moved) costs before
            // this save, so the pill can show the change the moment it lands.
            const cashWas = {};
            [String(BEFORE_SNAPSHOT?.targetDate || '').slice(0, 10), startDateVal].filter(Boolean)
                .forEach((d) => { cashWas[d] = dayCashNow(d); });
            const res = await apiQ(
                id ? U.update(id) : U.store(),
                { method: id ? 'PUT' : 'POST', body: payload },
                id ? 'Edited an activity' : 'Added an activity',
                id ? 'edit:' + id : null,
                optimistic,
            );
            toast(res.message);
            closeSheet('activitySheet');
            /* A NEW activity queued offline has no id to draw a card against -
             * inventing one would let a later edit post to a row that does not
             * exist. It is kept and appears on the sync. */
            if (res.queued && !id) {
                toast('Saved on this phone. It shows up when you are back online.');
                resetActivitySheet();

                return;
            }
            const savedTitle = res.data?.activityTitle || payload.activityTitle || 'activity';
            const html = renderActivityCard(res.data);

            if (id) {
                const existing = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
                if (existing) existing.outerHTML = html;
                const before = BEFORE_SNAPSHOT;
                const after = res.data;
                // No undo for a change the server has not seen yet: both legs
                // of it are requests, and replaying them against a queued edit
                // is how two versions of a row get written.
                if (before && !res.queued) {
                    pushUndo(`Edit '${savedTitle}'`, async () => {
                        const r = await api(U.update(before.id), { method: 'PUT', body: activityToPayload(before) });
                        if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                        _renderCardOrReplace(r.data);
                    }, async () => {
                        const r = await api(U.update(after.id), { method: 'PUT', body: activityToPayload(after) });
                        if (!r || !r.success) throw new Error((r && r.message) || 'reapply failed');
                        _renderCardOrReplace(r.data);
                    });
                }
            } else if (boolFlag(res.data.isDraft)) {
                // Created straight into the Drafts bin — it stays off the board
                // (it keeps its target date; the Drafts list shows that day).
                const newId = res.data.id;
                bumpDraftsBadge(1);
                toast('Saved to drafts');
                pushUndo(`Draft '${savedTitle}'`, async () => {
                    const r = await api(U.destroy(newId), { method: 'DELETE' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
                    bumpDraftsBadge(-1);
                }, async () => {
                    const r = await api(U.restore(newId), { method: 'POST' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                    bumpDraftsBadge(1);
                });
            } else {
                $id('activitiesEmpty')?.remove();
                $id('activitiesList').insertAdjacentHTML('beforeend', html);
                const newId = res.data.id;
                pushUndo(`Add '${savedTitle}'`, async () => {
                    const r = await api(U.destroy(newId), { method: 'DELETE' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
                    _removeCardById(newId);
                }, async () => {
                    const r = await api(U.restore(newId), { method: 'POST' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                    _renderCardOrReplace(r.data);
                });
            }
            // The saved activity's day unfolds so the result is visible.
            if (res.data && res.data.targetDate) { OPEN_DAYS.add(String(res.data.targetDate).slice(0, 10)); saveOpenDays(); }
            reorderAndRenumberActivities();
            recomputeLotDayZero();
            // What it bought is a line on a day of its own: read the shed
            // again when it buys something now or did before this save.
            if (!res.queued && ((payload.items || []).some((i) => i.newBuy) || (id && hasBuys(id)))) { window.IV_ITEMS = null; window.ivDayChanged?.(); }
            /* The day's cash to prepare, repainted NOW rather than on the
               board's next quiet moment (the pill was rebuilt with the day and
               sat empty for a beat), and a pill whose figure moved says so. */
            paintAllDayCash();
            Object.entries(cashWas).forEach(([d, was]) => bumpDayCash(d, was));
            // The card lands mid-screen when it moved day (an edited date) or
            // is new: the same landing a drag gets, whatever road it took.
            const movedDay = id && BEFORE_SNAPSHOT && String(BEFORE_SNAPSHOT.targetDate || '').slice(0, 10) !== String(res.data?.targetDate || '').slice(0, 10);
            if (res.data && res.data.id && !boolFlag(res.data.isDraft) && (!id || movedDay)) keepMovedCardInView(res.data.id);
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = _saveLabel;
        }
    });

    /* ================================================================
     * 7. PER-CARD ACTIONS
     * ================================================================ */

    async function duplicateActivity(id, name) {
        /* A copy needs an id only the server can mint, and everything that
           follows - opening it for editing, undoing it - is built on that id.
           Refused plainly rather than left to fail on a fetch. */
        if (window.aneeOffline?.isDown?.()) {
            window.aneeOffline.sayLocked('Duplicating an activity',
                'You need a signal to make a copy. Everything else on this menu still works.');

            return;
        }
        try {
            const res = await api(U.duplicate(id), { method: 'POST' });
            toast(`Duplicated "${name}". Edit and save when ready.`);
            $id('activitiesEmpty')?.remove();
            $id('activitiesList').insertAdjacentHTML('beforeend', renderActivityCard(res.data));
            if (res.data && res.data.targetDate) { OPEN_DAYS.add(String(res.data.targetDate).slice(0, 10)); saveOpenDays(); }
            reorderAndRenumberActivities();
            recomputeLotDayZero();
            const copyId = res.data.id;
            pushUndo(`Duplicate '${name}'`, async () => {
                const r = await api(U.destroy(copyId), { method: 'DELETE' });
                if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
                _removeCardById(copyId);
            }, async () => {
                const r = await api(U.restore(copyId), { method: 'POST' });
                if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                _renderCardOrReplace(r.data);
            });
            openEditActivitySheet(copyId);   // open the copy for editing right away
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    async function deleteActivity(id, name) {
        const ok = await confirmAction({
            title: 'Delete activity',
            message: `Delete "${name}"?`,
            detail: 'You can undo this right away (Ctrl+Z).',
            confirmText: 'Delete',
        });
        if (!ok) return;
        try {
            const res = await apiQ(U.destroy(id), { method: 'DELETE' }, 'Deleted an activity', 'del:' + id);
            dropBuysOf(id);
            _removeCardById(id);
            /* NO WAY BACK IS OFFERED FOR A DELETE STILL IN THE OUTBOX.
             *
             * The step back from a delete is a restore, and a restore is a
             * plain call to the server - so out in the field Ctrl+Z answered
             * with a red toast and the delete synced anyway. Worse, the
             * journal would have kept that dead step and offered it again on
             * the next visit. A move can be taken back offline because taking
             * it back is another move; a delete cannot, so it says so. */
            if (res.queued) {
                toast('Deleted on this phone. It syncs when you are back online. No undo until then.');
                return;
            }
            toast(res.message);
            // The shed moved with the delete: the shelf this board reads is stale.
            if (res.stockMoved) { window.IV_ITEMS = null; window.ivDayChanged?.(); }
            pushUndo(`Delete '${name}'`, async () => {
                const r = await api(U.restore(id), { method: 'POST' });
                if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                _renderCardOrReplace(r.data);
                window.IV_ITEMS = null; window.ivDayChanged?.();
            }, async () => {
                const r = await apiQ(U.destroy(id), { method: 'DELETE' }, 'Deleted an activity', 'del:' + id);
                if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
                dropBuysOf(id);
                _removeCardById(id);
            }, { label: `Delete '${name}'`, undo: { call: 'restore', id }, redo: { call: 'destroy', id } });
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    async function moveActivityToDrafts(id, name) {
        // A finished activity stays on its day: said as a notice, not a toast,
        // whichever button asked (the card's own, the menu's, the mirror's).
        if ($qs(`#activitiesList .activity-card[data-id="${id}"]`)?.getAttribute('data-is-done') === '1') {
            window.noticeSheet?.({ title: 'This activity is done', message: 'A done activity stays on its day and cannot go to drafts. Untick Done first.' });
            return;
        }
        try {
            await api(U.toDraft(id), { method: 'POST' });
            toast(`"${name}" moved to drafts`);
            _removeCardById(id);
            bumpDraftsBadge(1);
            pushUndo(`Move '${name}' to drafts`, async () => {
                const r = await api(U.fromDraft(id), { method: 'POST' });
                if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                _renderCardOrReplace(r.data);
                bumpDraftsBadge(-1);
            }, async () => {
                const r = await api(U.toDraft(id), { method: 'POST' });
                if (!r || !r.success) throw new Error((r && r.message) || 'move failed');
                _removeCardById(id);
                bumpDraftsBadge(1);
            }, { label: `Move '${name}' to drafts`, undo: { call: 'fromDraft', id }, redo: { call: 'toDraft', id } });
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    async function toggleActivityHidden(id) {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        if (!card) return;
        const wantHide = !card.classList.contains('is-hidden');

        // Optimistic flip; revert on failure.
        const applyState = (hidden) => {
            card.classList.toggle('is-hidden', hidden);
            card.setAttribute('data-is-hidden', hidden ? 1 : 0);
            const tag = $qs('.hide-activity-tag', card);
            if (tag) tag.style.display = hidden ? '' : 'none';
            const btn = $qs('.hide-activity-toggle', card);
            if (btn) btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
        };
        applyState(wantHide);
        reorderAndRenumberActivities();   // recompute all-hidden groups + substitutes

        try {
            await api(U.toggleHidden(id), { method: 'POST' });
            toast(wantHide ? 'Activity hidden' : 'Activity shown');
        } catch (err) {
            toast(err.message, 'error');
            const cardNow = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
            if (cardNow) {
                cardNow.classList.toggle('is-hidden', !wantHide);
                cardNow.setAttribute('data-is-hidden', !wantHide ? 1 : 0);
                const tag = $qs('.hide-activity-tag', cardNow);
                if (tag) tag.style.display = !wantHide ? '' : 'none';
                const btn = $qs('.hide-activity-toggle', cardNow);
                if (btn) btn.setAttribute('aria-pressed', !wantHide ? 'true' : 'false');
            }
            reorderAndRenumberActivities();
        }
    }

    /* ---- The star -------------------------------------------------------
     *
     * A marker, not a meaning. Eight colours and off, and the app never asks
     * what any of them stands for — which is the whole point: the board's
     * other marks (priority, type, status, tags) all come with an argument
     * about what they mean, and sometimes a person just wants to put a dot
     * next to a line.
     *
     * The colour lives in one place, data-star, and the stylesheet paints
     * from it. Nothing here knows a hex value. */
    const STAR_INKS = 8;
    // The names have to live here as well as in the sheet's markup, because
    // this is what says the colour out loud after it is chosen.
    const STAR_NAMES = ['None', 'Leaf', 'Sun', 'Ember', 'Rose', 'Orchid', 'Dusk', 'Sky', 'Tide'];
    const starName = (v) => STAR_NAMES[v] || 'None';

    /** What colour a card arrives wearing. */
    function starOf(a) {
        const n = parseInt(a?.markerColor ?? 0, 10);
        return (Number.isFinite(n) && n >= 0 && n <= STAR_INKS) ? n : 0;
    }

    /* Which line is being marked, while the sheet is open. Tapping a star
       used to cycle it — fine for two states, silly for nine, and it left
       the colours nameless, so two people looking at the same board could
       not agree on one out loud. */
    let STAR_FOR = { id: null, was: 0 };

    function openStarSheet(btn) {
        if (!CAN_EDIT) { toast(WHY_NO_EDIT, 'error'); return; }
        const now = parseInt(btn.getAttribute('data-star') || '0', 10) || 0;
        STAR_FOR = { id: btn.getAttribute('data-id'), was: now };
        $qsa('#markerPickGrid .mark-swatch').forEach((s) => {
            s.classList.toggle('is-on', Number(s.getAttribute('data-mark')) === now);
        });
        openSheet('markerPickSheet');
    }

    async function setStar(next) {
        const { id, was } = STAR_FOR;
        if (!id || next === was) { closeSheet('markerPickSheet'); return; }

        // Painted before it is saved: a marker that waits for the network to
        // agree is a marker you tap twice.
        const paint = (v) => {
            $qsa(`[data-star-btn][data-id="${id}"]`).forEach((b) => {
                b.setAttribute('data-star', String(v));
                b.setAttribute('aria-label', `Marker: ${starName(v)}`);
                b.setAttribute('title', v ? `Marker: ${starName(v)}` : 'Marker: tap to pick a colour');
                b.classList.remove('is-turning');
                void b.offsetWidth;                 // restart the pop
                b.classList.add('is-turning');
            });
        };
        paint(next);
        closeSheet('markerPickSheet');

        try {
            await api(U.marker(), { method: 'POST', body: { id, markerColor: next } });
            toast(next ? `Marked ${starName(next)}.` : 'Marker removed.');
        } catch (err) {
            paint(was);
            toast(err.message, 'error');
        }
    }

    document.addEventListener('click', (e) => {
        const swatch = e.target.closest('#markerPickGrid .mark-swatch');
        if (swatch) setStar(Number(swatch.getAttribute('data-mark')) || 0);
    });

    // Single-card move-to-date (mobile fallback for drag & drop).
    let CARD_MENU = { id: null, name: '' };
    let INFO_ID = null;
    let INFO_EDIT = null;   // what the sheet's Edit button opens for a note

    /**
     * Show one activity in full on a phone.
     *
     * The body is a clone of the card rather than a rebuilt copy: the card is
     * already rendered twice (Blade and JS) and a third spelling would be a
     * third thing to keep in step. Cloning also means anything added to a card
     * later shows up here for free. Controls are stripped from the clone —
     * acting on the activity belongs to the kebab sheet, not to a read view.
     */
    function openActivityInfo(card) {
        const body = $id('activityInfoBody');
        if (!body || !card) return;

        INFO_ID = card.getAttribute('data-id');
        INFO_EDIT = null;   // an activity edits by id, not by callback
        $id('activityInfoTitle').textContent = 'Activity details';
        // openNoteInfo already hides its pencil from someone who may not write;
        // this one left a live Edit button on a read view. Same rule here.
        $id('activityInfoEdit').classList.toggle('hidden', !CAN_EDIT);
        showInfoClone(body, card);
    }

    /**
     * The same read view for a note. Notes are clamped to one line on a phone
     * for the same reason cards are, so a tap has to be able to show the rest
     * without dropping the reader straight into an editor.
     */
    function openNoteInfo(noteEl, editFn) {
        const body = $id('activityInfoBody');
        if (!body || !noteEl) return;

        INFO_ID = null;
        $id('activityInfoTitle').textContent = 'Note';
        const edit = $id('activityInfoEdit');
        edit.classList.toggle('hidden', !editFn);
        INFO_EDIT = editFn || null;
        showInfoClone(body, noteEl);
    }

    function showInfoClone(body, el) {
        const clone = el.cloneNode(true);
        clone.removeAttribute('draggable');
        // Strip the controls: this is somewhere to read, and its own footer
        // carries the one action that makes sense from here. Attachment chips
        // (.na) stay — opening a photo or a map is reading, not editing.
        clone.querySelectorAll('button:not(.na), [data-sheet-open], .inline-note-grip').forEach((n) => n.remove());
        clone.classList.remove('is-editing');
        /* A folded note read in the sheet is the whole note: the fold is a
         * way of holding a board together, not a way of hiding words. */
        clone.classList.add('is-open');
        clone.querySelectorAll('.note-fold').forEach((f) => { f.style.maxHeight = 'none'; });
        clone.querySelectorAll('.note-gist').forEach((g) => g.remove());
        body.innerHTML = '';
        body.appendChild(clone);
        openSheet('activityInfoSheet');
    }

    $id('activityInfoEdit')?.addEventListener('click', () => {
        const id = INFO_ID;
        const noteEdit = INFO_EDIT;
        closeSheet('activityInfoSheet');
        if (noteEdit) { noteEdit(); return; }
        if (id) openEditActivitySheet(id);
    });

    function moveSingleActivity(id, newDate) {
        // The move sheet's Confirm and the calendar's drag both come through
        // here; neither passes a button this viewer had to be handed.
        if (!mayEditBoard()) return;
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        if (!card || !newDate) return;
        const oldDate = (card.getAttribute('data-target-date') || '').trim();
        if (newDate === oldDate) {
            toast('That is already the current date.', 'info');
            return;
        }
        const snapshot = captureBoardSnapshot();
        const oldEnd = (card.getAttribute('data-target-end-date') || '').trim();
        let newEnd = '';
        if (oldEnd && oldDate) {
            newEnd = isoAddDays(oldEnd, isoDaysBetween(oldDate, newDate));
        }
        card.setAttribute('data-target-date', newDate);
        card.setAttribute('data-target-end-date', newEnd);
        card.setAttribute('data-sequence-order', 0);

        const items = [{ id: parseInt(id, 10), targetDate: newDate, targetEndDate: newEnd || null, sequenceOrder: 0 }];
        reorderAndRenumberActivities(true);   // animated, like a drop
        keepMovedCardInView(id);

        apiQ(U.reorder(), { method: 'POST', body: { items } }, 'Moved the plan', moveKey(items))
            .then(() => {
                toast('Moved to ' + prettyDateWords(newDate));
                recomputeLotDayZero();
                pushUndo('Move activity to ' + newDate, () => restoreBoardSnapshot(snapshot));
            })
            .catch((err) => {
                // The server refused the move (a full day, most likely), so put
                // the card back where it came from rather than leaving the
                // board showing a move that was never saved.
                restoreBoardSnapshot(snapshot);
                toast(err.message, 'error');
            });
    }

    /* A day or a task as a picture to send to a worker. The drawing is a file
       of its own (day-image.js), fetched the first time somebody asks. */
    let dayImageFile = null;
    function saveAsImage(what) {
        dayImageFile ||= new Promise((ok, no) => {
            if (window.aneeDayImage) { ok(); return; }
            const s = document.createElement('script');
            s.src = SRV.DAY_IMAGE_JS;
            s.onload = () => ok();
            s.onerror = () => { dayImageFile = null; s.remove(); no(new Error('This could not open. Check your signal and try again.')); };
            document.head.appendChild(s);
        });
        return dayImageFile.then(() => {
            if (!window.aneeDayImage.open({ ...what, season: SRV.SEASON_TITLE })) toast('There is nothing on this day to put in a picture.', 'error');
        }).catch((err) => toast(err.message, 'error'));
    }

    // Day overflow menu (phones). Rows forward to the real date-header buttons,
    // which stay in the DOM (desktop-only visually), so no handler is duplicated.
    let dayMenuDate = null;
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.day-menu-btn');
        if (!btn) return;
        dayMenuDate = btn.getAttribute('data-date') || '';
        const label = $id('dayMenuTitle');
        if (label) label.textContent = dayMenuDate ? prettyDateFull(dayMenuDate) : 'This day';
        // The saved-weather row is offered only for days the store actually
        // holds a reading for — an empty sheet is worse than no row.
        $id('daySavedWxRow')?.classList.toggle('hidden', !window.SAVED_WX_DATES?.has(dayMenuDate));
        // Nothing hidden, nothing to show again.
        const wkAny = !!WORKER_DAYS.from || Object.values(WORKER_DAYS.days || {}).some(Boolean);
        $qsa('#dayMenuSheet [data-wk-any]').forEach((row) => row.classList.toggle('hidden', !wkAny));
        openSheet('dayMenuSheet');
    });

    document.addEventListener('click', (e) => {
        const row = e.target.closest('.day-menu-action');
        if (!row || !dayMenuDate) return;
        const cls = row.getAttribute('data-action');
        closeSheet('dayMenuSheet');
        // This one has no twin button on the day header — it reads the store.
        if (cls === 'view-saved-weather') {
            const date = dayMenuDate;
            setTimeout(() => openSavedWeather(date), 260);
            return;
        }
        if (cls === 'wk-from' || cls === 'wk-upto' || cls === 'wk-all') {
            saveWorkerDays({ action: cls.slice(3), date: dayMenuDate });
            return;
        }
        if (cls === 'add-income') {
            const date = dayMenuDate;
            setTimeout(() => openDayIncome(date), 260);
            return;
        }
        if (cls === 'save-image') {
            const date = dayMenuDate;
            setTimeout(() => saveAsImage({ date }), 260);
            return;
        }
        if (cls === 'email-day') {
            const date = dayMenuDate;
            setTimeout(() => openEmailWho({ date }), 260);
            return;
        }
        if (cls === 'capture-photo') {
            const date = dayMenuDate;
            setTimeout(() => captureDayPhoto(date), 260);
            return;
        }
        if (cls === 'record-video') {
            const date = dayMenuDate;
            setTimeout(() => recordDayVideo(date), 260);
            return;
        }
        if (cls === 'record-voice') {
            const date = dayMenuDate;
            setTimeout(() => recordDayVoice(date), 260);
            return;
        }
        if (cls === 'add-drawing') {
            const date = dayMenuDate;
            setTimeout(() => addDayDrawing(date), 260);
            return;
        }
        if (cls === 'add-map') {
            const date = dayMenuDate;
            setTimeout(() => openDayMapPick(date), 260);
            return;
        }
        /* The shed, from the day it happened on. The date is captured before
           the timeout because another kebab tap would reassign it, and the
           delay lets this sheet finish closing before the next one opens. */
        if (cls === 'iv-out' || cls === 'iv-in') {
            const date = dayMenuDate;
            const dir = cls === 'iv-in' ? 'in' : 'out';
            setTimeout(() => window.ivOpenMove?.({
                direction: dir,
                date,
                title: dir === 'in' ? 'Add to inventory' : 'Use from inventory',
            }), 260);
            return;
        }
        const target = $qs(`#activitiesList .date-group[data-date="${dayMenuDate}"] .${cls}`);
        // Defer so the sheet is closed before the next one opens.
        setTimeout(() => target?.click(), 260);
    });

    /* ---- A drawing or a map, kept with the day ---------------------------
     * Both used to be reachable only from inside the note editor, which made
     * them feel like formatting rather than like things the day has. They hang
     * off the day now and land in that day's note, so nothing new has to be
     * invented to store or show them. */
    /* ---- The camera, kept with the day ----------------------------------
     * A photo and a clip are the fastest notes anyone writes: you are already
     * standing in front of the thing. Both land the same way a drawing does —
     * as a note of their own, with a name and words, so the Gallery, the
     * global notes and the day all show it without anything new being
     * invented to hold it.
     *
     * One host serves both. The recorder partial writes whatever it captures
     * into a `.js-video-file` inside a host element, so borrowing that here
     * means the record button, the size limit and the preview are the ones
     * already used everywhere else. */
    let captureHost = null;
    function ensureCaptureHost() {
        if (captureHost) return captureHost;
        captureHost = document.createElement('span');
        captureHost.setAttribute('data-video-host', '');
        captureHost.style.display = 'none';
        captureHost.innerHTML = '<input type="file" class="js-video-file" accept="video/*">'
            + '<button type="button" class="js-video-record"></button>'
            + '<input type="file" class="js-photo-file" accept="image/*" capture="environment">';
        document.body.appendChild(captureHost);
        return captureHost;
    }

    /** Upload one file with a visible wait, then start a note carrying it. */
    /* A CAPTURE THAT SURVIVES HAVING NO SIGNAL.
     *
     * Online this is unchanged: upload the file, take the path the server
     * gives back, and open the note editor carrying it so the farmer can
     * title it. That round trip is the whole problem out in the field — with
     * no signal there IS no path, and this used to die on "Failed to fetch"
     * with the photo gone.
     *
     * So when nothing can be reached, the file and the day go to the outbox
     * as ONE errand against a door that does both (see noteCapture). Nothing
     * has to remember a server id that does not exist yet, and on the way
     * back in the note simply appears on its day. */
    async function keepCaptureForLater(dateKey, file, kind, suggested) {
        if (!window.aneeOffline?.on()) return false;
        const form = new FormData();
        form.append('kind', kind === 'image' ? 'image' : kind);
        form.append('noteDate', dateKey);
        form.append('title', suggested || '');
        form.append('file', file, file.name || (kind + '-capture'));
        await window.aneeOffline.enqueueForm(U.noteCapture(), form);
        window.aneeOffline.markDown?.();

        return true;
    }

    async function noteFromCapture(dateKey, file, url, field, kind, suggested) {
        const done = window.smBusy(kind === 'video' ? 'Uploading the video…' : 'Uploading the photo…');
        try {
            const form = new FormData();
            form.append(field, file);
            let res;
            try {
                res = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json' },
                    body: form,
                    credentials: 'same-origin',
                });
            } catch (_) {
                // Nothing answered. Keep the whole errand instead of losing it.
                if (await keepCaptureForLater(dateKey, file, kind, suggested)) {
                    done.close();
                    toast('Saved on this phone. It goes on ' + prettyDateFull(dateKey) + ' when you are back.');

                    return;
                }
                throw new Error('The connection dropped. Try again.');
            }
            const json = await res.json().catch(() => ({}));
            if (!json.success || !json.data?.path) throw new Error(json.message || 'Upload failed.');
            done.close();
            const entry = kind === 'video'
                ? { type: 'video', path: json.data.path, poster: json.data.poster, url: json.data.url, posterUrl: json.data.posterUrl }
                : { type: 'image', path: json.data.path, url: json.data.url };
            newInlineNoteWith(dateKey, [entry], suggested);
        } catch (err) {
            done.close();
            toast(err.message || 'Could not save that.', 'error');
        }
    }

    function captureDayPhoto(dateKey) {
        // The day-menu row is drawn only for a camera, but the Tools menu's
        // "Capture a photo" forwards to a hidden button — and the upload fires
        // long before the note editor's own gate would.
        if (!mayShoot()) return;
        dateKey = (dateKey || '').trim() || isoFromDate(new Date());
        const host = ensureCaptureHost();
        const input = host.querySelector('.js-photo-file');
        input.value = '';
        // Bound fresh each time: the date it belongs to changes per call, and
        // a stale listener would file the photo on the wrong day.
        input.onchange = () => {
            const f = input.files && input.files[0];
            input.value = '';
            if (!f) return;
            noteFromCapture(dateKey, f, U.noteImageUpload(), 'image', 'image', 'Photo');
        };
        input.click();
    }

    function recordDayVideo(dateKey) {
        if (!mayFilm()) return;   // twin of captureDayPhoto above
        dateKey = (dateKey || '').trim() || isoFromDate(new Date());
        const host = ensureCaptureHost();
        const input = host.querySelector('.js-video-file');
        input.value = '';
        // The shared recorder writes its result into this input. Listening for
        // that write is how a recording becomes a note without the recorder
        // needing to know anything about notes.
        input.onchange = () => {
            const f = input.files && input.files[0];
            input.value = '';
            if (!f) return;
            noteFromCapture(dateKey, f, U.noteVideoUpload(), 'video', 'video', 'Video');
        };
        host.querySelector('.js-video-record').click();
    }

    /* ---- The microphone, kept with the day -----------------------------
     * Tap the row and the pill at the bottom of the screen IS the recorder:
     * a red dot while it listens, tap to stop — then the clip uploads
     * through the notes' audio door and opens the note editor carrying it,
     * exactly the way a captured photo becomes a note. */
    let dayVoice = null;
    async function recordDayVoice(dateKey) {
        if (!maySpeak()) return;   // the microphone has its own switch
        if (dayVoice) return;   // one recording at a time
        dateKey = (dateKey || '').trim() || isoFromDate(new Date());
        if (!navigator.mediaDevices || !window.MediaRecorder) { toast('This browser cannot record audio.', 'error'); return; }
        let stream;
        try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
        catch (_) { toast('Microphone blocked. Allow it for this site.', 'error'); return; }
        const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'].find((t) => MediaRecorder.isTypeSupported(t)) || '';
        let rec;
        try { rec = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined); }
        catch (_) { rec = new MediaRecorder(stream); }
        const chunks = [];
        rec.ondataavailable = (ev) => { if (ev.data && ev.data.size) chunks.push(ev.data); };
        const pill = document.createElement('button');
        pill.type = 'button';
        pill.id = 'dayVoicePill';
        pill.innerHTML = '<span class="dv-dot"></span><span id="dayVoiceTime">0:00</span>&nbsp;· recording, tap to stop';
        document.body.appendChild(pill);
        const t0 = Date.now();
        const timer = setInterval(() => {
            const s = Math.floor((Date.now() - t0) / 1000);
            const el = $id('dayVoiceTime');
            if (el) el.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        }, 500);
        dayVoice = { rec, stream, pill, timer };
        pill.addEventListener('click', () => {
            const dv = dayVoice;
            if (!dv) return;
            dayVoice = null;
            clearInterval(dv.timer);
            dv.pill.remove();
            dv.rec.onstop = async () => {
                dv.stream.getTracks().forEach((t) => t.stop());
                const type = dv.rec.mimeType || 'audio/webm';
                const blob = new Blob(chunks, { type });
                if (!blob.size) { toast('Nothing was recorded.', 'error'); return; }
                // .weba, deliberately — see VOICE_ENDINGS above.
                const file = new File([blob], 'voice-note.' + (type.includes('mp4') ? 'm4a' : 'weba'), { type });
                const done = window.smBusy('Uploading the voice note…');
                try {
                    const fd = new FormData();
                    fd.append('audio', file);
                    const res = await api(`${SRV.u_noteAudioUpload}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body: fd });
                    done.close();
                    newInlineNoteWith(dateKey, [{ type: 'audio', path: res.data.path, url: res.data.url }], 'Voice note');
                } catch (err) {
                    // Nothing answered: the recording and the day it belongs
                    // to go to the outbox as one errand, the same road the
                    // camera takes. See keepCaptureForLater.
                    if (err.offline && await keepCaptureForLater(dateKey, file, 'audio', 'Voice note')) {
                        done.close();
                        toast('Saved on this phone. It goes on ' + prettyDateFull(dateKey) + ' when you are back.');

                        return;
                    }
                    done.close();
                    toast(err.message || 'Could not save the voice note.', 'error');
                }
            };
            try { dv.rec.stop(); } catch (_) { }
        });
        rec.start(250);
    }

    // Tools offers both for today, so the camera does not require first
    // finding today on a board that may be scrolled somewhere else.
    $id('captureTodayPhotoBtn')?.addEventListener('click', () => captureDayPhoto(isoFromDate(new Date())));
    $id('recordTodayVideoBtn')?.addEventListener('click', () => recordDayVideo(isoFromDate(new Date())));

    async function addDayDrawing(dateKey) {
        // Ask before the pad opens: the drawing is uploaded the moment it is
        // saved, and only the note it lands in was ever gated.
        // The Drawing pen alone opens this: the day note it lands in is where
        // the drawing is filed, not a second permission to hold. The save
        // agrees — see the inline-note.save rule in WorkerModuleAccess.
        if (!mayDraw()) return;
        if (typeof window.openDrawCanvas !== 'function') { toast('Drawing pad unavailable.', 'error'); return; }
        window.openDrawCanvas(async (dataUrl, objects) => {
            try {
                const res = await api(NOTES_DRAW_URL, { method: 'POST', body: { image: dataUrl } });
                const path = res && res.data && res.data.path;
                if (!path) throw new Error('Upload failed.');
                // The pad's two exits again: strokes come back only from "Save
                // as drawing", and only then can it be reopened and changed.
                const entry = objects
                    ? { type: 'drawing', path, url: res.data.url, strokes: objects }
                    : { type: 'image', path, url: res.data.url };
                // Its own note, with its own name and words — piling every
                // drawing of a day into one note left a single block nobody
                // could tell apart, and a wall of pictures under it.
                newInlineNoteWith(dateKey, [entry], objects ? 'Drawing' : 'Sketch');
            } catch (err) { toast(err.message || 'Could not add the drawing.', 'error'); }
        }, null, { editable: true });
    }

    let mapPickDate = null;
    async function openDayMapPick(dateKey) {
        if (!mayMap()) return;   // the Maps pen; the day note is where it is filed
        mapPickDate = dateKey;
        const list = $id('dayMapList');
        const link = $id('dayMapNew');
        if (link) link.setAttribute('href', MAPS_URL);
        if (list) list.innerHTML = '<p class="text-sm text-gray-400 py-2">Loading…</p>';
        openSheet('dayMapPickSheet');
        try {
            const res = await api(MAP_SAVES_URL);
            const saves = ((res.data && res.data.maps) || []).filter((s) => s.imagePath);
            if (!list) return;
            list.innerHTML = saves.length
                ? saves.map((s) => `<button type="button" class="w-full flex items-center gap-3 rounded-xl p-2 text-left hover:bg-gray-50" data-map="${s.id}">
                        <span class="w-14 h-11 rounded-lg bg-gray-100 overflow-hidden shrink-0">${s.imageUrl ? `<img src="${esc(s.imageUrl)}" alt="" class="w-full h-full object-cover">` : ''}</span>
                        <span class="min-w-0">
                            <span class="block font-semibold text-gray-800 text-sm truncate">${esc(s.title || 'Map')}</span>
                            <span class="block text-xs text-gray-400">${esc(s.by || '')} · ${esc(s.when || '')}</span>
                        </span>
                    </button>`).join('')
                : '<p class="text-sm text-gray-400 py-2">No saved maps yet. Draw and save one in Maps (Global and Quick Tools) to attach it here.</p>';
            list.querySelectorAll('[data-map]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const save = saves.find((s) => String(s.id) === btn.getAttribute('data-map'));
                    if (!save) return;
                    closeSheet('dayMapPickSheet');
                    // The same road a fresh drawing takes: the editor opens
                    // with the map already attached and asks for the note's
                    // name and words — instead of the map landing silently in
                    // the day note to be explained in a later edit.
                    const entry = {
                        type: 'map', path: save.imagePath, url: save.imageUrl,
                        mapUrl: save.url || (MAPS_URL + '?save=' + save.id),
                        // Which saved map this picture is: the day keeps it,
                        // and the season is linked to it on save.
                        saveId: save.id,
                    };
                    setTimeout(() => newInlineNoteWith(mapPickDate, [entry], save.title || 'Map'), 260);
                });
            });
        } catch (err) {
            if (list) list.innerHTML = '<p class="text-sm text-red-500 py-2">Could not load saved maps.</p>';
        }
    }

    /* ---- Income for one day ---------------------------------------------
     * The mirror of extra expenses: money the day brought in, for services a
     * farm sells alongside the crop. Entries already logged for that day are
     * listed inside the sheet, so a second one does not overwrite the first
     * and an existing one can be corrected. */
    let incomeDate = null, incomeRows = [];
    const peso = (n) => ((window.ANEE_REGION || {}).symbol || '₱') + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function paintIncomeList() {
        const box = $id('dayIncomeList');
        if (!box) return;
        if (!incomeRows.length) { box.innerHTML = ''; return; }
        const total = incomeRows.reduce((a, r) => a + Number(r.amount || 0), 0);
        box.innerHTML = '<p class="form-label mb-1">Already logged this day</p>'
            + incomeRows.map((r) => `
                <button type="button" class="w-full flex items-center gap-2 rounded-lg border border-gray-200 px-2.5 py-2 text-left hover:border-brand-400" data-income-edit="${r.id}">
                    <span class="grow min-w-0">
                        <span class="block text-sm font-bold text-gray-900 truncate">${esc(r.title || 'Income')}</span>
                        ${r.note ? `<span class="block text-xs text-gray-500 truncate">${esc(r.note)}</span>` : ''}
                    </span>
                    <span class="text-sm font-extrabold text-brand-700 shrink-0">${peso(r.amount)}</span>
                </button>`).join('')
            + `<p class="text-xs text-gray-500 pt-1">Total for the day: <b class="text-gray-800">${peso(total)}</b></p>`;
    }

    function resetIncomeForm() {
        $id('dayIncomeList')?.classList.remove('hidden');
        window.smTags?.clear($id('dayIncomeTagsMount'));
        $id('dayIncomeId').value = '';
        $id('dayIncomeAmount').value = '';
        $id('dayIncomeTitle').value = '';
        $id('dayIncomeNote').value = '';
        $id('dayIncomeDeleteBtn').classList.add('hidden');
        $id('dayIncomeSheetTitle').textContent = 'Add income';
    }

    /** Open the day's income sheet; with an id, on that entry. */
    async function openDayIncome(date, incomeId) {
        incomeDate = date;
        $id('dayIncomeDate').value = date;
        $id('dayIncomeForDate').textContent = prettyDateFull(date);
        resetIncomeForm();
        incomeRows = [];
        paintIncomeList();
        openSheet('dayIncomeSheet');
        // A mouse lands ready to type; a phone does not. The keyboard rising
        // with the sheet covers half of what you opened before you have read
        // it, so on touch the first tap is yours to make.
        if (!window.matchMedia('(pointer: coarse)').matches) {
            setTimeout(() => $id('dayIncomeAmount')?.focus({ preventScroll: true }), 340);
        }
        try {
            const res = await api(`${U.dayIncomeList()}&incomeDate=${encodeURIComponent(date)}`);
            incomeRows = res.data || [];
            paintIncomeList();
            // Asked for one entry in particular: fill the form with it, the
            // same way tapping it in the list below does.
            if (incomeId) {
                const r = incomeRows.find((x) => String(x.id) === String(incomeId));
                if (r) fillIncomeForm(r);
            }
        } catch (_) { /* an empty list is a fine starting point */ }
    }

    /** Put one entry into the sheet's fields, ready to be corrected. */
    function fillIncomeForm(r) {
        $id('dayIncomeId').value = r.id;
        window.smTags?.load($id('dayIncomeTagsMount'), 'income', r.id);
        $id('dayIncomeAmount').value = r.amount;
        $id('dayIncomeTitle').value = r.title || '';
        $id('dayIncomeNote').value = r.note || '';
        $id('dayIncomeDeleteBtn').classList.remove('hidden');
        $id('dayIncomeSheetTitle').textContent = 'Edit income';
        // Editing one entry is about that entry. The day's other entries are
        // a way IN to this form, not something to read while you are in it.
        $id('dayIncomeList')?.classList.add('hidden');
    }

    document.addEventListener('click', (e) => {
        const row = e.target.closest('[data-income-edit]');
        if (!row) return;
        const r = incomeRows.find((x) => String(x.id) === row.getAttribute('data-income-edit'));
        if (!r) return;
        fillIncomeForm(r);
    });

    $id('dayIncomeSaveBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const amount = parseFloat($id('dayIncomeAmount').value);
        if (!(amount >= 0)) { toast('Enter the amount first.', 'error'); return; }
        btn.disabled = true;
        try {
            const res = await api(U.dayIncomeSave(), { method: 'POST', body: {
                incomeId: $id('dayIncomeId').value || null,
                incomeDate: incomeDate,
                amount,
                title: $id('dayIncomeTitle').value.trim(),
                note: $id('dayIncomeNote').value.trim(),
                tags: window.smTags ? smTags.value($id('dayIncomeTagsMount')) : [],
            } });
            incomeRows = res.data || [];
            resetIncomeForm();
            paintIncomeList();
            renderDayIncome(incomeDate);
            // Saved is done: the sheet goes, the way the expense sheet's does.
            // It used to stay open on a form it had just emptied, which reads
            // as a save that did not take.
            closeSheet('dayIncomeSheet');
            toast(res.message || 'Income saved.');
        } catch (err) { toast(err.message, 'error'); }
        btn.disabled = false;
    });

    $id('dayIncomeDeleteBtn')?.addEventListener('click', async () => {
        if (!mayEditBoard()) return;
        const id = $id('dayIncomeId').value;
        if (!id) return;
        const ok = window.confirmAction
            ? await confirmAction({ title: 'Remove this income?', message: 'It will no longer count towards the day.', confirmText: 'Remove' })
            : confirm('Remove this income?');
        if (!ok) return;
        try {
            const res = await api(U.dayIncomeDelete(id), { method: 'DELETE', body: { incomeId: id } });
            incomeRows = res.data || [];
            resetIncomeForm();
            paintIncomeList();
            renderDayIncome(incomeDate);
            toast(res.message || 'Income removed.');
        } catch (err) { toast(err.message, 'error'); }
    });

    /* The day's own strip, under the expenses one, so a day that earned
       something says so without opening anything. */
    /* What each day earned, as last heard from the server.
     *
     * The expenses have had a local copy since the beginning; the income
     * strip asked every time it was drawn, which was fine while it was only
     * ever drawn into a day that was already on screen. The board rebuilds
     * its day groups from the cards after any reorder, and a strip drawn into
     * a group that is not attached yet is drawn into nothing — so a day's
     * income vanished the moment its cards were touched. A copy in hand can
     * be painted into the new group as it is built. */
    const DAY_INCOMES = {};

    function paintIncomeInto(host, date) {
        if (!host) return false;
        const cached = DAY_INCOMES[date];
        if (!cached) return false;
        paintIncomeCard(host, date, cached.rows, cached.total);
        return true;
    }

    /* Every day's income in ONE question, asked once as the board opens. Each day used to ask for itself: a season
     * of 150 days sent 150 requests before the farmer could do anything (2026-12-29). A day changed since then
     * still asks for itself through renderDayIncome. If the one question fails, the days ask on their own again. */
    let allIncomes = null;
    function loadAllIncomes() {
        return allIncomes || (allIncomes = api(U.dayIncomeList()).then((res) => {
            const by = {};
            (res.data || []).forEach((r) => { if (r.date) (by[r.date] = by[r.date] || []).push(r); });
            Object.keys(by).forEach((d) => {
                if (!DAY_INCOMES[d]) DAY_INCOMES[d] = { rows: by[d], total: by[d].reduce((t, r) => t + (Number(r.amount) || 0), 0) };
            });
            return true;
        }).catch(() => { allIncomes = null; return false; }));
    }
    async function drawDayIncome(date) {
        if (MONEY_HIDDEN || !date) return;
        if (!DAY_INCOMES[date]) {
            if (!await loadAllIncomes()) return renderDayIncome(date);
            if (!DAY_INCOMES[date]) DAY_INCOMES[date] = { rows: [], total: 0 };
        }
        paintIncomeInto($qs(`#activitiesList .day-income-block[data-date="${date}"]`), date);
    }

    async function renderDayIncome(date) {
        const host = $qs(`#activitiesList .day-income-block[data-date="${date}"]`);
        if (!host || MONEY_HIDDEN) return;
        try {
            const res = await api(`${U.dayIncomeList()}&incomeDate=${encodeURIComponent(date)}`);
            const rows = res.data || [];
            DAY_INCOMES[date] = { rows, total: res.total };
            paintIncomeCard(host, date, rows, res.total);
        } catch (_) { /* leave whatever is there */ }
    }

    function paintIncomeCard(host, date, rows, total) {
        if (!rows.length) { host.innerHTML = ''; host.hidden = true; return; }
        host.hidden = false;
        /* The same card the expenses draw, in the other direction.
         *
         * Money in was a row of tags and money out was a card with a head,
         * a total and a line per entry — two shapes for one idea, and the
         * lighter one read as a label rather than as something you could
         * open. The pencil and the cross open the same income sheet the
         * head's coin does. */
        // Draggable like the expenses: money in and money out are the
        // same kind of thing written in two colours, so a row landing on
        // the wrong day is fixed the same way in both.
        const grab = MAY_DRAG ? ' draggable="true"' : '';
        const lines = rows.map((r) => `<div class="dx-row" data-income-id="${r.id}" data-date="${esc(date)}"${grab} title="${esc(MAY_DRAG ? 'Drag to another day' : '')}">
            <span class="dx-amt">${peso(r.amount)}</span>
            <span class="dx-note">${r.title ? esc(r.title) : '<span style="opacity:.55">Income</span>'}${r.note ? ' \u00b7 ' + esc(r.note) : ''}</span>
            <span class="dx-actions">
                <button type="button" class="dx-btn dx-kebab${LOCK_EDIT_CLS}" data-dx-menu="income" data-dx-id="${r.id}" data-date="${esc(date)}"${LOCK_EDIT} title="${esc(editTitle('Income options'))}" aria-label="Income options">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg>
                </button>
            </span>
        </div>`).join('');
        host.innerHTML = `<div class="dx-card dx-card-in">
            <div class="dx-head"${DX_HEAD_DRAG}><span>\uD83D\uDCB0 Extra income</span><span class="dx-total">${peso(total)}</span>${DX_HEAD_GRIP}</div>
            <div class="dx-list">${lines}</div>
        </div>`;
    }
    window.renderDayIncome = renderDayIncome;
    window.drawDayIncome = drawDayIncome;

    /* ---- Saved weather for one day --------------------------------------
     * What the forecast said, as last written by a weather load. Read-only:
     * this is the record a report or the AI technician looks back at, so it
     * shows when it was captured rather than pretending to be live. */
    window.SAVED_WX_DATES = new Set(SRV.x_savedWeatherDates);
    // For a worker who may do nothing else, a stored reading is the one thing
    // the day menu still holds — so the set has to exist before the first
    // sweep decides which days keep their dots.
    syncDayKebabs();

    /* The drawn sky for a saved hour, and the emoji for one saved before the
     * code was being kept. Falling back rather than guessing: a row with no
     * code would come back from wxKeyFor as an overcast sky, and drawing
     * clouds over a record that plainly says "sunny" is worse than the emoji
     * it was filed with. */
    const hourArt = (h) => (h && h.code != null && window.wxSky && window.wxKeyFor)
        ? window.wxSky(window.wxKeyFor(h.code, !!h.night, h.temp), 34)
        : (h && h.emoji) || '';

    async function openSavedWeather(date) {
        const body = $id('savedWeatherBody');
        const title = $id('savedWeatherTitle');
        if (!body) return;
        if (title) title.textContent = 'Saved weather: ' + prettyDateFull(date);
        body.innerHTML = '<p class="text-sm text-gray-500 text-center py-6">Loading…</p>';
        openSheet('savedWeatherSheet');
        try {
            const res = await fetch(`${SRV.x_sm_weather_saved}?scheduleId=${SCHEDULE_ID}&date=${encodeURIComponent(date)}`,
                { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const json = await res.json();
            const entries = (json && json.data && json.data.entries) || [];
            if (!entries.length) {
                body.innerHTML = '<p class="text-sm text-gray-500 text-center py-6">Nothing saved for this day yet.</p>';
                return;
            }
            body.innerHTML = entries.map((e) => {
                const d = e.day || {};
                const hrs = e.hours || [];
                const rail = hrs.length ? `<div class="wx-hours scroll-chips mt-3">${hrs.map((h) => `
                        <div class="wx-hour" title="${esc(h.text || '')}">
                            <div class="wx-hour-time">${esc(h.hour || '')}</div>
                            <div class="wx-hour-emoji">${hourArt(h)}</div>
                            <div class="wx-hour-temp">${h.temp != null ? h.temp + '&deg;' : ''}</div>
                            <div class="wx-hour-pop ${(h.pop || 0) < 20 ? 'is-dry' : ''}">${h.pop != null ? '&#128167;' + h.pop + '%' : ''}</div>
                        </div>`).join('')}</div>`
                    : '<p class="wx-legend mt-2">No hourly weather was saved for this day.</p>';
                return `<div class="card mb-3"><div class="card-body">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-gray-900 text-sm">${esc(e.place || 'Location')}</p>
                            <p class="wx-legend">Captured ${esc(e.capturedAt || 'earlier')}</p>
                        </div>
                        <span class="text-3xl leading-none">${d.emoji || '&#9925;'}</span>
                    </div>
                    <div class="wx-verdict mt-3"><span class="wx-verdict-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3H6a2 2 0 00-2 2v14a2 2 0 002 2h12a2 2 0 002-2V5a2 2 0 00-2-2h-2M9 3h6v3H9V3zM8 12h8M8 16h5"/></svg></span><span class="wx-verdict-text">
                        ${esc(d.text || 'No reading')}${d.max != null ? `, high of <b>${d.max}&deg;</b>` : ''}${d.min != null ? `, low of <b>${d.min}&deg;</b>` : ''}.
                        ${d.pop != null ? `Chance of rain that day was <b>${d.pop}%</b>.` : 'The chance of rain was not saved.'}
                    </span></div>
                    ${rail}
                </div></div>`;
            }).join('');
        } catch (_) {
            body.innerHTML = '<p class="text-sm text-gray-500 text-center py-6">Could not load the saved reading.</p>';
        }
    }

    // Tapping the card body opens the editor — the primary action on a phone,
    // where aiming for a small pencil icon is awkward. Interactive bits and the
    // lot chips (used by the lot filter) keep their own behaviour.
    /* ---- Card accordion (phones) ----------------------------------------
     * Cards start folded to their head row so a day scans at a glance and a
     * drag has short distances to travel; a tap expands one in place. Which
     * cards are open persists per schedule, exactly like the day accordion.
     */
    const CARD_OPEN_KEY = 'cardOpen:' + SRV.SCHEDULE_ID;
    const CARD_OPEN = new Set((() => {
        try { return JSON.parse(localStorage.getItem(CARD_OPEN_KEY) || '[]'); } catch (_) { return []; }
    })());
    function saveCardOpen() {
        try { localStorage.setItem(CARD_OPEN_KEY, JSON.stringify([...CARD_OPEN])); } catch (_) { /* private mode */ }
    }
    /* Only a touch board folds, and the pointer does not change halfway
       through a session, so the question is asked once rather than on every
       mutation the board makes. */
    const CARDS_FOLD = window.matchMedia('(pointer: coarse)').matches;
    function applyCardCollapse() {
        if (!CARDS_FOLD) return;
        $qsa('#activitiesList .activity-card[data-id]').forEach(foldOne);
    }
    /* Only the cards that just arrived, once per frame.
     *
     * This ran a full pass over every card on the board for each batch of
     * records the observer delivered — synchronously, inside the callback,
     * touching every class list on the way. A drag across a long season did
     * that dozens of times a second, and the pass is itself a DOM write, so
     * the board was reading itself while it was still being written.
     *
     * The observer already knows which nodes appeared, and a card that was
     * on the board a moment ago is already folded the way the set says. So
     * the work is the arrivals, and there is at most one pass a frame. */
    const COLLAPSE_NEW = new Set();
    let COLLAPSE_PENDING = false;
    function foldOne(card) {
        card.classList.toggle('act-collapsed', !CARD_OPEN.has(card.getAttribute('data-id')));
    }
    function scheduleCardCollapse(records) {
        if (!CARDS_FOLD) return;
        for (const r of records) {
            for (const node of r.addedNodes) {
                if (node.nodeType !== 1) continue;
                if (node.matches?.('.activity-card[data-id]')) COLLAPSE_NEW.add(node);
                node.querySelectorAll?.('.activity-card[data-id]').forEach((c) => COLLAPSE_NEW.add(c));
            }
        }
        if (!COLLAPSE_NEW.size || COLLAPSE_PENDING) return;
        COLLAPSE_PENDING = true;
        requestAnimationFrame(() => {
            COLLAPSE_PENDING = false;
            // A card can be gone again by the time the frame runs.
            COLLAPSE_NEW.forEach((c) => { if (c.isConnected) foldOne(c); });
            COLLAPSE_NEW.clear();
        });
    }
    /* The board holds its breath for the length of a fold — see the
     * .is-folding rules. One timer, shared, so a run of quick taps does not
     * leave it paused or start a timer each time. */
    let FOLD_QUIET = null;
    function quietTheBoard(ms) {
        const list = $id('activitiesList');
        if (!list) return;
        list.classList.add('is-folding');
        clearTimeout(FOLD_QUIET);
        FOLD_QUIET = setTimeout(() => list.classList.remove('is-folding'), ms);
    }

    /* `persist` is how the two screens differ.
     *
     * CARD_OPEN is the phone's memory of which cards it left open, kept per
     * schedule and reapplied on every render. A mouse folding a card must not
     * write into it: the desktop board opens expanded and its folding is a
     * thing you do while reading, not a setting — and a fold made on a big
     * screen quietly deciding what the phone shows in the field is exactly
     * the cross-talk the old "no fold for a mouse" rule was avoiding. */
    function toggleCardExpand(card, persist = true) {
        const id = card.getAttribute('data-id');
        const opening = card.classList.contains('act-collapsed');
        if (persist) {
            if (opening) CARD_OPEN.add(id); else CARD_OPEN.delete(id);
            saveCardOpen();
        }

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            card.classList.toggle('act-collapsed', !opening);
            return;
        }
        /* The box slides between two measured heights, and the content
         * fades and rises into it while it does.
         *
         * The slide alone was measured, on a phone, finding nine or ten of
         * the twelve heights that device can draw in the time — near enough
         * every frame. Removing it (which was tried) left exactly one: a
         * jump. So it stays, and the fade rides along to cover the frames it
         * cannot afford. Height is measured to measured because the card's
         * children cannot be re-wrapped: the markup is rendered twice, in
         * Blade and in JS, and both copies would have to change in step
         * forever. */
        quietTheBoard(340);
        clearTimeout(card.__foldTimer);
        card.classList.remove('is-revealing', 'is-hiding');

        const from = card.getBoundingClientRect().height;
        card.classList.toggle('act-collapsed', !opening);
        const to = card.getBoundingClientRect().height;

        card.style.height = from + 'px';
        card.style.overflow = 'hidden';
        void card.offsetHeight;
        card.style.transition = 'height .28s cubic-bezier(.22,1,.36,1)';
        card.style.height = to + 'px';
        card.classList.add(opening ? 'is-revealing' : 'is-hiding');

        card.__foldTimer = setTimeout(() => {
            card.style.height = ''; card.style.overflow = ''; card.style.transition = '';
            card.classList.remove('is-revealing', 'is-hiding');
        }, 300);
    }
    // Re-rendered and freshly added cards fold according to the saved set —
    // without this every JS re-render came back fully expanded.
    if (document.getElementById('activitiesList') && CARDS_FOLD) {
        new MutationObserver(scheduleCardCollapse)
            .observe(document.getElementById('activitiesList'), { childList: true, subtree: true });
    }
    applyCardCollapse();

    /* Refresh. The page is rebuilt from the same address, so the season,
       the module and anything else the URL carries all survive; the browser
       keeps the scroll position on a reload, so the day being read comes
       back too. The spin is on the button rather than a toast, because the
       answer arrives as a new page and a toast would not live to be read. */
    $id('boardRefreshBtn')?.addEventListener('click', (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        btn.querySelector('svg')?.classList.add('animate-spin');
        window.location.reload();
    });

    // Long boards: one tap to either end.
    $id('actJumpTop')?.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    $id('actJumpBottom')?.addEventListener('click', () => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' }));

    // The floating + forwards to the real Add Activity button.
    // No add button, no FAB mirroring it: the FAB exists to reach a control
    // this worker does not have.
    if ($id('addActivityBtn')) $id('actFabAdd')?.addEventListener('click', () => $id('addActivityBtn')?.click());
    else $id('actFabAdd')?.remove();

    // Phones: one Versions button opens a sheet of the strip's chips. Rows
    // are rebuilt from the strip on every open, so renames, adds and the
    // current selection are always fresh; taps forward to the real chips.
    (() => {
        const btn = $id('versionsSheetBtn');
        if (!btn) return;
        function buildRows() {
            const list = $id('versionsSheetList');
            if (!list) return;
            list.innerHTML = '';
            $qsa('#versionStrip .version-chip').forEach((chip) => {
                const current = chip.classList.contains('is-selected');
                /* A row is two doors now, so it is a div holding two buttons
                 * rather than one button: the name switches to that version,
                 * the pencil opens its rename/duplicate/delete box. A button
                 * inside a button is not a thing HTML will parse. */
                const row = document.createElement('div');
                row.className = 'version-sheet-row' + (current ? ' is-current' : '');

                const pick = document.createElement('button');
                pick.type = 'button';
                pick.className = 'vsr-pick';
                const name = document.createElement('span');
                name.className = 'vsr-name';
                name.textContent = (chip.dataset.isOriginal === '1' ? '★ ' : '') + (chip.dataset.versionName || chip.textContent.trim());
                pick.appendChild(name);
                if (current) {
                    const now = document.createElement('span');
                    now.className = 'vsr-now';
                    now.textContent = 'current';
                    pick.appendChild(now);
                }
                pick.addEventListener('click', () => { closeSheet('versionsSheet'); setTimeout(() => chip.click(), 240); });
                row.appendChild(pick);

                // Editing is the owner's, like adding: the box it opens can
                // rename and delete a plan's whole timeline.
                if (!IS_WORKER) {
                    const edit = document.createElement('button');
                    edit.type = 'button';
                    edit.className = 'vsr-edit' + LOCK_EDIT_CLS;
                    edit.disabled = !CAN_EDIT;
                    edit.title = editTitle('Rename, duplicate or delete this version');
                    edit.setAttribute('aria-label', 'Edit ' + (chip.dataset.versionName || 'this version'));
                    edit.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>';
                    edit.addEventListener('click', () => {
                        closeSheet('versionsSheet');
                        setTimeout(() => openManageVersion(chip), 240);
                    });
                    row.appendChild(edit);
                }
                list.appendChild(row);
            });
            // Starting a second plan is the owner's call, so a worker is not
            // offered the row at all — the chip it forwards to is not rendered
            // for them either.
            if (IS_WORKER) return;
            const add = document.createElement('button');
            add.type = 'button';
            // It forwards to #addVersionBtn, which the lock sweep disables — a
            // disabled button's .click() does nothing at all, so the row would
            // just swallow the tap. Grey it here and let it say why.
            add.className = 'version-sheet-row vsr-add' + LOCK_EDIT_CLS;
            add.disabled = !CAN_EDIT;
            add.title = editTitle('Add a new version');
            add.textContent = '+ Add a new version';
            add.addEventListener('click', () => { closeSheet('versionsSheet'); setTimeout(() => $id('addVersionBtn')?.click(), 240); });
            list.appendChild(add);
        }
        btn.addEventListener('click', () => { buildRows(); openSheet('versionsSheet'); });
    })();

    // The buttons only earn their place once the header bar (versions +
    // Today) has scrolled off screen — while it shows, they stay hidden.
    // The same page runs inside the Collab Room iframe, so both get it.
    (() => {
        const jumps = document.querySelector('.act-jumps');
        // The ROW, not the chip strip: closest() starts at the element itself,
        // and the strip is display:none on phones (folded behind the Versions
        // button) — a hidden element never intersects, so the stack showed
        // permanently. The row is always laid out, so it reports honestly.
        const bar = $id('actHeaderBar');
        if (!jumps || !bar || !('IntersectionObserver' in window)) return;
        jumps.classList.add('bar-visible');
        new IntersectionObserver(([e]) => {
            jumps.classList.toggle('bar-visible', e.isIntersecting);
        }, { threshold: 0 }).observe(bar);
    })();

    // Tools → Contract All: every card folded, every day folded, both saved.
    $id('contractAllBtn')?.addEventListener('click', () => {
        CARD_OPEN.clear(); saveCardOpen(); applyCardCollapse();
        $qsa('#activitiesList .date-group').forEach((g) => g.classList.add('is-folded'));
        OPEN_DAYS.clear(); saveOpenDays();
        if (window.toast) toast('Everything folded up.');
    });

    document.addEventListener('click', (e) => {
        if (e.target.closest('button, a, input, textarea, select, label, .item-tag')) return;
        if (e.target.closest('[data-lightbox] img')) return;   // image clicks open the lightbox
        // A tap on a clip is a tap on its own controls — play, scrub, mute —
        // and must not also fold the card away underneath the finger.
        if (e.target.closest('[data-lightbox] video')) return;
        const card = e.target.closest('#activitiesList .activity-card[data-id]');
        if (!card) return;
        /* THE CHEVRON IS THE FOLD, WHERE THERE IS A MOUSE.
         *
         * It can only ever be the target on that screen: a phone gives the
         * whole card body to the fold and leaves this chip transparent to
         * pointers, so `closest` finds nothing there and the body handling
         * below runs untouched. Not persisted — see toggleCardExpand. */
        if (e.target.closest('.act-fold-chip')) {
            toggleCardExpand(card, false);

            return;
        }
        // A drag that just ended never reaches here: the touch-drag system
        // swallows its trailing click at capture phase (see swallowNextClick).
        // On a phone a tap folds the card open or shut — the accordion IS the
        // read view, so this applies to done cards too. Editing and the done
        // note stay a deliberate action away (kebab / desktop click).
        if (window.matchMedia('(pointer: coarse)').matches) {
            toggleCardExpand(card);
            return;
        }
        // A viewer on a mouse gets nothing here, deliberately. Folding was the
        // obvious thing to give them, but the fold only exists on coarse
        // pointers: .act-collapsed is styled inside the phone media query and
        // applyCardCollapse returns early on a mouse, so the click would have
        // looked broken — and it would still have written the phone's fold
        // state for this schedule from a screen that never shows a fold. The
        // desktop card is already showing what the accordion would reveal, so
        // there is nothing to open and the body is simply not a control.
        if (!CAN_EDIT) return;
        // A done card is locked: its body is not a door to the edit sheet.
        if (card.getAttribute('data-is-done') === '1') return;
        openEditActivitySheet(card.getAttribute('data-id'));
    });

    // Swap a clicked icon button for a spinner until its async work settles.
    // Doubles as a double-click guard via data-busy.
    function spinBtn(btn) {
        if (!btn || btn.dataset.busy) return null;
        btn.dataset.busy = '1';
        const prev = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = SVG.spinner;
        return () => { btn.innerHTML = prev; btn.disabled = false; delete btn.dataset.busy; };
    }

    /* ---- Done checkbox: lock a finished activity ---- */
    function setDoneMeta(card, done) {
        card.setAttribute('data-is-done', done ? 1 : 0);
        card.setAttribute('draggable', (done || !MAY_DRAG) ? 'false' : 'true');
        const check = $qs('.done-check', card);
        if (check) {
            check.classList.toggle('is-checked', done);
            check.setAttribute('aria-pressed', done ? 'true' : 'false');
            // editTitle, not the plain label: the tick is still locked for a
            // viewer, and overwriting the title left it locked without saying
            // why — which is the one thing the title was there to do.
            check.title = editTitle(done ? 'Mark as not done (unlocks editing)' : 'Mark this activity as done');
        }
    }

    function applyDoneState(card, done) {
        setDoneMeta(card, done);
        card.classList.toggle('is-done', done);
        // The .done-hide CSS drops the action buttons off the card's
        // is-done class.
    }

    // Interactive check/uncheck: fade the action buttons out when a card is
    // done (the .done-hide CSS does the display swap), pop them back in when
    // it is unchecked.
    // The lock metadata flips immediately so a mid-animation drag can't start.
    function animateDoneSwap(card, done) {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            applyDoneState(card, done);
            return;
        }
        if (card.__doneSwapTimer) { clearTimeout(card.__doneSwapTimer); card.__doneSwapTimer = null; }
        setDoneMeta(card, done);
        const out = done ? $qsa('.done-hide', card).filter((el) => el.offsetParent !== null) : [];
        out.forEach((el) => {
            el.style.transition = 'opacity .18s cubic-bezier(.22,1,.36,1), transform .18s cubic-bezier(.22,1,.36,1)';
            el.style.opacity = '0';
            el.style.transform = 'scale(.7)';
        });
        card.__doneSwapTimer = setTimeout(() => {
            card.__doneSwapTimer = null;
            card.classList.toggle('is-done', done);
            out.forEach((el) => { el.style.transition = ''; el.style.opacity = ''; el.style.transform = ''; });
            if (!done) $qsa('.done-hide', card).forEach((el) => {
                el.classList.remove('btn-pop-in');
                void el.offsetWidth;
                el.classList.add('btn-pop-in');
                el.addEventListener('animationend', () => el.classList.remove('btn-pop-in'), { once: true });
            });
        }, out.length ? 180 : 0);
    }

    /* The mirror holds copies of the cards; a tick taken there finds the
       board's card by id, so the copy that was tapped kept its old face and
       an untick looked like it had done nothing. Every paint reaches both. */
    const mirrorTwin = (id) => $qs(`#mirrorBody .activity-card[data-id="${id}"]`);
    async function toggleActivityDone(id) {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        if (!card) return;
        const wantDone = card.getAttribute('data-is-done') !== '1';
        animateDoneSwap(card, wantDone);   // optimistic; revert on failure
        const twin = mirrorTwin(id);
        if (twin) animateDoneSwap(twin, wantDone);
        try {
            /* Queued rather than lost when the line is down.
             *
             * This used to decide by navigator.onLine, which answers true for
             * a phone attached to a router with nothing behind it - so the
             * tick was thrown away with a red toast and never reached the
             * outbox. offlineWrite tries first and queues only when nothing
             * could be reached, which is the only honest test.
             *
             * The queued form is a SET (?to=), not a toggle, so replaying it
             * cannot flip the answer the farmer actually chose; and the key
             * collapses repeat taps on one card down to the last one. */
            const r = await apiQ(
                U.toggleDone(id) + '&to=' + (wantDone ? 1 : 0),
                { method: 'POST' },
                'Tick: ' + (wantDone ? 'done' : 'not done'),
                'done:' + id,
            );
            toast(r.message || 'Saved.');
        } catch (err) {
            toast(err.message, 'error');
            const cardNow = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
            if (cardNow) animateDoneSwap(cardNow, !wantDone);
            const twinNow = mirrorTwin(id);
            if (twinNow) animateDoneSwap(twinNow, !wantDone);
        }
    }

    /* A row that cannot work out here says so before it is tapped.
     *
     * Dimmed and marked rather than removed: a menu that changes shape when
     * the signal drops makes the farmer hunt for something they know was
     * there, and the tap still explains itself. Painted each time the sheet
     * opens, because the line can come and go between two taps. */
    function paintMenuForTheLine(sheet) {
        if (!sheet) return;
        const down = !!window.aneeOffline?.isDown?.();
        sheet.querySelectorAll('[data-needs-line]').forEach((b) => {
            b.classList.toggle('needs-line', down);
            if (down) b.setAttribute('title', 'Needs a connection');
            else if (b.getAttribute('title') === 'Needs a connection') b.removeAttribute('title');
        });
    }

    // Card + timeline click delegation.
    document.addEventListener('click', (e) => {
        const doneCheck = e.target.closest('.done-check');
        if (doneCheck) {
            if (!doneCheck.dataset.busy) {
                doneCheck.dataset.busy = '1';
                toggleActivityDone(doneCheck.getAttribute('data-id')).finally(() => delete doneCheck.dataset.busy);
            }
            return;
        }
        const editBtn = e.target.closest('.edit-activity-btn');
        if (editBtn) {
            const done = spinBtn(editBtn);
            if (done) openEditActivitySheet(editBtn.getAttribute('data-id')).finally(done);
            return;
        }
        const dupBtn = e.target.closest('.duplicate-activity-btn');
        if (dupBtn) {
            const done = spinBtn(dupBtn);
            if (done) duplicateActivity(dupBtn.getAttribute('data-id'), dupBtn.getAttribute('data-name') || 'activity').finally(done);
            return;
        }
        const draftBtn = e.target.closest('.to-draft-activity-btn');
        if (draftBtn) {
            moveActivityToDrafts(draftBtn.getAttribute('data-id'), draftBtn.getAttribute('data-name') || 'activity');
            return;
        }
        const delBtn = e.target.closest('.delete-activity-btn');
        if (delBtn) {
            deleteActivity(delBtn.getAttribute('data-id'), delBtn.getAttribute('data-name') || 'activity');
            return;
        }
        const hideBtn = e.target.closest('.hide-activity-toggle');
        if (hideBtn) {
            const done = spinBtn(hideBtn);
            if (done) Promise.resolve(toggleActivityHidden(hideBtn.getAttribute('data-id'))).finally(done);
            return;
        }
        const starBtn = e.target.closest('[data-star-btn]');
        if (starBtn) {
            openStarSheet(starBtn);
            return;
        }
        const menuBtn = e.target.closest('.card-menu-btn');
        if (menuBtn) {
            CARD_MENU = { id: menuBtn.getAttribute('data-id'), name: menuBtn.getAttribute('data-name') || 'Activity' };
            $id('cardMenuTitle').textContent = CARD_MENU.name;
            paintMenuForTheLine($id('cardMenuSheet'));
            // A done activity is locked: the rows that would change it wear
            // the lock in the menu, and a tap on one explains itself.
            const doneNow = $qs(`#activitiesList .activity-card[data-id="${CARD_MENU.id}"]`)?.getAttribute('data-is-done') === '1';
            $id('cardMenuSheet')?.classList.toggle('is-done-locked', doneNow);
            openSheet('cardMenuSheet');
            return;
        }
        const tagBtn = e.target.closest('.tag-activity-btn');
        if (tagBtn) {
            openActivityTagSheet(parseInt(tagBtn.getAttribute('data-id'), 10), tagBtn.getAttribute('data-name') || '');
            return;
        }
        const menuAction = e.target.closest('[data-card-menu-action]');
        if (menuAction && CARD_MENU.id) {
            const action = menuAction.getAttribute('data-card-menu-action');
            const { id, name } = CARD_MENU;
            closeSheet('cardMenuSheet');
            // Mobile path: the sheet is gone, so the card's kebab icon spins
            // while the editor/duplicate fetch is in flight.
            const kebab = $qs(`#activitiesList .activity-card[data-id="${id}"] .card-menu-btn`);
            const cardIsDone = $qs(`#activitiesList .activity-card[data-id="${id}"]`)?.getAttribute('data-is-done') === '1';
            if (cardIsDone && (action === 'edit' || action === 'move' || action === 'draft')) {
                window.noticeSheet?.({
                    title: 'This activity is done',
                    message: action === 'draft'
                        ? 'A done activity stays on its day and cannot go to drafts. Untick Done first.'
                        : 'A done activity is locked so it is not changed by mistake. Untick Done first, then edit or move it.',
                });
                return;
            }
            /* Three of these rows are a QUESTION for the server rather than a
               change to keep: what has been on this ground, who to email, and
               which drawings and maps exist to tag. Out of signal they used
               to run anyway and land on a raw "Failed to fetch". */
            const needs = menuAction.getAttribute('data-needs-line');
            if (needs && window.aneeOffline?.isDown?.()) {
                window.aneeOffline.sayLocked(needs);

                return;
            }
            if (action === 'edit') { const done = spinBtn(kebab); openEditActivitySheet(id).finally(() => done && done()); }
            else if (action === 'duplicate') { const done = spinBtn(kebab); duplicateActivity(id, name).finally(() => done && done()); }
            else if (action === 'email') openEmailWho({ activityId: id, name });
            else if (action === 'image') setTimeout(() => saveAsImage({ id }), 220);
            else if (action === 'advanced') openAdvancedInfo(id, name);
            else if (action === 'tag') openActivityTagSheet(id, name);
            else if (action === 'draft') moveActivityToDrafts(id, name);
            else if (action === 'delete') deleteActivity(id, name);
            // 'hide' left the menu (2026-08): the card's eye toggle is the one
            // way to hide from presentations now; the endpoint itself stays.
            else if (action === 'move') openMoveSheet(id, name);
            return;
        }
    });


    /* ================================================================
     * SENDING A DAY, OR ONE JOB, TO THE PEOPLE WHO HAVE TO DO IT
     *
     * One sheet for both. The audience comes from the server rather than off
     * the board, because the board only knows the workers it happens to have
     * drawn — a day with two cards on it does not know about the other nine
     * people on the season.
     *
     * A worker with no address is drawn and locked. Leaving them out invites
     * "why is Nena missing"; showing them greyed out with the reason on the
     * row answers it, and says what to go and fix.
     * ================================================================ */
    let EMAIL_WHO = null;   // { date } | { activityId, name }
    let EW_TICKET = 0;      // the latest open; an older answer arriving late is dropped
    let EW_EXTRA = [];      // typed addresses, lower-case, in the order they were added
    let EW_MAX = 10;        // the server says; this is only the first guess
    let EW_NOTHING = false; // a day with nothing on it has nothing to send
    /* A working address, not a lawyer's one: something@somewhere.tld with no
     * spaces or brackets. The server checks again with PHP's own validator. */
    const EW_RE = /^[^\s@<>(),;:"\[\]\\]+@[^\s@<>(),;:"\[\]\\]+\.[^\s@<>(),;:"\[\]\\.]{2,}$/;

    /* Who this will reach, said in the footer, and whether Send may be
     * pressed. A typed address that is already a ticked worker's counts once,
     * which is also what the server does. */
    function ewTally() {
        const boxes = $qsa('#emailWhoList input[type=checkbox]:not(:disabled)');
        const picked = boxes.filter((b) => b.checked);
        const inbox = new Set(picked.map((b) => (b.dataset.email || '').toLowerCase()));
        const extra = EW_EXTRA.filter((a) => !inbox.has(a)).length;

        const all = $id('emailWhoAll');
        if (all) {
            all.classList.toggle('is-gone', boxes.length < 2);
            all.textContent = boxes.length && picked.length === boxes.length ? 'Select none' : 'Select all';
        }

        const bits = [];
        if (picked.length) bits.push('<b>' + picked.length + (picked.length === 1 ? ' worker' : ' workers') + '</b>');
        if (extra) bits.push('<b>' + extra + (extra === 1 ? ' other address' : ' other addresses') + '</b>');
        // Text still in the box counts as meant: Send chips it first.
        const input = $id('emailWhoExtraInput');
        const pending = !!(input?.value || '').trim();
        if (input) input.placeholder = !EW_EXTRA.length ? 'name@example.com' : (EW_EXTRA.length >= EW_MAX ? '' : 'Add another');

        const tally = $id('emailWhoTally');
        if (tally) {
            tally.innerHTML = bits.length ? 'Going to ' + bits.join(' and ')
                : (pending ? 'Going to <b>the address you typed</b>' : 'Nobody chosen yet');
        }
        const send = $id('emailWhoSend');
        if (send && !send.dataset.busy) send.disabled = EW_NOTHING || (!bits.length && !pending);
    }

    function ewSay(text, bad) {
        const say = $id('emailWhoExtraSay');
        if (!say) return;
        say.textContent = text || ('Type or paste, then press Enter. Up to ' + EW_MAX + '.');
        say.classList.toggle('is-bad', !!bad);
        $id('emailWhoChips')?.classList.toggle('is-bad', !!bad);
    }

    function ewChip(addr) {
        const chip = document.createElement('span');
        chip.className = 'ew-chip';
        chip.dataset.addr = addr;
        chip.innerHTML = '<span title="' + esc(addr) + '">' + esc(addr) + '</span>'
            + '<button type="button" aria-label="Remove ' + esc(addr) + '">&times;</button>';
        return chip;
    }

    /* Turn typed or pasted text into chips. Whatever cannot become one (not
     * an address, or one too many) is put back in the box with the reason
     * under it, so nothing the owner typed silently disappears. Returns true
     * when the box ended up empty. */
    function ewCommit(text) {
        const input = $id('emailWhoExtraInput');
        const wrap = $id('emailWhoChips');
        if (!input || !wrap) return true;
        const tokens = String(text || '')
            .replace(/[^<>]*<([^<>]+)>/g, ' $1 ')      // "Nena <nena@farm.ph>" → the address
            .replace(/mailto:/gi, ' ')
            .split(/[\s,;]+/)
            .map((s) => s.replace(/^['"(]+|['").]+$/g, '').toLowerCase())
            .filter(Boolean);

        const left = [];
        let why = '';
        tokens.forEach((addr) => {
            if (!EW_RE.test(addr) || addr.length > 190) {
                left.push(addr);
                why = why || ('“' + addr + '” is not an email address.');
                return;
            }
            if (EW_EXTRA.includes(addr)) {
                // Already there: point at it rather than adding a twin.
                const twin = wrap.querySelector('.ew-chip[data-addr="' + CSS.escape(addr) + '"]');
                if (twin) { twin.classList.remove('is-flash'); void twin.offsetWidth; twin.classList.add('is-flash'); }
                return;
            }
            if (EW_EXTRA.length >= EW_MAX) {
                left.push(addr);
                why = why || ('Up to ' + EW_MAX + ' other addresses at a time.');
                return;
            }
            EW_EXTRA.push(addr);
            wrap.insertBefore(ewChip(addr), input);
        });

        input.value = left.join(', ');
        ewSay(why, !!why);
        ewTally();
        return !left.length;
    }

    function ewRemove(chip) {
        if (!chip || chip.classList.contains('is-leaving')) return;
        EW_EXTRA = EW_EXTRA.filter((a) => a !== chip.dataset.addr);
        ewSay('', false);
        ewTally();
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) { chip.remove(); return; }
        // Pin the width it has so the collapse has somewhere to start from.
        chip.style.maxWidth = chip.getBoundingClientRect().width + 'px';
        void chip.offsetWidth;
        chip.classList.add('is-leaving');
        chip.style.maxWidth = '';
        let gone = false;
        const done = () => { if (!gone) { gone = true; chip.remove(); } };
        chip.addEventListener('transitionend', done, { once: true });
        setTimeout(done, 360);
    }

    (function wireEmailChips() {
        const input = $id('emailWhoExtraInput');
        const wrap = $id('emailWhoChips');
        if (!input || !wrap) return;

        wrap.addEventListener('click', (e) => {
            const x = e.target.closest('.ew-chip button');
            if (x) { ewRemove(x.closest('.ew-chip')); input.focus(); return; }
            if (e.target === wrap) input.focus();
        });

        input.addEventListener('keydown', (e) => {
            if (e.isComposing) return;
            const v = input.value.trim();
            if (e.key === 'Enter' || e.key === ',' || e.key === ';' || e.key === ' ') {
                e.preventDefault();
                if (v) ewCommit(v);
            } else if (e.key === 'Tab' && v) {
                if (!ewCommit(v)) e.preventDefault();
            } else if (e.key === 'Backspace' && !input.value) {
                const last = wrap.querySelectorAll('.ew-chip:not(.is-leaving)');
                if (last.length) { e.preventDefault(); ewRemove(last[last.length - 1]); }
            }
        });

        // A phone keyboard often sends no usable key code: watch the text
        // itself, and cut at the last separator it contains.
        input.addEventListener('input', () => {
            const v = input.value;
            if ($id('emailWhoChips').classList.contains('is-bad')) ewSay('', false);
            const cut = Math.max(v.lastIndexOf(','), v.lastIndexOf(';'), v.lastIndexOf(' '));
            if (cut > 0) {
                const head = v.slice(0, cut);
                const tail = v.slice(cut + 1);
                const clean = ewCommit(head);
                // ewCommit has put back what could not be chipped; add the
                // unfinished word after it, and no separator when there is none.
                input.value = clean ? tail : (tail ? input.value + ', ' + tail : input.value);
            }
            ewTally();
        });

        // Full: typing more would only pile up in the box. Say why, where the
        // eye is, and keep deleting (and the chips' x) working.
        input.addEventListener('beforeinput', (e) => {
            if (EW_EXTRA.length < EW_MAX || !/^insert/.test(e.inputType || '') || e.inputType === 'insertFromPaste') return;
            e.preventDefault();
            ewSay('Up to ' + EW_MAX + ' other addresses at a time. Remove one to add another.', true);
            $id('emailWhoExtraSay')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });

        input.addEventListener('paste', (e) => {
            const text = (e.clipboardData || window.clipboardData)?.getData('text');
            if (!text) return;
            e.preventDefault();
            ewCommit(input.value + ' ' + text);
        });

        input.addEventListener('blur', () => { if (input.value.trim()) ewCommit(input.value); });

        $id('emailWhoList')?.addEventListener('change', (e) => {
            if (e.target.matches('input[type=checkbox]')) ewTally();
        });

        const msg = $id('emailWhoMsg');
        msg?.addEventListener('input', () => {
            const n = msg.value.length;
            const out = $id('emailWhoMsgCount');
            if (out) out.textContent = String(n);
            out?.parentElement.classList.toggle('is-near', n > 900);
        });
    })();

    async function openEmailWho(about) {
        EMAIL_WHO = about;
        const ticket = ++EW_TICKET;
        const list = $id('emailWhoList');
        const title = $id('emailWhoTitle');
        const what = $id('emailWhoWhat');
        const when = $id('emailWhoWhen');
        const note = $id('emailWhoNote');
        if (!list) return;

        // A fresh sheet every time: no chips, no note, nobody ticked.
        EW_EXTRA = [];
        EW_NOTHING = false;
        $qsa('#emailWhoChips .ew-chip').forEach((c) => c.remove());
        $id('emailWhoExtraInput').value = '';
        $id('emailWhoMsg').value = '';
        $id('emailWhoMsgCount').textContent = '0';
        $id('emailWhoMsgCount').parentElement.classList.remove('is-near');
        ewSay('', false);

        title.textContent = about.activityId ? 'Email this activity' : 'Email this day';
        what.textContent = about.activityId ? (about.name || 'This activity') : 'The work for this day';
        when.textContent = about.activityId ? '' : (about.date || '');
        note.textContent = '';
        list.innerHTML = '<p class="ew-loading">Loading…</p>';
        ewTally();
        openSheet('emailWhoSheet');

        const qs = new URLSearchParams({ scheduleId: String(SCHEDULE_ID) });
        if (about.activityId) qs.set('activityId', String(about.activityId));
        else qs.set('date', about.date);

        try {
            const d = (await api(SRV.x_sm_email_audience + '?' + qs.toString())).data || {};
            if (ticket !== EW_TICKET) return;
            const rows = d.workers || [];
            if (d.maxExtra) EW_MAX = d.maxExtra;
            ewSay('', false);

            if (about.activityId) {
                what.textContent = d.title || about.name || 'This activity';
                when.textContent = d.dateLabel || 'No date set yet';
            } else {
                const n = Number(d.count || 0);
                EW_NOTHING = !n;
                what.textContent = n
                    ? "The day's work · " + n + (n === 1 ? ' activity' : ' activities')
                    : 'Nothing planned on this day yet';
                when.textContent = d.dateLabel || about.date || '';
            }

            if (!rows.length) {
                const one = !!about.activityId;
                list.innerHTML = '<div class="ew-empty"><span class="ew-empty-ico" aria-hidden="true">👷</span><span>'
                    + '<b>' + (one ? 'Nobody is on this job yet' : 'This season has no workers yet') + '</b>'
                    + '<i>' + (one
                        ? 'Type an email below, or add a worker to the activity first.'
                        : 'Type an email below, or add workers in the Workers module.')
                    + '</i></span></div>';
                ewTally();
                return;
            }

            list.innerHTML = rows.map((w) => {
                const off = !w.reachable;
                return '<label class="ew-row' + (off ? ' is-off' : '') + '">'
                    + '<input type="checkbox" class="form-checkbox" value="' + w.id + '"'
                    + ' data-email="' + esc(w.email || '') + '"'
                    + (off ? ' disabled' : '') + '>'
                    + '<span class="ew-who"><b>' + esc(w.name) + '</b>'
                    + '<i>' + (off ? 'No email on file' : esc(w.email)) + '</i></span>'
                    + (off ? '<span class="ew-lock" title="Add an email to this worker in the Workers module">🔒</span>' : '')
                    + '</label>';
            }).join('');

            const off = rows.filter((w) => !w.reachable).length;
            note.textContent = off
                ? off + (off === 1 ? ' worker has' : ' workers have') + ' no email yet. Add one in the Workers module to send to them.'
                : '';
            ewTally();
        } catch (_) {
            if (ticket !== EW_TICKET) return;
            list.innerHTML = '<p class="ew-loading" style="color:#dc2626">Could not load the list just now.</p>';
        }
    }

    $id('emailWhoAll')?.addEventListener('click', () => {
        const boxes = $qsa('#emailWhoList input[type=checkbox]:not(:disabled)');
        const turnOn = boxes.some((b) => !b.checked);
        boxes.forEach((b) => { b.checked = turnOn; });
        ewTally();
    });

    $id('emailWhoSend')?.addEventListener('click', async (e) => {
        if (!EMAIL_WHO) return;
        // Whatever is still sitting in the box is meant: chip it first, and
        // stop if any of it is not an address.
        const input = $id('emailWhoExtraInput');
        if (input && input.value.trim() && !ewCommit(input.value)) {
            // The reason sits under the box, which on a phone is off screen
            // by now: say it here as well, and bring the box back to view.
            toast($id('emailWhoExtraSay')?.textContent || 'Check the addresses you typed.', 'error');
            input.scrollIntoView({ block: 'center', behavior: 'smooth' });
            input.focus({ preventScroll: true });
            return;
        }
        const ids = $qsa('#emailWhoList input[type=checkbox]:checked').map((b) => parseInt(b.value, 10));
        if (!ids.length && !EW_EXTRA.length) { toast('Choose a worker, or type an email address.', 'error'); return; }

        const btn = e.currentTarget;
        const was = btn.textContent;
        btn.dataset.busy = '1';
        btn.disabled = true;
        btn.textContent = 'Sending…';
        try {
            const url = EMAIL_WHO.activityId ? SRV.x_sm_email_activity : SRV.x_sm_email_day;
            const common = { scheduleId: SCHEDULE_ID, workerIds: ids, emails: EW_EXTRA.slice(), message: ($id('emailWhoMsg')?.value || '').trim() };
            const body = EMAIL_WHO.activityId
                ? { ...common, activityId: EMAIL_WHO.activityId }
                : { ...common, date: EMAIL_WHO.date };
            /* Through api(), like every other write on this board.
             *
             * This was a hand-rolled fetch reading a CSRF constant that does
             * not exist in this file — nothing was ever sent, and what came
             * back was a ReferenceError wearing the send button's error toast.
             * api() carries the token, names an expired session for what it
             * is, and throws with the server's own message. */
            const d = await api(url, { method: 'POST', body });
            closeSheet('emailWhoSheet');
            toast(d.message || 'Sent.');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            delete btn.dataset.busy;
            btn.textContent = was;
            ewTally();
        }
    });

    /* ---- Move an activity: by date, or by the count the lot keeps -------
     * Moving is the same question the add sheet asks — "when?" — so it is
     * asked the same way, including the day-number lens. A grower planning in
     * DAS had to convert to a calendar date in their head before they could
     * answer, which is exactly the arithmetic this app exists to do. */
    let MOVE_MODE = 'date';        // 'date' | 'das'
    let MOVE_COUNTER = 'DAS';      // which count the number is in

    /** The lots this move can be counted against: they need an anchor. */
    function moveAnchorLots() {
        return Object.keys(LOT_DAY_ZERO_DATES).map(Number).filter((id) => LOT_DAY_ZERO_DATES[id]);
    }

    /** Which counts the chosen lot keeps, in the order they run. */
    function moveCountersFor(lotId) {
        const mode = lotDayType(lotId);
        // A standing orchard keeps none of the field counters: nothing was
        // sown or planted this season, so the only thing to count from is the
        // day the plan started watching it.
        if (mode === 'TREE') return ['DOS'];
        if (mode === 'DAP') return ['DAP'];
        // A sown-then-transplanted lot keeps two, and only once it has a
        // transplant date to count the second one from.
        return (mode === 'DAT' && LOT_TRANSPLANT_DATES[lotId]) ? ['DAS', 'DAT'] : ['DAS'];
    }

    /** Where day 0 of the chosen count sits. */
    function moveAnchorFor(lotId, counter) {
        return counter === 'DAT'
            ? (LOT_TRANSPLANT_DATES[lotId] || null)
            : (LOT_DAY_ZERO_DATES[lotId] || null);
    }

    function paintMoveCounters() {
        const lotId = parseInt($id('moveDasLot').value, 10);
        const list = moveCountersFor(lotId);
        if (!list.includes(MOVE_COUNTER)) MOVE_COUNTER = list[0];
        // One count, nothing to choose — the label already says which.
        $id('moveCounters').innerHTML = list.length < 2 ? '' : list.map((c) =>
            `<button type="button" class="move-counter${c === MOVE_COUNTER ? ' is-on' : ''}" data-counter="${c}">${c}</button>`).join('');
        $id('moveDasLabel').textContent = MOVE_COUNTER + ' day';
        updateMoveNote();
    }

    function updateMoveNote() {
        const lotId = parseInt($id('moveDasLot').value, 10);
        const anchor = moveAnchorFor(lotId, MOVE_COUNTER);
        const note = $id('moveDasNote');
        if (!anchor) {
            note.innerHTML = 'That lot has no ' + esc(MOVE_COUNTER) + ' 0 yet, so there is nothing to count from.';
            return;
        }
        const n = $id('moveDasDay').value;
        const dateStr = n === '' ? '' : _dasToDateStr(n, anchor);
        note.innerHTML = `<strong>${esc(MOVE_COUNTER)} 0</strong> for <strong>${esc(LOT_NAMES[lotId] || ('Lot #' + lotId))}</strong>`
            + ` = ${esc(prettyDate(anchor))}.`
            + (dateStr ? ` ${esc(MOVE_COUNTER)} ${esc(String(n))} is <strong>${esc(prettyDate(dateStr))}</strong>. That date is what gets saved.` : '');
    }

    function setMoveMode(mode) {
        MOVE_MODE = mode === 'das' ? 'das' : 'date';
        const das = MOVE_MODE === 'das';
        $id('moveTabDate').classList.toggle('is-active', !das);
        $id('moveTabDate').setAttribute('aria-selected', das ? 'false' : 'true');
        $id('moveTabDas').classList.toggle('is-active', das);
        $id('moveTabDas').setAttribute('aria-selected', das ? 'true' : 'false');
        $id('moveWhenDate').classList.toggle('hidden', das);
        $id('moveWhenDas').classList.toggle('hidden', !das);
        if (das) {
            // Start from where the activity already is, so the number is a
            // correction rather than a blank to fill.
            const anchor = moveAnchorFor(parseInt($id('moveDasLot').value, 10), MOVE_COUNTER);
            const cur = $id('moveDateInput').value;
            if (anchor && cur) $id('moveDasDay').value = _dateStrToDas(cur, anchor);
            updateMoveNote();
        }
    }

    function openMoveSheet(id, name) {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        const current = card ? (card.getAttribute('data-target-date') || '') : '';
        $id('moveDateName').textContent = name;
        $id('moveDateInput').value = current;
        paintPill($id('moveDateField'), $id('moveDateText'), current);

        // The lots to count against: the ones this activity covers first,
        // since that is what a day number about it would mean.
        const own = card
            ? $qsa('.activity-card-lothead .lot-tag[data-lot-id], .activity-card-badges .lot-tag[data-lot-id]', card)
                .map((t) => parseInt(t.getAttribute('data-lot-id'), 10))
            : [];
        const anchored = moveAnchorLots();
        const ordered = own.filter((l) => anchored.includes(l)).concat(anchored.filter((l) => !own.includes(l)));
        const sel = $id('moveDasLot');
        sel.innerHTML = ordered.map((l) => `<option value="${l}">${esc(LOT_NAMES[l] || ('Lot #' + l))}</option>`).join('');

        // No lot has a day zero — the day-number lens has nothing to count
        // from, so it says so instead of offering an empty form.
        const canCount = ordered.length > 0;
        $id('moveTabDas').disabled = !canCount;
        $id('moveTabDas').title = canCount ? '' : 'No lot has a day zero yet';
        MOVE_COUNTER = 'DAS';
        if (canCount) paintMoveCounters();
        setMoveMode('date');
        openSheet('moveDateSheet');
    }

    $id('moveDasLot')?.addEventListener('change', paintMoveCounters);
    $id('moveDasDay')?.addEventListener('input', updateMoveNote);
    $id('moveCounters')?.addEventListener('click', (e) => {
        const b = e.target.closest('.move-counter');
        if (!b) return;
        MOVE_COUNTER = b.getAttribute('data-counter');
        paintMoveCounters();
    });
    $id('moveTabDate')?.addEventListener('click', () => setMoveMode('date'));
    $id('moveTabDas')?.addEventListener('click', () => setMoveMode('das'));
    $id('moveDateInput')?.addEventListener('change', () => {
        paintPill($id('moveDateField'), $id('moveDateText'), $id('moveDateInput').value);
    });

    $id('confirmMoveDateBtn')?.addEventListener('click', () => {
        if (!mayEditBoard()) return;
        let newDate = $id('moveDateInput').value;
        if (MOVE_MODE === 'das') {
            const lotId = parseInt($id('moveDasLot').value, 10);
            const anchor = moveAnchorFor(lotId, MOVE_COUNTER);
            const n = $id('moveDasDay').value;
            if (!anchor) { toast('That lot has no ' + MOVE_COUNTER + ' 0 to count from.', 'error'); return; }
            if (n === '') { toast('Enter a ' + MOVE_COUNTER + ' day number.', 'error'); return; }
            newDate = _dasToDateStr(n, anchor);
        }
        if (!newDate) {
            toast('Pick a date.', 'error');
            return;
        }
        closeSheet('moveDateSheet');
        moveSingleActivity(CARD_MENU.id, newDate);
    });

    /* ================================================================
     * THE DELAY COUNTER — the farmer says the crop in a lot stands so
     * many days behind the calendar; every chip then shows the delayed
     * count beside the calendar's. A tap on the count opens the sheet;
     * with a delay already set it offers to change or remove it.
     * ================================================================ */
    const LOT_DELAY_URL = SRV.LOT_DELAY_URL;
    let DELAY_LOT = null;
    function openDelaySheet(lotId) {
        if (!mayEditBoard()) return;
        DELAY_LOT = Number(lotId);
        const cur = lotDelay(DELAY_LOT);
        $id('delayLotName').textContent = LOT_NAMES[DELAY_LOT] || ('Lot #' + DELAY_LOT);
        $id('delaySheetTitle').textContent = cur > 0 ? 'Delay counter' : 'Add a delay counter?';
        $id('delayAsk').hidden = cur > 0;
        $id('delayHave').hidden = !(cur > 0);
        $id('delayHaveDays').textContent = cur + ' day' + (cur === 1 ? '' : 's');
        $id('delayDaysInput').value = cur > 0 ? String(cur) : '';
        $id('delayRemoveBtn').hidden = !(cur > 0);
        $id('delaySaveBtn').textContent = cur > 0 ? 'Save changes' : 'Add the delay';
        openSheet('lotDelaySheet');
        if (!window.matchMedia('(hover: none)').matches) setTimeout(() => $id('delayDaysInput')?.focus(), 280);
    }
    async function saveDelay(days) {
        if (!DELAY_LOT) return;
        try {
            const res = await api(`${LOT_DELAY_URL}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body: { lotId: DELAY_LOT, delayDays: days } });
            LOT_DELAY[DELAY_LOT] = Math.max(0, Number(res.data?.delayDays) || 0);
            closeSheet('lotDelaySheet');
            toast(res.message);
            // Every chip of every card is re-read: the count is the lot's,
            // not one card's. The mirror rebuilds from the cards when opened.
            refreshActivityCardDasLabels();
        } catch (err) {
            toast(err.message, 'error');
        }
    }
    $id('delaySaveBtn')?.addEventListener('click', () => {
        const n = parseInt($id('delayDaysInput').value, 10);
        if (isNaN(n) || n < 0) { toast('How many days is the crop behind? Enter a number.', 'error'); return; }
        if (n === 0) { saveDelay(null); return; }
        saveDelay(n);
    });
    $id('delayRemoveBtn')?.addEventListener('click', () => saveDelay(null));
    $id('delayDaysInput')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $id('delaySaveBtn').click(); } });
    document.addEventListener('click', (e) => {
        const chip = e.target.closest('#activitiesList .lot-tag-das[data-lot-delay]');
        if (!chip) return;
        e.preventDefault();
        e.stopPropagation();
        openDelaySheet(chip.getAttribute('data-lot-delay'));
    }, true);

    /* ================================================================
     * SHARE A DAY — public, link-based (no login for the viewer). The
     * unguessable schedule token + the ISO date form the URL.
     * ================================================================ */
    function openDayShareSheet(dateKey) {
        const S = window.SM_SHARE || {};
        if (!S.scheduleUrl) { toast('Share link unavailable.', 'error'); return; }
        if (!dateKey || dateKey === '__no-date__') { toast('This day has no date to share.', 'error'); return; }
        const url = S.scheduleUrl + '/d/' + dateKey;
        const pretty = prettyDateFull ? prettyDateFull(dateKey) : dateKey;
        $id('dayShareTitle').textContent = 'Share ' + pretty;
        $id('dayShareLink').value = url;
        const enc = encodeURIComponent(url);
        const text = encodeURIComponent((S.title || 'Cropping plan') + ': ' + pretty);
        $id('dayShareFb').href = 'https://www.facebook.com/sharer/sharer.php?u=' + enc;
        $id('dayShareWa').href = 'https://wa.me/?text=' + text + '%20' + enc;
        $id('dayShareEmail').href = 'mailto:?subject=' + text + '&body=' + enc;
        const nativeBtn = $id('dayShareNative');
        if (navigator.share) {
            nativeBtn.style.display = '';
            nativeBtn.onclick = () => navigator.share({ title: S.title || 'Cropping plan', url }).catch(() => {});
        } else {
            nativeBtn.style.display = 'none';
        }
        openSheet('dayShareSheet');
        loadShareCofarmers($qs('#dayShareSheet .js-share-cofarmers'));
    }

    $id('dayShareCopy')?.addEventListener('click', async () => {
        const input = $id('dayShareLink');
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (_) {
            input.select();
            document.execCommand('copy');
        }
        toast('Link copied');
    });

    /* ================================================================
     * QUICK SHARE — share the whole plan (public page) or email the
     * day's activities (through the who-gets-it sheet).
     * ================================================================ */
    $id('quickShareBtn')?.addEventListener('click', () => {
        const S = window.SM_SHARE || {};
        if (!S.scheduleUrl) { toast('Share link unavailable.', 'error'); return; }
        const enc = encodeURIComponent(S.scheduleUrl);
        const text = encodeURIComponent(S.title || 'My cropping plan');
        $id('quickShareLink').value = S.scheduleUrl;
        $id('quickShareFb').href = 'https://www.facebook.com/sharer/sharer.php?u=' + enc;
        $id('quickShareWa').href = 'https://wa.me/?text=' + text + '%20' + enc;
        $id('quickShareEmail').href = 'mailto:?subject=' + text + '&body=' + enc;
        openSheet('quickShareSheet');
        loadShareCofarmers($qs('#quickShareSheet .js-share-cofarmers'));
    });

    $id('quickShareCopy')?.addEventListener('click', async () => {
        const input = $id('quickShareLink');
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (_) {
            input.select();
            document.execCommand('copy');
        }
        toast('Link copied');
    });

    $qsa('.quick-email-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            // Mailing the roster is not a view-only act. Nor does it fire on
            // one tap any more: today/tomorrow open the same who-gets-it sheet
            // as the day menu (workers to tick, typed addresses, a message),
            // and that sheet sends the hand-sent day_schedule email.
            if (!mayEditBoard()) return;
            let date = TODAY_KEY;
            if (btn.getAttribute('data-scope') === 'tomorrow') {
                const d = new Date(TODAY_KEY + 'T00:00:00');
                d.setDate(d.getDate() + 1);
                date = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }
            closeSheet('quickShareSheet');
            setTimeout(() => openEmailWho({ date }), 260);
        });
    });

    /* ---- Send a plan/day link to a community connection (co-farmers) ----
     * The picker only lists accepted connections; the recipient opens the
     * public link, so nothing here needs the viewer to be a member. */
    const SHARE_COFARMERS_URL = SRV.SHARE_COFARMERS_URL;
    const SHARE_MSG_BASE = SRV.SHARE_MSG_BASE;
    async function loadShareCofarmers(box) {
        if (!box || box.dataset.loaded) return;
        box.dataset.loaded = '1';
        try {
            const res = await fetch(SHARE_COFARMERS_URL, { headers: { Accept: 'application/json' } });
            const data = await res.json().catch(() => ({}));
            const items = (data.data && data.data.items) || [];
            if (!items.length) {
                box.innerHTML = '<p class="text-sm text-gray-400 px-2 py-3 text-center">No cofarmers yet. Connect with members in the Community.</p>';
                return;
            }
            box.innerHTML = items.map((u) => {
                const av = u.avatar
                    ? `<img src="${esc(u.avatar)}" alt="" class="w-8 h-8 rounded-full object-cover shrink-0">`
                    : `<span class="w-8 h-8 rounded-full bg-brand-100 text-brand-700 text-xs font-bold flex items-center justify-center shrink-0">${esc(u.initials || '?')}</span>`;
                const btn = u.allowMessages
                    ? `<button type="button" class="btn btn-white btn-sm shrink-0" data-share-send="${u.id}">Send</button>`
                    : '<span class="text-xs text-gray-400 shrink-0">Messages off</span>';
                return `<div class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-gray-50">${av}<span class="grow min-w-0 truncate text-sm font-semibold text-gray-800">${esc(u.name)}</span>${btn}</div>`;
            }).join('');
        } catch (_) {
            box.dataset.loaded = '';
            box.innerHTML = '<p class="text-sm text-red-500 px-2 py-3 text-center">Could not load your cofarmers.</p>';
        }
    }
    document.addEventListener('click', async (e) => {
        const send = e.target.closest('.js-share-cofarmers [data-share-send]');
        if (!send) return;
        const box = send.closest('.js-share-cofarmers');
        const linkInput = $id(box.getAttribute('data-link-input'));
        const url = linkInput ? linkInput.value : (window.SM_SHARE || {}).scheduleUrl;
        if (!url) { toast('Share link unavailable.', 'error'); return; }
        const title = (window.SM_SHARE || {}).title || 'Cropping plan';
        const userId = send.getAttribute('data-share-send');
        send.disabled = true;
        const orig = send.textContent;
        send.textContent = 'Sending…';
        try {
            const res = await fetch(SHARE_MSG_BASE + '/' + userId, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ body: title + '\n' + url }),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success !== false) {
                send.textContent = 'Sent ✓';
                toast('Shared with your cofarmer.');
            } else {
                send.disabled = false; send.textContent = orig;
                toast(data.message || 'Could not send.', 'error');
            }
        } catch (_) {
            send.disabled = false; send.textContent = orig;
            toast('Network error. Try again.', 'error');
        }
    });

    /* ================================================================
     * 8. DATE-GROUP ACTIONS
     * ================================================================ */

    document.addEventListener('click', (e) => {
        const addBtn = e.target.closest('.rest-day-add-btn, .group-add-activity-btn');
        if (addBtn) {
            e.preventDefault();
            openAddActivitySheet((addBtn.getAttribute('data-date') || '').trim());
            return;
        }
        const changeBtn = e.target.closest('.change-group-date-btn');
        if (changeBtn) {
            e.preventDefault();
            const oldDate = (changeBtn.getAttribute('data-date') || '').trim();
            if (!oldDate || oldDate === '__no-date__') return;
            const cards = $qsa(`#activitiesList .date-group[data-date="${oldDate}"] .activity-card[data-id]`);
            $id('changeGroupDateCount').textContent = cards.length;
            $id('changeGroupDateCurrent').textContent = prettyDateFull(oldDate);
            $id('changeGroupDateOld').value = oldDate;
            $id('changeGroupDateNew').value = oldDate;
            openSheet('changeGroupDateSheet');
            return;
        }
        const dasBtn = e.target.closest('.move-group-das-btn');
        if (dasBtn) {
            e.preventDefault();
            openMoveGroupDasSheet((dasBtn.getAttribute('data-date') || '').trim());
            return;
        }
        const shareDayBtn = e.target.closest('.share-day-btn');
        if (shareDayBtn) {
            e.preventDefault();
            openDayShareSheet((shareDayBtn.getAttribute('data-date') || '').trim());
            return;
        }
        const delGroupBtn = e.target.closest('.delete-group-date-btn');
        if (delGroupBtn) {
            e.preventDefault();
            deleteDateGroup((delGroupBtn.getAttribute('data-date') || '').trim());
            return;
        }
    });

    /* ---- Move a whole day to a DAS/DAT number ----
     * Same move as "change group date", but the target is expressed as "day N
     * after this lot's day 0" instead of a calendar date, which is how the
     * agronomy is actually written down. */

    let MOVE_DAS_DATE = '';

    function moveGroupDasAnchor() {
        const lotId = parseInt($id('moveGroupDasRefLot')?.value, 10);
        return lotId ? (LOT_DAY_ZERO_DATES[lotId] || null) : null;
    }

    function refreshMoveGroupDasPreview() {
        const hint = $id('moveGroupDasPreview');
        const anchor = moveGroupDasAnchor();
        const n = parseInt($id('moveGroupDasValue').value, 10);
        if (!hint) return;
        if (!anchor) { hint.textContent = ''; return; }
        const dt = dayType();
        if (isNaN(n)) {
            hint.innerHTML = `<strong>${esc(dt)} 0</strong> = ${esc(prettyDate(anchor))}.`;
            return;
        }
        const target = _dasToDateStr(n, anchor);
        const same = target === MOVE_DAS_DATE;
        hint.innerHTML = `<strong>${esc(dt)} ${n}</strong> = <strong>${esc(prettyDate(target))}</strong>`
            + (same ? '. This day is already there.' : '');
    }

    function openMoveGroupDasSheet(dateKey) {
        if (!dateKey || dateKey === '__no-date__') return;
        const sel = $id('moveGroupDasRefLot');
        if (!sel) return;

        // Only lots with a day 0 can anchor a day number.
        const lotIds = Object.keys(LOT_DAY_ZERO_DATES).filter((id) => LOT_DAY_ZERO_DATES[id]);
        if (lotIds.length === 0) {
            toast(`No lot has a ${dayType()} 0 yet. First mark an activity as day zero, or set a lot's Day 0 date.`, 'error');
            return;
        }

        MOVE_DAS_DATE = dateKey;
        sel.innerHTML = '';
        lotIds.forEach((lotId) => {
            const opt = document.createElement('option');
            opt.value = lotId;
            opt.textContent = (LOT_NAMES[lotId] || ('Lot #' + lotId))
                + ' · day 0 = ' + prettyDate(LOT_DAY_ZERO_DATES[lotId]);
            sel.appendChild(opt);
        });

        const cards = $qsa(`#activitiesList .date-group[data-date="${dateKey}"] .activity-card[data-id]`);
        $id('moveGroupDasCount').textContent = cards.length;
        $id('moveGroupDasCurrent').textContent = prettyDateFull(dateKey);
        $id('moveGroupDasOld').value = dateKey;
        // Start from where the day already sits, so the field reads as an edit.
        $id('moveGroupDasValue').value = _dateStrToDas(dateKey, LOT_DAY_ZERO_DATES[lotIds[0]]);
        refreshMoveGroupDasPreview();
        openSheet('moveGroupDasSheet');
    }

    $id('moveGroupDasRefLot')?.addEventListener('change', () => {
        // Keep the same calendar day when the reference lot changes.
        const anchor = moveGroupDasAnchor();
        if (anchor && MOVE_DAS_DATE) $id('moveGroupDasValue').value = _dateStrToDas(MOVE_DAS_DATE, anchor);
        refreshMoveGroupDasPreview();
    });
    $id('moveGroupDasValue')?.addEventListener('input', refreshMoveGroupDasPreview);

    $id('confirmMoveGroupDasBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;   // null once the await resumes — capture it now
        const oldDate = ($id('moveGroupDasOld').value || '').trim();
        const anchor = moveGroupDasAnchor();
        const n = parseInt($id('moveGroupDasValue').value, 10);
        if (!oldDate || !anchor) return;
        if (isNaN(n)) { toast(`Enter a ${dayType()} number.`, 'error'); return; }

        const newDate = _dasToDateStr(n, anchor);
        if (!newDate) { toast('That day number is out of range.', 'error'); return; }
        if (newDate === oldDate) { toast('That is already the current date.', 'info'); return; }

        btn.disabled = true;
        try {
            if (await moveGroupToDate(oldDate, newDate)) closeSheet('moveGroupDasSheet');
        } finally {
            btn.disabled = false;
        }
    });

    /**
     * Move every activity of one date group to another date, preserving each
     * card's duration and order. Shared by the "change group date" sheet and by
     * dragging a date header onto another day.
     */
    async function moveGroupToDate(oldDate, newDate) {
        // Three ways in: the header drag, the touch drag and two sheets. This
        // is the one place all four meet.
        if (!mayEditBoard()) return false;
        if (!oldDate || !newDate) return false;
        if (newDate === oldDate) {
            toast('That is already the current date.', 'info');
            return false;
        }
        const allCards = $qsa(`#activitiesList .date-group[data-date="${oldDate}"] .activity-card[data-id]`);
        // Done activities are locked in place — a whole-day move leaves them behind.
        const cards = allCards.filter((c) => c.getAttribute('data-is-done') !== '1');
        const lockedCount = allCards.length - cards.length;
        if (allCards.length === 0) {
            toast('No activities to move.', 'error');
            return false;
        }
        if (cards.length === 0) {
            toast('All activities on this day are done, so they stay in place.', 'info');
            return false;
        }

        const delta = isoDaysBetween(oldDate, newDate);
        const snapshot = captureBoardSnapshot();
        const items = cards.map((card) => {
            const oldEnd = (card.getAttribute('data-target-end-date') || '').trim();
            return {
                id: parseInt(card.getAttribute('data-id'), 10),
                targetDate: newDate,
                targetEndDate: oldEnd ? isoAddDays(oldEnd, delta) : null,
                sequenceOrder: parseInt(card.getAttribute('data-sequence-order'), 10) || 0,
            };
        });

        try {
            await apiQ(U.reorder(), { method: 'POST', body: { items } }, 'Moved the plan', moveKey(items));
            items.forEach((it) => {
                const el = $qs(`#activitiesList .activity-card[data-id="${it.id}"]`);
                if (!el) return;
                el.setAttribute('data-target-date', it.targetDate);
                el.setAttribute('data-target-end-date', it.targetEndDate || '');
            });
            reorderAndRenumberActivities();
            recomputeLotDayZero();
            toast(`Moved ${items.length} ${items.length === 1 ? 'activity' : 'activities'} to ${prettyDateWords(newDate)}`
                + (lockedCount ? ` · ${lockedCount} done stayed locked` : ''));
            pushUndo(`Move day from ${oldDate} to ${newDate}`, () => restoreBoardSnapshot(snapshot));
            return true;
        } catch (err) {
            toast(err.message, 'error');
            return false;
        }
    }

    $id('confirmChangeGroupDateBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const oldDate = ($id('changeGroupDateOld').value || '').trim();
        const newDate = ($id('changeGroupDateNew').value || '').trim();
        if (!oldDate) return;
        if (!newDate) {
            toast('Pick a new date.', 'error');
            return;
        }

        btn.disabled = true;
        try {
            if (await moveGroupToDate(oldDate, newDate)) {
                closeSheet('changeGroupDateSheet');
            }
        } finally {
            btn.disabled = false;
        }
    });

    async function deleteDateGroup(dateKey) {
        if (!dateKey || dateKey === '__no-date__') return;
        const cards = $qsa(`#activitiesList .date-group[data-date="${dateKey}"] .activity-card[data-id]`);
        if (cards.length === 0) {
            toast('No activities to delete on this day.', 'error');
            return;
        }
        const targets = cards.map((card) => ({
            id: parseInt(card.getAttribute('data-id'), 10),
            name: ($qs('h3', card)?.textContent || '').trim() || ('Activity #' + card.getAttribute('data-id')),
        }));
        const ok = await confirmAction({
            title: 'Delete this whole day',
            message: `Delete all ${targets.length} ${targets.length === 1 ? 'activity' : 'activities'} on ${prettyDateFull(dateKey)}?`,
            detail: 'You can undo this right away (Ctrl+Z). All of them come back together.',
            confirmText: targets.length === 1 ? 'Delete 1 Activity' : `Delete ${targets.length} Activities`,
        });
        if (!ok) return;

        // Parallel deletes; only act on the ones that succeed.
        const results = await Promise.all(targets.map((t) =>
            api(U.destroy(t.id), { method: 'DELETE' })
                .then(() => ({ id: t.id, name: t.name, ok: true }))
                .catch(() => ({ id: t.id, name: t.name, ok: false }))
        ));
        const succeeded = results.filter((r) => r.ok);
        const failed = results.filter((r) => !r.ok);

        succeeded.forEach((r) => $qs(`#activitiesList .activity-card[data-id="${r.id}"]`)?.remove());
        dropBuysOf(succeeded.map((r) => r.id));
        reorderAndRenumberActivities();
        recomputeLotDayZero();

        if (succeeded.length > 0) toast(`Deleted ${succeeded.length} ${succeeded.length === 1 ? 'activity' : 'activities'} on ${prettyDateWords(dateKey)}`);
        if (failed.length > 0) toast(`${failed.length} could not be deleted. Refresh and try again.`, 'error');

        if (succeeded.length > 0) {
            const ids = succeeded.map((r) => r.id);
            const label = succeeded.length === 1
                ? `Delete '${succeeded[0].name}'`
                : `Delete ${succeeded.length} activities on ${dateKey}`;
            pushUndo(label, async () => {
                const restored = (await Promise.all(ids.map((id) =>
                    api(U.restore(id), { method: 'POST' }).then((r) => r.data).catch(() => null)
                ))).filter(Boolean);
                if (restored.length === 0) throw new Error('no activities could be restored');
                restored.forEach((d) => _renderCardOrReplace(d));
                window.IV_ITEMS = null; window.ivDayChanged?.();
            }, async () => {
                const gone = (await Promise.all(ids.map((id) =>
                    api(U.destroy(id), { method: 'DELETE' }).then(() => id).catch(() => null)
                ))).filter(Boolean);
                if (gone.length === 0) throw new Error('no activities could be deleted');
                dropBuysOf(gone);
                gone.forEach((id) => _removeCardById(id));
            });
        }
    }

    /* ================================================================
     * 9. DATE NOTES (per-date, version-scoped)
     * ================================================================ */

    function _dateNoteContentFor(dateKey) {
        const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"]`);
        if (!block || block.style.display === 'none') return '';
        // data-content is authoritative WHEN PRESENT, empty included: an
        // attachments-only note has "" there, and falling through || to
        // block.innerHTML fed the note's own chrome — chips, edit and delete
        // buttons — back into the editor as if it were the note's words.
        if (block.hasAttribute('data-content')) return (block.getAttribute('data-content') || '').trim();
        return (block.innerHTML || '').trim();
    }
    function _dateNoteMediaFor(dateKey) {
        const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"]`);
        if (!block) return [];
        try { return JSON.parse(block.getAttribute('data-media') || '[]'); } catch (_) { return []; }
    }

    // The saved notes a day's block speaks for. A plan can leave a day one note
    // per lot and the block reads them as one, so saving, moving and deleting
    // name them all. Kept beside the board because a redraw rebuilds the block.
    const _dateNoteIds = {};
    function _dateNoteIdsFor(dateKey) {
        const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"][data-ids]`);
        if (block) _dateNoteIds[dateKey] = (block.getAttribute('data-ids') || '').split(',').map(Number).filter(Boolean);
        return _dateNoteIds[dateKey] || [];
    }
    function _setDateNoteId(dateKey, id) {
        _dateNoteIds[dateKey] = id ? [Number(id)] : [];
        const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"]`);
        if (block) block.setAttribute('data-ids', _dateNoteIds[dateKey].join(','));
    }

    function _refreshDateNoteUI(dateKey, content, media) {
        const btn = $qs(`#activitiesList .date-note-btn[data-date="${dateKey}"]`);
        const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"]`);
        const safe = String(content || '').trim();
        const mediaArr = media || [];
        const has = safe !== '' || mediaArr.length > 0;
        if (btn) { btn.classList.toggle('has-note', has); }
        if (block) {
            block.setAttribute('data-content', safe);
            block.setAttribute('data-media', JSON.stringify(mediaArr));
            // Update only the content wrapper so the edit/delete buttons survive.
            const inner = block.querySelector('.date-note-inner') || block;
            // Tags, not tiles: a drawing attached to a day's note is a thing
            // the note refers to, and a full-width picture of it buries the
            // words that explain why it is there. The chips live NEXT TO the
            // inner, not in it — the phone clamps the inner to one line, and
            // chips inside it were trimmed away with the words.
            inner.innerHTML = safe;
            let mediaBox = block.querySelector('.date-note-media');
            if (mediaArr.length) {
                if (!mediaBox) {
                    mediaBox = document.createElement('div');
                    mediaBox.className = 'date-note-media';
                    inner.after(mediaBox);
                }
                mediaBox.innerHTML = inlineAttachments(mediaArr);
            } else if (mediaBox) {
                mediaBox.remove();
            }
            block.style.display = has ? '' : 'none';
            // Its head says what it now says, and its fold holds the new words.
            if (typeof dressNote === 'function') dressNote(block);
        }
    }

    // ---- Date-note WYSIWYG (Quill, reused toolbar) ----
    let dateNoteQuill = null;
    function ensureDateNoteEditor() {
        if (typeof Quill === 'undefined' || dateNoteQuill) return;
        dateNoteQuill = new Quill('#dateNoteEditor', {
            theme: 'snow',
            placeholder: 'What happens on this day?',
            // The app's one toolbar (resources/js/app.js), read at build time
            // because this script parses before the module bundle runs.
            modules: { toolbar: window.SM_RICH_TOOLBAR },
        });
        // This editor opens read-only on touch so the keyboard does not cover
        // the note; without this a toolbar tap would format nothing.
        window.smQuillTouch?.(dateNoteQuill);
    }
    function setDateNoteContent(html) {
        ensureDateNoteEditor();
        if (!dateNoteQuill) return;
        dateNoteQuill.setContents([]);
        if (html && html.trim() !== '') dateNoteQuill.clipboard.dangerouslyPasteHTML(html);

        disarmDateNoteEditorOnTouch();
    }

    /**
     * On a phone, open the note read-only.
     *
     * Chasing the focus did not work: Quill takes it while mounting, again when
     * dangerouslyPasteHTML() drops the caret in, and a blur on a timer has to
     * win a race it does not reliably win. A contenteditable element is what
     * the keyboard follows, so simply do not present one until it is wanted —
     * then nothing can steal focus, because there is nothing focusable.
     *
     * The first tap on the editor turns editing on and puts the caret where the
     * finger landed, so writing a note still takes one tap, exactly as before.
     */
    function disarmDateNoteEditorOnTouch() {
        if (!dateNoteQuill || !window.matchMedia('(pointer: coarse)').matches) return;

        const root = dateNoteQuill.root;
        if (!root) return;

        root.setAttribute('contenteditable', 'false');
        try { dateNoteQuill.blur(); } catch (_) {}
        root.blur?.();

        const arm = () => {
            root.setAttribute('contenteditable', 'true');
            // Focus after the tap has been processed, so the caret lands where
            // it was tapped instead of at the start of the note.
            setTimeout(() => { try { dateNoteQuill.focus(); } catch (_) {} }, 0);
        };
        root.addEventListener('pointerdown', arm, { once: true });
    }
    function getDateNoteContent() {
        if (!dateNoteQuill) return '';
        const html = dateNoteQuill.root.innerHTML;
        return html === '<p><br></p>' ? '' : html;
    }

    function openDateNoteSheet(dateKey) {
        dateKey = (dateKey || '').trim();
        if (!dateKey || dateKey === '__no-date__') dateKey = isoFromDate(new Date());
        const existing = _dateNoteContentFor(dateKey);
        $id('dateNoteDate').value = dateKey;
        window.smTags?.load($id('dateNoteTagsMount'), 'daynote', 0, '&date=' + encodeURIComponent(dateKey));
        if ($id('dateNoteDatePicker')) $id('dateNoteDatePicker').value = dateKey;
        $id('dateNoteSheetTitle').textContent = existing ? 'Edit note' : 'Add note';
        $id('dateNoteClearBtn').classList.toggle('hidden', !existing);
        openSheet('dateNoteSheet');
        setDateNoteContent(existing);
        // On a phone the keyboard would cover the note you just tapped to read,
        // before you have decided whether to change it. Skipping our own focus
        // call is not enough: mounting Quill and filling it takes focus by
        // itself, so hand it back to nothing once the sheet has settled. A
        // mouse still lands ready to type, and a deliberate tap on the editor
        // brings the keyboard up as expected.
        // Touch opens read-only (see disarmDateNoteEditorOnTouch), so there is
        // nothing to blur here — and a delayed blur would now fire after a
        // quick tap and shut the keyboard just as you started typing.
        if (!window.matchMedia('(pointer: coarse)').matches) {
            setTimeout(() => dateNoteQuill && dateNoteQuill.focus(), 250);
        }
    }

    // The per-day note now uses the shared rich editor (draw + emoji + media).
    function openDateNoteEditor(dateKey) {
        dateKey = (dateKey || '').trim();
        if (!dateKey || dateKey === '__no-date__') dateKey = isoFromDate(new Date());
        const existingBody = _dateNoteContentFor(dateKey);
        const existingMedia = _dateNoteMediaFor(dateKey);
        const hasExisting = (String(existingBody || '').trim() !== '')
            || (Array.isArray(existingMedia) && existingMedia.length > 0);
        window.openNoteEditor({
            title: 'Note for this day',
            bodyHtml: existingBody,
            media: existingMedia,
            imageUploadUrl: U.noteImageUpload(),
            videoUploadUrl: U.noteVideoUpload(),
            audioUploadUrl: U.noteAudioUpload(),
            drawUploadUrl: NOTES_DRAW_URL,
            deleteLabel: 'Delete note',
            // Show a Delete button only when there's an existing note; it asks
            // for confirmation before removing.
            onDelete: hasExisting ? () => confirmDeleteDateNote(dateKey) : null,
            tags: noteTagChoices(dateKey),
            onSave: ({ body, media, lotId, activityId }) => saveDateNoteMedia(dateKey, body, media, lotId, activityId),
        });
    }
    async function saveDateNoteMedia(dateKey, body, media, lotId, activityId) {
        if (!mayWriteNotes()) return;   // the editor's own Save, behind every door that opens it
        try {
            const res = await api(U.dateNoteSave(), { method: 'POST', body: { noteDate: dateKey, noteIds: _dateNoteIdsFor(dateKey), noteContent: body, media, lotId: lotId || null, activityId: activityId || null } });
            const data = res && res.data;
            _setDateNoteId(dateKey, data && data.id);
            _refreshDateNoteUI(dateKey, data ? (data.noteContent || '') : '', data ? data.media : []);
            toast(data ? 'Note saved.' : 'Note cleared.');
        } catch (err) { toast(err.message, 'error'); }
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.date-note-btn');
        if (btn) {
            e.preventDefault();
            addInlineNote(btn.getAttribute('data-date') || '');
            return;
        }
        // A quiet day has no list of cards to slot an inline note into, so
        // its note is the day's own note, written in the same editor.
        const restBtn = e.target.closest('.rest-day-note-btn');
        if (restBtn) {
            e.preventDefault();
            if (restBtn.disabled || !mayWriteNotes()) return;
            openDateNoteEditor(restBtn.getAttribute('data-date') || '');
            return;
        }
        // Click the note body to edit it in the modal editor.
        const block = e.target.closest('.date-note-block[data-date]');
        if (block && block.style.display !== 'none' && !e.target.closest('a, .na, .nm, .note-kebab, .note-fold-btn')) {
            e.preventDefault();
            const dk = block.getAttribute('data-date') || '';
            // Same rule as the inline note: on a phone the body is clamped to
            // one line, so tapping it opens the note to read, not to edit.
            // Reading stays open to everyone; the sheet just loses its Edit
            // button for someone who may not write.
            if (window.matchMedia('(pointer: coarse)').matches) {
                openNoteInfo(block, MAY_NOTE ? () => openDateNoteEditor(dk) : null);
                return;
            }
            if (!mayWriteNotes()) return;
            openDateNoteEditor(dk);
        }
    });

    // Delete a per-day note after a confirmation prompt.
    async function confirmDeleteDateNote(dateKey) {
        dateKey = (dateKey || '').trim();
        if (!dateKey) return;
        // The touch long-press gets here with no button to grey out, so the ✕
        // being greyed is not enough on its own. This gate covers this route
        // and no other — dateNoteDelete is also reached from moveNoteToDate and
        // from the drag that converts a per-day note, each gated where it sits.
        if (!mayWriteNotes()) return;
        const ok = (typeof confirmAction === 'function')
            ? await confirmAction({ title: 'Delete this note?', message: 'The note for this day goes to the Trash. You can restore it there for 30 days.', confirmText: 'Delete', danger: true })
            : confirm('Delete the note for this day?');
        if (!ok) return;
        try {
            await api(U.dateNoteDelete(), { method: 'DELETE', body: { noteDate: dateKey, noteIds: _dateNoteIdsFor(dateKey) } });
            _setDateNoteId(dateKey, 0);
            // Animate the note out before hiding it (the block is reused, so clean
            // up the leave class afterwards).
            const block = $qs(`#activitiesList .date-note-block[data-date="${dateKey}"]`);
            const done = () => { _refreshDateNoteUI(dateKey, '', []); if (block) block.classList.remove('list-item-leave'); };
            if (block && block.style.display !== 'none' && window.animateOut) window.animateOut(block, done);
            else done();
            toast('Note deleted.');
        } catch (err) { toast(err.message, 'error'); }
    }

    /* ---- Day-counter type converter: DAS / DAT / DAP, relabels all counters.
       Reachable from the toolbar dropdown AND the activity editor's By-DAS panel. ---- */
    (function dayTypeConverter() {
        const DAY_TYPE_URL = SRV.DAY_TYPE_URL + '?id=' + SCHEDULE_ID;
        const currentDayType = () => { const el = $qs('.day-type-label'); return ((el && el.textContent) || DAY_TYPE_DEFAULT).trim(); };
        function markCurrent(dt) {
            document.querySelectorAll('.day-type-opt[data-day-type], .das-dt-opt[data-day-type]')
                .forEach((o) => o.classList.toggle('is-current', o.getAttribute('data-day-type') === dt));
        }
        async function applyDayType(dt) {
            // Relabelling every counter on the plan is a change to the plan.
            // Not the last line of defence — CroppingScheduleController::
            // setDayType asserts edit rights and an unlocked schedule of its
            // own. This is here so the refusal arrives as a sentence instead of
            // a 403, which is the same reason every other write on this board
            // asks first.
            if (!mayEditBoard()) return;
            if (!dt || dt === currentDayType()) return;
            try {
                const res = await api(DAY_TYPE_URL, { method: 'POST', body: { dayType: dt } });
                // Update EVERY day-type label (toolbar, By-DAS tab, Start/End labels…).
                document.querySelectorAll('.day-type-label').forEach((el) => { el.textContent = dt; });
                markCurrent(dt);
                refreshActivityCardDasLabels();   // every counter relabels live
                toast((res && res.message) || ('Counters now use ' + dt + '.'));
            } catch (err) { toast((err && err.message) || 'Could not change the day type.', 'error'); }
        }
        markCurrent(currentDayType());

        // Toolbar dropdown.
        const btn = $id('dayTypeBtn');
        const menu = $id('dayTypeMenu');
        if (btn && menu) {
            const close = () => menu.classList.add('hidden');
            btn.addEventListener('click', (e) => { e.stopPropagation(); menu.classList.toggle('hidden'); });
            document.addEventListener('click', (e) => { if (!menu.classList.contains('hidden') && !e.target.closest('#dayTypeMenu, #dayTypeBtn')) close(); });
            menu.addEventListener('click', (e) => { const o = e.target.closest('.day-type-opt'); if (!o) return; close(); applyDayType(o.getAttribute('data-day-type')); });
        }
        // In-sheet switcher, inside the activity editor's By-DAS panel.
        $id('dasDayTypeSwitch')?.addEventListener('click', (e) => { const o = e.target.closest('.das-dt-opt'); if (o) applyDayType(o.getAttribute('data-day-type')); });
    })();
    // Toolbar quick "Add Note" — defaults to today, date is changeable.
    $id('addDateNoteBtn')?.addEventListener('click', () => openDateNoteSheet(''));
    // Picking a different date loads that date's existing note.
    $id('dateNoteDatePicker')?.addEventListener('change', () => {
        const dk = ($id('dateNoteDatePicker').value || '').trim();
        if (!dk) return;
        $id('dateNoteDate').value = dk;
        const existing = _dateNoteContentFor(dk);
        setDateNoteContent(existing);
        $id('dateNoteSheetTitle').textContent = existing ? 'Edit note' : 'Add note';
        $id('dateNoteClearBtn').classList.toggle('hidden', !existing);
    });

    $id('dateNoteSaveBtn')?.addEventListener('click', async (e) => {
        if (!mayWriteNotes()) return;
        const btn = e.currentTarget;
        const dateKey = $id('dateNoteDate').value;
        const content = getDateNoteContent();
        if (!dateKey) return;
        btn.disabled = true;
        try {
            const res = await api(U.dateNoteSave(), { method: 'POST', body: { noteDate: dateKey, noteIds: _dateNoteIdsFor(dateKey), noteContent: content, tags: window.smTags ? smTags.value($id('dateNoteTagsMount')) : [] } });
            // This sheet edits only the words; the server keeps the note's
            // attachments and its answer says what the note now holds.
            const d = res && res.data;
            _setDateNoteId(dateKey, d && d.id);
            _refreshDateNoteUI(dateKey, d ? (d.noteContent || '') : '', d ? (d.media || []) : []);
            toast(d ? 'Note saved.' : 'Note cleared.');
            closeSheet('dateNoteSheet');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    $id('dateNoteClearBtn')?.addEventListener('click', async (e) => {
        if (!mayWriteNotes()) return;
        const btn = e.currentTarget;
        const dateKey = $id('dateNoteDate').value;
        if (!dateKey) return;
        btn.disabled = true;
        try {
            await api(U.dateNoteDelete(), { method: 'DELETE', body: { noteDate: dateKey, noteIds: _dateNoteIdsFor(dateKey) } });
            _setDateNoteId(dateKey, 0);
            _refreshDateNoteUI(dateKey, '');
            toast('Note cleared.');
            closeSheet('dateNoteSheet');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    // Draw → upload the sketch → embed it straight into this day's note.
    $id('dateNoteDrawBtn')?.addEventListener('click', () => {
        // Its two neighbours in this sheet ask; so does this. Unreachable today
        // — nothing in any view opens #dateNoteSheet any more — but an upload
        // that files itself against the day is a write whichever button starts
        // it, and the next person to wire this back up should not have to
        // notice that one of the three was different.
        if (!mayWriteNotes()) return;
        if (typeof window.openDrawCanvas !== 'function') { toast('Drawing tool unavailable.', 'error'); return; }
        window.openDrawCanvas(async (dataUrl) => {
            try {
                const res = await api(SRV.x_notes_hub_draw, { method: 'POST', body: { image: dataUrl } });
                const url = res && res.data && res.data.url;
                if (!url) throw new Error('Upload failed.');
                ensureDateNoteEditor();
                if (dateNoteQuill) {
                    const range = dateNoteQuill.getSelection(true) || { index: dateNoteQuill.getLength() };
                    dateNoteQuill.insertEmbed(range.index, 'image', url, 'user');
                    dateNoteQuill.setSelection(range.index + 1, 0);
                }
                toast('Drawing added.');
            } catch (err) {
                toast(err.message || 'Could not add drawing.', 'error');
            }
        });
    });

    /* ================================================================
     * 9b. PER-DAY EXTRA EXPENSES (amount + note)
     * ================================================================ */

    const DAY_EXPENSES = (window.DAY_EXPENSES && typeof window.DAY_EXPENSES === 'object' && !Array.isArray(window.DAY_EXPENSES))
        ? window.DAY_EXPENSES : {};
    window.DAY_EXPENSES = DAY_EXPENSES;

    const DX_KIND = {
        expense: { attr: 'data-expense-id', block: 'day-expense-block',
                   card: 'dx-card', head: '\uD83D\uDCB8 Extra expenses' },
        income:  { attr: 'data-income-id',  block: 'day-income-block',
                   card: 'dx-card dx-card-in', head: '\uD83D\uDCB0 Extra income' },
    };
    const DX_ROW_SEL = '.dx-row[data-expense-id], .dx-row[data-income-id]';
    const DX_BLOCK_SEL = '.day-expense-block, .day-income-block';
    /* Where each day's strips sit, remembered off the DOM.
     *
     * The board rebuilds itself from the cards after every reorder — the day
     * groups are thrown away and built again — so a strip's place cannot live
     * only in the markup it is written into. Keyed 'YYYY-MM-DD|kind'. */
    const BLOCK_SORTS = {};
    function rememberBlockSort(date, kind, val) {
        BLOCK_SORTS[date + '|' + kind] = (val === null || val === undefined || val === '') ? null : Number(val);
    }
    function knownBlockSort(date, kind) {
        const v = BLOCK_SORTS[date + '|' + kind];
        return v === undefined ? null : v;
    }
    function blockSortAttr(date, kind) {
        const v = knownBlockSort(date, kind);
        return v === null ? '' : String(v);
    }
    // The strip's head carries the handle only when the board may be dragged.
    const DX_HEAD_DRAG = MAY_DRAG ? ' draggable="true" title="Drag to another day, or in between the activities"' : '';
    const DX_HEAD_GRIP = MAY_DRAG ? '<span class="dx-grip" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></span>' : '';
    function dxKindOf(row) { return row && row.hasAttribute('data-income-id') ? 'income' : 'expense'; }
    function dxIdOf(row) {
        return row ? (row.getAttribute('data-income-id') || row.getAttribute('data-expense-id') || '') : '';
    }
    function dxRowEl(kind, id) { return $qs(`.dx-row[${DX_KIND[kind].attr}="${id}"]`); }

    function _expenseRowsFor(dateKey) {
        const rows = DAY_EXPENSES[dateKey];
        return Array.isArray(rows) ? rows : [];
    }

    // Render one day's expense strip from DAY_EXPENSES. Hoisted so the JS board
    // renderer (renderDateGroup) can paint freshly-created day groups too.
    function renderExpenseBlock(block) {
        if (!block) return;
        const dateKey = (block.getAttribute('data-date') || '').trim();
        if (!dateKey || dateKey === '__no-date__') { block.innerHTML = ''; return; }
        const rows = _expenseRowsFor(dateKey);
        // Adding is done from the day-header coin icon now — the strip only
        // lists what's already logged (edit/delete inline).
        if (!rows.length) { block.innerHTML = ''; block.hidden = true; return; }
        // A day whose strip was taken away — by a ghost being cleared, or by
        // its last row being moved off — has to be able to show one again.
        block.hidden = false;
        const total = rows.reduce((s, r) => s + Number(r.amount || 0), 0);
        // Draggable, like the day's note: an expense written on the wrong day
        // was a delete and a retype, and the amount had to be remembered in
        // between. A locked board hands out no handles.
        const grab = MAY_DRAG ? ' draggable="true"' : '';
        const items = rows.map((r) => `<div class="dx-row" data-expense-id="${r.id}" data-date="${esc(dateKey)}"${grab} title="${esc(MAY_DRAG ? 'Drag to another day' : '')}">
            <span class="dx-amt">${((window.ANEE_REGION || {}).symbol || '₱')}${esc(fmtMoney(r.amount))}</span>
            <span class="dx-note">${r.note ? esc(r.note) : '<span style="opacity:.55">No note</span>'}</span>
            <span class="dx-actions">
                <button type="button" class="dx-btn dx-kebab${LOCK_EDIT_CLS}" data-dx-menu="expense" data-dx-id="${r.id}" data-date="${esc(dateKey)}"${LOCK_EDIT} title="${esc(editTitle('Expense options'))}" aria-label="Expense options">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg>
                </button>
            </span>
        </div>`).join('');
        block.innerHTML = `<div class="dx-card">
            <div class="dx-head"${DX_HEAD_DRAG}><span>💸 Extra expenses</span><span class="dx-total">${((window.ANEE_REGION || {}).symbol || '₱')}${esc(fmtMoney(total))}</span>${DX_HEAD_GRIP}</div>
            <div class="dx-list">${items}</div>
        </div>`;
    }

    function renderExpenseBlockFor(dateKey) {
        $qsa(`#activitiesList .day-expense-block[data-date="${dateKey}"]`).forEach(renderExpenseBlock);
        if (typeof window.renderDayIncome === 'function') window.renderDayIncome(dateKey);
    }

    function hydrateAllExpenseBlocks() {
        $qsa('#activitiesList [data-block-sort]').forEach((el) => {
            const d = (el.getAttribute('data-date') || '').trim();
            if (d) rememberBlockSort(d, el.classList.contains('day-income-block') ? 'income' : 'expense',
                                     el.getAttribute('data-block-sort'));
        });
        $qsa('#activitiesList .day-expense-block').forEach(renderExpenseBlock);
        $qsa('#activitiesList .day-income-block[data-date]').forEach((el) => {
            if (typeof window.drawDayIncome === 'function') window.drawDayIncome(el.getAttribute('data-date'));
        });
        placeMoneyBlocks();
    }

    /* ---- THE SHED'S NOTES ON A DAY ----
     *
     * Each hand-made move reads on its day like a worker note: "Added 2 bags
     * (50 kg) · Urea", with what the hand typed when that differed. Only the
     * hand's moves — an activity's spend already lives on its card, and the
     * whole ledger lives in the Inventory module. (This replaces, at the
     * owner's asking, the counting-house summary that was removed.) */
    const DAY_IV_NOTES = (window.DAY_IV_NOTES && typeof window.DAY_IV_NOTES === 'object'
        && !Array.isArray(window.DAY_IV_NOTES)) ? window.DAY_IV_NOTES : {};
    window.DAY_IV_NOTES = DAY_IV_NOTES;

    const IVN_GRIP = MAY_DRAG
        ? '<span class="ivn-grip" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg></span>'
        : '';

    function ivnRowHtml(r, dateKey) {
        return `<div class="ivn-row ${r.isIn ? '' : 'is-out'}" data-move-id="${r.id}" data-date="${esc(dateKey)}" data-reason="${esc(r.reason || '')}" data-item-id="${r.itemId || ''}" data-qty="${r.qty || 0}"${MAY_DRAG ? ' draggable="true" title="Drag between the day\u2019s activities, or to another day \u00b7 tap the dots for options"' : ''}>
                <span class="ivn-e">${r.isIn ? '📥' : '📤'}</span>
                <span class="ivn-t">
                    <b>${r.isIn ? 'Added' : 'Used'} ${esc(r.says)}</b> · ${esc(r.icon)} ${esc(r.name)}
                    <small>· ${esc(r.reasonLabel)}${r.typedSays ? ' · typed as ' + esc(r.typedSays) : ''}${r.note ? ' · ' + esc(r.note) : ''}</small>
                </span>
                <button type="button" class="ivn-kebab${LOCK_EDIT_CLS}"${LOCK_EDIT} data-ivn-menu="${r.id}" title="${esc(editTitle('More options'))}" aria-label="More options">
                    <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg>
                </button>
                ${IVN_GRIP}
            </div>`;
    }

    /* The strip holds the rows that have not taken a seat (boardSort null);
       a seated row renders among the day's cards instead. A quiet day has no
       cards to sit among, so its strip holds every row. */
    const ivnSeated = (r) => r.boardSort !== null && r.boardSort !== undefined;
    function renderIvNotes(host) {
        if (!host) return;
        const dateKey = (host.getAttribute('data-date') || '').trim();
        const all = (dateKey && Array.isArray(DAY_IV_NOTES[dateKey])) ? DAY_IV_NOTES[dateKey] : [];
        const rows = all.filter((r) => !ivnSeated(r));
        if (host.closest('.rest-day-marker')) rows.push(...all.filter(ivnSeated).sort((a, b) => a.boardSort - b.boardSort));
        if (!rows.length) { host.innerHTML = ''; host.hidden = true; return; }
        host.hidden = false;
        host.innerHTML = rows.length > 1 ? ivnGroupHtml(rows, dateKey) : ivnRowHtml(rows[0], dateKey);
    }

    /* ---- THE DAY'S STOCK AS ONE THING ----
     *
     * One planting buys sixteen things, and each was a line to carry by hand
     * (the owner, 2026-12-22: "can we group it when it is inside a single
     * date... so that i can easily move all"). Two lines or more stand under
     * one head: drag the head, or tap Move all, and the whole day's stock
     * goes together. A line can still be carried alone from inside. Long
     * lists start closed, and what was opened or closed is remembered. */
    const IVN_OPEN_KEY = 'ivnGroups:' + SCHEDULE_ID;
    const IVN_OPEN = (() => { try { return JSON.parse(localStorage.getItem(IVN_OPEN_KEY) || '{}') || {}; } catch (_) { return {}; } })();
    const ivnGroupOpen = (dateKey, n) => (dateKey in IVN_OPEN ? !!IVN_OPEN[dateKey] : n <= 3);

    function ivnGroupHtml(rows, dateKey) {
        const open = ivnGroupOpen(dateKey, rows.length);
        const names = [...new Set(rows.map((r) => String(r.name || '').replace(/\s*\([^)]*\)\s*$/, '')))].filter(Boolean);
        const used = rows.filter((r) => !r.isIn).length;
        const what = used === 0 ? 'added' : (used === rows.length ? 'used' : 'changes');
        return `<div class="ivn-card${open ? '' : ' is-folded'}" data-date="${esc(dateKey)}">
                <div class="ivn-head"${MAY_DRAG ? ' draggable="true"' : ''} data-date="${esc(dateKey)}" title="${esc(MAY_DRAG ? 'Drag to move all of them to another day \u00b7 tap to open or close the list' : 'Tap to open or close the list')}">
                    <button type="button" class="ivn-chev" aria-expanded="${open}" aria-label="Open or close the stock list"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></button>
                    <span class="ivn-ht"><b>${rows.length} stock ${what === 'changes' ? 'changes' : 'items ' + what}</b><small>${esc(names.join(', '))}</small></span>
                    ${MAY_DRAG ? `<button type="button" class="ivn-all-btn" data-ivn-all="${esc(dateKey)}" title="Move all of them to another day"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M3 11h18M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Move all</button>` : ''}
                    ${IVN_GRIP}
                </div>
                <div class="ivn-fold"><div class="ivn-fold-in">${rows.map((r) => ivnRowHtml(r, dateKey)).join('')}</div></div>
            </div>`;
    }

    /** Every stock line of a day as one thing to carry, the ones placed between activities with it. */
    function ivnAllCtx(dateKey) {
        const rows = Array.isArray(DAY_IV_NOTES[dateKey]) ? DAY_IV_NOTES[dateKey] : [];
        return { all: true, date: dateKey, items: rows.map((r) => ({ id: Number(r.id), boardSort: r.boardSort ?? null })) };
    }

    document.addEventListener('click', (e) => {
        const all = e.target.closest && e.target.closest('[data-ivn-all]');
        if (all) {
            e.preventDefault();
            if (!mayEditBoard()) return;
            ivnMenuCtx = ivnAllCtx(all.getAttribute('data-ivn-all'));
            openIvnMove();
            return;
        }
        const head = e.target.closest && e.target.closest('#activitiesList .ivn-head');
        if (!head) return;
        const card = head.closest('.ivn-card');
        const open = !card.classList.toggle('is-folded');
        $qs('.ivn-chev', head)?.setAttribute('aria-expanded', String(open));
        IVN_OPEN[head.getAttribute('data-date')] = open ? 1 : 0;
        try { localStorage.setItem(IVN_OPEN_KEY, JSON.stringify(IVN_OPEN)); } catch (_) { /* private mode */ }
    });

    /* One number line for everything that sits between a day's cards. */
    function ivnOrderOf(n) {
        if (!n || !n.matches) return null;
        if (n.matches('.activity-card[data-id]')) return parseInt(n.getAttribute('data-sequence-order') || '0', 10);
        if (n.matches('.inline-note')) return parseInt(n.getAttribute('data-sort-key') || '0', 10);
        if (n.matches('.ivn-row[data-sort-key]')) return parseInt(n.getAttribute('data-sort-key') || '0', 10);
        return null;
    }
    function ivnFlowKey(el) {
        let prev = el.previousElementSibling, next = el.nextElementSibling;
        while (prev && ivnOrderOf(prev) === null) prev = prev.previousElementSibling;
        while (next && ivnOrderOf(next) === null) next = next.nextElementSibling;
        const p = ivnOrderOf(prev), n = ivnOrderOf(next);
        if (p === null && n === null) return 0;
        if (p === null) return n - 5;
        if (n === null) return p + 5;
        return Math.floor((p + n) / 2);
    }
    function ivnDragPosition(container, cursorY, exclude) {
        const items = $qsa('.activity-card[data-id], .inline-note, .ivn-row', container).filter((c) => c !== exclude);
        for (const it of items) { const r = it.getBoundingClientRect(); if (cursorY < r.top + r.height / 2) return it; }
        return null;
    }

    /* Seated rows, placed among their day's cards by their stored key. A day
       with no card flow to sit in (a rest day) draws them in its strip
       (renderIvNotes). onlyMissing leaves the ones already there alone. */
    function placeIvnFlowRows(onlyMissing) {
        if (!onlyMissing) $qsa('#activitiesList .date-activities .ivn-row').forEach((el) => el.remove());
        Object.keys(DAY_IV_NOTES).forEach((day) => {
            const seated = (DAY_IV_NOTES[day] || []).filter(ivnSeated).sort((a, b) => a.boardSort - b.boardSort);
            if (!seated.length) return;
            const container = $qs(`#activitiesList .date-activities[data-date="${day}"]`);
            if (!container) return;
            seated.forEach((r) => {
                if (onlyMissing && $qs(`.ivn-row[data-move-id="${r.id}"]`, container)) return;
                const wrap = document.createElement('div');
                wrap.innerHTML = ivnRowHtml(r, day);
                const el = wrap.firstElementChild;
                el.setAttribute('data-sort-key', String(r.boardSort));
                let before = null;
                for (const ch of container.children) {
                    const o = ivnOrderOf(ch);
                    if (o !== null && o > r.boardSort) { before = ch; break; }
                }
                container.insertBefore(el, before);
            });
        });
    }

    async function saveIvnSlot(id, key, silent) {
        if (!mayEditBoard()) return;
        Object.keys(DAY_IV_NOTES).some((d) => {
            const r = (DAY_IV_NOTES[d] || []).find((x) => String(x.id) === String(id));
            if (r) { r.boardSort = key; return true; }
            return false;
        });
        if (!silent) hydrateIvNotes();   // the day's group counts what is left in it
        try {
            await api(`${SRV.x_sm_inventory_move_update}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body: { id: Number(id), boardSort: key } });
            if (!silent) toast('Placed.');
        } catch (err) { toast(err.message, 'error'); window.ivDayChanged?.(); }
    }

    /** A line that sat between activities, put back in the day's group. */
    function joinShedGroup(ctx) {
        const r = ivnRowData(ctx.id, ctx.date);
        if (r && ivnSeated(r)) saveIvnSlot(ctx.id, null, false);
        else hydrateIvNotes();
    }

    /* Carried to another day AND seated there in one write. */
    async function moveShedNoteAndPlace(ctx, toDate, key) {
        if (!mayEditBoard()) return;
        try {
            const res = await window.ivMoveShedMove({ id: parseInt(ctx.id, 10), reason: ctx.reason, itemId: ctx.itemId, qty: ctx.qty, on: toDate, boardSort: key });
            toast((res && res.message) || ('Moved to ' + prettyDateWords(toDate) + '.'));
            window.ivDayChanged?.();
        } catch (err) { toast(err.message, 'error'); window.ivDayChanged?.(); }
    }

    function hydrateIvNotes() {
        $qsa('#activitiesList .day-ivnotes').forEach(renderIvNotes);
        placeIvnFlowRows();
    }

    /* The move sheet tells the board a day changed; the board re-reads the
       shed rather than guessing what one save did.

       It reads EVERY day's lines (DayStock, the same reading the page opened
       with). It used to read the Logs tab's list, which stops at the 120
       latest, so on a long season one move emptied most of the board (the
       owner, 2026-12-22). An answer without the days changes nothing on
       screen, and of two reads in the air only the later one is believed. */
    let ivReadNo = 0;
    window.ivDayChanged = async function ivDayChanged() {
        const no = ++ivReadNo;
        try {
            const res = await api(`${SRV.x_sm_inventory_list}?id=${SCHEDULE_ID}&days=1`, { method: 'GET' });
            const byDay = res?.data?.days;
            if (no !== ivReadNo || !byDay || typeof byDay !== 'object' || Array.isArray(byDay)) return;
            const left = Object.keys(DAY_IV_NOTES);
            left.forEach((k) => delete DAY_IV_NOTES[k]);
            Object.assign(DAY_IV_NOTES, byDay);
            // Stock written on a day the board has no row for yet: draw the day.
            const homeless = Object.keys(byDay).some((d) => !$qs(`#activitiesList .day-ivnotes[data-date="${d}"]`));
            if (homeless || left.some((d) => !byDay[d] && $qs(`#activitiesList .rest-day-marker[data-date="${d}"]`))) reorderAndRenumberActivities();
            hydrateIvNotes();
            // The shed's money is the day's money: the pills add up again.
            paintAllDayCash();
        } catch (_) { /* the next full load will have it */ }
    };

    /* What these activities said they bought leaves the shed with them, so
       their lines go before the board is redrawn: a day kept only by a line
       that no longer exists would stand empty until the next load. */
    function dropBuysOf(ids) {
        const gone = new Set([].concat(ids).map(String));
        let any = false;
        Object.keys(DAY_IV_NOTES).forEach((d) => {
            const left = DAY_IV_NOTES[d].filter((r) => !(r.reason === 'in' && r.activityId && gone.has(String(r.activityId))));
            if (left.length === DAY_IV_NOTES[d].length) return;
            any = true;
            if (left.length) DAY_IV_NOTES[d] = left; else delete DAY_IV_NOTES[d];
        });
        if (any) window.IV_ITEMS = null;
        return any;
    }
    function hasBuys(id) {
        return Object.values(DAY_IV_NOTES).some((rows) => rows.some((r) => String(r.activityId || '') === String(id)));
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hydrateIvNotes, { once: true });
    else hydrateIvNotes();

    /* ---- Doing things to a shed note: menu, edit, move, delete, drag ----
     *
     * The dx rows' manners, on the shed's ledger. The board asks; the writes
     * go through inventory-js's doors (ivEditShedMove / ivMoveShedMove /
     * __ivApi.delMove) so the book keeps its one writer's phrasing — and
     * every one of those doors ends by telling ivDayChanged. */
    let ivnMenuCtx = null;   // the note the menu is about
    let ivnMoveCtx = null;   // set while the day list is choosing for a shed note
    let dragIvn = null;      // {id, date, reason, itemId, qty} while one is in the air

    function ivnRowData(id, dateKey) {
        const rows = Array.isArray(DAY_IV_NOTES[dateKey]) ? DAY_IV_NOTES[dateKey] : [];
        return rows.find((r) => String(r.id) === String(id)) || null;
    }
    function ivnCtxFrom(rowEl) {
        return {
            id: rowEl.getAttribute('data-move-id'),
            date: (rowEl.getAttribute('data-date') || '').trim(),
            reason: rowEl.getAttribute('data-reason') || '',
            itemId: parseInt(rowEl.getAttribute('data-item-id') || '', 10) || null,
            qty: Number(rowEl.getAttribute('data-qty')) || 0,
        };
    }

    function openIvnMenu(rowEl) {
        if (!mayEditBoard() || !rowEl) return;
        ivnMenuCtx = ivnCtxFrom(rowEl);
        const r = ivnRowData(ivnMenuCtx.id, ivnMenuCtx.date);
        $id('ivnMenuWhat').innerHTML = (r
            ? `<span class="dxm-amt">${r.isIn ? 'Added' : 'Used'} ${esc(r.says)}</span>`
              + `<span class="dxm-note">${esc(r.icon)} ${esc(r.name)}${r.note ? ' · ' + esc(r.note) : ''}</span>`
            : '')
            + `<span class="dxm-day">${esc(prettyDateFull(ivnMenuCtx.date))}</span>`;
        openSheet('ivnMenuSheet');
    }

    function openIvnMove() {
        if (!ivnMenuCtx) return;
        ivnMoveCtx = ivnMenuCtx;
        dxMenuCtx = null;   // the day list is shared; one asker at a time
        const { date } = ivnMoveCtx;
        $id('dxMoveSubtitle').textContent = (ivnMoveCtx.all ? `All ${ivnMoveCtx.items.length} stock changes` : 'Stock record') + ', now on ' + prettyDateFull(date);
        const body = $id('dxMoveBody');
        body.innerHTML = boardDays().map((d) => {
            const cur = d === date;
            const dow = prettyDateFull(d).split(',')[0];
            return `<button type="button" class="dxm-day-btn${cur ? ' is-current' : ''}"${cur ? ' disabled' : ''} data-dxm-date="${esc(d)}">
                <span class="dxm-dow">${esc(dow)}</span>
                <span class="min-w-0">${esc(prettyDate(d))}</span>
                ${cur ? '<span class="dxm-tag">Now here</span>' : ''}
            </button>`;
        }).join('') || '<p class="text-sm text-gray-500">This board has no other days yet.</p>';
        openSheet('dxMoveSheet');
        setTimeout(() => $qs('.dxm-day-btn.is-current', body)?.scrollIntoView({ block: 'center' }), 60);
    }

    /* The whole day's stock, in one write. The board moves first and the
       shed is read back after, so what stands there is what the book says. */
    async function moveShedDayTo(ctx, toDate) {
        const n = ctx.items.length;
        if (!n) return;
        const send = (items, on) => api(`${SRV.x_sm_inventory_move_many}?scheduleId=${SCHEDULE_ID}`, { method: 'POST', body: { on, items } });
        const landed = ctx.items.map(({ id }) => ({ id, boardSort: null }));
        const rows = DAY_IV_NOTES[ctx.date] || [];
        const there = DAY_IV_NOTES[toDate];
        ivReadNo++;   // a read already in the air knows nothing of this move
        delete DAY_IV_NOTES[ctx.date];
        DAY_IV_NOTES[toDate] = (there || []).concat(rows.map((r) => Object.assign({}, r, { boardSort: null })));
        // A quiet day that stood only for its stock may have no reason left.
        if ($qs(`#activitiesList .rest-day-marker[data-date="${ctx.date}"]`)) reorderAndRenumberActivities();
        hydrateIvNotes();
        ivnShowDay(toDate);
        const host = $qs(`#activitiesList .day-ivnotes[data-date="${toDate}"]`);
        _land(host?.firstElementChild);
        try {
            const res = await send(landed, toDate);
            toast((res && res.message) || (n + ' stock changes moved to ' + prettyDateWords(toDate) + '.'));
            pushUndo(`Move ${n} stock changes to ${prettyDate(toDate)}`, async () => {
                await send(ctx.items, ctx.date);
                await window.ivDayChanged?.();
            }, async () => {
                await send(landed, toDate);
                await window.ivDayChanged?.();
            });
        } catch (err) {
            // Not saved: it stands where it stood, with a line or without one.
            toast(err.message, 'error');
            DAY_IV_NOTES[ctx.date] = rows;
            if (there) DAY_IV_NOTES[toDate] = there; else delete DAY_IV_NOTES[toDate];
            reorderAndRenumberActivities();
            hydrateIvNotes();
        }
        window.ivDayChanged?.();
    }

    /** Stock put on a closed day would be gone from sight: the day opens for it. */
    function ivnShowDay(day) { dxOpenGroup($qs(`#activitiesList .date-group[data-date="${day}"]`)); }

    async function moveShedNoteTo(ctx, toDate) {
        if (!mayEditBoard() || !ctx || !toDate || toDate === ctx.date) return;
        if (ctx.all) { moveShedDayTo(ctx, toDate); return; }
        try {
            const res = await window.ivMoveShedMove({ id: parseInt(ctx.id, 10), reason: ctx.reason, itemId: ctx.itemId, qty: ctx.qty, on: toDate });
            toast((res && res.message) || ('Moved to ' + prettyDateWords(toDate) + '.'));
            window.ivDayChanged?.();
            ivnShowDay(toDate);
        } catch (err) { toast(err.message, 'error'); }
    }

    document.addEventListener('click', (e) => {
        const kebab = e.target.closest && e.target.closest('[data-ivn-menu]');
        if (kebab && !kebab.disabled) {
            e.preventDefault();
            openIvnMenu(kebab.closest('.ivn-row'));
            return;
        }
        const act = e.target.closest && e.target.closest('#ivnMenuSheet [data-ivnm]');
        if (act && ivnMenuCtx) {
            e.preventDefault();
            const ctx = ivnMenuCtx;
            const what = act.getAttribute('data-ivnm');
            closeSheet('ivnMenuSheet');
            // After the sheet is away, so nothing is asked underneath one.
            setTimeout(() => {
                if (what === 'move') { openIvnMove(); return; }
                if (what === 'edit') {
                    const r = ivnRowData(ctx.id, ctx.date);
                    window.ivEditShedMove?.({
                        id: parseInt(ctx.id, 10), reason: ctx.reason, itemId: ctx.itemId,
                        qty: ctx.qty, on: ctx.date,
                        note: (r && r.note) || '',
                        enteredQty: r ? r.enteredQty : null,
                        enteredUnit: r ? r.enteredUnit : null,
                    });
                    return;
                }
                if (what === 'delete') window.__ivApi?.delMove(parseInt(ctx.id, 10));
            }, 220);
            return;
        }
        const day = e.target.closest && e.target.closest('#dxMoveSheet [data-dxm-date]');
        if (day && ivnMoveCtx) {
            e.preventDefault();
            const ctx = ivnMoveCtx;
            ivnMoveCtx = null;
            closeSheet('dxMoveSheet');
            moveShedNoteTo(ctx, day.getAttribute('data-dxm-date'));
        }
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hydrateAllExpenseBlocks, { once: true });
    else hydrateAllExpenseBlocks();

    function openExpenseSheet(dateKey, expenseId) {
        if (!mayEditBoard()) return;   // the day's money is the plan's money
        if (!dateKey || dateKey === '__no-date__') return;
        const existing = expenseId
            ? _expenseRowsFor(dateKey).find((r) => String(r.id) === String(expenseId))
            : null;
        $id('dayExpenseDate').value = dateKey;
        $id('dayExpenseId').value = existing ? existing.id : '';
        $id('dayExpenseForDate').textContent = 'For ' + prettyDateFull(dateKey);
        $id('dayExpenseAmount').value = existing ? existing.amount : '';
        $id('dayExpenseNote').value = existing ? (existing.note || '') : '';
        $id('dayExpenseSheetTitle').textContent = existing ? 'Edit expense' : 'Add extra expense';
        $id('dayExpenseDeleteBtn').classList.toggle('hidden', !existing);
        window.smTags?.load($id('dayExpenseTagsMount'), 'expense', existing ? existing.id : 0);
        openSheet('dayExpenseSheet');
        window.smFocus($id('dayExpenseAmount'), { delay: 250 });
    }

    /* Carry one expense to another day.
     *
     * The save endpoint already takes a date for a row it is given by id, so
     * moving is that save with the day changed and everything else left
     * alone — no new address to defend, and an edit made while offline still
     * loses nothing. Both days are redrawn: the one it left and the one it
     * landed on, plus the cash pill in each header, which is counted from
     * these rows.
     */
    async function moveExpenseToDate(src, toDate, orderIds) {
        if (!mayEditBoard() || !src || !src.id) return;
        const fromDate = src.date;
        if (!fromDate || fromDate === toDate) return;
        const row = (DAY_EXPENSES[fromDate] || []).find((r) => String(r.id) === String(src.id));
        if (!row) return;
        try {
            const res = await api(U.dayExpenseSave(), {
                method: 'POST',
                body: {
                    expenseId: src.id,
                    expenseDate: toDate,
                    amount: Number(row.amount) || 0,
                    note: row.note || '',
                },
            });
            // The answer is the day it landed on; the day it left has to be
            // told separately, or the amount shows in both places until the
            // next reload.
            DAY_EXPENSES[toDate] = (res && res.data) || [];
            DAY_EXPENSES[fromDate] = (DAY_EXPENSES[fromDate] || []).filter((r) => String(r.id) !== String(src.id));
            /* The day it landed on answers in its own stored order, which
             * knows nothing about where the row was let go. `orderIds` is the
             * strip as the eye last saw it, so the row stays between the two
             * rows it was dropped between instead of jumping to the end. */
            if (orderIds && orderIds.length > 1) {
                const rows = DAY_EXPENSES[toDate];
                const seen = new Set();
                const ordered = [];
                orderIds.forEach((id) => {
                    const r = rows.find((x) => String(x.id) === String(id));
                    if (r && !seen.has(r.id)) { seen.add(r.id); ordered.push(r); }
                });
                rows.forEach((r) => { if (!seen.has(r.id)) ordered.push(r); });
                DAY_EXPENSES[toDate] = ordered;
            }
            renderExpenseBlockFor(fromDate);
            renderExpenseBlockFor(toDate);
            if (typeof paintDayCash === 'function') {
                $qsa(`#activitiesList .date-group[data-date="${fromDate}"], #activitiesList .date-group[data-date="${toDate}"]`)
                    .forEach((g) => paintDayCash(g));
            }
            if (orderIds && orderIds.length > 1) saveDxOrder('expense', toDate);
            toast('Expense moved to ' + prettyDateWords(toDate) + '.');
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    /* The order of one day's expenses, as the strip now stands.
     *
     * Sent after the DOM has already been rearranged, so the board never
     * waits on the network to show what a finger just did; a refusal says so
     * and the next render puts the saved order back. */
    async function saveDxOrder(kind, dateKey) {
        if (!mayEditBoard()) return;
        const spec = DX_KIND[kind] || DX_KIND.expense;
        const host = $qs(`#activitiesList .${spec.block}[data-date="${dateKey}"] .dx-list`);
        if (!host) return;
        const ids = $qsa(`[${spec.attr}]`, host).map((el) => Number(el.getAttribute(spec.attr)));
        if (ids.length < 2) return;
        // Keep the local copy in the order the eye is looking at, or the next
        // render of this day would undo the gesture. (Income keeps no local
        // copy — its strip is drawn from the answer each time.)
        if (kind === 'expense') {
            const rows = DAY_EXPENSES[dateKey] || [];
            DAY_EXPENSES[dateKey] = ids.map((id) => rows.find((r) => Number(r.id) === id)).filter(Boolean);
        }
        try {
            await api(kind === 'income' ? U.dayIncomeOrder() : U.dayExpenseOrder(), {
                method: 'POST',
                body: kind === 'income' ? { incomeDate: dateKey, ids } : { expenseDate: dateKey, ids },
            });
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    /* What tells the two strips apart.
     *
     * Everything below this line used to say "expense" and mean "a money row
     * on a day". The drag, the placeholder, the reorder and the move are the
     * same gesture over the same shape; only the attribute the row is keyed
     * by, the block it lives in and the colour of its card differ. Naming
     * that difference once is what let the income strip have all of it.
     */

    /* Where a dragged money row would live on the day under the cursor.
     *
     * Two things have to be true before a placeholder can be seen, and only
     * one of them was.
     *
     * A day with no expenses has no strip to slide into, so one is put up for
     * the length of the drag — the same card, drawn faint and dashed, holding
     * the row being carried and totalling it. It is thrown away when the drag
     * ends, whichever way it ends, because a real one is rendered from the
     * answer.
     *
     * And a day on this board starts FOLDED. A strip built inside a folded
     * day is built inside a nought-height box: the placeholder existed, was
     * correct, and could not be seen, which is the same as not being there.
     * So the day springs open under the dragged row exactly as it springs
     * open under a dragged card — and stays open, because after the drop
     * that is the day you are looking at.
     *
     * The strip is found INSIDE the group the cursor is over rather than by
     * asking the document for that date, so nothing depends on a day
     * appearing exactly once.
     */
    function dxOpenGroup(group) {
        if (!group || !group.classList.contains('is-folded')) return;
        group.classList.remove('is-folded');
        const d = (group.getAttribute('data-date') || '').trim();
        if (d) { OPEN_DAYS.add(d); saveOpenDays(); }
    }

    function dxListFor(group, kind) {
        if (!group) return null;
        const spec = DX_KIND[kind] || DX_KIND.expense;
        const dateKey = (group.getAttribute('data-date') || '').trim();
        if (!dateKey || dateKey === '__no-date__') return null;
        dxOpenGroup(group);
        const block = $qs('.' + spec.block, group);
        if (!block) return null;
        clearDxGhosts(block);   // a ghost the cursor has left is litter
        const list = $qs('.dx-list', block);
        if (list) return list;
        block.hidden = false;
        block.innerHTML = `<div class="${spec.card} dx-card-ghost">
            <div class="dx-head"><span>${spec.head}</span><span class="dx-total"></span></div>
            <div class="dx-list"></div>
        </div>`;
        return $qs('.dx-list', block);
    }

    /* ---- A strip has a place, and the place is remembered ----------------
     *
     * A day's money used to be pinned above its cards, so there was nothing
     * to remember. Now it can be put down between two activities, and the
     * number that says where lives on every row of that day (blockSort) —
     * on the same scale a card's sequenceOrder and a note's sortKey use, so
     * "between these two" is just a number between theirs. Empty means the
     * old place: the top of the day, above everything.
     */
    function blockSortOf(block) {
        const raw = (block?.getAttribute('data-block-sort') || '').trim();
        return raw === '' ? null : (parseInt(raw, 10) || 0);
    }

    /** Move every positioned strip into its day, at its number. */
    function placeMoneyBlocks(root) {
        $qsa(DX_BLOCK_SEL, root || document.getElementById('activitiesList') || document).forEach((block) => {
            const sort = blockSortOf(block);
            const group = block.closest('.date-group');
            const holder = group ? $qs('.date-activities', group) : null;
            if (!holder) return;
            if (sort === null) {
                /* Back to the top of the day: directly above the list of
                 * activities, which is where an unplaced strip has always sat.
                 * The anchor is the list itself rather than "the first block
                 * in here" — that can resolve to the very block being moved,
                 * and a node inserted before itself never goes anywhere. The
                 * two strips keep their order because they are walked in the
                 * order the page wrote them. */
                const inner = $qs('.date-body-inner', group);
                if (inner && block.parentNode !== inner) inner.insertBefore(block, holder);
                return;
            }
            const before = $qsa('.activity-card[data-id], .inline-note, .day-expense-block, .day-income-block', holder)
                .filter((el) => el !== block)
                .find((el) => {
                    const n = el.matches('.activity-card[data-id]') ? parseInt(el.getAttribute('data-sequence-order') || '0', 10)
                        : el.matches('.inline-note') ? parseInt(el.getAttribute('data-sort-key') || '0', 10)
                        : blockSortOf(el);
                    return n !== null && n > sort;
                });
            if (before) holder.insertBefore(block, before);
            else holder.appendChild(block);
        });
    }
    window.placeMoneyBlocks = placeMoneyBlocks;

    /** Which item a strip would be dropped above, by the cursor's height. */
    function blockDropPosition(container, cursorY) {
        const items = $qsa('.activity-card[data-id], .inline-note, .day-expense-block, .day-income-block', container)
            .filter((el) => !dragBlock || el !== dragBlock.block);
        for (const it of items) {
            const r = it.getBoundingClientRect();
            if (cursorY < r.top + r.height / 2) return it;
        }
        return null;
    }

    /** Put a strip back where it was picked up from. */
    function returnBlockHome(block) {
        if (!block || !blockOrigin || !blockOrigin.parent) return;
        if (blockOrigin.next && blockOrigin.next.parentNode === blockOrigin.parent) {
            blockOrigin.parent.insertBefore(block, blockOrigin.next);
        } else {
            blockOrigin.parent.appendChild(block);
        }
    }

    /* Re-read every strip's place from where it now sits, and keep it.
     *
     * A drop renumbers the day's cards from scratch (0, 10, 20…), so a strip
     * holding an old number can land somewhere else entirely once the board
     * is rebuilt from those numbers — the card you carefully dropped under it
     * ends up above it. Called while the strips are still standing where the
     * drop left them, so the number is read off the picture the eye just saw.
     * The day's inline notes have always done exactly this.
     */
    function syncBlockSortsIn(container) {
        if (!container || !mayEditBoard()) return;
        const date = (container.getAttribute('data-date') || '').trim();
        if (!date || date === '__no-date__') return;
        $qsa('.day-expense-block, .day-income-block', container).forEach((block) => {
            if (!$qs('.dx-row', block)) return;   // an empty strip has no place to keep
            const kind = block.classList.contains('day-income-block') ? 'income' : 'expense';
            const fresh = blockKeyFor(block);
            if (fresh === knownBlockSort(date, kind)) return;
            rememberBlockSort(date, kind, fresh);
            block.setAttribute('data-block-sort', String(fresh));
            saveBlockSort(kind, date, fresh);
        });
    }

    /** Tell the server where a strip sits now. Quietly: nothing moved. */
    async function saveBlockSort(kind, date, sort) {
        try {
            await api(U.dayMoneyBlockMove(), { method: 'POST', body: {
                kind, fromDate: date, toDate: date, blockSort: sort,
            } });
        } catch (_) { /* the next drop will try again */ }
    }

    /** The number a strip should carry, read off the neighbours it now has. */
    function blockKeyFor(block) {
        const orderOf = (n) => {
            if (!n || !n.matches) return null;
            if (n.matches('.activity-card[data-id]')) return parseInt(n.getAttribute('data-sequence-order') || '0', 10);
            if (n.matches('.inline-note')) return parseInt(n.getAttribute('data-sort-key') || '0', 10);
            if (n.matches(DX_BLOCK_SEL)) return blockSortOf(n);
            return null;
        };
        let prev = block.previousElementSibling, next = block.nextElementSibling;
        while (prev && orderOf(prev) === null) prev = prev.previousElementSibling;
        while (next && orderOf(next) === null) next = next.nextElementSibling;
        const p = orderOf(prev), n = orderOf(next);
        if (p === null && n === null) return 0;
        if (p === null) return n - 5;
        if (n === null) return p + 5;
        return Math.floor((p + n) / 2);
    }

    /* Carry a whole strip: to another day, to another place in this one, or
     * both at once. The server moves the rows and stamps the place on them;
     * the answer redraws both days. */
    async function moveMoneyBlock(kind, fromDate, toDate, blockSort) {
        if (!mayEditBoard()) return;
        try {
            const res = await api(U.dayMoneyBlockMove(), { method: 'POST', body: {
                kind, fromDate, toDate,
                blockSort: blockSort === null ? null : Number(blockSort),
            } });
            if (kind === 'expense') {
                DAY_EXPENSES[toDate] = (res && res.to) || [];
                if (fromDate !== toDate) DAY_EXPENSES[fromDate] = (res && res.from) || [];
                renderExpenseBlockFor(toDate);
                if (fromDate !== toDate) renderExpenseBlockFor(fromDate);
            } else {
                renderDayIncome(toDate);
                if (fromDate !== toDate) renderDayIncome(fromDate);
            }
            const stamp = (dateKey, val) => {
                rememberBlockSort(dateKey, kind, val);
                const sel = kind === 'income' ? '.day-income-block' : '.day-expense-block';
                $qsa(`#activitiesList ${sel}[data-date="${dateKey}"]`).forEach((el) => {
                    el.setAttribute('data-block-sort', val === null || val === undefined ? '' : String(val));
                });
            };
            stamp(toDate, res ? res.blockSort : null);
            if (fromDate !== toDate) stamp(fromDate, null);
            placeMoneyBlocks();
            repaintDayCash(fromDate);
            repaintDayCash(toDate);
            toast(fromDate === toDate
                ? (kind === 'income' ? 'Income list moved.' : 'Expense list moved.')
                : ((kind === 'income' ? 'Income' : 'Expenses') + ' moved to ' + prettyDateWords(toDate) + '.'));
        } catch (err) {
            toast(err.message, 'error');
            // The board guessed; the server said no. Put the guess back.
            if (kind === 'expense') { renderExpenseBlockFor(fromDate); renderExpenseBlockFor(toDate); }
            else { renderDayIncome(fromDate); renderDayIncome(toDate); }
            placeMoneyBlocks();
        }
    }

    /** A borrowed strip totals the one row it is holding. */
    function paintGhostTotal(row) {
        const card = row && row.closest('.dx-card-ghost');
        if (!card) return;
        const amt = $qs('.dx-amt', row);
        const total = $qs('.dx-total', card);
        if (amt && total) total.textContent = amt.textContent;
    }

    /** The ids of the strip a row is sitting in, top to bottom. */
    function dxOrderIn(row) {
        const list = row && row.closest('.dx-list');
        if (!list) return null;
        const attr = DX_KIND[dxKindOf(row)].attr;
        return $qsa(`[${attr}]`, list).map((el) => el.getAttribute(attr));
    }

    function clearDxGhosts(keepBlock) {
        $qsa('#activitiesList .dx-card-ghost').forEach((card) => {
            const block = card.closest('.day-expense-block, .day-income-block');
            if (keepBlock && block === keepBlock) return;
            card.remove();
            // A block that only ever held the ghost goes back to being empty,
            // which is what its own renderer would leave behind.
            if (block && !$qs('.dx-card', block)) { block.innerHTML = ''; block.hidden = true; }
        });
    }

    /** Put the row back where it was picked up from. */
    function restoreDraggedRow(row) {
        if (!row || !dxOrigin || !dxOrigin.parent) return;
        if (dxOrigin.next && dxOrigin.next.parentNode === dxOrigin.parent) {
            dxOrigin.parent.insertBefore(row, dxOrigin.next);
        } else {
            dxOrigin.parent.appendChild(row);
        }
        row.setAttribute('data-date', dxOrigin.date);
    }

    /** Drop `row` next to `over`, above or below by which half was hit. */
    function placeDxRow(row, over, y) {
        if (!row || !over || row === over) return false;
        const box = over.getBoundingClientRect();
        const below = y > box.top + box.height / 2;
        over.parentNode.insertBefore(row, below ? over.nextSibling : over);
        return true;
    }

    async function deleteExpense(dateKey, expenseId) {
        if (!mayEditBoard()) return;
        if (!expenseId) return;
        const ok = await confirmAction({
            title: 'Delete expense?',
            message: 'This extra expense will be removed from this day.',
            confirmText: 'Delete',
            danger: true,
        });
        if (!ok) return;
        try {
            const res = await api(U.dayExpenseDelete(), { method: 'DELETE', body: { expenseId } });
            DAY_EXPENSES[dateKey] = (res && res.data) || [];
            renderExpenseBlockFor(dateKey);
            toast('Expense deleted.');
        } catch (err) {
            toast(err.message, 'error');
        }
    }

    /* ---- One menu for a money row --------------------------------------
     *
     * A pencil and a cross on a row this size are two small targets and one
     * missing verb: moving an entry to another day was a drag and nothing
     * else, which a phone can do but only after finding out it can. The
     * kebab holds all three — edit, move, delete — and says which entry it
     * is talking about, so nothing has to be aimed at twice.
     */
    let dxMenuCtx = null;

    function openDxMenu(kind, id, dateKey, rowEl) {
        if (!mayEditBoard() || !id || !dateKey) return;
        dxMenuCtx = { kind, id: String(id), date: dateKey };
        ivnMoveCtx = null;   // the shared day list answers one asker at a time
        const amt = rowEl ? ($qs('.dx-amt', rowEl)?.textContent || '') : '';
        const note = rowEl ? ($qs('.dx-note', rowEl)?.textContent || '') : '';
        $id('dxMenuTitle').textContent = kind === 'income' ? 'Extra income' : 'Extra expense';
        $id('dxMenuWhat').innerHTML =
            `<span class="dxm-amt">${esc(amt.trim())}</span>`
            + `<span class="dxm-note">${esc(note.trim())}</span>`
            + `<span class="dxm-day">${esc(prettyDateFull(dateKey))}</span>`;
        openSheet('dxMenuSheet');
    }

    /** Every day this board can show, in order — the days a row can go to. */
    function boardDays() {
        const out = [];
        $qsa('#activitiesList .date-group[data-date], #activitiesList .rest-day-marker[data-date]')
            .forEach((el) => {
                const d = (el.getAttribute('data-date') || '').trim();
                if (d && d !== '__no-date__' && out.indexOf(d) === -1) out.push(d);
            });
        return out.sort();
    }

    function openDxMove() {
        if (!dxMenuCtx) return;
        const { date } = dxMenuCtx;
        const body = $id('dxMoveBody');
        $id('dxMoveSubtitle').textContent = (dxMenuCtx.kind === 'income' ? 'Income' : 'Expense')
            + ', now on ' + prettyDateFull(date);
        const days = boardDays();
        body.innerHTML = days.map((d) => {
            const cur = d === date;
            // "Thu, Mar 5, 2026" → the weekday in its own column, the date after it.
            const dow = prettyDateFull(d).split(',')[0];
            return `<button type="button" class="dxm-day-btn${cur ? ' is-current' : ''}"${cur ? ' disabled' : ''} data-dxm-date="${esc(d)}">
                <span class="dxm-dow">${esc(dow)}</span>
                <span class="min-w-0">${esc(prettyDate(d))}</span>
                ${cur ? '<span class="dxm-tag">Now here</span>' : ''}
            </button>`;
        }).join('') || '<p class="text-sm text-gray-500">This board has no other days yet.</p>';
        openSheet('dxMoveSheet');
        // Land the list on the day it is leaving, not on the first of the season.
        setTimeout(() => $qs('.dxm-day-btn.is-current', body)?.scrollIntoView({ block: 'center' }), 60);
    }

    /** Delete one income entry from the strip, asking first. */
    async function deleteIncomeRow(dateKey, id) {
        if (!mayEditBoard() || !id) return;
        const ok = window.confirmAction
            ? await confirmAction({ title: 'Delete this income?', message: 'It will no longer count towards the day.', confirmText: 'Delete', danger: true })
            : confirm('Delete this income?');
        if (!ok) return;
        try {
            await api(U.dayIncomeDelete(id), { method: 'DELETE', body: { incomeId: id } });
            renderDayIncome(dateKey);
            repaintDayCash(dateKey);
            toast('Income deleted.');
        } catch (err) { toast(err.message, 'error'); }
    }

    /* Carry one income entry to another day.
     *
     * The same trick the expenses use: the save endpoint takes a date for a
     * row it already knows by id, so a move is that save with the day changed
     * — no second endpoint to write and defend. */
    async function moveIncomeToDate(id, fromDate, toDate, orderIds) {
        if (!mayEditBoard() || !id || !toDate || fromDate === toDate) return;
        try {
            const list = await api(`${U.dayIncomeList()}&incomeDate=${encodeURIComponent(fromDate)}`);
            const r = (list.data || []).find((x) => String(x.id) === String(id));
            if (!r) { toast('That income is no longer on this day.', 'error'); return; }
            await api(U.dayIncomeSave(), { method: 'POST', body: {
                incomeId: id,
                incomeDate: toDate,
                amount: Number(r.amount) || 0,
                title: r.title || '',
                note: r.note || '',
            } });
            /* The new day answers in its own stored order, which knows nothing
             * about where the row was let go. Told first, then drawn — the
             * strip is rendered from the server each time, so an order sent
             * after the redraw would arrive too late to be seen. */
            if (orderIds && orderIds.length > 1) {
                try {
                    await api(U.dayIncomeOrder(), { method: 'POST', body: { incomeDate: toDate, ids: orderIds.map(Number) } });
                } catch (_) { /* the move stands even if the order does not */ }
            }
            renderDayIncome(fromDate);
            renderDayIncome(toDate);
            repaintDayCash(fromDate);
            repaintDayCash(toDate);
            toast('Income moved to ' + prettyDateWords(toDate) + '.');
        } catch (err) { toast(err.message, 'error'); }
    }

    /** The header pill that counts a day's money, redrawn. */
    function repaintDayCash(dateKey) {
        if (typeof paintDayCash !== 'function') return;
        $qsa(`#activitiesList .date-group[data-date="${dateKey}"]`).forEach((g) => paintDayCash(g));
    }

    document.addEventListener('click', (e) => {
        const act = e.target.closest('[data-dxm]');
        if (act && dxMenuCtx) {
            e.preventDefault();
            const { kind, id, date } = dxMenuCtx;
            const what = act.getAttribute('data-dxm');
            // One sheet on screen at a time: the day list replaces the menu
            // rather than stacking on it, which showed two headers at once.
            closeSheet('dxMenuSheet');
            if (what === 'move') { openDxMove(); return; }
            if (what === 'edit') {
                if (kind === 'income') openDayIncome(date, id);
                else openExpenseSheet(date, id);
            } else if (what === 'delete') {
                if (kind === 'income') deleteIncomeRow(date, id);
                else deleteExpense(date, id);
            }
            return;
        }
        const day = e.target.closest('[data-dxm-date]');
        if (day && dxMenuCtx) {
            e.preventDefault();
            const to = day.getAttribute('data-dxm-date');
            const { kind, id, date } = dxMenuCtx;
            closeSheet('dxMoveSheet');
            closeSheet('dxMenuSheet');
            if (kind === 'income') moveIncomeToDate(id, date, to);
            else moveExpenseToDate({ id, date }, to);
            return;
        }
    });

    // Delegated: add/edit/delete buttons live inside dynamically-rendered strips.
    document.addEventListener('click', (e) => {
        const hdrExp = e.target.closest('.day-expense-btn');
        if (hdrExp) { e.preventDefault(); openExpenseSheet(hdrExp.getAttribute('data-date') || '', ''); return; }
        const add = e.target.closest('[data-expense-add]');
        if (add) { openExpenseSheet(add.getAttribute('data-expense-add') || '', ''); return; }
        const edit = e.target.closest('[data-expense-edit]');
        if (edit) { openExpenseSheet(edit.getAttribute('data-date') || '', edit.getAttribute('data-expense-edit')); return; }
        const del = e.target.closest('[data-expense-del]');
        if (del) { deleteExpense(del.getAttribute('data-date') || '', del.getAttribute('data-expense-del')); return; }
        // Either strip's kebab: one door for editing, moving and deleting.
        const kebab = e.target.closest('[data-dx-menu]');
        if (kebab) {
            e.preventDefault();
            openDxMenu(kebab.getAttribute('data-dx-menu'), kebab.getAttribute('data-dx-id'),
                       (kebab.getAttribute('data-date') || '').trim(), kebab.closest('.dx-row'));
            return;
        }
    });

    $id('dayExpenseSaveBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const dateKey = $id('dayExpenseDate').value;
        const expenseId = $id('dayExpenseId').value;
        const amount = parseFloat($id('dayExpenseAmount').value);
        const note = $id('dayExpenseNote').value.trim();
        if (!dateKey) return;
        if (Number.isNaN(amount) || amount < 0) { toast('Enter a valid amount.', 'error'); return; }
        btn.disabled = true;
        const origLabel = btn.innerHTML;
        btn.innerHTML = '<svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg> Saving…';
        try {
            const res = await api(U.dayExpenseSave(), {
                method: 'POST',
                body: { expenseId: expenseId || '', expenseDate: dateKey, amount, note, tags: window.smTags ? smTags.value($id('dayExpenseTagsMount')) : [] },
            });
            DAY_EXPENSES[dateKey] = (res && res.data) || [];
            renderExpenseBlockFor(dateKey);
            toast(res.message || 'Expense saved.');
            closeSheet('dayExpenseSheet');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origLabel;
        }
    });

    $id('dayExpenseDeleteBtn')?.addEventListener('click', (e) => {
        const dateKey = $id('dayExpenseDate').value;
        const expenseId = $id('dayExpenseId').value;
        if (!expenseId) return;
        closeSheet('dayExpenseSheet');
        deleteExpense(dateKey, expenseId);
    });

    /* ================================================================
     * 9c. WEATHER — per-lot 6-day forecast (Open-Meteo, server-cached).
     * Chips on the current-week date headers (+ empty rest days), and a
     * modal listing each lot's own forecast. Fetched once, after paint.
     * ================================================================ */
    (function activityWeather() {
        let WX = null;            // { locations, lots }
        let wxByDate = null;      // isoDate → [{ key, place, day }]  (distinct locations)
        let WX_LOT_PLACE = {};    // lotId → locationKey
        let loaded = false;

        let loadedHours = false;
        /* The day-header chips only need days, and hours would treble that
           payload on every board load — so they are fetched once, when the
           sheet that shows them is actually opened. */
        async function ensureWeather(withHours) {
            if (loaded && (!withHours || loadedHours)) return WX;
            loaded = true;
            if (withHours) loadedHours = true;
            try {
                const res = await fetch(U.weather() + (withHours ? '&hourly=1' : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json();
                WX = (json && json.success && json.data) ? json.data : null;
                // Every load writes the forecast to the store; take the dates
                // it wrote so the day menu offers them without a reload.
                (WX && WX.savedDates || []).forEach((d) => window.SAVED_WX_DATES?.add(d));
                // A day that just gained a reading may have gained its dots
                // with it, for a worker who holds no other pen.
                window.syncDayKebabs?.();
            } catch (_) { if (!withHours) WX = null; }
            buildByDate();
            // Answered, one way or the other — the board can be shown now.
            window.boardVeilStep?.('weather');
            return WX;
        }

        function buildByDate() {
            wxByDate = {};
            if (!WX || !WX.locations) return;
            Object.entries(WX.locations).forEach(([key, loc]) => {
                if (!loc || loc.ok === false || !loc.days) return;
                loc.days.forEach((d) => {
                    (wxByDate[d.date] = wxByDate[d.date] || []).push({ key, place: loc.place, day: d });
                });
            });
            // Which place each lot sits in, so a day can be shown the weather
            // for the ground its work is actually on.
            WX_LOT_PLACE = {};
            (WX.lots || []).forEach((lot) => {
                if (lot && lot.id && lot.locationKey) WX_LOT_PLACE[String(lot.id)] = lot.locationKey;
            });
            // Per-lot, per-date forecast for the day-reminder rain rule.
            const perLot = {};
            (WX.lots || []).forEach((lot) => {
                const loc = lot.locationKey ? WX.locations[lot.locationKey] : null;
                if (!loc || loc.ok === false || !loc.days) return;
                const m = {};
                loc.days.forEach((d) => { m[d.date] = d; });
                perLot[lot.id] = m;
            });
            WX_BY_LOT_DATE = perLot;
            if (typeof refreshDayWarnings === 'function') refreshDayWarnings();
        }

        /* Which sky, over which ground, and how warm. An icon on its own was
         * tried and is not enough: two lots with different weather look
         * identical when both are a cloud, and the place name is half the
         * point of having a forecast per lot at all. */
        function wxChip(place, d) {
            const bits = [esc(place), esc(d.text)];
            if (d.max != null) bits.push(d.max + '°' + (d.min != null ? '/' + d.min + '°' : ''));
            if (d.pop != null) bits.push('💧' + d.pop + '%');
            const label = bits.join(' · ');
            return `<span class="wx-chip js-wx-chip" title="${label}" aria-label="${label}">`
                + `<span class="wx-emoji">${d.emoji}</span><span class="wx-loc">${esc(place)}</span>`
                + (d.max != null ? `<span class="wx-temp">${d.max}°</span>` : '') + '</span>';
        }

        /**
         * The forecast for one day.
         *
         * Only the places that day's work is actually on: a day whose single
         * activity is in Apartado has no use for Masin's sky, and a row of
         * forecasts for ground nobody is standing on is worse than noise —
         * it is wrong often enough to be believed.
         *
         * A day with no lot-specific work (or no work at all) falls back to
         * every place, because nothing has said otherwise.
         */
        function stripFor(dateKey, scope) {
            let list = wxByDate && wxByDate[dateKey];
            if (!list || !list.length) return null;

            if (scope) {
                const wanted = new Set();
                scope.querySelectorAll('.activity-card [data-lot-id]').forEach((tag) => {
                    const key = WX_LOT_PLACE[String(tag.getAttribute('data-lot-id'))];
                    if (key) wanted.add(key);
                });
                if (wanted.size) {
                    const only = list.filter((x) => wanted.has(x.key));
                    if (only.length) list = only;
                }
            }

            const strip = document.createElement('div');
            strip.className = 'date-header-weather scroll-chips';
            // What it was built for, so a day that later gains or loses a lot
            // can be told apart from one that has not changed.
            strip.dataset.wxFor = list.map((x) => x.key).sort().join(',');
            strip.innerHTML = list.map((x) => wxChip(x.place, x.day)).join('');
            return strip;
        }

        /** The places a day's work is on right now, as stripFor would compute them. */
        function placesFor(dateKey, scope) {
            const list = (wxByDate && wxByDate[dateKey]) || [];
            const wanted = new Set();
            scope.querySelectorAll('.activity-card [data-lot-id]').forEach((tag) => {
                const key = WX_LOT_PLACE[String(tag.getAttribute('data-lot-id'))];
                if (key) wanted.add(key);
            });
            const only = wanted.size ? list.filter((x) => wanted.has(x.key)) : list;
            return (only.length ? only : list).map((x) => x.key).sort().join(',');
        }

        /* A farm with many lots has many forecasts, and on a phone the strip
           then runs off the edge — a row of chips you can only reach by
           swiping something most people never try. When it genuinely does not
           fit, it becomes one button showing the day's first sky, which opens
           the full per-lot forecast. Measured, not guessed: only a strip that
           actually overflows is folded away. */
        function collapseIfCramped(strip) {
            if (!window.matchMedia('(max-width: 767px)').matches) return;
            // Two frames: the first lets the break and the cost pill take their
            // places, the second measures what is left. One frame measured a
            // half-built row and folded strips that fit perfectly well.
            requestAnimationFrame(() => requestAnimationFrame(() => {
                if (!strip.isConnected || strip.scrollWidth <= strip.clientWidth + 4) return;
                const first = strip.querySelector('.wx-emoji');
                const n = strip.querySelectorAll('.js-wx-chip').length;
                // One forecast is never worth hiding. "Weather 1" tells you
                // nothing you did not already know — the day has weather —
                // where the chip itself tells you what it is. If it is a
                // little too wide it can scroll, which is what the strip is
                // for.
                if (n <= 1) return;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wx-mini-btn';
                btn.title = 'Weather for each lot';
                btn.setAttribute('aria-label', 'Weather for each lot');
                // "3 lots", not "Weather 3": the icon already says weather,
                // and the number means places, which the word never did.
                btn.innerHTML = '<span class="wx-emoji">' + (first ? first.textContent : '⛅') + '</span>'
                    + '<span>' + n + ' lots</span>';
                btn.dataset.wxFor = strip.dataset.wxFor || '';
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();          // not a fold of the day
                    $id('weatherBtn')?.click();
                });
                strip.replaceWith(btn);
            }));
        }

        // Decorate every in-window date header + empty rest-day marker.
        // A day already wearing its forecast, in either form. The strip becomes
        // a button when it does not fit (see collapseIfCramped), so looking
        // only for the strip meant a collapsed day counted as bare — and got
        // decorated again, and again, because the replacement is itself a DOM
        // change that wakes this up. That is where "Weather 1  Weather 1" came
        // from.
        const WX_ANY = '.date-header-weather, .wx-mini-btn';

        function renderHeaderWeather() {
            if (!wxByDate) return;
            $qsa('#activitiesList .date-group[data-date]').forEach((g) => {
                const header = $qs('.date-header', g);
                if (! header) return;
                // Heal a header that already collected duplicates, so a board
                // showing them does not need a reload to come right.
                const dateKey = (g.getAttribute('data-date') || '').trim();
                const already = header.querySelectorAll(WX_ANY);
                if (already.length) {
                    for (let i = 1; i < already.length; i++) already[i].remove();
                    // Move an activity to another lot and the day is about
                    // different ground now — the forecast has to follow.
                    const want = placesFor(dateKey, g);
                    if ((already[0].dataset.wxFor || '') === want) return;
                    already[0].remove();
                }
                const strip = stripFor(dateKey, g);
                if (!strip) return;
                // The break first: without it the strip lands on the crowded
                // top row for a moment, and measuring it there is what folded
                // forecasts that had a whole line waiting for them.
                window.__ensureRowBreak?.(header, true);
                header.appendChild(strip);
                collapseIfCramped(strip);
                /* The forecast is the last of the three facts to arrive, so
                 * this is the moment the line is finally whole — and the
                 * moment a day that fit without it may no longer. Read off
                 * the pill rather than asked of the painter: this block runs
                 * in its own scope, which is why the helpers around it are
                 * reached through window. */
                const lotCount = Number(header.querySelector('.date-header-stage:not([hidden])')?.dataset.lots);
                window.__fitDayFacts?.(header, lotCount);
            });
            $qsa('#activitiesList .rest-day-marker[data-date]').forEach((m) => {
                const seen = m.querySelectorAll(WX_ANY);
                if (seen.length) {
                    for (let i = 1; i < seen.length; i++) seen[i].remove();
                    return;
                }
                const strip = stripFor((m.getAttribute('data-date') || '').trim());
                if (!strip) return;
                strip.classList.add('rest-day-weather');
                (m.querySelector('.grow') || m).appendChild(strip);
            });
        }

        /* The sheet shows the SAME panels as the Weather module — the six
           days, and the hours inside whichever one you open — through the
           shared renderer, so there is one implementation of the forecast
           rather than two that drift. */
        function renderModal() {
            const body = $id('weatherBody');
            if (!body || typeof window.wxRenderPanels !== 'function') return;
            window.wxRenderPanels(body, WX || {});
        }

        async function openModal() {
            openSheet('weatherSheet');
            await ensureWeather(true);
            renderModal();
        }
        $id('weatherBtn')?.addEventListener('click', openModal);
        document.addEventListener('click', (e) => { if (e.target.closest('.js-wx-chip')) { e.preventDefault(); openModal(); } });

        // A named way in, so the board can ask for a redraw after it has
        // rearranged itself rather than waiting to be noticed.
        window.__wxRepaint = renderHeaderWeather;

        /* Folding is a decision about the width available, and that changes:
           turn the phone, or open the same board on a wider screen, and a
           button that was the right answer is now hiding chips that fit. The
           buttons are dropped on resize so the next pass measures again. */
        let wxResize = null;
        window.addEventListener('resize', () => {
            clearTimeout(wxResize);
            wxResize = setTimeout(() => {
                $qsa('#activitiesList .wx-mini-btn').forEach((b) => b.remove());
                renderHeaderWeather();
            }, 200);
        });

        // Re-decorate whenever the board changes (add activity, new day, a
        // rest-day turning into a group, drag/reorder, calendar → list…).
        // renderHeaderWeather() is idempotent, so re-running is safe + cheap.
        const list = document.getElementById('activitiesList');
        if (list && window.MutationObserver) {
            let pending = false;
            new MutationObserver((records) => {
                // Ignore what the two decorators do to each other: the cash
                // line's break element and the forecast's own collapse are
                // both DOM changes, and reacting to them is how a loop starts.
                if (records.every(ownBookkeeping)) return;
                if (pending) return;
                pending = true;
                requestAnimationFrame(() => { pending = false; renderHeaderWeather(); });
            }).observe(list, { childList: true, subtree: true });
        }

        // On load: fetch once (after paint), then decorate the headers.
        (async () => { await ensureWeather(); renderHeaderWeather(); })();
    })();

    /* ================================================================
     * 10. PROGRESS MARKERS ("resume here" bookmarks)
     * ================================================================ */

    function _markerInfoFor(dateKey) {
        const row = $qs(`#activitiesList .progress-marker[data-date="${dateKey}"]`);
        if (!row) return null;
        return {
            id: row.getAttribute('data-marker-id') || '',
            note: ($qs('.progress-marker-note', row)?.textContent || '').trim(),
        };
    }

    function _refreshProgressMarkerUI(dateKey, info) {
        const btn = $qs(`#activitiesList .date-marker-btn[data-date="${dateKey}"]`);
        const row = $qs(`#activitiesList .progress-marker[data-date="${dateKey}"]`);
        if (!info) {
            if (btn) {
                btn.classList.remove('has-marker');
                btn.title = 'Add a resume here marker after this day';
            }
            row?.remove();
            return;
        }
        if (btn) {
            btn.classList.add('has-marker');
            btn.title = 'Edit the resume here marker';
        }
        const html = buildMarkerHtml(dateKey, info);
        if (row) {
            row.outerHTML = html;
        } else {
            const group = $qs(`#activitiesList .date-group[data-date="${dateKey}"]`);
            if (group) {
                group.insertAdjacentHTML('afterend', html);
            } else {
                $id('activitiesList').insertAdjacentHTML('beforeend', html);
            }
        }
    }

    function openMarkerSheet(dateKey) {
        const info = _markerInfoFor(dateKey);
        $id('progressMarkerDate').value = dateKey;
        $id('progressMarkerId').value = info ? info.id : '';
        $id('markerSheetDate').textContent = prettyDateFull(dateKey);
        $id('progressMarkerNote').value = info ? info.note : '';
        $id('markerSheetTitle').textContent = info ? 'Edit resume here marker' : 'Add resume here marker';
        $id('progressMarkerClearBtn').classList.toggle('hidden', !info);
        openSheet('markerSheet');
        window.smFocus($id('progressMarkerNote'), { delay: 250 });
    }

    document.addEventListener('click', async (e) => {
        const openBtn = e.target.closest('.date-marker-btn, .progress-marker-edit-btn');
        if (openBtn) {
            e.preventDefault();
            // Ask before the sheet opens, not after they have written in it.
            if (!mayEditBoard()) return;
            const dateKey = (openBtn.getAttribute('data-date') || '').trim();
            if (dateKey && dateKey !== '__no-date__') openMarkerSheet(dateKey);
            return;
        }
        const delBtn = e.target.closest('.progress-marker-delete-btn');
        if (delBtn) {
            e.preventDefault();
            if (!mayEditBoard()) return;
            const markerId = delBtn.getAttribute('data-marker-id') || '';
            const dateKey = (delBtn.getAttribute('data-date') || '').trim();
            if (!markerId) return;
            const ok = await confirmAction({
                title: 'Remove resume here marker',
                message: `Remove the marker on ${prettyDateFull(dateKey)}?`,
                detail: 'Its note, if any, is removed too.',
                confirmText: 'Remove Marker',
            });
            if (!ok) return;
            try {
                await api(U.markerDelete(markerId), { method: 'DELETE' });
                _refreshProgressMarkerUI(dateKey, null);
                toast('Marker removed.');
            } catch (err) {
                toast(err.message, 'error');
            }
        }
    });

    $id('progressMarkerSaveBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const dateKey = $id('progressMarkerDate').value;
        const content = $id('progressMarkerNote').value;
        if (!dateKey) return;
        btn.disabled = true;
        try {
            const res = await api(U.markerSave(), { method: 'POST', body: { markerDate: dateKey, noteContent: content || '' } });
            const data = res.data || {};
            _refreshProgressMarkerUI(dateKey, { id: String(data.id || ''), note: data.noteContent || '' });
            toast('Marker saved.');
            closeSheet('markerSheet');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    $id('progressMarkerClearBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const dateKey = $id('progressMarkerDate').value;
        const markerId = $id('progressMarkerId').value;
        if (!markerId) return;
        btn.disabled = true;
        try {
            await api(U.markerDelete(markerId), { method: 'DELETE' });
            _refreshProgressMarkerUI(dateKey, null);
            toast('Marker removed.');
            closeSheet('markerSheet');
        } catch (err) {
            toast(err.message, 'error');
        } finally {
            btn.disabled = false;
        }
    });

    /* ================================================================
     * 11. DRAG & DROP (desktop) — reorder within a date, move across
     * dates, or drop onto a rest-day marker. Multi-day cards keep their
     * duration; all groups renumber sequenceOrder = idx * 10; one POST.
     * ================================================================ */

    /* Take the fade off everything on the board.
     *
     * A dragged card is faded by a class, and the class was taken off again
     * by asking dragend's own target for it. That target is the card — until
     * the drop rebuilds the board: reorderAndRenumberActivities() empties
     * #activitiesList and re-appends the very node being dragged, and a
     * source node detached mid-drag can cost the browser its dragend target.
     * Nothing then removed the class, and the card sat there see-through
     * until the next reload. Sweeping the board asks no such favour.
     */
    function clearDragFades() {
        $qsa('#activitiesList .dragging').forEach((el) => el.classList.remove('dragging'));
    }

    let dragSourceCard = null;
    let dragOrigin = null;
    let dragBoardSnapshot = null;
    let dragGroupDate = null; // set while dragging a date header (whole-day move)
    let dragNoteDate = null;   // set while dragging a date-note block to another day
    let dragDx = null;         // {kind, id, date} while a money row is in the air
    let dragBlock = null;      // {kind, date, block} while a whole strip is
    let blockOrigin = null;    // where that strip sat before it was picked up
    let dxOrigin = null;       // where that row sat before it was picked up
    let dragMarkerDate = null; // set while dragging a resume-here marker to another day

    // Spinner + dim on the block whose save is in flight; a landing animation
    // on arrival so a moved note/marker never blank-snaps into place.
    function _setMoving(el, on) {
        if (!el) return;
        el.classList.toggle('is-moving', on);
        if (on) {
            if (!el.querySelector('.note-move-spin')) {
                const s = document.createElement('span');
                s.className = 'note-move-spin';
                s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" d="M12 3a9 9 0 109 9"/></svg>';
                el.appendChild(s);
            }
        } else {
            el.querySelector('.note-move-spin')?.remove();
        }
    }
    function _land(el) { if (!el) return; el.classList.remove('note-landed'); void el.offsetWidth; el.classList.add('note-landed'); }

    // Move a date note to another day: write it on the target, clear the source.
    async function moveNoteToDate(sourceDate, targetDate) {
        if (!sourceDate || !targetDate || sourceDate === targetDate) return;
        // Two writes wearing a drag — a save on the target day and a delete on
        // the source — and neither goes anywhere near the pencil and ✕ the gate
        // greys out. This drop is something the person just did, so say why.
        if (!mayWriteNotes()) return;
        const content = _dateNoteContentFor(sourceDate);
        // The attachments move WITH the note — posting only the words was
        // silently deleting every chip the note carried, and a chips-only
        // note could not be moved at all.
        const media = _dateNoteMediaFor(sourceDate);
        if (!content && !media.length) return;
        if (_dateNoteContentFor(targetDate) || _dateNoteMediaFor(targetDate).length) { toast('That day already has a note.', 'error'); return; }
        const srcBlk = $qs(`#activitiesList .date-note-block[data-date="${sourceDate}"]`);
        _setMoving(srcBlk, true);
        try {
            const mediaSend = media.map((m) => ({ type: m.type, path: m.path, poster: m.poster || null, strokes: m.strokes || null, saveId: m.saveId || null }));
            const moved = await api(U.dateNoteSave(), { method: 'POST', body: { noteDate: targetDate, noteContent: content, media: mediaSend } });
            await api(U.dateNoteDelete(), { method: 'DELETE', body: { noteDate: sourceDate, noteIds: _dateNoteIdsFor(sourceDate) } });
            _setMoving(srcBlk, false);
            _setDateNoteId(sourceDate, 0);
            _setDateNoteId(targetDate, moved && moved.data && moved.data.id);
            _refreshDateNoteUI(sourceDate, '', []);
            _refreshDateNoteUI(targetDate, content, media);
            _land($qs(`#activitiesList .date-note-block[data-date="${targetDate}"]`));
            toast('Note moved to ' + prettyDateWords(targetDate) + '.');
        } catch (err) { _setMoving(srcBlk, false); toast(err.message || 'Could not move the note.', 'error'); }
    }

    // Move a resume-here marker to another day (carries its note along).
    async function moveMarkerToDate(sourceDate, targetDate) {
        // Dragging a marker is two writes wearing one gesture — a save on the
        // new day and a delete on the old — and neither asked whether this
        // account may write. A drop is deliberate, so say why nothing moved.
        if (!mayEditBoard()) return;
        if (!sourceDate || !targetDate || sourceDate === targetDate) return;
        const info = _markerInfoFor(sourceDate);
        if (!info) return;
        if (_markerInfoFor(targetDate)) { toast('That day already has a marker.', 'error'); return; }
        const srcMk = $qs(`#activitiesList .progress-marker[data-date="${sourceDate}"]`);
        _setMoving(srcMk, true);
        try {
            const res = await api(U.markerSave(), { method: 'POST', body: { markerDate: targetDate, noteContent: info.note || '' } });
            if (info.id) { try { await api(U.markerDelete(info.id), { method: 'DELETE' }); } catch (_) { /* best effort */ } }
            _setMoving(srcMk, false);
            _refreshProgressMarkerUI(sourceDate, null);
            _refreshProgressMarkerUI(targetDate, { id: (res.data && res.data.id) || info.id, note: info.note || '' });
            _land($qs(`#activitiesList .progress-marker[data-date="${targetDate}"]`));
            toast('Marker moved to ' + prettyDateWords(targetDate) + '.');
        } catch (err) { _setMoving(srcMk, false); toast(err.message || 'Could not move the marker.', 'error'); }
    }

    /* ================================================================
     * 11a. INLINE STICKY NOTES — multiple per day, dropped between cards.
     * ================================================================ */
    let dragInlineEl = null;

    const NOTES_DRAW_URL = SRV.x_notes_hub_draw;
    const INLINE_GRIP = '<span class="inline-note-grip" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor" class="w-3.5 h-3.5"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg></span>';
    const INLINE_TAG = '<span class="inline-note-tag" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2zM9 8h6M9 12h6M9 16h3"/></svg>Note</span>';
    /* One door, three dots — the same one an expense row has.
     * A pencil and a bin sitting on every note was two permanent buttons on
     * something whose whole job is to be read, and on a phone they were big
     * enough to crowd the words they belonged to. What can be done to a note
     * lives behind the dots now, in a sheet that says which note it means. */
    const NOTE_KEBAB = '<button type="button" class="note-kebab" title="Note options" aria-label="Note options"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg></button>';

    function inlineMediaCells(mediaArr) {
        return window.noteMediaCells ? window.noteMediaCells(mediaArr) : '';
    }
    function inlineNoteMedia(el) {
        try { return JSON.parse(el.getAttribute('data-media') || '[]'); } catch (_) { return []; }
    }
    /** Attachments as chips. Twin of note-attachments.blade.php. */
    function inlineAttachments(mediaArr) {
        return window.noteAttachmentChips
            ? window.noteAttachmentChips(mediaArr || [])
            : inlineMediaCells(mediaArr);
    }
    function inlineTitleHtml(title) {
        return title ? '<div class="inline-note-title">' + esc(title) + '</div>' : '';
    }
    function setInlineNoteData(el, bodyHtml, mediaArr, title) {
        const old = el.querySelector('.inline-note-title');
        if (old) old.remove();
        const body = el.querySelector('.inline-note-body');
        body.innerHTML = bodyHtml || '';
        if (title) body.insertAdjacentHTML('beforebegin', inlineTitleHtml(title));
        el.querySelector('.inline-note-media').innerHTML = inlineAttachments(mediaArr);
        el.setAttribute('data-media', JSON.stringify(mediaArr || []));
        el.setAttribute('data-title', title || '');
        paintInlineNoteTags(el);
        // New words, new name: the head is built again rather than kept.
        if (typeof dressNote === 'function') dressNote(el);
    }

    /** Remember what a note points at, and show it. */
    function setInlineNoteTags(el, lotId, activityId) {
        if (!el) return;
        if (lotId) el.setAttribute('data-lot-id', lotId); else el.removeAttribute('data-lot-id');
        if (activityId) el.setAttribute('data-activity-id', activityId); else el.removeAttribute('data-activity-id');
        paintInlineNoteTags(el);
    }

    /** Draw (or clear) the chips that say what a note is about. */
    function paintInlineNoteTags(el) {
        if (!el) return;
        const html = noteTagChips(
            parseInt(el.getAttribute('data-lot-id') || '', 10) || null,
            parseInt(el.getAttribute('data-activity-id') || '', 10) || null,
        );
        let host = el.querySelector('.inline-note-tags');
        if (!html) { host?.remove(); return; }
        if (!host) {
            host = document.createElement('div');
            host.className = 'inline-note-tags';
            const body = el.querySelector('.inline-note-body');
            body ? body.before(host) : el.appendChild(host);
        }
        host.innerHTML = html;
    }

    function buildInlineNote(id, bodyHtml, mediaArr, date, title) {
        const el = document.createElement('div');
        el.className = 'inline-note';
        if (id) el.setAttribute('data-inline-note', id);
        el.setAttribute('data-date', date);
        el.setAttribute('data-sort-key', '0');
        el.setAttribute('data-media', JSON.stringify(mediaArr || []));
        el.setAttribute('data-title', title || '');
        el.setAttribute('title', MAY_DRAG_NOTE ? 'Drag the grip to move · tap the dots for options' : 'Tap the dots for options');
        el.innerHTML = (MAY_DRAG_NOTE ? INLINE_GRIP : '') + INLINE_TAG
            + inlineTitleHtml(title)
            + '<div class="inline-note-body">' + (bodyHtml || '') + '</div>'
            + '<div class="inline-note-media">' + inlineAttachments(mediaArr) + '</div>'
            + NOTE_KEBAB;
        return el;
    }

    // A note's key sits between its DOM neighbours' orders (card seq or note key).
    function inlineNoteKey(el) {
        const orderOf = (n) => {
            if (!n || !n.matches) return null;
            if (n.matches('.activity-card[data-id]')) return parseInt(n.getAttribute('data-sequence-order') || '0', 10);
            if (n.matches('.inline-note')) return parseInt(n.getAttribute('data-sort-key') || '0', 10);
            if (n.matches('.ivn-row[data-sort-key]')) return parseInt(n.getAttribute('data-sort-key') || '0', 10);
            return null;
        };
        let prev = el.previousElementSibling, next = el.nextElementSibling;
        while (prev && orderOf(prev) === null) prev = prev.previousElementSibling;
        while (next && orderOf(next) === null) next = next.nextElementSibling;
        const p = orderOf(prev), n = orderOf(next);
        if (p === null && n === null) return 0;
        if (p === null) return n - 5;
        if (n === null) return p + 5;
        return Math.floor((p + n) / 2);
    }

    function inlineDragPosition(container, cursorY, exclude) {
        exclude = exclude || dragInlineEl;
        const items = $qsa('.activity-card[data-id], .inline-note, .ivn-row', container).filter((c) => c !== exclude);
        for (const it of items) { const r = it.getBoundingClientRect(); if (cursorY < r.top + r.height / 2) return it; }
        return null;
    }

    /* The writer is the gate, not the button. Every route into an inline note
       ends here — the editor, the pointer drag, the HTML5 drag, the touch drag,
       the re-key after a reorder — so a route added later inherits the rule
       instead of forgetting it. Silent, and answering false: the gestures a
       person actually started say their own piece, the reflow at render time is
       nobody's doing, and callers that move something on the board first need a
       yes/no so they can put it back. */
    async function saveInlineNote(el, date, key) {
        /* The notebook's pen writes these, and so does the pen for what the
           note CARRIES: a day note is how a drawing or a map is filed onto a
           day, and a worker given either of those was allowed through the door
           and stopped at the desk. The server says the same — see the
           inline-note.save rule in WorkerModuleAccess. */
        if (!MAY_NOTE && !MAY_DRAW && !MAY_MAP && !MAY_SHOOT && !MAY_FILM && !MAY_SPEAK) return false;
        const id = el.getAttribute('data-inline-note');
        const content = el.querySelector('.inline-note-body')?.innerHTML || '';
        // Strokes travel too: dragging a note was re-saving its media without
        // them, which flattened every editable drawing the note carried.
        const mediaSend = inlineNoteMedia(el).map((m) => ({ type: m.type, path: m.path, poster: m.poster || null, strokes: m.strokes || null, saveId: m.saveId || null }));
        _setMoving(el, true);
        try {
            const res = await apiQ(U.inlineNoteSave(), { method: 'POST', body: {
                id: id ? parseInt(id, 10) : null, noteDate: date, sortKey: key,
                title: el.getAttribute('data-title') || '', content, media: mediaSend,
                lotId: parseInt(el.getAttribute('data-lot-id') || '', 10) || null,
                activityId: parseInt(el.getAttribute('data-activity-id') || '', 10) || null,
            } });
            _setMoving(el, false);
            if (res && res.data && res.data.id) {
                el.setAttribute('data-inline-note', res.data.id);
                el.setAttribute('data-sort-key', res.data.sortKey);
                if (res.data.media) setInlineNoteData(el, res.data.content != null ? res.data.content : content, res.data.media, res.data.title || el.getAttribute('data-title') || '');
                _land(el);
                return true;
            }
            /* Queued in the field: there is no server id to write back, so
               the note keeps the one it has and lands as written. The outbox
               replays it on the way back in. */
            if (res && res.queued) { _land(el); return true; }
            if (res && res.removed) el.remove();
            return false;
        } catch (err) { _setMoving(el, false); toast(err.message || 'Could not save the note.', 'error'); return false; }
    }

    async function deleteInlineNote(el, silent) {
        // Same gate, same reason as saveInlineNote — and asked before the
        // confirmation, because there is no point putting a question to
        // somebody whose answer the server is going to refuse either way.
        if (!MAY_NOTE) return;
        // The ✕ sits a thumb's width from the drag grip, and a note is words
        // somebody chose to keep — it asks, the same way the per-day note
        // does. `silent` marks a programmatic cleanup, which never asks.
        if (!silent) {
            const ok = (typeof confirmAction === 'function')
                ? await confirmAction({ title: 'Delete this note?', message: 'The note and everything attached to it go to the Trash. You can restore it there for 30 days.', confirmText: 'Delete', danger: true })
                : confirm('Delete this note?');
            if (!ok) return;
        }
        const id = el.getAttribute('data-inline-note');
        const finish = () => el.remove();
        if (window.animateOut) window.animateOut(el, finish); else finish();
        if (id) {
            try { await api(U.inlineNoteDelete(id), { method: 'DELETE' }); if (!silent) toast('Note removed.'); }
            catch (err) { toast(err.message, 'error'); }
        }
    }

    /* ---- What a note on this day can point at -------------------------
     * The lots belong to the schedule; the tasks belong to the day, read
     * off the board so the list is whatever is actually there. Both are
     * offered as things to tap, never as things to type. */
    function noteTagChoices(dateKey) {
        const lots = Object.keys(LOT_NAMES).map((id) => ({ id: parseInt(id, 10), name: LOT_NAMES[id] }));
        const group = dateKey ? $qs(`#activitiesList .date-group[data-date="${dateKey}"]`) : null;
        const activities = group
            ? $qsa('.activity-card[data-id]', group).map((c) => ({
                id: parseInt(c.getAttribute('data-id'), 10),
                title: (c.querySelector('.activity-card-title')?.textContent || '').trim() || 'Untitled task',
            })).filter((a) => a.id)
            : [];
        return { lots, activities };
    }

    /** The pointers a note is already carrying, read back off its element. */
    function noteTagsOf(el) {
        return {
            lotId: el ? (parseInt(el.getAttribute('data-lot-id') || '', 10) || null) : null,
            activityId: el ? (parseInt(el.getAttribute('data-activity-id') || '', 10) || null) : null,
        };
    }

    /** Paint the chips that say what a note is about. */
    function noteTagChips(lotId, activityId, dateKey) {
        let html = '';
        if (lotId && LOT_NAMES[lotId]) {
            html += '<span class="note-tag note-tag-lot">' + escapeHtml(LOT_NAMES[lotId]) + '</span>';
        }
        if (activityId) {
            const card = $qs(`#activitiesList .activity-card[data-id="${activityId}"]`);
            const title = (card?.querySelector('.activity-card-title')?.textContent || '').trim();
            if (title) html += '<span class="note-tag note-tag-act">' + escapeHtml(title) + '</span>';
        }
        return html;
    }

    // Open the shared modal editor for an existing note (el) or a new one.
    function openInlineNoteEditor(el, date) {
        date = (date || (el && el.getAttribute('data-date')) || '').trim();
        window.openNoteEditor({
            title: el ? 'Edit note' : 'Add a note',
            // Every note on a day carries its own name and its own words, so
            // three notes on one day stay three notes.
            askTitle: true,
            noteTitle: el ? (el.getAttribute('data-title') || '') : '',
            bodyHtml: el ? (el.querySelector('.inline-note-body')?.innerHTML || '') : '',
            media: el ? inlineNoteMedia(el) : [],
            imageUploadUrl: U.noteImageUpload(),
            videoUploadUrl: U.noteVideoUpload(),
            audioUploadUrl: U.noteAudioUpload(),
            drawUploadUrl: NOTES_DRAW_URL,
            onDelete: el ? () => deleteInlineNote(el, false) : null,
            tags: Object.assign(noteTagChoices(date || (el && el.getAttribute('data-date')) || ''), noteTagsOf(el)),
            onSave: ({ body, media, noteTitle, lotId, activityId }) => {
                if (el) {
                    setInlineNoteTags(el, lotId, activityId);
                    setInlineNoteData(el, body, media, noteTitle);
                    saveInlineNote(el, (el.getAttribute('data-date') || date).trim(), parseInt(el.getAttribute('data-sort-key') || '0', 10));
                    return;
                }
                const d = (date || '').trim();
                if (!d || d === '__no-date__') { toast('Pick a real day to add a note.', 'error'); return; }
                const group = $qs(`#activitiesList .date-group[data-date="${d}"]`);
                if (group && group.classList.contains('is-folded')) { group.classList.remove('is-folded'); OPEN_DAYS.add(d); saveOpenDays(); }
                const container = group ? $qs('.date-activities', group) : null;
                if (!container) return;
                const newEl = buildInlineNote('', body, media, d, noteTitle);
                setInlineNoteTags(newEl, lotId, activityId);
                container.appendChild(newEl);
                newEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                const key = inlineNoteKey(newEl);
                newEl.setAttribute('data-sort-key', key);
                saveInlineNote(newEl, d, key);
            },
        });
    }

    /**
     * Start a new note on a day already carrying an attachment — a drawing
     * just made, a map just picked. The editor opens with the attachment in
     * place and asks what to call it, so the thing lands as a note of its own
     * rather than being appended to whatever was there before.
     */
    function newInlineNoteWith(dateKey, mediaArr, suggested) {
        window.openNoteEditor({
            title: 'Add a note',
            askTitle: true,
            noteTitle: suggested ? (suggested + ' (' + prettyDate(dateKey) + ')') : '',
            bodyHtml: '',
            media: mediaArr || [],
            imageUploadUrl: U.noteImageUpload(),
            videoUploadUrl: U.noteVideoUpload(),
            audioUploadUrl: U.noteAudioUpload(),
            drawUploadUrl: NOTES_DRAW_URL,
            tags: noteTagChoices(dateKey),
            onSave: ({ body, media, noteTitle, lotId, activityId }) => {
                const group = $qs(`#activitiesList .date-group[data-date="${dateKey}"]`);
                if (group && group.classList.contains('is-folded')) {
                    group.classList.remove('is-folded'); OPEN_DAYS.add(dateKey); saveOpenDays();
                }
                const container = group ? $qs('.date-activities', group) : null;
                if (!container) { toast('Could not find that day on the board.', 'error'); return; }
                const el = buildInlineNote('', body, media, dateKey, noteTitle);
                setInlineNoteTags(el, lotId, activityId);
                container.appendChild(el);
                el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                const key = inlineNoteKey(el);
                el.setAttribute('data-sort-key', key);
                saveInlineNote(el, dateKey, key);
            },
        });
    }

    /* ---------------- The note's own menu ----------------
     * Both kinds of note answer to the same three dots: the sticky notes that
     * sit between cards, and the one note a day can carry at its top. The
     * sheet names the note it is about — its title, or its first words — so
     * nobody edits the wrong one on a day that has four.
     */
    let noteMenuEl = null;

    /** The words a note can be recognised by, without its markup. */
    function noteGistOf(el) {
        const title = (el.getAttribute('data-title') || '').trim();
        if (title) return title;
        const body = $qs('.inline-note-body, .date-note-inner', el);
        const words = ((body && body.textContent) || '').replace(/\s+/g, ' ').trim();
        return words ? (words.length > 70 ? words.slice(0, 70) + '…' : words) : 'This note';
    }

    function openNoteMenu(el) {
        if (!el) return;
        noteMenuEl = el;
        const isDate = el.matches('.date-note-block');
        const date = (el.getAttribute('data-date') || '').trim();
        $id('noteMenuWhat').innerHTML =
            `<span class="dxm-amt">${esc(noteGistOf(el))}</span>`
            + (date && date !== '__no-date__' ? `<span class="dxm-day">${esc(prettyDateFull(date))}</span>` : '')
            + (isDate ? '<span class="dxm-note">The day\'s own note</span>' : '');
        openSheet('noteMenuSheet');
    }

    document.addEventListener('click', (e) => {
        const kebab = e.target.closest && e.target.closest('.note-kebab');
        if (!kebab || kebab.disabled) return;
        e.preventDefault();
        e.stopPropagation();
        openNoteMenu(kebab.closest('.inline-note, .date-note-block'));
    });

    document.addEventListener('click', (e) => {
        const item = e.target.closest && e.target.closest('#noteMenuSheet [data-nm]');
        if (!item || !noteMenuEl) return;
        const el = noteMenuEl;
        const what = item.getAttribute('data-nm');
        const date = (el.getAttribute('data-date') || '').trim();
        closeSheet('noteMenuSheet');
        // After the sheet is out of the way, so a confirmation is not asked
        // underneath one.
        setTimeout(() => {
            if (what === 'edit') {
                if (!mayWriteNotes()) return;
                el.matches('.date-note-block') ? openDateNoteEditor(date) : openInlineNoteEditor(el);
                return;
            }
            if (what === 'delete') {
                el.matches('.date-note-block') ? confirmDeleteDateNote(date) : deleteInlineNote(el, false);
            }
        }, 220);
    });

    /* ---------------- A note is a title, and the note is behind it ----------
     *
     * A day can carry four notes, and four notes' worth of words is the whole
     * screen before a single activity. So a note shows its name with a
     * chevron beside it and keeps the rest folded away — no faded tail, no
     * "Show more" at the bottom, just the one line you scan a day by.
     *
     * The fold is built here rather than in the four renderers that draw a
     * note (two Blade, two JS), so the head cannot come out differently
     * depending on who drew it. Idempotent on purpose: it runs again after
     * every board rebuild and every edit, and finds its own work already
     * done.
     */
    const NOTE_CHEVRON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>';

    function noteBodyOf(el) { return $qs('.inline-note-body, .date-note-inner', el); }

    /** What this note is called on the board — its own name, or its opening. */
    function noteHeadText(el) {
        const title = (el.getAttribute('data-title') || '').trim();
        if (title) return title;
        const body = noteBodyOf(el);
        const words = ((body && body.textContent) || '').replace(/\s+/g, ' ').trim();
        if (words) return words.length > 90 ? words.slice(0, 90) + '\u2026' : words;
        return $qs('.na, .nm', el) ? 'Attachment' : 'Note';
    }

    /* Which notes are open, kept per schedule so two seasons do not share an
     * answer. A note left open stays open across a rebuild, a reload and
     * tomorrow; storage that refuses to write (private mode) simply means the
     * board opens folded, which is the state it defaults to anyway. */
    const NOTE_OPEN_KEY = 'as-notes-open:' + SCHEDULE_ID;
    let noteOpenSet = null;
    function openNotes() {
        if (noteOpenSet) return noteOpenSet;
        noteOpenSet = new Set();
        try {
            const raw = localStorage.getItem(NOTE_OPEN_KEY);
            if (raw) JSON.parse(raw).forEach((k) => noteOpenSet.add(String(k)));
        } catch (_) { /* no storage, no memory */ }
        return noteOpenSet;
    }
    function noteKeyOf(el) {
        const id = el.getAttribute('data-inline-note');
        if (id) return 'n' + id;
        const date = (el.getAttribute('data-date') || '').trim();
        return date ? 'd' + date : '';
    }
    function rememberNote(key, open) {
        if (!key) return;
        const set = openNotes();
        open ? set.add(key) : set.delete(key);
        try { localStorage.setItem(NOTE_OPEN_KEY, JSON.stringify([...set])); } catch (_) { /* noop */ }
    }

    /** Build (or refresh) one note's head and fold. */
    function dressNote(el) {
        if (!el || el.classList.contains('is-editing')) return;
        const body = noteBodyOf(el);
        if (!body) return;

        let head = el.querySelector(':scope > .note-head');
        if (!head) {
            head = document.createElement('div');
            head.className = 'note-head';
            el.insertBefore(head, el.firstChild);
        }
        let fold = el.querySelector(':scope > .note-fold');
        if (!fold) {
            fold = document.createElement('div');
            fold.className = 'note-fold';
            el.appendChild(fold);
        }
        /* Everything that is not the head, the two handles or the fold itself
         * belongs inside the fold — including anything a later edit added
         * beside the body, which is why this sweep runs every time. */
        [...el.children].forEach((c) => {
            if (c === head || c === fold) return;
            if (c.matches('.note-kebab, .inline-note-grip')) return;
            fold.appendChild(c);
        });

        // The tag ("NOTE") and the title belong on the head line.
        const tag = fold.querySelector(':scope > .inline-note-tag');
        if (tag) head.appendChild(tag);
        const title = fold.querySelector(':scope > .inline-note-title');
        if (title) head.appendChild(title);

        /* A note with no title of its own is named by its opening words. It
         * is hidden while the note is open, where the words say it better. */
        let gist = head.querySelector('.note-gist');
        if (title) {
            gist?.remove();
        } else {
            if (!gist) {
                gist = document.createElement('span');
                gist.className = 'note-gist';
                head.appendChild(gist);
            }
            gist.textContent = noteHeadText(el);
        }

        let btn = head.querySelector('.note-fold-btn');
        if (!btn) {
            btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'note-fold-btn';
            btn.innerHTML = NOTE_CHEVRON;
            head.appendChild(btn);
        }
        head.appendChild(btn);   // always last on the line
        const open = openNotes().has(noteKeyOf(el));
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Fold this note away' : 'Read this note');
        btn.title = open ? 'Fold this note away' : 'Read this note';
        setNoteFold(el, open, false);
    }

    function dressNotes(root) {
        $qsa('.inline-note, .date-note-block', root || $id('activitiesList') || document).forEach(dressNote);
    }
    document.addEventListener('activities:rendered', () => dressNotes());
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => dressNotes(), { once: true });
    else dressNotes();

    /**
     * Open or fold one note.
     *
     * Animated, it travels between nought and the height the words actually
     * need, measured at the moment it is asked for — a note whose pictures
     * have only just arrived is taller than it was when the board was drawn.
     * Once open the ceiling is lifted entirely, so a note that grows later
     * (an image decoding, a phone rotating) is not cut off by a stale number.
     */
    function setNoteFold(el, open, animate) {
        const fold = el.querySelector(':scope > .note-fold');
        if (!fold) return;
        el.classList.toggle('is-open', open);
        if (!animate) {
            fold.style.maxHeight = open ? 'none' : '0px';
            return;
        }
        /* The reflow between the two writes is what makes this a movement.
         * A transition needs a committed starting value, and two assignments
         * in one frame are one assignment as far as the browser is concerned
         * — reading offsetHeight forces the first to land. (A rAF would do it
         * too, but only once the tab is painting: on a phone waking up, or a
         * background tab, that frame can be a long time coming and the fold
         * would snap instead.) */
        const from = fold.scrollHeight;
        if (open) {
            fold.style.maxHeight = '0px';
            void fold.offsetHeight;
            fold.style.maxHeight = from + 'px';
            /* Once open the ceiling comes off, so a picture that decodes late
             * is not cut off by a number measured before it arrived. The timer
             * is the belt: with reduced motion there is no transition and so
             * no transitionend to listen for. */
            const lift = () => { if (el.classList.contains('is-open')) fold.style.maxHeight = 'none'; };
            const done = (e) => {
                if (e.propertyName !== 'max-height') return;
                fold.removeEventListener('transitionend', done);
                lift();
            };
            fold.addEventListener('transitionend', done);
            setTimeout(lift, 420);
        } else {
            fold.style.maxHeight = from + 'px';
            void fold.offsetHeight;
            fold.style.maxHeight = '0px';
        }
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest && e.target.closest('.note-fold-btn');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        const el = btn.closest('.inline-note, .date-note-block');
        if (!el) return;
        const open = !el.classList.contains('is-open');
        setNoteFold(el, open, true);
        rememberNote(noteKeyOf(el), open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Fold this note away' : 'Read this note');
        btn.title = open ? 'Fold this note away' : 'Read this note';
    });

    // Header +note button.
    function addInlineNote(date) {
        date = (date || '').trim();
        if (!date || date === '__no-date__') { toast('Pick a real day to add a note.', 'error'); return; }
        openInlineNoteEditor(null, date);
    }

    document.addEventListener('click', (e) => {
        const note = e.target.closest && e.target.closest('.inline-note');
        if (note && !e.target.closest('.inline-note-grip, .note-kebab, .note-fold-btn, .na, .nm, a')) {
            // Clamped to one line on a phone, so a tap means "let me read it".
            // Editing is a button away, here and in the sheet's footer — and
            // that footer button goes away for someone who may not write.
            if (window.matchMedia('(pointer: coarse)').matches && !note.classList.contains('is-editing')) {
                openNoteInfo(note, MAY_NOTE ? () => openInlineNoteEditor(note) : null);
                return;
            }
            if (!mayWriteNotes()) return;
            openInlineNoteEditor(note);
        }
    });

    /* ---- Pointer-based drag for inline notes (mouse + touch + pen) --------
     * Native HTML5 drag was unreliable for notes inside the board, so they use
     * a direct pointer drag: a ghost follows the pointer while the real note is
     * live-repositioned among the day's cards, then its slot is persisted.
     * On touch the grip is the handle (touch-action:none); a mouse can grab
     * anywhere on the note. */
    (function inlineNotePointerDrag() {
        let d = null;
        // How far a pointer must travel before a press becomes a drag. A mouse
        // is precise, but a finger rolls several pixels on a plain tap — at 5px
        // that made tapping a note start a drag, so the note dimmed, a ghost
        // appeared and both were undone on release. That flinch is the "shake".
        const THRESH = 5;
        const THRESH_TOUCH = 14;
        let swallowClick = false;
        document.addEventListener('click', (e) => {
            if (!swallowClick) return;
            swallowClick = false;
            e.stopPropagation(); e.preventDefault();
        }, true);

        function restoreDateNoteToTop(block) {
            const date = (block.getAttribute('data-date') || '').trim();
            const inner = $qs(`#activitiesList .date-group[data-date="${date}"] .date-body-inner`);
            if (inner && block.parentNode !== inner) inner.insertBefore(block, inner.firstChild);
        }
        document.addEventListener('pointerdown', (e) => {
            if (e.button != null && e.button !== 0) return;
            if (e.target.closest && e.target.closest('.note-kebab, .note-fold-btn, .na, .nm, a')) return;
            const inlineNote = e.target.closest && e.target.closest('.inline-note[data-inline-note]');
            const dateNote = inlineNote ? null : (e.target.closest && e.target.closest('.date-note-block[data-date]'));
            const note = inlineNote || dateNote;
            if (!note || note.classList.contains('is-editing')) return;
            // Every way this drag can end is a write: reposition a note, convert
            // a per-day note into an inline one, or long-press to delete. So it
            // never arms for someone who may not write. Nothing is said here —
            // a press is not a request; the click that follows explains.
            if (!MAY_DRAG_NOTE) return;
            if (dateNote) {
                if (dateNote.style.display === 'none' || !(dateNote.textContent || '').trim()) return;
                if (e.target.closest('a')) return;   // let links inside the note work
                // A quiet day's note has no day of cards to return to if the
                // drag is called off, so it does not drag. Its dots still
                // edit and delete it.
                if (dateNote.closest('.rest-day-marker')) return;
            }
            d = { note, isDateNote: !!dateNote, origDate: (note.getAttribute('data-date') || '').trim(), id: e.pointerId, startX: e.clientX, startY: e.clientY, active: false, ghost: null, offX: 0, offY: 0, lpTimer: null };
            // Touch long-press on a per-day note → delete it (with confirmation).
            if (dateNote && e.pointerType === 'touch') {
                d.lpTimer = setTimeout(() => {
                    if (!d || d.active) return;
                    const dk = d.origDate; d = null;
                    swallowClick = true; setTimeout(() => { swallowClick = false; }, 500);
                    if (navigator.vibrate) { try { navigator.vibrate(15); } catch (_) { /* noop */ } }
                    confirmDeleteDateNote(dk);
                }, 500);
            }
        });
        document.addEventListener('pointermove', (e) => {
            if (!d || e.pointerId !== d.id) return;
            if (!d.active) {
                const slop = e.pointerType === 'touch' ? THRESH_TOUCH : THRESH;
                if (Math.hypot(e.clientX - d.startX, e.clientY - d.startY) < slop) return;
                d.active = true;
                if (d.lpTimer) { clearTimeout(d.lpTimer); d.lpTimer = null; }
                try { d.note.setPointerCapture(e.pointerId); } catch (_) { /* noop */ }
                const rect = d.note.getBoundingClientRect();
                d.offX = d.startX - rect.left;
                d.offY = d.startY - rect.top;
                d.ghost = buildDragGhost(d.note);
                d.note.classList.add('dragging');
                document.body.classList.add('is-touch-dragging');
            }
            e.preventDefault();
            d.ghost.style.transform = `translate(${e.clientX - d.offX}px, ${e.clientY - d.offY}px) scale(1.03)`;
            const target = document.elementFromPoint(e.clientX, e.clientY);
            const container = target && target.closest && target.closest('.date-activities');
            $qsa('.date-activities.drag-over').forEach((c) => c.classList.remove('drag-over'));
            if (container) {
                container.classList.add('drag-over');
                const before = inlineDragPosition(container, e.clientY, d.note);
                if (before) { if (before !== d.note && before.previousElementSibling !== d.note) container.insertBefore(d.note, before); }
                else if (container.lastElementChild !== d.note) container.appendChild(d.note);
            }
        });
        function finish(commit) {
            if (!d) return;
            const cur = d; d = null;
            if (cur.lpTimer) { clearTimeout(cur.lpTimer); cur.lpTimer = null; }
            $qsa('.date-activities.drag-over').forEach((c) => c.classList.remove('drag-over'));
            document.body.classList.remove('is-touch-dragging');
            cur.ghost && cur.ghost.remove();
            cur.note.classList.remove('dragging');
            if (!cur.active) return;
            swallowClick = true;
            setTimeout(() => { swallowClick = false; }, 350);
            const container = cur.note.closest('.date-activities');
            const newDate = container ? (container.getAttribute('data-date') || '').trim() : '';
            const ok = commit && container && newDate && newDate !== '__no-date__';

            if (cur.isDateNote) {
                if (!ok) { restoreDateNoteToTop(cur.note); return; }
                // Upgrade the legacy per-day note (text + drawings + media) into
                // a positioned inline note.
                const dnContent = cur.note.getAttribute('data-content') || '';
                const dnIds = (cur.note.getAttribute('data-ids') || '').split(',').map(Number).filter(Boolean);
                const dnGone = dnIds.length ? dnIds : _dateNoteIdsFor(cur.origDate);
                let dnMedia = []; try { dnMedia = JSON.parse(cur.note.getAttribute('data-media') || '[]'); } catch (_) { /* noop */ }
                const el = buildInlineNote('', dnContent, dnMedia, newDate);
                cur.note.replaceWith(el);
                const key = inlineNoteKey(el);
                el.setAttribute('data-sort-key', key);
                saveInlineNote(el, newDate, key).then((saved) => {
                    if (!saved) {
                        // The board moved before the server agreed, and it did
                        // not agree. Put the day's note back rather than leave a
                        // note sitting there that a reload will not show — a
                        // board that lies is worse than a drag that failed.
                        if (el.isConnected) el.replaceWith(cur.note);
                        restoreDateNoteToTop(cur.note);
                        return;
                    }
                    // Only retire the old per-day note once the inline copy saved.
                    // Unreachable without MAY_NOTE: saveInlineNote answers false.
                    _refreshDateNoteUI(cur.origDate, '');
                    api(U.dateNoteDelete(), { method: 'DELETE', body: { noteDate: cur.origDate, noteIds: dnGone } }).catch(() => {});
                });
                return;
            }

            if (!ok) return;
            cur.note.setAttribute('data-date', newDate);
            const key = inlineNoteKey(cur.note);
            cur.note.setAttribute('data-sort-key', key);
            saveInlineNote(cur.note, newDate, key);
        }
        // Only the finger that started the drag may end it. These listened to
        // every pointer, so scrolling with a second finger while dragging ended
        // the drag the moment that finger lifted — or cancelled it outright
        // when the browser claimed that pointer for the scroll.
        document.addEventListener('pointerup', (e) => {
            if (d && e.pointerId !== d.id) return;
            finish(true);
        });
        document.addEventListener('pointercancel', (e) => {
            if (d && e.pointerId !== d.id) return;
            finish(false);
        });
    })();

    document.addEventListener('dragstart', (e) => {
        clearDragFades();   // whatever the last drag left behind
        // Dragging a date header moves that whole day's activities.
        const header = e.target.closest && e.target.closest('.date-header[draggable="true"]');
        if (header) {
            const groupDate = (header.closest('.date-group')?.getAttribute('data-date') || '').trim();
            if (!groupDate || groupDate === '__no-date__') return;
            // Moving a whole day is an edit. Refuse the gesture, the way the
            // note and inline-note branches below do.
            if (!MAY_DRAG) { e.preventDefault(); return; }
            dragGroupDate = groupDate;
            header.classList.add('dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', 'group:' + groupDate); } catch (_) { /* noop */ }
            }
            return;
        }

        // Dragging a date-note block moves the note to another day.
        const noteBlk = e.target.closest && e.target.closest('.date-note-block[data-date]');
        if (noteBlk && noteBlk.style.display !== 'none' && (noteBlk.innerHTML || '').trim()) {
            if (e.target.closest('a')) return;   // let links inside the note behave
            // Dropping this rewrites two days' notes. Refuse the gesture rather
            // than the drop, the same way the pointer drag does.
            if (!MAY_DRAG_NOTE) { e.preventDefault(); return; }
            dragNoteDate = (noteBlk.getAttribute('data-date') || '').trim();
            noteBlk.classList.add('dragging');
            if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', 'note:' + dragNoteDate); } catch (_) { /* noop */ } }
            return;
        }

        /* Dragging a whole strip by its head.
         *
         * The rows inside it are handles of their own; the head is the handle
         * for all of them at once, which is the difference between "this
         * expense belongs on Tuesday" and "everything I spent that day
         * belongs on Tuesday". It can also be put down between two activities
         * — the day's money is part of the day's story, and the story has an
         * order. */
        const dxHead = e.target.closest && e.target.closest('.dx-head[draggable="true"]');
        if (dxHead) {
            if (!MAY_DRAG) { e.preventDefault(); return; }
            const block = dxHead.closest(DX_BLOCK_SEL);
            const card = dxHead.closest('.dx-card');
            if (!block || !card) { e.preventDefault(); return; }
            dragBlock = {
                kind: block.classList.contains('day-income-block') ? 'income' : 'expense',
                date: (block.getAttribute('data-date') || '').trim(),
                block,
            };
            blockOrigin = { parent: block.parentNode, next: block.nextElementSibling };
            setTimeout(() => { if (dragBlock && dragBlock.block === block) card.classList.add('dragging'); }, 0);
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', 'block:' + dragBlock.kind); } catch (_) { /* noop */ }
            }
            return;
        }

        // Dragging one money row — expense or income — onto another day.
        const dxRow = e.target.closest && e.target.closest(DX_ROW_SEL);
        if (dxRow) {
            // Its own kebab is not a handle.
            if (e.target.closest('button, a')) { e.preventDefault(); return; }
            if (!MAY_DRAG) { e.preventDefault(); return; }
            dragDx = {
                kind: dxKindOf(dxRow),
                id: dxIdOf(dxRow),
                date: (dxRow.getAttribute('data-date') || '').trim(),
            };
            dxOrigin = { parent: dxRow.parentNode, next: dxRow.nextElementSibling, date: dragDx.date };
            dxRow.classList.add('dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try { e.dataTransfer.setData('text/plain', dragDx.kind + ':' + dragDx.id); } catch (_) { /* noop */ }
            }
            return;
        }

        // Dragging a resume-here marker moves it to another day.
        const mk = e.target.closest && e.target.closest('.progress-marker[data-date]');
        if (mk) {
            if (e.target.closest('button, a')) return;   // its own edit/delete buttons
            // The marker leaned entirely on its draggable attribute for this,
            // which the server writes and anything can rewrite.
            if (!MAY_DRAG) { e.preventDefault(); return; }
            dragMarkerDate = (mk.getAttribute('data-date') || '').trim();
            mk.classList.add('dragging');
            if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', 'marker:' + dragMarkerDate); } catch (_) { /* noop */ } }
            return;
        }

        // The head of a day's stock carries all of it.
        const ivnHead = e.target.closest && e.target.closest('.ivn-head[data-date]');
        if (ivnHead) {
            if (e.target.closest('button, a') || !mayEditBoard()) { e.preventDefault(); return; }
            dragIvn = ivnAllCtx(ivnHead.getAttribute('data-date'));
            setTimeout(() => { if (dragIvn && dragIvn.all) ivnHead.closest('.ivn-card')?.classList.add('dragging'); }, 0);
            if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', 'ivnday:' + dragIvn.date); } catch (_) { /* noop */ } }
            return;
        }

        // Dragging a shed note carries the move to another day.
        const ivnRow = e.target.closest && e.target.closest('.ivn-row[data-move-id]');
        if (ivnRow) {
            if (e.target.closest('button, a') || !mayEditBoard()) { e.preventDefault(); return; }
            dragIvn = ivnCtxFrom(ivnRow);
            setTimeout(() => { if (dragIvn && String(dragIvn.id) === ivnRow.getAttribute('data-move-id')) ivnRow.classList.add('dragging'); }, 0);
            if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', 'ivn:' + dragIvn.id); } catch (_) { /* noop */ } }
            return;
        }

        // Dragging an inline sticky note to another slot/day.
        const inl = e.target.closest && e.target.closest('.inline-note[data-inline-note]');
        if (inl) {
            if (inl.classList.contains('is-editing') || (e.target.closest && e.target.closest('.note-kebab, .note-fold-btn'))) { e.preventDefault(); return; }
            if (!MAY_DRAG_NOTE) { e.preventDefault(); return; }   // its slot is a saved field like any other
            dragInlineEl = inl;
            setTimeout(() => { if (dragInlineEl === inl) inl.classList.add('dragging'); }, 0);
            if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', 'inline:' + inl.getAttribute('data-inline-note')); } catch (_) { /* noop */ } }
            return;
        }

        const card = e.target.closest && e.target.closest('.activity-card[data-id]');
        if (!card) return;
        if (card.getAttribute('data-is-done') === '1') { e.preventDefault(); return; }   // done = locked in place
        if (!MAY_DRAG) { e.preventDefault(); return; }   // dropping rewrites dates and order
        dragSourceCard = card;
        dragOrigin = {
            date: (card.getAttribute('data-target-date') || '').trim(),
            endDate: (card.getAttribute('data-target-end-date') || '').trim(),
            parent: card.parentNode,
            nextSibling: card.nextElementSibling,
        };
        dragBoardSnapshot = captureBoardSnapshot();
        if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); } catch (_) { /* noop */ }
            // Carry a faded copy of the card under the cursor. The browser's own
            // snapshot would pick up the .dragging fade below and end up almost
            // invisible, so hand it an explicit ghost instead.
            const ghost = buildDragGhost(card);
            ghost.style.transform = 'translate(-10000px, 0)';   // park it off-screen to be photographed
            try {
                e.dataTransfer.setDragImage(ghost, e.clientX - card.getBoundingClientRect().left, 24);
            } catch (_) { /* noop */ }
            setTimeout(() => ghost.remove(), 0);
        }
        // Fade the original only after the drag image has been captured — and
        // only if the drag is still going, or a gesture that died in the same
        // tick would leave the fade on with nothing to take it off.
        setTimeout(() => { if (dragSourceCard === card) card.classList.add('dragging'); }, 0);
    });

    document.addEventListener('dragend', () => {
        clearDragFades();
        $qsa('.date-activities.drag-over, .rest-day-marker.drag-over, .date-group.drag-over-group')
            .forEach((el) => el.classList.remove('drag-over', 'drag-over-group'));
        dragSourceCard = null;
        dragOrigin = null;
        dragGroupDate = null;
        dragNoteDate = null;
        if (dragBlock) {
            returnBlockHome(dragBlock.block);
            dragBlock = null;
            blockOrigin = null;
        }
        $qsa('.date-activities.drag-over-block').forEach((el) => el.classList.remove('drag-over-block'));
        if (dragDx) {
            // Ended without a drop we understood: undo the travelling.
            restoreDraggedRow(dxRowEl(dragDx.kind, dragDx.id));
            clearDxGhosts();
        }
        dragDx = null;
        dxOrigin = null;
        dragMarkerDate = null;
        dragInlineEl = null;
        if (dragIvn) {
            // Ended without a drop we understood: put the rows back the way
            // the book says they are.
            dragIvn = null;
            hydrateIvNotes();
        }
        $qsa('.ivn-row.dragging, .ivn-card.dragging').forEach((el) => el.classList.remove('dragging'));
    });

    /* What the dragged card would be dropped above.
     *
     * Every item the day holds, not only the cards. Once a money strip could
     * be carried in among the activities, a card hovering over one was
     * measured against the next card BELOW it — so the card jumped past the
     * strip and there was no way to put it between the strip and its
     * neighbour. Anything with a height in this list is something you can
     * aim above or below.
     */
    function dragoverPosition(container, cursorY) {
        const items = $qsa('.activity-card[data-id], .inline-note, .ivn-row, .day-expense-block, .day-income-block', container)
            .filter((el) => el !== dragSourceCard && !el.matches('.day-expense-block:empty, .day-income-block:empty'));
        for (const el of items) {
            const rect = el.getBoundingClientRect();
            if (!rect.height) continue;   // a hidden strip is not a place
            if (cursorY < rect.top + rect.height / 2) return el;
        }
        return null;
    }

    document.addEventListener('dragover', (e) => {
        /* A whole strip in the air: it travels among the day's cards, so where
         * it will land is where it already is. A folded day springs open under
         * it, the same courtesy a card and a row get. */
        if (dragBlock) {
            const foldedGroup = e.target.closest && e.target.closest('.date-group.is-folded');
            if (foldedGroup) dxOpenGroup(foldedGroup);
            const container = e.target.closest && e.target.closest('.date-activities');
            if (container) {
                const cDate = (container.getAttribute('data-date') || '').trim();
                if (cDate && cDate !== '__no-date__') {
                    e.preventDefault();
                    if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                    $qsa('.date-activities.drag-over-block').forEach((el) => el.classList.remove('drag-over-block'));
                    container.classList.add('drag-over-block');
                    const before = blockDropPosition(container, e.clientY);
                    if (before) { if (before !== dragBlock.block) container.insertBefore(dragBlock.block, before); }
                    else if (container.lastElementChild !== dragBlock.block) container.appendChild(dragBlock.block);
                }
            }
            return;
        }

        /* An expense in the air.
         *
         * Over its own day's rows the row itself moves as the cursor passes,
         * so the gap it will drop into is visible before the mouse is let go
         * — the same thing an activity card does, and for the same reason:
         * an insertion you cannot see is an insertion you have to undo. Over
         * another day, that day lights up. */
        if (dragDx) {
            const overRow = e.target.closest && e.target.closest(DX_ROW_SEL);
            const moving = dxRowEl(dragDx.kind, dragDx.id);
            /* Over a row of its own kind, wherever that row lives.
             *
             * Insert-above-or-below and travel-to-another-day are one move:
             * placing the row next to a row of another day IS putting it in
             * that day. Asking first whether the two shared a day meant the
             * first hover over a new day could only append to the end and a
             * later hover had to correct it. An income does not sort itself
             * into the expenses, though — the kinds stay apart. */
            if (overRow && moving && overRow !== moving && dxKindOf(overRow) === dragDx.kind) {
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                placeDxRow(moving, overRow, e.clientY);
                moving.setAttribute('data-date', (overRow.getAttribute('data-date') || '').trim());
                clearDxGhosts(moving.closest('.day-expense-block, .day-income-block'));
                $qsa('.date-group.drag-over-group').forEach((el) => el.classList.remove('drag-over-group'));
                moving.closest('.date-group')?.classList.add('drag-over-group');
                return;
            }
            const overGroup = e.target.closest && e.target.closest('.date-group');
            const overDate = (overGroup?.getAttribute('data-date') || '').trim();
            $qsa('.date-group.drag-over-group').forEach((el) => el.classList.remove('drag-over-group'));
            if (overGroup && overDate && overDate !== '__no-date__' && moving) {
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                overGroup.classList.add('drag-over-group');
                // Carry the row into that day's strip — putting one up, and
                // opening the day, if it has none — so the answer to "where
                // will this go?" is the row itself, sitting where it would sit.
                const list = dxListFor(overGroup, dragDx.kind);
                if (list && moving.parentNode !== list) {
                    list.appendChild(moving);
                    moving.setAttribute('data-date', overDate);
                }
                paintGhostTotal(moving);
            }
            return;
        }

        // Whole-day move: highlight the day (or empty day) being hovered.
        if (dragGroupDate) {
            const targetGroup = e.target.closest && e.target.closest('.date-group');
            const targetRest = e.target.closest && e.target.closest('.rest-day-marker');
            const targetDate = (targetGroup?.getAttribute('data-date') || targetRest?.getAttribute('data-date') || '').trim();
            if (!targetDate || targetDate === '__no-date__' || targetDate === dragGroupDate) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            $qsa('.date-group.drag-over-group, .rest-day-marker.drag-over')
                .forEach((el) => el.classList.remove('drag-over-group', 'drag-over'));
            if (targetRest) targetRest.classList.add('drag-over');
            else targetGroup.classList.add('drag-over-group');
            return;
        }

        // A shed note in the air: over a day's card flow it follows the
        // cursor and shows its seat; anywhere else on a day, the day lights
        // up and a drop lands in its strip. Quiet days included.
        if (dragIvn) {
            const container = e.target.closest && e.target.closest('.date-activities[data-date]');
            const rowEl = $qs(`.ivn-row[data-move-id="${dragIvn.id}"]`);
            $qsa('.date-group.drag-over-group, .rest-day-marker.drag-over').forEach((el) => el.classList.remove('drag-over-group', 'drag-over'));
            if (container && rowEl) {
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                const before = ivnDragPosition(container, e.clientY, rowEl);
                if (before) { if (before !== rowEl && before.previousElementSibling !== rowEl) container.insertBefore(rowEl, before); }
                else if (container.lastElementChild !== rowEl) container.appendChild(rowEl);
                return;
            }
            const rest = e.target.closest && e.target.closest('.rest-day-marker[data-date]');
            const group = rest ? null : (e.target.closest && e.target.closest('.date-group[data-date]'));
            const to = ((rest || group)?.getAttribute('data-date') || '').trim();
            if (!to || to === '__no-date__') return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            if (rest) rest.classList.add('drag-over');
            else group.classList.add('drag-over-group');
            return;
        }

        // Note / marker move: highlight the target day.
        if (dragNoteDate || dragMarkerDate || dragDx) {
            const targetGroup = e.target.closest && e.target.closest('.date-group');
            const targetDate = (targetGroup?.getAttribute('data-date') || '').trim();
            const src = dragNoteDate || dragMarkerDate;
            if (!targetDate || targetDate === '__no-date__' || targetDate === src) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            $qsa('.date-group.drag-over-group').forEach((el) => el.classList.remove('drag-over-group'));
            targetGroup.classList.add('drag-over-group');
            return;
        }

        // Inline sticky note: live-position it among a day's cards/notes.
        if (dragInlineEl) {
            const container = e.target.closest && e.target.closest('.date-activities');
            if (!container) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            $qsa('.date-activities.drag-over').forEach((c) => c.classList.remove('drag-over'));
            container.classList.add('drag-over');
            const before = inlineDragPosition(container, e.clientY);
            if (before) { if (before !== dragInlineEl && before.previousElementSibling !== dragInlineEl) container.insertBefore(dragInlineEl, before); }
            else if (container.lastElementChild !== dragInlineEl) container.appendChild(dragInlineEl);
            return;
        }

        if (!dragSourceCard) return;
        // A folded day springs open under a dragged card so it can be dropped in.
        const foldedGroup = e.target.closest && e.target.closest('.date-group.is-folded');
        if (foldedGroup) {
            foldedGroup.classList.remove('is-folded');
            OPEN_DAYS.add((foldedGroup.getAttribute('data-date') || '').trim());
            saveOpenDays();
        }
        const container = e.target.closest && e.target.closest('.date-activities');
        if (container) {
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            container.classList.add('drag-over');
            const insertBefore = dragoverPosition(container, e.clientY);
            if (insertBefore) {
                if (insertBefore.previousElementSibling !== dragSourceCard) {
                    insertBefore.parentNode.insertBefore(dragSourceCard, insertBefore);
                }
            } else if (container.lastElementChild !== dragSourceCard) {
                container.appendChild(dragSourceCard);
            }
            return;
        }
        const rest = e.target.closest && e.target.closest('.rest-day-marker');
        if (rest) {
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            rest.classList.add('drag-over');
        }
    });

    document.addEventListener('dragleave', (e) => {
        const el = e.target.closest && e.target.closest('.date-activities, .rest-day-marker');
        if (el && e.target === el) el.classList.remove('drag-over');
    });

    document.addEventListener('drop', (e) => {
        // Whole-day move via the date header.
        if (dragGroupDate) {
            const targetGroup = e.target.closest && e.target.closest('.date-group');
            const targetRest = e.target.closest && e.target.closest('.rest-day-marker');
            const targetDate = (targetGroup?.getAttribute('data-date') || targetRest?.getAttribute('data-date') || '').trim();
            const sourceDate = dragGroupDate;
            $qsa('.date-group.drag-over-group, .rest-day-marker.drag-over')
                .forEach((el) => el.classList.remove('drag-over-group', 'drag-over'));
            dragGroupDate = null;
            if (!targetDate || targetDate === '__no-date__' || targetDate === sourceDate) return;
            e.preventDefault();
            moveGroupToDate(sourceDate, targetDate);
            return;
        }

        // A whole strip put down: where it sits is where it goes.
        if (dragBlock) {
            e.preventDefault();
            const { kind, date, block } = dragBlock;
            dragBlock = null;
            clearDragFades();
            $qsa('.date-activities.drag-over-block').forEach((el) => el.classList.remove('drag-over-block'));
            const container = block.closest('.date-activities');
            const toDate = (container?.getAttribute('data-date') || '').trim();
            if (!container || !toDate || toDate === '__no-date__') {
                returnBlockHome(block);
            } else {
                const key = blockKeyFor(block);
                if (toDate !== date) returnBlockHome(block);   // its own day keeps its own host
                moveMoneyBlock(kind, date, toDate, key);
            }
            blockOrigin = null;
            return;
        }

        /* An expense being put down.
         *
         * The row has been travelling with the cursor, so where it is IS the
         * answer: the day it sits in now, and the place it sits in that day.
         * Landing in its own day is a reorder; landing anywhere else is a
         * move. */
        if (dragDx) {
            const moving = dxRowEl(dragDx.kind, dragDx.id);
            const landedOn = (moving?.closest('.date-group')?.getAttribute('data-date') || '').trim();
            const { kind, id, date: from } = dragDx;
            dragDx = null;
            e.preventDefault();
            $qsa('.dx-row.dragging').forEach((el) => el.classList.remove('dragging'));
            $qsa('.date-group.drag-over-group').forEach((el) => el.classList.remove('drag-over-group'));
            if (!landedOn || landedOn === '__no-date__') {
                restoreDraggedRow(moving);
                clearDxGhosts();
            } else if (landedOn === from) {
                clearDxGhosts();
                saveDxOrder(kind, from);
            } else {
                const order = dxOrderIn(moving);
                clearDxGhosts();
                if (kind === 'income') moveIncomeToDate(id, from, landedOn, order);
                else moveExpenseToDate({ id, date: from }, landedOn, order);
            }
            dxOrigin = null;
            return;
        }

        // Shed note drop: inside a card flow it takes that seat (same day is
        // a reseat, another day travels and sits); elsewhere on a day it
        // lands in that day's strip. The Start travels through restart, which
        // cannot carry a seat — it lands in the strip when it changes day.
        if (dragIvn) {
            const ctx = dragIvn; dragIvn = null;
            $qsa('.ivn-row.dragging, .ivn-card.dragging').forEach((el) => el.classList.remove('dragging'));
            $qsa('.date-group.drag-over-group, .rest-day-marker.drag-over').forEach((el) => el.classList.remove('drag-over-group', 'drag-over'));
            const rowEl = $qs(`.ivn-row[data-move-id="${ctx.id}"]`);
            const sitting = rowEl ? rowEl.closest('.date-activities[data-date]') : null;
            const overC = e.target.closest && e.target.closest('.date-activities[data-date]');
            if (sitting && overC === sitting) {
                e.preventDefault();
                const day = sitting.getAttribute('data-date');
                const key = ivnFlowKey(rowEl);
                rowEl.setAttribute('data-sort-key', String(key));
                if (day === ctx.date) saveIvnSlot(ctx.id, key, false);
                else if (ctx.reason === 'open') moveShedNoteTo(ctx, day);
                else moveShedNoteAndPlace(ctx, day, key);
                return;
            }
            const rest = e.target.closest && e.target.closest('.rest-day-marker[data-date]');
            const group = rest ? null : (e.target.closest && e.target.closest('.date-group[data-date]'));
            const to = ((rest || group)?.getAttribute('data-date') || '').trim();
            if (!to || to === '__no-date__' || to === ctx.date) {
                // Dropped back on its own day's group: it gives its place up.
                if (to && to === ctx.date && !ctx.all && e.target.closest('.day-ivnotes')) { e.preventDefault(); joinShedGroup(ctx); return; }
                hydrateIvNotes();
                return;
            }
            e.preventDefault();
            moveShedNoteTo(ctx, to);
            return;
        }

        // Note / marker move drop.
        if (dragNoteDate || dragMarkerDate) {
            const targetGroup = e.target.closest && e.target.closest('.date-group');
            const targetDate = (targetGroup?.getAttribute('data-date') || '').trim();
            const noteSrc = dragNoteDate, markerSrc = dragMarkerDate;
            dragNoteDate = null; dragMarkerDate = null;
            $qsa('.date-group.drag-over-group').forEach((el) => el.classList.remove('drag-over-group'));
            $qsa('.date-note-block.dragging, .progress-marker.dragging, .dx-row.dragging').forEach((el) => el.classList.remove('dragging'));
            if (!targetDate || targetDate === '__no-date__') return;
            e.preventDefault();
            if (noteSrc) moveNoteToDate(noteSrc, targetDate);
            else if (markerSrc) moveMarkerToDate(markerSrc, targetDate);
            return;
        }

        // Inline sticky note drop → persist its new day + position.
        if (dragInlineEl) {
            const container = e.target.closest && e.target.closest('.date-activities');
            const el = dragInlineEl; dragInlineEl = null;
            $qsa('.date-activities.drag-over').forEach((c) => c.classList.remove('drag-over'));
            el.classList.remove('dragging');
            if (!container) return;
            e.preventDefault();
            const newDate = (container.getAttribute('data-date') || '').trim();
            if (!newDate || newDate === '__no-date__') { toast('Cannot drop a note on "No date".', 'error'); return; }
            el.setAttribute('data-date', newDate);
            const key = inlineNoteKey(el);
            el.setAttribute('data-sort-key', key);
            saveInlineNote(el, newDate, key);
            return;
        }

        if (!dragSourceCard) return;
        const container = e.target.closest && e.target.closest('.date-activities');
        const rest = container ? null : (e.target.closest && e.target.closest('.rest-day-marker'));
        // Un-fade before the board is rebuilt under it: the rebuild is what
        // can cost dragend its target, so the class must already be gone.
        if (container || rest) clearDragFades();
        if (container) {
            e.preventDefault();
            container.classList.remove('drag-over');
            handleDropIntoContainer(container);
            return;
        }
        if (rest) {
            e.preventDefault();
            rest.classList.remove('drag-over');
            handleDropOntoRestDay(rest);
        }
    });

    /* Where the eye goes after a drop.
     *
     * Moving a card to another day rewrites two containers and renumbers
     * everything in them, and the page went wandering — usually downward,
     * because the browser's own scroll anchoring picks something to hold
     * still and it is rarely the card you were holding. The answer is to
     * stop guessing and say it: the thing that moved is the thing to look
     * at.
     *
     * Two frames of delay, because the rebuild is animated: asking for the
     * card's position while the FLIP is still running scrolls to where it
     * was, not where it is going. Always to the middle of the screen (the
     * owner's ask, 2026-09-18): after a move the eye wants the card where
     * it landed, even when it landed close by. A folded day is unfolded
     * first, or there would be nothing on screen to scroll to. */
    function keepMovedCardInView(id) {
        if (!id) return;
        requestAnimationFrame(() => requestAnimationFrame(() => {
            setTimeout(() => {
                const el = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
                if (!el) return;
                const group = el.closest('.date-group');
                if (group && group.classList.contains('is-folded')) {
                    group.classList.remove('is-folded');
                    const d = (group.getAttribute('data-date') || '').trim();
                    if (d) { OPEN_DAYS.add(d); saveOpenDays(); }
                }
                el.scrollIntoView({
                    block: 'center',
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
                });
                // A brief mark so the eye lands on the right card among its
                // new neighbours rather than hunting for it.
                el.classList.remove('just-moved');
                void el.offsetWidth;
                el.classList.add('just-moved');
                setTimeout(() => el.classList.remove('just-moved'), 1400);
            }, 260);
        }));
    }

    function handleDropIntoContainer(container) {
        if (!mayEditBoard()) return;   // both drag systems land here; say no once, here
        const card = dragSourceCard;
        const group = container.closest('.date-group');
        const newDate = (group?.getAttribute('data-date') || '').trim();
        const oldDate = (dragOrigin && dragOrigin.date) || '';

        if (!newDate || newDate === '__no-date__') {
            toast('Cannot drop on "No date". Edit the activity instead.', 'error');
            if (dragOrigin && dragOrigin.parent) {
                if (dragOrigin.nextSibling) dragOrigin.parent.insertBefore(card, dragOrigin.nextSibling);
                else dragOrigin.parent.appendChild(card);
            }
            return;
        }

        // Multi-day cards keep duration: shift end by the same delta.
        let newEndDate = '';
        if (dragOrigin.endDate && dragOrigin.date) {
            newEndDate = isoAddDays(dragOrigin.endDate, isoDaysBetween(dragOrigin.date, newDate));
        }
        card.setAttribute('data-target-date', newDate);
        card.setAttribute('data-target-end-date', newEndDate);

        // Renumber destination + (when the date changed) source containers.
        const containers = new Set([container]);
        if (dragOrigin && dragOrigin.parent && dragOrigin.parent !== container) containers.add(dragOrigin.parent);
        const items = [];
        containers.forEach((cont) => {
            const contDate = (cont.closest?.('.date-group')?.getAttribute('data-date') || '').trim();
            if (!contDate || contDate === '__no-date__') return;
            Array.from(cont.children).filter((el) => el.matches?.('.activity-card[data-id]')).forEach((el, idx) => {
                items.push({
                    id: parseInt(el.getAttribute('data-id'), 10),
                    targetDate: contDate,
                    targetEndDate: (el.getAttribute('data-target-end-date') || '').trim() || null,
                    sequenceOrder: idx * 10,
                });
                el.setAttribute('data-sequence-order', idx * 10);
            });
        });

        // The strips are still where the drop left them; the cards have just
        // been renumbered around them. Read their places before the rebuild
        // puts everything back by the numbers.
        containers.forEach((cont) => syncBlockSortsIn(cont));

        const movedId = card?.getAttribute('data-id');
        reorderAndRenumberActivities(true);   // optimistic rebuild, animated
        keepMovedCardInView(movedId);

        const snapshot = dragBoardSnapshot;
        dragBoardSnapshot = null;
        apiQ(U.reorder(), { method: 'POST', body: { items } }, 'Moved the plan', moveKey(items))
            .then(() => {
                toast(oldDate && oldDate !== newDate ? 'Moved to ' + prettyDateWords(newDate) : 'Order saved');
                recomputeLotDayZero();
                if (snapshot && snapshot.length) {
                    const label = (oldDate && oldDate !== newDate) ? 'Move activity to ' + newDate : 'Reorder activities';
                    pushUndo(label, () => restoreBoardSnapshot(snapshot));
                }
            })
            .catch((err) => toast(err.message + ' (refresh to see the saved order)', 'error'));
    }

    function handleDropOntoRestDay(rest) {
        if (!mayEditBoard()) return;
        const card = dragSourceCard;
        const newDate = (rest.getAttribute('data-date') || '').trim();
        if (!newDate) return;

        // An empty date becomes a real day group on drop — open it so the moved
        // card lands in view instead of hidden behind a freshly-folded header.
        OPEN_DAYS.add(newDate);
        saveOpenDays();

        let newEndDate = '';
        if (dragOrigin && dragOrigin.endDate && dragOrigin.date) {
            newEndDate = isoAddDays(dragOrigin.endDate, isoDaysBetween(dragOrigin.date, newDate));
        }
        card.setAttribute('data-target-date', newDate);
        card.setAttribute('data-target-end-date', newEndDate);
        card.setAttribute('data-sequence-order', 0);

        const items = [{
            id: parseInt(card.getAttribute('data-id'), 10),
            targetDate: newDate,
            targetEndDate: newEndDate || null,
            sequenceOrder: 0,
        }];
        // Tighten the source group's remaining sequence numbers.
        if (dragOrigin && dragOrigin.parent && dragOrigin.parent.nodeType === 1) {
            const sourceDate = (dragOrigin.parent.closest?.('.date-group')?.getAttribute('data-date') || '').trim();
            if (sourceDate && sourceDate !== newDate && sourceDate !== '__no-date__') {
                Array.from(dragOrigin.parent.children).filter((el) => el.matches?.('.activity-card[data-id]')).forEach((el, idx) => {
                    const cid = parseInt(el.getAttribute('data-id'), 10);
                    if (cid === items[0].id) return;
                    items.push({
                        id: cid,
                        targetDate: sourceDate,
                        targetEndDate: (el.getAttribute('data-target-end-date') || '').trim() || null,
                        sequenceOrder: idx * 10,
                    });
                    el.setAttribute('data-sequence-order', idx * 10);
                });
                // The day the card left was renumbered too; its strip's place
                // is read off where it is standing, before the rebuild.
                syncBlockSortsIn(dragOrigin.parent);
            }
        }

        reorderAndRenumberActivities(true);

        const snapshot = dragBoardSnapshot;
        dragBoardSnapshot = null;
        apiQ(U.reorder(), { method: 'POST', body: { items } }, 'Moved the plan', moveKey(items))
            .then(() => {
                toast('Moved to ' + prettyDateWords(newDate));
                recomputeLotDayZero();
                if (snapshot && snapshot.length) {
                    pushUndo('Move activity to ' + newDate, () => restoreBoardSnapshot(snapshot));
                }
            })
            .catch((err) => toast(err.message + ' (refresh to see the saved order)', 'error'));
    }

    /* ================================================================
     * 11b. TOUCH DRAG — HTML5 drag events never fire on phones, so a
     * long-press starts an equivalent gesture: a faded copy of the card
     * (or date header) follows the finger while the real one stays put,
     * greyed, as the live insertion slot. Dropping hands off to the same
     * handlers the desktop path uses, so ordering, dates, the reorder
     * POST and undo all behave identically.
     * ================================================================ */

    const LONG_PRESS_MS = 320;
    const TOUCH_SLOP = 10;          // px of finger travel that cancels the press
    const EDGE_SCROLL_ZONE = 90;    // px from a viewport edge that auto-scrolls
    const EDGE_SCROLL_SPEED = 12;

    let touchDrag = null;

    /** Translucent clone of `el`, sized to match and parked on <body>. */
    /* ---- Touch-drag guards ----------------------------------------------
     * The long-press touch drag for cards, day headers and notes lives below
     * (touchstart / beginTouchDrag / endTouchDrag). What kept killing it on
     * real phones: cards are draggable="true" for the desktop mouse path, and
     * a STATIONARY long-press on such an element is exactly the gesture
     * mobile browsers answer with a NATIVE HTML5 drag - cancelling the touch
     * moments after the hold granted it. Long-press text selection and the
     * context menu do the same. While a press is armed or a drag is live,
     * veto all three; capture phase on dragstart so the desktop DnD handlers
     * never see the touch-born event. touchDrag only exists while a finger is
     * down, so the mouse path is blind to these guards.
     */
    document.addEventListener("contextmenu", (e) => {
        if (touchDrag) e.preventDefault();
    });
    document.addEventListener("dragstart", (e) => {
        if (touchDrag) { e.preventDefault(); return; }
        // Native HTML5 drag has no touch story at all: when it half-starts on
        // a phone (dense days make this easy to trigger) the card is left at
        // drag opacity with no drag behind it. On coarse pointers the long-
        // press system owns cards — the native path is vetoed outright.
        if (window.matchMedia("(pointer: coarse)").matches && e.target.closest && e.target.closest(".activity-card")) {
            e.preventDefault();
        }
    }, true);
    // Whatever ends a native drag, no card stays stranded translucent.
    document.addEventListener("dragend", () => {
        document.querySelectorAll("#activitiesList .activity-card.dragging").forEach((c) => c.classList.remove("dragging"));
    });
    document.addEventListener("selectstart", (e) => {
        if (touchDrag) e.preventDefault();
    });

    function buildDragGhost(el) {
        const rect = el.getBoundingClientRect();
        const ghost = el.cloneNode(true);
        ghost.classList.add('drag-ghost');
        ghost.classList.remove('dragging');
        ghost.removeAttribute('id');
        ghost.removeAttribute('draggable');
        ghost.style.width = rect.width + 'px';
        $qsa('[id]', ghost).forEach((n) => n.removeAttribute('id'));
        document.body.appendChild(ghost);
        return ghost;
    }

    function positionGhost(x, y) {
        if (!touchDrag) return;
        touchDrag.ghost.style.transform =
            `translate(${x - touchDrag.offsetX}px, ${y - touchDrag.offsetY}px) scale(1.03)`;
    }

    /** Keeps the page moving while a finger is parked near the top/bottom edge. */
    function edgeScrollTick() {
        if (!touchDrag) return;
        const y = touchDrag.lastY;
        if (y < EDGE_SCROLL_ZONE) window.scrollBy(0, -EDGE_SCROLL_SPEED);
        else if (y > window.innerHeight - EDGE_SCROLL_ZONE - 60) window.scrollBy(0, EDGE_SCROLL_SPEED);
        touchDrag.raf = requestAnimationFrame(edgeScrollTick);
    }

    function clearDropHighlights() {
        $qsa('.date-activities.drag-over, .rest-day-marker.drag-over, .date-group.drag-over-group')
            .forEach((el) => el.classList.remove('drag-over', 'drag-over-group'));
    }

    // Lifting a finger after a drag also fires a click; that must not be read
    // as "tap the card to edit it". Many phones never send that click (the
    // drag's moves were prevented), so the flag also lapses on its own:
    // left armed, it ate the farmer's next real tap, such as the tick on the
    // card they had just moved.
    let swallowNextClick = false;
    document.addEventListener('click', (e) => {
        if (!swallowNextClick) return;
        swallowNextClick = false;
        e.stopPropagation();
        e.preventDefault();
    }, true);

    function endTouchDrag(commit) {
        if (!touchDrag) return;
        const td = touchDrag;
        touchDrag = null;
        if (td.active) {
            swallowNextClick = true;
            setTimeout(() => { swallowNextClick = false; }, 400);
        }
        clearTimeout(td.timer);
        if (td.raf) cancelAnimationFrame(td.raf);
        td.ghost?.remove();
        document.body.classList.remove('is-touch-dragging');

        if (td.active) {
            const target = document.elementFromPoint(td.lastX, td.lastY);
            const rest = target?.closest?.('.rest-day-marker');
            if (td.blockEl) {
                $qs('.dx-card', td.blockEl)?.classList.remove('dragging');
                clearDropHighlights();
                $qsa('.date-activities.drag-over-block').forEach((el) => el.classList.remove('drag-over-block'));
                const container = td.blockEl.closest('.date-activities');
                const toDate = (container?.getAttribute('data-date') || '').trim();
                if (!commit || !container || !toDate || toDate === '__no-date__') {
                    returnBlockHome(td.blockEl);
                } else {
                    const key = blockKeyFor(td.blockEl);
                    if (toDate !== td.blockDate) returnBlockHome(td.blockEl);
                    moveMoneyBlock(td.blockKind, td.blockDate, toDate, key);
                }
                dragBlock = null;
                blockOrigin = null;
            } else if (td.dx) {
                /* The row has travelled with the finger, so where it sits is
                 * the answer: its own day again is a reorder, another day is a
                 * move, and a finger lifted off the board puts it back. */
                td.dx.classList.remove('dragging');
                clearDropHighlights();
                const landedOn = (td.dx.closest('.date-group')?.getAttribute('data-date') || '').trim();
                const id = dxIdOf(td.dx);
                if (!commit || !landedOn || landedOn === '__no-date__') {
                    restoreDraggedRow(td.dx);
                    clearDxGhosts();
                } else if (landedOn === td.dxDate) {
                    clearDxGhosts();
                    saveDxOrder(td.dxKind, td.dxDate);
                } else {
                    const order = dxOrderIn(td.dx);
                    clearDxGhosts();
                    if (td.dxKind === 'income') moveIncomeToDate(id, td.dxDate, landedOn, order);
                    else moveExpenseToDate({ id, date: td.dxDate }, landedOn, order);
                }
                dxOrigin = null;
            } else if (td.header) {
                const group = target?.closest?.('.date-group');
                const to = (group?.getAttribute('data-date') || rest?.getAttribute('data-date') || '').trim();
                td.header.classList.remove('dragging');
                clearDropHighlights();
                dragGroupDate = null;
                if (commit && to && to !== '__no-date__' && to !== td.groupDate) moveGroupToDate(td.groupDate, to);
            } else if (td.ivn) {
                td.ivn.classList.remove('dragging');
                clearDropHighlights();
                dragIvn = null;
                const sitting = td.ivn.closest('.date-activities[data-date]');
                const overC = target?.closest?.('.date-activities[data-date]');
                const group = target?.closest?.('.date-group');
                const to = (group?.getAttribute('data-date') || rest?.getAttribute('data-date') || '').trim();
                if (commit && sitting && overC === sitting) {
                    const day = sitting.getAttribute('data-date');
                    const key = ivnFlowKey(td.ivn);
                    td.ivn.setAttribute('data-sort-key', String(key));
                    if (day === td.ivnCtx.date) saveIvnSlot(td.ivnCtx.id, key, false);
                    else if (td.ivnCtx.reason === 'open') moveShedNoteTo(td.ivnCtx, day);
                    else moveShedNoteAndPlace(td.ivnCtx, day, key);
                } else if (commit && to && to !== '__no-date__' && to !== td.ivnCtx.date) moveShedNoteTo(td.ivnCtx, to);
                else if (commit && to === td.ivnCtx.date && !td.ivnCtx.all && target?.closest?.('.day-ivnotes')) joinShedGroup(td.ivnCtx);
                else hydrateIvNotes();
            } else if (td.note) {
                const container = target?.closest?.('.date-activities');
                td.note.classList.remove('dragging');
                clearDropHighlights();
                dragInlineEl = null;
                if (commit && container) {
                    const newDate = (container.getAttribute('data-date') || '').trim();
                    if (newDate && newDate !== '__no-date__') {
                        td.note.setAttribute('data-date', newDate);
                        const key = inlineNoteKey(td.note);
                        td.note.setAttribute('data-sort-key', key);
                        saveInlineNote(td.note, newDate, key);
                    }
                }
            } else {
                const container = target?.closest?.('.date-activities');
                td.card.classList.remove('dragging');
                clearDropHighlights();
                if (commit && container) handleDropIntoContainer(container);
                else if (commit && rest) handleDropOntoRestDay(rest);
                else if (dragOrigin?.parent) {
                    // Cancelled: put the card back exactly where it started.
                    if (dragOrigin.nextSibling) dragOrigin.parent.insertBefore(td.card, dragOrigin.nextSibling);
                    else dragOrigin.parent.appendChild(td.card);
                    reorderAndRenumberActivities();
                }
                dragSourceCard = null;
                dragOrigin = null;
                dragBoardSnapshot = null;
            }
        }
    }

    function beginTouchDrag(td) {
        if (td.card && td.card.getAttribute('data-is-done') === '1') return;   // done = locked in place
        // Long-pressing a card or a header is the phone's version of the
        // desktop drag, and buys the same writes. Don't even lift the ghost.
        //
        // The note arm never fires today: touchDrag is only ever built as
        // {card, header, groupDate}, so td.note is always undefined and this is
        // always the CAN_EDIT question. It is written the long way anyway
        // because the drop handler below still knows how to move a sticky note,
        // and whoever reconnects that should get the notes question with it
        // rather than the plan's.
        if (td.note ? !MAY_DRAG_NOTE : !MAY_DRAG) return;
        if (td.dx && !mayEditBoard()) return;   // the day's money is the plan's
        if (td.ivn && !mayEditBoard()) return;  // and so are the shed's lines
        td.active = true;
        document.body.classList.add('is-touch-dragging');
        navigator.vibrate?.(15);

        const el = td.header || td.note || td.dx || td.ivn || td.blockEl || td.card;
        td.ghost = buildDragGhost(el);
        const rect = el.getBoundingClientRect();
        td.offsetX = td.lastX - rect.left;
        td.offsetY = td.lastY - rect.top;
        positionGhost(td.lastX, td.lastY);

        if (td.blockEl) {
            $qs('.dx-card', td.blockEl)?.classList.add('dragging');
            dragBlock = { kind: td.blockKind, date: td.blockDate, block: td.blockEl };
            blockOrigin = { parent: td.blockEl.parentNode, next: td.blockEl.nextElementSibling };
        } else if (td.dx) {
            td.dx.classList.add('dragging');
            dxOrigin = { parent: td.dx.parentNode, next: td.dx.nextElementSibling, date: td.dxDate };
        } else if (td.ivn) {
            td.ivn.classList.add('dragging');
            dragIvn = td.ivnCtx;
        } else if (td.header) {
            td.header.classList.add('dragging');
            dragGroupDate = td.groupDate;
        } else if (td.note) {
            td.note.classList.add('dragging');
            dragInlineEl = td.note;
        } else {
            td.card.classList.add('dragging');
            dragSourceCard = td.card;
            dragOrigin = {
                date: (td.card.getAttribute('data-target-date') || '').trim(),
                endDate: (td.card.getAttribute('data-target-end-date') || '').trim(),
                parent: td.card.parentNode,
                nextSibling: td.card.nextElementSibling,
            };
            dragBoardSnapshot = captureBoardSnapshot();
        }
        td.raf = requestAnimationFrame(edgeScrollTick);
    }

    document.addEventListener('touchstart', (e) => {
        if (e.touches.length !== 1 || touchDrag) return;
        // The long press is only ever the opening move of a drag, so it never
        // starts counting for someone whose drop would be refused.
        if (!MAY_DRAG && !MAY_DRAG_NOTE) return;
        const t = e.touches[0];
        // Taps on controls stay taps.
        if (t.target.closest?.('button, a, input, select, textarea, [contenteditable], .sheet')) return;

        const header = t.target.closest?.('.date-header[draggable="true"]');
        // An extra expense is picked up the same way a card is: HTML5 drag
        // events never fire on a phone, so without this arm the strip could
        // only be dragged with a mouse — which is not what a farmer has.
        // A long press on the row's own kebab is aiming at the menu, not at a
        // handle — the mouse path already refuses to drag from a button.
        const dxHead = header ? null : t.target.closest?.('.dx-head[draggable="true"]');
        const dx = (header || dxHead || t.target.closest?.('button, a')) ? null : t.target.closest?.(DX_ROW_SEL);
        // A shed note is picked up like a money row; its kebab stays a tap.
        // The head of a day's stock is picked up the same way, and carries all of it.
        const ivn = (header || dxHead || dx || t.target.closest?.('button, a')) ? null : t.target.closest?.('.ivn-row[data-move-id], .ivn-head[data-date]');
        const card = (header || dx || ivn) ? null : t.target.closest?.('.activity-card[data-id]');
        if (!header && !card && !dx && !dxHead && !ivn) return;

        const groupDate = header ? (header.closest('.date-group')?.getAttribute('data-date') || '').trim() : '';
        if (header && (!groupDate || groupDate === '__no-date__')) return;

        touchDrag = {
            card, header, dxHead,
            blockEl: dxHead ? dxHead.closest(DX_BLOCK_SEL) : null,
            blockKind: dxHead ? (dxHead.closest(DX_BLOCK_SEL)?.classList.contains('day-income-block') ? 'income' : 'expense') : '',
            blockDate: dxHead ? (dxHead.closest(DX_BLOCK_SEL)?.getAttribute('data-date') || '').trim() : '',
            dx, dxKind: dx ? dxKindOf(dx) : '',
            dxDate: dx ? (dx.getAttribute('data-date') || '').trim() : '',
            ivn, ivnCtx: ivn ? (ivn.matches('.ivn-head') ? ivnAllCtx(ivn.getAttribute('data-date')) : ivnCtxFrom(ivn)) : null,
            groupDate, active: false, raf: null,
            startX: t.clientX, startY: t.clientY, lastX: t.clientX, lastY: t.clientY,
            offsetX: 0, offsetY: 0, ghost: null,
        };
        touchDrag.timer = setTimeout(() => { if (touchDrag) beginTouchDrag(touchDrag); }, LONG_PRESS_MS);
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!touchDrag || e.touches.length !== 1) return;
        const t = e.touches[0];
        touchDrag.lastX = t.clientX;
        touchDrag.lastY = t.clientY;

        if (!touchDrag.active) {
            // Still waiting on the long press — any real movement means "scroll".
            const moved = Math.hypot(t.clientX - touchDrag.startX, t.clientY - touchDrag.startY);
            if (moved > TOUCH_SLOP) { clearTimeout(touchDrag.timer); touchDrag = null; }
            return;
        }

        e.preventDefault();   // the page must not scroll under the finger
        positionGhost(t.clientX, t.clientY);

        const target = document.elementFromPoint(t.clientX, t.clientY);
        const rest = target?.closest?.('.rest-day-marker');
        clearDropHighlights();

        if (touchDrag.header) {
            const group = target?.closest?.('.date-group');
            const to = (group?.getAttribute('data-date') || rest?.getAttribute('data-date') || '').trim();
            if (!to || to === '__no-date__' || to === touchDrag.groupDate) return;
            if (rest) rest.classList.add('drag-over');
            else group.classList.add('drag-over-group');
            return;
        }

        if (touchDrag.ivn) {
            const container = target?.closest?.('.date-activities[data-date]');
            if (container && !touchDrag.ivnCtx.all) {
                const before = ivnDragPosition(container, t.clientY, touchDrag.ivn);
                if (before) { if (before !== touchDrag.ivn) container.insertBefore(touchDrag.ivn, before); }
                else if (container.lastElementChild !== touchDrag.ivn) container.appendChild(touchDrag.ivn);
                container.closest('.date-group')?.classList.add('drag-over-group');
                return;
            }
            const group = rest ? null : target?.closest?.('.date-group');
            const to = ((rest || group)?.getAttribute('data-date') || '').trim();
            if (!to || to === '__no-date__') return;
            if (rest) rest.classList.add('drag-over');
            else group.classList.add('drag-over-group');
            return;
        }

        /* An expense in the air: the day it would land on lights up, and over
         * its own day's rows the row itself follows the finger, so the order
         * is seen before it is let go rather than after. */
        if (touchDrag.blockEl) {
            const folded = target?.closest?.('.date-group.is-folded');
            if (folded) dxOpenGroup(folded);
            const container = target?.closest?.('.date-activities');
            const cDate = (container?.getAttribute('data-date') || '').trim();
            if (container && cDate && cDate !== '__no-date__') {
                container.classList.add('drag-over-block');
                const before = blockDropPosition(container, t.clientY);
                if (before) { if (before !== touchDrag.blockEl) container.insertBefore(touchDrag.blockEl, before); }
                else if (container.lastElementChild !== touchDrag.blockEl) container.appendChild(touchDrag.blockEl);
            }
            return;
        }

        if (touchDrag.dx) {
            const overRow = target?.closest?.(DX_ROW_SEL);
            if (overRow && overRow !== touchDrag.dx && dxKindOf(overRow) === touchDrag.dxKind) {
                placeDxRow(touchDrag.dx, overRow, t.clientY);
                touchDrag.dx.setAttribute('data-date', (overRow.getAttribute('data-date') || '').trim());
                clearDxGhosts(touchDrag.dx.closest('.day-expense-block, .day-income-block'));
                touchDrag.dx.closest('.date-group')?.classList.add('drag-over-group');
                return;
            }
            const group = target?.closest?.('.date-group');
            const to = (group?.getAttribute('data-date') || '').trim();
            if (to && to !== '__no-date__') {
                group.classList.add('drag-over-group');
                const list = dxListFor(group, touchDrag.dxKind);
                if (list && touchDrag.dx.parentNode !== list) {
                    list.appendChild(touchDrag.dx);
                    touchDrag.dx.setAttribute('data-date', to);
                }
                paintGhostTotal(touchDrag.dx);
            }
            return;
        }

        if (touchDrag.note) {
            const container = target?.closest?.('.date-activities');
            if (container) {
                container.classList.add('drag-over');
                const before = inlineDragPosition(container, t.clientY);
                if (before) { if (before !== touchDrag.note && before.previousElementSibling !== touchDrag.note) container.insertBefore(touchDrag.note, before); }
                else if (container.lastElementChild !== touchDrag.note) container.appendChild(touchDrag.note);
            }
            return;
        }

        const container = target?.closest?.('.date-activities');
        if (container) {
            container.classList.add('drag-over');
            const before = dragoverPosition(container, t.clientY);
            if (before) {
                if (before.previousElementSibling !== touchDrag.card) before.parentNode.insertBefore(touchDrag.card, before);
            } else if (container.lastElementChild !== touchDrag.card) {
                container.appendChild(touchDrag.card);
            }
        } else if (rest) {
            rest.classList.add('drag-over');
        }
    }, { passive: false });

    document.addEventListener('touchend', () => endTouchDrag(true), { passive: true });
    document.addEventListener('touchcancel', () => endTouchDrag(false), { passive: true });
    // A native scroll means the press was never a drag.
    window.addEventListener('scroll', () => {
        if (touchDrag && !touchDrag.active) { clearTimeout(touchDrag.timer); touchDrag = null; }
    }, { passive: true });

    /* ================================================================
     * 12. DRAFTS
     * ================================================================ */

    function bumpDraftsBadge(delta) {
        const badge = $id('draftsBadge');
        if (!badge) return;
        badge.textContent = Math.max(0, (parseInt(badge.textContent, 10) || 0) + delta);
    }

    /* ---- Drafts: one fetch, searched and paged on the client.
       The shelf arrives whole (a season's drafts are dozens, not
       thousands); typing filters it live, and the sheet paints a page at
       a time as it scrolls, appending rather than repainting so the
       scroll never jumps. ---- */
    const DRAFT_PAGE = 15;
    let ALL_DRAFTS = [];
    let draftQuery = '';
    let draftShown = DRAFT_PAGE;

    /* '2028-01-22 13:00' → 'January 22, 2028 1:00pm' — the drafted stamp,
       written the way the owner asked for it. */
    function draftedWhen(s) {
        const m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        if (!m) return String(s || '');
        const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'];
        let h = parseInt(m[4], 10);
        const ap = h >= 12 ? 'pm' : 'am';
        h = (h % 12) || 12;
        return MONTHS[parseInt(m[2], 10) - 1] + ' ' + parseInt(m[3], 10) + ', ' + m[1] + ' ' + h + ':' + m[5] + ap;
    }

    function renderDraftRow(d) {
        const lots = (d.lots || []).map((l) => esc(l.lotName)).join(', ') || 'None';
        const dateLabel = d.targetDate ? prettyDateFull(d.targetDate) : 'No date';
        const priority = d.priority || 'medium';
        const priorityCap = priority.charAt(0).toUpperCase() + priority.slice(1);
        return `<div class="card p-3 draft-row" data-id="${d.id}" style="border-left:3px solid #50a5f1;">
            <p class="font-bold text-gray-900 text-sm">${esc(d.activityTitle)}</p>
            <p class="text-xs text-gray-500 mt-0.5">${esc(dateLabel)} · Lots: ${lots}</p>
            ${d.updatedAt ? `<p class="text-xs text-gray-400 mt-0.5">Drafted ${esc(draftedWhen(d.updatedAt))}</p>` : ''}
            <div class="mt-2"><span class="pill pill-${esc(priority)}">${esc(priorityCap)}</span></div>
            <div class="mt-2 flex items-center justify-between gap-2">
                <button type="button" class="btn btn-primary btn-sm restore-draft-btn${LOCK_EDIT_CLS}" data-id="${d.id}" data-name="${esc(d.activityTitle)}"${LOCK_EDIT} title="${esc(editTitle('Put this draft back on the board'))}">Restore</button>
                <button type="button" class="icon-btn icon-btn-danger delete-draft-btn${LOCK_EDIT_CLS}" data-id="${d.id}" data-name="${esc(d.activityTitle)}"${LOCK_EDIT} title="${esc(editTitle('Delete draft'))}">${SVG.trash}</button>
            </div>
        </div>`;
    }

    function draftHits() {
        if (!draftQuery) return ALL_DRAFTS;
        return ALL_DRAFTS.filter((d) => [
            d.activityTitle, d.priority,
            d.targetDate ? prettyDateFull(d.targetDate) : '',
            d.updatedAt ? draftedWhen(d.updatedAt) : '',
            ...(d.lots || []).map((l) => l.lotName),
        ].join(' ').toLowerCase().includes(draftQuery));
    }

    const DRAFTS_MORE_HINT = '<p class="text-center text-gray-400 py-2 text-xs" id="draftsMoreHint">Scroll for more…</p>';

    function paintDrafts() {
        const container = $id('draftsListContainer');
        const searchWrap = $id('draftsSearchWrap');
        if (!ALL_DRAFTS.length) {
            container.innerHTML = '';
            container.classList.add('hidden');
            searchWrap?.classList.add('hidden');
            $id('draftsEmpty').classList.remove('hidden');
            return;
        }
        $id('draftsEmpty').classList.add('hidden');
        searchWrap?.classList.remove('hidden');
        container.classList.remove('hidden');
        const hits = draftHits();
        if (!hits.length) {
            container.innerHTML = '<p class="text-center text-gray-400 py-6 text-sm">No drafts match your search.</p>';
            return;
        }
        container.innerHTML = hits.slice(0, draftShown).map(renderDraftRow).join('')
            + (hits.length > draftShown ? DRAFTS_MORE_HINT : '');
    }

    function renderDraftsList(drafts) {
        ALL_DRAFTS = drafts || [];
        draftShown = DRAFT_PAGE;
        paintDrafts();
    }

    /* One exit for every row removal, so the search and the paging stay
       truthful about what is left. */
    function dropDraftRow(id) {
        ALL_DRAFTS = ALL_DRAFTS.filter((d) => String(d.id) !== String(id));
        paintDrafts();
    }

    let draftSearchTimer = null;
    $id('draftsSearch')?.addEventListener('input', (e) => {
        clearTimeout(draftSearchTimer);
        draftSearchTimer = setTimeout(() => {
            draftQuery = e.target.value.trim().toLowerCase();
            draftShown = DRAFT_PAGE;
            paintDrafts();
        }, 150);
    });

    // Nearing the bottom of the sheet appends the next page in place.
    $qs('#draftsSheet .sheet-body')?.addEventListener('scroll', (e) => {
        const el = e.target;
        if (el.scrollTop + el.clientHeight < el.scrollHeight - 140) return;
        const hits = draftHits();
        if (draftShown >= hits.length) return;
        const from = draftShown;
        draftShown += DRAFT_PAGE;
        $id('draftsMoreHint')?.remove();
        $id('draftsListContainer').insertAdjacentHTML('beforeend',
            hits.slice(from, draftShown).map(renderDraftRow).join('')
            + (hits.length > draftShown ? DRAFTS_MORE_HINT : ''));
    });

    $id('openDraftsBtn')?.addEventListener('click', async () => {
        const container = $id('draftsListContainer');
        container.classList.remove('hidden');
        container.innerHTML = '<div class="text-center text-gray-400 py-6 text-sm">Loading…</div>';
        $id('draftsEmpty').classList.add('hidden');
        const searchEl = $id('draftsSearch');
        if (searchEl) searchEl.value = '';
        draftQuery = '';
        openSheet('draftsSheet');
        try {
            const res = await api(U.drafts());
            const n = (res.data || []).length;
            const badge = $id('draftsBadge');
            if (badge) badge.textContent = n;
            renderDraftsList(res.data || []);
        } catch (err) {
            toast(err.message, 'error');
            renderDraftsList([]);
        }
    });

    document.addEventListener('click', async (e) => {
        const restoreBtn = e.target.closest('.restore-draft-btn');
        if (restoreBtn) {
            if (!mayEditBoard()) return;
            const id = restoreBtn.getAttribute('data-id');
            const name = restoreBtn.getAttribute('data-name') || 'activity';
            restoreBtn.disabled = true;
            try {
                const res = await api(U.fromDraft(id), { method: 'POST' });
                toast(`"${name}" restored`);
                _renderCardOrReplace(res.data);
                bumpDraftsBadge(-1);
                dropDraftRow(id);
                pushUndo(`Restore '${name}' from drafts`, async () => {
                    const r = await api(U.toDraft(id), { method: 'POST' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'undo failed');
                    _removeCardById(id);
                    bumpDraftsBadge(1);
                }, async () => {
                    const r = await api(U.fromDraft(id), { method: 'POST' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                    _renderCardOrReplace(r.data);
                    bumpDraftsBadge(-1);
                    dropDraftRow(id);
                });
            } catch (err) {
                toast(err.message, 'error');
                restoreBtn.disabled = false;
            }
            return;
        }
        const deleteBtn = e.target.closest('.delete-draft-btn');
        if (deleteBtn) {
            if (!mayEditBoard()) return;
            const id = deleteBtn.getAttribute('data-id');
            const name = deleteBtn.getAttribute('data-name') || 'draft';
            const ok = await confirmAction({
                title: 'Delete draft',
                message: `Delete the draft "${name}"?`,
                detail: 'You can undo this right away (Ctrl+Z). It goes back to your drafts.',
                confirmText: 'Delete Draft',
            });
            if (!ok) return;
            try {
                const res = await apiQ(U.destroy(id), { method: 'DELETE' }, 'Deleted an activity', 'del:' + id);
                dropDraftRow(id);
                bumpDraftsBadge(-1);
                // Same rule as deleting a live activity above: the step back
                // is a restore, and a restore needs the server.
                if (res && res.queued) {
                    toast('Deleted on this phone. It syncs when you are back online. No undo until then.');
                    return;
                }
                toast(`Draft "${name}" deleted`);
                pushUndo(`Delete draft '${name}'`, async () => {
                    const r = await api(U.restore(id), { method: 'POST' });
                    if (!r || !r.success) throw new Error((r && r.message) || 'restore failed');
                    bumpDraftsBadge(1);
                    // If the drafts sheet is open, surface the returned row again.
                    const sheet = $id('draftsSheet');
                    if (sheet && sheet.classList.contains('is-open')) {
                        ALL_DRAFTS.unshift({
                            id: r.data.id,
                            activityTitle: r.data.activityTitle,
                            targetDate: r.data.targetDate,
                            lots: r.data.lots || [],
                            priority: r.data.priority,
                            updatedAt: r.data.updated_at || null,
                        });
                        paintDrafts();
                    }
                }, async () => {
                    const r = await apiQ(U.destroy(id), { method: 'DELETE' }, 'Deleted an activity', 'del:' + id);
                    if (!r || !r.success) throw new Error((r && r.message) || 'delete failed');
                    bumpDraftsBadge(-1);
                    dropDraftRow(id);
                });
            } catch (err) {
                toast(err.message, 'error');
            }
        }
    });

    /* ================================================================
     * 13. LABOR REPORT — a full page now; the picker just navigates.
     * ================================================================ */

    $id('openReportBtn')?.addEventListener('click', () => openSheet('reportPickerSheet'));
    $id('reportLaborBtn')?.addEventListener('click', () => {
        closeSheet('reportPickerSheet');
        window.location.href = SRV.x_sm_labor_report + '?id=' + SRV.SCHEDULE_ID;
    });

    /* ================================================================
     * 14. VERSIONS
     * ================================================================ */

    function activeVersionChip() {
        return $qs('#versionStrip .version-chip[data-is-active="1"]');
    }

    // A schedule may hold at most 4 versions (Original + 3). Hide the add
    // button once the limit is reached; the server enforces it regardless.
    const MAX_VERSIONS = 4;
    function enforceVersionLimit() {
        const addBtn = $id('addVersionBtn');
        if (!addBtn) return;
        const atLimit = $qsa('#versionStrip .version-chip').length >= MAX_VERSIONS;
        addBtn.classList.toggle('hidden', atLimit);
    }
    enforceVersionLimit();

    $id('versionStrip')?.addEventListener('click', async (e) => {
        // The strip lives in the header bar, not the board, so the sweep that
        // greys the day's buttons never saw it. Both branches below write:
        // switching the active version re-points the whole schedule.
        //
        // Asked per branch rather than at the top. The strip is a horizontal
        // scroller, so a viewer's clicks land in its padding and on the chip
        // that is already active far more often than on anything that writes —
        // and a refusal toast for scrolling past your own versions is noise,
        // not an explanation.
        if (e.target.closest('#addVersionBtn')) {
            if (!mayEditBoard()) return;
            if ($qsa('#versionStrip .version-chip').length >= MAX_VERSIONS) {
                toast(`You can have at most ${MAX_VERSIONS} versions. Delete one to make room.`, 'error');
                return;
            }
            $id('newVersionName').value = '';
            $id('newVersionDescription').value = '';
            const active = activeVersionChip();
            if (active) $id('newVersionSource').value = active.getAttribute('data-version-id');
            $id('newVersionSetActive').checked = true;
            openSheet('versionSheet');
            window.smFocus($id('newVersionName'), { delay: 250 });
            return;
        }
        const chip = e.target.closest('.version-chip');
        if (!chip) return;
        if (chip.getAttribute('data-is-active') === '1') return;
        if (!mayEditBoard()) return;   // now it is a real switch, so say why not
        const id = chip.getAttribute('data-version-id');
        const name = chip.getAttribute('data-version-name') || 'version';
        const ok = await confirmAction({
            title: 'Switch version?',
            message: `Use "${name}" as the active version? The board, exports, presentations and labor will all follow it.`,
            confirmText: 'Switch',
            confirmClass: 'btn-primary',
        });
        if (!ok) return;
        const loader = screenLoader(`Switching to "${name}"…`);
        try {
            await api(U.versionSetActive(id), { method: 'POST' });
            setTimeout(() => location.reload(), 150);
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
        }
    });

    $id('saveNewVersionBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const versionName = ($id('newVersionName').value || '').trim();
        if (!versionName) {
            toast('Give the version a name.', 'error');
            $id('newVersionName').focus();
            return;
        }
        const body = {
            versionName,
            description: $id('newVersionDescription').value || '',
            setActive: $id('newVersionSetActive').checked ? 1 : 0,
        };
        const sourceId = $id('newVersionSource').value;
        if (sourceId) body.sourceVersionId = parseInt(sourceId, 10);
        btn.disabled = true;
        const loader = screenLoader(`Creating "${versionName}"…`);
        try {
            await api(U.versionStore(), { method: 'POST', body });
            closeSheet('versionSheet');
            setTimeout(() => location.reload(), 150);
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
            btn.disabled = false;
        }
    });

    /* Rename / duplicate / delete, for whichever version was asked about.
     *
     * It used to read the active chip and nothing else, because the only door
     * was the ⋮ beside the strip. The versions sheet now puts a pencil on
     * every row, so the box has to be able to open on a version you are not
     * currently in — which is the whole point of editing from a list. */
    function openManageVersion(chip) {
        if (!mayEditBoard()) return;
        if (!chip) {
            toast('No version to manage.', 'error');
            return;
        }
        const isOriginal = chip.getAttribute('data-is-original') === '1';
        $id('renameVersionId').value = chip.getAttribute('data-version-id');
        $id('renameVersionName').value = chip.getAttribute('data-version-name') || '';
        $id('renameVersionDescription').value = chip.getAttribute('data-version-description') || '';
        $id('deleteVersionZone').classList.toggle('hidden', isOriginal);
        $id('originalVersionHint').classList.toggle('hidden', !isOriginal);
        // Duplicate is only offered while there's room for another version.
        $id('duplicateVersionZone')?.classList.toggle('hidden', $qsa('#versionStrip .version-chip').length >= MAX_VERSIONS);
        openSheet('manageVersionSheet');
    }
    window.smManageVersion = openManageVersion;

    $id('manageVersionBtn')?.addEventListener('click', () => openManageVersion(activeVersionChip()));

    // Duplicate the version currently open in the manage sheet — a full fork
    // (activities + items + lots/workers + date notes), left inactive.
    $id('duplicateVersionBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const id = $id('renameVersionId').value;
        const name = ($id('renameVersionName').value || 'Version').trim();
        if (!id) return;
        if ($qsa('#versionStrip .version-chip').length >= MAX_VERSIONS) {
            toast(`You can have at most ${MAX_VERSIONS} versions. Delete one to make room.`, 'error');
            return;
        }
        btn.disabled = true;
        const loader = screenLoader(`Duplicating "${name}"…`);
        try {
            await api(U.versionStore(), {
                method: 'POST',
                body: {
                    versionName: `Copy of ${name}`.slice(0, 120),
                    description: $id('renameVersionDescription').value || '',
                    setActive: 0,
                    sourceVersionId: parseInt(id, 10),
                },
            });
            closeSheet('manageVersionSheet');
            setTimeout(() => location.reload(), 150);
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
            btn.disabled = false;
        }
    });

    $id('saveRenameVersionBtn')?.addEventListener('click', async (e) => {
        if (!mayEditBoard()) return;
        const btn = e.currentTarget;
        const id = $id('renameVersionId').value;
        const versionName = ($id('renameVersionName').value || '').trim();
        if (!id || !versionName) {
            toast('Give the version a name.', 'error');
            return;
        }
        btn.disabled = true;
        const loader = screenLoader('Saving version…');
        try {
            await api(U.versionUpdate(id), {
                method: 'PUT',
                body: { versionName, description: $id('renameVersionDescription').value || '' },
            });
            closeSheet('manageVersionSheet');
            setTimeout(() => location.reload(), 150);
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
            btn.disabled = false;
        }
    });

    $id('deleteVersionBtn')?.addEventListener('click', async () => {
        if (!mayEditBoard()) return;
        // The version whose pencil was tapped, not whichever one is active: the sheet opens for any of them.
        const chip = $qs(`#versionStrip .version-chip[data-version-id="${$id('renameVersionId').value}"]`);
        if (!chip) return;
        const active = chip.getAttribute('data-is-active') === '1';
        if (chip.getAttribute('data-is-original') === '1') {
            toast('The Original version cannot be deleted.', 'error');
            return;
        }
        const id = chip.getAttribute('data-version-id');
        const name = chip.getAttribute('data-version-name') || 'version';
        const ok = await confirmAction({
            title: 'Delete version',
            message: `Delete the whole "${name}" version?`,
            detail: `All its activities are deleted with it${active ? ', and the Original version becomes active again' : '. The version you are using stays as it is'}. The Undo button cannot bring it back.`,
            confirmText: 'Delete Version',
        });
        if (!ok) return;
        const loader = screenLoader(`Deleting "${name}"…`);
        try {
            await api(U.versionDelete(id), { method: 'DELETE' });
            closeSheet('manageVersionSheet');
            setTimeout(() => location.reload(), 150);
        } catch (err) {
            loader.hide();
            toast(err.message, 'error');
        }
    });

    /* ================================================================
     * INIT
     * ================================================================ */

    recomputeLotDayZero();
    refreshNameDatalist();
    refreshHistoryBtns();
    refreshItemsEmptyState();
    refreshDayWarnings();   // seed the per-day reminder pills (rain rule fills in once weather loads)

    // The calendar view lives in its own script and drives these.
    window.smOpenActivity = (id) => {
        const card = $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        if (card && card.getAttribute('data-is-done') === '1') {
            toast('This activity is done and locked. Untick it first.');
            return Promise.resolve();
        }
        return openEditActivitySheet(id);
    };
    window.smAddActivityOn = openAddActivitySheet;
    window.smMoveActivityToDate = moveSingleActivity;

    // Quick "today & tomorrow" — jump straight to those days for fast access.
    // It scrolls rather than filters, so the rest of the plan stays visible.
    const ttBtn = $id('todayTomorrowBtn');
    function _findGroup(dateIso) {
        return $qs(`#activitiesList .date-group[data-date="${dateIso}"]`);
    }
    /* A day the jump can land on: on the board, not filtered away, and with
     * at least one activity still showing. Hiding a lot collapses every day
     * that only had that lot's work (display:none), and scrollIntoView on a
     * hidden element is a silent no-op — which is exactly how the today
     * button "did nothing" while a lot filter was on. */
    function _groupHasWork(g) {
        return !!g && !g.classList.contains('group-collapsed')
            && $qsa('.activity-card[data-id]:not(.filter-hidden)', g).length > 0;
    }
    /* The closest day that is showing work, in EITHER direction — a season
     * that has ended still has a board worth landing on. Upcoming wins a
     * dead-even tie: tomorrow beats yesterday. */
    function _nearestWorkingGroup(todayIso) {
        const todayMs = new Date(todayIso + 'T00:00:00').getTime();
        let best = null;
        let bestScore = Infinity;
        $qsa('#activitiesList .date-group[data-date]').forEach((g) => {
            const d = g.getAttribute('data-date');
            if (!d || d === '__no-date__' || !_groupHasWork(g)) return;
            const dist = Math.abs(new Date(d + 'T00:00:00').getTime() - todayMs);
            const score = dist + (d < todayIso ? 1 : 0);   // the tie-break
            if (score < bestScore) { bestScore = score; best = g; }
        });
        return best;
    }
    /* Land on the day, and stay landed.
     *
     * A smooth scroll aims at a position worked out the moment it starts, so
     * anything that changes height while it flies sends it somewhere else.
     * Two things used to: the days were unfolded AFTER the scroll began, and
     * on a first open the board is still settling — fold state restored,
     * reminder pills filled in, pictures decoding. That is how "scroll to
     * today" arrived at the bottom of the board.
     *
     * So: open the days first, wait two frames for the layout, then scroll —
     * and look again when the animation should be done, correcting once if
     * the ground moved anyway. */
    function _jumpToDay(target, openThese) {
        openThese.forEach((g) => {
            // Jumping to a day should show its work, not a folded header.
            g.classList.remove('is-folded');
            OPEN_DAYS.add((g.getAttribute('data-date') || '').trim());
            g.classList.add('tt-highlight');
            setTimeout(() => g.classList.remove('tt-highlight'), 2200);
        });
        if (openThese.length) saveOpenDays();

        // Landed means "near the top of the scrollport", allowing for the
        // sticky toolbar the group tucks under (its scroll-margin-top).
        const drift = () => Math.abs(target.getBoundingClientRect().top - _stickyTop());
        const settle = (tries) => {
            target.scrollIntoView({ behavior: tries === 0 ? 'smooth' : 'auto', block: 'start' });
            if (tries >= 2) return;
            // 420ms covers a smooth scroll; the correction is instant.
            setTimeout(() => { if (drift() > 24) settle(tries + 1); }, tries === 0 ? 420 : 140);
        };
        /* Two frames is the ideal: one for the class change, one for the
         * layout. But frames are not promised — a throttled or backgrounded
         * tab can sit on a nested rAF indefinitely, and a jump that never
         * fires is worse than one that lands badly. Whichever arrives first
         * wins, and it only ever runs once. */
        let fired = false;
        const go = () => { if (fired) return; fired = true; settle(0); };
        requestAnimationFrame(() => requestAnimationFrame(go));
        setTimeout(go, 80);
    }
    function _stickyTop() {
        // What scroll-margin-top puts between the group and the scrollport's
        // edge, read from the element rather than guessed at in two places.
        const v = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
        return window.matchMedia('(min-width: 768px)').matches ? 7.7 * v : 6.9 * v;
    }

    /* Arrive on the thing a link named. A tag shelf points at one activity
       (?highlight=<id>) or at the day something lives on (?day=<iso> — an
       expense, an income, a day note), and the board answers by unfolding
       that day, landing on it, and flashing the exact card when one was
       named. The shell hands the query over via showModule (the board is
       the page, it cannot be re-fetched with a deep link the way the other
       panes are); a full-page arrival reads its own location. Hunted with
       retries, because the board paints after its data lands. */
    window.smBoardSpot = function (qs) {
        const p = new URLSearchParams(qs || location.search);
        const actId = p.get('highlight');
        const dayIso = p.get('day');
        if (!actId && !dayIso) return;
        // Patient: the board paints only after its data crosses a farm
        // connection, and giving up before it does reads as a dead link.
        let tries = 120;
        const hunt = () => {
            let card = null;
            let group = null;
            if (actId) {
                card = document.querySelector(`#activitiesList .activity-card[data-id="${actId}"]`);
                group = card ? card.closest('.date-group') : null;
            } else {
                group = document.querySelector(`#activitiesList .date-group[data-date="${dayIso}"]`);
            }
            if (!group) { tries -= 1; if (tries > 0) setTimeout(hunt, 250); return; }
            if (window.smSetActivitiesView) window.smSetActivitiesView('list');
            _jumpToDay(group, [group]);
            if (card) setTimeout(() => {
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                card.classList.add('sm-spotted');
                setTimeout(() => card.classList.remove('sm-spotted'), 2600);
            }, 700);
        };
        hunt();
    };
    // The shell scrubs the address bar to its clean form on boot; the saved
    // copy is the query the reader actually arrived with.
    window.smBoardSpot(window.__boardArriveQuery || location.search);
    ttBtn?.addEventListener('click', () => {
        // Scrolling needs the list; hop out of calendar view first.
        if (window.smSetActivitiesView) window.smSetActivitiesView('list');
        const { today, tomorrow } = _ttDates();
        const todayGroup = _findGroup(today);
        const tomorrowGroup = _findGroup(tomorrow);
        /* Land where there is something to SEE: today if it is showing work,
         * else tomorrow, else the closest day that is — in either direction,
         * honouring whatever filters are on. Only when the whole board is
         * empty of visible work does it settle for today's empty date (a
         * fresh season made of nothing but + Add days still deserves a
         * landing), and only with nowhere at all does it give up. */
        const target = [todayGroup, tomorrowGroup].find(_groupHasWork)
            || _nearestWorkingGroup(today)
            || todayGroup || tomorrowGroup;
        if (!target) { toast('No activities to jump to.', 'error'); return; }
        // Defer so a just-triggered view switch has rendered the list. The
        // day landed on is opened too, not just today and tomorrow: arriving
        // at a folded header shows nothing of what is there.
        const toOpen = [...new Set([todayGroup, tomorrowGroup, target].filter(Boolean))]
            .filter((g) => !g.classList.contains('group-collapsed'));
        setTimeout(() => _jumpToDay(target, toOpen), 60);
        const landed = (target.getAttribute('data-date') || '').trim();
        toast(target === todayGroup || target === tomorrowGroup ? 'Jumped to today'
            : (landed > today ? 'Jumped to the next day with work' : 'Jumped to the last day with work'));
    });
    window.smTodayTomorrowActive = () => false;

    /* ================================================================
     * 14. Collab Room LIVE MERGE — apply teammates' board changes in
     * place (no reload). Broadcast from the mutation endpoints over the
     * shared private board channel; each type maps to the same local
     * apply function the acting client used. Own echoes are skipped.
     * ================================================================ */
    (function collabLiveMerge() {
        if (!window.Echo) return;   // no realtime configured → nothing to do
        const ME = SRV.ME;
        const cardOf = (id) => $qs(`#activitiesList .activity-card[data-id="${id}"]`);
        const activeVersion = () => {
            const el = document.querySelector('.version-chip[data-is-active="1"], .version-chip.is-active');
            return el ? (parseInt(el.getAttribute('data-version-id'), 10) || null) : null;
        };
        let reloadTimer = null;
        const softReload = () => { if (!reloadTimer) reloadTimer = setTimeout(() => location.reload(), 400); };
        function applyReorder(items) {
            (items || []).forEach((it) => {
                const c = cardOf(it.id); if (!c) return;
                if (it.targetDate) c.setAttribute('data-target-date', it.targetDate);
                if (Object.prototype.hasOwnProperty.call(it, 'targetEndDate')) c.setAttribute('data-target-end-date', it.targetEndDate || '');
                if (it.sequenceOrder != null) c.setAttribute('data-sequence-order', it.sequenceOrder);
            });
            reorderAndRenumberActivities(true);
        }

        /* A 'reload' says something changed and names what, so the page reload
         * its name promises is the last resort rather than the first move —
         * a teammate ticking a reminder should not cost everyone else their
         * scroll position, their open sheets and a second of blank board.
         * Each branch below is a thing the payload can be applied to directly. */
        async function applyReload(d) {
            if (d.attendanceDate) { applyAttendanceTick(d); return; }
            // Tags travel whole, so the chip row is repainted from the event.
            if (d.id && Array.isArray(d.tags) && cardOf(d.id)) {
                const c = cardOf(d.id);
                c.setAttribute('data-tags', JSON.stringify(d.tags));
                // paintCardTags, not rememberTags: the tag sheet on THIS screen
                // belongs to whatever activity this viewer opened, if any.
                paintCardTags(d.id, d.tags);
                return;
            }
            const moneyDate = d.expenseDate || d.incomeDate;
            if (moneyDate) { refreshDayMoney(moneyDate); return; }
            // Anything else about one card — an appended note, a ticked
            // reminder, a changed roster — comes back complete from show().
            if (d.id && cardOf(d.id)) {
                try {
                    const res = await api(U.show(d.id));
                    if (res && res.data) { _renderCardOrReplace(res.data); return; }
                } catch (_) { /* fall through to the blunt instrument */ }
            }
            softReload();   // day notes, inline notes, markers — page-level
        }

        /* One name, one day, ticked or unticked. Every card already carries
         * what that person is worth, so the row, the block total and the day's
         * cash pill all follow from the DOM — nothing to ask the server. */
        function applyAttendanceTick(d) {
            const rows = $qsa(`#activitiesList .act-check[data-att-date="${d.attendanceDate}"] .act-check-row[data-att-worker="${d.workerId}"]`);
            if (!rows.length) return;
            rows.forEach((row) => {
                const box = row.querySelector('input[type=checkbox]');
                if (box) box.checked = !!d.present;
                row.classList.toggle('is-out', !d.present);
                const block = row.closest('.act-check');
                if (!block) return;
                let sum = 0;
                $qsa('.act-check-row', block).forEach((r) => {
                    if (r.querySelector('input')?.checked) {
                        sum += Number((r.querySelector('.act-check-pay')?.textContent || '').replace(/[^0-9.]/g, '')) || 0;
                    }
                });
                const out = block.querySelector('[data-att-total]');
                if (out) out.textContent = money(sum);
                // A checklist card's labour IS its payable sum, which is what
                // the day header adds up.
                row.closest('.activity-card')?.setAttribute('data-labour', String(sum));
            });
            paintAllDayCash();
        }

        let ch;
        try { ch = window.Echo.private('schedule-board.' + SCHEDULE_ID); } catch (_) { return; }
        ch.listen('.activity', (p) => {
            if (!p || p.actorUserId === ME) return;
            if (p.type === 'version-active') { location.reload(); return; }
            const cur = activeVersion();
            if (p.versionId && cur && p.versionId !== cur) return;   // change is for another version
            const d = p.data || {};
            try {
                switch (p.type) {
                    // The event reaches everyone in the room, so it carries no money (MoneyView).
                    // Whoever may see money reads the card back with their own figures.
                    case 'saved':
                        if (!d.id) break;
                        // Moved onto a day still kept from the workers: it leaves a worker's board.
                        if (WORKER_DAYS_HIDE && (d.wkHidden || workersMiss(String(d.targetDate || '').slice(0, 10)))) { _removeCardById(d.id); break; }
                        if (MONEY_HIDDEN) { _renderCardOrReplace(d); break; }
                        api(U.show(d.id)).then((res) => _renderCardOrReplace(res && res.data ? res.data : d))
                            .catch(() => _renderCardOrReplace(d));
                        break;
                    case 'deleted': if (d.id) { const bought = hasBuys(d.id); _removeCardById(d.id); if (bought) window.ivDayChanged?.(); } break;
                    case 'toggle-done': { const c = cardOf(d.id); if (c) applyDoneState(c, !!d.isDone); break; }
                    case 'toggle-hidden': { const c = cardOf(d.id); if (c) { c.classList.toggle('is-hidden', !!d.isHidden); refreshHiddenActivityCount(); } break; }
                    // Somebody else moved the star. It is a mark on a shared
                    // board, so it changes colour under everyone at once.
                    case 'marker': { const v = Number(d.markerColor ?? 0) || 0; $qsa(`[data-star-btn][data-id="${d.id}"]`).forEach((b) => { b.setAttribute('data-star', String(v)); b.setAttribute('aria-label', `Marker: ${starName(v)}`); b.setAttribute('title', v ? `Marker: ${starName(v)}` : 'Marker: tap to pick a colour'); }); break; }
                    case 'worker-days': WORKER_DAYS = d; if (WORKER_DAYS_HIDE) softReload(); else paintWorkerDays(); break;
                    case 'set-date': if (WORKER_DAYS_HIDE && d.wkHidden) { _removeCardById(d.id); break; } { const c = cardOf(d.id); if (c) { c.setAttribute('data-target-date', d.targetDate); reorderAndRenumberActivities(true); } break; }
                    case 'reordered': applyReorder(d.items); break;
                    // Async, so the switch's own try/catch cannot see it fail:
                    // it carries its own fallback to the page reload.
                    case 'reload': applyReload(d).catch(softReload); break;
                    default: softReload(); break;   // markers, version bookkeeping, etc.
                }
            } catch (e) { softReload(); }
        });
    })();

    /* ---- Hide fully-done days -------------------------------------------
     * One toolbar toggle folds away every date where ALL activities are
     * checked done. Height-animated with the house easing, remembered per
     * schedule, re-applied after every re-render (both renderers land in
     * the same DOM, so this filter only ever reads the live list). */
    (() => {
        const btn = $id('toggleDoneDaysBtn');
        if (!btn) return;
        const KEY = `actHideDoneDays:${SCHEDULE_ID}`;
        let on = false;
        try { on = localStorage.getItem(KEY) === '1'; } catch (e) { /* private mode */ }
        const EASE = '.28s cubic-bezier(.22,1,.36,1)';
        const allDone = (g) => {
            const cards = $qsa('.activity-card', g);
            return cards.length > 0 && cards.every((c) => c.getAttribute('data-is-done') === '1');
        };
        function fold(g, hide, animate) {
            if (g.classList.contains('done-day-away') === hide) return;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (!animate || reduce) { g.classList.toggle('done-day-away', hide); return; }
            if (hide) {
                g.style.height = `${g.offsetHeight}px`;
                g.style.overflow = 'hidden';
                void g.offsetHeight;
                g.style.transition = `height ${EASE}, opacity ${EASE}, margin ${EASE}`;
                g.style.height = '0px'; g.style.opacity = '0';
                g.style.marginTop = '0'; g.style.marginBottom = '0';
                setTimeout(() => { g.classList.add('done-day-away'); g.style.cssText = ''; }, 300);
            } else {
                g.classList.remove('done-day-away');
                const h = g.offsetHeight;
                g.style.height = '0px'; g.style.opacity = '0'; g.style.overflow = 'hidden';
                g.style.marginTop = '0'; g.style.marginBottom = '0';
                void g.offsetHeight;
                g.style.transition = `height ${EASE}, opacity ${EASE}, margin ${EASE}`;
                g.style.height = `${h}px`; g.style.opacity = '1';
                g.style.marginTop = ''; g.style.marginBottom = '';
                setTimeout(() => { g.style.cssText = ''; }, 320);
            }
        }
        function paint() {
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            btn.title = on ? 'Show days where all work is done' : 'Hide days where all work is done';
            const label = on ? 'Show done days' : 'Hide done days';
            const lbl = $id('toggleDoneDaysLabel');
            if (lbl) lbl.textContent = label;
            const sheetLbl = $id('actDoneDaysLabel');
            if (sheetLbl) sheetLbl.textContent = label;
        }
        function apply(animate) {
            $qsa('#activitiesList .date-group').forEach((g) => fold(g, on && allDone(g), animate));
            paint();
        }
        btn.addEventListener('click', () => {
            holdTheBoardStill(() => {
                on = !on;
                try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) { /* fine */ }
                apply(true);
            });
        });
        // Checking a day's last open activity folds it away on the spot;
        // unchecking one brings the day back.
        document.addEventListener('click', (e) => {
            if (on && e.target.closest('.done-check')) setTimeout(() => apply(true), 350);
        });
        document.addEventListener('activities:rendered', () => apply(false));
        apply(false);
    })();

    /* ---- "What the board shows" (phones) ------------------------------
     * One eye button instead of two toggles in a crowded toolbar. The rows
     * forward to the real buttons — which still own the logic and the
     * persistence — and the sheet stays open so both can be set in one go,
     * with the board visibly changing behind it. */
    (() => {
        const btn = $id('viewFilterBtn');
        if (!btn) return;
        const VF_TARGETS = {
            empty: 'toggleEmptyDatesBtn',
            done: 'toggleDoneDaysBtn',
            hidden: 'toggleHiddenBtn',
            contract: 'contractAllBtn',
            view: 'viewToggleBtn',
        };

        /* Day-zero only: the anchors every other date is counted from. Not a
         * toggle over some other button's state — it owns its own, kept per
         * schedule like the rest, and folds away any day left with nothing to
         * show so the board does not fill with empty headers. */
        const DZ_KEY = `actDayZeroOnly:${SCHEDULE_ID}`;
        let dzOnly = false;
        try { dzOnly = localStorage.getItem(DZ_KEY) === '1'; } catch (e) { /* private mode */ }
        function isAnchor(card) {
            return card.getAttribute('data-is-day-zero') === '1'
                || card.getAttribute('data-is-transplant') === '1';
        }
        function applyDayZero() {
            document.body.classList.toggle('only-day-zero', dzOnly);
            let shown = 0;
            $qsa('#activitiesList .date-group').forEach((g) => {
                const cards = $qsa('.activity-card', g);
                const keep = cards.filter(isAnchor).length;
                shown += keep;
                g.classList.toggle('dz-away', dzOnly && keep === 0);
            });
            const state = $id('vfDayZeroState');
            if (state) {
                state.textContent = dzOnly ? 'On' : 'Off';
                state.classList.toggle('is-off', !dzOnly);
            }
            const sub = $id('vfDayZeroSub');
            if (sub) {
                sub.textContent = dzOnly
                    ? (shown === 1 ? '1 day zero on the board' : shown + ' day zeros on the board')
                    : 'The DAS 0, DAP 0 and DAT 0 days';
            }
            const empty = $id('dayZeroNone');
            if (empty) empty.classList.toggle('hidden', !dzOnly || shown > 0);
        }
        function paint() {
            const emptyHidden = document.body.classList.contains('hide-empty-dates');
            const doneHidden = $id('toggleDoneDaysBtn')?.getAttribute('aria-pressed') === 'true';
            const hiddenShown = document.body.classList.contains('show-hidden-activities');
            [['vfEmptyState', emptyHidden], ['vfDoneState', doneHidden], ['vfHiddenState', !hiddenShown]].forEach(([id, hidden]) => {
                const el = $id(id);
                if (!el) return;
                el.textContent = hidden ? 'Hidden' : 'Shown';
                el.classList.toggle('is-off', hidden);
            });
            // Nothing hidden, nothing to offer.
            const n = $qsa('#activitiesList .activity-card.is-hidden').length;
            $id('vfHiddenRow')?.classList.toggle('is-gone', n === 0);
            const sub = $id('vfHiddenSub');
            if (sub) sub.textContent = n + (n === 1 ? ' activity kept out of prints' : ' activities kept out of prints');
            // The view row names the view a tap switches TO, same as the
            // real toolbar toggle it forwards to.
            const vName = $id('vfViewName');
            if (vName) {
                const toCalendar = ($id('viewToggleLabel')?.textContent || '').includes('Calendar');
                vName.textContent = toCalendar ? 'Calendar view' : 'List view';
                const vSub = $id('vfViewSub');
                if (vSub) vSub.textContent = toCalendar ? 'See the days on a month grid' : 'Back to the list';
            }
            btn.classList.toggle('is-filtering', emptyHidden || doneHidden || dzOnly);
            applyDayZero();
        }
        btn.addEventListener('click', () => { paint(); openSheet('viewFilterSheet'); });
        document.addEventListener('click', (e) => {
            const row = e.target.closest('.view-filter-row');
            if (!row) return;
            if (row.dataset.viewFilter === 'dayzero') {
                dzOnly = !dzOnly;
                try { localStorage.setItem(DZ_KEY, dzOnly ? '1' : '0'); } catch (e) { /* fine */ }
                paint();
                return;
            }
            const target = VF_TARGETS[row.dataset.viewFilter];
            if (!target) return;
            $id(target)?.click();
            // Contract all and the view switch change the whole board — get
            // out of the way so the result is what you see. The rest are
            // toggles: stay open.
            if (row.dataset.viewFilter === 'contract' || row.dataset.viewFilter === 'view') closeSheet('viewFilterSheet');
            else setTimeout(paint, 60);   // let the real toggle repaint first
        });
        document.addEventListener('activities:rendered', paint);
        paint();
    })();
});
