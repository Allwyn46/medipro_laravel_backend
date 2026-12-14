<?php

use App\Models\DispensePayment;
use App\Models\Doctor;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\StockMovement;
use App\Models\StockRemovalRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function makeUser(string $role, bool $isActive = true, ?string $email = null): User
{
    return User::factory()->create([
        'name' => ucfirst(str_replace('_', ' ', $role)).' User',
        'email' => $email ?? fake()->unique()->safeEmail(),
        'password' => Hash::make('secret123'),
        'role' => $role,
        'is_active' => $isActive,
    ]);
}

function makeDoctorWithUser(string $name, string $specialty = 'Cardiology'): array
{
    $user = makeUser(User::ROLE_DOCTOR);
    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => $name,
        'specialty' => $specialty,
        'email' => $user->email,
        'consultation_fee' => 1500,
        'room' => 'Room 101',
        'is_active' => true,
    ]);

    return [$user, $doctor];
}

test('inventory and dispensary roles are strictly separated and isolated from clinical routes and admin reports', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $inventoryOnly = makeUser(User::ROLE_INVENTORY_MANAGER);
    $dispensaryOnly = makeUser(User::ROLE_INVENTORY_STAFF);
    [$doctorUser] = makeDoctorWithUser('Dr. Clinical');

    // Both inventory & dispensary logins blocked from clinical CRM + reports + staff settings
    foreach ([$inventoryOnly, $dispensaryOnly] as $roleUser) {
        $this->actingAs($roleUser)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('pipeline'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('leads.index'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('appointments.index'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('patients.index'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($roleUser)->get(route('settings.staff'))->assertForbidden();
    }

    // Inventory-only role can access /inventory, blocked from /dispensary & patient search
    $this->actingAs($inventoryOnly)->get(route('inventory.index'))->assertOk();
    $this->actingAs($inventoryOnly)->get(route('dispensary.index'))->assertForbidden();
    $this->actingAs($inventoryOnly)->get(route('inventory.patients.search'))->assertForbidden();

    // Prescription Dispensary role can access /dispensary & search patients, blocked from /inventory & unprescribed free dispense
    $this->actingAs($dispensaryOnly)->get(route('dispensary.index'))->assertOk();
    $this->actingAs($dispensaryOnly)->get(route('inventory.patients.search'))->assertOk();
    $this->actingAs($dispensaryOnly)->get(route('inventory.index'))->assertForbidden();
    $this->actingAs($dispensaryOnly)->postJson(route('inventory.dispense'), [
        'type' => 'patient_dispense',
        'lead_id' => 1,
        'items' => [['item_id' => 1, 'loose_units' => 1]],
    ])->assertForbidden();

    // Doctor blocked from inventory and dispensary pages
    $this->actingAs($doctorUser)->get(route('inventory.index'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('dispensary.index'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('inventory.patients.search'))->assertForbidden();

    // Admin allowed everywhere
    $this->actingAs($admin)->get(route('inventory.index'))->assertOk();
    $this->actingAs($admin)->get(route('dispensary.index'))->assertOk();
    $this->actingAs($admin)->get(route('settings.staff'))->assertOk();
});

test('login enforces active flag and routes inventory vs dispensary logins to their own workspaces', function () {
    $inventoryUser = makeUser(User::ROLE_INVENTORY_MANAGER, true, 'inv.mgr@clinic.test');
    $dispensaryUser = makeUser(User::ROLE_INVENTORY_STAFF, true, 'disp.staff@clinic.test');
    $inactive = makeUser(User::ROLE_INVENTORY_STAFF, false, 'inv.off@clinic.test');

    $this->postJson('/login', [
        'email' => $inactive->email,
        'password' => 'secret123',
    ])->assertStatus(403);

    $this->postJson('/login', [
        'email' => $inventoryUser->email,
        'password' => 'secret123',
    ])->assertOk()
        ->assertJsonPath('redirect', route('inventory.index'));

    auth()->logout();

    $this->postJson('/login', [
        'email' => $dispensaryUser->email,
        'password' => 'secret123',
    ])->assertOk()
        ->assertJsonPath('redirect', route('dispensary.index'));
});

test('admin manages staff accounts while dispensary staff cannot access catalog or batch intake', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $dispensaryStaff = makeUser(User::ROLE_INVENTORY_STAFF);
    $doctor = makeUser(User::ROLE_DOCTOR);

    $createRes = $this->actingAs($admin)->postJson(route('settings.staff.store'), [
        'name' => 'Priya Nair',
        'email' => 'priya.inv@clinic.test',
        'password' => 'pass1234',
        'role' => User::ROLE_INVENTORY_STAFF,
    ])->assertCreated();

    $newUserId = $createRes->json('staffUser.id');

    $this->actingAs($admin)->patchJson(route('settings.staff.update', ['id' => $newUserId]), [
        'role' => User::ROLE_INVENTORY_MANAGER,
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('staffUser.role', User::ROLE_INVENTORY_MANAGER)
        ->assertJsonPath('staffUser.is_active', false);

    $this->actingAs($admin)->patchJson(route('settings.staff.update', ['id' => $doctor->id]), [
        'is_active' => false,
    ])->assertForbidden();

    $this->actingAs($dispensaryStaff)->postJson(route('inventory.items.store'), [
        'sku' => 'MED-999',
        'name' => 'Blocked Item',
        'category' => 'medicine',
        'base_unit_name' => 'Tablet',
        'units_per_pack' => 10,
        'selling_price_base' => 10,
        'reorder_level_base' => 5,
    ])->assertForbidden();

    $this->actingAs($dispensaryStaff)->postJson(route('inventory.batches.store'), [
        'item_id' => 1,
        'batch_number' => 'B-1',
        'packs' => 1,
    ])->assertForbidden();
});

test('pack conversion writes immutable intake movement, expired batches remove directly, and non-expiry removals require admin approval', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $inventoryUser = makeUser(User::ROLE_INVENTORY_MANAGER);

    $itemRes = $this->actingAs($inventoryUser)->postJson(route('inventory.items.store'), [
        'sku' => 'MED-AMX-500',
        'name' => 'Amoxicillin 500mg',
        'category' => 'medicine',
        'base_unit_name' => 'Capsule',
        'pack_unit_name' => 'Strip',
        'units_per_pack' => 10,
        'selling_price_base' => 12.50,
        'reorder_level_base' => 20,
    ])->assertCreated();

    $itemId = $itemRes->json('item.id');

    // Receive non-expired batch
    $goodBatchRes = $this->actingAs($inventoryUser)->postJson(route('inventory.batches.store'), [
        'item_id' => $itemId,
        'batch_number' => 'LOT-AMX-GOOD',
        'expiry_date' => now()->addMonths(6)->format('Y-m-d'),
        'packs' => 2,
        'loose_units' => 5,
        'unit_cost_base' => 6.00,
        'invoice_ref' => 'INV-101',
    ])->assertCreated();

    $goodBatchId = $goodBatchRes->json('batch.id');
    expect($goodBatchRes->json('batch.qty_received_base'))->toBe(25);

    $movement = StockMovement::where('batch_id', $goodBatchId)->firstOrFail();
    expect($movement->movement_type)->toBe('intake')
        ->and($movement->qty_delta_base)->toBe(25);

    expect(fn () => $movement->update(['qty_delta_base' => 100]))->toThrow(LogicException::class);
    expect(fn () => $movement->delete())->toThrow(LogicException::class);

    // Receive expired batch
    $expiredBatchRes = $this->actingAs($inventoryUser)->postJson(route('inventory.batches.store'), [
        'item_id' => $itemId,
        'batch_number' => 'LOT-AMX-OLD',
        'expiry_date' => now()->subDays(2)->format('Y-m-d'),
        'packs' => 1,
        'loose_units' => 0,
    ])->assertCreated();

    $expiredBatchId = $expiredBatchRes->json('batch.id');

    // Expired batch removal executes directly for inventory user
    $this->actingAs($inventoryUser)->postJson(route('inventory.batches.write-off', ['id' => $expiredBatchId]), [
        'qty_base' => 10,
        'reason' => 'Expired disposal',
        'quarantine' => true,
    ])->assertOk()->assertJsonPath('approval_required', false);

    expect(InventoryBatch::find($expiredBatchId)->qty_remaining_base)->toBe(0);

    // Non-expired batch removal by inventory user sends approval to admin without immediate stock deduction
    $reqRes = $this->actingAs($inventoryUser)->postJson(route('inventory.batches.write-off', ['id' => $goodBatchId]), [
        'qty_base' => 5,
        'reason' => 'Packaging damaged during storage check',
        'quarantine' => false,
    ])->assertStatus(202)->assertJsonPath('approval_required', true);

    $reqId = $reqRes->json('removalRequest.id');
    expect(InventoryBatch::find($goodBatchId)->qty_remaining_base)->toBe(25)
        ->and(StockRemovalRequest::find($reqId)->status)->toBe('pending');

    // Inventory user cannot approve their own request
    $this->actingAs($inventoryUser)->postJson(route('inventory.removal-requests.approve', ['id' => $reqId]))->assertForbidden();

    // Admin approves -> deducts 5 units & writes stock movement with admin as approver
    $this->actingAs($admin)->postJson(route('inventory.removal-requests.approve', ['id' => $reqId]))
        ->assertOk()
        ->assertJsonPath('removalRequest.status', 'approved');

    expect(InventoryBatch::find($goodBatchId)->qty_remaining_base)->toBe(20);
    $writeOffMove = StockMovement::where('batch_id', $goodBatchId)->where('movement_type', 'write_off')->firstOrFail();
    expect($writeOffMove->approved_by)->toBe($admin->id);
});

test('doctor prescribes medicines with food and schedule, and dispensary staff fulfills strictly via FEFO', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $inventoryUser = makeUser(User::ROLE_INVENTORY_MANAGER);
    $dispensaryStaff = makeUser(User::ROLE_INVENTORY_STAFF);
    [$doctorUser, $doctor] = makeDoctorWithUser('Dr. Ortho', 'Orthopedics');
    [$otherDoctorUser] = makeDoctorWithUser('Dr. Other');

    $lead = Lead::factory()->create([
        'name' => 'Rohan Sharma',
        'doctor' => $doctor->name,
        'doctor_id' => $doctor->id,
        'value' => 1500,
        'paid_amount' => 1500,
        'payment_status' => 'Paid',
    ]);

    $item = InventoryItem::create([
        'sku' => 'MED-PARA-650',
        'name' => 'Paracetamol 650mg',
        'category' => 'medicine',
        'base_unit_name' => 'Tablet',
        'pack_unit_name' => 'Strip',
        'units_per_pack' => 10,
        'selling_price_base' => 10,
        'reorder_level_base' => 5,
        'is_active' => true,
        'created_by' => $inventoryUser->id,
    ]);

    // Before stock arrives, doctor can still write a prescription without deducting stock
    $this->actingAs($otherDoctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [['item_id' => $item->id, 'loose_units' => 1]],
    ])->assertForbidden();

    $this->actingAs($doctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [[
            'item_id' => $item->id,
            'loose_units' => 8,
            'food_timing' => 'Mid Meal',
            'dosage_slots' => ['Night'],
        ]],
    ])->assertStatus(422);

    $rxRes = $this->actingAs($doctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [[
            'item_id' => $item->id,
            'packs' => 0,
            'loose_units' => 8,
            'food_timing' => 'After Food',
            'dosage_slots' => ['Morning', 'Evening'],
        ]],
    ])->assertCreated();

    $rxId = $rxRes->json('transaction.id');
    expect($rxRes->json('transaction.status'))->toBe('prescribed')
        ->and($rxRes->json('transaction.items.0.food_timing'))->toBe('After Food')
        ->and($rxRes->json('transaction.items.0.dosage_slots'))->toBe(['Morning', 'Evening']);

    // Add batches: expired (-5d), quarantined (+3d), soon (+10d, 4 qty), later (+45d, 10 qty)
    $expiredBatch = InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'LOT-EXPIRED',
        'expiry_date' => now()->subDays(5)->format('Y-m-d'),
        'qty_received_base' => 20,
        'qty_remaining_base' => 20,
        'unit_cost_base' => 4,
        'received_at' => now(),
        'received_by' => $inventoryUser->id,
        'is_quarantined' => false,
    ]);

    $quarantinedBatch = InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'LOT-QUAR',
        'expiry_date' => now()->addDays(3)->format('Y-m-d'),
        'qty_received_base' => 10,
        'qty_remaining_base' => 10,
        'unit_cost_base' => 4,
        'received_at' => now(),
        'received_by' => $inventoryUser->id,
        'is_quarantined' => true,
    ]);

    $soonBatch = InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'LOT-SOON',
        'expiry_date' => now()->addDays(10)->format('Y-m-d'),
        'qty_received_base' => 4,
        'qty_remaining_base' => 4,
        'unit_cost_base' => 4,
        'received_at' => now(),
        'received_by' => $inventoryUser->id,
        'is_quarantined' => false,
    ]);

    $laterBatch = InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'LOT-LATER',
        'expiry_date' => now()->addDays(45)->format('Y-m-d'),
        'qty_received_base' => 10,
        'qty_remaining_base' => 10,
        'unit_cost_base' => 4,
        'received_at' => now(),
        'received_by' => $inventoryUser->id,
        'is_quarantined' => false,
    ]);

    // Inventory user cannot dispense prescriptions
    $this->actingAs($inventoryUser)->postJson(route('inventory.prescriptions.dispense', ['id' => $rxId]), [
        'payment_status' => 'Paid',
    ])->assertForbidden();

    // Prescription Dispensary auto-fetches only prescribed medicines for the patient & rejects unprescribed items
    $unprescribed = InventoryItem::create([
        'sku' => 'MED-UNPRESC',
        'name' => 'Vitamin C 500mg',
        'category' => 'medicine',
        'base_unit_name' => 'Tablet',
        'units_per_pack' => 10,
        'selling_price_base' => 5,
        'reorder_level_base' => 5,
        'is_active' => true,
        'created_by' => $inventoryUser->id,
    ]);

    $fetchRxRes = $this->actingAs($dispensaryStaff)->getJson(route('inventory.patients.prescriptions', ['id' => $lead->id]))
        ->assertOk()
        ->assertJsonCount(1, 'prescribed_items')
        ->assertJsonPath('prescribed_items.0.item_id', $item->id)
        ->assertJsonPath('prescribed_items.0.prescribed_qty_base', 8);

    // Reject unprescribed medicine submission via dispense-prescribed
    $this->actingAs($dispensaryStaff)->postJson(route('inventory.patients.dispense-prescribed', ['id' => $lead->id]), [
        'prescription_id' => $rxId,
        'payment_status' => 'Paid',
        'items' => [['item_id' => $unprescribed->id, 'packs' => 0, 'loose_units' => 2]],
    ])->assertStatus(422);

    // Reject Partially Paid on dispensary counter
    $this->actingAs($dispensaryStaff)->postJson(route('inventory.patients.dispense-prescribed', ['id' => $lead->id]), [
        'prescription_id' => $fetchRxRes->json('prescription_id'),
        'payment_status' => 'Partially Paid',
        'paid_amount' => 30,
        'payment_method' => 'UPI',
        'items' => [['item_id' => $item->id, 'packs' => 0, 'loose_units' => 8]],
    ])->assertStatus(422);

    // Prescription Dispensary user dispenses the doctor's prescription with full Paid settlement
    $fulfillRes = $this->actingAs($dispensaryStaff)->postJson(route('inventory.patients.dispense-prescribed', ['id' => $lead->id]), [
        'prescription_id' => $fetchRxRes->json('prescription_id'),
        'payment_status' => 'Paid',
        'payment_method' => 'UPI',
        'items' => [['item_id' => $item->id, 'packs' => 0, 'loose_units' => 8]],
    ])->assertCreated();

    expect($fulfillRes->json('transaction.status'))->toBe('completed')
        ->and($expiredBatch->fresh()->qty_remaining_base)->toBe(20)
        ->and($quarantinedBatch->fresh()->qty_remaining_base)->toBe(10)
        ->and($soonBatch->fresh()->qty_remaining_base)->toBe(0)
        ->and($laterBatch->fresh()->qty_remaining_base)->toBe(6)
        ->and($fulfillRes->json('transaction.total_amount'))->toEqual(80)
        ->and($fulfillRes->json('transaction.paid_amount'))->toEqual(80)
        ->and($fulfillRes->json('transaction.balance_due'))->toEqual(0)
        ->and($fulfillRes->json('transaction.payment_status'))->toBe('Paid')
        ->and($fulfillRes->json('transaction.items.0.food_timing'))->toBe('After Food')
        ->and($fulfillRes->json('transaction.items.0.dosage_slots'))->toBe(['Morning', 'Evening'])
        ->and(DispensePayment::where('transaction_id', $rxId)->count())->toBe(1);

    // Consultation lead value stays untouched
    $lead->refresh();
    expect((float) $lead->value)->toBe(1500.0)
        ->and((float) $lead->paid_amount)->toBe(1500.0);

    // Receipt PDF works for owning doctor and dispensary staff, blocked for another doctor
    $pdfRes = $this->actingAs($doctorUser)->get(route('inventory.transactions.receipt', ['id' => $rxId]))->assertOk();
    expect(substr($pdfRes->getContent(), 0, 4))->toBe('%PDF');

    $this->actingAs($otherDoctorUser)->get(route('inventory.transactions.receipt', ['id' => $rxId]))->assertForbidden();

    // Admin clerical void restores batches; dispensary staff cannot void
    $this->actingAs($dispensaryStaff)->postJson(route('inventory.transactions.void', ['id' => $rxId]), [
        'reason' => 'Staff cannot void',
    ])->assertForbidden();

    $voidRes = $this->actingAs($admin)->postJson(route('inventory.transactions.void', ['id' => $rxId]), [
        'reason' => 'Wrong dosage selected before handoff',
    ])->assertOk();

    expect($voidRes->json('transaction.status'))->toBe('voided')
        ->and($soonBatch->fresh()->qty_remaining_base)->toBe(4)
        ->and($laterBatch->fresh()->qty_remaining_base)->toBe(10)
        ->and(StockMovement::where('movement_type', 'void_reversal')->where('reference_id', $rxId)->count())->toBe(2);
});

