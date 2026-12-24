<?php

namespace App\Models;

/** A thing given to a person on Global Workers, who answers for it until it is returned (2026-12-24). */
class AsEquipmentAssignment extends BaseModel
{
    protected $table = 'as_equipment_assignments';

    public const RETURN_STATES = ['good', 'damaged', 'lost'];

    protected $fillable = [
        'userId', 'equipmentId', 'globalWorkerId', 'qty', 'givenOn', 'dueOn', 'givenNote', 'returnedOn', 'returnedQty',
        'returnState', 'returnNote', 'images', 'givenBy', 'returnedBy', 'deleteStatus',
    ];

    protected $casts = [
        'qty' => 'integer',
        'returnedQty' => 'integer',
        'givenOn' => 'datetime:Y-m-d H:i:s',
        'returnedOn' => 'datetime:Y-m-d H:i:s',
        'dueOn' => 'date:Y-m-d',
        'images' => 'array',
        'deleteStatus' => 'integer',
    ];
}
