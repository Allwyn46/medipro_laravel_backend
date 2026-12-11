<?php

namespace App\Services;

use App\Models\DispenseTransaction;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\StockRemovalRequest;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryFefoService
{
    /**
     * Execute work inside a safe database transaction (with SQLite busy timeout).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runInTransaction(Closure $callback): mixed
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
        }

        return DB::transaction($callback, 3);
    }

    /**
     * Convert pack count and loose units into integer base units.
     */
    public function toBaseUnits(InventoryItem $item, int $packs, int $looseUnits): int
    {
        return ($packs * max(1, (int) $item->units_per_pack)) + $looseUnits;
    }

    /**
     * Total non-expired, unquarantined stock remaining in base units for an item.
     */
    public function availableStockBase(int $itemId): int
    {
        $today = now()->toDateString();

        return (int) InventoryBatch::query()
            ->where('item_id', $itemId)
            ->where('is_quarantined', false)
            ->where('qty_remaining_base', '>', 0)
            ->where(function ($q) use ($today): void {
                $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today);
            })
            ->sum('qty_remaining_base');
    }

    /**
     * Preview exact FEFO batch allocation without modifying stock.
     *
     * @return array{
     *     item_id: int,
     *     item_name: string,
     *     requested_base: int,
     *     available_base: int,
     *     sufficient: bool,
     *     unit_price_base: float,
     *     line_total: float,
     *     allocations: array<int, array<string, mixed>>
     * }
     */
    public function previewAllocation(InventoryItem $item, int $qtyBase): array
    {
        $batches = $this->eligibleBatches($item->id, lock: false);
        $available = (int) $batches->sum('qty_remaining_base');
        $remaining = $qtyBase;
        $allocations = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (int) $batch->qty_remaining_base);
            if ($take <= 0) {
                continue;
            }

            $allocations[] = [
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expiry_date' => $batch->expiry_date?->format('Y-m-d'),
                'take_base' => $take,
                'unit_price_base' => (float) $item->selling_price_base,
            ];
            $remaining -= $take;
        }

        return [
            'item_id' => $item->id,
            'item_name' => $item->name,
            'requested_base' => $qtyBase,
            'available_base' => $available,
            'sufficient' => $remaining === 0 && $qtyBase > 0,
            'unit_price_base' => (float) $item->selling_price_base,
            'line_total' => round($qtyBase * (float) $item->selling_price_base, 2),
            'allocations' => $allocations,
        ];
    }

    /**
     * Receive a new stock batch and append an intake movement to the immutable ledger.
     *
     * @param  array<string, mixed>  $data
     */
    public function receiveBatch(InventoryItem $item, array $data, User $actor): InventoryBatch
    {
        $packs = (int) ($data['packs'] ?? 0);
        $loose = (int) ($data['loose_units'] ?? 0);
        $qtyReceived = $this->toBaseUnits($item, $packs, $loose);

        if ($qtyReceived <= 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Received quantity must be greater than zero base units.'],
            ]);
        }

        return $this->runInTransaction(function () use ($item, $data, $qtyReceived, $actor): InventoryBatch {
            $batch = InventoryBatch::create([
                'item_id' => $item->id,
                'batch_number' => trim((string) $data['batch_number']),
                'expiry_date' => ! empty($data['expiry_date']) ? $data['expiry_date'] : null,
                'qty_received_base' => $qtyReceived,
                'qty_remaining_base' => $qtyReceived,
                'unit_cost_base' => isset($data['unit_cost_base']) ? (float) $data['unit_cost_base'] : 0.0,
                'supplier_name' => ! empty($data['supplier_name']) ? trim((string) $data['supplier_name']) : null,
                'invoice_ref' => ! empty($data['invoice_ref']) ? trim((string) $data['invoice_ref']) : null,
                'received_at' => now(),
                'received_by' => $actor->id,
                'is_quarantined' => false,
            ]);

            StockMovement::create([
                'item_id' => $item->id,
                'batch_id' => $batch->id,
                'movement_type' => 'intake',
                'qty_delta_base' => $qtyReceived,
                'balance_after_base' => $qtyReceived,
                'reference_type' => 'inventory_batch',
                'reference_id' => $batch->id,
                'reason' => ! empty($data['invoice_ref']) ? "Stock intake (Ref: {$data['invoice_ref']})" : 'Batch stock intake',
                'performed_by' => $actor->id,
                'approved_by' => $actor->id,
                'created_at' => now(),
            ]);

            return $batch;
        });
    }

    /**
     * Atomically deduct base units from eligible batches sorted by FEFO.
     *
     * @return array<int, array{batch: InventoryBatch, qty_base: int}>
     */
    public function deductFefo(
        InventoryItem $item,
        int $qtyBase,
        string $movementType,
        User $actor,
        string $referenceType,
        int $referenceId,
        ?string $reason = null,
    ): array {
        if ($qtyBase <= 0) {
            throw ValidationException::withMessages([
                'items' => ["Quantity for {$item->name} must be at least 1 {$item->base_unit_name}."],
            ]);
        }

        $batches = $this->eligibleBatches($item->id, lock: true);
        $available = (int) $batches->sum('qty_remaining_base');

        if ($available < $qtyBase) {
            throw ValidationException::withMessages([
                'items' => ["Insufficient non-expired stock for {$item->name}. Requested {$qtyBase}, available {$available} {$item->base_unit_name}."],
            ]);
        }

        $remaining = $qtyBase;
        $deducted = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (int) $batch->qty_remaining_base);
            if ($take <= 0) {
                continue;
            }

            $affected = InventoryBatch::query()
                ->where('id', $batch->id)
                ->where('qty_remaining_base', '>=', $take)
                ->decrement('qty_remaining_base', $take);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'items' => ["Stock for {$item->name} (Batch {$batch->batch_number}) changed concurrently. Please retry."],
                ]);
            }

            $freshBatch = $batch->fresh();

            StockMovement::create([
                'item_id' => $item->id,
                'batch_id' => $batch->id,
                'movement_type' => $movementType,
                'qty_delta_base' => -$take,
                'balance_after_base' => (int) $freshBatch->qty_remaining_base,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => $reason,
                'performed_by' => $actor->id,
                'created_at' => now(),
            ]);

            $deducted[] = [
                'batch' => $freshBatch,
                'qty_base' => $take,
            ];

            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'items' => ["Unable to allocate full quantity for {$item->name}."],
            ]);
        }

        return $deducted;
    }

    /**
     * Supervisor write-off for damaged, spoiled, or expired stock.
     */
    public function writeOffBatch(
        InventoryBatch $batch,
        int $qtyBase,
        string $reason,
        User $actor,
        bool $quarantine = false,
        ?User $approver = null,
    ): InventoryBatch {
        if (! $actor->canSuperviseInventory()) {
            abort(403, 'Only supervisors or admins can authorize stock write-offs.');
        }

        if ($qtyBase < 0 || ($qtyBase === 0 && ! $quarantine)) {
            throw ValidationException::withMessages([
                'qty_base' => ['Provide a write-off quantity or mark batch as quarantined.'],
            ]);
        }

        return $this->runInTransaction(function () use ($batch, $qtyBase, $reason, $actor, $quarantine, $approver): InventoryBatch {
            $locked = InventoryBatch::query()->findOrFail($batch->id);

            if ($qtyBase > (int) $locked->qty_remaining_base) {
                throw ValidationException::withMessages([
                    'qty_base' => ["Write-off quantity ({$qtyBase}) exceeds remaining batch balance ({$locked->qty_remaining_base})."],
                ]);
            }

            if ($qtyBase > 0) {
                $affected = InventoryBatch::query()
                    ->where('id', $locked->id)
                    ->where('qty_remaining_base', '>=', $qtyBase)
                    ->decrement('qty_remaining_base', $qtyBase);

                if ($affected !== 1) {
                    throw ValidationException::withMessages([
                        'qty_base' => ['Batch quantity changed concurrently. Please refresh and retry.'],
                    ]);
                }
            }

            if ($quarantine) {
                $locked->update(['is_quarantined' => true]);
            }

            $fresh = $locked->fresh();

            if ($qtyBase > 0 || $quarantine) {
                StockMovement::create([
                    'item_id' => $fresh->item_id,
                    'batch_id' => $fresh->id,
                    'movement_type' => 'write_off',
                    'qty_delta_base' => -$qtyBase,
                    'balance_after_base' => (int) $fresh->qty_remaining_base,
                    'reference_type' => 'inventory_batch',
                    'reference_id' => $fresh->id,
                    'reason' => $quarantine && $qtyBase === 0 ? "Batch quarantined: {$reason}" : $reason,
                    'performed_by' => $actor->id,
                    'approved_by' => ($approver ?? $actor)->id,
                    'created_at' => now(),
                ]);
            }

            return $fresh;
        });
    }

    /**
     * Queue a non-expiry removal request for administrator approval.
     */
    public function submitRemovalRequest(
        InventoryBatch $batch,
        int $qtyBase,
        string $reason,
        bool $quarantine,
        User $actor,
    ): StockRemovalRequest {
        if ($qtyBase < 0 || ($qtyBase === 0 && ! $quarantine)) {
            throw ValidationException::withMessages([
                'qty_base' => ['Provide a removal quantity or select quarantine.'],
            ]);
        }

        if ($qtyBase > (int) $batch->qty_remaining_base) {
            throw ValidationException::withMessages([
                'qty_base' => ["Requested quantity ({$qtyBase}) exceeds remaining batch balance ({$batch->qty_remaining_base})."],
            ]);
        }

        return StockRemovalRequest::create([
            'item_id' => $batch->item_id,
            'batch_id' => $batch->id,
            'qty_base' => $qtyBase,
            'quarantine' => $quarantine,
            'reason' => trim($reason),
            'status' => 'pending',
            'requested_by' => $actor->id,
        ]);
    }

    /**
     * Approve a pending non-expiry removal request and apply the batch write-off.
     */
    public function approveRemovalRequest(
        StockRemovalRequest $requestModel,
        User $admin,
        ?string $notes = null,
    ): StockRemovalRequest {
        if (! $admin->isAdmin()) {
            abort(403, 'Only an administrator can approve non-expiry stock removals.');
        }

        if ($requestModel->status !== 'pending') {
            throw ValidationException::withMessages([
                'request' => ['This removal request has already been reviewed.'],
            ]);
        }

        return $this->runInTransaction(function () use ($requestModel, $admin, $notes): StockRemovalRequest {
            $lockedReq = StockRemovalRequest::with(['batch', 'requester'])->findOrFail($requestModel->id);
            $requester = $lockedReq->requester ?? $admin;

            $this->writeOffBatch(
                batch: $lockedReq->batch,
                qtyBase: (int) $lockedReq->qty_base,
                reason: $lockedReq->reason,
                actor: $requester,
                quarantine: (bool) $lockedReq->quarantine,
                approver: $admin,
            );

            $lockedReq->update([
                'status' => 'approved',
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_notes' => $notes ? trim($notes) : null,
            ]);

            return $lockedReq->fresh(['item', 'batch', 'requester', 'reviewer']);
        });
    }

    /**
     * Reject a pending non-expiry removal request without modifying batch stock.
     */
    public function rejectRemovalRequest(
        StockRemovalRequest $requestModel,
        User $admin,
        ?string $notes = null,
    ): StockRemovalRequest {
        if (! $admin->isAdmin()) {
            abort(403, 'Only an administrator can reject stock removal requests.');
        }

        if ($requestModel->status !== 'pending') {
            throw ValidationException::withMessages([
                'request' => ['This removal request has already been reviewed.'],
            ]);
        }

        $requestModel->update([
            'status' => 'rejected',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
            'review_notes' => $notes ? trim($notes) : null,
        ]);

        return $requestModel->fresh(['item', 'batch', 'requester', 'reviewer']);
    }

    /**
     * Supervisor clerical void (pre-handoff mistake only — no physical patient returns).
     */
    public function reverseDispenseTransaction(
        DispenseTransaction $transaction,
        string $reason,
        User $supervisor,
    ): DispenseTransaction {
        if (! $supervisor->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can void a dispense record.');
        }

        if ($transaction->status === 'voided') {
            throw ValidationException::withMessages([
                'transaction' => ['This dispense record has already been voided.'],
            ]);
        }

        return $this->runInTransaction(function () use ($transaction, $reason, $supervisor): DispenseTransaction {
            $tx = DispenseTransaction::with('items')->findOrFail($transaction->id);

            foreach ($tx->items as $line) {
                if (! $line->batch_id) {
                    continue;
                }

                $batch = InventoryBatch::query()->findOrFail($line->batch_id);
                $qtyRestore = (int) $line->qty_base;

                InventoryBatch::query()
                    ->where('id', $batch->id)
                    ->increment('qty_remaining_base', $qtyRestore);

                $freshBatch = $batch->fresh();

                StockMovement::create([
                    'item_id' => $line->item_id,
                    'batch_id' => $batch->id,
                    'movement_type' => 'void_reversal',
                    'qty_delta_base' => $qtyRestore,
                    'balance_after_base' => (int) $freshBatch->qty_remaining_base,
                    'reference_type' => 'dispense_transaction',
                    'reference_id' => $tx->id,
                    'reason' => "Clerical void ({$tx->receipt_number}): {$reason}",
                    'performed_by' => $supervisor->id,
                    'approved_by' => $supervisor->id,
                    'created_at' => now(),
                ]);
            }

            $tx->update([
                'status' => 'voided',
                'voided_by' => $supervisor->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ]);

            return $tx->fresh(['lead', 'doctor', 'dispenser', 'voider', 'items.item', 'items.batch', 'payments']);
        });
    }

    /**
     * Query eligible non-expired, unquarantined batches sorted by FEFO.
     *
     * @return Collection<int, InventoryBatch>
     */
    private function eligibleBatches(int $itemId, bool $lock): Collection
    {
        $today = now()->toDateString();

        $query = InventoryBatch::query()
            ->where('item_id', $itemId)
            ->where('is_quarantined', false)
            ->where('qty_remaining_base', '>', 0)
            ->where(function ($q) use ($today): void {
                $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today);
            })
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->orderBy('id');

        if ($lock && DB::connection()->getDriverName() !== 'sqlite') {
            $query->lockForUpdate();
        }

        return $query->get();
    }
}