test('admin clinic use charges zero and admin inventory reports & exports exclude unfulfilled prescriptions', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $inventoryUser = makeUser(User::ROLE_INVENTORY_MANAGER);
    [$doctorUser, $doctor] = makeDoctorWithUser('Dr. Dental', 'Dental');
    $lead = Lead::factory()->create([
        'name' => 'Sita Rao',
        'doctor' => $doctor->name,
        'doctor_id' => $doctor->id,
    ]);

    $gauze = InventoryItem::create([
        'sku' => 'CON-GAUZE-10',
        'name' => 'Sterile Gauze Swabs',
        'category' => 'consumable',
        'base_unit_name' => 'Swab',
        'pack_unit_name' => 'Pack',
        'units_per_pack' => 10,
        'selling_price_base' => 5,
        'reorder_level_base' => 15,
        'is_active' => true,
        'created_by' => $inventoryUser->id,
    ]);

    $batch = InventoryBatch::create([
        'item_id' => $gauze->id,
        'batch_number' => 'LOT-GZ-99',
        'expiry_date' => null,
        'qty_received_base' => 50,
        'qty_remaining_base' => 50,
        'unit_cost_base' => 2,
        'received_at' => now(),
        'received_by' => $inventoryUser->id,
        'is_quarantined' => false,
    ]);

    // Unfulfilled prescription should not inflate report receipts before dispensing
    $this->actingAs($doctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [['item_id' => $gauze->id, 'loose_units' => 2]],
    ])->assertCreated();

    // Admin logs Clinic Use (₹0)
    $clinicRes = $this->actingAs($admin)->postJson(route('inventory.dispense'), [
        'type' => 'clinic_use',
        'doctor_id' => $doctor->id,
        'department_or_room' => 'Dental Suite 2',
        'items' => [
            ['item_id' => $gauze->id, 'packs' => 1, 'loose_units' => 5],
        ],
    ])->assertCreated();

    $clinicTxId = $clinicRes->json('transaction.id');
    expect($clinicRes->json('transaction.total_amount'))->toEqual(0)
        ->and($clinicRes->json('transaction.payment_status'))->toBe('Not Applicable')
        ->and($batch->fresh()->qty_remaining_base)->toBe(35);

    // Follow-up payments rejected on clinic_use
    $this->actingAs($admin)->postJson(route('inventory.transactions.payments', ['id' => $clinicTxId]), [
        'amount' => 10,
    ])->assertStatus(422);

    // Admin inventory report tab renders and exports XLSX + PDF cleanly
    $reportRes = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'inventory']))->assertOk();
    $reportProps = $reportRes->viewData('page')['props']['report'];
    expect($reportProps['key'])->toBe('inventory')
        ->and($reportProps['records'])->toHaveCount(1)
        ->and($reportProps['stockSummary'])->toHaveCount(1);

    $xlsxRes = $this->actingAs($admin)->get(route('reports.export.xlsx', ['tab' => 'inventory']))->assertOk();
    $xlsxPath = $xlsxRes->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($xlsxPath))->toBeTrue();
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $zip->close();
    expect($workbookXml)->toContain('Stock &amp; Expiry')
        ->toContain('Dispensary Receipts')
        ->toContain('Movement Ledger');

    $pdfRes = $this->actingAs($admin)->get(route('reports.export.pdf', ['tab' => 'inventory']))->assertOk();
    expect(substr($pdfRes->getContent(), 0, 4))->toBe('%PDF');
});
