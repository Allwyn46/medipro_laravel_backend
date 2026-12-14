<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array<string>|bool
     */
    protected $guarded = [];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'createdAt',
        'lastContactDate',
        'paymentStatus',
        'paidAmount',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'float',
            'paid_amount' => 'float',
            'dob' => 'date',
            'treatment_consent_at' => 'datetime',
            'last_contact_date' => 'date',
            'custom_fields' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Auto-generate normalized phone on save and permanent UHID after insert.
     */
    protected static function booted(): void
    {
        static::saving(function (Lead $lead): void {
            $lead->phone_normalized = self::normalizePhone($lead->phone);

            if (! $lead->age && $lead->dob) {
                $lead->age = (string) Carbon::parse($lead->dob)->age;
            }
        });

        static::created(function (Lead $lead): void {
            if (empty($lead->uhid)) {
                $year = ! empty($lead->created_at)
                    ? Carbon::parse($lead->created_at)->format('Y')
                    : now()->format('Y');
                $lead->uhid = sprintf('UHID-%s-%05d', $year, $lead->id);
                $lead->saveQuietly();
            }
        });
    }

    /**
     * Strip non-digit characters for consistent phone-first lookup.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return $digits !== '' ? $digits : null;
    }

    /**
     * Get the doctor associated with this lead.
     *
     * @return BelongsTo<Doctor, $this>
     */
    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    /**
     * Get all activities associated with this lead.
     *
     * @return HasMany<LeadActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->orderBy('id');
    }

    /**
     * Get all prescriptions and diagnostic documents associated with this lead.
     *
     * @return HasMany<LeadDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(LeadDocument::class)->latest();
    }

    /**
     * Get all dispensary issues / medicine receipts linked to this patient lead.
     *
     * @return HasMany<DispenseTransaction, $this>
     */
    public function dispenseTransactions(): HasMany
    {
        return $this->hasMany(DispenseTransaction::class)->orderByDesc('id');
    }

    /**
     * Get all OPD visits recorded for this patient.
     *
     * @return HasMany<OpdVisit, $this>
     */
    public function opdVisits(): HasMany
    {
        return $this->hasMany(OpdVisit::class, 'lead_id')->orderByDesc('id');
    }

    /**
     * Accessor for camelCase createdAt expected by frontend components.
     */
    public function getCreatedAtAttribute(): ?string
    {
        return isset($this->attributes['created_at'])
            ? Carbon::parse($this->attributes['created_at'])->format('Y-m-d')
            : null;
    }

    /**
     * Accessor for camelCase lastContactDate expected by frontend components.
     */
    public function getLastContactDateAttribute(): ?string
    {
        return isset($this->attributes['last_contact_date'])
            ? Carbon::parse($this->attributes['last_contact_date'])->format('Y-m-d')
            : null;
    }

    /**
     * Accessor for camelCase paymentStatus expected by frontend components.
     */
    public function getPaymentStatusAttribute(): string
    {
        return $this->attributes['payment_status'] ?? 'Pending';
    }

    /**
     * Accessor for camelCase paidAmount expected by frontend components.
     */
    public function getPaidAmountAttribute(): float
    {
        return (float) ($this->attributes['paid_amount'] ?? 0);
    }
}
