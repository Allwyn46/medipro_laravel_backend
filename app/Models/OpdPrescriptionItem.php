<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdPrescriptionItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'duration_days' => 'integer',
            'qty_base' => 'integer',
            'dosage_slots' => 'array',
        ];
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(OpdConsultation::class, 'opd_consultation_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function linkedTransaction(): BelongsTo
    {
        return $this->belongsTo(DispenseTransaction::class, 'linked_dispense_transaction_id');
    }
}
