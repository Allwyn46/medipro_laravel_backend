<?php

namespace App\Http\Controllers;

use App\Models\DispenseTransaction;
use App\Models\Doctor;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Services\DispensaryBillingService;
use App\Services\InventoryFefoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DispensaryController extends Controller
{
    public function __construct(
        public InventoryFefoService $fefoService,
        public DispensaryBillingService $billingService,
    ) {}

    /**
     * Load active catalog inventory items with live available base stock.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function availableCatalogItems(InventoryFefoService $fefoService): array
    {
        return InventoryItem::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (InventoryItem $item) use ($fefoService): array {
                $available = $fefoService->availableStockBase($item->id);

                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'category' => $item->category,
                    'base_unit_name' => $item->base_unit_name,
                    'pack_unit_name' => $item->pack_unit_name,
                    'units_per_pack' => (int) $item->units_per_pack,
                    'selling_price_base' => (float) $item->selling_price_base,
                    'available_base' => $available,
                    'formatted_available' => $item->formatQuantity($available),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Display the dispensary checkout counter and recent issue register.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canSupervise = $user && $user->canSuperviseInventory();
        $canFreeDispense = $user && $user->isAdmin();

        $items = self::availableCatalogItems($this->fefoService);

        $doctors = Doctor::active()
            ->orderBy('name')
            ->get(['id', 'name', 'specialty', 'room']);

        $relations = ['lead:id,name,phone', 'doctor:id,name,specialty', 'dispenser:id,name,role', 'voider:id,name', 'items.item:id,name,sku,base_unit_name', 'items.batch:id,batch_number,expiry_date'];

        $pendingPrescriptions = DispenseTransaction::query()
            ->with($relations)
            ->where('status', 'prescribed')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (DispenseTransaction $tx): array => $this->serializeTransaction($tx))
            ->values()
            ->all();

        $transactions = DispenseTransaction::query()
            ->with($relations)
            ->where('status', '!=', 'prescribed')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (DispenseTransaction $tx): array => $this->serializeTransaction($tx))
            ->values()
            ->all();

        return Inertia::render('dispensary/index', [
            'items' => $items,
            'doctors' => $doctors,
            'pendingPrescriptions' => $pendingPrescriptions,
            'transactions' => $transactions,
            'canSupervise' => $canSupervise,
            'canFreeDispense' => $canFreeDispense,
        ]);
    }

    /**
     * Minimal patient identity lookup for inventory roles (excludes clinical notes, PHI documents, and consultation values).
     */
    public function searchPatients(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $query = Lead::query()->orderBy('name');

        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('id', is_numeric($q) ? (int) $q : -1);
            });
        }

        $patients = $query
            ->limit(25)
            ->get(['id', 'name', 'phone', 'doctor', 'service'])
            ->map(fn (Lead $lead): array => [
                'id' => $lead->id,
                'name' => $lead->name,
                'phone' => $lead->phone,
                'doctor' => $lead->doctor,
                'service' => $lead->service,
            ])
            ->values();

        return response()->json([
            'patients' => $patients,
        ]);
    }

    /**
     * Preview FEFO batch allocation before submitting a dispense.
     */
    public function previewFefo(Request $request): JsonResponse
    {
        return response()->json($this->buildFefoPreview($request));
    }

    /**
     * Preview FEFO batch allocation scoped to a single patient lead page.
     */
    public function previewFefoForLead(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($request->user()?->cannot('view', $lead)) {
            abort(403, 'Unauthorized. You do not have access to this patient record.');
        }

        return response()->json($this->buildFefoPreview($request));
    }

    /**
     * Build FEFO allocation preview payload from validated line items.
     *
     * @return array<string, mixed>
     */
    private function buildFefoPreview(Request $request): array
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.packs' => ['nullable', 'integer', 'min:0'],
            'items.*.loose_units' => ['nullable', 'integer', 'min:0'],
        ]);

        $previews = [];
        $totalAmount = 0.0;
        $allSufficient = true;

        foreach ($validated['items'] as $line) {
            $item = InventoryItem::findOrFail((int) $line['item_id']);
            $qtyBase = $this->fefoService->toBaseUnits(
                $item,
                (int) ($line['packs'] ?? 0),
                (int) ($line['loose_units'] ?? 0),
            );
            $preview = $this->fefoService->previewAllocation($item, $qtyBase);
            $previews[] = $preview;
            $totalAmount += $preview['line_total'];
            if (! $preview['sufficient']) {
                $allSufficient = false;
            }
        }

        return [
            'sufficient' => $allSufficient,
            'total_amount' => round($totalAmount, 2),
            'lines' => $previews,
        ];
    }

    /**
     * Issue items under Patient Dispense (separate bill) or Clinic Use (zero charge).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(array_merge([
            'type' => ['required', 'string', Rule::in(['patient_dispense', 'clinic_use'])],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'department_or_room' => ['nullable', 'string', 'max:120'],
            'payment_status' => ['nullable', 'string', Rule::in(['Paid', 'Partially Paid', 'Pending'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], $this->dispenseLineRules()));

        $transaction = $this->billingService->dispense($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => $transaction->type === 'patient_dispense'
                ? "Dispense receipt {$transaction->receipt_number} issued."
                : "Clinic use record {$transaction->receipt_number} logged.",
            'transaction' => $this->serializeTransaction($transaction),
        ], 201);
    }

    /**
     * Save a doctor prescription for a patient lead without deducting batch stock until counter dispense.
     */
    public function storeForLead(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);
        if ($request->user()?->cannot('view', $lead)) {
            abort(403, 'Unauthorized. You do not have access to prescribe for another specialist\'s patient.');
        }

        $validated = $request->validate(array_merge([
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], $this->dispenseLineRules()));

        $validated['lead_id'] = $lead->id;
        $validated['doctor_id'] = $validated['doctor_id'] ?? $lead->doctor_id;

        $prescription = $this->billingService->prescribeForLead($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Prescription {$prescription->receipt_number} saved for {$lead->name}. Sent to dispensary.",
            'transaction' => $this->serializeTransaction($prescription),
        ], 201);
    }

    /**
     * Dispense a pending doctor prescription via FEFO batch allocation and collect payment.
     */
    public function dispensePrescription(Request $request, int $id): JsonResponse
    {
        $prescription = DispenseTransaction::findOrFail($id);

        $validated = $request->validate([
            'payment_status' => ['nullable', 'string', Rule::in(['Paid', 'Partially Paid', 'Pending'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $completed = $this->billingService->fulfillPrescription(
            prescription: $prescription,
            payload: $validated,
            actor: $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => "Prescription {$completed->receipt_number} dispensed cleanly via FEFO.",
            'transaction' => $this->serializeTransaction($completed),
        ]);
    }

    /**
     * Shared validation rules for dispensed medicine lines and dosage timing.
     *
     * @return array<string, mixed>
     */
    private function dispenseLineRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.packs' => ['nullable', 'integer', 'min:0'],
            'items.*.loose_units' => ['nullable', 'integer', 'min:0'],
            'items.*.food_timing' => ['nullable', 'string', Rule::in(['Before Food', 'After Food'])],
            'items.*.dosage_slots' => ['nullable', 'array'],
            'items.*.dosage_slots.*' => ['string', Rule::in(['Morning', 'Afternoon', 'Evening'])],
        ];
    }

    /**
     * Record a follow-up settlement payment on a Pending or Partially Paid patient dispense.
     */
    public function recordPayment(Request $request, int $id): JsonResponse
    {
        $transaction = DispenseTransaction::findOrFail($id);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->billingService->recordPayment(
            transaction: $transaction,
            amount: (float) $validated['amount'],
            method: $validated['payment_method'] ?? null,
            notes: $validated['notes'] ?? null,
            actor: $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Payment recorded on dispensary receipt.',
            'transaction' => $this->serializeTransaction($updated),
        ]);
    }

    /**
     * Supervisor-only clerical void before patient handoff (no patient returns allowed).
     */
    public function voidTransaction(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->canSuperviseInventory()) {
            abort(403, 'Only an inventory manager or administrator can void a dispense record.');
        }

        $transaction = DispenseTransaction::findOrFail($id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $voided = $this->fefoService->reverseDispenseTransaction(
            transaction: $transaction,
            reason: $validated['reason'],
            supervisor: $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => "Receipt {$voided->receipt_number} voided and stock returned to original batches.",
            'transaction' => $this->serializeTransaction($voided),
        ]);
    }

    /**
     * Download a printable PDF dispensary receipt.
     */
    public function receiptPdf(Request $request, int $id): HttpResponse
    {
        $transaction = DispenseTransaction::with([
            'lead:id,name,phone,doctor_id',
            'doctor:id,name,specialty',
            'dispenser:id,name',
            'voider:id,name',
            'items.item:id,name,sku,base_unit_name',
            'items.batch:id,batch_number,expiry_date',
            'payments.recorder:id,name',
        ])->findOrFail($id);

        $user = $request->user();
        if ($user && $user->isDoctor()) {
            if (! $transaction->lead || $user->cannot('view', $transaction->lead)) {
                abort(403, 'Unauthorized. You cannot download dispensary receipts for another specialist\'s patient.');
            }
        } elseif (! $user || (! $user->isAdmin() && ! $user->isInventoryUser())) {
            abort(403);
        }

        $pdf = Pdf::loadView('inventory.receipt', [
            'transaction' => $transaction,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("dispensary-receipt-{$transaction->receipt_number}.pdf");
    }

    /**
     * Serialize transaction consistently for Inertia and JSON responses.
     *
     * @return array<string, mixed>
     */
    public static function serializeTransaction(DispenseTransaction $tx): array
    {
        $total = (float) $tx->total_amount;
        $paid = (float) $tx->paid_amount;

        return [
            'id' => $tx->id,
            'receipt_number' => $tx->receipt_number,
            'type' => $tx->type,
            'lead_id' => $tx->lead_id,
            'patient_name' => $tx->lead?->name,
            'patient_phone' => $tx->lead?->phone,
            'doctor_name' => $tx->doctor?->name,
            'department_or_room' => $tx->department_or_room,
            'dispensed_by_name' => $tx->dispenser?->name ?? 'Staff',
            'total_amount' => round($total, 2),
            'paid_amount' => round($paid, 2),
            'balance_due' => $tx->type === 'patient_dispense' ? round(max(0.0, $total - $paid), 2) : 0.0,
            'payment_status' => $tx->payment_status,
            'status' => $tx->status,
            'voided_by_name' => $tx->voider?->name,
            'voided_at' => $tx->voided_at?->format('Y-m-d H:i'),
            'void_reason' => $tx->void_reason,
            'notes' => $tx->notes,
            'created_at' => $tx->created_at?->format('Y-m-d H:i'),
            'receipt_url' => route('inventory.transactions.receipt', ['id' => $tx->id]),
            'items' => $tx->items->map(fn ($line): array => [
                'id' => $line->id,
                'item_id' => $line->item_id,
                'item_name' => $line->item?->name ?? 'Item',
                'sku' => $line->item?->sku ?? '',
                'base_unit_name' => $line->item?->base_unit_name ?? 'unit',
                'batch_number' => $line->batch?->batch_number ?? '',
                'expiry_date' => $line->batch?->expiry_date?->format('Y-m-d'),
                'qty_base' => (int) $line->qty_base,
                'unit_price_base' => (float) $line->unit_price_base,
                'line_total' => (float) $line->line_total,
                'food_timing' => $line->food_timing,
                'dosage_slots' => $line->dosage_slots ?? [],
            ])->values()->all(),
        ];
    }
}
