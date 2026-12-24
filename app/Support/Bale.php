<?php

namespace App\Support;

use App\Models\AsBaleEntry;
use App\Models\AsCroppingSchedule;
use App\Models\AsGlobalWorker;
use App\Models\AsScheduleActivity;
use App\Models\AsScheduleWorker;
use Illuminate\Support\Facades\DB;

/**
 * The Bale Record (salary advance), 2026-12-24. See the as_bale_entries migration for the owner's words.
 *
 * A bale belongs to a PERSON (Global Workers), not to one season card: what Juan borrowed in the corn season he still
 * owes in the rice season. Each entry is filed under the season it was written in, so a season can say what was lent
 * and paid back in it, and the person's balance is everything, everywhere.
 *
 * A task that takes part of the pay for the bale writes a 'wage' payment (one per worker per activity, rewritten on
 * every save). It counts once the task is marked done, and only while the task is on the board (not deleted, not a
 * draft) and the worker is still on it. Until then it is WAITING: shown, not subtracted.
 */
class Bale
{
    /** The SQL that says a row counts (advances and hand payments always; wage payments once their task is done). */
    private const COUNTED = "(b.source <> 'wage' OR (a.id IS NOT NULL AND a.deleteStatus = 1 AND a.isDraft = 0 AND a.isDone = 1 AND aw.workerId IS NOT NULL))";

    private const WAITING = "(b.source = 'wage' AND a.id IS NOT NULL AND a.deleteStatus = 1 AND a.isDraft = 0 AND a.isDone = 0 AND aw.workerId IS NOT NULL)";

    /** One person, however the row names them: their Global Workers id, else the season card. */
    private const PERSON = "COALESCE(CONCAT('p', b.globalWorkerId), CONCAT('c', b.scheduleWorkerId))";

    public static function personKey(?int $globalWorkerId, ?int $cardId): string
    {
        return $globalWorkerId ? 'p' . $globalWorkerId : 'c' . (int) $cardId;
    }

    /** The farm's live entries, joined to what decides whether a wage row counts. */
    private static function base(int $ownerId)
    {
        return DB::table('as_bale_entries as b')
            ->join('as_cropping_schedules as s', 's.id', '=', 'b.croppingScheduleId')
            ->leftJoin('as_schedule_activities as a', 'a.id', '=', 'b.activityId')
            ->leftJoin('as_schedule_activity_workers as aw', function ($j) {
                $j->on('aw.activityId', '=', 'b.activityId')->on('aw.workerId', '=', 'b.scheduleWorkerId');
            })
            ->where('b.userId', $ownerId)
            ->where('b.deleteStatus', 1)
            ->where('s.deleteStatus', 1);
    }

