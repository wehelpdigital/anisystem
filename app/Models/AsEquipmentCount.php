<?php

namespace App\Models;

/** A count of everything the farm owns, ideally once a cropping; optionally named for a season (2026-12-24). */
class AsEquipmentCount extends BaseModel
{
    protected $table = 'as_equipment_counts';

    protected $fillable = ['userId', 'croppingScheduleId', 'title', 'countedOn', 'status', 'note', 'summary', 'createdBy', 'finishedAt', 'deleteStatus'];

    protected $casts = [
        'countedOn' => 'date:Y-m-d',
        'summary' => 'array',
        'finishedAt' => 'datetime:Y-m-d H:i:s',
        'deleteStatus' => 'integer',
    ];
}
