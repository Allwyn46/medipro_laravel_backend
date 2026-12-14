<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdTriageVital extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'bmi' => 'float',
            'bp_systolic' => 'integer',
            'bp_diastolic' => 'integer',
            'pulse_bpm' => 'integer',
            'temperature_c' => 'float',
            'spo2_percent' => 'integer',
            'respiratory_rate' => 'integer',
            'is_red_flag' => 'boolean',
        ];
    }

    /**
     * Automatically detect critical vital signs so red-flag cases rise to the top of the doctor's queue.
     */
    protected static function booted(): void
    {
        static::saving(function (OpdTriageVital $vital): void {
            if ($vital->weight_kg && $vital->height_cm && $vital->height_cm > 0) {
                $heightM = $vital->height_cm / 100;
                $vital->bmi = round($vital->weight_kg / ($heightM * $heightM), 2);
            }

            $alerts = [];
            if ($vital->bp_systolic !== null && ($vital->bp_systolic >= 180 || $vital->bp_systolic < 90)) {
                $alerts[] = "Critical BP ({$vital->bp_systolic}/{$vital->bp_diastolic} mmHg)";
            }
            if ($vital->bp_diastolic !== null && $vital->bp_diastolic >= 120) {
                $alerts[] = "High diastolic BP ({$vital->bp_diastolic} mmHg)";
            }
            if ($vital->spo2_percent !== null && $vital->spo2_percent <= 92) {
                $alerts[] = "Low SpO2 ({$vital->spo2_percent}%)";
            }
            if ($vital->temperature_c !== null && $vital->temperature_c >= 39.5) {
                $alerts[] = "High fever ({$vital->temperature_c}°C)";
            }
            if ($vital->pulse_bpm !== null && ($vital->pulse_bpm >= 130 || $vital->pulse_bpm < 45)) {
                $alerts[] = "Abnormal pulse ({$vital->pulse_bpm} bpm)";
            }

            if ($alerts !== []) {
                $vital->is_red_flag = true;
                if (empty($vital->red_flag_notes)) {
                    $vital->red_flag_notes = implode('; ', $alerts);
                }
            }
        });
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
