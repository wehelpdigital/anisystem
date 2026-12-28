<?php

namespace App\Models;

class AsScheduleActivity extends BaseModel
{
    protected $table = 'as_schedule_activities';

    /**
     * Canonical catalog of activity types. Keys are the slugs stored in the
     * activityType column, values are the human-readable labels rendered in
     * the UI. Single source of truth — controller validation, view rendering,
     * the modal select, and the auto-categorizer all read from here.
     */
    public const ACTIVITY_TYPES = [
        'equipment_prep' => 'Equipment Preparation',
        'land_prep'      => 'Land Preparation',
        'seed_treatment' => 'Seed Treatment',
        'planting'       => 'Planting',
        'irrigation'     => 'Irrigation',
        'service'        => 'Service',
        'fertilizer'     => 'Fertilizer (Granular)',
        'foliar_spray'   => 'Foliar Spray',
        'herbicide'      => 'Herbicide',
        'pesticide'      => 'Pesticide / Insecticide',
        'copper_fungicide' => 'Copper Fungicide / Bactericide',
        'fungicide'      => 'Fungicide',
        'microbial'      => 'Microbial / Bio',
        'harvest'        => 'Harvest',
        'monitoring'     => 'Monitoring',
        // Paid work priced per worker rather than by the length of the task:
        // who was there, for how much of the day, and at what rate.
        'worker_payroll' => 'Worker Checklist',
        // Things a day needs that are nobody's task and nobody's wage: a
        // permit to collect, a delivery to chase, a payment to make. Each
        // line can carry money, and ticking it is what makes that money real.
        'reminder_checklist' => 'Reminder Checklist',
        'other'          => 'Other',
    ];

    /** The task types a sprayer carries; these ask where the spray goes (2026-10-07). */
    public const SPRAY_TYPES = ['foliar_spray', 'herbicide', 'pesticide', 'copper_fungicide', 'fungicide', 'microbial'];

    /** Where the spray goes. Several may be picked; the order is the order shown. */
    public const SPRAY_DIRECTIONS = [
        'below' => 'From below, at the base',
        'under' => 'Under the leaves',
        'canopy' => 'Over the canopy',
        'whole' => 'The whole plant, top to bottom',
        'rows' => 'Between the rows',
        'soil' => 'On the soil',
        'spot' => 'Spot spray only',
        'bunch' => 'On the fruit or bunch',
    ];

    /**
     * Water-task catalog for irrigation-type activities (activityType =
     * 'irrigation'). slug => label, plus a color for the card badge.
     */
    public const WATER_TASKS = [
        'irrigate'      => 'Irrigate',
        'maintain'      => 'Maintain water',
        'overflow'      => 'Overflow',
        'drain'         => 'Drain',
        'drain_water'   => 'Drain water',
        'no_irrigation' => 'No irrigation',
        'let_subside'   => 'Let subside',
    ];

    public const WATER_TASK_COLORS = [
        'irrigate'      => '#2f8fd8',
        'maintain'      => '#1aa3a3',
        'overflow'      => '#7c6bd6',
        'drain'         => '#c1873b',
        'drain_water'   => '#c1873b',
        'no_irrigation' => '#8a95a8',
        'let_subside'   => '#5a8f4c',
    ];

    protected $fillable = [
        'croppingScheduleId',
        'versionId',
        'sourceActivityId',
        'activityTitle',
        'targetDate',
        'targetEndDate',
        'priority',
        'activityType',
        'extraTypes',
        'sprayDirections',
        'waterTask',
        'servicePrice',
        'isDayZero',
        'isTransplant',
        'isDraft',
        'isHidden',
        'isDone',
        'markerColor',
        'description',
        'imagePath',
        'imagePaths',
        'tags',
        'reminders',
        'timeRequired',
        'workerChecklist',
        'workerSelfCheck',
        'sequenceOrder',
        'deleteStatus',
    ];

    protected $casts = [
        'workerChecklist' => 'boolean',
        'workerSelfCheck' => 'boolean',
        'targetDate' => 'date:Y-m-d',
        'targetEndDate' => 'date:Y-m-d',
        'servicePrice' => 'decimal:2',
        'extraTypes' => 'array',
        'sprayDirections' => 'array',
        'imagePaths' => 'array',
        'tags' => 'array',
        'reminders' => 'array',
        'markerColor' => 'integer',
        'isDayZero' => 'boolean',
        'isTransplant' => 'boolean',
        'isDraft' => 'boolean',
        'isHidden' => 'boolean',
        'isDone' => 'boolean',
        'sequenceOrder' => 'integer',
        'deleteStatus' => 'integer',
    ];

    /**
     * Every type this task is, primary first.
     *
     * A knapsack can hold a fungicide and an insecticide at once, and a task
     * that could only be one thing forced that into two records or a lie.
     * The primary still decides colour, tab and filter; the rest ride along.
     *
     * @return list<string>
     */
    public function typeSlugs(): array
    {
        $all = array_merge(
            [$this->activityType],
            is_array($this->extraTypes) ? $this->extraTypes : []
        );

        return array_values(array_unique(array_filter($all, fn ($t) => filled($t))));
    }

