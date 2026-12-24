<?php

namespace App\Models;

/**
 * One thing the farm owns, or a group of the same thing (12 drums), above the seasons (2026-12-24). Its type comes
 * from App\Support\EquipmentTypes. How many are out with workers is read from the open assignments, never stored.
 */
class AsEquipment extends BaseModel
{
    protected $table = 'as_equipment';

    public const CONDITIONS = [
        'good' => 'Good',
        'fair' => 'Still works, worn',
        'repair' => 'Needs repair',
        'broken' => 'Broken',
    ];

    protected $fillable = [
        'userId', 'type', 'name', 'qty', 'unit', 'brand', 'model', 'serialNo', 'spec', 'keptAt', 'boughtOn', 'price',
        'condition', 'images', 'notes', 'createdBy', 'deleteStatus',
    ];

    protected $casts = [
        'qty' => 'integer',
        'price' => 'decimal:2',
        'boughtOn' => 'date:Y-m-d',
        'images' => 'array',
        'deleteStatus' => 'integer',
    ];
}
