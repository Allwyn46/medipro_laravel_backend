<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadDocument;
use App\Models\LeadFormField;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeDoctorPair(string $name, string $specialty, bool $active = true): array
{
    $user = User::factory()->create([
        'name' => $name,
        'email' => str($name)->slug('.')->append('@clinic.test')->toString(),
        'role' => 'doctor',
    ]);

    $doctor = Doctor::create([
        'user_id' => $user->id,
        'name' => $name,
        'specialty' => $specialty,
        'email' => $user->email,
        'consultation_fee' => 1500,
        'room' => 'Suite 101',
        'is_active' => $active,
    ]);

    return [$user, $doctor];
}

test('guests and doctors are blocked from reports views and exports', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.export.xlsx'))->assertRedirect(route('login'));
    $this->get(route('reports.export.pdf'))->assertRedirect(route('login'));

    [$doctorUser] = makeDoctorPair('Dr. Access Check', 'Cardiology');

    $this->actingAs($doctorUser)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('reports.export.xlsx'))->assertForbidden();
    $this->actingAs($doctorUser)->get(route('reports.export.pdf'))->assertForbidden();
});

test('doctor revenue report separates paid, partially paid with paid_amount, pending, lost, and unassigned cases', function () {
    $admin = User::factory()->admin()->create();
    [, $cardioDoc] = makeDoctorPair('Dr. Cardio', 'Cardiology', true);
    [, $formerDoc] = makeDoctorPair('Dr. Former', 'Orthopedics', false);

    Lead::factory()->create([
        'name' => 'Paid Patient',
        'doctor' => $cardioDoc->name,
        'doctor_id' => $cardioDoc->id,
        'status' => 'Confirmed patients',
        'payment_status' => 'Paid',
        'value' => 4000,
        'paid_amount' => 4000,
        'created_at' => '2026-11-15 10:00:00',
    ]);

    Lead::factory()->create([
        'name' => 'Partial Patient',
        'doctor' => $cardioDoc->name,
        'doctor_id' => $cardioDoc->id,
        'status' => 'Confirmed patients',
        'payment_status' => 'Partially Paid',
        'value' => 5000,
        'paid_amount' => 2000,
        'created_at' => '2026-11-16 10:00:00',
    ]);

    Lead::factory()->create([
        'name' => 'Pending Inactive Doc Patient',
        'doctor' => $formerDoc->name,
        'doctor_id' => $formerDoc->id,
        'status' => 'Consultation Scheduled',
        'payment_status' => 'Pending',
        'value' => 2500,
        'paid_amount' => 0,
        'created_at' => '2026-11-17 10:00:00',
    ]);

    Lead::factory()->create([
        'name' => 'Lost Pending Patient',
        'doctor' => $cardioDoc->name,
        'doctor_id' => $cardioDoc->id,
        'status' => 'Lost',
        'payment_status' => 'Pending',
        'value' => 9000,
        'paid_amount' => 0,
        'created_at' => '2026-11-18 10:00:00',
    ]);

    Lead::factory()->create([
        'name' => 'Unassigned Paid Patient',
        'doctor' => 'Unknown Walkin',
        'doctor_id' => null,
        'status' => 'Confirmed patients',
        'payment_status' => 'Paid',
        'value' => 1000,
        'paid_amount' => 1000,
        'created_at' => '2026-11-19 10:00:00',
    ]);

    $response = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'revenue']));
    $response->assertOk();

    $report = $response->viewData('page')['props']['report'];
    $tabs = $report['paymentTabs'];

    expect($tabs['paid']['count'])->toBe(2)
        ->and($tabs['paid']['totalValue'])->toBe(5000.0)
        ->and($tabs['partially_paid']['count'])->toBe(1)
        ->and($tabs['partially_paid']['totalValue'])->toBe(5000.0)
        ->and($tabs['partially_paid']['collectedAmount'])->toBe(2000.0)
        ->and($tabs['partially_paid']['balanceDue'])->toBe(3000.0)
        ->and($tabs['pending']['count'])->toBe(1)
        ->and($tabs['pending']['totalValue'])->toBe(2500.0)
        ->and($tabs['lost']['count'])->toBe(1)
        ->and($tabs['lost']['totalValue'])->toBe(9000.0);

    // Inactive doctor and Unassigned bucket must appear in Doctor Summary
    $summaryNames = array_column($report['doctorSummary'], 'name');
    expect($summaryNames)->toContain('Dr. Former')
        ->and($summaryNames)->toContain('Unassigned / Clinic General');

    // Department filter restricts to Cardiology only
    $deptResponse = $this->actingAs($admin)->get(route('reports.index', [
        'tab' => 'revenue',
        'department' => 'Cardiology',
    ]));
    $deptReport = $deptResponse->viewData('page')['props']['report'];
    expect($deptReport['paymentTabs']['paid']['count'])->toBe(1)
        ->and($deptReport['paymentTabs']['pending']['count'])->toBe(0);
});

