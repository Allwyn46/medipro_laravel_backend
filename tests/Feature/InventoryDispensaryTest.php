<?php

use App\Models\DispensePayment;
use App\Models\Doctor;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\StockMovement;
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

test('inventory roles are isolated from clinical routes and admin reports while doctors are blocked from inventory', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $manager = makeUser(User::ROLE_INVENTORY_MANAGER);
    $staff = makeUser(User::ROLE_INVENTORY_STAFF);
    [$doctorUser] = makeDoctorWithUser('Dr. Clinical');

    // Inventory staff & manager blocked from clinical CRM + reports + staff settings
    foreach ([$manager, $staff] as $invUser) {
        $this->actingAs($invUser)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($invUser)->get(route('pipeline'))->assertForbidden();
        $this->actingAs($invUser)->get(route('leads.index'))->assertForbidden();
        $this->actingAs($invUser)->get(route('appointments.index'))->assertForbidden();
        $this->actingAs($invUser)->get(route('patients.index'))->assertForbidden();
        $this->actingAs($invUser)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($invUser)->get(route('settings.staff'))->assertForbidden();
        $this->actingAs($invUser)->get(route('inventory.index'))->assertOk();
        $this->actingAs($invUser)->get(route('dispensary.index'))->assertOk();
    }

    // Doctor blocked from inventory and dispensary routes
    $this->actingAs($doctorUser)->get(route('inventory.index'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('dispensary.index'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('inventory.patients.search'))->assertForbidden();

    // Admin allowed everywhere
    $this->actingAs($admin)->get(route('inventory.index'))->assertOk();
    $this->actingAs($admin)->get(route('dispensary.index'))->assertOk();
    $this->actingAs($admin)->get(route('settings.staff'))->assertOk();
});

test('login enforces active flag and redirects inventory users to inventory workspace', function () {
    $manager = makeUser(User::ROLE_INVENTORY_MANAGER, true, 'inv.mgr@clinic.test');
    $inactive = makeUser(User::ROLE_INVENTORY_STAFF, false, 'inv.off@clinic.test');

    $this->postJson('/login', [
        'email' => $inactive->email,
        'password' => 'secret123',
    ])->assertStatus(403);

    $this->postJson('/login', [
        'email' => $manager->email,
        'password' => 'secret123',
    ])->assertOk()
        ->assertJsonPath('redirect', route('inventory.index'));
});

test('admin manages inventory staff and manager accounts while staff cannot access supervisor actions', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $staff = makeUser(User::ROLE_INVENTORY_STAFF);
    $doctor = makeUser(User::ROLE_DOCTOR);

    // Admin creates inventory staff
    $createRes = $this->actingAs($admin)->postJson(route('settings.staff.store'), [
        'name' => 'Priya Nair',
        'email' => 'priya.inv@clinic.test',
        'password' => 'pass1234',
        'role' => User::ROLE_INVENTORY_STAFF,
    ])->assertCreated();

    $newUserId = $createRes->json('staffUser.id');

    // Admin promotes role & deactivates
    $this->actingAs($admin)->patchJson(route('settings.staff.update', ['id' => $newUserId]), [
        'role' => User::ROLE_INVENTORY_MANAGER,
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('staffUser.role', User::ROLE_INVENTORY_MANAGER)
        ->assertJsonPath('staffUser.is_active', false);

    // Admin cannot mutate doctor/admin through staff settings endpoint
    $this->actingAs($admin)->patchJson(route('settings.staff.update', ['id' => $doctor->id]), [
        'is_active' => false,
    ])->assertForbidden();

    // Inventory staff is blocked from item/batch creation, write-off, and voiding
    $this->actingAs($staff)->postJson(route('inventory.items.store'), [
        'sku' => 'MED-999',
        'name' => 'Blocked Item',
        'category' => 'medicine',
        'base_unit_name' => 'Tablet',
        'units_per_pack' => 10,
        'selling_price_base' => 10,
        'reorder_level_base' => 5,
    ])->assertForbidden();

    $this->actingAs($staff)->postJson(route('inventory.batches.store'), [
        'item_id' => 1,
        'batch_number' => 'B-1',
        'packs' => 1,
    ])->assertForbidden();
});

test('pack to base conversion creates immutable intake movement and enforces ledger append-only protection', function () {
    $manager = makeUser(User::ROLE_INVENTORY_MANAGER);

    $itemRes = $this->actingAs($manager)->postJson(route('inventory.items.store'), [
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

    $batchRes = $this->actingAs($manager)->postJson(route('inventory.batches.store'), [
        'item_id' => $itemId,
        'batch_number' => 'LOT-AMX-01',
        'expiry_date' => now()->addMonths(6)->format('Y-m-d'),
        'packs' => 2,
        'loose_units' => 5,
        'unit_cost_base' => 6.00,
        'invoice_ref' => 'INV-101',
    ])->assertCreated();

    expect($batchRes->json('batch.qty_received_base'))->toBe(25)
        ->and($batchRes->json('batch.qty_remaining_base'))->toBe(25);

    $movement = StockMovement::where('batch_id', $batchRes->json('batch.id'))->firstOrFail();
    expect($movement->movement_type)->toBe('intake')
        ->and($movement->qty_delta_base)->toBe(25)
        ->and($movement->balance_after_base)->toBe(25);

    expect(fn () => $movement->update(['qty_delta_base' => 100]))->toThrow(LogicException::class);
    expect(fn () => $movement->delete())->toThrow(LogicException::class);
});

test('fefo picks soonest expiring non-quarantined batches first, blocks expired and insufficient stock, and splits across batches', function () {
    $manager = makeUser(User::ROLE_INVENTORY_MANAGER);
    $staff = makeUser(User::ROLE_INVENTORY_STAFF);
    [$doctorUser, $doctor] = makeDoctorWithUser('Dr. Ortho', 'Orthopedics');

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
        'created_by' => $manager->id,
    ]);

    $expiredBatch = InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'LOT-EXPIRED',
        'expiry_date' => now()->subDays(5)->format('Y-m-d'),
        'qty_received_base' => 20,
        'qty_remaining_base' => 20,
        'unit_cost_base' => 4,
        'received_at' => now(),
        'received_by' => $manager->id,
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
        'received_by' => $manager->id,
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
        'received_by' => $manager->id,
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
        'received_by' => $manager->id,
        'is_quarantined' => false,
    ]);

    // Total eligible = 4 + 10 = 14 (expired 20 & quarantined 10 excluded)
    // Requesting 15 must fail with 422 without modifying stock
    $this->actingAs($staff)->postJson(route('inventory.dispense'), [
        'type' => 'patient_dispense',
        'lead_id' => $lead->id,
        'doctor_id' => $doctor->id,
        'payment_status' => 'Paid',
        'items' => [
            ['item_id' => $item->id, 'packs' => 1, 'loose_units' => 5],
        ],
    ])->assertStatus(422);

    expect($soonBatch->fresh()->qty_remaining_base)->toBe(4);

    // Dispense 8 units: should take 4 from LOT-SOON and 4 from LOT-LATER
    $dispenseRes = $this->actingAs($staff)->postJson(route('inventory.dispense'), [
        'type' => 'patient_dispense',
        'lead_id' => $lead->id,
        'doctor_id' => $doctor->id,
        'payment_status' => 'Partially Paid',
        'paid_amount' => 30,
        'payment_method' => 'UPI',
        'items' => [
            ['item_id' => $item->id, 'packs' => 0, 'loose_units' => 8],
        ],
    ])->assertCreated();

    $txId = $dispenseRes->json('transaction.id');

    expect($expiredBatch->fresh()->qty_remaining_base)->toBe(20)
        ->and($quarantinedBatch->fresh()->qty_remaining_base)->toBe(10)
        ->and($soonBatch->fresh()->qty_remaining_base)->toBe(0)
        ->and($laterBatch->fresh()->qty_remaining_base)->toBe(6)
        ->and($dispenseRes->json('transaction.total_amount'))->toEqual(80)
        ->and($dispenseRes->json('transaction.paid_amount'))->toEqual(30)
        ->and($dispenseRes->json('transaction.balance_due'))->toEqual(50)
        ->and($dispenseRes->json('transaction.payment_status'))->toBe('Partially Paid');

    // Consultation lead value stays untouched (separate billing receipt)
    $lead->refresh();
    expect((float) $lead->value)->toBe(1500.0)
        ->and((float) $lead->paid_amount)->toBe(1500.0);

    // Follow-up settlement settles receipt to Paid
    $payRes = $this->actingAs($staff)->postJson(route('inventory.transactions.payments', ['id' => $txId]), [
        'amount' => 50,
        'payment_method' => 'Cash',
        'notes' => 'Settled balance',
    ])->assertOk();

    expect($payRes->json('transaction.payment_status'))->toBe('Paid')
        ->and($payRes->json('transaction.balance_due'))->toEqual(0)
        ->and(DispensePayment::where('transaction_id', $txId)->count())->toBe(2);

    // Receipt PDF works for owning doctor and inventory staff, blocked for another doctor
    $pdfRes = $this->actingAs($doctorUser)->get(route('inventory.transactions.receipt', ['id' => $txId]))->assertOk();
    expect(substr($pdfRes->getContent(), 0, 4))->toBe('%PDF');

    [$otherDoctorUser] = makeDoctorWithUser('Dr. Other');
    $this->actingAs($otherDoctorUser)->get(route('inventory.transactions.receipt', ['id' => $txId]))->assertForbidden();

    // Owning doctor sees read-only Dispensary History + catalog items on Lead Show
    $showRes = $this->actingAs($doctorUser)->get(route('leads.show', ['id' => $lead->id]))->assertOk();
    $leadProps = $showRes->viewData('page')['props'];
    $leadDispenses = $leadProps['dispenseTransactions'];
    expect($leadDispenses)->toHaveCount(1)
        ->and($leadDispenses[0]['receipt_number'])->toBe($dispenseRes->json('transaction.receipt_number'))
        ->and($leadProps['dispensaryItems'])->toHaveCount(1);

    // Lead-scoped Patient Dispensary locks lead_id to the route lead and blocks other doctors
    $otherLead = Lead::factory()->create([
        'name' => 'Another Patient',
        'doctor' => $doctor->name,
        'doctor_id' => $doctor->id,
    ]);

    $this->actingAs($otherDoctorUser)->postJson(route('leads.dispensary.preview-fefo', ['id' => $lead->id]), [
        'items' => [['item_id' => $item->id, 'packs' => 0, 'loose_units' => 1]],
    ])->assertForbidden();

    $this->actingAs($doctorUser)->postJson(route('leads.dispensary.preview-fefo', ['id' => $lead->id]), [
        'items' => [['item_id' => $item->id, 'packs' => 0, 'loose_units' => 1]],
    ])->assertOk()->assertJsonPath('sufficient', true);

    $this->actingAs($otherDoctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [['item_id' => $item->id, 'packs' => 0, 'loose_units' => 1]],
    ])->assertForbidden();

    $this->actingAs($doctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'items' => [[
            'item_id' => $item->id,
            'packs' => 0,
            'loose_units' => 1,
            'food_timing' => 'Mid Meal',
            'dosage_slots' => ['Night'],
        ]],
    ])->assertStatus(422);

    $leadScopedDispense = $this->actingAs($doctorUser)->postJson(route('leads.dispensary.store', ['id' => $lead->id]), [
        'type' => 'clinic_use',
        'lead_id' => $otherLead->id,
        'payment_status' => 'Paid',
        'items' => [[
            'item_id' => $item->id,
            'packs' => 0,
            'loose_units' => 1,
            'food_timing' => 'After Food',
            'dosage_slots' => ['Morning', 'Evening'],
        ]],
    ])->assertCreated();

    expect($leadScopedDispense->json('transaction.lead_id'))->toBe($lead->id)
        ->and($leadScopedDispense->json('transaction.type'))->toBe('patient_dispense')
        ->and($leadScopedDispense->json('transaction.items.0.food_timing'))->toBe('After Food')
        ->and($leadScopedDispense->json('transaction.items.0.dosage_slots'))->toBe(['Morning', 'Evening']);

    // Supervisor clerical void restores both LOT-SOON (+4) and LOT-LATER (+4) and blocks void by staff
    $this->actingAs($staff)->postJson(route('inventory.transactions.void', ['id' => $txId]), [
        'reason' => 'Staff cannot void',
    ])->assertForbidden();

    $voidRes = $this->actingAs($manager)->postJson(route('inventory.transactions.void', ['id' => $txId]), [
        'reason' => 'Wrong dosage selected before handoff',
    ])->assertOk();

    expect($voidRes->json('transaction.status'))->toBe('voided')
        ->and($soonBatch->fresh()->qty_remaining_base)->toBe(4)
        ->and($laterBatch->fresh()->qty_remaining_base)->toBe(9)
        ->and(StockMovement::where('movement_type', 'void_reversal')->where('reference_id', $txId)->count())->toBe(2);
});

