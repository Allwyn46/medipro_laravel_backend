<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Dispensary Receipt - {{ $transaction->receipt_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 14mm;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #111827;
            margin: 0;
            padding: 0;
            line-height: 1.45;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #111827;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .clinic-title {
            font-size: 16px;
            font-weight: bold;
            margin: 0;
        }
        .sub-title {
            font-size: 10.5px;
            color: #0369a1;
            font-weight: bold;
            margin: 3px 0 0 0;
        }
        .void-banner {
            border: 1.5px solid #dc2626;
            background-color: #fef2f2;
            color: #991b1b;
            padding: 8px 10px;
            margin-bottom: 12px;
            font-size: 9.5px;
        }
        .meta-table {
            width: 100%;
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-table td {
            padding: 6px 8px;
            border: 1px solid #e2e8f0;
            font-size: 9px;
            vertical-align: top;
        }
        .label {
            font-size: 7.5px;
            text-transform: uppercase;
            color: #64748b;
            display: block;
            margin-bottom: 2px;
        }
        table.items {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        table.items th {
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
            font-size: 8.5px;
        }
        table.items td {
            border: 1px solid #e2e8f0;
            padding: 6px 8px;
            font-size: 9px;
        }
        .num {
            text-align: right;
            white-space: nowrap;
        }
        .totals-box {
            width: 260px;
            margin-left: auto;
            border: 1px solid #cbd5e1;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .totals-box td {
            padding: 5px 8px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 9.5px;
        }
        .footer {
            border-top: 1px dashed #cbd5e1;
            padding-top: 8px;
            font-size: 8px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td>
                <p class="clinic-title">SMART TECH MEDICAL CLINIC</p>
                <p class="sub-title">
                    {{ $transaction->type === 'patient_dispense' ? 'DISPENSARY ISSUE RECEIPT' : 'CLINIC INTERNAL CONSUMABLE ISSUE' }}
                </p>
            </td>
            <td style="text-align: right; font-size: 9px; color: #4b5565;">
                <div><strong>Receipt #:</strong> {{ $transaction->receipt_number }}</div>
                <div><strong>Issued At:</strong> {{ $transaction->created_at?->format('Y-m-d H:i') }}</div>
                <div><strong>Issued By:</strong> {{ $transaction->dispenser?->name ?? 'Dispensary Staff' }}</div>
            </td>
        </tr>
    </table>

    @if($transaction->status === 'voided')
        <div class="void-banner">
            <strong>VOIDED RECORD:</strong> Voided on {{ $transaction->voided_at?->format('Y-m-d H:i') }}
            by {{ $transaction->voider?->name ?? 'Supervisor' }}. Reason: {{ $transaction->void_reason }}
        </div>
    @endif

    <table class="meta-table">
        <tr>
            <td style="width: 34%;">
                <span class="label">Patient</span>
                <strong>{{ $transaction->lead?->name ?? 'Internal Clinic Issue' }}</strong>
                @if($transaction->lead?->phone)
                    <br><span style="color: #4b5565;">{{ $transaction->lead->phone }}</span>
                @endif
            </td>
            <td style="width: 33%;">
                <span class="label">Clinician / Department</span>
                <strong>{{ $transaction->doctor?->name ?? ($transaction->department_or_room ?: 'Dispensary Counter') }}</strong>
                @if($transaction->doctor && $transaction->department_or_room)
                    <br><span style="color: #4b5565;">{{ $transaction->department_or_room }}</span>
                @endif
            </td>
            <td style="width: 33%;">
                <span class="label">Payment Status</span>
                <strong>{{ $transaction->payment_status }}</strong>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Item</th>
                <th>SKU</th>
                <th>Batch / Lot</th>
                <th>Expiry</th>
                <th class="num">Qty</th>
                <th class="num">Unit Price</th>
                <th class="num">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($transaction->items as $line)
                <tr>
                    <td>
                        {{ $line->item?->name ?? 'Item' }}
                        @if(!empty($line->dosage_slots) || !empty($line->food_timing))
                            <br><span style="color: #475569; font-size: 8px;">{{ implode(', ', array_filter([!empty($line->dosage_slots) ? implode(', ', $line->dosage_slots) : null, $line->food_timing])) }}</span>
                        @endif
                    </td>
                    <td>{{ $line->item?->sku ?? '' }}</td>
                    <td>{{ $line->batch?->batch_number ?? 'Pending Dispensary' }}</td>
                    <td>{{ $line->batch?->expiry_date?->format('Y-m-d') ?? 'N/A' }}</td>
                    <td class="num">{{ $line->qty_base }} {{ $line->item?->base_unit_name ?? 'unit' }}</td>
                    <td class="num">₹{{ number_format($line->unit_price_base, 2) }}</td>
                    <td class="num">₹{{ number_format($line->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($transaction->type === 'patient_dispense')
        @php
            $balanceDue = max(0, $transaction->total_amount - $transaction->paid_amount);
        @endphp
        <table class="totals-box">
            <tr>
                <td>Total Amount</td>
                <td class="num"><strong>₹{{ number_format($transaction->total_amount, 2) }}</strong></td>
            </tr>
            <tr>
                <td>Amount Paid</td>
                <td class="num">₹{{ number_format($transaction->paid_amount, 2) }}</td>
            </tr>
            <tr>
                <td><strong>Balance Due</strong></td>
                <td class="num"><strong>₹{{ number_format($balanceDue, 2) }}</strong></td>
            </tr>
        </table>
    @endif

    @if($transaction->notes)
        <p style="font-size: 9px; color: #334155;"><strong>Notes:</strong> {{ $transaction->notes }}</p>
    @endif

    <div class="footer">
        Note: Dispensed medicines and sealed clinical supplies are strictly non-returnable after counter handoff.
    </div>
</body>
</html>
