<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * Enforce append-only immutability on the stock movement ledger.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Stock movements are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stock movements are immutable and cannot be deleted.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_delta_base' => 'integer',
            'balance_after_base' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Catalog item for this movement.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /**
     * Batch affected by this movement.
     *
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    /**
     * Staff member who executed the movement.
     *
     * @return BelongsTo<User, $this>
     */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    /**
     * Supervisor who authorized write-off or void reversal, if applicable.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
