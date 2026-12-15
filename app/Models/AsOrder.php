<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A purchase paid by hand: a plan or a pack of credits, from the moment the
 * buyer picks how to pay to the decision on the proof they sent. See the
 * as_orders migration and App\Services\OrderService.
 */
class AsOrder extends Model
{
    protected $table = 'as_orders';

    public const AWAITING = 'awaiting';   // picked how to pay; nothing sent yet

    public const REVIEW = 'review';       // proof sent, waiting for a decision

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const REVOKED = 'revoked';

    public const CANCELLED = 'cancelled';  // abandoned before any proof

    protected $fillable = [
        'orderNumber', 'userId', 'kind', 'itemKey', 'itemName', 'tier', 'period', 'days', 'months',
        'packId', 'credits', 'currency', 'price', 'fee', 'total', 'method', 'status',
        'refNumber', 'proofKind', 'proofFileId', 'proofSha', 'buyerNote', 'submittedAt',
        'aiStatus', 'aiScore', 'aiReport', 'aiCheckedAt',
        'decidedBy', 'approvedAt', 'rejectedAt', 'rejectReason', 'revokedAt', 'revokedBy', 'revokeReason', 'effect',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'fee' => 'decimal:2',
        'total' => 'decimal:2',
        'aiReport' => 'array',
        'effect' => 'array',
        'submittedAt' => 'datetime',
        'aiCheckedAt' => 'datetime',
        'approvedAt' => 'datetime',
        'rejectedAt' => 'datetime',
        'revokedAt' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'userId');
    }

    public function isPlan(): bool
    {
        return $this->kind === 'plan';
    }

    /** The item as the buyer reads it: older plan orders were stored as "Uhay (monthly)", shown as "Uhay plan" (2026-12-16, no month named in the app). */
    public function shownName(): string
    {
        return (string) preg_replace('/ \((?:monthly|yearly)\)$/', ' plan', (string) $this->itemName);
    }

    /** An add-on bought apart from a plan (the field helpers pack). */
    public function isAddon(): bool
    {
        return $this->kind === 'addon';
    }

    /** How the buyer's own screens name the state. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::AWAITING => 'Waiting for your payment',
            self::REVIEW => 'Being reviewed',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Not approved',
            self::REVOKED => 'Revoked',
            self::CANCELLED => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }

    /**
     * How it was paid, in the BUYER's words: the checkout, My Subscription
     * and the order emails. The QR is never called GCash to a buyer (the
     * owner, 2026-10-17): it is a QR Ph code any bank or wallet app pays.
     */
    public function methodLabel(): string
    {
        return match ($this->method) {
            'gcash' => 'QR code',
            'bank' => 'Bank transfer',
            'paypal' => 'PayPal',
            default => ucfirst((string) $this->method),
        };
    }

    /** How it was paid, for staff: which account the money reached. */
    public function staffMethodLabel(): string
    {
        return $this->method === 'gcash' ? 'GCash (QR)' : $this->methodLabel();
    }
}
