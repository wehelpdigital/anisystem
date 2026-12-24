<?php

namespace App\Models;

/** The logger: one line for everything that happened to a thing (added, given, returned, counted, lost...). */
class AsEquipmentLog extends BaseModel
{
    protected $table = 'as_equipment_logs';

    protected $fillable = ['userId', 'equipmentId', 'action', 'qty', 'globalWorkerId', 'assignmentId', 'countId', 'note', 'byUserId', 'happenedAt'];

    protected $casts = [
        'qty' => 'integer',
        'happenedAt' => 'datetime:Y-m-d H:i:s',
    ];
}
