<?php

use App\Models\Doctor;
use App\Models\FollowUpReminder;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\OpdInvestigation;
use App\Models\OpdVisit;
use App\Models\User;
use App\Notifications\FollowUpReminderNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function createOpdDoctor(string $name, string $specialty, string $email): array
{
    $user = User::factory()->create([
        'name' => $name,
        'email' => $email,
        'password' => Hash::make('Secret@123'),
        'role' => User::ROLE_DOCTOR,
        'is_active' => true,
    ]);

    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => $name,
        'specialty' => $specialty,
        'qualification' => 'MBBS, MD',
        'registration_number' => 'KMC-88412',
        'email' => $email,
        'consultation_fee' => 800,
        'room' => 'OPD-1',
        'is_active' => true,
    ]);

    return [$user, $doctor];
}

test('full 7-step OPD workflow enforces receptionist boundaries, UHID, red-flag priority, dual PDFs, stocked Rx sync, free follow-up, and cron reminder', function () {
    Storage::fake('local');
    Notification::fake();

    $admin = User::factory()->admin()->create();
    [$doctorUser, $doctor] = createOpdDoctor('Dr. Anand Verma', 'General Medicine', 'anand.opd@medipro.com');
    [$otherDoctorUser] = createOpdDoctor('Dr. Meera Iyer', 'ENT', 'meera.opd@medipro.com');

    $receptionist = User::factory()->create([
        'name' => 'Reception Desk',
        'email' => 'opd.reception@medipro.com',
        'role' => User::ROLE_RECEPTIONIST,
        'is_active' => true,
    ]);

    // Stocked inventory item for Rx routing
    $item = InventoryItem::create([
        'sku' => 'TAB-PARA-650',
        'name' => 'Paracetamol 650mg',
        'category' => 'medicine',
        'base_unit_name' => 'Tablet',
        'pack_unit_name' => 'Strip',
        'units_per_pack' => 10,
        'selling_price_base' => 5.0,
        'reorder_level_base' => 10,
        'is_active' => true,
        'created_by' => $admin->id,
    ]);

    InventoryBatch::create([
        'item_id' => $item->id,
        'batch_number' => 'OPD-B1',
        'expiry_date' => now()->addMonths(6)->format('Y-m-d'),
        'qty_received_base' => 100,
        'qty_remaining_base' => 100,
        'unit_cost_base' => 2.0,
        'received_by' => $admin->id,
        'received_at' => now(),
    ]);

    // Partially Paid rejected on OPD registration
    $this->actingAs($receptionist)->postJson(route('opd.visits.store'), [
        'doctor_id' => $doctor->id,
        'visit_type' => 'new',
        'arrival_channel' => 'walk_in',
        'name' => 'Ramesh Kumar',
        'phone' => '+91 98765 11111',
        'age' => '45',
        'gender' => 'Male',
        'treatment_consent' => true,
        'payment_status' => 'Partially Paid',
    ])->assertUnprocessable();

    // Receptionist registers patient with consent + Paid consultation fee
    $regRes = $this->actingAs($receptionist)->postJson(route('opd.visits.store'), [
        'doctor_id' => $doctor->id,
        'visit_type' => 'new',
        'arrival_channel' => 'walk_in',
        'name' => 'Ramesh Kumar',
        'phone' => '+91 98765 11111',
        'email' => 'ramesh@example.com',
        'age' => '45',
        'gender' => 'Male',
        'address' => 'Indiranagar',
        'abha_id' => '91-1234-5678-9012',
        'treatment_consent' => true,
        'consultation_fee' => 800,
        'payment_status' => 'Paid',
        'payment_method' => 'UPI',
    ])->assertCreated();

    $visitId = $regRes->json('visit.id');
    $leadId = $regRes->json('visit.lead_id');
    $lead = Lead::findOrFail($leadId);

    expect($lead->uhid)->toStartWith('UHID-')
        ->and($regRes->json('visit.token_number'))->toBe(1)
        ->and($regRes->json('visit.invoices.0.payment_status'))->toBe('Paid');

    // Family member sharing same mobile gets separate UHID via staff phone-first booking without email
    $this->actingAs($receptionist)->postJson(route('appointments.store'), [
        'patientName' => 'Sita Kumar',
        'patientPhone' => '9876511111',
        'service' => 'General Medicine',
        'doctor' => $doctor->name,
        'date' => 'Tomorrow',
        'time' => '11:00 AM',
    ])->assertCreated();

    expect(Lead::where('name', 'Sita Kumar')->first()->uhid)
        ->not->toBe($lead->uhid);

    // Step 4: Receptionist enters critical vitals -> auto BMI + Red Flag priority escalation
    $vitalsRes = $this->actingAs($receptionist)->postJson(route('opd.visits.vitals', ['id' => $visitId]), [
        'weight_kg' => 80,
        'height_cm' => 160,
        'bp_systolic' => 190,
        'bp_diastolic' => 115,
        'pulse_bpm' => 98,
        'temperature_c' => 37.2,
        'spo2_percent' => 97,
        'chief_complaint' => 'Severe headache and dizziness',
    ])->assertOk();

    expect($vitalsRes->json('visit.vitals.is_red_flag'))->toBeTrue()
        ->and((float) $vitalsRes->json('visit.vitals.bmi'))->toEqual(31.25)
        ->and($vitalsRes->json('visit.priority_order'))->toBe(0);

    // Receptionist is strictly blocked (403) from writing clinical consultation
    $this->actingAs($receptionist)->postJson(route('opd.visits.consultation', ['id' => $visitId]), [
        'final_diagnosis' => 'Hypertension',
    ])->assertForbidden();

    // Another doctor is also strictly blocked (403)
    $this->actingAs($otherDoctorUser)->postJson(route('opd.visits.consultation', ['id' => $visitId]), [
        'final_diagnosis' => 'Hypertension',
    ])->assertForbidden();

    // Step 5: Assigned Doctor completes consultation with stocked + external Rx, ordered lab/procedure, follow_up_date, private_notes
    $followUpDate = now()->addDays(5)->format('Y-m-d');
    $consultRes = $this->actingAs($doctorUser)->postJson(route('opd.visits.consultation', ['id' => $visitId]), [
        'history_of_present_illness' => 'Elevated BP since morning.',
        'allergies' => 'Sulfa drugs',
        'final_diagnosis' => 'Hypertensive urgency',
        'icd_code' => 'I16.0',
        'advice' => 'Low salt diet, rest',
        'follow_up_date' => $followUpDate,
        'private_notes' => 'Confidential physician-only note.',
        'mark_completed' => true,
        'prescriptions' => [
            [
                'inventory_item_id' => $item->id,
                'medicine_name' => 'Paracetamol 650mg',
                'dose' => '650mg',
                'frequency' => 'SOS',
                'duration_days' => 3,
                'qty_base' => 6,
                'dosage_slots' => ['Morning', 'Evening'],
                'food_timing' => 'After Food',
            ],
            [
                'inventory_item_id' => null,
                'medicine_name' => 'Amlodipine 5mg (External)',
                'dose' => '5mg',
                'frequency' => '1-0-0',
                'duration_days' => 15,
                'qty_base' => 15,
                'dosage_slots' => ['Morning'],
                'food_timing' => 'Before Food',
            ],
        ],
        'investigations' => [
            [
                'item_type' => 'lab',
                'name' => 'Renal Function Test',
                'fee' => 450,
            ],
            [
                'item_type' => 'procedure',
                'name' => '12-Lead ECG',
                'fee' => 350,
            ],
        ],
    ])->assertOk();

    expect($consultRes->json('visit.queue_status'))->toBe('post_consultation')
        ->and($lead->fresh()->known_allergies)->toBe('Sulfa drugs');

    // Stocked medicine routed to Dispensary Counter automatically as prescribed
    $this->assertDatabaseHas('dispense_transactions', [
        'lead_id' => $lead->id,
        'status' => 'prescribed',
    ]);

    // Receptionist viewing OPD index NEVER receives doctor's private_notes
    $recOpd = $this->actingAs($receptionist)->get(route('opd.index'))->assertOk();
    $recVisits = $recOpd->viewData('page')['props']['visits'];
    expect($recVisits[0]['consultation']['private_notes'])->toBeNull();

    // Doctor viewing OPD index sees their private_notes
    $docOpd = $this->actingAs($doctorUser)->get(route('opd.index'))->assertOk();
    expect($docOpd->viewData('page')['props']['visits'][0]['consultation']['private_notes'])
        ->toBe('Confidential physician-only note.');

    // Step 6: Receptionist bills ordered investigations/procedures, attaches result report, and books follow-up
    $invIds = OpdInvestigation::where('opd_visit_id', $visitId)->pluck('id')->all();

    $billRes = $this->actingAs($receptionist)->postJson(route('opd.visits.post-bill', ['id' => $visitId]), [
        'investigation_ids' => $invIds,
        'payment_status' => 'Paid',
        'payment_method' => 'Card',
    ])->assertOk();

    expect($billRes->json('visit.invoices'))->toHaveCount(2)
        ->and((float) $billRes->json('visit.invoices.1.total_amount'))->toEqual(800.0);

    $this->actingAs($receptionist)->post(route('opd.investigations.update', ['id' => $invIds[0]]), [
        'status' => 'completed',
        'result_summary' => 'Creatinine 0.9 mg/dL (Normal)',
        'file' => UploadedFile::fake()->create('rft-report.pdf', 120, 'application/pdf'),
    ])->assertOk();

    expect(OpdInvestigation::find($invIds[0])->result_document_id)->not->toBeNull();

    $this->actingAs($receptionist)->postJson(route('opd.visits.follow-up', ['id' => $visitId]), [
        'date' => $followUpDate,
        'time' => '10:30 AM',
        'mark_visit_completed' => true,
    ])->assertCreated();

    expect(OpdVisit::find($visitId)->queue_status)->toBe('completed');

    // Dual PDFs + Visit Summary PDF render properly
    foreach (['opd.visits.prescription-pdf', 'opd.visits.receipt-pdf', 'opd.visits.summary-pdf'] as $pdfRoute) {
        $pdfRes = $this->actingAs($receptionist)->get(route($pdfRoute, ['id' => $visitId]))->assertOk();
        expect(substr((string) $pdfRes->getContent(), 0, 4))->toBe('%PDF');
    }

    // Free follow-up check within 7 days after Paid consultation with same doctor
    $searchRes = $this->actingAs($receptionist)->getJson(route('opd.patients.search', [
        'q' => '9876511111',
        'doctor_id' => $doctor->id,
    ]))->assertOk();

    $rameshMatch = collect($searchRes->json('patients'))->firstWhere('id', $leadId);
    expect($rameshMatch['eligible_free_followup'])->toBeTrue();

    $followUpVisitRes = $this->actingAs($receptionist)->postJson(route('opd.visits.store'), [
        'lead_id' => $leadId,
        'doctor_id' => $doctor->id,
        'visit_type' => 'follow_up',
        'arrival_channel' => 'appointment',
        'payment_status' => 'Paid',
    ])->assertCreated();

    expect($followUpVisitRes->json('visit.is_free_followup'))->toBeTrue()
        ->and((float) $followUpVisitRes->json('visit.consultation_fee'))->toEqual(0.0);

    // Phase 4: Cron follow-up command triggers idempotently on doctor's follow_up_date
    $this->artisan('opd:send-followup-reminders', ['--date' => $followUpDate])
        ->assertSuccessful();

    Notification::assertSentOnDemand(FollowUpReminderNotification::class);
    expect(FollowUpReminder::where('opd_visit_id', $visitId)->count())->toBe(3);

    // Re-running cron on same date does not duplicate rows or emails
    $this->artisan('opd:send-followup-reminders', ['--date' => $followUpDate])
        ->assertSuccessful();
    expect(FollowUpReminder::where('opd_visit_id', $visitId)->count())->toBe(3);
});
