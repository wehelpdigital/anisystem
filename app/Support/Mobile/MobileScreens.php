<?php

namespace App\Support\Mobile;

use App\Models\AsScheduleActivity;
use App\Models\AsScheduleWorker;
use App\Support\Bale;
use App\Support\CropStages;
use App\Support\MoneyView;
use App\Support\Region;
use App\Support\ScheduleTeam;
use App\Support\Tier;
use App\Support\WorkerContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
        $chat = Tier::farmCan('chat');
        $tip = \App\Support\FarmTips::forToday((int) $user->id, $v['latestSchedules']->first());

        return self::send([
            'user' => ['id' => (int) $user->id, 'firstName' => (string) $user->firstName, 'name' => $user->full_name, 'initials' => $user->initials],
            'tz' => Region::tz(),
            'isWorker' => $worker,
            'seasons' => (int) $v['scheduleCount'],
            'daysLeft' => $worker || $user->isSuperAdmin() || ! $sub ? null : $sub->daysRemaining(),
            'dueToday' => (int) $v['dueToday'],
            // How many articles came since the blog was last opened (the number on its seat of the bar).
            'blogNew' => (int) rescue(fn () => app(\App\Services\CommunityUnreadService::class)->blogCount((int) $user->id), 0, false),
            // The windows of the dashboard's Today icons: the tip, the way in to Anee, the farm news and the blog.
            'tip' => ['text' => (string) $tip['text'], 'source' => (string) $tip['source'], 'crop' => $tip['scope'] === 'crop',
                'ask' => ! WorkerContext::activeGrant() && $chat && $v['latestSchedules']->isNotEmpty() ? (int) $v['latestSchedules']->first()->id : null],
            // Level Up Farmers: joined, never, or empty while the person has not answered.
            'group' => (string) \App\Support\GroupInvite::answer(),
            'chatWith' => $chat ? '' : Tier::withPlan(Tier::farmUnlocksAt('chat')),
            'blog' => collect($v['latestBlog'] ?? [])->map(fn ($p) => MobileBlog::card($p) + ['at' => (int) optional($p->publishedAt)->timestamp])->values()->all(),
            'news' => empty($v['latestNews']) ? null : ['id' => (int) $v['latestNews']['post']->id, 'title' => (string) $v['latestNews']['post']->title,
                'cover' => (string) ($v['latestNews']['post']->covers()[0]['url'] ?? ''), 'range' => (string) $v['latestNews']['range'], 'stories' => array_values((array) $v['latestNews']['stories']),
                'all' => collect($v['newsList'])->map(fn ($p) => ['id' => (int) $p->id, 'title' => (string) $p->title,
                    'day' => (string) optional($p->publishedAt)->timezone('Asia/Manila')?->format('M j'), 'at' => (int) optional($p->publishedAt)->timestamp])->values()->all()],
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
            'isWorker' => WorkerContext::activeGrant() !== null,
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

    /**
     * A season's page: its card, and its tools in the four groups. The doors, locks and counts are sm/hub.blade.php's own
     * rules ($doorOpen and $hubGroups there); a tool added there is added here too.
     */
    public static function hub(array $v): JsonResponse
    {
        $s = $v['schedule'];
        $worker = WorkerContext::activeGrant() !== null;
        $may = fn (string $key) => WorkerContext::canUseModule($key);
        $count = fn ($n, string $one, ?string $many = null) => $n > 0 ? $n . ' ' . ((int) $n === 1 ? $one : ($many ?? Str::plural($one))) : '';
        $module = fn (string $key) => '/app/sm-activities?id=' . $s->id . '&module=' . $key;
        $lock = fn (string $key, string $say) => Tier::scheduleCan($s, $key) ? null : Tier::say(Tier::scheduleUnlocksAt($s, $key), $say);
        $tile = fn (string $key, string $name, string $path, string $count = '', ?string $lock = null, int $badge = 0) => compact('key', 'name', 'path', 'count', 'lock', 'badge');
        $page = '/app/sm-hub?id=' . $s->id;

        $owed = $worker ? 0.0 : (float) rescue(function () use ($s) {
            $people = Bale::people((int) $s->anisystemUserId);

            return AsScheduleWorker::active()->where('croppingScheduleId', $s->id)->get(['id', 'globalWorkerId'])
                ->map(fn ($c) => Bale::personKey($c->globalWorkerId ? (int) $c->globalWorkerId : null, (int) $c->id))->unique()
                ->sum(fn ($k) => max(0, $people[$k]['owed'] ?? 0));
        }, 0.0, false);

        $collab = null;
        if (! Tier::retired('collab')) {
            $shut = $lock('collab', 'The Collab Room comes with {plan}. It has team chat, a whiteboard and calls.');
            if ($shut || ScheduleTeam::hasTeam($s)) {
                $collab = $tile('collab', 'Collab Room', '/app/sm-collab?id=' . $s->id, '', $shut, (int) $v['chatUnread']);
            }
        }

        $groups = [
            'today' => [
                $tile('activities', 'Activities', '/app/sm-activities?id=' . $s->id, $count($s->activities_count, 'task'), null, (int) $v['dueToday']),
                $v['tip'] ? $tile('tip', 'Tip of the Day', $page) : null,
                $may('ai') ? $tile('ai', 'Chat Anee', $module('ai')) : null,
                $collab,
            ],
            'harvest' => [
                $may('camera') ? $tile('capture', 'Quick Capture', $page) : null,
                $may('video') ? $tile('record', 'Quick Record', $page, '', $lock('videoRecording', 'Video recording comes with {plan}. Photos and voice notes work on every plan.')) : null,
                $may('voice') ? $tile('voice', 'Quick Voice', $page) : null,
                $may('notes') ? $tile('notes', 'Notes', $module('notes'), $count($v['notesCount'], 'note')) : null,
                $tile('gallery', 'Gallery', $module('gallery'), $count($v['mediaCount'], 'item')),
                $may('observations') ? $tile('post-harvest', 'Observations', $module('post-harvest'), $count($v['postHarvestCount'], 'record')) : null,
            ],
            'grow' => [
                $tile('lots', 'Lots', $module('lots'), $count($s->lots_count, 'lot')),
                $tile('growth', 'Growth Stages', $module('growth')),
                $tile('weather', 'Weather', $module('weather')),
                $may('maps') ? $tile('maps', 'Maps', route('maps.page', ['season' => $s->id], false), '', $lock('maps', 'Maps come with {plan}. Draw your fields, measure them and pin your lots.')) : null,
                $may('draw') ? $tile('draw', 'Draw', route('draw.page', ['season' => $s->id], false)) : null,
            ],
            'plan' => [
                $worker ? null : $tile('workers', 'Workers', $module('workers'), $count($s->workers_count, 'worker'), $lock('workers', 'Workers come with {plan}. Track your crew, their days and their pay.')),
                $worker ? null : $tile('bale', 'Bale Record', $module('bale'), $owed > 0.004 ? Region::symbol() . number_format($owed, 2) . ' owed' : '', $lock('workers', 'The Bale Record comes with {plan}. Keep what each worker borrowed and paid back.')),
                $may('inventory') ? $tile('inventory', 'Inventory', $module('inventory'), '', $lock('inventory', 'Inventory comes with {plan}. Track your stock and what each activity uses.')) : null,
                $worker ? null : $tile('documentation', 'Documentation', $module('documentation'), $count($v['documentationCount'], 'entry', 'entries')),
                $may('reports') ? $tile('reports', 'Reports', route('sm.reports', ['id' => $s->id], false)) : null,
                $may('activities') ? $tile('tags', 'Tags', $module('tags')) : null,
                $tile('settings', 'Settings', $module('settings')),
            ],
        ];

        $zero = \App\Models\AsScheduleLot::where('croppingScheduleId', $s->id)->where('deleteStatus', 1)->whereNotNull('dayZeroDate')->min('dayZeroDate');
        $starts = $zero ? Carbon::parse($zero) : $s->created_at;
        $crops = $s->lots->pluck('crop')->filter()->unique()->filter(fn ($c) => CropStages::label($c))
            ->map(fn ($c) => ['icon' => (string) CropStages::icon($c), 'name' => (string) CropStages::label($c)])->unique('name')->values()->all();

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'about' => (string) $s->description,
            'state' => ['setup' => 'Open', 'completed' => 'Closed', 'archived' => 'Archived'][$s->status] ?? ucfirst((string) $s->status),
            'closed' => $s->isLocked(),
            'archived' => $s->status === \App\Models\AsCroppingSchedule::STATUS_ARCHIVED,
            'isWorker' => $worker,
            'pens' => self::pens($s),
            'crops' => $crops,
            'lots' => (int) $s->lots_count,
            'workers' => (int) $s->workers_count,
            'counter' => (string) ($s->dayType ?: 'DAS'),
            'starts' => self::day($starts),
            'ahead' => $zero && $starts->isAfter(now('Asia/Manila')->startOfDay()),
            'tip' => $v['tip']['text'] ?? null,
            'tipFrom' => (string) ($v['tip']['source'] ?? ''),
            'tipCrop' => ($v['tip']['scope'] ?? '') === 'crop',
            'groups' => collect($groups)->map(fn ($tiles, $key) => ['key' => $key, 'tiles' => array_values(array_filter($tiles))])->filter(fn ($g) => $g['tiles'])->values()->all(),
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
                'treeAge' => $l->treeAgeMonths(), 'variety' => (string) $l->variety];
        })->values()->all();

        // Who was marked off, by day: asked once, and only when a card carries a roster.
        $out = $s->activities->contains(fn ($a) => $a->hasWorkerChecklist())
            ? \App\Models\AsScheduleAttendance::where('croppingScheduleId', $s->id)->where('isPresent', false)->get(['workerId', 'workDate'])
                ->mapWithKeys(fn ($r) => [self::day($r->workDate) . '|' . $r->workerId => true])->all()
            : [];
        $me = (int) (WorkerContext::activeGrant()?->scheduleWorkerId ?? 0);
        $mayTick = WorkerContext::canEdit();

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
            'types' => $a->typeSlugs(),
            'tags' => array_column($v['activityTags'][$a->id] ?? [], 'id'),
            'time' => $a->timeRequired,
            'done' => (bool) $a->isDone,
            'hidden' => (bool) $a->isHidden,
            'marker' => (int) $a->markerColor,
            'about' => trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], "\n", (string) $a->description)), ENT_QUOTES, 'UTF-8')),
            'html' => (string) $a->description,
            'marks' => self::marks($a, $money),
            'media' => array_map(fn ($m) => ['type' => $m['kind'], 'url' => (string) $m['url']], $a->imageList()),
            'links' => array_values(array_map(fn ($t) => ['kind' => (string) ($t['kind'] ?? 'note'), 'ref' => (string) ($t['ref'] ?? ''),
                'label' => (string) ($t['label'] ?? ''), 'url' => (string) ($t['url'] ?? '')], is_array($a->tags) ? $a->tags : [])),
            'lots' => $a->lots->pluck('id')->map(fn ($i) => (int) $i)->all(),
            'roster' => $a->hasWorkerChecklist(),
            'workers' => $a->workers->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->workerName, 'part' => $a->dayPartFor($w),
                'off' => $a->targetDate && ! $w->isAvailableOn($a->targetDate),
                'here' => ! isset($out[self::day($a->targetDate) . '|' . $w->id]),
                'me' => $me === (int) $w->id,
                'tick' => $mayTick || ($me === (int) $w->id && $a->workerSelfCheck),
                'pay' => $money ? (float) $a->workerPay($w) : null])->values()->all(),
            'errands' => $a->activityType !== 'reminder_checklist' ? [] : array_map(fn ($r) => $money ? $r : ['kind' => 'none', 'amount' => 0.0] + $r, $a->reminderList()),
            'items' => $a->items->map(fn ($i) => ['name' => (string) $i->displayName(),
                'qty' => $i->quantity !== null ? (float) $i->quantity : null, 'unit' => (string) $i->displayUnit(),
                'price' => $money && $i->unitPrice !== null ? (float) $i->unitPrice : null])->filter(fn ($i) => $i['name'] !== '')->values()->all(),
            'labour' => $money ? (float) $a->labourTotal() : 0.0,
            'cost' => $money ? (float) $a->labourTotal() + (float) $a->goodsTotal() + (float) $a->errandSpend() : 0.0,
        ])->values()->all();

        // What a day holds besides its tasks: its note, its stock lines, its money, and a "resume here" mark.
        $days = [];
        foreach (\App\Models\AsScheduleDateNote::byDay($s->dateNotes) as $d => $n) {
            if (trim(strip_tags((string) $n->noteContent)) !== '' || ! empty($n->media)) {
                $days[$d]['notes'][] = self::note('day', $n);
            }
        }
        foreach ($v['inlineNotesByDate'] as $d => $rows) {
            foreach ($rows as $n) {
                $days[$d]['notes'][] = self::note('inote', $n);
            }
        }
        foreach ($v['dayInventoryNotes'] as $d => $rows) {
            foreach ($rows as $m) {
                // Its number, so a line can be carried to another day, and its place between the tasks, so an undo can put it back.
                $days[$d]['stock'][] = ['id' => (int) $m['id'], 'name' => $m['name'], 'says' => $m['says'], 'in' => (bool) $m['isIn'], 'seat' => $m['boardSort']];
                if ($money && $m['isIn'] && ! $m['activityId'] && $m['reason'] === \App\Models\AsInventoryMove::IN) {
                    $days[$d]['spent'] = ($days[$d]['spent'] ?? 0) + (float) $m['amount'];
                }
            }
        }
        if ($money) {
            foreach ($v['expensesByDate'] as $d => $rows) {
                $days[$d]['spent'] = ($days[$d]['spent'] ?? 0) + (float) $rows->sum('amount');
                $days[$d]['expenses'] = $rows->map(fn ($e) => ['id' => (int) $e->id, 'amount' => (float) $e->amount, 'title' => '', 'note' => (string) $e->note])->values()->all();
            }
        }
        foreach ($s->dayIncomes->groupBy(fn ($i) => $i->incomeDate->format('Y-m-d')) as $d => $rows) {
            $days[$d]['income'] = true;
            if ($money) {
                $days[$d]['incomes'] = $rows->map(fn ($i) => ['id' => (int) $i->id, 'amount' => (float) $i->amount, 'title' => (string) $i->title, 'note' => (string) $i->note])->values()->all();
            }
        }
        foreach ($v['markersByDate'] as $d => $m) {
            $days[$d]['resume'] = true;
            $days[$d]['marker'] = ['id' => (int) $m->id, 'note' => (string) $m->noteContent];
        }

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'version' => (string) ($version->versionName ?? 'Original'),
            'versions' => $s->versions->map(fn ($x) => ['id' => (int) $x->id, 'name' => (string) $x->versionName, 'about' => (string) $x->description,
                'original' => (bool) $x->isOriginal, 'active' => (bool) $x->isActive])->values()->all(),
            'kinds' => (object) $s->activities->flatMap(fn ($a) => $a->typeSlugs())->unique()->mapWithKeys(fn ($k) => [$k => AsScheduleActivity::ACTIVITY_TYPES[$k] ?? ucfirst(str_replace(['_', '-'], ' ', $k))])->all(),
            'tags' => collect($v['activityTags'])->flatten(1)->unique('id')->sortBy('name')->values()->all(),
            'harvest' => self::harvest($s, $worker),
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
            'drafts' => (int) $v['draftsCount'],
            'closed' => $s->isLocked(),
            'pens' => self::pens($s) + ['draw' => WorkerContext::canWriteModule('draw'), 'maps' => WorkerContext::canWriteModule('maps'), 'stock' => WorkerContext::canWriteModule('inventory')],
            'skies' => array_values((array) ($v['savedWeatherDates'] ?? [])),
            'form' => WorkerContext::canEdit() ? self::form($s, $v, $money, $worker) : null,
        ]);
    }

    /** The season's notes: its notebook, its days' notes and the notes between a day's work, newest change first. */
    public static function notes($s, $rows, array $lots): JsonResponse
    {
        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'pens' => self::pens($s),
            'lots' => array_map(fn ($l) => ['id' => $l['id'], 'name' => $l['name'], 'icon' => $l['icon'], 'about' => implode(', ', array_filter([$l['crop'], $l['size']]))], $lots),
            'notes' => $rows->map(fn ($r) => self::note($r['kind'], $r['m']))->values()->all(),
        ]);
    }

    /** The small badges under a task's name, in the card's order: what kind of work, where the spray goes, and which count starts on it. */
    private static function marks(AsScheduleActivity $a, bool $money): array
    {
        $out = [];
        if ($w = $a->waterTaskMeta()) {
            $out[] = ['as' => 'water', 'says' => $w['label'], 'color' => $w['color']];
        } elseif ($a->activityType === 'service') {
            $out[] = ['as' => 'service', 'says' => trim('Service ' . ($money && $a->servicePrice !== null ? \App\Support\Region::symbol() . number_format((float) $a->servicePrice, 2) : ''))];
        } elseif (! in_array($a->activityType, ['worker_payroll', 'reminder_checklist'], true)) {
            if ($kind = AsScheduleActivity::ACTIVITY_TYPES[$a->activityType] ?? null) {
                $out[] = ['as' => 'type', 'says' => $kind];
            }
            $spray = array_filter(array_map(fn ($d) => AsScheduleActivity::SPRAY_DIRECTIONS[$d] ?? null, (array) ($a->sprayDirections ?? [])));
            if ($spray) {
                $out[] = ['as' => 'spray', 'says' => implode(', ', $spray)];
            }
        }
        if ($a->isDayZero) {
            $out[] = ['as' => 'zero', 'says' => ($a->lots->count() && $a->lots->every(fn ($l) => $l->dayType === 'DAP') ? 'DAP' : 'DAS') . ' 0'];
        }
        if ($a->isTransplant) {
            $out[] = ['as' => 'moved', 'says' => 'DAT 0'];
        }

        return $out;
    }

    /** One note, whichever of the three shelves it lives on. A day read as one from several says all their ids. */
    private static function note(string $kind, $n): array
    {
        $media = (array) $n->media;
        $front = $kind === 'note' && filled($n->imagePath) ? 1 : 0;
        if ($front) {
            array_unshift($media, ['type' => 'image', 'path' => $n->imagePath]);
        }

        return [
            'id' => (int) $n->id,
            'ids' => $kind === 'day' ? ($n->dayIds ?: [(int) $n->id]) : [],
            'kind' => $kind,
            'title' => (string) ($kind === 'day' ? '' : $n->title),
            'html' => (string) ($kind === 'note' ? $n->body : ($kind === 'day' ? $n->noteContent : $n->content)),
            'date' => self::day($n->noteDate ?? $n->created_at),
            'lotId' => $n->lotId ? (int) $n->lotId : null,
            'activityId' => $kind !== 'note' && $n->activityId ? (int) $n->activityId : null,
            'sort' => $kind === 'inote' ? (int) $n->sortKey : 0,
            'edited' => $n->updated_at?->toIso8601String(),
            'media' => collect($media)->filter(fn ($m) => ! empty($m['path']))->map(fn ($m, $i) => [
                'type' => preg_match('~/map-[A-Za-z0-9]+\.png$~', (string) $m['path']) ? 'map' : (string) ($m['type'] ?? 'image'),
                'url' => (string) \App\Support\MediaStore::url($m['path']),
                'poster' => ! empty($m['poster']) ? \App\Support\MediaStore::url($m['poster']) : null,
                'title' => (string) ($m['title'] ?? ''),
                'save' => self::mapOf($m, (int) $n->croppingScheduleId),
                // A drawing opens in Draw, by its note and its place in it. Only the notebook's can be named so.
                'draw' => $kind === 'note' && ($m['type'] ?? '') === 'drawing' && WorkerContext::canUseModule('draw') ? $n->id . ':' . ($i - $front) : null,
                // Sent back as it came when the note is saved, so a drawing keeps its strokes and a map its map.
                'keep' => (object) array_intersect_key($m, array_flip(['type', 'path', 'poster', 'title', 'description', 'strokes', 'saveId'])),
            ])->values()->all(),
        ];
    }

    /** The saved map a picture was made from, which a tap opens. Older pictures do not say it: their file does. */
    private static function mapOf(array $m, int $season): ?int
    {
        if (! empty($m['saveId'])) {
            return (int) $m['saveId'];
        }
        if ($season < 1 || ! preg_match('~/map-[A-Za-z0-9]+\.png$~', (string) $m['path'])) {
            return null;
        }
        static $kept = [];
        $kept[$season] ??= \App\Support\MapAccess::urlsByPicture($season);

        return self::saveIn($kept[$season][$m['path']] ?? null);
    }

    private static function saveIn(?string $href): ?int
    {
        return preg_match('~[?&]save=(\d+)~', (string) $href, $hit) ? (int) $hit[1] : null;
    }

    /** The Draw shelf: your own drawings and every season's, or one season's. */
    public static function drawings($season, array $rows): JsonResponse
    {
        return self::send([
            'title' => (string) ($season->title ?? ''),
            'mayWrite' => \App\Support\WorkerContext::canWriteModule('draw'),
            'drawings' => array_map(fn ($d) => \Illuminate\Support\Arr::except($d, ['sortKey']), $rows),
        ]);
    }

    /** A chat's turns, as the chat page shows them. */
    private static function turns($messages, array $gone, bool $free): array
    {
        return collect($messages)->map(fn ($m) => [
            'id' => (int) $m->id,
            'mine' => $m->role === 'user',
            'text' => (string) $m->content,
            'shots' => collect(array_filter((array) ($m->imagePaths ?: ($m->imagePath ? [$m->imagePath] : []))))
                ->map(fn ($p) => empty($gone[$p]) ? (string) \App\Support\MediaStore::url($p) : '')->values()->all(),
            'cost' => $m->role === 'assistant' && ! $free ? (int) ceil((float) $m->creditsCharged) : 0,
            'day' => self::day($m->created_at),
            'time' => (string) $m->created_at?->format('g:i A'),
        ])->values()->all();
    }

    /** Anee's chat: hers to a farmer, or with a season, that season's own. Takes what either page gathered. */
    public static function chat(array $v): JsonResponse
    {
        $set = $v['settings'];
        $user = \Illuminate\Support\Facades\Auth::user();
        $s = $v['schedule'] ?? null;
        $c = $v['conversation'];
        $free = (bool) $v['aiUnlimited'];
        $dated = $s ? $s->activities->filter(fn ($a) => $a->targetDate)
            ->sortBy(fn ($a) => self::day($a->targetDate) . str_pad((string) (int) $a->sequenceOrder, 6, '0', STR_PAD_LEFT)) : collect();

        return self::send([
            'name' => (string) $set->assistantName,
            'face' => (string) $set->faceUrl(),
            'usable' => (bool) $set->isUsable(),
            'free' => $free,
            'mine' => (bool) $v['aiPayerIsMe'],
            'balance' => (float) $v['balance'],
            'price' => [
                'inK' => (float) $set->creditsPerInputK, 'outK' => (float) $set->creditsPerOutputK, 'photo' => (float) ($set->creditsPerImage ?? 0),
                'halfOut' => (int) $set->maxOutputTokens / 2, 'overhead' => \App\Services\AiCreditService::overheadTokens($set), 'plan' => (int) ($v['planTokens'] ?? 0),
            ],
            'greeting' => $s ? 'Hi' : Region::t('greeting.day'),
            'ph' => Region::ph(),
            'watched' => \App\Support\FarmShelf::stamp() !== null,
            'me' => ['initials' => (string) $user->initials, 'photo' => $user->avatarPath ? \App\Support\MediaStore::url($user->avatarPath) : null],
            'season' => (string) ($s->title ?? ''),
            'open' => $c ? ['id' => (int) $c->id, 'title' => (string) $c->title, 'link' => $c->link_label] : null,
            'turns' => self::turns($v['messages'], $v['aiGone'], $free),
            'chats' => $v['conversations']->map(fn ($x) => ['id' => (int) $x->id, 'title' => (string) ($x->title ?: 'New question'), 'when' => (string) $x->updated_at?->diffForHumans(), 'link' => $x->link_label])->values()->all(),
            'workerChats' => $s || WorkerContext::inWorkerContext() ? 0 : \App\Models\AiConversation::active()->where('farmOwnerId', (int) $user->id)->count(),
            'days' => $dated->map(fn ($a) => self::day($a->targetDate))->unique()->values()->all(),
            'tasks' => $dated->map(fn ($a) => ['id' => (int) $a->id, 'title' => (string) $a->activityTitle, 'date' => self::day($a->targetDate)])->values()->all(),
        ]);
    }

    /** No Anee on this farm's plan: the words of the locked page. */
    public static function chatLocked(): JsonResponse
    {
        $grant = WorkerContext::activeGrant();

        return self::send(['locked' => $grant
            ? ['title' => "Not on this farm's plan", 'text' => 'Anee is not part of the plan ' . (optional($grant->boss)->full_name ?: 'this farm') . ' is on. Only the farm owner can change that. Ask them if you need it for your work.', 'mayBuy' => false]
            : ['title' => 'Anee comes with every plan', 'text' => 'Your farm has no plan right now. ' . \App\Support\Plans::line(false), 'mayBuy' => true]]);
    }

    /** What the workers asked from their worker accounts. */
    public static function workerChats($chats): JsonResponse
    {
        return self::send([
            'more' => $chats->hasMorePages(),
            'chats' => collect($chats->items())->map(fn ($c) => [
                'id' => (int) $c->id, 'title' => (string) ($c->title ?: 'New question'), 'initials' => (string) (optional($c->user)->initials ?: '?'),
                'when' => \App\Support\FarmShelf::dated($c->userId, (string) $c->updated_at?->diffForHumans()) . ($c->schedule ? ' · ' . $c->schedule->title : ''),
            ])->all(),
        ]);
    }

    public static function workerChat($c, $messages, ?string $season, $set): JsonResponse
    {
        return self::send([
            'title' => (string) ($c->title ?: 'New question'),
            'by' => 'By ' . (\App\Support\FarmShelf::by($c->userId) ?: 'you') . ($season ? ' · ' . $season : '') . '. To read only.',
            'initials' => (string) (optional($c->user)->initials ?: '?'),
            'face' => (string) $set->faceUrl(),
            'turns' => array_map(fn ($t, $m) => ['time' => (string) $m->created_at?->timezone('Asia/Manila')->format('M j, g:i A')] + $t, self::turns($messages, [], true), $messages->all()),
        ]);
    }

    /** My Credits: what is left, where the rest went, and the packs. */
    public static function credits(array $v): JsonResponse
    {
        $set = $v['settings'];
        $packs = $v['packs'];
        $best = $packs->sortBy(fn ($p) => $p->credits > 0 ? Region::packPrice($p) / $p->credits : PHP_FLOAT_MAX)->first();

        return self::send([
            'balance' => (int) floor((float) $v['balance']),
            'free' => (bool) $v['unlimited'],
            'text' => $set ? (int) ceil($set->creditsPerInputK + $set->creditsPerOutputK * 0.6) : 0,
            'photo' => $set ? (int) ceil($set->creditsPerImage) : 0,
            'pay' => Region::payMethod(),
            'pending' => $v['pending'] ? ['order' => (string) $v['pending']->orderNumber, 'credits' => (int) $v['pending']->credits, 'pack' => (string) $v['pending']->packName] : null,
            'total' => (int) $v['ledger']->total(),
            'more' => $v['ledger']->hasMorePages(),
            'rows' => collect($v['ledger']->items())->map(fn ($r) => [
                'id' => (int) $r->id,
                'what' => (string) ($r->reason ?: ((float) $r->delta < 0 ? 'AI usage' : 'Credits added')),
                'when' => $r->created_at?->format('M j, Y · g:ia') . ($r->source ? ' · ' . ucfirst($r->source) : ''),
                'out' => (float) $r->delta < 0,
                'much' => number_format(abs((float) $r->delta), 2),
                'left' => ! $v['unlimited'] && $r->balanceAfter !== null ? number_format((float) $r->balanceAfter, 2) . ' left' : '',
            ])->all(),
            'packs' => $packs->map(function ($p) use ($best) {
                $price = Region::packPrice($p);
                $bonus = Region::ph() ? (int) $p->credits - (int) round($price) : 0;

                return ['key' => (string) $p->packKey, 'name' => (string) $p->packName, 'credits' => (int) $p->credits, 'price' => Region::money($price),
                    'each' => ($bonus > 0 ? '+' . number_format($bonus) . ' free · ' : '') . Region::money($p->credits > 0 ? $price / $p->credits : 0, 3) . ' per credit',
                    'about' => (string) $p->description, 'best' => $best && $best->id === $p->id];
            })->values()->all(),
        ]);
    }

    /** A how-to page as its blocks, so the app can draw it itself. */
    public static function howTo(string $title, ?string $summary, ?array $blocks): JsonResponse
    {
        return self::send(['title' => $title, 'summary' => (string) $summary, 'blocks' => self::blocks($blocks)]);
    }

    /** The guide behind a module's question mark, and the guides of the others. */
    public static function help(string $module, ?\App\Models\AsTutorialPage $page): JsonResponse
    {
        $name = \App\Models\AsTutorialPage::label($module);

        return self::send(['name' => $name, 'title' => (string) ($page->title ?? 'How to use ' . $name), 'summary' => (string) ($page->summary ?? ''), 'blocks' => self::blocks($page?->blocks),
            'others' => \App\Models\AsTutorialPage::active()->where('moduleKey', '!=', $module)->where('device', 'mobile')->orderBy('moduleKey')->get(['moduleKey', 'title'])
                ->map(fn ($o) => ['key' => (string) $o->moduleKey, 'title' => (string) $o->title])->all()]);
    }

    private static function blocks(?array $blocks): array
    {
        return collect($blocks ?? [])->filter(fn ($b) => is_array($b))->map(fn ($b) => [
            'kind' => (string) ($b['kind'] ?? ''), 'text' => trim((string) ($b['text'] ?? '')), 'title' => (string) ($b['title'] ?? ''), 'tone' => (string) ($b['tone'] ?? ''),
            'items' => array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($b['items'] ?? [])), fn ($i) => $i !== '')),
            'url' => (string) ($b['url'] ?? ''), 'caption' => (string) ($b['caption'] ?? ''),
            'film' => ($b['kind'] ?? '') === 'video' ? \App\Support\TutorialBlocks::youtubeId((string) ($b['url'] ?? '')) : '',
        ])->values()->all();
    }

    /** The season's Gallery: its albums, everything that has a picture, and the Collab Room's own box. */
    public static function gallery(array $v): JsonResponse
    {
        $s = $v['schedule'];
        $open = ! $s->isLocked();

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => ! $open,
            'pens' => self::pens($s),
            'mayEdit' => $open && WorkerContext::canEdit(),
            'mayAdd' => $open && WorkerContext::canWriteModule('camera'),
            'albums' => array_map(fn ($a) => [
                'id' => (int) $a['id'],
                'title' => (string) $a['title'],
                'about' => (string) $a['description'],
                'images' => array_map(fn ($i) => [
                    'id' => (int) $i['id'], 'kind' => $i['kind'], 'path' => (string) $i['path'], 'url' => (string) $i['url'], 'poster' => $i['posterUrl'] ?? null,
                    'title' => (string) $i['caption'], 'about' => (string) $i['description'], 'team' => $i['team'],
                ], $a['images']),
            ], $v['albums']),
            'all' => array_map(fn ($m) => ['id' => (int) $m['albumImageId']] + self::shot($m), $v['everything']),
            'team' => array_map(fn ($m) => self::teamShot($m), $v['teamBox']),
        ]);
    }

    private static function shot(array $m): array
    {
        return [
            'kind' => $m['kind'], 'path' => (string) $m['path'], 'url' => (string) $m['url'], 'poster' => $m['posterUrl'],
            'title' => (string) $m['title'], 'source' => $m['source'], 'when' => (string) $m['when'],
            'save' => $m['kind'] === 'map' ? self::saveIn($m['href'] ?? null) : null,
            'draw' => $m['kind'] === 'drawing' ? self::drawIn($m['href'] ?? null) : null,
        ];
    }

    private static function drawIn(?string $href): ?string
    {
        return preg_match('~[?&]open=(\d+(?::|%3A)\d+)~i', (string) $href, $hit) ? urldecode($hit[1]) : null;
    }

    private static function teamShot(array $m): array
    {
        return [
            'kind' => $m['kind'], 'title' => (string) $m['title'], 'about' => (string) $m['note'], 'by' => (string) $m['by'], 'when' => (string) $m['when'],
            'url' => (string) $m['url'], 'poster' => $m['posterUrl'], 'video' => $m['video'], 'season' => (string) ($m['scheduleTitle'] ?? ''),
        ];
    }

    /** Global Gallery: every season's pictures on one shelf, its albums, and where a picture of this phone may go. */
    public static function galleryHub(array $all, array $albums, $into, bool $video): JsonResponse
    {
        return self::send([
            'all' => array_map(fn ($m) => ['id' => (int) ($m['ownId'] ?? 0), 'season' => (string) $m['scheduleTitle']] + self::shot($m), $all),
            'albums' => array_map(fn ($a) => [
                'id' => (int) $a['id'], 'title' => (string) $a['title'], 'about' => (string) $a['description'], 'seasonId' => (int) $a['scheduleId'], 'season' => (string) $a['scheduleTitle'],
                'images' => array_map(fn ($i) => ['id' => (int) $i['id'], 'kind' => $i['video'] ? 'video' : 'image', 'path' => $i['path'], 'url' => (string) $i['url'], 'poster' => $i['posterUrl'] ?? null, 'title' => (string) $i['caption']], $a['pictures']),
            ], $albums),
            'seasons' => $into->map(fn ($s) => ['id' => (int) $s->id, 'title' => (string) $s->title])->values()->all(),
            'video' => $video,
            'alone' => \App\Support\FarmShelf::stamp() ? 'Not tied to a cropping schedule. You and the farm owner can see it.' : 'Not tied to a cropping schedule. Only you can see it.',
        ]);
    }

    public static function galleryTeam(array $rows): JsonResponse
    {
        return self::send(['team' => array_map(fn ($m) => self::teamShot($m), $rows)]);
    }

    /** Global Notes: your own notes, each season's notebook and the notes on days, on one shelf. */
    public static function notesHub($rows): JsonResponse
    {
        $lock = Tier::farmCan('videoRecording') ? null : Tier::say(Tier::farmUnlocksAt('videoRecording'), 'Video recording comes with {plan}. Photos and voice notes stay yours on every plan.');

        return self::send([
            'pens' => ['note' => true, 'camera' => true, 'video' => true, 'voice' => false, 'videoLock' => $lock],
            'notes' => $rows->map(fn ($r) => [
                'id' => (int) $r['id'], 'kind' => $r['type'], 'shelf' => (string) ($r['shelf'] ?? ''), 'title' => (string) $r['title'], 'html' => \App\Support\CommunityText::safeHtml($r['body']),
                'where' => (string) $r['address'], 'season' => $r['season'] ?? null, 'day' => $r['day'] ?? null, 'edited' => $r['ts']?->toIso8601String(), 'tags' => $r['tags'] ?? [],
                'media' => array_merge($r['imageUrl'] ? [['type' => 'image', 'url' => $r['imageUrl']]] : [], array_map(fn ($m) => [
                    'type' => (string) $m['type'], 'url' => (string) $m['url'], 'poster' => $m['posterUrl'], 'title' => (string) $m['title'],
                    'save' => self::saveIn($m['mapUrl']), 'draw' => self::drawIn($m['drawUrl']),
                ], $r['media'])),
            ])->values()->all(),
        ]);
    }

    /** Each lot's harvest, and what its harvest record asks when this person may mark one. */
    private static function harvest($s, bool $worker): array
    {
        $may = WorkerContext::canEdit() && ! $s->isLocked();
        $heads = ['yield' => ['🌾', 'The harvest', 'What came off the field.'], 'quality' => ['✨', 'Quality', 'How good it was.'],
            'storage' => ['🏬', 'Drying and storage', 'How it was dried and where it is kept.'], 'market' => ['💰', 'Selling and price', 'What was sold, and for how much.']];

        return [
            'lots' => \App\Support\HarvestDates::rows($s)->map(fn ($r) => ['orig' => self::day($r['orig']), 'real' => self::day($r['real']), 'harvested' => self::day($r['harvested'])] + $r)->values()->all(),
            'mayMark' => $may,
            'seeRecord' => WorkerContext::canUseModule('observations'),
            'mayClose' => ! $worker && ! $s->isLocked(),
            'units' => self::units(),
            'parts' => $may ? array_map(fn ($k) => ['key' => $k, 'icon' => $heads[$k][0], 'name' => $heads[$k][1], 'says' => $heads[$k][2], 'asks' => self::asks($k)], \App\Support\PostHarvestFields::HARVEST) : [],
        ];
    }

    private static function units(): array
    {
        return ['kg', 'sacks', Region::ph() ? 'cavans' : 'bushels', 'tons', 'pieces'];
    }

    private static function asks(string $kind): array
    {
        return array_map(fn ($f) => [
            'key' => $f['key'], 'label' => $f['label'], 'type' => $f['type'], 'hint' => (string) $f['placeholder'], 'column' => $f['isColumn'],
            'options' => collect($f['options'] ?? [])->map(fn ($l, $k) => ['key' => (string) $k, 'label' => $l])->values()->all(),
        ], \App\Support\PostHarvestFields::for($kind));
    }

    /** The season's observations with their figures in words, its totals, and what each kind of observation asks. */
    public static function observations($s, $rows, array $sum): JsonResponse
    {
        $kinds = \App\Models\AsSchedulePostHarvest::CATEGORIES;
        $icons = ['yield' => '🌾', 'quality' => '✨', 'pest' => '🐛', 'weather' => '🌦️', 'storage' => '🏬', 'market' => '💰', 'lesson' => '📔', 'other' => '📝'];
        $money = fn ($n) => Region::symbol() . number_format((float) $n, 2);
        $plain = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
        $fact = fn (string $label, string $value, bool $strong = false) => ['label' => $label, 'value' => $value, 'strong' => $strong];
        $kind = fn ($p) => \App\Support\SeasonMedia::kindOf($p);

        $totals = [];
        foreach ($sum['yields'] as $unit => $n) {
            $totals[] = $fact('Total (' . $unit . ')', number_format($n, 2), true);
        }
        if ($sum['revenue'] !== null) {
            $totals[] = $fact('Sale value', $money($sum['revenue']), true);
        }
        if ($sum['avgMoisture'] !== null) {
            $totals[] = $fact('Average moisture', $sum['avgMoisture'] . '%');
        }
        $totals[] = $fact('Observations', (string) $sum['count']);

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'symbol' => Region::symbol(),
            'pens' => self::pens($s),
            'mayWrite' => ! $s->isLocked() && WorkerContext::canWriteModule('observations'),
            'units' => self::units(),
            'lots' => $s->lots->map(fn ($l) => ['id' => (int) $l->id, 'name' => (string) $l->lotName, 'about' => (string) (CropStages::label($l->crop) ?: 'No crop set')])->values()->all(),
            'kinds' => collect($kinds)->map(fn ($name, $key) => [
                'key' => $key, 'name' => $name, 'icon' => $icons[$key] ?? '📝',
                'asks' => self::asks($key),
            ])->values()->all(),
            'totals' => $sum['count'] > 0 ? $totals : [],
            'rows' => $rows->map(fn ($o) => [
                'id' => (int) $o->id,
                'title' => (string) $o->title,
                'kind' => (string) $o->category,
                'date' => self::day($o->observationDate),
                'lotId' => $o->lotId ? (int) $o->lotId : null,
                'facts' => array_values(array_filter([
                    $o->yieldAmount !== null ? $fact('Yield', trim(number_format((float) $o->yieldAmount, 2) . ' ' . $o->yieldUnit), true) : null,
                    $o->moisturePercent !== null ? $fact('Moisture', $plain($o->moisturePercent) . '%') : null,
                    $o->pricePerUnit !== null ? $fact('Price', $money($o->pricePerUnit)) : null,
                    $o->gross_value !== null ? $fact('Sale value', $money($o->gross_value), true) : null,
                ])),
                'details' => collect($o->details ?? [])->map(fn ($x, $k) => $fact(
                    \App\Support\PostHarvestFields::questionFor((string) $o->category, $k) ?: $k,
                    \App\Support\PostHarvestFields::labelFor((string) $o->category, $k, $x)))->values()->all(),
                // What the form is filled with again: the columns and the answers of this kind, all as typed.
                'answers' => (object) (array_filter([
                    'yieldAmount' => $plain($o->yieldAmount), 'yieldUnit' => (string) $o->yieldUnit, 'moisturePercent' => $plain($o->moisturePercent),
                    'pricePerUnit' => $plain($o->pricePerUnit), 'buyer' => (string) $o->buyer,
                ], fn ($x) => $x !== '') + array_map('strval', (array) ($o->details ?? []))),
                'buyer' => (string) $o->buyer,
                'html' => (string) $o->notes,
                'media' => collect(! empty($o->imagePaths) ? $o->imagePaths : [$o->imagePath])->filter()->map(fn ($p) => [
                    'type' => $kind($p), 'url' => (string) \App\Support\MediaStore::url($p), 'keep' => ['type' => $kind($p), 'path' => $p],
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** The shelf of maps, and how many shapes stand on the member's own canvas. */
    public static function maps($season, array $saves, int $liveCount): JsonResponse
    {
        return self::send(['title' => (string) ($season->title ?? ''), 'saves' => $saves, 'liveCount' => $liveCount]);
    }

    /**
     * The answers of a field (FieldProfile::pairs) as a report lists them, each with what it means:
     * meaning() of partials/field-profile-card, which has no script on the phone. Change both together.
     */
    public static function explained($pairs): array
    {
        $icons = ['soil' => '🟤', 'water' => '💧', 'acid' => '🧪', 'land' => '⛰️', 'last' => '🌾', 'weeds' => '🌿', 'problems' => '🐛'];
        $byShort = [];
        foreach (\App\Support\FieldProfile::QUESTIONS as $key => $q) {
            $byShort[$q['short']] ??= $key;
        }

        return array_values(array_map(function ($p) use ($icons, $byShort) {
            [$k, $v] = [(string) ($p[0] ?? ''), (string) ($p[1] ?? '')];
            $row = fn (string $icon, array $lines) => ['name' => $k, 'says' => $v, 'icon' => $icon, 'lines' => array_values(array_filter($lines, fn ($l) => $l[1] !== ''))];
            if ($k === 'Known pH') {
                $ph = (float) $v;

                return $row('🧪', [['', ! is_numeric(substr(ltrim($v), 0, 1)) ? '' : ($ph < 5.5 ? 'Acidic: lime about a month before planting helps the crop use its fertilizer.'
                    : ($ph > 7.5 ? 'Alkaline: zinc and iron get locked up, so micronutrients help.' : 'A good range for most crops.'))]]);
            }
            if (preg_match('/^(Older soil test|Soil test)/', $k)) {
                return $row('🧪', [['', 'Measured, so Anee counts the fertilizer from these numbers instead of guessing.']]);
            }
            if (! ($key = $byShort[$k] ?? null)) {
                return $row('🌱', []);
            }
            $q = \App\Support\FieldProfile::QUESTIONS[$key];
            $m = \App\Support\FieldProfile::MEANS[$key] ?? [];
            $icon = $icons[$q['page'] ?? ''] ?? '🌱';
            if (isset($m['_'])) {
                return $row($icon, [['', $m['_']]]);
            }
            $picked = array_keys(array_filter($q['o'] ?? [], fn ($o, $x) => ! empty($o[0]) && isset($m[$x]) && str_contains(', ' . $v . ', ', ', ' . $o[0] . ', '), ARRAY_FILTER_USE_BOTH));
            if (count($picked) < 2) {
                return $row($icon, [['', $picked ? $m[$picked[0]] : (string) ($q['why'] ?? '')]]);
            }

            return $row($icon, array_map(fn ($o) => [$q['o'][$o][0], str_starts_with($m[$o], 'Anee') ? $m[$o] : mb_strtolower(mb_substr($m[$o], 0, 1)) . mb_substr($m[$o], 1)], $picked));
        }, array_filter((array) $pairs, 'is_array')));
    }

    /**
     * The field questions as the app asks them, the same bank the website prints in its page: the groups in order, the
     * questions with their answers, and the units a lot's size is given in. The lots themselves ride along on Global Lots.
     */
    public static function fieldBank(): array
    {
        $groups = [];
        foreach (\App\Support\FieldProfile::GROUPS as $k => $g) {
            $groups[] = ['key' => $k, 'name' => $g[0], 'line' => $g[1]];
        }
        $asks = [];
        foreach (\App\Support\FieldProfile::QUESTIONS as $k => $q) {
            $picks = [];
            foreach ($q['o'] as $v => $o) {
                $picks[] = ['key' => (string) $v, 'name' => $o[0], 'line' => $o[1] ?? '', 'rice' => ($o[2] ?? null) === 'rice'];
            }
            $asks[] = ['key' => $k, 'page' => $q['page'], 'short' => $q['short'], 'ask' => $q['q'], 'why' => $q['why'], 'picks' => $picks,
                'rice' => ($q['only'] ?? null) === 'rice', 'many' => ! empty($q['multi']), 'none' => $q['none'] ?? null, 'ph' => ! empty($q['ph']),
                'after' => $q['if'][0] ?? null, 'waits' => array_values((array) ($q['if'][1] ?? []))];
        }
        $units = [];
        foreach (\App\Support\FarmLots::AREA_UNITS as $k => $u) {
            $units[] = ['key' => $k, 'name' => $u[0], 'short' => $u[1], 'ha' => $u[2], 'line' => $u[3]];
        }

        return ['groups' => $groups, 'asks' => $asks, 'units' => $units, 'others' => array_map(fn ($o) => $o[0], \App\Support\FieldProfile::OTHER), 'ph' => Region::ph()];
    }

    /** What the map drawn for one lot needs to know of it. */
    public static function lotMap($s, $lot): JsonResponse
    {
        return self::send([
            'id' => (int) $lot->id,
            'season' => (int) $s->id,
            'name' => (string) $lot->lotName,
            'pinned' => $lot->isPinned(),
            'lat' => $lot->pinLat === null ? null : (float) $lot->pinLat,
            'lng' => $lot->pinLng === null ? null : (float) $lot->pinLng,
            'label' => $lot->pinLabel,
            'mapSaveId' => $lot->mapSaveId ? (int) $lot->mapSaveId : null,
            'mayDraw' => ! $s->isLocked() && WorkerContext::canWriteModule('maps'),
        ]);
    }

    /** Every crop in its family, with how it is counted and how long it grows. */
    public static function cropFamilies(): array
    {
        return collect(CropStages::grouped())->map(fn ($rows, $group) => [
            'name' => (string) $group,
            'crops' => array_map(function ($c) {
                $years = $c['bearingAt'] ? rtrim(rtrim(number_format($c['bearingAt'] / 12, 1), '0'), '.') : null;

                return [
                    'key' => (string) $c['value'], 'name' => (string) $c['label'], 'icon' => (string) $c['icon'], 'tree' => (bool) $c['perennial'],
                    'about' => $c['perennial']
                        ? ($years ? 'Tree · bears at about ' . $years . ' years old' : 'Tree · counted by age')
                        : trim(($c['maturity'] ? $c['maturity'] . ' days to harvest' : '') . ' · counted in ' . $c['counter'], ' ·'),
                    'days' => $c['maturity'] ? (int) $c['maturity'] : null,
                    'bears' => $years,
                    'counters' => array_values(\App\Support\CropCatalog::countersFor($c['value'])),
                ];
            }, $rows),
        ])->values()->all();
    }

    /** The season's lots as their cards read, and everything the lot form offers: the crops in their families and this country's address lines. */
    public static function lots($s, array $farm): JsonResponse
    {
        $open = ! $s->isLocked();
        $worker = WorkerContext::inWorkerContext();
        $maps = WorkerContext::moduleAccess('maps');
        $divisions = Region::divisions();
        $n = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => ! $open,
            'worker' => $worker,
            'mayEdit' => $open && ! $worker,
            'mayAttach' => $open && $maps === 'edit' && WorkerContext::canEdit(),
            'mayOpenMap' => $maps !== 'none',
            'seasonCrop' => CropStages::normalize($s->cropType),
            'cropHint' => (string) Region::t('cropSearch'),
            'words' => (object) Region::lot(),
            'places' => $divisions['mode'],
            'provinces' => array_values($divisions['list']),
            'crops' => self::cropFamilies(),
            'rows' => $s->lots->map(fn ($l) => [
                'id' => (int) $l->id,
                'name' => (string) $l->lotName,
                'size' => $n($l->lotSize),
                'unit' => (string) $l->lotSizeUnit,
                'crop' => CropStages::normalize($l->crop),
                'cropName' => CropStages::label($l->crop),
                'cropIcon' => CropStages::icon($l->crop),
                'variety' => (string) $l->variety,
                'barangay' => (string) $l->locBarangay,
                'zone' => (string) $l->locZone,
                'town' => (string) $l->locTown,
                'province' => (string) $l->locProvince,
                'address' => (string) $l->full_address,
                'counter' => (string) ($l->dayType ?: 'DAT'),
                'days' => $l->daysToMaturity ? (int) $l->daysToMaturity : null,
                'months' => $l->treeAgeMonths(),
                'planted' => self::day($l->treePlantedAt),
                'notes' => (string) $l->notes,
                'pinned' => $l->isPinned(),
                'pinName' => (string) $l->pinLabel,
                'mapsHref' => $l->mapsHref(),
                'map' => $l->mapSaveId ? (int) $l->mapSaveId : null,
                'harvested' => $l->harvestedAt?->format('M j, Y'),
                'farm' => \App\Support\LotSync::card($farm[$l->id] ?? null),
            ])->values()->all(),
        ]);
    }

    /** What this person may add here. A video needs its plan too, and [videoLock] says which. */
    /** Every tag of the season with what it is tied to, so a tag opens without asking again. */
    public static function tags($s): JsonResponse
    {
        $tags = \App\Models\AsScheduleTag::forSchedule($s->id)->where('deleteStatus', 1)->withCount('links')->orderBy('name')->get();
        $links = \App\Models\AsScheduleTagLink::whereIn('tagId', $tags->pluck('id'))->get(['tagId', 'kind', 'refId']);
        $things = [];
        foreach ($links->groupBy('kind') as $kind => $rows) {
            foreach (\App\Support\TagItems::describe($s, (string) $kind, $rows->pluck('refId')->unique()->values()->all()) as $t) {
                $things[$kind . ':' . $t['refId']] = ['kind' => $t['kind'], 'refId' => $t['refId'], 'icon' => $t['icon'], 'title' => $t['title'], 'sub' => (string) $t['sub'], 'when' => self::day($t['when'] ?? null)];
            }
        }
        $of = $links->groupBy('tagId');

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'mayEdit' => ! $s->isLocked() && WorkerContext::canEdit(),
            'tags' => $tags->map(fn ($t) => [
                'id' => (int) $t->id, 'name' => (string) $t->name, 'count' => (int) $t->links_count,
                'items' => collect($of[$t->id] ?? [])->map(fn ($l) => $things[$l->kind . ':' . $l->refId] ?? null)->filter()->sortByDesc('when')->values()->all(),
            ])->values()->all(),
        ]);
    }

    private static function pens($s): array
    {
        return [
            'note' => WorkerContext::canWriteModule('notes'),
            'camera' => WorkerContext::canWriteModule('camera'),
            'video' => WorkerContext::canWriteModule('video'),
            'voice' => WorkerContext::canWriteModule('voice'),
            'videoLock' => Tier::scheduleCan($s, 'videoRecording') ? null : Tier::say(Tier::scheduleUnlocksAt($s, 'videoRecording'), 'Video recording comes with {plan}. Photos and voice notes work on every plan.'),
        ];
    }

    /** What the add and edit sheet offers: the same lists, words and locks as sm/partials/activities-sheets.blade.php. */
    private static function form($s, array $v, bool $money, bool $worker): array
    {
        $pairs = fn (array $a) => collect($a)->map(fn ($label, $key) => ['key' => (string) $key, 'label' => $label])->values()->all();
        $lock = fn (string $key, string $say) => Tier::scheduleCan($s, $key) ? null : Tier::say(Tier::scheduleUnlocksAt($s, $key), $say);
        $names = $v['itemCatalog'];

        return [
            'types' => $pairs(array_diff_key($v['activityTypes'], array_flip(['irrigation', 'service', 'worker_payroll', 'reminder_checklist']))),
            'sprays' => AsScheduleActivity::SPRAY_TYPES,
            'directions' => $pairs(AsScheduleActivity::SPRAY_DIRECTIONS),
            'water' => $pairs($v['waterTasks']),
            'workers' => $s->workers->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->workerName, 'half' => $money ? (float) $w->costPerHalfDay : 0.0])->values()->all(),
            'workersLock' => $lock('workers', 'Workers come with {plan}. Track the crew, their days and their pay on every activity.'),
            'items' => array_map(fn ($n) => ['name' => (string) $n, 'price' => $names['prices'][$n][0] ?? null, 'unit' => $names['units'][$n] ?? ''], $names['names']),
            'itemsLock' => $lock('inventory', 'The Inventory comes with {plan}. Track your stock and what each activity uses.'),
            'mayItems' => WorkerContext::canWriteModule('inventory'),
            'units' => array_map(fn ($k) => \App\Models\AsInventoryItem::unitSays($k, false), array_keys(\App\Models\AsInventoryItem::UNITS)),
            'money' => $money && \App\Support\MoneyView::writable(),
        ];
    }

    /** What a season is called, how its days are counted, its morning email, and whether its diary may be opened. */
    public static function settings($s): JsonResponse
    {
        $worker = WorkerContext::inWorkerContext();
        $rung = Tier::scheduleCan($s, 'auditLogs') ? null : Tier::scheduleUnlocksAt($s, 'auditLogs');

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'about' => (string) $s->description,
            'dayType' => (string) ($s->dayType ?: 'DAS'),
            'workersDaily' => (bool) $s->notifyWorkersDaily,
            'teamDaily' => (bool) $s->notifyOwnerDaily,
            'clock' => Region::ph() ? 'Philippine time' : 'Manila time (UTC+8)',
            'worker' => $worker,
            'lock' => $rung ? Tier::say($rung, 'Logs come with {plan}. See every change and who made it.') : null,
        ]);
    }

    /** Global Workers: the farm's own people above the seasons, their logins, and what a login can be given. */
    public static function crew(array $rows): JsonResponse
    {
        $logins = (bool) \Illuminate\Support\Facades\Auth::user()->canWorkerAccounts();

        return self::send([
            'symbol' => Region::symbol(),
            'logins' => $logins,
            'loginsWith' => $logins ? null : Tier::withPlan(Tier::unlocksAt('workerLogins')),
            'skills' => collect(AsScheduleWorker::SKILLS)->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()->all(),
            'seasons' => \App\Models\AsCroppingSchedule::active()->where('anisystemUserId', \Illuminate\Support\Facades\Auth::id())->where('deleteStatus', 1)->orderByDesc('id')->get(['id', 'title', 'status'])
                ->map(fn ($s) => ['id' => (int) $s->id, 'title' => (string) $s->title, 'closed' => $s->isLocked()])->values()->all(),
            'groups' => collect(\App\Support\WorkerTools::GROUPS)->map(fn ($name, $group) => ['name' => $name,
                'tools' => collect(\App\Support\WorkerTools::all())->filter(fn ($t) => $t[1] === $group)->map(fn ($t, $key) => ['key' => $key, 'name' => $t[0]])->values()->all()])->values()->all(),
            'rows' => array_map(fn ($r) => ['dayParts' => (object) $r['dayParts']] + $r, $rows),
        ]);
    }

    /** Equipment: what the farm owns and who holds it, with the kinds, units, people and seasons its forms ask from. */
    public static function equipment(array $now): JsonResponse
    {
        $me = \Illuminate\Support\Facades\Auth::id();
        $kit = \App\Support\EquipmentTypes::forBrowser();
        $list = fn (array $of) => collect($of)->map(fn ($x, $key) => ['key' => $key] + array_diff_key($x, ['svg' => 1]))->values()->all();

        return self::send($now + [
            'symbol' => Region::symbol(),
            'kinds' => $list($kit['types']),
            'cats' => $list($kit['cats']),
            'units' => $kit['units'],
            'conditions' => collect(\App\Models\AsEquipment::CONDITIONS)->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()->all(),
            'seasons' => \App\Models\AsCroppingSchedule::active()->where('anisystemUserId', $me)->where('deleteStatus', 1)->orderByDesc('id')->limit(8)->get(['id', 'title'])
                ->map(fn ($s) => ['id' => (int) $s->id, 'title' => (string) $s->title])->values()->all(),
            'workers' => \App\Models\AsGlobalWorker::where('userId', $me)->where('deleteStatus', 1)->orderBy('workerName')->get(['id', 'workerName'])
                ->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->workerName])->values()->all(),
        ]);
    }

    /** The people who work in a season: their pay, skills, week and days off, and where each one's login stands here. */
    public static function workers($s, array $grants): JsonResponse
    {
        $logins = (bool) \Illuminate\Support\Facades\Auth::user()->canWorkerAccounts();
        $here = $s->workers->pluck('globalWorkerId')->filter()->all();

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'symbol' => Region::symbol(),
            'logins' => $logins,
            'loginsWith' => $logins ? null : Tier::withPlan(Tier::unlocksAt('workerLogins')),
            'waiting' => \App\Models\AsGlobalWorker::where('userId', $s->anisystemUserId)->where('deleteStatus', 1)->when($here, fn ($q) => $q->whereNotIn('id', $here))->count(),
            'skills' => collect(AsScheduleWorker::SKILLS)->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()->all(),
            'rows' => $s->workers->sortBy([['priority', 'asc'], ['workerName', 'asc']])->map(function ($w) use ($grants, $s) {
                $g = $grants[$w->id] ?? null;
                $access = collect($g['access'] ?? []);
                $at = $access->first(fn ($a) => (int) $a['scheduleId'] === (int) $s->id) ?? $access->firstWhere('all', true);

                return [
                    'id' => (int) $w->id,
                    'person' => $w->globalWorkerId ? (int) $w->globalWorkerId : null,
                    'name' => (string) $w->workerName,
                    'email' => (string) $w->email,
                    'phone' => (string) $w->phone,
                    'pay' => (float) $w->costPerHalfDay,
                    'skills' => array_values((array) ($w->skills ?? [])),
                    'notes' => (string) $w->notes,
                    'off' => $w->offDays->pluck('dayOfWeek')->map(fn ($d) => (int) $d)->unique()->sort()->values()->all(),
                    'parts' => (object) (array) \App\Support\WorkDays::json($w->dayParts),
                    'dates' => $w->offDates->map(fn ($d) => substr((string) $d->offDate, 0, 10))->sort()->values()->all(),
                    'login' => $g ? ['status' => $g['status'], 'user' => $g['workerUserId'], 'here' => $at !== null, 'all' => (bool) ($at['all'] ?? false), 'summary' => (string) ($at['summary'] ?? '')] : null,
                ];
            })->values()->all(),
        ]);
    }

    /** What the crew borrowed and paid back. The owner's alone. */
    public static function bale($s): JsonResponse
    {
        $methods = \App\Models\AsBaleEntry::METHODS;

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'symbol' => Region::symbol(),
            'methods' => array_map(fn ($k, $v) => ['key' => $k, 'label' => $v], array_keys($methods), $methods),
        ] + \App\Support\Bale::season($s));
    }

    /** The season's papers: each with a kind, words and files. */
    public static function documents($s): JsonResponse
    {
        $locked = ! \App\Support\Tier::scheduleCan($s, 'docUploads');
        $rung = \App\Support\Tier::scheduleUnlocksAt($s, 'docUploads');
        $tags = \App\Support\ScheduleTags::forMany((int) $s->id, 'doc', $s->docEntries->pluck('id')->all());

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'mayWrite' => ! $s->isLocked(),
            'fileLock' => $locked ? \App\Support\Tier::say($rung, 'Attaching files comes with {plan}. Your text still saves.') : null,
            'fileHint' => $locked ? \App\Support\Tier::say($rung, 'File attachments come with {plan}. Tap to see it.') : null,
            'kinds' => $s->docTags->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name])->values()->all(),
            'papers' => $s->docEntries->map(fn ($e) => [
                'id' => (int) $e->id,
                'type' => (string) $e->type,
                'tagId' => $e->tagId ? (int) $e->tagId : null,
                'typeLabel' => (string) $e->type_label,
                'title' => (string) $e->title,
                'html' => (string) $e->content,
                'tags' => collect($tags[$e->id] ?? [])->map(fn ($t) => (string) data_get($t, 'name'))->values()->all(),
                'files' => collect($e->files ?? [])->map(fn ($f) => [
                    'path' => (string) ($f['path'] ?? ''),
                    'name' => (string) ($f['name'] ?? 'file'),
                    'size' => (int) ($f['size'] ?? 0),
                    'mime' => (string) ($f['mime'] ?? ''),
                    'url' => isset($f['path']) ? \App\Support\MediaStore::url($f['path']) : null,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** The season's reports and what each is made from: who may open and make them, and the lots and the crew to choose from. */
    public static function reports($s): JsonResponse
    {
        $money = ! MoneyView::hidden();
        $all = Tier::scheduleCan($s, 'reportsAll');
        $rung = $all ? null : Tier::scheduleUnlocksAt($s, 'reportsAll');
        // Each lot's own count word: a tree's age, DAT once a sown lot is transplanted, else what the lot or the season keeps.
        [, $moved] = \App\Support\LotCalendar::effectiveAnchors($s);
        $count = function ($lot) use ($s, $moved) {
            $type = strtoupper((string) $lot->dayType);

            return match (true) {
                $type === 'TREE' || CropStages::isPerennial($lot->crop ?? null) => 'AGE',
                isset($moved[$lot->id]) && ! in_array($type, ['DAP', 'DAS'], true) => 'DAT',
                default => $type ?: strtoupper((string) ($s->dayType ?: 'DAS')),
            };
        };

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'symbol' => Region::symbol(),
            'mayMake' => WorkerContext::canWriteModule('reports'),
            'money' => $money,
            'lock' => $all ? null : Tier::say($rung, 'The {report} comes with {plan}. Choose a plan above yours to open it.'),
            'dayType' => (string) ($s->dayType ?: 'DAS'),
            'chat' => WorkerContext::canUseModule('ai'),
            'lots' => $s->lots->map(fn ($l) => [
                'id' => (int) $l->id,
                'name' => (string) $l->lotName,
                'crop' => CropStages::label($l->crop) ?: 'No crop set',
                'variety' => (string) $l->variety,
                'count' => $count($l),
                'harvested' => $l->harvestedAt?->format('M j'),
            ])->values()->all(),
            'workers' => ! $money ? [] : $s->workers->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->workerName, 'rate' => (float) $w->costPerHalfDay])->values()->all(),
            'kinds' => array_map(fn ($key, $k) => ['key' => (string) $key, 'icon' => $k['icon'], 'label' => $k['label']], array_keys(\App\Models\AsInventoryItem::KINDS), \App\Models\AsInventoryItem::KINDS),
        ]);
    }

    /** What a season keeps in its shed: the items, every change to them, and what each batch cost. */
    public static function inventory($s, array $shelf): JsonResponse
    {
        $pen = WorkerContext::canWriteModule('inventory');
        $list = fn (array $map) => array_map(fn ($key, $v) => ['key' => (string) $key] + $v, array_keys($map), $map);

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'closed' => $s->isLocked(),
            'viewOnly' => ! $pen,
            'mayWrite' => $pen && ! $s->isLocked(),
            'symbol' => Region::symbol(),
            'units' => $list(\App\Models\AsInventoryItem::UNITS),
            'kinds' => $list(\App\Models\AsInventoryItem::KINDS),
            'items' => $shelf['items'],
            'moves' => $shelf['moves'],
            'pricing' => array_values($shelf['pricing']),
            'done' => (int) $shelf['doneActivities'],
            'first' => $shelf['firstActivityDate'],
        ]);
    }

    /** Where every lot's crop is on a day: the stage, what it asks for, and the reading Anee gave when she was asked. */
    public static function growth($s, \Carbon\Carbon $on, array $rows): JsonResponse
    {
        $locked = ! Tier::scheduleCan($s, 'ai');

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'on' => $on->toDateString(),
            'today' => $on->isToday(),
            'closed' => $s->isLocked(),
            'lock' => $locked ? Tier::say(Tier::scheduleUnlocksAt($s, 'ai'), "Realign by Anee comes with {plan}. Add Anee and she reads your lot's whole history to say where the crop really is.") : null,
            'price' => \App\Support\AiPricing::credits('realign'),
            'chat' => ! $locked && WorkerContext::canUseModule('ai'),
            'lots' => array_map(function ($r) {
                $age = $r['age'];
                $st = $r['blocked'] ? null : $r['stage'];
                $months = ($age['counter'] ?? '') === 'AGE';
                $years = $months ? intdiv((int) $age['day'], 12) : 0;
                $unit = $st['unit'] ?? 'day';

                return [
                    'id' => (int) $r['lot']->id,
                    'name' => (string) $r['lot']->lotName,
                    'icon' => (string) $r['icon'],
                    'crop' => $r['cropLabel'] ?: 'No crop set',
                    'mode' => \App\Http\Controllers\Manager\GrowthStageController::counterSays($r['lot']->dayType),
                    'age' => $r['age'] ? (string) ($years >= 2 ? $years : $r['age']['day']) : null,
                    'ageSays' => ! $r['age'] ? '' : ($months ? ($years >= 2 ? 'years old' : 'months') : (string) $r['age']['counter']),
                    'counter' => (string) ($r['age']['counter'] ?? ''),
                    'blocked' => $r['blocked'],
                    'stage' => $st['label'] ?? '',
                    'what' => $st['what'] ?? '',
                    'progress' => $st['progress'] ?? null,
                    'next' => ! $st ? '' : ucfirst($unit) . ' ' . ($st['dayInStage'] + 1) . ' of this stage · ' . ($st['next']
                        ? $st['next']['label'] . ' in about ' . $st['next']['inDays'] . ' ' . Str::plural($unit, $st['next']['inDays'])
                        : ($unit === 'month' ? 'last stage' : 'harvest window')),
                    'needs' => ! $r['tips']['do'] ? (string) ($st['needs'] ?? '') : '',
                    'do' => array_values($r['tips']['do']),
                    'watch' => array_values($r['tips']['watch']),
                    'steps' => array_map(fn ($t) => ['label' => (string) $t['label'], 'from' => (int) $t['from'], 'now' => (bool) $t['isNow'], 'past' => (bool) $t['isPast']], array_values($r['timeline'])),
                    'tree' => (bool) $r['isTree'],
                    'calendar' => $st ? trim($r['age']['counter'] . ' ' . $r['age']['day'] . ': ' . $st['label']) : '',
                    'reading' => self::reading($r['realign']),
                ];
            }, $rows),
        ]);
    }

    /** One of Anee's readings with every part it may have, whatever its age: an old one lacks the later parts. */
    public static function reading(?array $r): ?array
    {
        if (! $r) {
            return null;
        }
        $list = fn (string $k) => array_values(array_map('strval', (array) ($r[$k] ?? [])));

        return [
            'shift' => (int) ($r['shiftDays'] ?? 0),
            'at' => (string) ($r['at'] ?? $r['asOf'] ?? ''),
            'summary' => (string) ($r['summary'] ?? ''),
            'run' => (int) ($r['runId'] ?? 0),
            'stage' => (string) ($r['stageLabel'] ?? ''),
            'day' => (int) ($r['physiologicalDay'] ?? (($r['calendarDay'] ?? 0) + ($r['shiftDays'] ?? 0))),
            'calendarDay' => (int) ($r['calendarDay'] ?? 0),
            'calendarStage' => (string) ($r['calendarStageLabel'] ?? ''),
            'counter' => (string) ($r['counter'] ?? 'Day'),
            'sure' => max(0, min(100, (int) ($r['confidence'] ?? 0))),
            'why' => $list('reasons'),
            'do' => $list('recommendations'),
            'watch' => $list('watch'),
            'maturity' => (int) ($r['maturity'] ?? 0),
            'stages' => array_values($r['stages'] ?? []),
        ];
    }

    /** The forecast of every place a season has lots in, six days and the hours of each. */
    public static function seasonWeather($s, array $data): JsonResponse
    {
        $pick = fn ($a, array $keys) => array_intersect_key((array) $a, array_flip($keys));
        $ph = Region::ph();
        $places = [];
        foreach ($data['locations'] as $key => $l) {
            if (empty($l['ok'])) {
                continue;
            }
            $places[] = [
                'place' => (string) ($l['place'] ?? ''),
                'fetchedAt' => $l['fetchedAt'] ?? null,
                'now' => empty($l['now']) ? null : $pick($l['now'], ['temp', 'feels', 'code', 'isDay', 'text']),
                'lots' => collect($data['lots'])->where('locationKey', $key)->pluck('name')->values()->all(),
                'days' => array_map(fn ($d) => $pick($d, ['dow', 'date', 'isToday', 'code', 'text', 'max', 'min', 'pop', 'locked']), $l['days'] ?? []),
                'hours' => (object) array_map(fn ($rows) => array_map(fn ($h) => $pick($h, ['hour', 'code', 'text', 'night', 'temp', 'pop', 'isNow']), $rows), $l['hoursByDay'] ?? []),
            ];
        }
        $at = Region::address();

        return self::send([
            'id' => (int) $s->id,
            'title' => (string) $s->title,
            'philippines' => $ph,
            'skies' => (object) \App\Models\AsWeatherScene::map(),
            'places' => $places,
            'lock' => Tier::say(Tier::scheduleUnlocksAt($s, 'weatherDays'), 'The full forecast comes with {plan}. Your plan shows today and tomorrow.'),
            'needs' => $ph ? 'town and province' : strtolower(($at['city']['label'] ?? 'city') . ' and ' . ($at['region']['label'] ?? 'state')),
        ]);
    }

    /** The five day forecast and what each sky is called, for the greeting and the season cards. */
    public static function weather(array $data): JsonResponse
    {
        $pick = fn ($a, array $keys) => $a ? array_intersect_key((array) $a, array_flip($keys)) : null;
        $data['locations'] = (object) array_map(fn ($l) => $l + ['days' => []], array_map(fn ($l) => array_merge($l, [
            'days' => array_map(fn ($d) => $pick($d, ['dow', 'date', 'code', 'max', 'min', 'pop', 'locked']), $l['days'] ?? []),
            'now' => $pick($l['now'] ?? null, ['temp', 'feels', 'code', 'isDay', 'text']),
        ]), $data['locations']));
        $data['schedules'] = (object) $data['schedules'];
        $data['skies'] = (object) \App\Models\AsWeatherScene::map();
        $data['philippines'] = Region::ph();

        return self::send($data);
    }
}
