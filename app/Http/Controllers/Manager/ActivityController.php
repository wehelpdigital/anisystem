<?php

namespace App\Http\Controllers\Manager;

use App\Models\AsScheduleActivity;
use App\Models\AsScheduleActivityItem;
use App\Models\AsScheduleActivityVersion;
use App\Models\AsScheduleDateNote;
use App\Models\AsScheduleDayExpense;
use App\Models\AsScheduleDefaultGroupingLot;
use App\Models\AsScheduleLot;
use App\Models\AsScheduleMaterial;
use App\Models\AsScheduleService;
use App\Models\AsScheduleWorker;
use App\Services\ScheduleReadinessService;
use App\Support\DrawStrokes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Activities module — faithful port of the mother app's ActivityController
 * (btc-check aniSensoAdmin\ScheduleManager\ActivityController) minus the
 * export / worker-presentation / card-viewer document endpoints, which live
 * in Manager\DocumentController in anee.io.
 */
class ActivityController extends BaseScheduleController
{
    /**
     * The shape of a path a reference file may point at.
     *
     * Not a folder whitelist, and deliberately so. A file kept on the mother
     * app comes back under that host's own naming, and a picture chosen out
     * of the season's gallery lives wherever the module that made it put it —
     * so the folder is not something this end can enumerate. What it CAN
     * insist on is the shape: plain segments of ordinary characters, ending
     * in a media extension. No traversal, no absolute path, no backslash, and
     * nothing that could name a file outside the public media disk.
     */
    private const ATTACHABLE_PATH = '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*\.(?:jpe?g|png|webp|gif|avif|mp4|mov|m4v|webm|ogv|3gp|weba|m4a|mp3|ogg|oga|wav|aac|opus)$#i';

