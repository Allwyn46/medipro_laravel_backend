<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Prescription Slip - {{ $visit->visit_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #111827; margin: 0; line-height: 1.45; }
        .header { width: 100%; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
        .clinic-name { font-size: 16px; font-weight: bold; margin: 0; }
        .doc-name { font-size: 12px; font-weight: bold; color: #0f172a; }
        .muted { color: #475569; font-size: 8.5px; }
        .meta { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; background: #f8fafc; margin-bottom: 12px; }
        .meta td { border: 1px solid #e2e8f0; padding: 5px 8px; font-size: 9px; vertical-align: top; }
        .section { margin-bottom: 10px; }
        .section-title { font-size: 9.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; margin-bottom: 6px; }
        table.rx { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.rx th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 8.5px; }
        table.rx td { border: 1px solid #e2e8f0; padding: 6px 8px; font-size: 9px; vertical-align: top; }
        .vitals-pill { background: #f1f5f9; padding: 4px 8px; border: 1px solid #cbd5e1; margin-bottom: 10px; font-size: 8.5px; }
        .sig-box { text-align: right; margin-top: 20px; }
        .sig-box img { max-height: 46px; max-width: 140px; margin-bottom: 4px; }
        .footer { border-top: 1px dashed #cbd5e1; padding-top: 6px; font-size: 8px; color: #64748b; margin-top: 16px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <p class="clinic-name">{{ $clinic['clinic_name'] ?? config('app.name') }}</p>
                <div class="muted">{{ $clinic['clinic_address'] ?? '' }}</div>
                @if(!empty($clinic['clinic_phone']))
                    <div class="muted">Tel: {{ $clinic['clinic_phone'] }}</div>
                @endif
            </td>
            <td style="width: 45%; text-align: right; vertical-align: top;">
                <div class="doc-name">{{ $visit->doctor?->name }}</div>
                <div class="muted">
                    {{ $visit->doctor?->qualification ? $visit->doctor->qualification.' · ' : '' }}{{ $visit->doctor?->specialty }}
                </div>
                @if($visit->doctor?->registration_number)
                    <div class="muted"><strong>Reg. No:</strong> {{ $visit->doctor->registration_number }}</div>
                @endif
                <div class="muted"><strong>OPD Visit:</strong> {{ $visit->visit_number }} (Token #{{ $visit->token_number }})</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td style="width: 35%;">
                <span class="muted">PATIENT NAME</span><br>
                <strong>{{ $visit->lead?->name }}</strong>
            </td>
            <td style="width: 25%;">
                <span class="muted">UHID</span><br>
                <strong>{{ $visit->lead?->uhid ?? ('#'.$visit->lead_id) }}</strong>
            </td>
            <td style="width: 20%;">
                <span class="muted">AGE / GENDER</span><br>
                <strong>{{ $visit->lead?->age ?? '—' }} / {{ $visit->lead?->gender ?? '—' }}</strong>
            </td>
            <td style="width: 20%;">
                <span class="muted">VISIT DATE</span><br>
                <strong>{{ $visit->visit_date?->format('d M Y') }}</strong>
            </td>
        </tr>
        @if($visit->lead?->known_allergies || $visit->consultation?->allergies)
            <tr>
                <td colspan="4" style="background: #fef2f2; color: #991b1b;">
                    <strong>Allergies:</strong> {{ $visit->consultation?->allergies ?: $visit->lead?->known_allergies }}
                </td>
            </tr>
        @endif
    </table>

    @if($visit->vitals)
        @php $v = $visit->vitals; @endphp
        <div class="vitals-pill">
            <strong>Vitals:</strong>
            BP: {{ $v->bp_systolic ?? '—' }}/{{ $v->bp_diastolic ?? '—' }} mmHg &nbsp;|&nbsp;
            Pulse: {{ $v->pulse_bpm ?? '—' }} bpm &nbsp;|&nbsp;
            Temp: {{ $v->temperature_c ?? '—' }} °C &nbsp;|&nbsp;
            SpO2: {{ $v->spo2_percent ?? '—' }}% &nbsp;|&nbsp;
            Wt: {{ $v->weight_kg ?? '—' }} kg
            @if($v->bmi) &nbsp;|&nbsp; BMI: {{ $v->bmi }} @endif
        </div>
    @endif

    @if($visit->vitals?->chief_complaint || $visit->consultation?->final_diagnosis || $visit->consultation?->provisional_diagnosis)
        <div class="section">
            <div class="section-title">Clinical Summary &amp; Diagnosis</div>
            @if($visit->vitals?->chief_complaint || $visit->chief_complaint_brief)
                <div><strong>Complaints:</strong> {{ $visit->vitals?->chief_complaint ?: $visit->chief_complaint_brief }}</div>
            @endif
            @if($visit->consultation?->final_diagnosis || $visit->consultation?->provisional_diagnosis)
                <div>
                    <strong>Diagnosis:</strong>
                    {{ $visit->consultation->final_diagnosis ?: $visit->consultation->provisional_diagnosis }}
                    @if($visit->consultation->icd_code)
                        ({{ $visit->consultation->icd_code }})
                    @endif
                </div>
            @endif
        </div>
    @endif

    <div class="section">
        <div class="section-title">Rx — Prescribed Medicines</div>
        <table class="rx">
            <thead>
                <tr>
                    <th style="width: 6%;">#</th>
                    <th style="width: 34%;">Medicine / Generic</th>
                    <th style="width: 16%;">Dose &amp; Frequency</th>
                    <th style="width: 14%;">Duration / Qty</th>
                    <th style="width: 30%;">Schedule &amp; Instructions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($visit->consultation?->prescriptions ?? [] as $idx => $rx)
                    @php
                        $slots = !empty($rx->dosage_slots) ? implode(' · ', $rx->dosage_slots) : '';
                    @endphp
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $rx->medicine_name }}</strong>
                            @if($rx->generic_name)
                                <br><span class="muted">Generic: {{ $rx->generic_name }}</span>
                            @endif
                        </td>
                        <td>{{ trim(($rx->dose ? $rx->dose.' ' : '').($rx->frequency ?: '')) ?: 'As directed' }}</td>
                        <td>
                            {{ $rx->duration_days ? $rx->duration_days.' days' : '—' }}
                            ({{ $rx->qty_base }} units)
                        </td>
                        <td>
                            @if($rx->food_timing) <strong>{{ $rx->food_timing }}</strong> @endif
                            @if($slots) {{ $rx->food_timing ? ' — ' : '' }}{{ $slots }} @endif
                            @if($rx->instructions) <br><span class="muted">{{ $rx->instructions }}</span> @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No medicines prescribed on this visit.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(($visit->investigations ?? collect())->isNotEmpty())
        <div class="section">
            <div class="section-title">Investigations &amp; Procedures Advised</div>
            <ul style="margin: 4px 0 0 16px; padding: 0;">
                @foreach($visit->investigations as $inv)
                    <li>
                        <strong>[{{ strtoupper($inv->item_type) }}]</strong> {{ $inv->name }}
                        @if($inv->instructions) — <span class="muted">{{ $inv->instructions }}</span> @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($visit->consultation?->advice || $visit->consultation?->diet_instructions || $visit->consultation?->follow_up_date)
        <div class="section">
            <div class="section-title">Advice &amp; Follow-Up</div>
            @if($visit->consultation?->advice)
                <div><strong>Clinical Advice:</strong> {{ $visit->consultation->advice }}</div>
            @endif
            @if($visit->consultation?->diet_instructions)
                <div><strong>Diet / Lifestyle:</strong> {{ $visit->consultation->diet_instructions }}</div>
            @endif
            @if($visit->consultation?->follow_up_date)
                <div style="margin-top: 4px;">
                    <strong>Next Follow-Up Date:</strong> {{ $visit->consultation->follow_up_date->format('d M Y') }}
                </div>
            @endif
        </div>
    @endif

    <div class="sig-box">
        @if($signatureDataUri)
            <img src="{{ $signatureDataUri }}" alt="Doctor Signature"><br>
        @endif
        <strong>{{ $visit->doctor?->name }}</strong><br>
        <span class="muted">{{ $visit->doctor?->qualification ?: $visit->doctor?->specialty }}</span>
        @if($visit->doctor?->registration_number)
            <br><span class="muted">Reg. No: {{ $visit->doctor->registration_number }}</span>
        @endif
    </div>

    <div class="footer">
        Record Ref: {{ $visit->visit_number }} · UHID: {{ $visit->lead?->uhid }} · Issued by {{ $clinic['clinic_name'] ?? config('app.name') }}
    </div>
</body>
</html>
