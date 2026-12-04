<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DispenseItem extends Model
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_base' => 'integer',
            'unit_price_base' => 'float',
            'line_total' => 'float',
            'dosage_slots' => 'array',
        ];
    }

    /**
     * Parent dispensary transaction.
     *
     * @return BelongsTo<DispenseTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(DispenseTransaction::class, 'transaction_id');
    }

    /**
     * Catalog item dispensed.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /**
     * Exact batch deducted for traceability.
     *
     * @return BelongsTo<InventoryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }
}
