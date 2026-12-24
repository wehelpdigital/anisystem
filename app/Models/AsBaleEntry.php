<?php

namespace App\Models;

/**
 * One money movement on a worker's bale (salary advance), 2026-12-24: an advance the farm lent, or a payment back.
 * Written by hand in the season's Bale Record (source 'hand'), or by a task that takes part of the worker's pay
 * (source 'wage', activityId). What a person still owes is read by App\Support\Bale, never stored.
 */
class AsBaleEntry extends BaseModel
{
    protected $table = 'as_bale_entries';

    public const KINDS = ['advance', 'payment'];

    /** How the money moved. 'pay' (taken from their pay) is a payment's only. */
    public const METHODS = [
        'cash' => 'Cash',
        'gcash' => 'GCash or e-wallet',
        'bank' => 'Bank transfer',
        'goods' => 'Goods, like rice',
        'pay' => 'Taken from their pay',
        'other' => 'Other',
    ];

    protected $fillable = [
        'userId', 'croppingScheduleId', 'scheduleWorkerId', 'globalWorkerId', 'kind', 'source', 'activityId',
        'amount', 'entryDate', 'method', 'note', 'images', 'createdBy', 'deleteStatus',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'entryDate' => 'date:Y-m-d',
        'images' => 'array',
        'deleteStatus' => 'integer',
    ];
}
