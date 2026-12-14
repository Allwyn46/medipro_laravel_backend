<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdInvestigation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fee' => 'float',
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

    public function resultDocument(): BelongsTo
    {
        return $this->belongsTo(LeadDocument::class, 'result_document_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(OpdInvoice::class, 'opd_invoice_id');
    }
}
