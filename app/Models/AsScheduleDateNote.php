<?php

namespace App\Models;

class AsScheduleDateNote extends BaseModel
{
    protected $table = 'as_schedule_date_notes';

    protected $fillable = [
        'croppingScheduleId',
        'versionId',
        'noteDate',
        'noteContent',
        'media',
        'lotId',
        'activityId',
        'deleteStatus',
    ];

    protected $casts = [
        'noteDate'     => 'date:Y-m-d',
        'media'        => 'array',
        'deleteStatus' => 'integer',
    ];

    /** The rows this note speaks for when byDay() read several of one day as one. */
    public array $dayIds = [];

    /**
     * The notes of each day as ONE note, keyed Y-m-d.
     *
     * A plan brought into a season writes a note per lot, so a day can hold
     * several, while every page that shows a day has room for one. Taking the
     * last one hid the others, and saving wrote over a note nobody could see.
     * So a day's notes are read together: the same words once, each under the
     * names of its lots when the lots differ. Saving sends dayIds back and the
     * rows become the one that was read (ActivityController::saveDateNote).
     *
     * @param  \Illuminate\Support\Collection<int, self>  $notes
     * @return \Illuminate\Support\Collection<string, self>
     */
    public static function byDay($notes)
    {
        $days = collect($notes)->sortBy('id')->groupBy(fn ($n) => $n->noteDate->format('Y-m-d'));
        $lotIds = $days->filter(fn ($g) => $g->count() > 1)->flatten(1)->pluck('lotId')->filter()->unique();
        $lots = $lotIds->isEmpty() ? collect() : AsScheduleLot::whereIn('id', $lotIds)->pluck('lotName', 'id');

        return $days->map(function ($group) use ($lots) {
            $one = clone $group->first();
            $one->dayIds = $group->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            if ($group->count() === 1) {
                return $one;
            }
            $named = $group->pluck('lotId')->unique()->count() > 1;
            $one->noteContent = $group
                ->filter(fn ($n) => trim((string) $n->noteContent) !== '')
                ->groupBy(fn ($n) => trim((string) $n->noteContent))
                ->map(function ($same, $words) use ($lots, $named) {
                    $names = $named ? $same->map(fn ($n) => $lots[$n->lotId] ?? null)->filter()->unique()->implode(', ') : '';

                    return ($names !== '' ? '<p><strong>' . e($names) . '</strong></p>' : '') . $words;
                })
                ->implode('');
            $one->media = $group->flatMap(fn ($n) => is_array($n->media) ? $n->media : [])->values()->all() ?: null;
            $one->lotId = $named ? null : $one->lotId;

            return $one;
        });
    }

    public function scopeForSchedule($q, $scheduleId)
    {
        return $q->where('croppingScheduleId', $scheduleId);
    }

    public function scopeForVersion($q, $versionId)
    {
        return $q->where('versionId', $versionId);
    }

    public function schedule()
    {
        return $this->belongsTo(AsCroppingSchedule::class, 'croppingScheduleId');
    }

    public function version()
    {
        return $this->belongsTo(AsScheduleActivityVersion::class, 'versionId');
    }
}
