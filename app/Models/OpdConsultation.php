<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpdConsultation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'follow_up_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(OpdPrescriptionItem::class, 'opd_consultation_id')->orderBy('id');
    }

    public function investigations(): HasMany
    {
        return $this->hasMany(OpdInvestigation::class, 'opd_consultation_id')->orderBy('id');
    }
}
