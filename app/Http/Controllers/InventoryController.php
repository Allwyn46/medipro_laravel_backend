<?php

namespace App\Http\Controllers;

use App\Models\DispenseTransaction;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\StockRemovalRequest;
use App\Models\User;
use App\Services\InventoryFefoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(
        public InventoryFefoService $fefoService,
    ) {}

    /**
     * Display the Inventory Catalog, Batch/Expiry Stock, Movement Ledger, and Staff Oversight workspace.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canSupervise = $user && $user->canSuperviseInventory();
        $today = now()->toDateString();

        $items = InventoryItem::query()
            ->with(['batches' => function ($q): void {
                $q->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('expiry_date')
                    ->orderBy('id');
            }, 'batches.receiver'])
            ->orderBy('name')
            ->get()
            ->map(function (InventoryItem $item) use ($today): array {
                $availableBase = 0;
                $expiredBase = 0;
                $expiringSoonBase = 0;
                $quarantinedBase = 0;

                $batches = $item->batches->map(function (InventoryBatch $batch) use (
                    $item,
                    $today,
                    &$availableBase,
                    &$expiredBase,
                    &$expiringSoonBase,
                    &$quarantinedBase,
                ): array {
                    $rem = (int) $batch->qty_remaining_base;
                    $status = $batch->expiryStatus;

                    if ($batch->is_quarantined) {
                        $quarantinedBase += $rem;
                    } elseif ($batch->expiry_date && $batch->expiry_date->format('Y-m-d') < $today) {
                        $expiredBase += $rem;
                    } else {
                        $availableBase += $rem;
                        if (in_array($status, ['expiring_30', 'expiring_90'], true)) {
                            $expiringSoonBase += $rem;
                        }
                    }

                    return [
                        'id' => $batch->id,
                        'item_id' => $batch->item_id,
                        'batch_number' => $batch->batch_number,
                        'expiry_date' => $batch->expiry_date?->format('Y-m-d'),
                        'expiry_status' => $status,
                        'qty_received_base' => (int) $batch->qty_received_base,
                        'qty_remaining_base' => $rem,
                        'formatted_remaining' => $item->formatQuantity($rem),
                        'unit_cost_base' => (float) $batch->unit_cost_base,
                        'supplier_name' => $batch->supplier_name,
                        'invoice_ref' => $batch->invoice_ref,
                        'received_at' => $batch->received_at?->format('Y-m-d H:i'),
                        'received_by_name' => $batch->receiver?->name ?? 'Staff',
                        'is_quarantined' => (bool) $batch->is_quarantined,
                    ];
                })->values()->all();

                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'category' => $item->category,
                    'base_unit_name' => $item->base_unit_name,
                    'pack_unit_name' => $item->pack_unit_name,
                    'units_per_pack' => (int) $item->units_per_pack,
                    'selling_price_base' => (float) $item->selling_price_base,
                    'reorder_level_base' => (int) $item->reorder_level_base,
                    'is_active' => (bool) $item->is_active,
                    'available_base' => $availableBase,
                    'formatted_available' => $item->formatQuantity($availableBase),
                    'expired_base' => $expiredBase,
                    'expiring_soon_base' => $expiringSoonBase,
                    'quarantined_base' => $quarantinedBase,
                    'is_low_stock' => $item->is_active && $availableBase <= (int) $item->reorder_level_base,
                    'batches' => $batches,
                ];
            })
            ->values()
            ->all();

        $movements = [];
        $staffOversight = [];

        if ($canSupervise) {
            $movements = StockMovement::query()
                ->with(['item', 'batch', 'performer', 'approver'])
                ->orderByDesc('id')
                ->limit(150)
                ->get()
                ->map(fn (StockMovement $m): array => [
                    'id' => $m->id,
                    'item_name' => $m->item?->name ?? 'Unknown',
                    'sku' => $m->item?->sku ?? '',
                    'batch_number' => $m->batch?->batch_number ?? '',
                    'movement_type' => $m->movement_type,
                    'qty_delta_base' => (int) $m->qty_delta_base,
                    'balance_after_base' => (int) $m->balance_after_base,
                    'reason' => $m->reason,
                    'performed_by' => $m->performer?->name ?? 'System',
                    'approved_by' => $m->approver?->name,
                    'created_at' => $m->created_at?->format('Y-m-d H:i'),
                ])
                ->values()
                ->all();

            $inventoryUsers = User::query()
                ->whereIn('role', [User::ROLE_INVENTORY_MANAGER, User::ROLE_INVENTORY_STAFF, User::ROLE_ADMIN])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'is_active']);

            $txStats = DispenseTransaction::query()->get()->groupBy('dispensed_by');

            $staffOversight = $inventoryUsers->map(function (User $u) use ($txStats): array {
                $userTx = $txStats->get($u->id, collect());
                $completed = $userTx->where('status', 'completed');
                $voided = $userTx->where('status', 'voided');

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'is_active' => (bool) $u->is_active,
                    'patient_dispenses' => $completed->where('type', 'patient_dispense')->count(),
                    'clinic_uses' => $completed->where('type', 'clinic_use')->count(),
                    'voided_count' => $voided->count(),
                    'total_billed' => round((float) $completed->where('type', 'patient_dispense')->sum('total_amount'), 2),
                    'total_collected' => round((float) $completed->where('type', 'patient_dispense')->sum('paid_amount'), 2),
                ];
            })->values()->all();
        }

        $removalRequests = StockRemovalRequest::query()
            ->with(['item:id,name,sku,base_unit_name', 'batch:id,batch_number,expiry_date,qty_remaining_base', 'requester:id,name', 'reviewer:id,name'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (StockRemovalRequest $r): array => $this->serializeRemovalRequest($r))
            ->values()
            ->all();

        return Inertia::render('inventory/index', [
            'items' => $items,
            'movements' => $movements,
            'staffOversight' => $staffOversight,
            'removalRequests' => $removalRequests,
            'canSupervise' => $canSupervise,
            'isAdmin' => $user?->isAdmin() ?? false,
        ]);
    }

    /**
     * Create a new medicine or clinic consumable catalog item (Manager or Admin only).
     */
    public function storeItem(Request $request): JsonResponse
    {
        if (! $request->user()?->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can add catalog items.');
        }

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:64', 'unique:inventory_items,sku'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(['medicine', 'consumable'])],
            'base_unit_name' => ['required', 'string', 'max:50'],
            'pack_unit_name' => ['nullable', 'string', 'max:50'],
            'units_per_pack' => ['required', 'integer', 'min:1', 'max:100000'],
            'selling_price_base' => ['required', 'numeric', 'min:0'],
            'reorder_level_base' => ['required', 'integer', 'min:0'],
        ]);

        $item = InventoryItem::create([
            'sku' => strtoupper(trim($validated['sku'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'base_unit_name' => trim($validated['base_unit_name']),
            'pack_unit_name' => ! empty($validated['pack_unit_name']) ? trim($validated['pack_unit_name']) : null,
            'units_per_pack' => (int) $validated['units_per_pack'],
            'selling_price_base' => (float) $validated['selling_price_base'],
            'reorder_level_base' => (int) $validated['reorder_level_base'],
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Inventory item created.',
            'item' => $item,
        ], 201);
    }

    /**
     * Update an existing catalog item's price, unit labels, reorder level, or active state.
     */
    public function updateItem(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can edit catalog items.');
        }

        $item = InventoryItem::findOrFail($id);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', Rule::in(['medicine', 'consumable'])],
            'base_unit_name' => ['nullable', 'string', 'max:50'],
            'pack_unit_name' => ['nullable', 'string', 'max:50'],
            'units_per_pack' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'selling_price_base' => ['nullable', 'numeric', 'min:0'],
            'reorder_level_base' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $update = [];
        foreach (['name', 'category', 'base_unit_name', 'pack_unit_name', 'units_per_pack', 'selling_price_base', 'reorder_level_base', 'is_active'] as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                $update[$field] = is_string($validated[$field]) ? trim($validated[$field]) : $validated[$field];
            }
        }

        $item->update($update);

        return response()->json([
            'success' => true,
            'message' => 'Inventory item updated.',
            'item' => $item->fresh(),
        ]);
    }

    /**
     * Receive a new stock batch (Manager or Admin only).
     */
    public function storeBatch(Request $request): JsonResponse
    {
        if (! $request->user()?->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can record batch intake.');
        }

        $validated = $request->validate([
            'item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'batch_number' => ['required', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'packs' => ['nullable', 'integer', 'min:0'],
            'loose_units' => ['nullable', 'integer', 'min:0'],
            'unit_cost_base' => ['nullable', 'numeric', 'min:0'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'invoice_ref' => ['nullable', 'string', 'max:100'],
        ]);

        $item = InventoryItem::findOrFail((int) $validated['item_id']);
        $batch = $this->fefoService->receiveBatch($item, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Received {$item->formatQuantity($batch->qty_received_base)} into batch {$batch->batch_number}.",
            'batch' => $batch,
        ], 201);
    }

    /**
     * Remove expired stock immediately, or submit non-expiry removal for administrator approval.
     */
    public function writeOffBatch(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user?->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can write off or request removal.');
        }

        $batch = InventoryBatch::findOrFail($id);

        $validated = $request->validate([
            'qty_base' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'quarantine' => ['nullable', 'boolean'],
        ]);

        $qtyBase = (int) $validated['qty_base'];
        $reason = trim($validated['reason']);
        $quarantine = (bool) ($validated['quarantine'] ?? false);
        $isExpired = $batch->expiryStatus === 'expired';

        if (! $user->isAdmin() && ! $isExpired) {
            $removalRequest = $this->fefoService->submitRemovalRequest(
                batch: $batch,
                qtyBase: $qtyBase,
                reason: $reason,
                quarantine: $quarantine,
                actor: $user,
            );

            return response()->json([
                'success' => true,
                'approval_required' => true,
                'message' => 'Batch is not expired. Removal request sent to administrator for approval.',
                'removalRequest' => $this->serializeRemovalRequest($removalRequest->load(['item', 'batch', 'requester', 'reviewer'])),
            ], 202);
        }

        $updated = $this->fefoService->writeOffBatch(
            batch: $batch,
            qtyBase: $qtyBase,
            reason: $reason,
            actor: $user,
            quarantine: $quarantine,
        );

        return response()->json([
            'success' => true,
            'approval_required' => false,
            'message' => 'Batch write-off logged to stock ledger.',
            'batch' => $updated,
        ]);
    }

    /**
     * Approve a pending non-expiry stock removal request (Admin only).
     */
    public function approveRemovalRequest(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Only an administrator can approve non-expiry removal requests.');
        }

        $removalRequest = StockRemovalRequest::findOrFail($id);
        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $approved = $this->fefoService->approveRemovalRequest(
            requestModel: $removalRequest,
            admin: $request->user(),
            notes: $validated['review_notes'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Removal request approved and stock deducted from batch.',
            'removalRequest' => $this->serializeRemovalRequest($approved),
        ]);
    }

    /**
     * Reject a pending non-expiry stock removal request (Admin only).
     */
    public function rejectRemovalRequest(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Only an administrator can reject stock removal requests.');
        }

        $removalRequest = StockRemovalRequest::findOrFail($id);
        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $rejected = $this->fefoService->rejectRemovalRequest(
            requestModel: $removalRequest,
            admin: $request->user(),
            notes: $validated['review_notes'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Removal request rejected.',
            'removalRequest' => $this->serializeRemovalRequest($rejected),
        ]);
    }

    /**
     * Serialize stock removal request consistently for Inertia and JSON responses.
     *
     * @return array<string, mixed>
     */
    private function serializeRemovalRequest(StockRemovalRequest $req): array
    {
        return [
            'id' => $req->id,
            'item_name' => $req->item?->name ?? 'Item',
            'sku' => $req->item?->sku ?? '',
            'base_unit_name' => $req->item?->base_unit_name ?? 'unit',
            'batch_id' => $req->batch_id,
            'batch_number' => $req->batch?->batch_number ?? '',
            'expiry_date' => $req->batch?->expiry_date?->format('Y-m-d'),
            'qty_base' => (int) $req->qty_base,
            'quarantine' => (bool) $req->quarantine,
            'reason' => $req->reason,
            'status' => $req->status,
            'requested_by' => $req->requester?->name ?? 'Inventory Staff',
            'reviewed_by' => $req->reviewer?->name,
            'reviewed_at' => $req->reviewed_at?->format('Y-m-d H:i'),
            'review_notes' => $req->review_notes,
            'created_at' => $req->created_at?->format('Y-m-d H:i'),
        ];
    }
}
