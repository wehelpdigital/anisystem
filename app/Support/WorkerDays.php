<?php

namespace App\Support;

use App\Models\AsCroppingSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Days of a season kept from the workers while they are still being planned.
 *
 * The owner, 2026-12-21: "for each date, have an easy toggle switch to show or
 * hide the day activities or everything by all workers so that you can easily
 * show only days that are complete in planning and hide those are not yet
 * done", and for Corn 2027 "hide to workers from January 30 onwards".
 *
 * A hidden day is not SENT to a worker, the way MoneyView keeps money: the
 * board, its lists and its live updates are handed the season without it, and
 * what a worker reads on a hidden day is "Still being planned". The owner's
 * own board is unchanged apart from the switch on every day. The same days are
 * also left out of what reaches workers outside a login: the daily email to
 * the roster and the public share pages (whose link the workers are given).
 *
 * The rule (table as_schedule_worker_days): a 'day' row is that day's own
 * answer and always wins; otherwise a day on or after the season's 'from'
 * date is hidden; otherwise workers see it.
 */
class WorkerDays
{
    /** @var array<int, array{from: ?string, days: array<string, bool>}> */
    private static array $plans = [];

    /** 'Y-m-d' for whatever a model keeps a date as, or null for no date. */
    public static function key($date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }
        $s = substr((string) $date, 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
    }

    /** The season's rows, read once a request. */
    public static function plan(int $scheduleId): array
    {
        if (isset(self::$plans[$scheduleId])) {
            return self::$plans[$scheduleId];
        }
        $plan = ['from' => null, 'days' => []];
        try {
            foreach (DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)->get() as $r) {
                $k = self::key($r->dayDate);
                if (! $k) {
                    continue;
                }
                if ($r->kind === 'from') {
                    $plan['from'] = $k;
                } else {
                    $plan['days'][$k] = (bool) $r->hidden;
                }
            }
        } catch (\Throwable $e) {
            // Before the migration has run there is nothing hidden.
        }

