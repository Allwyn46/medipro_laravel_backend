<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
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
            'units_per_pack' => 'integer',
            'selling_price_base' => 'float',
            'reorder_level_base' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Batches belonging to this catalog item.
     *
     * @return HasMany<InventoryBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class, 'item_id');
    }

    /**
     * Stock ledger entries for this item.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'item_id')->latest('id');
    }

    /**
     * Staff member who created the item.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Format integer base units alongside pack breakdown when applicable.
     */
    public function formatQuantity(int $qtyBase): string
    {
        $perPack = max(1, (int) $this->units_per_pack);
        if (! $this->pack_unit_name || $perPack <= 1) {
            return "{$qtyBase} {$this->base_unit_name}";
        }

        $packs = intdiv($qtyBase, $perPack);
        $loose = $qtyBase % $perPack;

        if ($packs > 0 && $loose > 0) {
            return "{$packs} {$this->pack_unit_name} + {$loose} {$this->base_unit_name} ({$qtyBase})";
        }
        if ($packs > 0) {
            return "{$packs} {$this->pack_unit_name} ({$qtyBase} {$this->base_unit_name})";
        }

        return "{$qtyBase} {$this->base_unit_name}";
    }
}
