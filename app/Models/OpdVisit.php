<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OpdVisit extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'is_free_followup' => 'boolean',
            'consultation_fee' => 'float',
            'token_number' => 'integer',
            'priority_order' => 'integer',
            'expected_wait_minutes' => 'integer',
            'checked_in_at' => 'datetime',
            'triaged_at' => 'datetime',
            'consultation_started_at' => 'datetime',
            'consultation_ended_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function vitals(): HasOne
    {
        return $this->hasOne(OpdTriageVital::class, 'opd_visit_id');
    }

    public function consultation(): HasOne
    {
        return $this->hasOne(OpdConsultation::class, 'opd_visit_id');
    }

    public function investigations(): HasMany
    {
        return $this->hasMany(OpdInvestigation::class, 'opd_visit_id')->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(OpdInvoice::class, 'opd_visit_id')->orderBy('id');
    }

    public function followUpReminders(): HasMany
    {
        return $this->hasMany(FollowUpReminder::class, 'opd_visit_id')->orderByDesc('id');
    }
}