    /** The labels for typeSlugs(), for anywhere a person reads them. */
    public function typeLabels(): array
    {
        return array_map(fn ($t) => self::ACTIVITY_TYPES[$t] ?? $t, $this->typeSlugs());
    }

    public function schedule()
    {
        return $this->belongsTo(AsCroppingSchedule::class, 'croppingScheduleId');
    }

    /**
     * The checklist, cleaned up: every line has text, a kind and an amount,
     * whatever shape it was stored in. Reading it anywhere else can then be
     * a loop and nothing more.
     *
     * @return array<int, array{text: string, kind: string, amount: float, done: bool}>
     */
    public function reminderList(): array
    {
        $out = [];
        foreach ((array) ($this->reminders ?? []) as $row) {
            $text = trim((string) ($row['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $kind = in_array($row['kind'] ?? '', ['expense', 'income'], true) ? $row['kind'] : 'none';
            $out[] = [
                'text' => $text,
                'kind' => $kind,
                'amount' => $kind === 'none' ? 0.0 : round((float) ($row['amount'] ?? 0), 2),
                'done' => (bool) ($row['done'] ?? false),
            ];
        }

        return $out;
    }

    /** What the ticked lines add up to, one way or the other. */
    public function reminderTotal(string $kind): float
    {
        return (float) array_sum(array_map(
            fn ($r) => $r['done'] && $r['kind'] === $kind ? $r['amount'] : 0,
            $this->reminderList()
        ));
    }

    public function isReminderChecklist(): bool
    {
        return $this->activityType === 'reminder_checklist';
    }

    /** What one worker on this activity is owed. */
    public function workerPay(AsScheduleWorker $worker): float
    {
        $pivot = $worker->pivot ?? null;
        $custom = $pivot?->salaryAmount;
        if ($custom !== null && $custom !== '') {
            return (float) $custom;          // an agreed figure beats any rule
        }

        $half = (float) ($worker->costPerHalfDay ?? 0);

        // A worker checklist is a day's attendance, not a slice of a task:
        // being on the list means a day's pay. Half and whole simply do not
        // apply there, which is why the checklist never asks.
        if ($this->activityType === 'worker_payroll') {
            return $half * 2;
        }

        $part = $this->dayPartFor($worker);
        if ($part === null) {
            return 0.0;                      // no basis to work one out
        }

        return $part === 'half' ? $half : $half * 2;
    }

    /**
     * Half a day, a whole one, or neither.
     *
     * Their own answer where the checklist has one; otherwise however long the
     * task itself is. A task marked "N/A" has no length to inherit — that is
     * what N/A means — so nothing is assumed and nothing is charged. Guessing
     * half a day there quietly put money on days nobody had costed.
     */
    public function dayPartFor(AsScheduleWorker $worker): ?string
    {
        $chosen = $worker->pivot->dayPart ?? null;
        if ($chosen === 'half' || $chosen === 'whole') {
            return $chosen;
        }

        return in_array($this->timeRequired, ['half', 'whole'], true) ? $this->timeRequired : null;
    }

    /** The wage bill for this activity. */
    public function labourTotal(): float
    {
        return (float) $this->workers->sum(fn ($w) => $this->workerPay($w));
    }

    /**
     * What this activity's materials and services cost: every line with a
     * price, quantity times price. A line taken from the shed with no price
     * of its own costs nothing here -- that stock was paid for when it came
     * in, and the day it came in carries that (see the day's cash).
     */
    public function materialsTotal(): float
    {
        return round((float) $this->items->sum(fn ($it) => (float) ($it->unitPrice ?? 0) * (float) ($it->quantity ?? 0)), 2);
    }

    /**
     * What the task costs besides its wages: its priced lines, and a service
     * task's own price (a tractor, a sprayer for hire). The day's cash pill
     * reads this (2026-10-22, the owner: the day's "cash to prepare" must be
     * its whole cost); it counted the lines only, so a hired service never
     * reached the day's figure although every report counts it.
     */
    public function goodsTotal(): float
    {
        $service = $this->activityType === 'service' ? (float) ($this->servicePrice ?? 0) : 0.0;

        return round($this->materialsTotal() + $service, 2);
    }

    /**
     * An errand list's money still to spend: the expense errands not ticked
     * yet. A ticked one is already an extra expense on its day, so it is not
     * counted twice; income errands are money coming in, not cash to prepare.
     */
    public function errandSpend(): float
    {
        if ($this->activityType !== 'reminder_checklist' || ! is_array($this->reminders)) {
            return 0.0;
        }

        return round((float) collect($this->reminders)
            ->filter(fn ($r) => is_array($r) && ($r['kind'] ?? '') === 'expense' && empty($r['done']))
            ->sum(fn ($r) => (float) ($r['amount'] ?? 0)), 2);
    }

    public function version()
    {
        return $this->belongsTo(AsScheduleActivityVersion::class, 'versionId');
    }

    public function sourceActivity()
    {
        return $this->belongsTo(self::class, 'sourceActivityId');
    }

    public function scopeForVersion($q, $versionId)
    {
        return $q->where('versionId', $versionId);
    }

    public function items()
    {
        return $this->hasMany(AsScheduleActivityItem::class, 'activityId')->where('as_schedule_activity_items.deleteStatus', 1);
    }

    public function lots()
    {
        return $this->belongsToMany(
            AsScheduleLot::class,
            'as_schedule_activity_lots',
            'activityId',
            'lotId'
        );
    }

    /**
     * Does this task keep a tick-list of who actually worked it?
     *
     * A payroll day always has, because that is what it is for. Any other
     * task can be asked to, and then the same list decides the same thing:
     * who gets paid for the day.
     */
    public function hasWorkerChecklist(): bool
    {
        return $this->activityType === 'worker_payroll' || (bool) $this->workerChecklist;
    }

    public function workers()
    {
        return $this->belongsToMany(
            AsScheduleWorker::class,
            'as_schedule_activity_workers',
            'activityId',
            'workerId'
        // Whether they were on it for a whole day or a half, and what was
        // agreed if it was not their usual rate.
        )->withPivot(['dayPart', 'salaryAmount']);
    }

    /**
     * This task's workers, ready to be put on a copy of it: a half day stays a half day and an agreed pay stays
     * agreed. A bare list of ids lost both (2026-12-29). $map turns old worker ids into new ones (a copied season);
     * a worker it does not know is left out.
     */
    public function workersForCopy(?array $map = null): array
    {
        $rows = [];
        foreach ($this->workers as $w) {
            $id = $map === null ? $w->id : ($map[$w->id] ?? null);
            if ($id) {
                $rows[$id] = ['dayPart' => $w->pivot->dayPart, 'salaryAmount' => $w->pivot->salaryAmount];
            }
        }

        return $rows;
    }

    /**
     * Public URL for the activity's reference image (or null if none).
     *
     * Through MediaStore, which is the one place that knows where a path
     * lives: the upload has gone to the mother app (an mm: path) since the
     * media store arrived, and asset('storage/mm:...') was a broken picture
     * on every activity that had one.
     */
    public function imageUrl(): ?string
    {
        if (empty($this->imagePath)) return null;
        return \App\Support\MediaStore::url($this->imagePath);
    }

    /**
     * Absolute filesystem path for embedding via base64 (used by
     * server-rendered printable documents where remote URLs would
     * round-trip via headless Chrome). Returns null if file is missing.
     */
    public function imageAbsolutePath(): ?string
    {
        return \App\Support\MediaStore::localCopy($this->imagePath);
    }

    /**
     * All reference-image paths — the JSON list if present, else the single
     * legacy imagePath. Always an array (possibly empty).
     *
     * @return array<int, string>
     */
    public function imagePathList(): array
    {
        if (! empty($this->imagePaths) && is_array($this->imagePaths)) {
            return array_values(array_filter($this->imagePaths));
        }
        return array_values(array_filter([$this->imagePath]));
    }

    /** File endings that mean "this one moves". */
    public const CLIP_EXTENSIONS = ['mp4', 'mov', 'm4v', 'webm', 'ogv', '3gp'];

    /**
     * Reference files as [{path, url, kind}] for the front-end.
     *
     * Photos and clips share the one list. A clip is not a different KIND of
     * attachment to an activity — it is the same "here is what I mean", just
     * moving — so it needed no column of its own; the file ending says which
     * it is, and the form shows each under its own heading.
     *
     * The address goes through MediaStore because half of these paths live on
     * the mother app now, and asset() would have pointed every one of those
     * at a file this host does not have.
     *
     * @return array<int, array{path:string, url:string, kind:string}>
     */
    public function imageList(): array
    {
        return array_map(function ($p) {
            $ext = strtolower(pathinfo((string) $p, PATHINFO_EXTENSION));
            // Voice notes are saved as .weba on purpose: the list keeps only
            // paths, so the extension carries "this is audio" across reloads.
            $voice = in_array($ext, ['weba', 'm4a', 'mp3', 'ogg', 'oga', 'wav', 'aac', 'opus'], true);
            return [
                'path' => $p,
                'url' => \App\Support\MediaStore::url($p),
                'kind' => $voice ? 'audio' : (in_array($ext, self::CLIP_EXTENSIONS, true) ? 'video' : 'image'),
            ];
        }, $this->imagePathList());
    }

    /** Label + color for an irrigation activity's water task (or null). */
    public function waterTaskMeta(): ?array
    {
        if ($this->activityType !== 'irrigation') return null;
        $slug = $this->waterTask && isset(self::WATER_TASKS[$this->waterTask]) ? $this->waterTask : 'irrigate';
        return [
            'slug' => $slug,
            'label' => self::WATER_TASKS[$slug],
            'color' => self::WATER_TASK_COLORS[$slug] ?? '#2f8fd8',
        ];
    }
}