test('clinic use charges zero, write-offs quarantine batches, and admin inventory reports & exports succeed', function () {
    $admin = makeUser(User::ROLE_ADMIN);
    $manager = makeUser(User::ROLE_INVENTORY_MANAGER);
    $staff = makeUser(User::ROLE_INVENTORY_STAFF);
    [, $doctor] = makeDoctorWithUser('Dr. Dental', 'Dental');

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
        'created_by' => $manager->id,
    ]);

    $batch = InventoryBatch::create([
        'item_id' => $gauze->id,
        'batch_number' => 'LOT-GZ-99',
        'expiry_date' => null,
        'qty_received_base' => 50,
        'qty_remaining_base' => 50,
        'unit_cost_base' => 2,
        'received_at' => now(),
        'received_by' => $manager->id,
        'is_quarantined' => false,
    ]);

    // Clinic Use issues 15 swabs at zero patient charge
    $clinicRes = $this->actingAs($staff)->postJson(route('inventory.dispense'), [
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
    $this->actingAs($staff)->postJson(route('inventory.transactions.payments', ['id' => $clinicTxId]), [
        'amount' => 10,
    ])->assertStatus(422);

    // Supervisor writes off 5 damaged units and quarantines remaining batch
    $this->actingAs($manager)->postJson(route('inventory.batches.write-off', ['id' => $batch->id]), [
        'qty_base' => 5,
        'reason' => 'Water damage on open box',
        'quarantine' => true,
    ])->assertOk();

    expect($batch->fresh()->qty_remaining_base)->toBe(30)
        ->and($batch->fresh()->is_quarantined)->toBeTrue();

    // Admin inventory report tab renders and exports XLSX + PDF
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
