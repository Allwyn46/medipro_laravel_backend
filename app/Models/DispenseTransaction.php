<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DispenseTransaction extends Model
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
            'total_amount' => 'float',
            'paid_amount' => 'float',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Patient lead associated with this transaction.
     *
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Doctor associated with clinic-use issue, if applicable.
     *
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * Staff user who performed the dispense.
     *
     * @return BelongsTo<User, $this>
     */
    public function dispenser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensed_by');
    }

    /**
     * Supervisor who voided the transaction, if voided.
     *
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Batch-level line items issued in this transaction.
     *
     * @return HasMany<DispenseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DispenseItem::class, 'transaction_id');
    }

    /**
     * Installment / settlement payments recorded against this transaction.
     *
     * @return HasMany<DispensePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(DispensePayment::class, 'transaction_id')->orderByDesc('paid_at');
    }
}
