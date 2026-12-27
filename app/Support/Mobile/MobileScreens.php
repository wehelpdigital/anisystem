<?php

namespace App\Support\Mobile;

use App\Models\AsScheduleActivity;
use App\Support\CropStages;
use App\Support\MoneyView;
use App\Support\Region;
use App\Support\WorkerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * The website's screens as data for the phone app. Each takes what the page's own controller already gathered for its
 * view, so the two can never show different facts, and everything a worker may not see is already gone.
 */
final class MobileScreens
{
    private static function send(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => $data]);
    }

    private static function day($d): ?string
    {
        return $d ? Carbon::parse($d)->format('Y-m-d') : null;
    }

    public static function home(array $v): JsonResponse
    {
        $user = $v['user'];
        $sub = $v['subscription'] ?? null;
        $worker = WorkerContext::inWorkerContext();

        return self::send([
            'user' => ['id' => (int) $user->id, 'firstName' => (string) $user->firstName, 'name' => $user->full_name, 'initials' => $user->initials],
            'tz' => Region::tz(),
            'isWorker' => $worker,
            'seasons' => (int) $v['scheduleCount'],
            'daysLeft' => $worker || $user->isSuperAdmin() || ! $sub ? null : $sub->daysRemaining(),
            'dueToday' => (int) $v['dueToday'],
            'dueTomorrow' => (int) $v['dueTomorrow'],
            'next' => $v['nextAhead'] ? ['title' => $v['nextAhead']['title'], 'date' => self::day($v['nextAhead']['date']),
                'seasonId' => $v['nextAhead']['scheduleId'], 'season' => $v['nextAhead']['schedule']] : null,
            'work' => $v['latestSchedules']->map(fn ($s) => [
                'id' => (int) $s->id,
                'title' => (string) $s->title,
                'icons' => array_values((array) ($v['scheduleCrops'][$s->id] ?? [])),
                'updated' => Carbon::parse($s->lastTouchedAt ?? $s->updated_at)->toIso8601String(),
                'days' => collect($v['scheduleNext'][$s->id]['days'] ?? [])->map(fn ($d) => [
                    'date' => self::day($d['date']),
                    'tasks' => $d['activities']->map(fn ($a) => [
                        'id' => (int) $a->id,
                        'title' => (string) $a->activityTitle,
                        'type' => AsScheduleActivity::ACTIVITY_TYPES[$a->activityType] ?? 'Task',
                        'priority' => (string) $a->priority,
                        'lots' => $a->lots->pluck('lotName')->all(),
                        'workers' => (int) $a->workers_count,
                        'time' => $a->timeRequired,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public static function seasons($schedules, array $cards, array $summary): JsonResponse
    {
        return self::send([
            'summary' => ['today' => (int) $summary['today'], 'lots' => (int) $summary['lots'],
                'workers' => (int) ($summary['workers'] ?? 0), 'running' => (int) $summary['active']],
            'more' => $schedules->hasMorePages(),
            'seasons' => collect($schedules->items())->map(fn ($s) => [
                'id' => (int) $s->id,
                'title' => (string) $s->title,
                'about' => (string) $s->description,
                'closed' => $s->status === \App\Models\AsCroppingSchedule::STATUS_COMPLETED,
                'created' => self::day($s->created_at),
                'window' => $cards[$s->id]['window'],
                'icons' => $cards[$s->id]['icons'],
                'progress' => $cards[$s->id]['progress'],
                'harvested' => $cards[$s->id]['harvested'],
                'lots' => (int) $s->lots_count,
                'workers' => (int) $s->workers_count,
                'activities' => (int) $s->activities_count,
                'readings' => array_map(fn ($r) => array_merge($r, ['day' => (int) $r['day'],
                    'nextIn' => $r['nextIn'] === null ? null : (int) $r['nextIn'], 'harvestIn' => $r['harvestIn'] === null ? null : (int) $r['harvestIn'],
                    'late' => $r['late'] === null ? null : (int) $r['late']]), $cards[$s->id]['readings']),
            ])->all(),
        ]);
    }

    /** The board: what the page draws from, with the day counts' anchors worked out from the whole plan. */
    public static function board(array $v): JsonResponse
    {
        $s = $v['schedule'];
        $version = $v['activeVersion'];
        $money = ! MoneyView::hidden();
        $worker = WorkerContext::activeGrant() !== null;

        $zero = $s->lots->filter(fn ($l) => $l->dayZeroDate)->mapWithKeys(fn ($l) => [$l->id => self::day($l->dayZeroDate)])->all();
        $moved = $s->lots->filter(fn ($l) => $l->transplantDate)->mapWithKeys(fn ($l) => [$l->id => self::day($l->transplantDate)])->all();
        foreach ($v['anchorActivities'] as $a) {
            if (! $a->targetDate) {
                continue;
            }
            $on = self::day($a->targetDate);
            foreach ($a->lots as $l) {
                if ($a->isDayZero && (! isset($zero[$l->id]) || $on < $zero[$l->id])) {
                    $zero[$l->id] = $on;
                }
                if ($a->isTransplant && (! isset($moved[$l->id]) || $on < $moved[$l->id])) {
                    $moved[$l->id] = $on;
                }
            }
        }

        $stages = [];
        $lots = $s->lots->map(function ($l) use (&$stages, $zero, $moved) {
            $key = null;
            if ($t = CropStages::boardTable($l->crop, $l->maturityDays())) {
                [$key, $table] = $t;
                $slim = fn ($rows) => array_map(fn ($r) => ['from' => (int) $r['from'], 'label' => $r['label']], $rows);
                $stages[$key] = ['icon' => $table['icon'], 'stages' => $slim($table['stages']), 'direct' => $slim($table['stagesDirect'])];
            }

            return ['id' => (int) $l->id, 'name' => (string) $l->lotName, 'dayType' => strtoupper($l->dayType ?: 'DAT'),
                'delay' => (int) $l->delayDays, 'shift' => (int) $l->growthShiftDays, 'zero' => $zero[$l->id] ?? null,
                'transplant' => $moved[$l->id] ?? null, 'stages' => $key,
                'treeAge' => $l->treeAgeMonths()];
        })->values()->all();

        // The board shows the version in use; drafts wait in their own list.
        $acts = $s->activities->map(fn ($a) => [
            'id' => (int) $a->id,
            'title' => (string) $a->activityTitle,
            'date' => self::day($a->targetDate),
            'end' => self::day($a->targetEndDate),
            'order' => (int) $a->sequenceOrder,
            'priority' => (string) $a->priority,
            'type' => $a->activityType,
            'typeLabel' => AsScheduleActivity::ACTIVITY_TYPES[$a->activityType] ?? null,
            'time' => $a->timeRequired,
            'done' => (bool) $a->isDone,
            'hidden' => (bool) $a->isHidden,
            'marker' => (int) $a->markerColor,
            'about' => trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], "\n", (string) $a->description)), ENT_QUOTES, 'UTF-8')),
            'lots' => $a->lots->pluck('id')->map(fn ($i) => (int) $i)->all(),
            'workers' => $a->workers->map(fn ($w) => ['name' => (string) $w->workerName, 'part' => $a->dayPartFor($w)])->values()->all(),
            'items' => $a->items->map(fn ($i) => ['name' => $i->itemType === 'material' ? ($i->material->materialName ?? '') : ($i->service->serviceName ?? ''),
                'qty' => $i->quantity !== null ? (float) $i->quantity : null, 'unit' => (string) ($i->unitOfMeasure ?? '')])->filter(fn ($i) => $i['name'] !== '')->values()->all(),
            'labour' => $money ? (float) $a->labourTotal() : 0.0,
            'cost' => $money ? (float) $a->labourTotal() + (float) $a->goodsTotal() + (float) $a->errandSpend() : 0.0,
        ])->values()->all();

        // What a day holds besides its tasks: its note, its stock lines, its money, and a "resume here" mark.
        $days = [];
        foreach ($v['dateNotesByDate'] as $d => $n) {
            $text = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], "\n", (string) $n->noteContent)), ENT_QUOTES, 'UTF-8'));
            if ($text !== '' || ! empty($n->media)) {
                $days[$d]['notes'][] = $text !== '' ? $text : 'Photos';
            }
        }
        foreach ($v['inlineNotesByDate'] as $d => $rows) {
            foreach ($rows as $n) {
                $text = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], "\n", (string) $n->content)), ENT_QUOTES, 'UTF-8'));
                $days[$d]['notes'][] = $text !== '' ? $text : 'Photos';
            }
        }
        foreach ($v['dayInventoryNotes'] as $d => $rows) {
            foreach ($rows as $m) {
                $days[$d]['stock'][] = ['name' => $m['name'], 'says' => $m['says'], 'in' => (bool) $m['isIn']];
                if ($money && $m['isIn'] && ! $m['activityId'] && $m['reason'] === \App\Models\AsInventoryMove::IN) {
                    $days[$d]['spent'] = ($days[$d]['spent'] ?? 0) + (float) $m['amount'];
                }
            }
        }
        if ($money) {
            foreach ($v['expensesByDate'] as $d => $rows) {
                $days[$d]['spent'] = ($days[$d]['spent'] ?? 0) + (float) $rows->sum('amount');
            }
        }
        foreach (array_keys($v['incomeSortByDate']->all()) as $d) {
            $days[$d]['income'] = true;
        }
        foreach ($v['markersByDate'] as $d => $m) {
            $days[$d]['resume'] = true;
        }

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'version' => (string) ($version->versionName ?? 'Original'),
            'symbol' => Region::symbol(),
            'mayEdit' => WorkerContext::canEdit(),
            'mayDrag' => WorkerContext::canEdit() && ! $worker,
            'isWorker' => $worker,
            'alerts' => (int) ($v['readiness']['count'] ?? 0),
            'workerDays' => ['from' => $v['workerDays']['from'], 'days' => (object) array_map('boolval', (array) $v['workerDays']['days'])],
            'lots' => $lots,
            'stages' => (object) $stages,
            'activities' => $acts,
            'days' => (object) $days,
        ]);
    }
}
