<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing in a count: how many there should be, how many were out with workers, how many were found. */
class AsEquipmentCountLine extends Model
{
    protected $table = 'as_equipment_count_lines';

    protected $fillable = ['countId', 'equipmentId', 'expectedQty', 'outQty', 'foundQty', 'note'];

    protected $casts = [
        'expectedQty' => 'integer',
        'outQty' => 'integer',
        'foundQty' => 'integer',
    ];
}