    /**
     * Every person's totals on this farm, all seasons: person key => advanced, paid, waiting, owed.
     * One statement (the live DB is a quarter second away per query).
     */
    public static function people(int $ownerId): array
    {
        $rows = self::base($ownerId)
            ->selectRaw(self::PERSON . " as pk,
                SUM(CASE WHEN b.kind = 'advance' THEN b.amount ELSE 0 END) as advanced,
                SUM(CASE WHEN b.kind = 'payment' AND " . self::COUNTED . ' THEN b.amount ELSE 0 END) as paid,
                SUM(CASE WHEN b.kind = \'payment\' AND ' . self::WAITING . ' THEN b.amount ELSE 0 END) as waiting')
            ->groupBy('pk')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $adv = round((float) $r->advanced, 2);
            $paid = round((float) $r->paid, 2);
            $out[$r->pk] = ['advanced' => $adv, 'paid' => $paid, 'waiting' => round((float) $r->waiting, 2), 'owed' => round($adv - $paid, 2)];
        }

        return $out;
    }

    /**
     * What is usually lent in a season: the average of the farm's seasons that have any bale at all, and the same per
     * person. A farm that starts the Bale Record now has no history before it, so a season without a single advance
     * is not counted as a season that lent nothing.
     */
    public static function usual(int $ownerId): array
    {
        $rows = self::base($ownerId)->where('b.kind', 'advance')
            ->selectRaw(self::PERSON . ' as pk, b.croppingScheduleId as sid, SUM(b.amount) as total')
            ->groupBy('pk', 'sid')
            ->get();

        $bySeason = [];
        $byPerson = [];
        foreach ($rows as $r) {
            $bySeason[(int) $r->sid] = ($bySeason[(int) $r->sid] ?? 0) + (float) $r->total;
            $byPerson[$r->pk][(int) $r->sid] = (float) $r->total;
        }
        $farm = count($bySeason) ? ['average' => round(array_sum($bySeason) / count($bySeason), 2), 'seasons' => count($bySeason)] : null;
        $people = [];
        foreach ($byPerson as $pk => $seasons) {
            $people[$pk] = ['average' => round(array_sum($seasons) / count($seasons), 2), 'seasons' => count($seasons)];
        }

        return ['farm' => $farm, 'people' => $people];
    }

    /** Everything the season's Bale Record shows: the crew with their numbers, the season's entries, the totals. */
    public static function season(AsCroppingSchedule $schedule): array
    {
        $ownerId = (int) $schedule->anisystemUserId;
        $sid = (int) $schedule->id;

        $entries = self::base($ownerId)->where('b.croppingScheduleId', $sid)
            ->where(function ($q) {
                // A wage row whose task left the board (deleted, a draft, the worker taken off) is not a payment at all.
                $q->where('b.source', '<>', 'wage')->orWhereRaw(self::COUNTED)->orWhereRaw(self::WAITING);
            })
            ->orderByDesc('b.entryDate')->orderByDesc('b.id')
            ->get(['b.*', 'a.activityTitle', 'a.targetDate as activityDate', 'a.isDone as activityDone', 'a.activityType']);

        $cards = AsScheduleWorker::where('croppingScheduleId', $sid)
            ->where(function ($q) use ($entries) {
                $q->where('deleteStatus', 1)->orWhereIn('id', $entries->pluck('scheduleWorkerId')->filter()->unique()->all());
            })
            ->orderBy('workerName')
            ->get(['id', 'workerName', 'costPerHalfDay', 'globalWorkerId', 'deleteStatus']);

        $people = self::people($ownerId);
        $usual = self::usual($ownerId);

        $season = [];
        foreach ($entries as $e) {
            $pk = self::personKey($e->globalWorkerId ? (int) $e->globalWorkerId : null, (int) $e->scheduleWorkerId);
            $season[$pk] ??= ['advanced' => 0.0, 'paid' => 0.0, 'waiting' => 0.0];
            $waiting = $e->source === 'wage' && ! (int) $e->activityDone;
            if ($e->kind === 'advance') {
                $season[$pk]['advanced'] += (float) $e->amount;
            } elseif ($waiting) {
                $season[$pk]['waiting'] += (float) $e->amount;
            } else {
                $season[$pk]['paid'] += (float) $e->amount;
            }
        }

        $crew = [];
        foreach ($cards as $c) {
            $pk = self::personKey($c->globalWorkerId ? (int) $c->globalWorkerId : null, (int) $c->id);
            if (isset($crew[$pk])) {
                continue;   // two cards of one person on one season: one line
            }
            $mine = $season[$pk] ?? ['advanced' => 0.0, 'paid' => 0.0, 'waiting' => 0.0];
            $all = $people[$pk] ?? ['advanced' => 0.0, 'paid' => 0.0, 'waiting' => 0.0, 'owed' => 0.0];
            $crew[$pk] = [
                'key' => $pk,
                'cardId' => (int) $c->id,
                'personId' => $c->globalWorkerId ? (int) $c->globalWorkerId : null,
                'name' => (string) $c->workerName,
                'onSeason' => (int) $c->deleteStatus === 1,
                'rate' => (float) $c->costPerHalfDay,
                'season' => array_map(fn ($v) => round($v, 2), $mine),
                'all' => $all,
                // What they owed before this season's own lending and paying.
                'earlier' => round($all['owed'] - ($mine['advanced'] - $mine['paid']), 2),
                'usual' => ($usual['people'][$pk]['seasons'] ?? 0) >= 2 ? $usual['people'][$pk] : null,
            ];
        }

        $rows = $entries->map(fn ($e) => self::row($e, $cards))->values()->all();
        $tot = ['advanced' => 0.0, 'paid' => 0.0, 'waiting' => 0.0, 'owed' => 0.0];
        foreach ($crew as $p) {
            $tot['advanced'] += $p['season']['advanced'];
            $tot['paid'] += $p['season']['paid'];
            $tot['waiting'] += $p['season']['waiting'];
            $tot['owed'] += max(0, $p['all']['owed']);
        }

        return [
            'crew' => array_values($crew),
            'entries' => $rows,
            'totals' => array_map(fn ($v) => round($v, 2), $tot),
            'usual' => $usual['farm'],
            'locked' => $schedule->isLocked(),
        ];
    }

    /** One entry for the page. $e is a joined row from season(), or a model fresh from a save. */
    public static function row($e, $cards = null): array
    {
        $card = $cards ? $cards->firstWhere('id', (int) $e->scheduleWorkerId) : null;
        $images = is_array($e->images) ? $e->images : (json_decode((string) $e->images, true) ?: []);
        $date = $e->entryDate instanceof \DateTimeInterface ? $e->entryDate->format('Y-m-d') : substr((string) $e->entryDate, 0, 10);

        return [
            'id' => (int) $e->id,
            'cardId' => (int) $e->scheduleWorkerId,
            'personKey' => self::personKey($e->globalWorkerId ? (int) $e->globalWorkerId : null, (int) $e->scheduleWorkerId),
            'name' => $card ? (string) $card->workerName : null,
            'kind' => $e->kind,
            'source' => $e->source,
            'amount' => round((float) $e->amount, 2),
            'date' => $date,
            'method' => $e->method,
            'methodSays' => AsBaleEntry::METHODS[$e->method] ?? null,
            'note' => $e->note,
            'images' => array_values(array_map(fn ($p) => ['path' => $p, 'url' => MediaStore::url($p)], array_filter($images, 'is_string'))),
            'activity' => $e->source === 'wage' && $e->activityId ? [
                'id' => (int) $e->activityId,
                'title' => (string) ($e->activityTitle ?? ''),
                'date' => $e->activityDate ? substr((string) $e->activityDate, 0, 10) : null,
                'done' => (bool) ($e->activityDone ?? false),
            ] : null,
        ];
    }

    /**
     * For the activity sheet: each card of the season with what its person owes (counted), what other tasks already
     * plan to take, and what THIS activity takes.
     */
    public static function forSheet(AsCroppingSchedule $schedule, ?int $activityId): array
    {
        $ownerId = (int) $schedule->anisystemUserId;
        $people = self::people($ownerId);
        $cards = AsScheduleWorker::active()->where('croppingScheduleId', $schedule->id)->get(['id', 'globalWorkerId']);

        $takes = $activityId ? AsBaleEntry::where('activityId', $activityId)->where('source', 'wage')->where('deleteStatus', 1)
            ->pluck('amount', 'scheduleWorkerId')->map(fn ($v) => round((float) $v, 2))->all() : [];
        // What other unfinished tasks already plan to take, per person.
        $planned = self::base($ownerId)->whereRaw(self::WAITING)
            ->when($activityId, fn ($q) => $q->where('b.activityId', '<>', $activityId))
            ->selectRaw(self::PERSON . ' as pk, SUM(b.amount) as total')->groupBy('pk')->pluck('total', 'pk')->all();
        // A done task's own take is already in what they owe: the sheet weighs it against the balance before it.
        $mine = $activityId ? self::base($ownerId)->whereRaw(self::COUNTED)->where('b.activityId', $activityId)->where('b.source', 'wage')
            ->selectRaw(self::PERSON . ' as pk, SUM(b.amount) as total')->groupBy('pk')->pluck('total', 'pk')->all() : [];

        $out = [];
        foreach ($cards as $c) {
            $pk = self::personKey($c->globalWorkerId ? (int) $c->globalWorkerId : null, (int) $c->id);
            $out[(string) $c->id] = [
                'owed' => round(($people[$pk]['owed'] ?? 0.0) + (float) ($mine[$pk] ?? 0), 2),
                'planned' => round((float) ($planned[$pk] ?? 0), 2),
                'take' => $takes[$c->id] ?? 0.0,
            ];
        }

        return $out;
    }

    /**
     * Rewrite what an activity takes from pay for the bale. $takes: season card id => amount. A worker no longer on
     * the activity takes nothing; a take is never more than the worker's pay on it when that pay is known. The old
     * rows are deleted outright: they are this activity's working, not something a farmer deleted.
     */
    public static function syncActivity(AsCroppingSchedule $schedule, AsScheduleActivity $activity, array $takes): int
    {
        $activity->loadMissing('workers');
        $onIt = $activity->workers->keyBy('id');
        $ownerId = (int) $schedule->anisystemUserId;

        return (int) DB::transaction(function () use ($activity, $takes, $onIt, $ownerId, $schedule) {
            AsBaleEntry::where('activityId', $activity->id)->where('source', 'wage')->delete();
            $n = 0;
            foreach ($takes as $cardId => $amount) {
                $amount = round((float) $amount, 2);
                $card = $onIt->get((int) $cardId);
                if ($amount <= 0 || ! $card) {
                    continue;
                }
                $pay = $activity->workerPay($card);
                if ($pay > 0) {
                    $amount = min($amount, round($pay, 2));
                }
                $personId = $card->globalWorkerId ? (int) $card->globalWorkerId : (int) AsGlobalWorker::forCard($card, $ownerId)->id;
                AsBaleEntry::create([
                    'userId' => $ownerId,
                    'croppingScheduleId' => (int) $schedule->id,
                    'scheduleWorkerId' => (int) $card->id,
                    'globalWorkerId' => $personId ?: null,
                    'kind' => 'payment',
                    'source' => 'wage',
                    'activityId' => (int) $activity->id,
                    'amount' => $amount,
                    'entryDate' => $activity->targetDate?->format('Y-m-d') ?? now('Asia/Manila')->toDateString(),
                    'method' => 'pay',
                    'note' => mb_substr((string) ($activity->activityTitle ?? ''), 0, 255) ?: null,
                    'createdBy' => (int) auth()->id() ?: null,
                    'deleteStatus' => 1,
                ]);
                $n++;
            }

            return $n;
        });
    }
}
