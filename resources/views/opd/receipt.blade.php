<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Consultation Receipt - {{ $visit->visit_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #111827; margin: 0; line-height: 1.45; }
        .header { width: 100%; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
        .clinic-name { font-size: 16px; font-weight: bold; margin: 0; }
        .muted { color: #475569; font-size: 8.5px; }
        .meta { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; background: #f8fafc; margin-bottom: 14px; }
        .meta td { border: 1px solid #e2e8f0; padding: 6px 8px; font-size: 9px; }
        table.items { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.items th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 8.5px; }
        table.items td { border: 1px solid #e2e8f0; padding: 6px 8px; font-size: 9px; }
        .num { text-align: right; white-space: nowrap; }
        .totals { width: 250px; margin-left: auto; border: 1px solid #cbd5e1; border-collapse: collapse; margin-bottom: 14px; }
        .totals td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; font-size: 9.5px; }
        .footer { border-top: 1px dashed #cbd5e1; padding-top: 8px; font-size: 8px; color: #64748b; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <p class="clinic-name">{{ $clinic['clinic_name'] ?? config('app.name') }}</p>
                <div class="muted">{{ $clinic['clinic_address'] ?? '' }}</div>
                @if(!empty($clinic['clinic_gst']) || !empty($clinic['clinic_reg_no']))
                    <div class="muted">
                        @if(!empty($clinic['clinic_reg_no'])) Reg No: {{ $clinic['clinic_reg_no'] }} @endif
                        @if(!empty($clinic['clinic_gst'])) · GSTIN: {{ $clinic['clinic_gst'] }} @endif
                    </div>
                @endif
            </td>
            <td style="width: 40%; text-align: right; vertical-align: top;">
                <strong style="font-size: 12px;">CONSULTATION &amp; OPD RECEIPT</strong><br>
                <span class="muted">Visit #: {{ $visit->visit_number }}</span><br>
                <span class="muted">Date: {{ $visit->visit_date?->format('d M Y') }}</span>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td style="width: 35%;"><span class="muted">PATIENT</span><br><strong>{{ $visit->lead?->name }}</strong></td>
            <td style="width: 25%;"><span class="muted">UHID</span><br><strong>{{ $visit->lead?->uhid ?? ('#'.$visit->lead_id) }}</strong></td>
            <td style="width: 40%;"><span class="muted">DOCTOR &amp; DEPARTMENT</span><br><strong>{{ $visit->doctor?->name }}</strong> ({{ $visit->doctor?->specialty }})</td>
        </tr>
    </table>

    @php
        $grandTotal = 0.0;
        $paidTotal = 0.0;
    @endphp

    <table class="items">
        <thead>
            <tr>
                <th>Invoice #</th>
                <th>Phase / Particular</th>
                <th>Status</th>
                <th>Mode</th>
                <th class="num">Amount (₹)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($visit->invoices as $inv)
                @php
                    $grandTotal += (float) $inv->total_amount;
                    if ($inv->payment_status === 'Paid') {
                        $paidTotal += (float) $inv->total_amount;
                    }
                @endphp
                @foreach($inv->line_items ?? [] as $line)
                    <tr>
                        <td>{{ $inv->invoice_number }}</td>
                        <td>{{ $line['description'] ?? 'OPD Charge' }}</td>
                        <td>{{ $inv->payment_status }}</td>
                        <td>{{ $inv->payment_method ?? '—' }}</td>
                        <td class="num">₹{{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td><strong>Total Billed</strong></td>
            <td class="num"><strong>₹{{ number_format($grandTotal, 2) }}</strong></td>
        </tr>
        <tr>
            <td>Paid Amount</td>
            <td class="num">₹{{ number_format($paidTotal, 2) }}</td>
        </tr>
        <tr>
            <td>Balance Due</td>
            <td class="num">₹{{ number_format(max(0, $grandTotal - $paidTotal), 2) }}</td>
        </tr>
    </table>

    <div class="footer">
        Computer-generated financial receipt for clinic/insurance reimbursement. Separate from pharmacy dispense receipts and medical prescription slips.
    </div>
</body>
</html>
