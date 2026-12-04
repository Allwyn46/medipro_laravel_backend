<?php

namespace App\Services;

use App\Models\DispenseItem;
use App\Models\DispensePayment;
use App\Models\DispenseTransaction;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DispensaryBillingService
{
    public function __construct(
        public InventoryFefoService $fefoService,
    ) {}

    /**
     * Execute a patient dispense or clinic-use internal issue using atomic FEFO batch deduction.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispense(array $payload, User $actor): DispenseTransaction
    {
        $type = $payload['type'];
        $isPatientDispense = $type === 'patient_dispense';

        if ($isPatientDispense && empty($payload['lead_id'])) {
            throw ValidationException::withMessages([
                'lead_id' => ['Patient dispense must be linked to an existing patient record.'],
            ]);
        }

        return $this->fefoService->runInTransaction(function () use ($payload, $actor, $type, $isPatientDispense): DispenseTransaction {
            $receiptNumber = $this->generateReceiptNumber($isPatientDispense ? 'DISP' : 'CUSE');

            $transaction = DispenseTransaction::create([
                'receipt_number' => $receiptNumber,
                'type' => $type,
                'lead_id' => $payload['lead_id'] ?? null,
                'doctor_id' => $payload['doctor_id'] ?? null,
                'department_or_room' => ! empty($payload['department_or_room']) ? trim((string) $payload['department_or_room']) : null,
                'dispensed_by' => $actor->id,
                'total_amount' => 0,
                'paid_amount' => 0,
                'payment_status' => $isPatientDispense ? ($payload['payment_status'] ?? 'Pending') : 'Not Applicable',
                'status' => 'completed',
                'notes' => ! empty($payload['notes']) ? trim((string) $payload['notes']) : null,
            ]);

            $totalAmount = 0.0;

            foreach ($payload['items'] as $lineInput) {
                $item = InventoryItem::query()
                    ->where('is_active', true)
                    ->findOrFail((int) $lineInput['item_id']);

                $qtyBase = $this->fefoService->toBaseUnits(
                    $item,
                    (int) ($lineInput['packs'] ?? 0),
                    (int) ($lineInput['loose_units'] ?? 0),
                );

                $unitPrice = $isPatientDispense ? (float) $item->selling_price_base : 0.0;

                $batchesUsed = $this->fefoService->deductFefo(
                    item: $item,
                    qtyBase: $qtyBase,
                    movementType: $isPatientDispense ? 'patient_dispense' : 'clinic_use',
                    actor: $actor,
                    referenceType: 'dispense_transaction',
                    referenceId: $transaction->id,
                    reason: $isPatientDispense
                        ? "Patient dispense ({$receiptNumber})"
                        : 'Clinic use'.(! empty($payload['department_or_room']) ? " ({$payload['department_or_room']})" : ''),
                );

                foreach ($batchesUsed as $allocation) {
                    $lineTotal = round($allocation['qty_base'] * $unitPrice, 2);
                    $totalAmount += $lineTotal;

                    DispenseItem::create([
                        'transaction_id' => $transaction->id,
                        'item_id' => $item->id,
                        'batch_id' => $allocation['batch']->id,
                        'qty_base' => $allocation['qty_base'],
                        'unit_price_base' => $unitPrice,
                        'line_total' => $lineTotal,
                        'food_timing' => $isPatientDispense ? ($lineInput['food_timing'] ?? null) : null,
                        'dosage_slots' => $isPatientDispense && ! empty($lineInput['dosage_slots'])
                            ? array_values(array_unique($lineInput['dosage_slots']))
                            : null,
                    ]);
                }
            }

            $totalAmount = round($totalAmount, 2);
            $paidAmount = 0.0;
            $paymentStatus = 'Not Applicable';

            if ($isPatientDispense) {
                $requestedStatus = $payload['payment_status'] ?? 'Pending';
                if ($requestedStatus === 'Paid') {
                    $paidAmount = $totalAmount;
                    $paymentStatus = 'Paid';
                } elseif ($requestedStatus === 'Partially Paid') {
                    $paidAmount = round((float) ($payload['paid_amount'] ?? 0), 2);
                    if ($paidAmount <= 0 || $paidAmount >= $totalAmount) {
                        throw ValidationException::withMessages([
                            'paid_amount' => ['For Partially Paid receipts, paid amount must be greater than ₹0 and less than total amount.'],
                        ]);
                    }
                    $paymentStatus = 'Partially Paid';
                } else {
                    $paidAmount = 0.0;
                    $paymentStatus = 'Pending';
                }
            }

            $transaction->update([
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'payment_status' => $paymentStatus,
            ]);

            if ($isPatientDispense && $paidAmount > 0) {
                DispensePayment::create([
                    'transaction_id' => $transaction->id,
                    'amount' => $paidAmount,
                    'payment_method' => $payload['payment_method'] ?? 'Counter',
                    'recorded_by' => $actor->id,
                    'paid_at' => now(),
                    'notes' => 'Initial payment at dispensary counter',
                ]);
            }

            return $transaction->fresh(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch', 'payments']);
        });
    }

    /**
     * Record a follow-up settlement payment on a Pending or Partially Paid patient dispense.
     */
    public function recordPayment(
        DispenseTransaction $transaction,
        float $amount,
        ?string $method,
        ?string $notes,
        User $actor,
    ): DispenseTransaction {
        if ($transaction->type !== 'patient_dispense') {
            throw ValidationException::withMessages([
                'amount' => ['Clinic-use internal issues do not accept patient payments.'],
            ]);
        }

        if ($transaction->status === 'voided') {
            throw ValidationException::withMessages([
                'amount' => ['Cannot record payment on a voided receipt.'],
            ]);
        }

        $balanceDue = round((float) $transaction->total_amount - (float) $transaction->paid_amount, 2);
        if ($amount <= 0 || $amount > $balanceDue + 0.001) {
            throw ValidationException::withMessages([
                'amount' => ["Payment amount must be between ₹0.01 and remaining balance due (₹{$balanceDue})."],
            ]);
        }

        return $this->fefoService->runInTransaction(function () use ($transaction, $amount, $method, $notes, $actor): DispenseTransaction {
            $locked = DispenseTransaction::query()->findOrFail($transaction->id);
            $newPaid = round((float) $locked->paid_amount + $amount, 2);
            $total = round((float) $locked->total_amount, 2);
            $newStatus = $newPaid >= $total - 0.001 ? 'Paid' : 'Partially Paid';

            DispensePayment::create([
                'transaction_id' => $locked->id,
                'amount' => round($amount, 2),
                'payment_method' => $method ?: 'Counter',
                'recorded_by' => $actor->id,
                'paid_at' => now(),
                'notes' => $notes,
            ]);

            $locked->update([
                'paid_amount' => min($newPaid, $total),
                'payment_status' => $newStatus,
            ]);

            return $locked->fresh(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch', 'payments.recorder']);
        });
    }

    /**
     * Generate unique readable receipt reference number.
     */
    private function generateReceiptNumber(string $prefix): string
    {
        $datePart = now()->format('Ymd');

        do {
            $code = sprintf('%s-%s-%s', $prefix, $datePart, strtoupper(Str::random(4)));
        } while (DispenseTransaction::where('receipt_number', $code)->exists());

        return $code;
    }
}
