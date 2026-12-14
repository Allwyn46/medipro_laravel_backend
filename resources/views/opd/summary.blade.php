<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Visit Summary - {{ $visit->visit_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5px; color: #111827; margin: 0; line-height: 1.45; }
        .header { width: 100%; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
        .clinic-name { font-size: 15px; font-weight: bold; margin: 0; }
        .muted { color: #475569; font-size: 8px; }
        .section-title { font-size: 9px; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; margin: 10px 0 6px; }
        table.box { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.box th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; font-size: 8px; }
        table.box td { border: 1px solid #e2e8f0; padding: 5px 7px; font-size: 8.5px; }
        .num { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <p class="clinic-name">{{ $clinic['clinic_name'] ?? config('app.name') }} — Complete Visit Summary</p>
                <div class="muted">{{ $visit->lead?->name }} ({{ $visit->lead?->uhid }}) · Visit {{ $visit->visit_number }} · {{ $visit->visit_date?->format('d M Y') }}</div>
            </td>
            <td style="text-align: right;">
                <strong>{{ $visit->doctor?->name }}</strong><br>
                <span class="muted">{{ $visit->doctor?->qualification }} {{ $visit->doctor?->registration_number ? '· Reg: '.$visit->doctor->registration_number : '' }}</span>
            </td>
        </tr>
    </table>

    <div class="section-title">Clinical Overview &amp; Vitals</div>
    <p>
        <strong>Complaints:</strong> {{ $visit->vitals?->chief_complaint ?: ($visit->chief_complaint_brief ?: '—') }}<br>
        <strong>Diagnosis:</strong> {{ $visit->consultation?->final_diagnosis ?: ($visit->consultation?->provisional_diagnosis ?: '—') }}<br>
        <strong>Follow-up Date:</strong> {{ $visit->consultation?->follow_up_date?->format('d M Y') ?? 'Not scheduled' }}
    </p>

    <div class="section-title">Prescribed Medicines</div>
    <table class="box">
        <thead><tr><th>Medicine</th><th>Dose / Frequency</th><th>Schedule</th><th>Qty / Days</th></tr></thead>
        <tbody>
            @forelse($visit->consultation?->prescriptions ?? [] as $rx)
                <tr>
                    <td>{{ $rx->medicine_name }}</td>
                    <td>{{ $rx->dose }} {{ $rx->frequency }}</td>
                    <td>{{ $rx->food_timing }} {{ !empty($rx->dosage_slots) ? '('.implode(', ', $rx->dosage_slots).')' : '' }}</td>
                    <td>{{ $rx->qty_base }} units / {{ $rx->duration_days ?? '—' }}d</td>
                </tr>
            @empty
                <tr><td colspan="4">No medicines prescribed.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">Investigations &amp; Billing Summary</div>
    <table class="box">
        <thead><tr><th>Invoice #</th><th>Description</th><th>Status</th><th class="num">Amount (₹)</th></tr></thead>
        <tbody>
            @foreach($visit->invoices as $inv)
                @foreach($inv->line_items ?? [] as $line)
                    <tr>
                        <td>{{ $inv->invoice_number }}</td>
                        <td>{{ $line['description'] ?? 'OPD Charge' }}</td>
                        <td>{{ $inv->payment_status }} ({{ $inv->payment_method ?? '—' }})</td>
                        <td class="num">₹{{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>