        return self::$plans[$scheduleId] = $plan;
    }

    public static function forget(int $scheduleId): void
    {
        unset(self::$plans[$scheduleId]);
    }

    /** Is this day kept from the workers? */
    public static function isHidden(int $scheduleId, $date): bool
    {
        $k = self::key($date);
        if (! $k) {
            return false;
        }
        $plan = self::plan($scheduleId);
        if (array_key_exists($k, $plan['days'])) {
            return $plan['days'][$k];
        }

        return $plan['from'] !== null && $k >= $plan['from'];
    }

    /** Does the rule apply to whoever is asking? Only a worker standing in the farm. */
    public static function appliesToViewer(): bool
    {
        return WorkerContext::inWorkerContext();
    }

    /** Hidden from whoever is asking. */
    public static function hiddenForViewer(int $scheduleId, $date): bool
    {
        return self::appliesToViewer() && self::isHidden($scheduleId, $date);
    }

    public static function anyHidden(int $scheduleId): bool
    {
        $plan = self::plan($scheduleId);

        return $plan['from'] !== null || in_array(true, $plan['days'], true);
    }

    /**
     * Drop the items that sit on hidden days.
     *
     * @param  callable|string  $dateOf  a column name or fn ($item) => date
     */
    public static function keep(Collection $items, int $scheduleId, $dateOf): Collection
    {
        if (! self::anyHidden($scheduleId)) {
            return $items;
        }
        $get = is_callable($dateOf) ? $dateOf : fn ($i) => data_get($i, $dateOf);

        return $items->reject(fn ($i) => self::isHidden($scheduleId, $get($i)))->values();
    }

    /** keep(), but only for a worker. */
    public static function keepForViewer(Collection $items, int $scheduleId, $dateOf): Collection
    {
        return self::appliesToViewer() ? self::keep($items, $scheduleId, $dateOf) : $items;
    }

    /**
     * The season's loaded day relations without the hidden days, for a worker.
     * Model of MoneyView::blankSchedule: done in memory before anything reads it.
     *
     * @param  bool  $always  whoever is asking: the public share page and the
     *                        printed worker briefing, which are made for workers
     */
    public static function trimSchedule(AsCroppingSchedule $schedule, bool $always = false): void
    {
        if ((! $always && ! self::appliesToViewer()) || ! self::anyHidden((int) $schedule->id)) {
            return;
        }
        $sid = (int) $schedule->id;
        foreach ([
            'activities' => 'targetDate',
            'dateNotes' => 'noteDate',
            'dayExpenses' => 'expenseDate',
            'dayIncomes' => 'incomeDate',
            'progressMarkers' => 'markerDate',
        ] as $rel => $col) {
            if ($schedule->relationLoaded($rel)) {
                $schedule->setRelation($rel, self::keep($schedule->getRelation($rel), $sid, $col));
            }
        }
    }

    /** The same for a list keyed by 'Y-m-d'. */
    public static function trimByDate($byDate, int $scheduleId, bool $always = false)
    {
        if ((! $always && ! self::appliesToViewer()) || ! self::anyHidden($scheduleId)) {
            return $byDate;
        }
        foreach ($byDate instanceof Collection ? $byDate->keys()->all() : array_keys($byDate) as $k) {
            if (self::isHidden($scheduleId, $k)) {
                unset($byDate[$k]);
            }
        }

        return $byDate;
    }

    /** What the board needs to draw the switches (owner) or the "being planned" days (worker). */
    public static function payload(int $scheduleId): array
    {
        $plan = self::plan($scheduleId);

        return ['from' => $plan['from'], 'days' => array_map(fn ($h) => $h ? 1 : 0, $plan['days'])];
    }

    /** A worker may not put anything on a day they cannot see. */
    public static function refuseHidden(int $scheduleId, $date): void
    {
        if (self::hiddenForViewer($scheduleId, $date)) {
            abort(response()->json([
                'success' => false,
                'message' => 'That day is still being planned. Pick a day you can see on the board.',
            ], 422));
        }
    }

    /* ------------------------------------------------------------ writes */

    /** One day shown or hidden. A row is kept only where it differs from the 'from' line. */
    public static function set(int $scheduleId, string $date, bool $hidden, ?int $by): void
    {
        $k = self::key($date);
        if (! $k) {
            return;
        }
        $plan = self::plan($scheduleId);
        $byDefault = $plan['from'] !== null && $k >= $plan['from'];
        $q = DB::table('as_schedule_worker_days')
            ->where('croppingScheduleId', $scheduleId)->where('kind', 'day')->where('dayDate', $k);
        if ($hidden === $byDefault) {
            $q->delete();
        } elseif ($q->exists()) {
            $q->update(['hidden' => $hidden, 'byUserId' => $by, 'updated_at' => now()]);
        } else {
            DB::table('as_schedule_worker_days')->insert([
                'croppingScheduleId' => $scheduleId, 'kind' => 'day', 'dayDate' => $k,
                'hidden' => $hidden, 'byUserId' => $by, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        self::forget($scheduleId);
    }

    /**
     * Hide every day from $date on (null takes the line away). The days on or
     * after it lose their own answers, so "from here on" means every one of them.
     */
    public static function hideFrom(int $scheduleId, ?string $date, ?int $by): void
    {
        $k = self::key($date);
        DB::transaction(function () use ($scheduleId, $k, $by) {
            DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)->where('kind', 'from')->delete();
            if ($k) {
                DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)
                    ->where('kind', 'day')->where('dayDate', '>=', $k)->delete();
                DB::table('as_schedule_worker_days')->insert([
                    'croppingScheduleId' => $scheduleId, 'kind' => 'from', 'dayDate' => $k,
                    'hidden' => true, 'byUserId' => $by, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        self::forget($scheduleId);
    }

    /**
     * The plan is ready up to $date: every day until then is shown, and the
     * 'from' line, if it stood on or before it, moves to the day after.
     */
    public static function showUpTo(int $scheduleId, string $date, ?int $by): void
    {
        $k = self::key($date);
        if (! $k) {
            return;
        }
        $from = self::plan($scheduleId)['from'];
        DB::transaction(function () use ($scheduleId, $k, $from, $by) {
            DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)
                ->where('kind', 'day')->where('dayDate', '<=', $k)->delete();
            if ($from !== null && $from <= $k) {
                DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)->where('kind', 'from')
                    ->update(['dayDate' => \Illuminate\Support\Carbon::parse($k)->addDay()->format('Y-m-d'), 'byUserId' => $by, 'updated_at' => now()]);
            }
        });
        self::forget($scheduleId);
    }

    /** Every day back in front of the workers. */
    public static function showAll(int $scheduleId): void
    {
        DB::table('as_schedule_worker_days')->where('croppingScheduleId', $scheduleId)->delete();
        self::forget($scheduleId);
    }
}