test('lead status update validates and persists paid_amount correctly', function () {
    $admin = User::factory()->admin()->create();
    [, $doc] = makeDoctorPair('Dr. Billing', 'Dental');
    $lead = Lead::factory()->create([
        'doctor' => $doc->name,
        'doctor_id' => $doc->id,
        'value' => 3000,
        'paid_amount' => 0,
        'payment_status' => 'Pending',
    ]);

    // Overpayment rejected
    $this->actingAs($admin)->patchJson(route('leads.update-status', $lead->id), [
        'status' => 'Confirmed patients',
        'value' => 3000,
        'payment_status' => 'Partially Paid',
        'paid_amount' => 3500,
    ])->assertUnprocessable();

    // Valid partial payment saved
    $this->actingAs($admin)->patchJson(route('leads.update-status', $lead->id), [
        'status' => 'Confirmed patients',
        'value' => 3000,
        'payment_status' => 'Partially Paid',
        'paid_amount' => 1200,
    ])->assertOk();

    expect((float) $lead->fresh()->paid_amount)->toBe(1200.0);

    // Marking Paid automatically settles full value
    $this->actingAs($admin)->patchJson(route('leads.update-status', $lead->id), [
        'status' => 'Confirmed patients',
        'value' => 3000,
        'payment_status' => 'Paid',
    ])->assertOk();

    expect((float) $lead->fresh()->paid_amount)->toBe(3000.0);
});

