<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('all core pages and all 7 report tabs + exports render cleanly on a completely empty database', function () {
    $admin = User::factory()->admin()->create([
        'is_active' => true,
    ]);

    // Public routes
    $this->get(route('home'))->assertOk();
    $this->get(route('doctors.index'))->assertOk();
    $this->get(route('appointments.booked-slots'))->assertOk();

    // Authenticated clinical, inventory, settings pages
    foreach ([
        'dashboard',
        'pipeline',
        'leads.index',
        'appointments.index',
        'inventory.index',
        'dispensary.index',
        'settings.leads',
        'settings.doctors',
        'settings.staff',
    ] as $routeName) {
        $this->actingAs($admin)->get(route($routeName))->assertOk();
    }

    // All 7 admin report tabs + XLSX + PDF on empty tables
    foreach (['revenue', 'appointments', 'pipeline', 'documents', 'demographics', 'activity', 'inventory'] as $tab) {
        $this->actingAs($admin)->get(route('reports.index', ['tab' => $tab]))->assertOk();
        $this->actingAs($admin)->get(route('reports.export.xlsx', ['tab' => $tab]))->assertOk();
        $this->actingAs($admin)->get(route('reports.export.pdf', ['tab' => $tab]))->assertOk();
    }
});

test('doctor can fetch active custom lead fields, create lead, add note, and reassign appointment by real doctor_id', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    // Create two extra non-doctor users so doctor.id !== doctor.user_id cleanly
    User::factory()->create(['role' => User::ROLE_INVENTORY_STAFF, 'is_active' => true]);
    User::factory()->create(['role' => User::ROLE_INVENTORY_MANAGER, 'is_active' => true]);

    $docRes1 = $this->actingAs($admin)->postJson(route('doctors.store'), [
        'name' => 'Dr. Alpha',
        'email' => 'alpha@clinic.test',
        'password' => 'pass1234',
        'specialty' => 'Cardiology',
        'consultation_fee' => 1500,
    ])->assertCreated();

    $docRes2 = $this->actingAs($admin)->postJson(route('doctors.store'), [
        'name' => 'Dr. Beta',
        'email' => 'beta@clinic.test',
        'password' => 'pass1234',
        'specialty' => 'Orthopedics',
        'consultation_fee' => 1800,
    ])->assertCreated();

    $doc1 = Doctor::findOrFail($docRes1->json('doctor.id'));
    $doc2 = Doctor::findOrFail($docRes2->json('doctor.id'));
    $doc1User = $doc1->user;

    expect($doc2->id)->not->toBe($doc2->user_id);

    // Admin adds custom field; doctor receives active fields via /leads Inertia prop for + Add Lead dialog
    $this->actingAs($admin)->postJson(route('lead-fields.store'), [
        'label' => 'Referral Code',
        'type' => 'text',
        'is_required' => true,
    ])->assertCreated();

    $leadsPage = $this->actingAs($doc1User)->get(route('leads.index'))->assertOk();
    expect($leadsPage->viewData('page')['props']['customFields'])->toHaveCount(1);

    // Public portal books an appointment -> creates lead + pending appointment
    $bookingRes = $this->postJson(route('appointments.store'), [
        'patientName' => 'Kiran Patel',
        'patientEmail' => 'kiran@example.com',
        'patientPhone' => '+91 9876543210',
        'service' => 'Cardiology',
        'doctor' => $doc1->name,
        'date' => now()->addDays(2)->format('Y-m-d'),
        'time' => '10:30 AM',
        'source' => 'Website Booking',
    ])->assertCreated();

    $aptId = $bookingRes->json('appointment.id');
    $leadId = $bookingRes->json('appointment.lead_id');

    expect($leadId)->not->toBeNull();

    // Admin reassigns appointment to doc2 using doctors.id (previously broken by exists:users,id check)
    $updateRes = $this->actingAs($admin)->patchJson(route('appointments.update', ['id' => $aptId]), [
        'doctor_id' => $doc2->id,
        'room' => 'Suite 202',
    ])->assertOk();

    expect($updateRes->json('appointment.doctor_id'))->toBe($doc2->id)
        ->and($updateRes->json('appointment.doctor'))->toBe('Dr. Beta')
        ->and(Appointment::find($aptId)->doctor_id)->toBe($doc2->id);

    // Doc1 creates a new patient lead with required custom field & updates note/status
    $leadCreate = $this->actingAs($doc1User)->postJson(route('leads.store'), [
        'name' => 'Meera Nair',
        'phone' => '+91 9998887776',
        'age' => '29',
        'blood_group' => 'B+',
        'service' => 'Cardiology',
        'doctor' => $doc1->name,
        'status' => 'New patients',
        'priority' => 'High',
        'custom_fields' => ['referral_code' => 'CLINIC-10'],
    ])->assertCreated();

    $newLeadId = $leadCreate->json('lead.id');

    $this->actingAs($doc1User)->postJson(route('leads.add-note', ['id' => $newLeadId]), [
        'note' => 'Initial ECG ordered.',
    ])->assertOk();

    $this->actingAs($doc1User)->patchJson(route('leads.update-status', ['id' => $newLeadId]), [
        'status' => 'Confirmed patients',
        'value' => 2000,
        'payment_status' => 'Partially Paid',
        'paid_amount' => 1200,
    ])->assertOk()
        ->assertJsonPath('lead.paid_amount', 1200);
});

test('deactivating and reactivating a doctor syncs underlying user login status', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $docUser = User::factory()->create([
        'name' => 'Dr. Toggle',
        'email' => 'toggle@clinic.test',
        'password' => Hash::make('pass1234'),
        'role' => User::ROLE_DOCTOR,
        'is_active' => true,
    ]);

    $doctor = Doctor::create([
        'user_id' => $docUser->id,
        'name' => 'Dr. Toggle',
        'specialty' => 'General',
        'email' => 'toggle@clinic.test',
        'consultation_fee' => 1200,
        'is_active' => true,
    ]);

    // Deactivate doctor -> user account is disabled & login returns 403
    $this->actingAs($admin)->deleteJson(route('doctors.destroy', ['id' => $doctor->id]))->assertOk();
    expect($docUser->fresh()->is_active)->toBeFalse();

    Auth::logout();
    $this->postJson('/login', [
        'email' => 'toggle@clinic.test',
        'password' => 'pass1234',
    ])->assertStatus(403);

    // Reactivate doctor -> login succeeds again
    $this->actingAs($admin)->patchJson(route('doctors.update', ['id' => $doctor->id]), [
        'is_active' => true,
    ])->assertOk();
    expect($docUser->fresh()->is_active)->toBeTrue();

    Auth::logout();
    $this->postJson('/login', [
        'email' => 'toggle@clinic.test',
        'password' => 'pass1234',
    ])->assertOk();
});
