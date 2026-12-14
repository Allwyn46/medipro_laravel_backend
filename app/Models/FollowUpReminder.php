<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUpReminder extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'follow_up_date' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(OpdConsultation::class, 'opd_consultation_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }
}