test('appointments, pipeline, documents, demographics, and activity report modules return accurate counts', function () {
    $admin = User::factory()->admin()->create();
    [$docUser, $doc] = makeDoctorPair('Dr. Multi', 'Cardiology');

    $lead = Lead::factory()->create([
        'name' => 'Test Patient',
        'age' => '34',
        'blood_group' => 'O+',
        'service' => 'Cardiology & ECG',
        'doctor' => $doc->name,
        'doctor_id' => $doc->id,
        'status' => 'Confirmed patients',
        'source' => 'Referral',
        'value' => 3000,
        'paid_amount' => 3000,
        'payment_status' => 'Paid',
        'custom_fields' => ['insurance' => 'Star Health'],
        'created_at' => '2026-11-10 09:00:00',
    ]);

    LeadFormField::create([
        'label' => 'Insurance Carrier',
        'name' => 'insurance',
        'type' => 'text',
        'is_required' => false,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    Appointment::create([
        'patient_name' => 'Test Patient',
        'patient_email' => 'patient@test.com',
        'patient_phone' => '9999999999',
        'service' => 'Cardiology & ECG',
        'doctor' => $doc->name,
        'doctor_id' => $doc->id,
        'lead_id' => $lead->id,
        'date' => 'Today',
        'time' => '10:00 AM',
        'status' => 'Confirmed',
        'type' => 'Initial Consultation',
        'duration' => '45 mins',
        'created_at' => '2026-11-10 08:30:00',
    ]);

    LeadActivity::create([
        'lead_id' => $lead->id,
        'type' => 'Consultation',
        'title' => 'ECG Completed',
        'description' => 'Normal sinus rhythm',
        'doctor' => $doc->name,
        'date' => '2026-11-10 10:30',
    ]);

    LeadDocument::create([
        'lead_id' => $lead->id,
        'category' => 'X-Ray',
        'title' => 'Chest Scan',
        'original_name' => 'chest.png',
        'file_name' => 'chest.png',
        'file_path' => 'leads/1/documents/chest.png',
        'file_size' => 2048,
        'mime_type' => 'image/png',
        'uploaded_by' => $docUser->id,
        'status' => 'active',
    ]);

    LeadDocument::create([
        'lead_id' => $lead->id,
        'category' => 'Blood Test',
        'title' => 'Mistaken Upload',
        'original_name' => 'wrong.pdf',
        'file_name' => 'wrong.pdf',
        'file_path' => 'leads/1/documents/wrong.pdf',
        'file_size' => 4096,
        'mime_type' => 'application/pdf',
        'uploaded_by' => $docUser->id,
        'status' => 'voided',
        'voided_reason' => 'Wrong patient',
        'voided_by' => $admin->id,
        'voided_at' => now(),
    ]);

    // Appointments report resolves "Today" relative to created_at (2026-11-10)
    $aptResp = $this->actingAs($admin)->get(route('reports.index', [
        'tab' => 'appointments',
        'from' => '2026-11-10',
        'to' => '2026-11-10',
    ]));
    $aptResp->assertOk();
    expect($aptResp->viewData('page')['props']['report']['records'])->toHaveCount(1);

    // Pipeline report
    $pipeResp = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'pipeline']));
    $pipeReport = $pipeResp->viewData('page')['props']['report'];
    expect($pipeReport['summary'][0]['value'])->toBe('1')
        ->and($pipeReport['summary'][1]['value'])->toBe('100%');

    // Documents report defaults to active only and never exposes file_path
    $docResp = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'documents']));
    $docReport = $docResp->viewData('page')['props']['report'];
    expect($docReport['records'])->toHaveCount(1)
        ->and($docReport['records'][0])->not->toHaveKey('file_path')
        ->and($docReport['summary'][2]['value'])->toBe('1'); // 1 voided record counted

    // Demographics report
    $demoResp = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'demographics']));
    $demoReport = $demoResp->viewData('page')['props']['report'];
    expect($demoReport['records'][0]['ageBracket'])->toBe('31–45')
        ->and($demoReport['records'][0]['bloodGroup'])->toBe('O+')
        ->and($demoReport['customFieldsBreakdown'][0]['responsesCount'])->toBe(1);

    // Activity report merges CRM activity + document upload/void audit (1 CRM + 2 uploads + 1 void = 4)
    $actResp = $this->actingAs($admin)->get(route('reports.index', ['tab' => 'activity']));
    $actReport = $actResp->viewData('page')['props']['report'];
    expect($actReport['records'])->toHaveCount(4);
});

test('admin can download valid multi-sheet xlsx and pdf files across report tabs', function () {
    $admin = User::factory()->admin()->create();
    [, $doc] = makeDoctorPair('Dr. Export', 'Cardiology');

    Lead::factory()->create([
        'doctor' => $doc->name,
        'doctor_id' => $doc->id,
        'status' => 'Confirmed patients',
        'payment_status' => 'Paid',
        'value' => 2200,
        'paid_amount' => 2200,
    ]);

    // Test XLSX download for Revenue (contains 5 sheets)
    $xlsxResp = $this->actingAs($admin)->get(route('reports.export.xlsx', ['tab' => 'revenue']));
    $xlsxResp->assertOk();
    expect($xlsxResp->headers->get('content-type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $xlsxPath = $xlsxResp->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($xlsxPath))->toBeTrue();
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $zip->close();

    expect($workbookXml)->toContain('Doctor Summary')
        ->toContain('Paid')
        ->toContain('Partially Paid')
        ->toContain('Pending')
        ->toContain('Lost');

    // Test PDF download across tabs
    foreach (['revenue', 'appointments', 'pipeline', 'documents', 'demographics', 'activity'] as $tab) {
        $pdfResp = $this->actingAs($admin)->get(route('reports.export.pdf', ['tab' => $tab]));
        $pdfResp->assertOk();
        expect($pdfResp->headers->get('content-type'))->toContain('application/pdf')
            ->and(substr((string) $pdfResp->getContent(), 0, 4))->toBe('%PDF');
    }
});