    /**
     * Module page — the activity timeline. Server-renders the initial
     * timeline (date groups, rest days, markers, notes) exactly like the
     * mother setup tab so the page is useful before any JS runs.
     */
    public function page(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));

        $schedule->load([
            'lots',
            'workers' => fn ($q) => $q->orderBy('priority', 'asc'),
            'materials',
            'services',
            'versions',
            'activities.workers',
            'activities.lots',
            'activities.items.material',
            'activities.items.service',
            'dateNotes',
            'dayExpenses',
            'dayIncomes',
            'progressMarkers',
            'defaultGroupings.lots',
        ]);
        // Money the worker is kept from is never sent (MoneyView): blanked in memory before anything reads it.
        $moneyHidden = \App\Support\MoneyView::hidden();
        if ($moneyHidden) {
            \App\Support\MoneyView::blankSchedule($schedule);
        }
        /* Days still being planned are not sent to a worker (WorkerDays). The
         * day counts are worked out from the whole plan first, so a hidden
         * planting day does not move every DAS after it. */
        $anchorActivities = $schedule->activities;
        $workerDaysHide = \App\Support\WorkerDays::appliesToViewer();
        \App\Support\WorkerDays::trimSchedule($schedule);
        $wdKeep = fn ($items, $dateOf) => $workerDaysHide
            ? \App\Support\WorkerDays::keep($items, (int) $schedule->id, $dateOf)
            : $items;

        $draftsCount = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('isDraft', 1)
            ->count();

        $dateNotesByDate = \App\Models\AsScheduleDateNote::byDay($schedule->dateNotes);
        $markersByDate = $schedule->progressMarkers->keyBy(fn ($m) => $m->markerDate->format('Y-m-d'));
        $expensesByDate = $schedule->dayExpenses->groupBy(fn ($e) => $e->expenseDate->format('Y-m-d'));
        /* Where each day's two strips sit. The income strip's CONTENTS are
         * fetched by the board a day at a time, but its place has to be known
         * before the day is drawn or the strip would jump after the load. */
        $expenseSortByDate = $expensesByDate->map(fn ($grp) => $grp->first()?->blockSort);
        $incomeSortByDate = $schedule->dayIncomes
            ->groupBy(fn ($i) => $i->incomeDate->format('Y-m-d'))
            ->map(fn ($grp) => $grp->first()?->blockSort);

        /* WHAT THE SHED DID, BY DAY.
         *
         * Seeded whole rather than fetched per day: unlike income, most days
         * have none of these, and the ones that do have one or two lines —
         * a whole season of them is smaller than one day's activities, and
         * fetching per day would mean a request for every day that has
         * nothing to show. */
        /* The shed's hand-made moves, one note per move on its day. Only the
         * hand's: an activity's own spend already shows on its card, and the
         * birth line is not stock. (The old SUMMARY strip — "1 change" — was
         * removed at the owner's asking; these note-shaped lines are what he
         * asked for instead.) */
        $dayInventoryNotes = \App\Support\DayStock::forBoard((int) $schedule->id);

        $activeVersion = $schedule->versions->firstWhere('isActive', true)
            ?? $schedule->versions->firstWhere('isOriginal', true)
            ?? $schedule->versions->first();

        // Positioned sticky notes that interleave with the day's activity cards.
        $inlineNotesByDate = \App\Models\AsInlineNote::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('versionId', $activeVersion?->id)
            ->orderBy('sortKey')
            ->orderBy('id')
            ->get()
            ->pipe(fn ($notes) => $wdKeep($notes, 'noteDate'))
            ->groupBy(fn ($n) => $n->noteDate->format('Y-m-d'));

        // Days the forecast store already holds a reading for, so the day
        // menu can offer "View saved weather" on exactly those.
        $savedWeatherDates = \App\Models\AsScheduleWeatherDay::where('deleteStatus', 1)
            ->where('croppingScheduleId', $schedule->id)
            ->orderBy('forecastDate')
            ->pluck('forecastDate')
            ->map(fn ($d) => $d instanceof \Illuminate\Support\Carbon ? $d->format('Y-m-d') : (string) $d)
            ->unique()
            ->values()
            ->all();

        // Every card's tags in one query — the chips they wear and the
        // handle both filter panels grab them by.
        $activityTags = \App\Support\ScheduleTags::forMany(
            $schedule->id,
            'activity',
            $schedule->activities->pluck('id')->map(fn ($v) => (int) $v)->all()
        );

        $board = [
            'savedWeatherDates' => $savedWeatherDates,
            'schedule'          => $schedule,
            'activityTags'      => $activityTags,
            'draftsCount'       => $draftsCount,
            'dateNotesByDate'   => $dateNotesByDate,
            // Where a note's map attachment leads: its saved map in Maps.
            'mapUrlByPath'      => $this->mapUrlByPath($schedule->id),
            // A note points at a lot and a task by id; these turn the ids
            // back into the words a person recognises.
            'lotNames'          => $schedule->lots->pluck('lotName', 'id')->all(),
            'activityNames'     => $wdKeep(AsScheduleActivity::active()
                ->where('croppingScheduleId', $schedule->id)
                ->where('versionId', $activeVersion?->id)
                ->get(['id', 'activityTitle', 'targetDate']), 'targetDate')
                ->pluck('activityTitle', 'id')->all(),
            // The day counts read the whole plan, hidden days included.
            'anchorActivities'  => $anchorActivities,
            // The switch on every day (owner), or which days read "Still
            // being planned" (worker).
            'workerDays'        => \App\Support\WorkerDays::payload((int) $schedule->id),
            'workerDaysHide'    => $workerDaysHide,
            'inlineNotesByDate' => $inlineNotesByDate,
            'dayInventoryNotes' => $dayInventoryNotes,
            'expensesByDate'    => $expensesByDate,
            'expenseSortByDate' => $expenseSortByDate,
            'incomeSortByDate'  => $incomeSortByDate,
            'markersByDate'     => $markersByDate,
            'activeVersion'     => $activeVersion,
            'activityTypes'   => AsScheduleActivity::ACTIVITY_TYPES,
            'waterTasks'      => AsScheduleActivity::WATER_TASKS,
            'itemCatalog'     => $moneyHidden ? array_merge($this->itemCatalog($schedule), ['prices' => []]) : $this->itemCatalog($schedule),
            'readiness'       => (new ScheduleReadinessService())->check($schedule),
        ];
        // The phone app draws the same facts itself (App\Support\Mobile\MobileScreens).
        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::board($board);
        }

        return view('sm.activities', $board);
    }

    /**
     * What is still missing from this schedule. Polled by the readiness bell
     * so the badge stays honest after an edit without a page reload.
     */
    public function readiness(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));
        $schedule->load(['lots', 'workers', 'materials', 'services', 'activities.lots']);

        return response()->json([
            'success' => true,
            'message' => 'Readiness loaded.',
            'data'    => (new ScheduleReadinessService())->check($schedule),
        ]);
    }

    public function store(Request $request)
    {
        return $this->saveActivity($request, null);
    }

    public function update(Request $request)
    {
        return $this->saveActivity($request, $this->queryId($request));
    }

    public function show(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);
        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->with(['items.material', 'items.service', 'lots', 'workers'])
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);
        // A card on a day still being planned is not there for a worker.
        if (\App\Support\WorkerDays::hiddenForViewer((int) $schedule->id, $activity->targetDate)) {
            return $this->jsonFail('Activity not found.', 404);
        }

        $payload = $activity->toArray();
        $payload['lotIds'] = $activity->lots->pluck('id');
        $payload['workerIds'] = $activity->workers->pluck('id');
        // Resolved public URL alongside the stored path so the sheet can
        // render the existing image immediately without re-deriving.
        $payload['imageUrl'] = $activity->imageUrl();
        $payload['images'] = $activity->imageList();
        $payload['items'] = $this->serializeItems($activity);
        $payload = array_merge($payload, $this->serializeWorkerPay($activity));

        return $this->jsonOk('Activity loaded.', ['data' => \App\Support\MoneyView::hidden() ? \App\Support\MoneyView::blankActivityArray($payload) : $payload]);
    }

    /**
     * What went on this ground before, and how long ago.
     *
     * Standing in front of a task, the question is rarely "what is this" —
     * it is "when did this lot last get a herbicide", because the answer
     * decides whether today's spray is safe, wasted, or the second one in a
     * week. The board holds the answer and made a person scroll for it.
     *
     * Counted per category, per lot, against everything before this task's
     * own date, drafts excluded — a draft has not happened.
     */
    public function advanced(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->with('lots')
            ->first();
        if (! $activity || \App\Support\WorkerDays::hiddenForViewer((int) $schedule->id, $activity->targetDate)) {
            return $this->jsonFail('Activity not found.', 404);
        }

        // The categories a grower actually asks about, in the order they ask.
        //
        // The family is what makes the sheet worth opening. A person filling a
        // tank for a foliar spray wants to know what else has been on those
        // leaves lately — copper burns, a fungicide kills the microbes they
        // paid for. They do not care when the ground last got a granular. So
        // each group says which question it belongs to, and the ones that
        // answer a different question are folded away rather than shown.
        $groups = [
            'herbicide' => ['label' => 'Herbicide', 'types' => ['herbicide'], 'family' => 'weeds'],
            'foliar_spray' => ['label' => 'Foliar spray', 'types' => ['foliar_spray'], 'family' => 'leaf'],
            'pesticide' => ['label' => 'Pesticide / insecticide', 'types' => ['pesticide'], 'family' => 'leaf'],
            'fungicide' => ['label' => 'Fungicide', 'types' => ['fungicide'], 'family' => 'leaf'],
            'copper_fungicide' => ['label' => 'Copper fungicide', 'types' => ['copper_fungicide'], 'family' => 'leaf'],
            'microbial' => ['label' => 'Microbial / bio', 'types' => ['microbial'], 'family' => 'leaf'],
            'fertilizer' => ['label' => 'Granular fertiliser', 'types' => ['fertilizer'], 'family' => 'ground'],
        ];

        // Which questions this task itself raises. A task with no kind on it
        // raises all of them, so nothing gets hidden from someone who never
        // told us what they were doing.
        $mine = $activity->typeSlugs();
        $families = [];
        foreach ($groups as $g) {
            if (array_intersect($g['types'], $mine)) {
                $families[$g['family']] = true;
            }
        }

        $on = $activity->targetDate ? $activity->targetDate->copy()->startOfDay() : now()->startOfDay();
        $lotIds = $activity->lots->pluck('id')->all();

        // Everything on this schedule that happened before this task, on the
        // lots this task covers (or anywhere, when it covers none).
        $earlier = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('isDraft', 0)
            ->where('id', '!=', $activity->id)
            ->whereDate('targetDate', '<=', $on->toDateString())
            ->with('lots')
            ->orderByDesc('targetDate')
            ->get()
            ->pipe(fn ($c) => \App\Support\WorkerDays::keepForViewer($c, (int) $schedule->id, 'targetDate'))
            ->filter(function ($a) use ($lotIds, $activity, $on) {
                if ($a->targetDate && $a->targetDate->isSameDay($on) && $a->id > $activity->id) {
                    return false;   // same day, entered after: not "before"
                }
                if (! $lotIds) {
                    return true;
                }
                $its = $a->lots->pluck('id')->all();

                return ! $its || array_intersect($its, $lotIds);
            });

        $rows = [];
        foreach ($groups as $key => $g) {
            $hit = $earlier->first(fn ($a) => (bool) array_intersect($a->typeSlugs(), $g['types']));
            $rows[] = [
                'key' => $key,
                'label' => $g['label'],
                'title' => $hit?->activityTitle,
                'date' => $hit?->targetDate?->toDateString(),
                'when' => $hit?->targetDate?->format('M j, Y'),
                // Days between that one and this one. 0 means the same day,
                // which is worth seeing rather than rounding away.
                'daysBefore' => $hit && $hit->targetDate
                    ? (int) $hit->targetDate->copy()->startOfDay()->diffInDays($on)
                    : null,
                'lots' => $hit ? $hit->lots->pluck('lotName')->all() : [],
                // This very kind of task — the row they opened the sheet for.
                'own' => (bool) array_intersect($g['types'], $mine),
                // Same question, so worth reading beside it.
                'related' => $families ? isset($families[$g['family']]) : true,
            ];
        }

        // Own kind first, then the rest of its family, then everything else —
        // and within each of those, a real answer before "never".
        usort($rows, function ($a, $b) {
            $rank = fn ($r) => $r['own'] ? 0 : ($r['related'] ? 1 : 2);
            return [$rank($a), $a['daysBefore'] === null, $a['daysBefore'] ?? 0]
                <=> [$rank($b), $b['daysBefore'] === null, $b['daysBefore'] ?? 0];
        });

        return $this->jsonOk('Advanced info.', [
            'data' => [
                'activity' => [
                    'id' => $activity->id,
                    'title' => $activity->activityTitle,
                    'date' => $activity->targetDate?->format('M j, Y'),
                    'types' => $activity->typeLabels(),
                ],
                'lots' => $activity->lots->pluck('lotName')->all(),
                'rows' => $rows,
                // False when the task carries no kind: then nothing is folded
                // away, and the sheet should not offer to unfold it.
                'narrowed' => (bool) $families,
            ],
        ]);
    }

    public function destroy(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        if ($schedule->isLocked()) {
            return $this->jsonFail('This season is closed and locked. Reopen it in the Hub to make changes.', 423);
        }
        $id = $this->queryId($request);
        $activity = AsScheduleActivity::active()->where('croppingScheduleId', $schedule->id)->where('id', $id)->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);

        // Soft-delete is reversible, so we keep the image file on disk
        // even after deletion — restoration brings it back wired up.
        $activity->update(['deleteStatus' => 0]);
        /* The shed follows the delete. What a done activity took off the
         * shelf goes back on it (the owner's report, 2026-09-15: deleting
         * an activity left its use in the book), and what it declared
         * bought leaves with it -- stock it said it bought is stock nobody
         * bought once the activity is gone. Outside the delete itself on
         * purpose: a failed stock write must not undo a delete. */
        $returned = 0;
        $dropped = false;
        try {
            $stock = app(\App\Services\InventoryService::class);
            $returned = $stock->unspendForActivity($activity->id);
            $dropped = $stock->dropActivityPurchases($activity->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Inventory did not follow a delete', [
                'activity' => $activity->id, 'error' => $e->getMessage(),
            ]);
        }
        $this->broadcastBoard($schedule, 'deleted', ['id' => $activity->id], $activity->versionId);
        return $this->jsonOk($returned > 0 ? 'Activity deleted. What it used is back in the inventory.' : 'Activity deleted.', ['stockMoved' => $returned > 0 || $dropped]);
    }

    /**
     * Toggle the per-activity isHidden flag. Hidden activities stay on
     * the timeline (dimmed, with a "Hidden" tag) but are filtered out of
     * the worker presentation, card viewer, and export schedule.
     */
    public function toggleHidden(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);
        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);

        $next = !((bool) $activity->isHidden);
        $activity->update(['isHidden' => $next]);
        $this->broadcastBoard($schedule, 'toggle-hidden', ['id' => $activity->id, 'isHidden' => $next], $activity->versionId);

        return $this->jsonOk($next ? 'Activity hidden from presentations.' : 'Activity restored to presentations.', [
            'data' => [
                'id'       => $activity->id,
                'isHidden' => $next,
            ],
        ]);
    }

    /**
     * The star somebody put on this line, and its colour.
     *
     * A marker, not a meaning. The board already has priority, status, type
     * and tags, and every one of them argues with the reader about what it
     * stands for. This one does not: eight colours and off, and what any of
     * them means is between the person who set it and whoever they told.
     *
     * The colour arrives from the client rather than being cycled here, so
     * two people tapping the same star at the same moment end up agreeing on
     * a colour instead of racing each other round the ring.
     */
    public function setMarker(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = (int) $request->input('id');
        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (! $activity) return $this->jsonFail('Activity not found.', 404);

        $color = (int) $request->input('markerColor', 0);
        if ($color < 0 || $color > 8) {
            return $this->jsonFail('That is not one of the marker colours.', 422);
        }

        $activity->update(['markerColor' => $color]);
        $this->broadcastBoard($schedule, 'marker', ['id' => $activity->id, 'markerColor' => $color], $activity->versionId);

        return $this->jsonOk($color === 0 ? 'Marker cleared.' : 'Marker set.', [
            'data' => ['id' => $activity->id, 'markerColor' => $color],
        ]);
    }

    /**
     * Toggle the per-activity isDone flag. Done activities lock on the
     * timeline: no dragging, no full edit — only appended notes.
     */
    public function toggleDone(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);
        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);

        // ?to= makes the toggle a SET, which is what an offline replay
        // needs: replaying a pure toggle twice would invert somebody
        // else's intervening change, while a set is last-write-wins.
        $next = $request->filled('to')
            ? $request->boolean('to')
            : !((bool) $activity->isDone);
        $activity->update(['isDone' => $next]);

        /* WHAT IT USED COMES OFF THE SHELF.
         *
         * Only the lines that point at something in the inventory — a line
         * that is just a note to yourself moves nothing. Done spends it,
         * unticking gives it back, and both are safe to repeat: the spend is
         * refused if this activity already has moves against it, and the
         * give-back has nothing to find the second time.
         *
         * Against the ACTIVITY's date rather than today, because that is the
         * day it was used on, and the log is a diary.
         *
         * Deliberately not inside a transaction with the flag above. If the
         * stock write fails the tick still stands — a farmer who marked work
         * done should not be told it did not happen because a number could
         * not be written, and the module is where a wrong count is fixed. */
        $moved = 0;
        try {
            if ($next) {
                $moved = $this->stockFor($activity, $schedule->id);
            } else {
                $moved = app(\App\Services\InventoryService::class)->unspendForActivity($activity->id);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Inventory did not follow a done toggle', [
                'activity' => $activity->id, 'error' => $e->getMessage(),
            ]);
        }

        $this->broadcastBoard($schedule, 'toggle-done', ['id' => $activity->id, 'isDone' => $next], $activity->versionId);

        $said = $next ? 'Marked as done. The activity is now locked.' : 'Reopened for editing.';
        if ($moved > 0) {
            $said .= $next
                ? ' ' . $moved . ' ' . \Illuminate\Support\Str::plural('item', $moved) . ' taken off the inventory.'
                : ' ' . $moved . ' ' . \Illuminate\Support\Str::plural('item', $moved) . ' put back on the inventory.';
        }

        return $this->jsonOk($said, [
            'data' => [
                'id'     => $activity->id,
                'isDone' => $next,
                'stockMoved' => $moved,
            ],
        ]);
    }

    /**
     * Spend this activity's inventory lines.
     *
     * Read off the item rows rather than from the request, because the tick
     * carries no payload and the rows are the record of what the activity
     * says it uses. Keyed to the activity, never to the item row's id: every
     * save of an activity soft-deletes its item rows and creates fresh ones,
     * so a ledger keyed to a row would be orphaned by the next edit.
     */
    private function stockFor(AsScheduleActivity $activity, int $scheduleId): int
    {
        $lines = \App\Models\AsScheduleActivityItem::where('activityId', $activity->id)
            ->where('deleteStatus', 1)
            ->whereNotNull('inventoryItemId')
            ->get()
            ->map(fn ($r) => ['itemId' => (int) $r->inventoryItemId, 'qty' => (float) $r->quantity, 'unit' => $r->unitOfMeasure])
            ->filter(fn ($l) => $l['itemId'] > 0 && $l['qty'] > 0)
            ->values()->all();

        if ($lines === []) {
            return 0;
        }

        return app(\App\Services\InventoryService::class)->spendForActivity(
            $scheduleId,
            $activity->id,
            $lines,
            $activity->targetDate?->format('Y-m-d'),
        );
    }

    /**
     * Append a timestamped note paragraph to a (locked) activity's
     * description without touching anything else on it.
     */
    public function appendNote(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);
        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);

        $note = trim((string) $request->input('note', ''));
        // Photos attached to the note: paths from prior image-upload calls,
        // constrained to this schedule's own upload directory.
        $images = collect((array) $request->input('images', []))
            ->filter(fn ($p) => is_string($p) && str_starts_with($p, 'schedule-activities/' . $schedule->id . '/'))
            ->take(8)
            ->values();
        if ($note === '' && $images->isEmpty()) {
            return $this->jsonFail('Write the note first.', 422);
        }

        $stamp = now()->format('M j, Y g:i A');
        $paragraph = '<p><em>Note (' . e($stamp) . '):</em>' . ($note !== '' ? ' ' . e($note) : '') . '</p>';
        foreach ($images as $p) {
            $paragraph .= '<img src="' . e(\App\Support\MediaStore::url($p)) . '" alt="Note photo">';
        }
        $activity->update(['description' => trim(($activity->description ?? '') . $paragraph)]);
        $this->broadcastBoard($schedule, 'reload', ['id' => $activity->id], $activity->versionId);

        return $this->jsonOk('Note added.', [
            'data' => [
                'id'          => $activity->id,
                'description' => $activity->description,
            ],
        ]);
    }

    /**
     * Upload a reference image for an activity. Written to the public disk
     * under schedule-activities/{scheduleId}/{uuid}.{ext}; the relative
     * path is returned so the client stashes it in a hidden input and the
     * next activity save persists it. Orphans (upload without save) are
     * tolerated.
     */
    /**
     * A reference file for an activity — a photo, or a clip.
     *
     * Two things changed here and both were the same complaint. A file
     * attached to an activity used to go into storage and NOWHERE else, so
     * the Gallery — the one place the app promises everything a season keeps
     * can be found — had never heard of it. And only stills were allowed,
     * which meant "here is what the blight looks like" could be a photograph
     * and never a ten-second walk down the row.
     *
     * So: clips are accepted, every upload files itself in the Gallery with
     * the title and description the uploader was asked for, and the caller
     * gets back the same shape it always did plus the gallery row's id.
     */
    public function uploadImage(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        // 'image' is the field name every existing caller sends; a clip comes
        // under 'video'. Whichever arrived decides the rules.
        $isClip = $request->hasFile('video');
        $field = $isClip ? 'video' : 'image';

        $validator = Validator::make($request->all(), $isClip ? [
            'video' => 'required|file|mimetypes:video/mp4,video/quicktime,video/webm,video/x-m4v|max:102400',
            'title' => 'nullable|string|max:180',
            'description' => 'nullable|string|max:2000',
        ] : [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'title' => 'nullable|string|max:180',
            'description' => 'nullable|string|max:2000',
        ], [
            'image.required' => 'Pick an image to upload.',
            'image.image'    => 'The file must be a picture.',
            'image.mimes'    => 'Allowed types: JPG, PNG, WebP, GIF.',
            'image.max'      => 'The picture is too large. The limit is 8 MB.',
            'video.required' => 'Pick a clip to upload.',
            'video.mimetypes' => 'Allowed types: MP4, MOV, WebM.',
            'video.max'      => 'The clip is too large. The limit is 100 MB.',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $file = $request->file($field);
        $relativePath = null;

        try {
            $stored = \App\Support\MediaStore::putFile($file, 'schedule-activities', $schedule->id);
            if ($stored === null) {
                return $this->jsonFail('Upload failed.', 500);
            }
            $relativePath = $stored;
        } catch (\Throwable $e) {
            return $this->jsonFail('Upload failed: ' . $e->getMessage(), 500);
        }

        /* Into the Gallery as well as onto the activity.
         *
         * The row is a reference to the same stored file, not a copy — the
         * picture on the activity and the picture in the Gallery are one
         * file, so deleting the activity does not take the Gallery's copy and
         * vice versa. A failure here must not lose somebody's upload: the
         * file is already safe, so the shelving is attempted and forgiven. */
        $galleryId = null;
        try {
            // Every gallery picture lives in an album, so anything filed from
            // here goes to one of its own — made once, reused after that,
            // exactly as the Collab Room does with its team photos.
            $album = \App\Models\AsGalleryAlbum::firstOrCreate(
                ['croppingScheduleId' => $schedule->id, 'title' => 'From activities', 'deleteStatus' => 1],
                ['userId' => \Illuminate\Support\Facades\Auth::id(),
                 'description' => 'Photos and clips attached to activities on this season.']
            );
            $order = (int) \App\Models\AsGalleryImage::where('albumId', $album->id)
                ->where('deleteStatus', 1)->max('sortOrder');

            $row = \App\Models\AsGalleryImage::create([
                'albumId' => $album->id,
                'croppingScheduleId' => $schedule->id,
                'userId' => \Illuminate\Support\Facades\Auth::id(),
                'path' => $relativePath,
                'caption' => trim((string) $request->input('title')) ?: null,
                'description' => trim((string) $request->input('description')) ?: null,
                'isTeam' => 0,
                'sortOrder' => $order + 1,
                'deleteStatus' => 1,
            ]);
            $galleryId = $row->id;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Activity upload could not be shelved in the Gallery: ' . $e->getMessage());
        }

        return $this->jsonOk($isClip ? 'Clip uploaded.' : 'Image uploaded.', [
            'data' => [
                // The names the existing callers read, unchanged.
                'imagePath' => $relativePath,
                'imageUrl'  => \App\Support\MediaStore::url($relativePath),
                'kind'      => $isClip ? 'video' : 'image',
                'galleryId' => $galleryId,
                'title'     => trim((string) $request->input('title')) ?: null,
            ],
        ]);
    }

    /**
     * Aggregate the labor cost for every non-draft activity on the schedule.
     *
     * Cost rule per (activity, worker, day):
     *   - timeRequired = 'n/a'   → ₱0
     *   - timeRequired = 'half'  → 1× worker.costPerHalfDay per day in range
     *   - timeRequired = 'whole' → 2× worker.costPerHalfDay per day in range
     *
     * Optional query filters: groupIds[] (resolved to lotIds), lotIds[],
     * workerIds[], dasMin/dasMax, startDate/endDate (pro-rated window).
     */
    /** The Labor Report page — charts + breakdown; data comes from laborSummary. */
    public function laborReportPage(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request, 'id');
        $schedule->load(['workers', 'lots', 'activities.lots']);

        // The lot's transplant as the Expenses report resolves it (its
        // column OR a ticked transplant activity), so the two reports say
        // the same DAS/DAT for a lot and the same window covers the same days.
        [, $transplant] = \App\Support\LotCalendar::effectiveAnchors($schedule);

        return view('sm.labor-report', ['schedule' => $schedule, 'lotTransplanted' => array_fill_keys(array_keys($transplant), true)]);
    }

    public function laborSummary(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $activities = $schedule->activities()
            ->with(['workers' => fn ($q) => $q->orderBy('priority', 'asc'), 'lots'])
            ->get();

        // --- Parse filters ---
        $groupIdsFilter  = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('groupIds', [])))));
        $lotIdsRaw       = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('lotIds', [])))));
        $workerIdsFilter = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('workerIds', [])))));

        // Resolve groups → lots and merge with any explicit lotIds filter.
        $lotIdsFromGroups = [];
        if (!empty($groupIdsFilter)) {
            $lotIdsFromGroups = AsScheduleDefaultGroupingLot::whereIn('defaultGroupingId', $groupIdsFilter)
                ->pluck('lotId')->map(fn ($id) => (int) $id)->all();
        }
        $lotIdsFilter = array_values(array_unique(array_merge($lotIdsRaw, $lotIdsFromGroups)));

        $hasLotFilter    = !empty($lotIdsFilter);
        $hasWorkerFilter = !empty($workerIdsFilter);
        $hasDasMin = $request->filled('dasMin') && is_numeric($request->dasMin);
        $hasDasMax = $request->filled('dasMax') && is_numeric($request->dasMax);
        $hasDasFilter = $hasDasMin || $hasDasMax;
        $dasMin = $hasDasMin ? (int) $request->dasMin : PHP_INT_MIN;
        $dasMax = $hasDasMax ? (int) $request->dasMax : PHP_INT_MAX;

        // Calendar date range filter — multi-day activities pro-rated to the
        // days inside the window; non-overlapping activities dropped.
        $hasStartDate = $request->filled('startDate');
        $hasEndDate   = $request->filled('endDate');
        $hasDateFilter = $hasStartDate || $hasEndDate;
        try {
            $dateMin = $hasStartDate ? Carbon::parse($request->input('startDate'))->startOfDay() : null;
            $dateMax = $hasEndDate   ? Carbon::parse($request->input('endDate'))->endOfDay()   : null;
        } catch (\Throwable $e) {
            $dateMin = $dateMax = null;
            $hasDateFilter = false;
        }

        // --- Effective Day 0 anchor per lot (matches the JS recompute logic). ---
        // dayAnchor=transplant: the window is counted in DAT, so a lot that
        // was transplanted counts from that day; a direct-seeded lot keeps
        // its day zero either way (its DAT is its DAS).
        // Both anchors resolve the way LotCalendar::effectiveAnchors does
        // (the lot's column, or the earliest ticked activity), so a lot whose
        // transplant is only ticked on an activity still counts in DAT.
        $fromTransplant = $request->input('dayAnchor') === 'transplant';
        $dz = [];
        $tp = [];
        foreach ($schedule->lots as $lot) {
            if ($lot->dayZeroDate) $dz[$lot->id] = Carbon::parse($lot->dayZeroDate);
            if ($lot->transplantDate) $tp[$lot->id] = Carbon::parse($lot->transplantDate);
        }
        foreach ($activities as $a) {
            if (!$a->targetDate || (!$a->isDayZero && !$a->isTransplant)) continue;
            $aDate = Carbon::parse($a->targetDate);
            foreach ($a->lots as $lot) {
                if ($a->isDayZero && (!isset($dz[$lot->id]) || $aDate->lt($dz[$lot->id]))) $dz[$lot->id] = $aDate->copy();
                if ($a->isTransplant && (!isset($tp[$lot->id]) || $aDate->lt($tp[$lot->id]))) $tp[$lot->id] = $aDate->copy();
            }
        }
        $lotDayZero = [];
        foreach ($schedule->lots as $lot) {
            // Only a sown-then-transplanted lot flips; DAS and DAP count straight from the field day (LotCalendar::ageOf).
            if ($fromTransplant && isset($tp[$lot->id]) && ! in_array(strtoupper((string) $lot->dayType), ['DAP', 'DAS'], true)) {
                $lotDayZero[$lot->id] = $tp[$lot->id];
            } elseif (isset($dz[$lot->id])) {
                $lotDayZero[$lot->id] = $dz[$lot->id];
            }
        }

        $perWorker = [];
        $perActivity = [];
        $grandTotal = 0.0;
        $totals = ['halfDays' => 0, 'wholeDays' => 0, 'naCount' => 0, 'totalAssignments' => 0];

        $phaseTemplate = ['count' => 0, 'cost' => 0.0, 'assignments' => 0, 'halfDays' => 0, 'wholeDays' => 0, 'naCount' => 0];
        $phases = [
            'preDayZero' => $phaseTemplate,
            'cropping'   => $phaseTemplate,
            'unanchored' => $phaseTemplate,
        ];

        $unitsFor = function ($timeRequired) {
            return match ($timeRequired) {
                'whole' => 2,
                'half'  => 1,
                default => 0,
            };
        };

        foreach ($activities as $activity) {
            $activityLotIds = $activity->lots->pluck('id')->all();

            // --- Lot filter: activity must cover at least one selected lot ---
            if ($hasLotFilter && empty(array_intersect($activityLotIds, $lotIdsFilter))) {
                continue;
            }

            // --- DAS: at least one considered lot must yield a DAS in range ---
            $activityDas = null;
            $candidateDeltas = [];
            if ($activity->targetDate) {
                $aDate = Carbon::parse($activity->targetDate);
                $consideredLotIds = $hasLotFilter
                    ? array_values(array_intersect($activityLotIds, $lotIdsFilter))
                    : $activityLotIds;
                foreach ($consideredLotIds as $lotId) {
                    if (!isset($lotDayZero[$lotId])) continue;
                    $delta = (int) $lotDayZero[$lotId]->diffInDays($aDate, false);
                    $candidateDeltas[] = $delta;
                }
                if (!empty($candidateDeltas)) {
                    $activityDas = min($candidateDeltas);
                }
            }
            if ($hasDasFilter) {
                if ($activityDas === null) continue;
                $inRange = false;
                foreach ($candidateDeltas as $delta) {
                    if ($delta >= $dasMin && $delta <= $dasMax) { $inRange = true; break; }
                }
                if (!$inRange) continue;
            }

            // --- Worker filter ---
            $effectiveWorkers = $hasWorkerFilter
                ? $activity->workers->whereIn('id', $workerIdsFilter)
                : $activity->workers;
            if ($hasWorkerFilter && $effectiveWorkers->count() === 0) {
                continue;
            }

            $units = $unitsFor($activity->timeRequired);

            $actStart = $activity->targetDate;
            $actEnd   = $activity->targetEndDate ?: $activity->targetDate;
            $rangeDays = 1;
            if ($actStart && $actEnd) {
                $rangeDays = (int) $actStart->diffInDays($actEnd) + 1;
                if ($rangeDays < 1) $rangeDays = 1;
            }

            // Calendar-date filter: clip [start, end] to [dateMin, dateMax].
            if ($hasDateFilter) {
                if (!$actStart || !$actEnd) continue; // can't compare without dates
                $clipStart = $dateMin && $actStart->lt($dateMin) ? $dateMin->copy() : $actStart->copy();
                $clipEnd   = $dateMax && $actEnd->gt($dateMax)   ? $dateMax->copy() : $actEnd->copy();
                if ($clipStart->gt($clipEnd)) continue; // no overlap
                $rangeDays = (int) $clipStart->copy()->startOfDay()->diffInDays($clipEnd->copy()->startOfDay()) + 1;
                if ($rangeDays < 1) continue;
            }

            $phaseKey = 'unanchored';
            if ($activityDas !== null) {
                $phaseKey = $activityDas < 0 ? 'preDayZero' : 'cropping';
            }

            $activityCost = 0.0;
            $workerRateSum = 0.0;
            $workerRows = [];

            foreach ($effectiveWorkers as $worker) {
                $rate = (float) $worker->costPerHalfDay;
                $workerRateSum += $rate;
                $costPerWorkerPerDay = $rate * $units;
                $cost = $costPerWorkerPerDay * $rangeDays;
                $activityCost += $cost;
                $workerRows[] = ['id' => $worker->id, 'name' => $worker->workerName, 'rate' => $rate, 'pay' => round($cost, 2)];
                $totals['totalAssignments']++;
                $phases[$phaseKey]['assignments']++;

                if (!isset($perWorker[$worker->id])) {
                    $perWorker[$worker->id] = [
                        'id'              => $worker->id,
                        'name'            => $worker->workerName,
                        'priority'        => (int) $worker->priority,
                        'costPerHalfDay'  => $rate,
                        'halfDays'        => 0,
                        'wholeDays'       => 0,
                        'naCount'         => 0,
                        'assignmentCount' => 0,
                        'total'           => 0.0,
                        'preDayZeroTotal' => 0.0,
                        'croppingTotal'   => 0.0,
                        'unanchoredTotal' => 0.0,
                    ];
                }
                $perWorker[$worker->id]['assignmentCount']++;
                $perWorker[$worker->id]['total'] += $cost;
                if ($phaseKey === 'preDayZero')   $perWorker[$worker->id]['preDayZeroTotal'] += $cost;
                elseif ($phaseKey === 'cropping') $perWorker[$worker->id]['croppingTotal']   += $cost;
                else                              $perWorker[$worker->id]['unanchoredTotal'] += $cost;

                if ($activity->timeRequired === 'half') {
                    $perWorker[$worker->id]['halfDays'] += $rangeDays;
                    $totals['halfDays']                 += $rangeDays;
                    $phases[$phaseKey]['halfDays']      += $rangeDays;
                } elseif ($activity->timeRequired === 'whole') {
                    $perWorker[$worker->id]['wholeDays'] += $rangeDays;
                    $totals['wholeDays']                 += $rangeDays;
                    $phases[$phaseKey]['wholeDays']      += $rangeDays;
                } else {
                    $perWorker[$worker->id]['naCount'] += $rangeDays;
                    $totals['naCount']                 += $rangeDays;
                    $phases[$phaseKey]['naCount']      += $rangeDays;
                }
            }

            $grandTotal += $activityCost;
            $phases[$phaseKey]['count']++;
            $phases[$phaseKey]['cost'] += $activityCost;

            $perActivity[] = [
                'id'            => $activity->id,
                'activityTitle' => $activity->activityTitle,
                'targetDate'    => $activity->targetDate ? $activity->targetDate->format('Y-m-d') : null,
                'targetEndDate' => $activity->targetEndDate ? $activity->targetEndDate->format('Y-m-d') : null,
                'rangeDays'     => $rangeDays,
                'timeRequired'  => $activity->timeRequired,
                'unitsPerDay'   => $units,
                'workerCount'   => $effectiveWorkers->count(),
                'workerRateSum' => round($workerRateSum, 2),
                'das'           => $activityDas,
                'phase'         => $phaseKey,
                'cost'          => round($activityCost, 2),
                'activityType'  => $activity->activityType ?: null,
                'typeLabel'     => $activity->activityType ? (\App\Models\AsScheduleActivity::ACTIVITY_TYPES[$activity->activityType] ?? null) : null,
                'lots'          => $activity->lots->pluck('lotName')->values()->all(),
                'workers'       => $workerRows,
            ];
        }

        foreach ($phases as &$p) { $p['cost'] = round($p['cost'], 2); } unset($p);

        foreach ($perWorker as &$w) {
            $w['total']           = round($w['total'], 2);
            $w['preDayZeroTotal'] = round($w['preDayZeroTotal'], 2);
            $w['croppingTotal']   = round($w['croppingTotal'], 2);
            $w['unanchoredTotal'] = round($w['unanchoredTotal'], 2);
        }
        unset($w);

        usort($perWorker, function ($a, $b) {
            if ($a['priority'] !== $b['priority']) return $a['priority'] <=> $b['priority'];
            return strcmp($a['name'], $b['name']);
        });

        $filtersEcho = [
            'groupIds'  => $groupIdsFilter,
            'lotIds'    => $lotIdsFilter,
            'workerIds' => $workerIdsFilter,
            'dasMin'    => $hasDasMin ? $dasMin : null,
            'dasMax'    => $hasDasMax ? $dasMax : null,
            'startDate' => $dateMin ? $dateMin->format('Y-m-d') : null,
            'endDate'   => $dateMax ? $dateMax->format('Y-m-d') : null,
        ];

        return $this->jsonOk('Labor summary computed.', [
            'data' => [
                'grandTotal'      => round($grandTotal, 2),
                'totalActivities' => count($perActivity),
                'totals'          => $totals,
                'phases'          => $phases,
                'perWorker'       => array_values($perWorker),
                'perActivity'     => $perActivity,
                'filters'         => $filtersEcho,
                'dayType'         => $schedule->dayType,
                'scheduleTitle'   => $schedule->title,
            ],
        ]);
    }

    /**
     * Move an active activity into the Drafts bin (isDraft = 1).
     */
    public function toDraft(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);
        if ((int) $activity->isDraft === 1) {
            return $this->jsonFail('Activity is already a draft.', 422);
        }

        $activity->update(['isDraft' => 1]);
        // A draft sits off the timeline, so to every other viewer this is the
        // card leaving the board — the same thing a delete is, and the client
        // already knows how to animate that out.
        $this->broadcastBoard($schedule, 'deleted', ['id' => $activity->id], $activity->versionId);

        return $this->jsonOk('Moved to drafts.');
    }

    /**
     * Pull a draft back onto the timeline (isDraft = 0). Returns the full
     * payload so the caller can render it without a follow-up fetch.
     */
    public function fromDraft(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);
        if ((int) $activity->isDraft !== 1) {
            return $this->jsonFail('Activity is not a draft.', 422);
        }

        $activity->update(['isDraft' => 0]);

        $fresh = $activity->fresh(['items.material', 'items.service', 'lots', 'workers']);
        $data = $fresh->toArray();
        $data['lotIds'] = $fresh->lots->pluck('id');
        $data['workerIds'] = $fresh->workers->pluck('id');
        $data = array_merge($data, $this->serializeWorkerPay($fresh));

        // Coming back off the drafts bin is the card arriving, which is what
        // 'saved' already means to the board.
        $this->broadcastBoard($schedule, 'saved', \App\Support\MoneyView::blankActivityArray($data), $fresh->versionId);

        return $this->jsonOk('Restored from drafts.', ['data' => \App\Support\MoneyView::hidden() ? \App\Support\MoneyView::blankActivityArray($data) : $data]);
    }

    /**
     * List every drafted activity for this schedule (lean payload).
     */
    public function listDrafts(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $drafts = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('isDraft', 1)
            ->with(['lots'])
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(function ($a) {
                return [
                    'id'            => $a->id,
                    'activityTitle' => $a->activityTitle,
                    'targetDate'    => $a->targetDate ? $a->targetDate->format('Y-m-d') : null,
                    'targetEndDate' => $a->targetEndDate ? $a->targetEndDate->format('Y-m-d') : null,
                    'priority'      => $a->priority,
                    'isDayZero'     => (bool) $a->isDayZero,
                    'isTransplant'  => (bool) $a->isTransplant,
                    'updatedAt'     => $a->updated_at ? $a->updated_at->format('Y-m-d H:i') : null,
                    'lots'          => $a->lots->map(fn ($l) => ['id' => $l->id, 'lotName' => $l->lotName])->values(),
                ];
            });

        return $this->jsonOk('Drafts loaded.', ['data' => $drafts, 'count' => $drafts->count()]);
    }

    /**
     * Restore a soft-deleted activity (deleteStatus 0 → 1). Powers the
     * in-page undo stack.
     */
    public function restore(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $activity = AsScheduleActivity::where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);
        if ((int) $activity->deleteStatus === 1) {
            return $this->jsonFail('Activity is not deleted.', 422);
        }

        $activity->update(['deleteStatus' => 1]);

        /* What it declared bought comes back with it. */
        try {
            $rows = AsScheduleActivityItem::where('activityId', $activity->id)
                ->where('deleteStatus', 1)
                ->where('newBuy', 1)
                ->whereNotNull('inventoryItemId')
                ->get()
                ->map(fn ($r) => [
                    'itemId' => (int) $r->inventoryItemId,
                    'qty' => (float) $r->quantity,
                    'unit' => $r->unitOfMeasure,
                    'price' => $r->unitPrice !== null ? (float) $r->unitPrice : null,
                ])
                ->filter(fn ($l) => $l['itemId'] > 0 && $l['qty'] > 0)
                ->values()->all();
            if ($rows !== []) {
                app(\App\Services\InventoryService::class)->syncActivityPurchases(
                    $schedule->id, $activity->id, $rows,
                    $activity->targetDate?->format('Y-m-d'),
                    (string) ($activity->activityTitle ?? ''),
                    revive: true
                );
            }
            /* And a done activity takes its use back off the shelf. */
            if ((int) $activity->isDone === 1) {
                $this->stockFor($activity, $schedule->id);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Inventory did not follow a restore', [
                'activity' => $activity->id, 'error' => $e->getMessage(),
            ]);
        }

        $fresh = $activity->fresh(['items.material', 'items.service', 'lots', 'workers']);
        $data = $fresh->toArray();
        $data['lotIds'] = $fresh->lots->pluck('id');
        $data['workerIds'] = $fresh->workers->pluck('id');
        $data = array_merge($data, $this->serializeWorkerPay($fresh));

        // Undoing a delete puts the card back for everyone, not just for the
        // person who pressed undo.
        $this->broadcastBoard($schedule, 'saved', \App\Support\MoneyView::blankActivityArray($data), $fresh->versionId);

        return $this->jsonOk('Activity restored.', ['data' => \App\Support\MoneyView::hidden() ? \App\Support\MoneyView::blankActivityArray($data) : $data]);
    }

    /**
     * Batch-update target date (+ optional end date) and manual sequence
     * order for many activities at once. Used by drag-and-drop and by the
     * group date-change / group-delete undo flows.
     *
     * Body: items: [{ id, targetDate, targetEndDate|null, sequenceOrder }]
     */
    public function reorder(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'items'                 => 'required|array|min:1',
            'items.*.id'            => 'required|integer',
            'items.*.targetDate'    => 'required|date',
            'items.*.targetEndDate' => 'nullable|date|after_or_equal:items.*.targetDate',
            'items.*.sequenceOrder' => 'required|integer|min:0',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $items = (array) $request->input('items');
        $ids = array_map(fn ($it) => (int) $it['id'], $items);

        // Only allow updates to activities owned by this schedule; done
        // activities are locked in place — only their sequence may change.
        $rows = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->whereIn('id', $ids)
            ->get(['id', 'isDone', 'versionId', 'targetDate', 'isDraft']);
        $validSet = $rows->pluck('id')->flip()->all();
        $doneSet = $rows->where('isDone', true)->pluck('id')->flip()->all();

        // Dragging a card to another day comes through here, so this is where
        // a day gets overfilled. Count what each destination is gaining and
        // refuse the whole move if it would push a day past its ceiling —
        // rejecting before the transaction leaves the board untouched.
        $arrivalsByDate = [];
        foreach ($items as $it) {
            $id = (int) $it['id'];
            $row = $rows->firstWhere('id', $id);
            if (! $row || isset($doneSet[$id]) || $row->isDraft) {
                continue;
            }
            $to = Carbon::parse($it['targetDate'])->format('Y-m-d');
            $from = $row->targetDate ? Carbon::parse($row->targetDate)->format('Y-m-d') : null;
            if ($to === $from) {
                continue;   // reordering within a day changes no day's size
            }
            $arrivalsByDate[$to][] = $id;
        }
        foreach ($arrivalsByDate as $date => $incomingIds) {
            $versionId = $rows->firstWhere('id', $incomingIds[0])->versionId;
            $already = $this->activitiesOnDate($schedule->id, $versionId, $date);
            if ($already + count($incomingIds) > self::MAX_ACTIVITIES_PER_DATE) {
                return $this->jsonFail(
                    'That day would go past ' . self::MAX_ACTIVITIES_PER_DATE
                        . ' activities, the most one day can hold. Move some to another day first.',
                    422
                );
            }
        }

        try {
            DB::transaction(function () use ($items, $validSet, $doneSet) {
                foreach ($items as $it) {
                    $id = (int) $it['id'];
                    if (!isset($validSet[$id])) continue;
                    $update = ['sequenceOrder' => (int) $it['sequenceOrder']];
                    if (!isset($doneSet[$id])) {
                        $update['targetDate'] = $it['targetDate'];
                        if (array_key_exists('targetEndDate', $it)) {
                            $update['targetEndDate'] = !empty($it['targetEndDate']) ? $it['targetEndDate'] : null;
                        }
                    }
                    AsScheduleActivity::where('id', $id)->update($update);
                }
            });
        } catch (\Throwable $e) {
            return $this->jsonFail('Could not save the new order: ' . $e->getMessage(), 500);
        }

        $this->broadcastBoard($schedule, 'reordered', ['items' => $items], $this->activeVersionIdFor($schedule->id));
        return $this->jsonOk('Order saved.', ['count' => count($items)]);
    }

    /**
     * Update only the targetDate of an activity.
     */
    public function setDate(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $validator = Validator::make($request->all(), [
            'targetDate' => 'required|date',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('targetDate'));

        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->first();
        if (!$activity) return $this->jsonFail('Activity not found.', 404);
        if ($activity->isDone) {
            return $this->jsonFail('This activity is marked done and locked in place.', 422);
        }

        // Dropping onto a day that is already full is refused, so the drag
        // springs back instead of quietly building an unusable day.
        $full = $this->dateFullMessage(
            $schedule->id,
            $activity->versionId,
            Carbon::parse($request->targetDate)->format('Y-m-d'),
            (int) $activity->id
        );
        if ($full) {
            return $this->jsonFail($full, 422);
        }

        $activity->update(['targetDate' => $request->targetDate]);
        $this->broadcastBoard($schedule, 'set-date', ['id' => $activity->id, 'targetDate' => $request->targetDate], $activity->versionId);

        return $this->jsonOk('Activity moved.', [
            'data' => ['id' => $activity->id, 'targetDate' => $request->targetDate],
        ]);
    }

    /**
     * Duplicate an activity: copy fields, items, and lot/worker pivots into
     * a new row (title + " (copy)"), landing in the currently-ACTIVE version.
     */
    public function duplicate(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $id = $this->queryId($request);

        $source = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $id)
            ->with(['items', 'lots', 'workers'])
            ->first();
        if (!$source) return $this->jsonFail('Activity not found.', 404);

        $activeVersionId = $this->activeVersionIdFor($schedule->id);

        // The copy lands on the source's day, so that day needs room for it.
        if (! $source->isDraft) {
            $full = $this->dateFullMessage(
                $schedule->id,
                $activeVersionId,
                $source->targetDate ? Carbon::parse($source->targetDate)->format('Y-m-d') : null
            );
            if ($full) {
                return $this->jsonFail($full, 422);
            }
        }

        try {
            $new = DB::transaction(function () use ($source, $activeVersionId) {
                $copy = $source->replicate(['sequenceOrder']);
                $copy->activityTitle = mb_substr($source->activityTitle, 0, 240) . ' (copy)';

                /* A COPY IS WORK STILL TO DO, whatever the original was.
                 *
                 * replicate() carried isDone across, so duplicating a finished
                 * job handed back a job already finished - which is never what
                 * the farmer meant: you copy a done activity precisely because
                 * you want to do it again. It also arrived locked, since a
                 * done activity refuses to be edited, so the editor the copy
                 * opens in turned it straight down.
                 *
                 * The errands on a reminder checklist are ticked the same way
                 * and start fresh for the same reason. */
                $copy->isDone = false;
                if (is_array($source->reminders)) {
                    $copy->reminders = array_map(static function ($row) {
                        if (is_array($row)) { $row['done'] = false; }

                        return $row;
                    }, $source->reminders);
                }
                // Duplicate always lands in the currently-active version.
                if ($activeVersionId) {
                    $copy->versionId = $activeVersionId;
                }
                $copy->sourceActivityId = $source->id;
                $copy->save();

                // Copy active items
                foreach ($source->items as $item) {
                    if ((int) $item->deleteStatus !== 1) continue;
                    $itemCopy = $item->replicate();
                    $itemCopy->activityId = $copy->id;
                    $itemCopy->save();
                }

                // Copy lot + worker pivots
                $copy->lots()->sync($source->lots->pluck('id')->all());
                $copy->workers()->sync($source->workersForCopy());

                return $copy;
            });
        } catch (\Throwable $e) {
            return $this->jsonFail('Could not copy the activity: ' . $e->getMessage(), 500);
        }

        $fresh = $new->fresh(['items.material', 'items.service', 'lots', 'workers']);
        $data = $fresh->toArray();
        $data['lotIds'] = $fresh->lots->pluck('id');
        $data['workerIds'] = $fresh->workers->pluck('id');
        $data = array_merge($data, $this->serializeWorkerPay($fresh));

        $this->broadcastBoard($schedule, 'saved', \App\Support\MoneyView::blankActivityArray($data), $fresh->versionId);
        return $this->jsonOk('Activity copied.', ['data' => \App\Support\MoneyView::hidden() ? \App\Support\MoneyView::blankActivityArray($data) : $data]);
    }

    /**
     * Uniform item shape for the front-end (legacy material/service rows
     * resolve their name/unit via the model helpers).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function serializeItems(AsScheduleActivity $activity)
    {
        return $activity->items->map(fn ($it) => [
            'id' => $it->id,
            'itemName' => $it->displayName(),
            'unitPrice' => $it->unitPrice !== null ? (float) $it->unitPrice : null,
            'quantity' => $it->quantity !== null ? (float) $it->quantity : null,
            'unitOfMeasure' => $it->displayUnit(),
            // So editing an activity keeps the line pointing at the same
            // thing in the shed rather than quietly becoming a plain note.
            'inventoryItemId' => $it->inventoryItemId ? (int) $it->inventoryItemId : null,
            // And a purchase stays a purchase across edits.
            'newBuy' => (int) ($it->newBuy ?? 0) === 1 ? 1 : 0,
        ])->values();
    }

    /**
     * Reusable item catalog for a schedule: every item name that's been used,
     * the distinct prices seen for each, and a suggested unit. Seeded from the
     * legacy materials/services catalogs plus all name-based activity items, so
     * users can re-select names/prices instead of retyping.
     *
     * @return array{names: array<int, string>, prices: array<string, array<int, string>>, units: array<string, string>}
     */
    private function itemCatalog(\App\Models\AsCroppingSchedule $schedule): array
    {
        $names = [];   // name => true
        $prices = [];  // name => [price => true]
        $units = [];   // name => unit

        $add = function ($name, $price, $unit) use (&$names, &$prices, &$units) {
            $name = trim((string) $name);
            if ($name === '') return;
            $names[$name] = true;
            if ($price !== null && $price !== '' && is_numeric($price)) {
                $prices[$name][number_format((float) $price, 2, '.', '')] = true;
            }
            if (filled($unit) && empty($units[$name])) {
                $units[$name] = $unit;
            }
        };

        foreach ($schedule->materials as $m) {
            $add($m->materialName, $m->priceAmount, $m->unitOfMeasure);
        }
        foreach ($schedule->services as $s) {
            $add($s->serviceName, $s->serviceCost, null);
        }
        AsScheduleActivityItem::query()
            ->join('as_schedule_activities', 'as_schedule_activities.id', '=', 'as_schedule_activity_items.activityId')
            ->where('as_schedule_activities.croppingScheduleId', $schedule->id)
            ->where('as_schedule_activities.deleteStatus', 1)
            ->where('as_schedule_activity_items.deleteStatus', 1)
            ->whereNotNull('as_schedule_activity_items.itemName')
            ->get(['as_schedule_activity_items.itemName', 'as_schedule_activity_items.unitPrice', 'as_schedule_activity_items.unitOfMeasure'])
            ->each(fn ($r) => $add($r->itemName, $r->unitPrice, $r->unitOfMeasure));

        ksort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'names' => array_keys($names),
            'prices' => array_map(fn ($m) => array_keys($m), $prices),
            'units' => $units,
        ];
    }

    private function saveActivity(Request $request, $id = null)
    {
        $schedule = $this->scheduleFromRequest($request);
        if ($schedule->isLocked()) {
            return $this->jsonFail('This season is closed and locked. Reopen it in the Hub to make changes.', 423);
        }
        // A worker writes only on days they can see (WorkerDays).
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('targetDate'));

        $validator = Validator::make($request->all(), [
            'activityTitle'   => 'required|string|max:255',
            'targetDate'      => 'required|date',
            'targetEndDate'   => 'nullable|date|after_or_equal:targetDate',
            'priority'        => 'required|in:critical,high,medium,low',
            'activityType'    => ['nullable', 'string', Rule::in(array_keys(AsScheduleActivity::ACTIVITY_TYPES))],
            // The rest of what is in the tank. Same catalogue, and the primary
            // is filtered out of it on the way in so nothing counts twice.
            'extraTypes'      => ['nullable', 'array', 'max:8'],
            'extraTypes.*'    => ['string', Rule::in(array_keys(AsScheduleActivity::ACTIVITY_TYPES))],
            'sprayDirections'   => ['nullable', 'array', 'max:8'],
            'sprayDirections.*' => ['string', Rule::in(array_keys(AsScheduleActivity::SPRAY_DIRECTIONS))],
            'waterTask'       => ['nullable', 'string', Rule::in(array_keys(AsScheduleActivity::WATER_TASKS))],
            'servicePrice'    => 'nullable|numeric|min:0|max:99999999',
            'isDayZero'       => 'nullable|boolean',
            'isTransplant'    => 'nullable|boolean',
            'isDraft'         => 'nullable|boolean',
            'description'     => 'nullable|string|max:20000',
            // imagePath(s) are relative paths under the `public` disk, set by
            // prior image-upload calls. Empty = no image.
            'imagePath'       => 'nullable|string|max:500',
            'imagePaths'      => 'nullable|array|max:12',
            'imagePaths.*'    => 'string|max:500',
            'timeRequired'    => 'required|in:half,whole,n/a',
            'workerChecklist' => 'nullable|boolean',
            'workerSelfCheck' => 'nullable|boolean',
            // Empty lotIds = "N/A — not lot-specific".
            'lotIds'          => 'nullable|array',
            'lotIds.*'        => 'integer',
            'workerIds'       => 'nullable|array',
            // Per-worker: a whole day or a half, and an agreed amount when it
            // is not the worker's usual rate.
            'workerPay'          => 'nullable|array',
            'workerPay.*.dayPart' => 'nullable|in:whole,half',
            'workerPay.*.amount'  => 'nullable|numeric|min:0|max:9999999',
            'workerIds.*'     => 'integer',
            'items'                 => 'nullable|array',
            'items.*.itemName'      => 'required_with:items|string|max:255',
            'items.*.unitPrice'     => 'nullable|numeric|min:0|max:99999999',
            'items.*.quantity'      => 'nullable|numeric|min:0',
            'items.*.unitOfMeasure' => 'nullable|string|max:30',
            'items.*.inventoryItemId' => 'nullable|integer',
            // "Also put this on the shed": a line naming something the farm
            // keeps but the inventory has never heard of.
            'items.*.toShed' => 'nullable|boolean',
            'items.*.newBuy' => 'nullable|boolean',
            'items.*.notes'         => 'nullable|string|max:500',
            // A reminder checklist: the day's errands, each optionally
            // carrying money that only counts once the line is ticked.
            'reminders'             => 'nullable|array|max:60',
            'reminders.*.text'      => 'required_with:reminders|string|max:255',
            'reminders.*.kind'      => 'nullable|in:none,expense,income',
            'reminders.*.amount'    => 'nullable|numeric|min:0|max:99999999',
            'reminders.*.done'      => 'nullable|boolean',
        ], [
            'lotIds.required' => 'Pick at least one lot for this activity.',
            'lotIds.min'      => 'Pick at least one lot for this activity.',
        ]);

        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        // A done activity is locked — only notes (appendNote) or unchecking
        // (toggleDone) may touch it.
        if ($id !== null) {
            $locked = AsScheduleActivity::active()
                ->where('croppingScheduleId', $schedule->id)
                ->where('id', $id)
                ->value('isDone');
            if ($locked) {
                return $this->jsonFail('This activity is marked done and locked. Untick it to edit.', 422);
            }
        }

        // Lots must belong to this schedule. Empty array is allowed (N/A).
        $validLotIds = AsScheduleLot::active()
            ->where('croppingScheduleId', $schedule->id)
            ->pluck('id')->all();
        $rawLotIds = collect($request->input('lotIds', []))
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0); // strip 0/negative
        $submittedLotIds = $rawLotIds
            ->filter(fn ($v) => in_array($v, $validLotIds, true))
            ->unique()->values()->all();
        // Lot ids submitted but NONE valid → tampered payload.
        if ($rawLotIds->isNotEmpty() && empty($submittedLotIds)) {
            return $this->jsonFail('Those lots are not in this season.', 422);
        }

        // Workers must belong to this schedule (zero allowed).
        $validWorkerIds = AsScheduleWorker::active()
            ->where('croppingScheduleId', $schedule->id)
            ->pluck('id')->all();
        $submittedWorkerIds = collect($request->input('workerIds', []))
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => in_array($v, $validWorkerIds, true))
            ->unique()->values()->all();

        // Items are free-form now (name + price + qty + unit), so there's no
        // catalog id to cross-check — just the field validation above.

        /* Normalize incoming reference file path(s) + path-traversal guard.
         *
         * Accept the multi-file `imagePaths` list, falling back to the legacy
         * single `imagePath`. The rule used to be "under schedule-activities/"
         * and that was too tight twice over: a file kept on the mother app
         * comes back wearing an mm: prefix, and a picture chosen out of the
         * season's gallery lives in whichever folder first put it there. Both
         * were being refused as invalid paths.
         *
         * So the check is now on the shape of the path rather than on which
         * folder it names — see ATTACHABLE_PATH. */
        $rawPaths = $request->filled('imagePaths')
            ? (array) $request->input('imagePaths', [])
            : [(string) $request->input('imagePath', '')];
        $submittedImagePaths = [];
        foreach ($rawPaths as $p) {
            $p = trim((string) $p);
            if ($p === '') continue;
            $bare = \App\Support\MediaStore::strip($p);
            if (str_contains($bare, '..') || ! preg_match(self::ATTACHABLE_PATH, $bare)) {
                return $this->jsonFail('That picture could not be found.', 422);
            }
            $submittedImagePaths[] = $p;
        }
        $submittedImagePaths = array_values(array_unique($submittedImagePaths));
        $submittedImagePath = $submittedImagePaths[0] ?? null;

        $activityType = $request->filled('activityType') ? $request->activityType : null;
        // Everything else in the same tank, minus the primary and the kinds
        // that are a mode of their own rather than a chemical.
        $extraTypes = collect((array) $request->input('extraTypes', []))
            ->filter(fn ($t) => is_string($t) && $t !== '' && $t !== $activityType)
            ->reject(fn ($t) => in_array($t, ['irrigation', 'service', 'worker_payroll', 'reminder_checklist'], true))
            ->unique()->values()->all();

        /* A WORKER WHO CANNOT WRITE MONEY NEVER TOUCHES IT (2026-10-22). Their form came blank of prices,
         * pay and errand amounts (MoneyView), so whatever it sends for them is set aside: the service price,
         * each line's price, each worker's agreed pay and each errand's money stay as the task had them. */
        $keepMoney = ! \App\Support\MoneyView::writable();
        $before = ($keepMoney && $id !== null)
            ? AsScheduleActivity::active()->where('croppingScheduleId', $schedule->id)->where('id', $id)->with(['items', 'workers'])->first()
            : null;
        $priceOf = [];
        foreach ($before?->items ?? [] as $it) {
            $priceOf[mb_strtolower(trim((string) $it->itemName))] ??= $it->unitPrice;
        }
        $remMoney = [];
        foreach ((array) ($before?->reminders ?? []) as $r) {
            if (is_array($r) && isset($r['text'])) {
                $remMoney[mb_strtolower(trim((string) $r['text']))] ??= ['kind' => $r['kind'] ?? 'none', 'amount' => $r['amount'] ?? 0];
            }
        }
        if ($keepMoney) {
            $request->merge([
                'servicePrice' => $before?->servicePrice,
                'items' => array_map(function ($item) use ($priceOf) {
                    if (is_array($item)) {
                        $item['unitPrice'] = $priceOf[mb_strtolower(trim((string) ($item['itemName'] ?? '')))] ?? null;
                    }

                    return $item;
                }, (array) $request->input('items', [])),
                // Every worker on the task keeps the pay agreed for them; how much of the day they work is still theirs to say.
                'workerPay' => collect((array) $request->input('workerIds', []))->mapWithKeys(function ($wid) use ($request, $before) {
                    $one = (array) ($request->input('workerPay.' . (int) $wid) ?? []);
                    $one['amount'] = $before?->workers->firstWhere('id', (int) $wid)?->pivot?->salaryAmount;

                    return [(string) (int) $wid => $one];
                })->all(),
                'reminders' => array_map(function ($r) use ($remMoney) {
                    if (is_array($r)) {
                        $was = $remMoney[mb_strtolower(trim((string) ($r['text'] ?? '')))] ?? ['kind' => 'none', 'amount' => 0];
                        $r['kind'] = $was['kind'];
                        $r['amount'] = $was['amount'];
                    }

                    return $r;
                }, (array) $request->input('reminders', [])),
            ]);
        }

        $payload = [
            'croppingScheduleId' => $schedule->id,
            'activityTitle'      => $request->activityTitle,
            'targetDate'         => $request->targetDate,
            'targetEndDate'      => $request->filled('targetEndDate') ? $request->targetEndDate : null,
            'priority'           => $request->priority,
            'activityType'       => $activityType,
            'extraTypes'         => $extraTypes ?: null,
            // Where the spray goes: only a task that sprays keeps it.
            'sprayDirections'    => array_intersect(array_merge([$activityType], $extraTypes), AsScheduleActivity::SPRAY_TYPES)
                ? (array_values(array_unique(array_filter((array) $request->input('sprayDirections', []), 'is_string'))) ?: null) : null,
            // Water task only applies to irrigation activities.
            'waterTask'          => $activityType === 'irrigation'
                ? ($request->filled('waterTask') ? $request->waterTask : 'irrigate')
                : null,
            // Service price only applies to service activities.
            'servicePrice'       => $activityType === 'service'
                ? ($request->filled('servicePrice') ? $request->servicePrice : null)
                : null,
            'isDayZero'          => $request->boolean('isDayZero'),
            'isTransplant'       => $request->boolean('isTransplant'),
            // Sanitize client rich text — it is rendered raw and shared with the admin app.
            'description'        => \App\Support\HtmlSanitizer::rich($request->description),
            'imagePath'          => $submittedImagePath,
            'imagePaths'         => $submittedImagePaths ?: null,
            'timeRequired'       => $request->timeRequired,
            // Does this task keep a list of who actually worked it, and may
            // the workers tick their own names on it? A payroll day always
            // keeps one, so the flag would only be noise there.
            'workerChecklist'    => $activityType !== 'worker_payroll' && $request->boolean('workerChecklist'),
            'workerSelfCheck'    => $request->boolean('workerSelfCheck'),
            'reminders'          => $activityType === 'reminder_checklist'
                ? $this->cleanReminders($request->input('reminders'))
                : null,
            'deleteStatus'       => 1,
        ];

        // New activities always land in the schedule's active version; edits
        // never move versions. A new activity may be created straight into the
        // Drafts bin (isDraft = 1) — it keeps its target date so the drafts
        // list can show the day it was planned for.
        if ($id === null) {
            $activeVersionId = $this->activeVersionIdFor($schedule->id);
            if ($activeVersionId) {
                $payload['versionId'] = $activeVersionId;
            }
            $payload['isDraft'] = $request->boolean('isDraft') ? 1 : 0;

            // Drafts sit off the board, so they do not fill a day.
            if (! $payload['isDraft']) {
                $full = $this->dateFullMessage($schedule->id, $activeVersionId, $request->targetDate);
                if ($full) {
                    return $this->jsonFail($full, 422);
                }
            }
        } else {
            // An edit only needs checking when it carries the activity to a
            // different day; staying put can never overfill anything.
            $existing = AsScheduleActivity::active()
                ->where('croppingScheduleId', $schedule->id)
                ->where('id', $id)
                ->first(['id', 'versionId', 'targetDate', 'isDraft']);
            $movingTo = $request->targetDate ? Carbon::parse($request->targetDate)->format('Y-m-d') : null;
            $wasOn = $existing?->targetDate ? Carbon::parse($existing->targetDate)->format('Y-m-d') : null;
            if ($existing && ! $existing->isDraft && $movingTo && $movingTo !== $wasOn) {
                $full = $this->dateFullMessage($schedule->id, $existing->versionId, $movingTo, (int) $existing->id);
                if ($full) {
                    return $this->jsonFail($full, 422);
                }
            }
        }

        try {
            $activity = DB::transaction(function () use ($id, $schedule, $payload, $request, $submittedLotIds, $submittedWorkerIds, $submittedImagePaths) {
                if ($id) {
                    $activity = AsScheduleActivity::active()->where('croppingScheduleId', $schedule->id)->where('id', $id)->first();
                    if (!$activity) {
                        abort(404, 'Activity not found.');
                    }
                    // Clean up any prior image files that are no longer referenced.
                    $removed = array_diff($activity->imagePathList(), $submittedImagePaths);
                    foreach ($removed as $gone) {
                        try {
                            Storage::disk('public')->delete($gone);
                        } catch (\Throwable $e) {
                            // Non-fatal — orphan files can be janitor-cleaned.
                        }
                    }
                    $activity->update($payload);
                } else {
                    $activity = AsScheduleActivity::create($payload);
                }

                /* The item lines are the shed's territory. A worker holding
                 * the board's pen but not the Inventory's saves the activity
                 * AROUND them: the form never showed the section, and
                 * whatever lines the activity already carries stay exactly
                 * as they are — no replace, no purchase sync. */
                if (\App\Support\WorkerContext::canWriteModule('inventory') && \App\Support\Tier::scheduleCan($schedule, 'inventory')) {

                // Replace-all item semantics: soft-delete everything, then
                // recreate from the submitted payload.
                AsScheduleActivityItem::where('activityId', $activity->id)->update(['deleteStatus' => 0]);

                $purchases = [];
                foreach ((array) $request->input('items', []) as $item) {
                    $name = trim((string) ($item['itemName'] ?? ''));
                    if ($name === '') continue;
                    /* A line that names something new for the shed puts it
                     * there WITH its quantity now (the owner's call,
                     * 2026-09-03): ticking the box means the material was
                     * bought for this work, so the item is created, the
                     * quantity arrives as a logged stock-in below, and the
                     * done-tick spends it back to zero.
                     *
                     * Keyed on the name within this season, so ticking the box
                     * twice for the same material does not shelve it twice. */
                    if (! empty($item['toShed']) && empty($item['inventoryItemId'])) {
                        $shelved = \App\Models\AsInventoryItem::firstOrCreate(
                            [
                                'croppingScheduleId' => $activity->croppingScheduleId,
                                'name' => $name,
                                'deleteStatus' => 1,
                            ],
                            [
                                'kind' => 'other',
                                'unit' => $this->shedUnit($item['unitOfMeasure'] ?? null),
                                // The line's price becomes the item's standing
                                // price — the first word on what one costs.
                                'unitPrice' => isset($item['unitPrice']) && $item['unitPrice'] !== '' ? $item['unitPrice'] : null,
                            ]
                        );
                        $item['inventoryItemId'] = $shelved->id;
                        $item['newBuy'] = 1;
                    }
                    /* newBuy is the line's OWN flag, never inferred from a
                     * price: years of lines carry prices that were only
                     * notes, and a re-save must not turn them into
                     * deliveries nobody received. */
                    $isBuy = ! empty($item['newBuy']) && ! empty($item['inventoryItemId']);
                    AsScheduleActivityItem::create([
                        'activityId'    => $activity->id,
                        'itemType'      => 'custom',
                        'itemName'      => $name,
                        'unitPrice'     => isset($item['unitPrice']) && $item['unitPrice'] !== '' ? $item['unitPrice'] : null,
                        'quantity'      => isset($item['quantity']) && $item['quantity'] !== '' ? $item['quantity'] : null,
                        'unitOfMeasure' => isset($item['unitOfMeasure']) && $item['unitOfMeasure'] !== '' ? $item['unitOfMeasure'] : null,
                        // Which thing in the shed this line spends, if any.
                        // The rows are recreated on every save, so this value
                        // has to come back with the payload or the link is
                        // lost — which is why the picker sends it.
                        'inventoryItemId' => ! empty($item['inventoryItemId']) ? (int) $item['inventoryItemId'] : null,
                        'newBuy'        => $isBuy ? 1 : 0,
                        'notes'         => $item['notes'] ?? null,
                        'deleteStatus'  => 1,
                    ]);
                    if ($isBuy && (float) ($item['quantity'] ?? 0) > 0) {
                        $purchases[] = [
                            'itemId' => (int) $item['inventoryItemId'],
                            'qty' => (float) $item['quantity'],
                            'unit' => $item['unitOfMeasure'] ?? null,
                            'price' => isset($item['unitPrice']) && $item['unitPrice'] !== '' ? (float) $item['unitPrice'] : null,
                        ];
                    }
                }

                /* The purchases the lines declare, kept in step on EVERY
                 * save — including an empty set, which withdraws deliveries
                 * a previous version of this activity declared. */
                app(\App\Services\InventoryService::class)->syncActivityPurchases(
                    $activity->croppingScheduleId,
                    $activity->id,
                    $purchases,
                    $activity->targetDate?->format('Y-m-d'),
                    (string) ($activity->activityTitle ?? '')
                );

                }

                // Replace pivot rows with the submitted lot + worker sets. The
                // crew only where the farm's plan has the Workers module: a
                // free plan's activity keeps whatever it already carried.
                $activity->lots()->sync($submittedLotIds);
                if (\App\Support\Tier::scheduleCan($schedule, 'workers')) {
                    $activity->workers()->sync($this->workerPivot($request, $submittedWorkerIds));
                }

                return $activity;
            });
        } catch (\Throwable $e) {
            return $this->jsonFail('Could not save the activity: ' . $e->getMessage(), 500);
        }

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'activity', (int) $activity->id, $request->input('tags', []));
        }

        $fresh = $activity->fresh(['items.material', 'items.service', 'lots', 'workers']);

        // Part of the pay goes to the bale (2026-12-24). Only a sheet that asked the Bale Record sends baleTake, so a
        // save without it (a drag, a worker, a hidden money view) keeps what the task already takes.
        if ($request->has('baleTake') && ! \App\Support\WorkerContext::inWorkerContext() && ! \App\Support\MoneyView::hidden()
            && \App\Support\Tier::scheduleCan($schedule, 'workers')) {
            try {
                \App\Support\Bale::syncActivity($schedule, $fresh, (array) $request->input('baleTake', []));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $data = $fresh->toArray();
        $data['tagList'] = \App\Support\ScheduleTags::forMany($schedule->id, 'activity', [(int) $fresh->id])[(int) $fresh->id] ?? [];
        $data['lotIds'] = $fresh->lots->pluck('id');
        $data['workerIds'] = $fresh->workers->pluck('id');
        $data = array_merge($data, $this->serializeWorkerPay($fresh));
        $data['imageUrl'] = $fresh->imageUrl();
        $data['images'] = $fresh->imageList();
        $data['items'] = $this->serializeItems($fresh);
        $data = array_merge($data, $this->serializeWorkerPay($fresh));

        $this->broadcastBoard($schedule, 'saved', \App\Support\MoneyView::blankActivityArray($data), $fresh->versionId);

        return $this->jsonOk($id ? 'Activity updated.' : 'Activity added.', [
            'data' => \App\Support\MoneyView::hidden() ? \App\Support\MoneyView::blankActivityArray($data) : $data,
        ]);
    }

    /**
     * Upsert the per-date note for the schedule's active version.
     * Empty content collapses to a soft delete ("Note cleared.").
     */
    public function saveDateNote(Request $request)
    {
        $schedule = $this->scheduleForNote($request);
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('noteDate'));

        $validator = Validator::make($request->all(), [
            'noteDate'    => 'required|date',
            'noteContent' => 'nullable|string|max:20000',
            'lotId'      => 'nullable|integer',
            'activityId' => 'nullable|integer',
            'media'          => 'nullable|array|max:20',
            'media.*.type'   => 'required_with:media|in:image,video,drawing,map,audio',
            'media.*.path'   => 'required_with:media|string|max:500',
            'media.*.poster' => 'nullable|string|max:500',
            'media.*.title' => 'nullable|string|max:191',
            // max:4000 counts the top level, which for a paged drawing is the
            // page list — the rule is what counts the objects inside them.
            'media.*.strokes' => ['nullable', 'array', 'max:4000', DrawStrokes::rule()],
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $noteDate = $request->input('noteDate');
        // Notes are rich text from the WYSIWYG editor — sanitize like activity
        // descriptions. No text, no drawing and no media clears the note.
        $content = \App\Support\HtmlSanitizer::rich($request->input('noteContent'));

        // A day may hold several (a plan writes one per lot) and the page reads
        // them as one: what was read together is saved together, into the first.
        $shown = $this->dayNotesShown($request, (int) $schedule->id, (int) $versionId, $noteDate);
        $existing = $shown->first();
        $kept = $shown->flatMap(fn ($n) => is_array($n->media) ? $n->media : [])->values()->all();

        // A request that says nothing about media is editing the words only —
        // the plain note sheet and "move note to date" both did, and writing
        // null over the media deleted every attachment the note carried.
        // Clearing attachments is said explicitly with media: [].
        $media = $request->has('media')
            ? $this->normalizeNoteMedia($request->input('media'), $schedule)
            : ($kept ?: null);

        if (! $this->noteHasBody($content) && empty($media)) {
            if ($existing) {
                $shown->each(fn ($n) => $n->update(['deleteStatus' => 0]));
                // Emptying a note is still an edit — the day loses its note
                // block, and a board that only hears about notes being written
                // keeps showing words nobody can find any more.
                $this->broadcastBoard($schedule, 'reload', ['noteDate' => $noteDate], $versionId);
            }
            return $this->jsonOk('Note cleared.', ['data' => null]);
        }

        $tags = $this->noteTags($request, (int) $schedule->id, $versionId, $noteDate);

        if ($existing) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($shown, $existing, $content, $media, $tags) {
                $existing->update(['noteContent' => $content, 'media' => $media] + $tags);
                foreach ($shown->slice(1) as $other) {
                    // The day's one note now carries its words, and its tags.
                    foreach (\App\Models\AsScheduleTagLink::where('kind', 'daynote')->where('refId', $other->id)->pluck('tagId') as $tagId) {
                        \App\Models\AsScheduleTagLink::firstOrCreate(['tagId' => $tagId, 'kind' => 'daynote', 'refId' => $existing->id]);
                    }
                    $other->update(['deleteStatus' => 0]);
                }
            });
            $note = $existing;
        } else {
            $note = AsScheduleDateNote::create([
                'croppingScheduleId' => $schedule->id,
                'versionId'          => $versionId,
                'noteDate'           => $noteDate,
                'noteContent'        => $content,
                'media'              => $media,
                'deleteStatus'       => 1,
            ] + $tags);
        }

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'daynote', (int) $note->id, $request->input('tags', []));
        }

        $this->broadcastBoard($schedule, 'reload', ['noteDate' => $note->noteDate->format('Y-m-d')], $versionId);

        return $this->jsonOk($existing ? 'Note updated.' : 'Note added.', [
            'data' => [
                'id'          => $note->id,
                'noteDate'    => $note->noteDate->format('Y-m-d'),
                'noteContent' => $note->noteContent,
                'lotId'       => $note->lotId ? (int) $note->lotId : null,
                'activityId'  => $note->activityId ? (int) $note->activityId : null,
                'media'       => $this->mediaWithUrls($note->media, $schedule->id),
            ],
        ]);
    }

    /**
     * The day's notes the writer was looking at: the ones the page names
     * (noteIds). A page from before 2026-12-28 names none and showed only the
     * newest, so only that one is touched and the others stay as they are.
     */
    private function dayNotesShown(Request $request, int $scheduleId, int $versionId, string $noteDate): \Illuminate\Support\Collection
    {
        $all = AsScheduleDateNote::active()
            ->forSchedule($scheduleId)
            ->forVersion($versionId)
            ->whereDate('noteDate', $noteDate)
            ->orderBy('id')
            ->get();
        $ids = array_map('intval', array_filter((array) $request->input('noteIds', []), 'is_scalar'));
        $named = $all->whereIn('id', $ids)->values();

        return $named->isNotEmpty() ? $named : $all->take(-1)->values();
    }

    /**
     * Soft-delete the per-date note for the active version. Idempotent.
     */
    public function deleteDateNote(Request $request)
    {
        $schedule = $this->scheduleForNote($request);

        $validator = Validator::make($request->all(), [
            'noteDate' => 'required|date',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $this->dayNotesShown($request, (int) $schedule->id, (int) $versionId, $request->input('noteDate'))
            ->each(fn ($n) => $n->update(['deleteStatus' => 0]));
        $this->broadcastBoard($schedule, 'reload', ['noteDate' => $request->input('noteDate')], $versionId);

        return $this->jsonOk('Note deleted.');
    }

    /**
     * Create/update/move a positioned inline note (the ones that sit between
     * a day's activity cards). Upsert by id; empty content removes it.
     */
    /**
     * A capture and the note it becomes, in ONE call.
     *
     * The board's three-dot camera used to upload the file, wait for the
     * path the server gave back, and only then start a note carrying it.
     * With no signal there is no path, so the whole thing died on "Failed to
     * fetch" and the photo was gone — which is no good for the one feature a
     * farmer most wants standing in a field.
     *
     * Asking for the file and the day together means the offline outbox can
     * hold the entire errand as one entry: the blob rides along, and on the
     * way back in this writes the file and the note in a single go. Nothing
     * has to remember a server id that did not exist yet.
     *
     * The pens are the ones each tool answers to, the same as the separate
     * upload doors: a camera writes a photo, the recorder a clip, the
     * microphone a voice note.
     */
    public function noteCapture(Request $request)
    {
        $kind = (string) $request->input('kind');
        $pen = ['image' => 'camera', 'video' => 'video', 'audio' => 'voice'][$kind] ?? null;
        if (! $pen) {
            return $this->jsonFail('That kind of file cannot be added here.', 422);
        }
        $schedule = $this->scheduleForNoteMedia($request, [$pen]);

        $rules = [
            'image' => 'required|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'video' => 'required|file|mimetypes:video/mp4,video/quicktime,video/webm,video/x-matroska,video/3gpp,video/x-msvideo|max:102400',
            'audio' => 'required|file|mimetypes:audio/webm,audio/ogg,audio/mpeg,audio/mp4,audio/x-m4a,audio/wav|max:51200',
        ][$kind];

        $validator = Validator::make($request->all(), [
            'noteDate' => 'required|date',
            'title' => 'nullable|string|max:180',
            'file' => $rules,
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (! $versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $stored = \App\Support\MediaStore::putFile($request->file('file'), 'schedule-notes', $schedule->id);
        if ($stored === null) {
            return $this->jsonFail('Could not store that file.', 500);
        }

        $note = \App\Models\AsInlineNote::create([
            'croppingScheduleId' => $schedule->id,
            'versionId' => $versionId,
            'noteDate' => $request->input('noteDate'),
            'sortKey' => 0,
            'title' => trim((string) $request->input('title')) ?: null,
            'content' => null,
            'media' => [['type' => $kind === 'audio' ? 'audio' : $kind, 'path' => $stored]],
            'deleteStatus' => 1,
        ]);

        $this->broadcastBoard($schedule, 'reload', ['noteDate' => $note->noteDate->format('Y-m-d')], $versionId);

        return $this->jsonOk('Saved to that day.', [
            'data' => [
                'id' => $note->id,
                'noteDate' => $note->noteDate->format('Y-m-d'),
                'path' => $stored,
                'url' => \App\Support\MediaStore::url($stored),
            ],
        ]);
    }

    public function inlineNoteSave(Request $request)
    {
        // A note on a day is how a drawing or a map is filed onto one, so the
        // pen for either writes it as well as the notebook's own.
        $schedule = $this->scheduleForNoteMedia($request);
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('noteDate'));

        $validator = Validator::make($request->all(), [
            'id'       => 'nullable|integer',
            'noteDate' => 'required|date',
            'sortKey'  => 'nullable|integer',
            // Each note on a day has its own name, so a day with three of them
            // reads as three things rather than one long block.
            'title'    => 'nullable|string|max:191',
            'content'  => 'nullable|string|max:20000',
            'lotId'      => 'nullable|integer',
            'activityId' => 'nullable|integer',
            'media'          => 'nullable|array|max:20',
            'media.*.type'   => 'required_with:media|in:image,video,drawing,map,audio',
            'media.*.path'   => 'required_with:media|string|max:500',
            'media.*.poster' => 'nullable|string|max:500',
            'media.*.title' => 'nullable|string|max:191',
            // max:4000 counts the top level, which for a paged drawing is the
            // page list — the rule is what counts the objects inside them.
            'media.*.strokes' => ['nullable', 'array', 'max:4000', DrawStrokes::rule()],
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $content = \App\Support\HtmlSanitizer::rich($request->input('content'));
        $media = $this->normalizeNoteMedia($request->input('media'), $schedule);

        $id = (int) $request->input('id');
        $note = $id
            ? \App\Models\AsInlineNote::active()->forSchedule($schedule->id)->forVersion($versionId)->where('id', $id)->first()
            : null;

        // Nothing to keep (no text, no drawing, no media) clears/skips the note.
        if (! $this->noteHasBody($content) && empty($media)) {
            if ($note) {
                $note->update(['deleteStatus' => 0]);
                $this->broadcastBoard($schedule, 'reload', [], null);

                return $this->jsonOk('Note removed.', ['data' => null, 'removed' => true]);
            }

            return $this->jsonOk('Nothing to save.', ['data' => null]);
        }

        $payload = [
            'noteDate' => $request->input('noteDate'),
            'sortKey'  => (int) $request->input('sortKey', 0),
            'title'    => trim((string) $request->input('title')) ?: null,
            'content'  => $content,
            'media'    => $media,
        ] + $this->noteTags($request, (int) $schedule->id, $versionId, (string) $request->input('noteDate'));

        if ($note) {
            $note->update($payload);
        } else {
            $note = \App\Models\AsInlineNote::create($payload + [
                'croppingScheduleId' => $schedule->id,
                'versionId'          => $versionId,
                'deleteStatus'       => 1,
            ]);
        }

        $this->broadcastBoard($schedule, 'reload', ['noteDate' => $note->noteDate->format('Y-m-d')], $versionId);

        return $this->jsonOk($id ? 'Note updated.' : 'Note added.', [
            'data' => [
                'id'       => $note->id,
                'noteDate' => $note->noteDate->format('Y-m-d'),
                'sortKey'  => $note->sortKey,
                'title'    => $note->title,
                'content'  => $note->content,
                'lotId'    => $note->lotId ? (int) $note->lotId : null,
                'activityId' => $note->activityId ? (int) $note->activityId : null,
                'media'    => $this->mediaWithUrls($note->media, $schedule->id),
            ],
        ]);
    }

    /**
     * What a note is about: a lot on this schedule, and a task on that day.
     *
     * Both are pointers, so both are checked against what actually exists —
     * a tag naming someone else's lot, or a task from a different day, is
     * dropped rather than stored. An unchecked pointer is worse than none:
     * it survives into filters and reports as a fact.
     */
    private function noteTags(Request $request, int $scheduleId, ?int $versionId, ?string $noteDate): array
    {
        $lotId = (int) $request->input('lotId') ?: null;
        if ($lotId) {
            $ok = \App\Models\AsScheduleLot::active()
                ->where('croppingScheduleId', $scheduleId)
                ->where('id', $lotId)
                ->exists();
            $lotId = $ok ? $lotId : null;
        }

        $activityId = (int) $request->input('activityId') ?: null;
        if ($activityId) {
            $q = \App\Models\AsScheduleActivity::active()
                ->where('croppingScheduleId', $scheduleId)
                ->where('id', $activityId);
            if ($versionId) {
                $q->where('versionId', $versionId);
            }
            if ($noteDate) {
                $q->whereDate('targetDate', $noteDate);
            }
            $activityId = $q->exists() ? $activityId : null;
        }

        return ['lotId' => $lotId, 'activityId' => $activityId];
    }

    /** A note has real content if it has visible text, an image, or media. */
    private function noteHasBody(?string $content): bool
    {
        $content = (string) $content;

        return filled(trim(strip_tags($content))) || str_contains($content, '<img');
    }

    /**
     * Keep only well-formed {type,path,poster} media rows.
     *
     * A map keeps the saved map it is a picture of (saveId) when the writer
     * may open it -- and the season is linked to that map, so the rest of
     * the team can open it from the day too (maps are their owners' since
     * 2026-09-30; see App\Support\MapAccess).
     */
    private function normalizeNoteMedia($media, ?\App\Models\AsCroppingSchedule $schedule = null): ?array
    {
        return collect(is_array($media) ? $media : [])
            ->filter(fn ($m) => in_array($m['type'] ?? '', ['image', 'video', 'drawing', 'map', 'audio'], true) && filled($m['path'] ?? null))
            ->map(function ($m) use ($schedule) {
                $saveId = null;
                if (($m['type'] ?? '') === 'map' && (int) ($m['saveId'] ?? 0) > 0
                    && \App\Support\MapAccess::viewable((int) $m['saveId'])) {
                    $saveId = (int) $m['saveId'];
                    if ($schedule) {
                        \App\Support\MapAccess::link($saveId, $schedule->id);
                    }
                }

                return array_filter([
                    'type' => $m['type'],
                    'path' => $m['path'],
                    'poster' => $m['poster'] ?? null,
                    'title' => filled($m['title'] ?? null) ? mb_substr(trim((string) $m['title']), 0, 191) : null,
                    // What makes a drawing reopenable rather than just a picture.
                    'strokes' => ($m['type'] ?? '') === 'drawing' ? ($m['strokes'] ?? null) : null,
                    'saveId' => $saveId,
                ], fn ($v) => $v !== null);
            })
            ->values()->all() ?: null;
    }

    /** Resolve each stored media item's path/poster to a public URL. */
    private function mediaWithUrls($media, ?int $scheduleId = null): array
    {
        $mapUrls = $scheduleId ? $this->mapUrlByPath($scheduleId) : [];

        return collect(is_array($media) ? $media : [])
            ->map(fn ($m) => [
                'type' => $m['type'] ?? 'image',
                'path' => $m['path'] ?? null,
                'poster' => $m['poster'] ?? null,
                'strokes' => $m['strokes'] ?? null,
                'url' => ! empty($m['path']) ? \App\Support\MediaStore::url($m['path']) : null,
                'posterUrl' => ! empty($m['poster']) ? \App\Support\MediaStore::url($m['poster']) : null,
                // A map chip should open THE map, not the module's front door
                // — the saved map whose filed picture this attachment is.
                'mapUrl' => ! empty($m['saveId'])
                    ? \App\Support\MapAccess::url((int) $m['saveId'])
                    : ($mapUrls[$m['path'] ?? ''] ?? null),
                'saveId' => ! empty($m['saveId']) ? (int) $m['saveId'] : null,
            ])
            ->filter(fn ($m) => $m['url'])
            ->values()->all();
    }

    /** @var array<int, array<string, string>> per-request cache, keyed by schedule */
    private array $mapUrlsCache = [];

    /**
     * Picture path → "open this saved map" URL. A map attachment stores only
     * the picture a save filed in the notebook; the save it came from is what
     * the Maps module can actually reopen, so the link is recovered by
     * matching that picture back to its save.
     */
    private function mapUrlByPath(int $scheduleId): array
    {
        if (isset($this->mapUrlsCache[$scheduleId])) {
            return $this->mapUrlsCache[$scheduleId];
        }

        // The maps this season uses (they are their owners' now).
        return $this->mapUrlsCache[$scheduleId] = \App\Support\MapAccess::urlsByPicture($scheduleId);
    }

    /** Soft-delete a positioned inline note. */
    public function inlineNoteDelete(Request $request)
    {
        $schedule = $this->scheduleForNote($request);
        $versionId = $this->activeVersionIdFor($schedule->id);

        \App\Models\AsInlineNote::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->where('id', (int) ($request->input('id') ?? $request->query('id')))
            ->update(['deleteStatus' => 0]);
        $this->broadcastBoard($schedule, 'reload', [], null);

        return $this->jsonOk('Note removed.');
    }

    /**
     * List the extra expenses logged against a single date (active version),
     * with the running total. Used to refresh the day's expense block after
     * an add/edit/delete without a full page reload.
     */
    /* ---- Day income -------------------------------------------------------
     * The mirror of the extra expenses below: money a day brought in, for the
     * services a farm sells alongside the crop. Same shape, same day menu,
     * separate table — see AsScheduleDayIncome for why. */

    /* ---- Attendance -------------------------------------------------------
     * Who was put on the day's work is the plan; who turned up is the record.
     * They are kept apart, because a worker taken off an activity next season
     * should not lose the fact that they were there on Tuesday.
     */

    /** The day's roster: every worker with work that day, and what they earn. */
    public function attendance(Request $request)
    {
        // Reading a roster is a read, whatever the verb. Marking someone hands
        // its own POST straight to this method for the new totals, and asking
        // scheduleFromRequest() about a POST is asking "may you edit?" — which
        // refused a worker who had just been allowed to sign themselves in.
        // The write was already judged where the writing happened.
        $schedule = $this->schedule($request->query('scheduleId'));
        // input(), not query(): marking someone hands the request straight to
        // this method with the date merged in, and a merged value never
        // reaches the query string.
        $date = (string) $request->input('date');
        if (! $date) {
            return $this->jsonFail('Which day?', 422);
        }

        $absent = \App\Models\AsScheduleAttendance::absentOn($schedule->id, $date);
        $roster = [];

        foreach ($this->dayActivities($schedule->id, $date) as $activity) {
            foreach ($activity->workers as $worker) {
                $id = (string) $worker->id;
                $roster[$id] ??= [
                    'workerId' => (int) $worker->id,
                    'name' => $worker->workerName,
                    'present' => ! in_array($worker->id, $absent, true),
                    'pay' => 0.0,
                    'jobs' => [],
                ];
                $roster[$id]['pay'] += $activity->workerPay($worker);
                $roster[$id]['jobs'][] = [
                    'title' => (string) $activity->activityTitle,
                    'part' => $activity->dayPartFor($worker),
                    'pay' => $activity->workerPay($worker),
                ];
            }
        }

        $roster = array_values($roster);
        usort($roster, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        // Who worked, not what they earn, for a worker kept from the money.
        if (\App\Support\MoneyView::hidden()) {
            $roster = array_map(fn ($w) => array_merge($w, ['pay' => 0.0, 'jobs' => array_map(fn ($j) => array_merge($j, ['pay' => 0.0]), $w['jobs'])]), $roster);
        }

        return $this->jsonOk('Roster loaded.', ['data' => [
            'date' => $date,
            'workers' => $roster,
            'planned' => round(array_sum(array_column($roster, 'pay')), 2),
            'payable' => round(array_sum(array_map(
                fn ($w) => $w['present'] ? $w['pay'] : 0,
                $roster
            )), 2),
        ]]);
    }

    /** Mark one worker present or absent for a day. */
    public function markAttendance(Request $request)
    {
        // Not scheduleFromRequest(): signing yourself in is a write a
        // view-only worker may be allowed to make, and the check that decides
        // it needs the date and the worker id — which are in the body, not
        // yet read. So resolve the schedule first, then judge.
        $schedule = $this->schedule($request->query('scheduleId'));

        $data = $request->validate([
            'date' => 'required|date',
            'workerId' => 'required|integer',
            'present' => 'required|boolean',
            'note' => 'nullable|string|max:191',
        ]);

        $worker = AsScheduleWorker::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', $data['workerId'])
            ->first();
        if (! $worker) {
            return $this->jsonFail('That worker is not in this season.', 404);
        }

        if ($schedule->isLocked()) {
            return $this->jsonFail('This season is closed and locked. Reopen it in the Hub to make changes.', 423);
        }

        if (! \App\Support\WorkerContext::canEdit() && ! $this->maySelfCheck($schedule, $worker, $data['date'])) {
            return $this->jsonFail('You can only tick your own name, and only where the task allows it.', 403);
        }

        \App\Models\AsScheduleAttendance::updateOrCreate(
            [
                'croppingScheduleId' => $schedule->id,
                'workerId' => $worker->id,
                'workDate' => $data['date'],
            ],
            [
                'isPresent' => (bool) $data['present'],
                'note' => $data['note'] ?? null,
                'markedByUserId' => \Illuminate\Support\Facades\Auth::id(),
            ]
        );

        // Who turned up is written on the cards themselves, so a tick has to
        // travel. The tick alone is sent rather than the whole day: every card
        // already carries what each name is worth, so the other boards can move
        // the same row and the same total without asking anything back.
        $this->broadcastBoard($schedule, 'reload', [
            'attendanceDate' => $data['date'],
            'workerId'       => (int) $worker->id,
            'present'        => (bool) $data['present'],
        ]);

        // Hand back the day's new total so the board never has to work out for
        // itself what a tick was worth.
        return $this->attendance($request->merge(['date' => $data['date']]));
    }

    /**
     * May the current worker sign themselves in on this day?
     *
     * Three things have to line up: this login is that worker, and one of the
     * day's tasks they are on says workers may tick themselves. Being on a
     * roster is not enough — permission belongs to the task, so a farm can
     * let people sign in for weeding and still want a foreman's word on the
     * harvest.
     */
    private function maySelfCheck($schedule, AsScheduleWorker $worker, string $date): bool
    {
        $grant = \App\Support\WorkerContext::activeGrant();
        if (! $grant || (int) $grant->scheduleWorkerId !== (int) $worker->id) {
            return false;
        }

        return AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('isDraft', 0)
            ->where('workerSelfCheck', 1)
            ->whereDate('targetDate', $date)
            ->whereHas('workers', fn ($q) => $q->where('as_schedule_workers.id', $worker->id))
            ->exists();
    }

    /** @return \Illuminate\Support\Collection<int, AsScheduleActivity> */
    private function dayActivities(int $scheduleId, string $date)
    {
        if (\App\Support\WorkerDays::hiddenForViewer($scheduleId, $date)) {
            return collect();
        }

        return AsScheduleActivity::active()
            ->where('croppingScheduleId', $scheduleId)
            ->where('isDraft', 0)
            ->whereDate('targetDate', $date)
            ->with('workers')
            ->get();
    }

    /* ---- Tags: things an activity points at ------------------------------
     * A drawing, a map or a note already lives somewhere; an activity that
     * needs one should point at it, not hold a second copy that drifts. The
     * tag keeps only what it takes to name it and open it.
     */

    /** Everything in this schedule an activity could be tagged with. */
    /**
     * What an activity can be tagged with: every drawing in the season
     * (the notebook's, the board's day notes', the date notes'), every
     * saved map, every notebook note -- each with the stamp, the date and
     * the line a person picks it by, so the sheet can show a picture of a
     * picture and the first words of a note.
     */
    public function taggables(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $when = fn ($t) => $t?->timezone('Asia/Manila')->format('M j, Y');
        $mediaOf = function ($holder): array {
            $media = $holder->media;
            if (is_string($media)) {
                $media = json_decode($media, true);
            }

            return is_array($media) ? array_values($media) : [];
        };
        $isDrawing = fn (array $m) => ($m['type'] ?? '') === 'drawing'
            || preg_match('~/(board|draw)-[A-Za-z0-9]+\.png$~', (string) ($m['path'] ?? ''));
        $stamp = fn (array $m) => \App\Support\MediaStore::url($m['thumb'] ?? ($m['path'] ?? null));

        $drawings = [];
        $noteRows = [];
        $notes = \App\Models\AsScheduleNote::active()
            ->where('croppingScheduleId', $schedule->id)
            ->orderByDesc('id')->limit(100)->get();
        foreach ($notes as $note) {
            $pictures = 0;
            $first = null;
            foreach ($mediaOf($note) as $i => $m) {
                $path = (string) ($m['path'] ?? '');
                if ($path === '') {
                    continue;
                }
                $type = (string) ($m['type'] ?? 'image');
                if (in_array($type, ['image', 'drawing', 'map'], true)) {
                    $pictures++;
                    $first ??= $stamp($m);
                }
                if (! $isDrawing($m)) {
                    continue;
                }
                $drawings[] = [
                    'ref' => $note->id . ':' . $i,
                    'label' => (string) ($note->title ?: 'Drawing'),
                    'url' => \App\Support\MediaStore::url($path),
                    'thumb' => $stamp($m),
                    'when' => $when($note->updated_at),
                    'meta' => 'In a note',
                ];
            }
            $noteRows[] = [
                'ref' => (string) $note->id,
                'label' => (string) ($note->title ?: 'Untitled note'),
                'url' => route('sm.notes', ['id' => $schedule->id, 'note' => $note->id]),
                'thumb' => $first,
                'excerpt' => \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $note->body))), 120),
                'when' => $when($note->updated_at),
                'meta' => $pictures ? $pictures . ' picture' . ($pictures === 1 ? '' : 's') : '',
            ];
        }
        // Drawings kept with a day on the board, and with a date's own note.
        foreach (\App\Support\WorkerDays::keepForViewer(\App\Models\AsInlineNote::active()->where('croppingScheduleId', $schedule->id)->orderByDesc('id')->limit(100)->get(), (int) $schedule->id, 'noteDate') as $note) {
            foreach ($mediaOf($note) as $i => $m) {
                if (! $isDrawing($m) || empty($m['path'])) {
                    continue;
                }
                $drawings[] = [
                    'ref' => 'inline:' . $note->id . ':' . $i,
                    'label' => (string) ($note->title ?: 'Note on the board'),
                    'url' => \App\Support\MediaStore::url($m['path']),
                    'thumb' => $stamp($m),
                    'when' => $when($note->updated_at),
                    'meta' => $note->noteDate ? 'Day ' . $note->noteDate->format('M j') : 'On the board',
                ];
            }
        }
        foreach (\App\Support\WorkerDays::keepForViewer(\App\Models\AsScheduleDateNote::active()->where('croppingScheduleId', $schedule->id)->orderByDesc('id')->limit(100)->get(), (int) $schedule->id, 'noteDate') as $note) {
            foreach ($mediaOf($note) as $i => $m) {
                if (! $isDrawing($m) || empty($m['path'])) {
                    continue;
                }
                $drawings[] = [
                    'ref' => 'date:' . $note->id . ':' . $i,
                    'label' => 'Note for ' . $note->noteDate->format('M j, Y'),
                    'url' => \App\Support\MediaStore::url($m['path']),
                    'thumb' => $stamp($m),
                    'when' => $when($note->updated_at),
                    'meta' => 'Day note',
                ];
            }
        }

        // Maps the season uses, and your own (Global and Quick Tools). None on
        // a plan without Maps (2026-10-14): Maps is an Anee plan tool.
        $maps = ! \App\Support\Tier::farmCan('maps') ? collect() : \App\Support\MapAccess::choices($schedule->id)
            ->orderByDesc('id')->limit(100)->get()
            ->map(function ($m) use ($when) {
                $n = count(json_decode((string) $m->objects, true) ?: []);

                return [
                    'ref' => (string) $m->id,
                    'label' => (string) ($m->title ?: 'Map'),
                    'url' => \App\Support\MapAccess::url((int) $m->id),
                    // Always answerable: the filed picture, the satellite
                    // render, or the shapes drawn by the app itself.
                    'thumb' => \App\Support\MapAccess::thumbUrl((int) $m->id),
                    'when' => $when($m->created_at),
                    'meta' => $n . ' shape' . ($n === 1 ? '' : 's'),
                ];
            })->all();

        return $this->jsonOk('Loaded.', ['data' => [
            'drawings' => $drawings,
            'maps' => $maps,
            'notes' => $noteRows,
        ]]);
    }

    /** Point an activity at one of them, or take the pointer back. */
    public function tagActivity(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'activityId' => 'required|integer',
            'kind' => 'required|in:drawing,map,note',
            'ref' => 'required|string|max:64',
            'label' => 'required|string|max:120',
            'url' => 'required|string|max:600',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $activity = $this->activityFor($schedule->id, (int) $request->input('activityId'));
        if (! $activity) {
            return $this->jsonFail('Activity not found.', 404);
        }

        $tags = is_array($activity->tags) ? array_values($activity->tags) : [];
        $tag = [
            'kind' => $request->input('kind'),
            'ref' => (string) $request->input('ref'),
            'label' => (string) $request->input('label'),
            'url' => (string) $request->input('url'),
        ];
        // The same thing tagged twice is still one tag.
        foreach ($tags as $t) {
            if (($t['kind'] ?? '') === $tag['kind'] && (string) ($t['ref'] ?? '') === $tag['ref']) {
                return $this->jsonOk('Already tagged.', ['data' => ['tags' => $tags]]);
            }
        }
        if (count($tags) >= 12) {
            return $this->jsonFail('That activity already has 12 tags, the most it can hold.', 422);
        }
        // A map is its owner's: the season uses it now, so the team can
        // open it from the card.
        if ($tag['kind'] === 'map' && ctype_digit($tag['ref'])) {
            if (! \App\Support\MapAccess::viewable((int) $tag['ref'])) {
                return $this->jsonFail('That map no longer exists.', 404);
            }
            \App\Support\MapAccess::link((int) $tag['ref'], $schedule->id);
            $tag['url'] = \App\Support\MapAccess::url((int) $tag['ref']);
        }
        $tags[] = $tag;
        $activity->update(['tags' => $tags]);
        // The whole new set travels with the hint, so the other boards repaint
        // the chip row from it instead of fetching the card back.
        $this->broadcastBoard($schedule, 'reload', ['id' => $activity->id, 'tags' => $tags], $activity->versionId);

        return $this->jsonOk('Tagged.', ['data' => ['tags' => $tags]]);
    }

    public function untagActivity(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $activity = $this->activityFor($schedule->id, (int) $request->input('activityId'));
        if (! $activity) {
            return $this->jsonFail('Activity not found.', 404);
        }

        $tags = is_array($activity->tags) ? array_values($activity->tags) : [];
        $i = (int) $request->input('index');
        if (isset($tags[$i])) {
            unset($tags[$i]);
            $tags = array_values($tags);
            $activity->update(['tags' => $tags ?: null]);
            $this->broadcastBoard($schedule, 'reload', ['id' => $activity->id, 'tags' => $tags], $activity->versionId);
        }

        return $this->jsonOk('Tag removed.', ['data' => ['tags' => $tags]]);
    }

    /**
     * Turn the submitted worker list into pivot rows.
     *
     * A missing entry means the usual arrangement — a whole day at the
     * worker's own rate — so nothing has to be filled in for the common case.
     *
     * @param  array<int, int>  $workerIds
     * @return array<int, array<string, mixed>>
     */
    /**
     * The shed's unit for a line's free-text one.
     *
     * An activity line may say "bottle", "sack" or "cavan" — words about how a
     * thing is bought, typed by hand into a box with a datalist. The shed
     * counts in one named unit, and several of its units carry a size: a bag
     * is fifty kilos or it is twenty-five, and the two are different answers.
     *
     * So a word that names exactly one unit is taken, and a word that names
     * several — "bag", "bottle" — is NOT resolved by picking the first. That
     * would have the shed asserting a 50 kg bag because somebody typed three
     * letters. It becomes a piece instead: one bottle is one thing on the
     * shelf, which is true and countable, and the real unit is one tap away in
     * the inventory module.
     */
    private function shedUnit(?string $unit): string
    {
        $u = trim(mb_strtolower((string) $unit));
        if ($u === '') {
            return 'piece';
        }

        $hits = [];
        foreach (\App\Models\AsInventoryItem::UNITS as $key => $u2) {
            $words = [mb_strtolower($key), mb_strtolower($u2['one']), mb_strtolower($u2['many'])];
            if (isset($u2['of'])) {
                // The whole name, so "bag (50 kg)" round-trips exactly.
                $words[] = mb_strtolower($u2['one'] . ' (' . $u2['of'] . ')');
                $words[] = mb_strtolower($u2['many'] . ' (' . $u2['of'] . ')');
            }
            if (in_array($u, $words, true)) {
                $hits[] = $key;
            }
        }

        return count($hits) === 1 ? $hits[0] : 'piece';
    }

    private function workerPivot(Request $request, array $workerIds): array
    {
        $pay = (array) $request->input('workerPay', []);
        $rows = [];
        foreach ($workerIds as $id) {
            $one = (array) ($pay[$id] ?? $pay[(string) $id] ?? []);
            $amount = $one['amount'] ?? null;
            $part = $one['dayPart'] ?? null;
            $rows[$id] = [
                // Null, not 'whole': nothing said means "as long as the task",
                // which the activity already knows.
                'dayPart' => in_array($part, ['half', 'whole'], true) ? $part : null,
                'salaryAmount' => ($amount === null || $amount === '') ? null : round((float) $amount, 2),
            ];
        }

        return $rows;
    }

    /** Store shape for the checklist: text, kind, amount, done — nothing else. */
    private function cleanReminders($rows): ?array
    {
        $out = collect(is_array($rows) ? $rows : [])
            ->map(function ($r) {
                $text = trim((string) ($r['text'] ?? ''));
                if ($text === '') {
                    return null;
                }
                $kind = in_array($r['kind'] ?? '', ['expense', 'income'], true) ? $r['kind'] : 'none';

                return [
                    'text' => mb_substr($text, 0, 255),
                    'kind' => $kind,
                    'amount' => $kind === 'none' ? 0 : round((float) ($r['amount'] ?? 0), 2),
                    'done' => (bool) ($r['done'] ?? false),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return $out ?: null;
    }

    /**
     * Tick or untick one line of a reminder checklist.
     *
     * A ticked line that carries money writes an ordinary day expense or day
     * income row, and unticking removes it again. Doing it that way rather
     * than inventing a parallel total means the day header, the "why does
     * this day cost that" breakdown, the income list and every report pick it
     * up without knowing reminders exist at all.
     */
    public function reminderToggle(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        if ($schedule->isLocked()) {
            return $this->jsonFail('This season is closed and locked. Reopen it in the Hub to make changes.', 423);
        }

        $activity = AsScheduleActivity::active()
            ->where('croppingScheduleId', $schedule->id)
            ->where('id', (int) $request->input('activityId'))
            ->first();
        if (! $activity) {
            return $this->jsonFail('Activity not found.', 404);
        }

        $rows = (array) ($activity->reminders ?? []);
        $index = (int) $request->input('index', -1);
        if (! array_key_exists($index, $rows)) {
            return $this->jsonFail('That reminder is no longer there.', 404);
        }

        $done = $request->boolean('done');
        $rows[$index]['done'] = $done;
        $activity->update(['reminders' => $rows]);

        $row = $activity->fresh()->reminderList()[$index] ?? null;
        if ($row && $row['kind'] !== 'none' && $row['amount'] > 0) {
            $this->syncReminderMoney($activity, $index, $row, $done);
        }

        $fresh = $activity->fresh();
        $this->broadcastBoard($schedule, 'reload', ['id' => $activity->id], $activity->versionId);

        // A worker kept from the money ticks the errand, not its amounts (MoneyView).
        $hide = \App\Support\MoneyView::hidden();

        return $this->jsonOk($done ? 'Ticked.' : 'Unticked.', ['data' => [
            'id' => $fresh->id,
            'reminders' => $hide
                ? array_map(fn ($r) => array_merge($r, ['kind' => 'none', 'amount' => 0.0]), $fresh->reminderList())
                : $fresh->reminderList(),
            'expenseTotal' => $hide ? 0.0 : $fresh->reminderTotal('expense'),
            'incomeTotal' => $hide ? 0.0 : $fresh->reminderTotal('income'),
            // What the card hands the day's cash pill now: the errands still to buy.
            'errandSpend' => $hide ? 0.0 : $fresh->errandSpend(),
        ]]);
    }

    /** Put the money row where a ticked reminder says it belongs, or take it away. */
    private function syncReminderMoney(AsScheduleActivity $activity, int $index, array $row, bool $done): void
    {
        $ref = 'reminder:' . $activity->id . ':' . $index;
        $date = $activity->targetDate?->toDateString();
        if (! $date) {
            return;
        }

        $model = $row['kind'] === 'income'
            ? \App\Models\AsScheduleDayIncome::class
            : \App\Models\AsScheduleDayExpense::class;
        $dateField = $row['kind'] === 'income' ? 'incomeDate' : 'expenseDate';

        $existing = $model::where('croppingScheduleId', $activity->croppingScheduleId)
            ->where('sourceRef', $ref)
            ->first();

        if (! $done) {
            $existing?->update(['deleteStatus' => 0]);

            return;
        }

        $payload = [
            'croppingScheduleId' => $activity->croppingScheduleId,
            'versionId' => $activity->versionId,
            $dateField => $date,
            'amount' => $row['amount'],
            'note' => $row['text'],
            'sourceRef' => $ref,
            'deleteStatus' => 1,
        ];
        if ($row['kind'] === 'income') {
            $payload['title'] = $row['text'];
        }

        if ($existing) {
            $existing->update($payload);
        } else {
            $model::create($payload);
        }
    }

    /** What each worker on an activity is owed, and the bill for the day. */
    private function serializeWorkerPay(AsScheduleActivity $activity): array
    {
        return [
            'workerPay' => $activity->workers->mapWithKeys(fn ($w) => [(string) $w->id => [
                // The stored choice, which is null when this worker simply
                // follows the task's own length. Sending the resolved value
                // here made the sheet think a choice had been made, and saving
                // then wrote it down — so a task later changed to a whole day
                // kept paying half, because "half" had been baked into the
                // worker's row by an edit that never touched it.
                'dayPart' => $w->pivot->dayPart ?: null,
                'effectivePart' => $activity->dayPartFor($w),
                // Whether they actually turned up, so a payroll card can carry
                // its own ticks rather than sending you to a sheet to find out.
                'present' => ! in_array($w->id, \App\Models\AsScheduleAttendance::absentOn(
                    (int) $activity->croppingScheduleId,
                    (string) $activity->targetDate?->toDateString()
                ), true),
                'amount' => $w->pivot->salaryAmount !== null ? (float) $w->pivot->salaryAmount : null,
                'total' => $activity->workerPay($w),
                'name' => $w->workerName,
            ]])->all(),
            'labourTotal' => $activity->labourTotal(),
            'materialsTotal' => $activity->materialsTotal(),
            // What the day's cash pill reads besides the wages (2026-10-22): lines and a service's price; unticked errand spending.
            'goodsTotal' => $activity->goodsTotal(),
            'errandSpend' => $activity->errandSpend(),
        ];
    }

    private function activityFor(int $scheduleId, int $id): ?\App\Models\AsScheduleActivity
    {
        return $id ? \App\Models\AsScheduleActivity::active()
            ->where('croppingScheduleId', $scheduleId)
            ->where('id', $id)
            ->first() : null;
    }

    public function listDayIncomes(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));

        $validator = Validator::make($request->all(), [
            // Left out: every day of the season at once, for the board as it opens (it used to ask once per day).
            'incomeDate' => 'nullable|date',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $rows = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->forVersion($this->activeVersionIdFor($schedule->id))
            ->when($request->filled('incomeDate'), fn ($q) => $q->whereDate('incomeDate', $request->input('incomeDate')))
            ->orderBy('sortOrder', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->pipe(fn ($c) => \App\Support\WorkerDays::keepForViewer($c, (int) $schedule->id, 'incomeDate'));

        return $this->jsonOk('Income loaded.', [
            'data'  => $this->serializeIncomes($rows),
            'total' => (float) $rows->sum('amount'),
        ]);
    }

    /**
     * Carry a whole day's money strip somewhere else.
     *
     * Two things at once, because to a farmer they are one gesture: the rows
     * of `fromDate` become rows of `toDate` (if those differ), and the strip
     * on `toDate` is told where it sits among that day's activities. A strip
     * dropped onto a day that already has one joins it — one day, one strip
     * per kind, and its place is the place it was just dropped in.
     *
     * `blockSort` shares the scale the cards and inline notes use, so null
     * means "back at the top", which is where a strip has always been.
     */
    public function moveDayMoneyBlock(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('toDate'));
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('fromDate'));

        $validator = Validator::make($request->all(), [
            'kind'      => 'required|in:expense,income',
            'fromDate'  => 'required|date',
            'toDate'    => 'required|date',
            'blockSort' => 'nullable|integer|min:-100000|max:100000',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $kind = $request->input('kind');
        $income = $kind === 'income';
        $model = $income ? \App\Models\AsScheduleDayIncome::class : AsScheduleDayExpense::class;
        $dateCol = $income ? 'incomeDate' : 'expenseDate';
        $from = $request->input('fromDate');
        $to = $request->input('toDate');
        $sort = $request->input('blockSort');
        $sort = $sort === null || $sort === '' ? null : (int) $sort;

        $rows = $model::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate($dateCol, $from)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();
        if ($rows->isEmpty()) {
            return $this->jsonFail('That day has nothing to move.', 404);
        }

        if ($from !== $to) {
            // The day it lands on may already have rows; the arrivals queue up
            // after them rather than interleaving by an order that was written
            // for a different day.
            $tail = (int) $model::active()
                ->forSchedule($schedule->id)
                ->forVersion($versionId)
                ->whereDate($dateCol, $to)
                ->max('sortOrder');
            foreach ($rows as $row) {
                $row->update([$dateCol => $to, 'sortOrder' => ++$tail]);
            }
        }

        // Every row of the landing day carries the strip's place, the ones
        // that were already there included — a strip is one thing.
        $model::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate($dateCol, $to)
            ->update(['blockSort' => $sort]);

        $freshFor = fn ($date) => $model::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate($dateCol, $date)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();

        $toRows = $freshFor($to);
        $fromRows = $from === $to ? $toRows : $freshFor($from);

        $this->broadcastBoard($schedule, 'reload', [$dateCol => $to], $versionId);

        return $this->jsonOk($from === $to ? 'Moved.' : 'Moved to ' . $to, [
            'kind'      => $kind,
            'fromDate'  => $from,
            'toDate'    => $to,
            'blockSort' => $sort,
            'from'      => $income ? $this->serializeIncomes($fromRows) : $this->serializeExpenses($fromRows),
            'to'        => $income ? $this->serializeIncomes($toRows) : $this->serializeExpenses($toRows),
            'total'     => (float) $toRows->sum('amount'),
        ]);
    }

    /**
     * The order of one day's income entries, as the board now shows them.
     *
     * The twin of reorderDayExpenses, and for the same reason: dragging one
     * row moves every row under it, so the day is renumbered in one call
     * rather than a save per row.
     */
    public function reorderDayIncomes(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'incomeDate' => 'required|date',
            'ids'        => 'required|array|max:200',
            'ids.*'      => 'integer',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $date = $request->input('incomeDate');
        // Only this schedule's, this version's, this day's rows move; an id
        // from anywhere else is simply not found.
        $rows = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('incomeDate', $date)
            ->get()
            ->keyBy('id');

        $order = 0;
        foreach ((array) $request->input('ids', []) as $id) {
            $row = $rows->get((int) $id);
            if ($row) {
                $row->update(['sortOrder' => ++$order]);
            }
        }

        $fresh = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('incomeDate', $date)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();

        $this->broadcastBoard($schedule, 'reload', ['incomeDate' => $date], $versionId);

        return $this->jsonOk('Order saved.', [
            'data'  => $this->serializeIncomes($fresh),
            'total' => (float) $fresh->sum('amount'),
        ]);
    }

    /** Create or update one income entry; pass incomeId to edit. */
    public function saveDayIncome(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('incomeDate'));

        $validator = Validator::make($request->all(), [
            'incomeId'   => 'nullable|integer',
            'incomeDate' => 'required|date',
            'amount'     => 'required|numeric|min:0|max:99999999',
            'title'      => 'nullable|string|max:191',
            'note'       => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $date = $request->input('incomeDate');
        $amount = round((float) $request->input('amount'), 2);
        $title = trim((string) $request->input('title', ''));
        $note = trim((string) $request->input('note', ''));

        $id = $request->input('incomeId');
        if ($id) {
            $income = \App\Models\AsScheduleDayIncome::active()
                ->forSchedule($schedule->id)
                ->where('id', (int) $id)
                ->first();
            if (!$income) {
                return $this->jsonFail('Income entry not found.', 404);
            }
            $income->update([
                'incomeDate' => $date,
                'amount' => $amount,
                'title' => $title !== '' ? $title : null,
                'note' => $note !== '' ? $note : null,
            ]);
        } else {
            $nextOrder = (int) \App\Models\AsScheduleDayIncome::active()
                ->forSchedule($schedule->id)
                ->forVersion($versionId)
                ->whereDate('incomeDate', $date)
                ->max('sortOrder');
            $income = \App\Models\AsScheduleDayIncome::create([
                'croppingScheduleId' => $schedule->id,
                'versionId' => $versionId,
                'incomeDate' => $date,
                'amount' => $amount,
                'title' => $title !== '' ? $title : null,
                'note' => $note !== '' ? $note : null,
                'sortOrder' => $nextOrder + 1,
                'deleteStatus' => 1,
            ]);
        }

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'income', (int) $income->id, $request->input('tags', []));
        }

        $rows = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('incomeDate', $date)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();
        $this->broadcastBoard($schedule, 'reload', ['incomeDate' => $date], $versionId);

        return $this->jsonOk('Income saved.', [
            'data' => $this->serializeIncomes($rows),
            'total' => (float) $rows->sum('amount'),
            'saved' => (int) $income->id,
        ]);
    }

    public function deleteDayIncome(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        $income = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->where('id', (int) $request->input('incomeId'))
            ->first();
        if (!$income) {
            return $this->jsonFail('Income entry not found.', 404);
        }

        $date = $income->incomeDate?->format('Y-m-d');
        $income->update(['deleteStatus' => 0]);

        $rows = \App\Models\AsScheduleDayIncome::active()
            ->forSchedule($schedule->id)
            ->forVersion($this->activeVersionIdFor($schedule->id))
            ->whereDate('incomeDate', $date)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();
        $this->broadcastBoard($schedule, 'reload', ['incomeDate' => $date], $this->activeVersionIdFor($schedule->id));

        return $this->jsonOk('Income removed.', [
            'data' => $this->serializeIncomes($rows),
            'total' => (float) $rows->sum('amount'),
        ]);
    }

    private function serializeIncomes($rows): array
    {
        return $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'amount' => (float) $r->amount,
            'title' => $r->title,
            'note' => $r->note,
            'date' => $r->incomeDate?->format('Y-m-d'),
            'blockSort' => $r->blockSort === null ? null : (int) $r->blockSort,
        ])->all();
    }

    public function listDayExpenses(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));

        $validator = Validator::make($request->all(), [
            'expenseDate' => 'required|date',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        $rows = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('expenseDate', $request->input('expenseDate'))
            ->orderBy('sortOrder', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->pipe(fn ($c) => \App\Support\WorkerDays::keepForViewer($c, (int) $schedule->id, 'expenseDate'));

        return $this->jsonOk('Expenses loaded.', [
            'data'  => $this->serializeExpenses($rows),
            'total' => (float) $rows->sum('amount'),
        ]);
    }

    /**
     * The order of one day's extra expenses, as the board now shows them.
     *
     * A whole day in one call rather than a save per row: dragging one row
     * moves every row below it, and five saves for one gesture is five
     * chances to end up with an order nobody asked for.
     */
    public function reorderDayExpenses(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $validator = Validator::make($request->all(), [
            'expenseDate' => 'required|date',
            'ids'         => 'required|array|max:200',
            'ids.*'       => 'integer',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $date = $request->input('expenseDate');
        // Only rows that are actually this schedule's, this version's and this
        // day's move — an id from somewhere else is simply not found.
        $rows = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('expenseDate', $date)
            ->get()
            ->keyBy('id');

        $order = 0;
        foreach ((array) $request->input('ids', []) as $id) {
            $row = $rows->get((int) $id);
            if ($row) {
                $row->update(['sortOrder' => ++$order]);
            }
        }

        $fresh = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('expenseDate', $date)
            ->orderBy('sortOrder')->orderBy('id')
            ->get();

        // The board is redrawn from this, so it is the same shape every other
        // expense answer hands back.
        $this->broadcastBoard($schedule, 'reload', ['expenseDate' => $date], $versionId);

        return $this->jsonOk('Order saved.', [
            'data'  => $this->serializeExpenses($fresh),
            'total' => (float) $fresh->sum('amount'),
        ]);
    }

    /**
     * Create or update one extra expense (amount + note) for a date. Pass an
     * `expenseId` to edit an existing row, omit it to add a new one.
     */
    public function saveDayExpense(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $request->input('expenseDate'));

        $validator = Validator::make($request->all(), [
            'expenseId'   => 'nullable|integer',
            'expenseDate' => 'required|date',
            'amount'      => 'required|numeric|min:0|max:99999999',
            'note'        => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $validator->errors()]);
        }

        $versionId = $this->activeVersionIdFor($schedule->id);
        if (!$versionId) {
            return $this->jsonFail('This season has no active plan version.', 422);
        }

        $expenseDate = $request->input('expenseDate');
        $amount = round((float) $request->input('amount'), 2);
        $note   = trim((string) $request->input('note', ''));

        $expenseId = $request->input('expenseId');
        if ($expenseId) {
            $expense = AsScheduleDayExpense::active()
                ->forSchedule($schedule->id)
                ->where('id', (int) $expenseId)
                ->first();
            if (!$expense) {
                return $this->jsonFail('Expense not found.', 404);
            }
            $expense->update([
                'expenseDate' => $expenseDate,
                'amount'      => $amount,
                'note'        => $note !== '' ? $note : null,
            ]);
        } else {
            $nextOrder = (int) AsScheduleDayExpense::active()
                ->forSchedule($schedule->id)
                ->forVersion($versionId)
                ->whereDate('expenseDate', $expenseDate)
                ->max('sortOrder');
            $expense = AsScheduleDayExpense::create([
                'croppingScheduleId' => $schedule->id,
                'versionId'          => $versionId,
                'expenseDate'        => $expenseDate,
                'amount'             => $amount,
                'note'               => $note !== '' ? $note : null,
                'sortOrder'          => $nextOrder + 1,
                'deleteStatus'       => 1,
            ]);
        }

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'expense', (int) $expense->id, $request->input('tags', []));
        }

        // Return the whole day's list + total so the UI can re-render cleanly.
        $rows = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('expenseDate', $expenseDate)
            ->orderBy('sortOrder', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        // Money on a day moves the day's header pill, so it has to travel like
        // the income twin below already does.
        $this->broadcastBoard($schedule, 'reload', ['expenseDate' => $expenseDate], $versionId);

        return $this->jsonOk($expenseId ? 'Expense updated.' : 'Expense added.', [
            'data'  => $this->serializeExpenses($rows),
            'total' => (float) $rows->sum('amount'),
        ]);
    }

    /**
     * Soft-delete one extra expense and return the remaining day list + total.
     */
    public function deleteDayExpense(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);

        $expenseId = (int) $request->input('expenseId');
        $expense = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->where('id', $expenseId)
            ->first();
        if (!$expense) {
            return $this->jsonFail('Expense not found.', 404);
        }

        $expenseDate = $expense->expenseDate->format('Y-m-d');
        $versionId = $expense->versionId;
        $expense->update(['deleteStatus' => 0]);

        $rows = AsScheduleDayExpense::active()
            ->forSchedule($schedule->id)
            ->forVersion($versionId)
            ->whereDate('expenseDate', $expenseDate)
            ->orderBy('sortOrder', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $this->broadcastBoard($schedule, 'reload', ['expenseDate' => $expenseDate], $versionId);

        return $this->jsonOk('Expense deleted.', [
            'data'  => $this->serializeExpenses($rows),
            'total' => (float) $rows->sum('amount'),
        ]);
    }

    private function serializeExpenses($rows): array
    {
        return $rows->map(fn ($e) => [
            'id'          => $e->id,
            'expenseDate' => $e->expenseDate->format('Y-m-d'),
            'amount'      => (float) $e->amount,
            'note'        => $e->note,
            'blockSort'   => $e->blockSort === null ? null : (int) $e->blockSort,
        ])->values()->all();
    }

    /**
     * Resolve the active version id for a schedule, falling back to whichever
     * version exists (preferring Original) if no row is flagged isActive.
     */
    /**
     * A day's ceiling. Less a business rule than a floor under the board: the
     * day header, its counts and the per-day layouts are built for a number of
     * activities a person can actually read, and a runaway import or a stuck
     * duplicate button should hit a wall rather than produce a day nobody can
     * use. Two digits is also what the header reserves room for.
     */
    private const MAX_ACTIVITIES_PER_DATE = 99;

    /**
     * How many activities that day already carries, counted the way the board
     * counts them: same schedule, same version, not a draft. `$ignoreId` skips
     * the row being moved, so re-saving an activity onto its own date is never
     * blocked by itself.
     */
    private function activitiesOnDate(int $scheduleId, ?int $versionId, ?string $date, ?int $ignoreId = null): int
    {
        if (! $date) {
            return 0;
        }

        $query = AsScheduleActivity::active()
            ->where('croppingScheduleId', $scheduleId)
            ->whereDate('targetDate', $date)
            ->where(function ($w) {
                $w->where('isDraft', 0)->orWhereNull('isDraft');
            });

        if ($versionId) {
            $query->where('versionId', $versionId);
        }
        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        return (int) $query->count();
    }

    /** The message a full day gets, or null when there is still room. */
    private function dateFullMessage(int $scheduleId, ?int $versionId, ?string $date, ?int $ignoreId = null): ?string
    {
        if (! $date || $this->activitiesOnDate($scheduleId, $versionId, $date, $ignoreId) < self::MAX_ACTIVITIES_PER_DATE) {
            return null;
        }

        return 'That day already has ' . self::MAX_ACTIVITIES_PER_DATE
            . ' activities, the most one day can hold. Move some to another day first.';
    }

    private function activeVersionIdFor(int $scheduleId): ?int
    {
        $active = AsScheduleActivityVersion::active()
            ->forSchedule($scheduleId)
            ->where('isActive', 1)
            ->orderBy('id', 'asc')
            ->first();
        if ($active) return (int) $active->id;

        $fallback = AsScheduleActivityVersion::active()
            ->forSchedule($scheduleId)
            ->orderBy('isOriginal', 'desc')
            ->orderBy('id', 'asc')
            ->first();
        if ($fallback) return (int) $fallback->id;

        // Self-heal: schedules must always carry an Original version, otherwise
        // the version-scoped relations (activities/drafts/notes/markers) can
        // never see their rows. Create it on first use.
        $original = AsScheduleActivityVersion::create([
            'croppingScheduleId' => $scheduleId,
            'versionName' => 'Original',
            'isOriginal' => 1,
            'isActive' => 1,
            'versionOrder' => 0,
            'deleteStatus' => 1,
        ]);

        return (int) $original->id;
    }
}
