<?php

namespace App\Http\Controllers\Manager;

use App\Models\AsInventoryItem;
use App\Models\AsInventoryMove;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What the farm has, what it had, and where it went.
 *
 * Three views of one ledger, which is why they are three tabs and not three
 * pages: Management is the shelf you keep, Logs is every change in order, and
 * Totals is what is left. A farmer standing in the shed asks all three within
 * a minute of each other.
 */
class InventoryController extends BaseScheduleController
{
    public function __construct(private readonly InventoryService $stock)
    {
    }

    /** Module page: GET /app/sm-inventory?id={scheduleId} */
    public function page(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));

        if (\App\Support\Mobile\Mobile::on($request)) {
            return \App\Support\Mobile\MobileScreens::inventory($schedule, $this->shelf($schedule));
        }

        $items = AsInventoryItem::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->orderBy('name')->get();
        $onHand = $this->stock->onHandFor($schedule->id);

        return view('sm.inventory', [
            'schedule' => $schedule,
            'items' => $items,
            'onHand' => $onHand,
            'moves' => $this->recentMoves($schedule->id),
        ]);
    }

    /** The log, newest first, with the item each line belongs to. */
    private function recentMoves(int $scheduleId, int $limit = 120)
    {
        $moves = AsInventoryMove::where('croppingScheduleId', $scheduleId)
            ->where('deleteStatus', 1)
            ->orderByDesc('happenedOn')->orderByDesc('id')
            ->limit($limit)->get();
        // The log names the task a thing was bought for, so a day kept from the workers keeps its lines (WorkerDays).
        // What is on hand is counted from every move and does not change.
        $moves = \App\Support\WorkerDays::keepForViewer($moves, $scheduleId, 'happenedOn');

        $items = AsInventoryItem::whereIn('id', $moves->pluck('itemId')->unique()->all() ?: [0])
            ->get()->keyBy('id');
        foreach ($moves as $m) {
            $m->setRelation('item', $items->get($m->itemId));
        }

        return $moves;
    }

    /** Everything the module and the pickers need, as JSON. */
    public function listAll(Request $request)
    {
        $schedule = $this->schedule($request->query('id'));

        // The season board after a stock change: every day's lines, and nothing it does not draw (DayStock).
        if ($request->boolean('days')) {
            return $this->jsonOk('ok', ['data' => ['days' => (object) \App\Support\DayStock::forBoard((int) $schedule->id)->all()]]);
        }

        return $this->jsonOk('ok', ['data' => $this->shelf($schedule)]);
    }

    /** The items, the log, the prices and the season's past: what the browser and the app both draw. */
    private function shelf($schedule): array
    {
        /* The season's past, for the Start question. A first count on a board
         * with ticked activities has to ask WHEN counting begins — and "from
         * the beginning" needs to know where the beginning is. */
        $done = \App\Models\AsScheduleActivity::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->where('isDone', 1)->count();
        $first = \App\Models\AsScheduleActivity::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->whereNotNull('targetDate')
            ->min('targetDate');

        return [
            'items' => $this->itemsPayload($schedule->id, $this->promisedFor($schedule)),
            'moves' => $this->movesPayload($schedule->id),
            'pricing' => $this->pricingPayload($schedule->id),
            'doneActivities' => $done,
            'firstActivityDate' => $first ? substr((string) $first, 0, 10) : null,
        ];
    }

    /**
     * THE BATCHES, PER ITEM: what came in, when, and at what price.
     *
     * Every stock-in (a delivery, an opening count, a purchase declared on
     * an activity) is a batch, and a batch keeps its own price -- a bag
     * bought dear in June sits beside one bought cheap in May. This is
     * what the Pricing tab draws: each item's batches with their prices,
     * the average paid across the priced ones, and what is on hand is
     * worth at that average (the owner's ask, 2026-09-16: a way to fix the
     * price of each batch, laid out to be understood).
     *
     * @return array<int, array<string, mixed>>  keyed by item id
     */
    private function pricingPayload(int $scheduleId): array
    {
        $items = AsInventoryItem::where('croppingScheduleId', $scheduleId)
            ->where('deleteStatus', 1)->get()->keyBy('id');
        $onHand = $this->stock->onHandFor($scheduleId);
        $ins = AsInventoryMove::where('croppingScheduleId', $scheduleId)
            ->where('deleteStatus', 1)
            ->whereIn('reason', [AsInventoryMove::IN, AsInventoryMove::OPEN])
            ->where('delta', '>', 0)
            ->orderBy('happenedOn')->orderBy('id')
            ->get()->groupBy('itemId');

        $out = [];
        foreach ($items as $item) {
            $batches = [];
            $pricedQty = 0.0;
            $pricedSum = 0.0;
            foreach ($ins->get($item->id, collect()) as $m) {
                $own = $m->unitPrice !== null ? (float) $m->unitPrice : null;
                $price = $own ?? ($item->unitPrice !== null ? (float) $item->unitPrice : null);
                $qty = (float) $m->delta;
                if ($price !== null && $price > 0) {
                    $pricedQty += $qty;
                    $pricedSum += $qty * $price;
                }
                $batches[] = [
                    'id' => $m->id,
                    'reason' => $m->reason,
                    'reasonLabel' => $m->reasonLabel(),
                    'on' => $m->happenedOn?->format('Y-m-d'),
                    'onSays' => $m->happenedOn?->format('M j, Y'),
                    'qty' => $qty,
                    'says' => $item->say($qty),
                    // The batch's own price, and the price it is read at
                    // (its own, or the item's standing price when it has none).
                    'ownPrice' => $own,
                    'price' => $price,
                    'usesStanding' => $own === null && $price !== null,
                    'amount' => $price !== null ? round($qty * $price, 2) : null,
                    'note' => $m->note,
                    // A purchase declared on an activity is priced on the
                    // activity's line; the book only mirrors it.
                    'activityId' => $m->activityId,
                    'typedSays' => ($m->enteredQty !== null && $m->enteredUnit)
                        ? AsInventoryItem::trim((float) $m->enteredQty) . ' ' . AsInventoryItem::unitSays($m->enteredUnit, abs((float) $m->enteredQty) == 1.0)
                        : null,
                ];
            }
            $have = (float) ($onHand[$item->id] ?? 0.0);
            $avg = $pricedQty > 0 ? round($pricedSum / $pricedQty, 2) : null;
            // Worth from the exact average, not the one rounded for display.
            $worth = $pricedQty > 0 && $have > 0 ? round($have * ($pricedSum / $pricedQty), 2) : null;
            $out[$item->id] = [
                'itemId' => $item->id,
                'standing' => $item->unitPrice !== null ? (float) $item->unitPrice : null,
                'batches' => array_reverse($batches),   // newest first, the way a shelf is read
                'batchCount' => count($batches),
                'unpriced' => count(array_filter($batches, fn ($b) => $b['price'] === null)),
                'average' => $avg,
                'spent' => round($pricedSum, 2),
                'onHand' => $have,
                'worth' => $worth,
            ];
        }

        return $out;
    }

    /**
     * Price one batch -- a stock-in or an opening count -- after the fact.
     * Per book unit, the way every price on a move is kept. A purchase an
     * activity declared is refused: its price lives on the activity's line
     * and is edited there, or the two would disagree.
     */
    public function priceBatch(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'unitPrice' => 'nullable|numeric|min:0|max:99999999',
        ]);
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }
        $move = AsInventoryMove::where('croppingScheduleId', $schedule->id)
            ->where('id', (int) $request->input('id'))
            ->where('deleteStatus', 1)->first();
        if (! $move) {
            return $this->jsonFail('That batch is gone already.', 404);
        }
        if (! in_array($move->reason, [AsInventoryMove::IN, AsInventoryMove::OPEN], true)) {
            return $this->jsonFail('Only stock that came in has a price.', 422);
        }
        if ($move->activityId) {
            return $this->jsonFail('This batch was bought on an activity. Change the price on that activity\'s material line.', 422);
        }
        $price = $request->filled('unitPrice') ? round((float) $request->input('unitPrice'), 2) : null;
        /* The note said the price too ("Bought at ₱1,350.00 each") so every
         * log renderer could say it; it follows the fix or is dropped. */
        $note = (string) ($move->note ?? '');
        $note = trim(preg_replace('/\s*·?\s*Bought at [^\d\s]{0,3}[\d,\.]+ each/u', '', $note), " ·");
        if ($price !== null) {
            $said = 'Bought at ' . \App\Support\Region::symbol() . number_format($price, 2) . ' each';
            $note = $note === '' ? $said : $note . ' · ' . $said;
        }
        $move->update(['unitPrice' => $price, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null]);
        $item = AsInventoryItem::find($move->itemId);

        return $this->jsonOk(
            $price !== null
                ? 'Priced: ' . ($item ? $item->say((float) $move->delta) : 'this batch') . ' at ' . \App\Support\Region::symbol() . number_format($price, 2) . ' per ' . ($item ? AsInventoryItem::unitSays($item->unit, true) : 'unit') . '.'
                : 'Price cleared. This batch now uses the item\'s usual price.',
            ['data' => ['pricing' => $this->pricingPayload($schedule->id)]]
        );
    }

    /**
     * What unticked activities already claim from each item, per activity,
     * in the ITEM's unit — so a picker can say "there are 70 bags, but 50
     * are spoken for". New-buy lines are left out: their spend is covered
     * by their own delivery, already in the book.
     *
     * @return array<int, array<int, float>>  [itemId => [activityId => qty]]
     */
    private function promisedFor($schedule): array
    {
        $undone = $schedule->activities()->where('isDone', 0)->pluck('as_schedule_activities.id');
        if ($undone->isEmpty()) {
            return [];
        }
        $lines = \App\Models\AsScheduleActivityItem::whereIn('activityId', $undone)
            ->where('deleteStatus', 1)
            ->whereNotNull('inventoryItemId')
            ->where('newBuy', 0)
            ->get(['activityId', 'inventoryItemId', 'quantity', 'unitOfMeasure']);
        $items = AsInventoryItem::where('croppingScheduleId', $schedule->id)
            ->where('deleteStatus', 1)->get()->keyBy('id');

        $by = [];
        foreach ($lines as $l) {
            $item = $items->get((int) $l->inventoryItemId);
            $qty = (float) $l->quantity;
            if (! $item || $qty <= 0) {
                continue;
            }
            // Same arithmetic the spend will do when the tick lands.
            $fromKey = AsInventoryItem::unitKeyFromWords($l->unitOfMeasure);
            if ($fromKey !== null) {
                $converted = AsInventoryItem::convert($qty, $fromKey, $item->unit);
                if ($converted !== null) {
                    $qty = round($converted, 3);
                }
            }
            $by[$item->id][$l->activityId] = round(($by[$item->id][$l->activityId] ?? 0) + $qty, 3);
        }

        return $by;
    }

    private function itemsPayload(int $scheduleId, array $promised = []): array
    {
        $onHand = $this->stock->onHandFor($scheduleId);

        return AsInventoryItem::where('croppingScheduleId', $scheduleId)
            ->where('deleteStatus', 1)->orderBy('name')->get()
            ->map(function ($i) use ($onHand, $promised) {
                $have = $onHand[$i->id] ?? 0.0;

                return [
                    'id' => $i->id,
                    'name' => $i->name,
                    'kind' => $i->kind,
                    'kindLabel' => $i->kindLabel(),
                    'icon' => $i->icon(),
                    'unit' => $i->unit,
                    // Said here, not worked out there: the browser prints the
                    // unit in four places and none of them should own a second
                    // copy of the vocabulary.
                    'unitLabel' => $i->unitLabel(),
                    'unitOne' => AsInventoryItem::unitSays($i->unit, true),
                    // The units a move may be typed in: this one's dimension,
                    // this one first. One entry means no picker to draw.
                    'kin' => AsInventoryItem::kin($i->unit),
                    // The same kin with its words, for pickers that store
                    // words: the label round-trips through unitKeyFromWords.
                    // toItem: one of THIS unit, in the item's own unit — the
                    // activity sheet uses it to restate the shed's price per
                    // whatever unit the line is typed in.
                    'kinSays' => array_map(
                        fn ($k) => [
                            'key' => $k,
                            'says' => AsInventoryItem::unitSays($k, false),
                            'long' => AsInventoryItem::UNITS[$k]['long'] ?? null,
                            'toItem' => AsInventoryItem::convert(1, $k, $i->unit),
                        ],
                        AsInventoryItem::kin($i->unit)
                    ),
                    // What unticked activities already claim, per activity,
                    // in this item's unit — the picker's "spoken for" figure.
                    'promised' => [
                        'total' => round(array_sum($promised[$i->id] ?? []), 3),
                        'by' => (object) ($promised[$i->id] ?? []),
                    ],
                    'lowAt' => $i->lowAt ? (float) $i->lowAt : null,
                    'unitPrice' => $i->unitPrice !== null ? (float) $i->unitPrice : null,
                    'note' => $i->note,
                    'onHand' => $have,
                    // Whether the book has begun — the first stock-in is asked
                    // its Start question only while this is false.
                    // The birth line does not count: an item whose only move
                    // is its own creation has not begun its book, and its
                    // first stock-in still gets the Start question.
                    'hasMoves' => $i->moves()->where('reason', '!=', AsInventoryMove::CREATED)->exists(),
                    'says' => $i->say($have),
                    // Below the line they said to watch for — the shelf marks
                    // it, and so does the picker in the activity sheet.
                    'isLow' => (float) $i->lowAt > 0 && $have <= (float) $i->lowAt,
                ];
            })->values()->all();
    }

    private function movesPayload(int $scheduleId): array
    {
        $moves = $this->recentMoves($scheduleId);

        // Whose hand made each line. Workers with the shed's pen write here
        // too now, so an audit line without a name is only half a record.
        $movers = \App\Models\User::whereIn('id', $moves->pluck('byUserId')->filter()->unique()->all() ?: [0])
            ->get()->mapWithKeys(fn ($u) => [$u->id => trim($u->firstName . ' ' . $u->lastName) ?: $u->email]);

        return $moves->map(fn ($m) => [
            'id' => $m->id,
            'by' => $m->byUserId ? ($movers[$m->byUserId] ?? null) : null,
            'itemId' => $m->itemId,
            'itemName' => $m->item->name ?? 'Removed item',
            'icon' => $m->item?->icon() ?? '📦',
            'unit' => $m->item ? $m->item->unitLabel() : '',
            'delta' => (float) $m->delta,
            'before' => (float) $m->qtyBefore,
            'after' => (float) $m->qtyAfter,
            'saysBefore' => $m->item ? $m->item->say((float) $m->qtyBefore) : (string) $m->qtyBefore,
            'saysAfter' => $m->item ? $m->item->say((float) $m->qtyAfter) : (string) $m->qtyAfter,
            'saysDelta' => $m->item ? $m->item->say(abs((float) $m->delta)) : (string) abs((float) $m->delta),
            'isIn' => $m->isIn(),
            'reason' => $m->reason,
            'reasonLabel' => $m->reasonLabel(),
            'reasonIcon' => $m->reasonIcon(),
            'activityId' => $m->activityId,
            'on' => $m->happenedOn?->format('Y-m-d'),
            'onSays' => $m->happenedOn?->format('M j, Y'),
            'note' => $m->note,
            // "typed as 20 kg" — only when the hand's unit was not the book's.
            'typedSays' => ($m->enteredQty !== null && $m->enteredUnit)
                ? AsInventoryItem::trim((float) $m->enteredQty) . ' ' . AsInventoryItem::unitSays($m->enteredUnit, abs((float) $m->enteredQty) == 1.0)
                : null,
            // The raw typed figures too, so an edit form opens showing what
            // the hand wrote rather than the book's conversion of it.
            'enteredQty' => $m->enteredQty !== null ? (float) $m->enteredQty : null,
            'enteredUnit' => $m->enteredUnit,
            'boardSort' => $m->boardSort,
            // What the line cost the farm, for the day's cash on the board.
            'amount' => $m->cost($m->item),
        ])->values()->all();
    }

    public function store(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), $this->rules());
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }

        $item = AsInventoryItem::create($this->fields($request) + [
            'croppingScheduleId' => $schedule->id,
            'deleteStatus' => 1,
        ]);
        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'item', (int) $item->id, $request->input('tags', []));
        }

        /* An opening count is part of adding the thing, not a second errand.
         * Nobody adds Urea to a list in order to say they have none of it. */
        /* The birth certificate. Without it the log's first line was stock
         * arriving from nowhere; with it the book starts where the shed did.
         * delta 0 on purpose — joining the list is not stock — and written
         * directly because move() rightly refuses a move of nothing. */
        /* Dated to the chosen counting start when one was given — the birth
         * line is the start marker for a book that opens with no stock. */
        $countFrom = $request->input('countFrom');
        AsInventoryMove::create([
            'croppingScheduleId' => $schedule->id,
            'itemId' => $item->id,
            'delta' => 0,
            'qtyBefore' => 0,
            'qtyAfter' => 0,
            'reason' => AsInventoryMove::CREATED,
            'happenedOn' => $countFrom ?: now('Asia/Manila')->toDateString(),
            'byUserId' => \Illuminate\Support\Facades\Auth::id(),
            'deleteStatus' => 1,
        ]);

        $opening = (float) $request->input('opening', 0);
        if ($opening <= 0 && $countFrom) {
            /* No stock, but a start: the season's done activities that name
             * this item come off the count from that day. The balance can run
             * honestly negative — the farm used what nobody has recorded
             * receiving yet, and a book that hides that is lying politely. */
            $this->stock->startCount($item, 0, $countFrom);
        }
        if ($opening > 0) {
            /* The Start, not just a move: the book begins here. startCount
             * also adopts activity lines that name this item and spends what
             * done activities used from this day forward — a book started
             * mid-season owes the season its past. openingNote is about this
             * arrival and lands on the Start line; `note` stayed on the item. */
            $open = $this->stock->startCount(
                $item,
                $opening,
                // The move sheet says `on`; the item sheet's Start chooser
                // says `countFrom`. Either names the day the count begins.
                $request->input('on') ?: $request->input('countFrom'),
                trim((string) $request->input('openingNote')) ?: null,
            );
            /* The Start carries the price it was bought at, so the day it
             * was counted on knows what that stock cost (the owner's ask,
             * 2026-09-15: an inventory with a price counts in the day). */
            if ($open && $item->unitPrice !== null) {
                $open->update(['unitPrice' => (float) $item->unitPrice]);
            }
        }

        return $this->jsonOk(
            $opening > 0
                ? $item->name . ' added. ' . $item->say($opening) . ' on hand.'
                : 'Added to the inventory.',
            ['data' => $this->oneItem($item->fresh())]
        );
    }

    public function update(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $item = $this->itemOf($schedule->id, $this->queryId($request));
        if (! $item) {
            return $this->jsonFail('Item not found.', 404);
        }
        $v = Validator::make($request->all(), $this->rules());
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }

        /* The unit may change on an edit (the owner's ask, 2026-09-15), and
         * when it does the whole book is re-said in it -- see
         * InventoryService::changeUnit. The price and the low mark are
         * converted there too, so the form's copies of them (unchanged on an
         * edit) must not write the old figures back over the new. */
        $fields = $this->fields($request);
        $was = (string) $item->unit;
        $before = $this->stock->onHand($item->id);
        $change = ['changed' => false, 'converted' => true, 'factor' => 1.0];
        if ($fields['unit'] !== $was) {
            $change = $this->stock->changeUnit($item, $fields['unit']);
            unset($fields['unitPrice'], $fields['lowAt']);
        }
        unset($fields['unit']);
        $item->update($fields);

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'item', (int) $item->id, $request->input('tags', []));
        }

        $item = $item->fresh();
        $message = 'Saved.';
        if ($change['changed']) {
            $message = $change['converted']
                ? 'Saved. The inventory now counts in ' . AsInventoryItem::unitSays($item->unit, false) . ': '
                    . AsInventoryItem::trim($before) . ' ' . AsInventoryItem::unitSays($was, abs($before - 1) < 0.0005)
                    . ' became ' . $item->say($this->stock->onHand($item->id)) . ', and every entry and price changed with it.'
                : 'Saved. Counted in ' . AsInventoryItem::unitSays($item->unit, false) . ' now. '
                    . AsInventoryItem::unitSays($was, false) . ' and ' . AsInventoryItem::unitSays($item->unit, false)
                    . ' cannot be converted, so the numbers stayed the same.';
        }

        return $this->jsonOk($message, ['data' => $this->oneItem($item), 'unitChanged' => $change['changed'], 'converted' => $change['converted']]);
    }

    /**
     * Take an item off the shelf.
     *
     * Its moves are left where they are: the log is a record of what
     * happened, and a season's history should not thin out because somebody
     * stopped stocking something. The log names it "Removed item" if the row
     * is ever read back.
     */
    public function destroy(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $item = $this->itemOf($schedule->id, $this->queryId($request));
        if (! $item) {
            return $this->jsonFail('Item not found.', 404);
        }
        $item->update(['deleteStatus' => 0]);

        return $this->jsonOk('Removed from the inventory.');
    }

    /**
     * Move stock by hand — a delivery, a use, an opening count, a correction.
     *
     * One endpoint for all four because they are one act with a sign on it,
     * and splitting them would mean four places that have to remember to
     * write down what the stock was before.
     */
    public function moveStock(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), [
            'itemId' => 'required|integer',
            'qty' => 'required|numeric|min:0.001|max:9999999',
            // The unit the amount was TYPED in — any unit of the item's
            // dimension. Converted here, because arithmetic about stock is
            // the book's to do, not the browser's.
            'unit' => 'nullable|string|max:20',
            'direction' => 'required|in:in,out',
            'reason' => 'nullable|in:open,in,out,adjust',
            'on' => 'nullable|date',
            'note' => 'nullable|string|max:500',
            // What one unit cost, for a stock-in that is a fresh purchase —
            // dearer bags keep their own price beside the old stock's.
            'unitPrice' => 'nullable|numeric|min:0|max:99999999',
        ]);
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }

        $item = $this->itemOf($schedule->id, (int) $request->input('itemId'));
        if (! $item) {
            return $this->jsonFail('Item not found.', 404);
        }

        $in = $request->input('direction') === 'in';
        $qty = abs((float) $request->input('qty'));

        /* Typed in kilos, counted in bags: convert on the way in. A unit the
         * item's dimension does not contain is refused with the reason said,
         * not silently miscounted. */
        $fromUnit = (string) ($request->input('unit') ?: $item->unit);
        $converted = AsInventoryItem::convert($qty, $fromUnit, $item->unit);
        if ($converted === null) {
            return $this->jsonFail(
                AsInventoryItem::unitSays($fromUnit, false) . ' cannot be counted into '
                    . AsInventoryItem::unitSays($item->unit, false) . '. They measure different things.',
                422
            );
        }
        $qty = round($converted, 3);
        if ($qty < 0.001) {
            return $this->jsonFail('That amount rounds to nothing in ' . AsInventoryItem::unitSays($item->unit, false) . '.', 422);
        }
        $reason = $request->input('reason') ?: ($in ? AsInventoryMove::IN : AsInventoryMove::OUT);

        /* A first count phrased as a move is still the Start. The sheet sends
         * reason=open for an item whose book has not begun; that path runs
         * the whole beginning — adoption, retro-spend — not just one line. */
        // The typed figure rides along whenever it differed from the book's
        // unit — "−0.4 bags" is arithmetic, "typed as 20 kg" is memory.
        $entered = $fromUnit !== $item->unit
            ? ['qty' => abs((float) $request->input('qty')), 'unit' => $fromUnit]
            : null;

        $buyPrice = $in && $request->filled('unitPrice') ? (float) $request->input('unitPrice') : null;
        // Typed per typed unit, kept per book unit (the move's delta is in the book's).
        $buyPrice = \App\Services\InventoryService::pricePerBookUnit($buyPrice, abs((float) $request->input('qty')), $qty);
        /* The price rides in the note too, so every log renderer says it
         * without learning a new field. */
        $note = (string) ($request->input('note') ?? '');
        if ($buyPrice !== null) {
            $said = 'Bought at ' . \App\Support\Region::symbol() . number_format($buyPrice, 2) . ' each';
            $note = $note === '' ? $said : $note . ' · ' . $said;
        }
        $move = $reason === AsInventoryMove::OPEN
            ? $this->stock->startCount($item, $qty, $request->input('on'), $request->input('note'))
            : $this->stock->move(
                $item,
                $in ? $qty : -$qty,
                $reason,
                $request->input('on'),
                $note !== '' ? mb_substr($note, 0, 500) : null,
                null,
                $entered,
                $buyPrice,
            );
        if ($move && $entered && $reason === AsInventoryMove::OPEN) {
            // The Start goes through startCount, which has no entered slot;
            // the row is stamped after the fact rather than widening every
            // signature between here and there.
            $move->update($entered ? ['enteredQty' => $entered['qty'], 'enteredUnit' => $entered['unit']] : []);
        }

        if ($move && $request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'move', (int) $move->id, $request->input('tags', []));
        }

        $have = $this->stock->onHand($item->id);

        return $this->jsonOk(
            ($in ? 'Added to ' : 'Taken from ') . $item->name . '. ' . $item->say($have) . ' left.',
            ['data' => [
                'move' => $move ? $this->movesPayload($schedule->id)[0] ?? null : null,
                'item' => $this->oneItem($item),
            ]]
        );
    }

    /**
     * Move the Start — a different day, a different amount, or both.
     *
     * The old Start and the old retroactive spends are removed and rebuilt
     * from the new answer; hand-typed deliveries and uses survive, because
     * they happened regardless of where the book opens. The ledger's
     * before/after readings are renumbered so the book agrees with itself.
     */
    public function restart(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), [
            'itemId' => 'required|integer',
            // Zero allowed: a book may open with nothing on the shelf.
            'qty' => 'required|numeric|min:0|max:9999999',
            'on' => 'required|date',
        ]);
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }

        $item = $this->itemOf($schedule->id, (int) $request->input('itemId'));
        if (! $item) {
            return $this->jsonFail('Item not found.', 404);
        }

        $this->stock->restart($item, abs((float) $request->input('qty')), $request->input('on'));
        $have = $this->stock->onHand($item->id);

        return $this->jsonOk(
            $item->name . ' now starts on ' . date('M j, Y', strtotime($request->input('on')))
                . '. ' . $item->say($have) . ' on hand after what the season used.',
            ['data' => ['item' => $this->oneItem($item)]]
        );
    }

    /** Undo one hand-typed move. Activity moves are undone by unticking. */
    public function deleteMove(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $move = AsInventoryMove::where('croppingScheduleId', $schedule->id)
            ->where('id', $this->queryId($request))
            ->where('deleteStatus', 1)->first();
        if (! $move) {
            return $this->jsonFail('That entry is gone already.', 404);
        }
        if ($move->reason === AsInventoryMove::ACTIVITY) {
            return $this->jsonFail(
                'This one came from an activity being marked done. Untick the activity to take it back.',
                422
            );
        }
        $move->update(['deleteStatus' => 0]);

        return $this->jsonOk('Entry removed.');
    }

    /**
     * Amend one hand-typed move — amount (typed in any kin unit), day, note.
     * With only `on`, it is a plain re-dating: the board's drag. Activity
     * lines belong to their activity, and the Start keeps its own editor
     * because its date decides what the season retro-spends.
     */
    public function updateMove(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'qty' => 'nullable|numeric|min:0.001|max:9999999',
            'unit' => 'nullable|string|max:20',
            'on' => 'nullable|date',
            'note' => 'nullable|string|max:500',
            'boardSort' => 'nullable|integer',
        ]);
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }

        $move = AsInventoryMove::where('croppingScheduleId', $schedule->id)
            ->where('id', (int) $request->input('id'))
            ->where('deleteStatus', 1)->first();
        if (! $move) {
            return $this->jsonFail('That entry is gone already.', 404);
        }

        /* A drop between the day's cards moves no figure, so the chain
         * stays untouched — which is also why the Start may take a seat
         * here even though its numbers are edited elsewhere. */
        if ($request->has('boardSort') && ! $request->filled('qty') && ! $request->filled('on') && ! $request->has('note')) {
            if (in_array($move->reason, [AsInventoryMove::ACTIVITY, AsInventoryMove::CREATED], true)) {
                return $this->jsonFail('Only entries you typed in can be moved on the board.', 422);
            }
            $move->update(['boardSort' => $request->input('boardSort') === null ? null : (int) $request->input('boardSort')]);

            return $this->jsonOk('Entry placed.');
        }

        if (! in_array($move->reason, [AsInventoryMove::IN, AsInventoryMove::OUT, AsInventoryMove::ADJUST], true)) {
            return $this->jsonFail(
                $move->reason === AsInventoryMove::ACTIVITY
                    ? 'This one came from an activity being marked done. Edit the activity instead.'
                    : 'The starting count is changed in its own editor. Its date decides what the season used.',
                422
            );
        }
        $item = $this->itemOf($schedule->id, (int) $move->itemId);
        if (! $item) {
            return $this->jsonFail('Item not found.', 404);
        }

        $delta = (float) $move->delta;
        $entered = ($move->enteredQty !== null && $move->enteredUnit)
            ? ['qty' => (float) $move->enteredQty, 'unit' => $move->enteredUnit]
            : null;
        if ($request->filled('qty')) {
            $typed = abs((float) $request->input('qty'));
            $fromUnit = (string) ($request->input('unit') ?: $item->unit);
            $converted = AsInventoryItem::convert($typed, $fromUnit, $item->unit);
            if ($converted === null) {
                return $this->jsonFail(
                    AsInventoryItem::unitSays($fromUnit, false) . ' cannot be counted into '
                        . AsInventoryItem::unitSays($item->unit, false) . '. They measure different things.',
                    422
                );
            }
            $qty = round($converted, 3);
            if ($qty < 0.001) {
                return $this->jsonFail('That amount rounds to nothing in ' . AsInventoryItem::unitSays($item->unit, false) . '.', 422);
            }
            // The sign is the line's own: an arrival stays an arrival.
            $delta = $delta < 0 ? -$qty : $qty;
            $entered = $fromUnit !== $item->unit ? ['qty' => $typed, 'unit' => $fromUnit] : null;
        }

        /* A line carried to another day gives its seat up — the number was
         * relative to neighbours it no longer has — unless the drop named a
         * new seat on the new day. */
        $dayChanged = $request->filled('on')
            && substr((string) $request->input('on'), 0, 10) !== $move->happenedOn?->format('Y-m-d');
        $boardSort = $request->has('boardSort')
            ? ($request->input('boardSort') === null ? null : (int) $request->input('boardSort'))
            : ($dayChanged ? null : $move->boardSort);

        $this->stock->amend(
            $move,
            $delta,
            $request->input('on') ?: null,
            $request->has('note') ? (trim((string) $request->input('note')) ?: null) : $move->note,
            $entered,
            $boardSort
        );

        if ($request->has('tags')) {
            \App\Support\ScheduleTags::sync($schedule, 'move', (int) $move->id, $request->input('tags', []));
        }

        return $this->jsonOk('Entry updated. ' . $item->say($this->stock->onHand($item->id)) . ' on hand.');
    }

    /**
     * Several stock lines to one day: the board's group carried whole.
     * items: [{id, boardSort?}], on: the day. An undo sends the old day and
     * the places the lines had.
     */
    public function moveMany(Request $request)
    {
        $schedule = $this->scheduleForShed($request);
        $v = Validator::make($request->all(), [
            'on' => 'required|date',
            'items' => 'required|array|min:1|max:300',
            'items.*.id' => 'required|integer',
            'items.*.boardSort' => 'nullable|integer',
        ]);
        if ($v->fails()) {
            return $this->jsonFail('Please check what you entered.', 422, ['errors' => $v->errors()]);
        }
        $on = \Illuminate\Support\Carbon::parse($request->input('on'))->toDateString();
        \App\Support\WorkerDays::refuseHidden((int) $schedule->id, $on);

        $items = collect($request->input('items'));
        // An activity's own use belongs to the activity, and the line that says an item joined the list has no stock.
        $moves = AsInventoryMove::where('croppingScheduleId', $schedule->id)
            ->whereIn('id', $items->pluck('id')->map(fn ($i) => (int) $i))
            ->whereIn('reason', [AsInventoryMove::IN, AsInventoryMove::OUT, AsInventoryMove::ADJUST, AsInventoryMove::OPEN])
            ->where('deleteStatus', 1)->get();
        if ($moves->isEmpty()) {
            return $this->jsonFail('Those entries are gone already.', 404);
        }
        $this->stock->carry($moves, $on, $items->mapWithKeys(fn ($i) => [(int) $i['id'] => $i['boardSort'] ?? null])->all());

        return $this->jsonOk($moves->count() . ($moves->count() === 1 ? ' stock change' : ' stock changes') . ' moved to ' . date('M j, Y', strtotime($on)) . '.',
            ['data' => ['count' => $moves->count()]]);
    }

    private function itemOf(int $scheduleId, $id): ?AsInventoryItem
    {
        return AsInventoryItem::where('croppingScheduleId', $scheduleId)
            ->where('id', $id)->where('deleteStatus', 1)->first();
    }

    private function oneItem(AsInventoryItem $item): array
    {
        $have = $this->stock->onHand($item->id);

        return [
            'id' => $item->id,
            'name' => $item->name,
            'kind' => $item->kind,
            'kindLabel' => $item->kindLabel(),
            'icon' => $item->icon(),
            'unit' => $item->unit,
            'unitLabel' => $item->unitLabel(),
            'unitOne' => AsInventoryItem::unitSays($item->unit, true),
            'lowAt' => $item->lowAt ? (float) $item->lowAt : null,
            'unitPrice' => $item->unitPrice !== null ? (float) $item->unitPrice : null,
            'note' => $item->note,
            'onHand' => $have,
            'says' => $item->say($have),
            'isLow' => (float) $item->lowAt > 0 && $have <= (float) $item->lowAt,
        ];
    }

    private function fields(Request $request): array
    {
        $kind = $request->input('kind');
        $unit = $request->input('unit');

        $kind = isset(AsInventoryItem::KINDS[$kind]) ? $kind : 'other';

        return [
            'name' => trim((string) $request->input('name')),
            'kind' => $kind,
            /* One unit, and it has to be one this kind is actually offered.
             * A unit the form never showed is a unit somebody typed at the
             * API, and the honest answer to that is the kind's own default
             * rather than a number counted in nothing. */
            'unit' => isset(AsInventoryItem::UNITS[$unit])
                ? $unit
                : (AsInventoryItem::unitsFor($kind)[0] ?? 'kg'),
            'lowAt' => $request->filled('lowAt') ? (float) $request->input('lowAt') : null,
            // What one unit costs, for the expense report this will feed.
            // Optional and per item: the farm buys the same bag at the same
            // price all season.
            'unitPrice' => $request->filled('unitPrice') ? (float) $request->input('unitPrice') : null,
            'note' => $request->filled('note') ? trim((string) $request->input('note')) : null,
        ];
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:150',
            'kind' => 'nullable|string|max:30',
            'unit' => 'nullable|string|max:20',
            'lowAt' => 'nullable|numeric|min:0|max:9999999',
            'unitPrice' => 'nullable|numeric|min:0|max:99999999',
            'note' => 'nullable|string|max:500',
            'opening' => 'nullable|numeric|min:0|max:9999999',
            // The day the opening count was taken. Sent when an item is being
            // created from a day on the board, where the date is already known
            // and is the part people get wrong coming back to it on Friday.
            'on' => 'nullable|date',
            // When counting begins, for an item created with no stock on a
            // board that has a past. The opening's `on` wins when both come.
            'countFrom' => 'nullable|date',
            // About that arrival, not about the thing. See store().
            'openingNote' => 'nullable|string|max:500',
        ];
    }
}
