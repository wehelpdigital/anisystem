<?php

namespace App\Support;

use App\Models\AsInventoryItem;
use App\Models\AsInventoryMove;
use Illuminate\Support\Collection;

/**
 * The stock lines the season board draws under its days.
 *
 * One reading for both times the board asks: when the page opens, and again
 * after any stock change. They were two, and the second was the Logs tab's
 * list, which stops at the 120 latest lines: on a season planned to April
 * with 720 of them, moving one group emptied every day before March
 * (the owner, 2026-12-22: "it dissappeared"). So there is no limit here.
 *
 * Only the hand's moves and the purchases: an activity's own use shows on its
 * card, and the line that says an item joined the list is not stock. A worker
 * is never sent a day kept from them (WorkerDays) or a price (MoneyView).
 */
class DayStock
{
    /** @return Collection<string, Collection<int, array<string, mixed>>> date => lines, oldest first */
    public static function forBoard(int $scheduleId): Collection
    {
        $moneyHidden = MoneyView::hidden();
        $items = AsInventoryItem::where('croppingScheduleId', $scheduleId)->get()->keyBy('id');
        $moves = AsInventoryMove::where('croppingScheduleId', $scheduleId)
            ->where('deleteStatus', 1)
            ->whereNotNull('happenedOn')
            ->whereIn('reason', [AsInventoryMove::IN, AsInventoryMove::OUT, AsInventoryMove::OPEN, AsInventoryMove::ADJUST])
            ->orderBy('id')->get();

        return WorkerDays::keepForViewer($moves, $scheduleId, 'happenedOn')
            ->groupBy(fn ($m) => $m->happenedOn->format('Y-m-d'))
            ->map(fn ($day) => $day->map(function ($m) use ($items, $moneyHidden) {
                $item = $items->get($m->itemId);

                return [
                    'id' => $m->id,
                    // What a drag or an edit needs to route the act.
                    'reason' => $m->reason,
                    'itemId' => $m->itemId,
                    // A purchase declared on an activity is costed by that
                    // activity's own line; the day's cash must not count it twice.
                    'activityId' => $m->activityId,
                    'amount' => $moneyHidden ? 0 : $m->cost($item),
                    'qty' => abs((float) $m->delta),
                    'enteredQty' => $m->enteredQty !== null ? (float) $m->enteredQty : null,
                    'enteredUnit' => $m->enteredUnit,
                    'boardSort' => $m->boardSort,
                    'name' => $item->name ?? 'Removed item',
                    'icon' => $item?->icon() ?? '📦',
                    'isIn' => $m->isIn(),
                    'says' => $item ? $item->say(abs((float) $m->delta)) : (string) abs((float) $m->delta),
                    'reasonLabel' => $m->reasonLabel(),
                    'typedSays' => ($m->enteredQty !== null && $m->enteredUnit)
                        ? AsInventoryItem::trim((float) $m->enteredQty) . ' ' . AsInventoryItem::unitSays($m->enteredUnit, abs((float) $m->enteredQty) == 1.0)
                        : null,
                    'note' => $moneyHidden ? MoneyView::blankNote($m->note) : $m->note,
                ];
            })->values());
    }
}
