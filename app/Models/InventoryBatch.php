<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $appends = [
        'expiryStatus',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expiry_date' => 'date:Y-m-d',
            'qty_received_base' => 'integer',
            'qty_remaining_base' => 'integer',
            'unit_cost_base' => 'float',
            'received_at' => 'datetime',
            'is_quarantined' => 'boolean',
        ];
    }

    /**
     * Parent catalog item.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /**
     * Staff member who logged this batch intake.
     *
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * Stock movements linked to this batch.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'batch_id');
    }

    /**
     * Determine expiry state (`expired`, `expiring_30`, `expiring_90`, `good`, `none`, or `quarantined`).
     */
    public function getExpiryStatusAttribute(): string
    {
        if ($this->is_quarantined) {
            return 'quarantined';
        }

        if (! $this->expiry_date) {
            return 'none';
        }

        $today = Carbon::today();
        $expiry = Carbon::parse($this->expiry_date)->startOfDay();

        if ($expiry->lt($today)) {
            return 'expired';
        }

        $days = $today->diffInDays($expiry, false);
        if ($days <= 30) {
            return 'expiring_30';
        }
        if ($days <= 90) {
            return 'expiring_90';
        }

        return 'good';
    }
}
