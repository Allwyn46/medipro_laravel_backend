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
            [$paidAmount, $paymentStatus] = $this->resolveAndRecordInitialPayment($transaction, $totalAmount, $payload, $isPatientDispense, $actor);

            $transaction->update([
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'payment_status' => $paymentStatus,
            ]);

            return $transaction->fresh(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch', 'payments']);
        });
    }

    /**
     * Save a doctor prescription without deducting inventory until pharmacy staff dispenses it.
     *
     * @param  array<string, mixed>  $payload
     */
    public function prescribeForLead(array $payload, User $actor): DispenseTransaction
    {
        if (empty($payload['lead_id'])) {
            throw ValidationException::withMessages([
                'lead_id' => ['Prescription must be linked to an existing patient record.'],
            ]);
        }

        return $this->fefoService->runInTransaction(function () use ($payload, $actor): DispenseTransaction {
            $receiptNumber = $this->generateReceiptNumber('RX');

            $transaction = DispenseTransaction::create([
                'receipt_number' => $receiptNumber,
                'type' => 'patient_dispense',
                'lead_id' => $payload['lead_id'],
                'doctor_id' => $payload['doctor_id'] ?? null,
                'dispensed_by' => $actor->id,
                'total_amount' => 0,
                'paid_amount' => 0,
                'payment_status' => 'Pending',
                'status' => 'prescribed',
                'notes' => ! empty($payload['notes']) ? trim((string) $payload['notes']) : null,
            ]);

            $totalAmount = 0.0;

            foreach ($payload['items'] as $lineInput) {
                $item = InventoryItem::query()->where('is_active', true)->findOrFail((int) $lineInput['item_id']);
                $qtyBase = $this->fefoService->toBaseUnits(
                    $item,
                    (int) ($lineInput['packs'] ?? 0),
                    (int) ($lineInput['loose_units'] ?? 0),
                );
                if ($qtyBase <= 0) {
                    throw ValidationException::withMessages([
                        'items' => ["Quantity for {$item->name} must be at least 1 {$item->base_unit_name}."],
                    ]);
                }

                $unitPrice = (float) $item->selling_price_base;
                $lineTotal = round($qtyBase * $unitPrice, 2);
                $totalAmount += $lineTotal;

                DispenseItem::create([
                    'transaction_id' => $transaction->id,
                    'item_id' => $item->id,
                    'batch_id' => null,
                    'qty_base' => $qtyBase,
                    'unit_price_base' => $unitPrice,
                    'line_total' => $lineTotal,
                    'food_timing' => $lineInput['food_timing'] ?? null,
                    'dosage_slots' => ! empty($lineInput['dosage_slots'])
                        ? array_values(array_unique($lineInput['dosage_slots']))
                        : null,
                ]);
            }

            $transaction->update(['total_amount' => round($totalAmount, 2)]);

            return $transaction->fresh(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch', 'payments']);
        });
    }

    /**
     * Fulfill a doctor-prescribed order at the dispensary counter via FEFO batch deduction.
     *
     * @param  array<string, mixed>  $payload
     */
    public function fulfillPrescription(
        DispenseTransaction $prescription,
        array $payload,
        User $actor,
    ): DispenseTransaction {
        if ($prescription->status !== 'prescribed') {
            throw ValidationException::withMessages([
                'prescription' => ['Only pending doctor prescriptions can be dispensed here.'],
            ]);
        }

        return $this->fefoService->runInTransaction(function () use ($prescription, $payload, $actor): DispenseTransaction {
            $locked = DispenseTransaction::with('items.item')->findOrFail($prescription->id);
            if ($locked->status !== 'prescribed') {
                throw ValidationException::withMessages([
                    'prescription' => ['This prescription has already been dispensed or voided.'],
                ]);
            }

            $prescribedLines = $locked->items->all();
            $overrideByItem = collect($payload['items'] ?? [])->keyBy(fn (array $row): int => (int) $row['item_id']);
            $locked->items()->delete();

            $totalAmount = 0.0;

            foreach ($prescribedLines as $line) {
                $item = InventoryItem::query()->where('is_active', true)->findOrFail($line->item_id);
                if ($overrideByItem->isNotEmpty() && ! $overrideByItem->has($item->id)) {
                    continue;
                }

                $qtyToDeduct = (int) $line->qty_base;

                if ($overrideByItem->has($item->id)) {
                    $override = $overrideByItem->get($item->id);
                    $qtyToDeduct = $this->fefoService->toBaseUnits(
                        $item,
                        (int) ($override['packs'] ?? 0),
                        (int) ($override['loose_units'] ?? 0),
                    );
                }

                if ($qtyToDeduct <= 0) {
                    continue;
                }

                $unitPrice = (float) $item->selling_price_base;

                $batchesUsed = $this->fefoService->deductFefo(
                    item: $item,
                    qtyBase: $qtyToDeduct,
                    movementType: 'patient_dispense',
                    actor: $actor,
                    referenceType: 'dispense_transaction',
                    referenceId: $locked->id,
                    reason: "Prescription dispense ({$locked->receipt_number})",
                );

                foreach ($batchesUsed as $allocation) {
                    $lineTotal = round($allocation['qty_base'] * $unitPrice, 2);
                    $totalAmount += $lineTotal;

                    DispenseItem::create([
                        'transaction_id' => $locked->id,
                        'item_id' => $item->id,
                        'batch_id' => $allocation['batch']->id,
                        'qty_base' => $allocation['qty_base'],
                        'unit_price_base' => $unitPrice,
                        'line_total' => $lineTotal,
                        'food_timing' => $line->food_timing,
                        'dosage_slots' => $line->dosage_slots,
                    ]);
                }
            }

            $totalAmount = round($totalAmount, 2);
            [$paidAmount, $paymentStatus] = $this->resolveAndRecordInitialPayment($locked, $totalAmount, $payload, true, $actor);

            $locked->update([
                'dispensed_by' => $actor->id,
                'status' => 'completed',
                'total_amount' => $totalAmount,
                'paid_amount' => $paidAmount,
                'payment_status' => $paymentStatus,
                'notes' => ! empty($payload['notes']) ? trim((string) $payload['notes']) : $locked->notes,
            ]);

            return $locked->fresh(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch', 'payments']);
        });
    }

    /**
     * Resolve initial payment amounts cleanly and append payment log if collected.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: float, 1: string}
     */
    private function resolveAndRecordInitialPayment(
        DispenseTransaction $transaction,
        float $totalAmount,
        array $payload,
        bool $isPatientDispense,
        User $actor,
    ): array {
        if (! $isPatientDispense) {
            return [0.0, 'Not Applicable'];
        }

        // Full payment must be collected when medicine is dispensed at counter
        $paidAmount = $totalAmount;
        $paymentStatus = 'Paid';

        if ($paidAmount > 0) {
            DispensePayment::create([
                'transaction_id' => $transaction->id,
                'amount' => $paidAmount,
                'payment_method' => $payload['payment_method'] ?? 'Counter',
                'recorded_by' => $actor->id,
                'paid_at' => now(),
                'notes' => 'Full payment collected at dispensary counter',
            ]);
        }

        return [$paidAmount, $paymentStatus];
    }

    /**
     * Record a full settlement payment on a Pending patient dispense.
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
        if ($balanceDue <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['This receipt is already fully paid.'],
            ]);
        }

        if (abs($amount - $balanceDue) > 0.01) {
            throw ValidationException::withMessages([
                'amount' => ["Partial payments are disabled. Full remaining balance (₹{$balanceDue}) must be settled in one payment."],
            ]);
        }

        return $this->fefoService->runInTransaction(function () use ($transaction, $amount, $method, $notes, $actor): DispenseTransaction {
            $locked = DispenseTransaction::query()->findOrFail($transaction->id);
            $total = round((float) $locked->total_amount, 2);

            DispensePayment::create([
                'transaction_id' => $locked->id,
                'amount' => round($amount, 2),
                'payment_method' => $method ?: 'Counter',
                'recorded_by' => $actor->id,
                'paid_at' => now(),
                'notes' => $notes,
            ]);

            $locked->update([
                'paid_amount' => $total,
                'payment_status' => 'Paid',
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
