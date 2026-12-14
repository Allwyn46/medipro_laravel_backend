<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispensaryController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadDocumentController;
use App\Http\Controllers\LeadFormFieldController;
use App\Http\Controllers\OpdController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffUserController;
use App\Models\Appointment;
use App\Models\Doctor;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $bookedSlots = Appointment::whereIn('status', ['Confirmed', 'Scheduled', 'In Progress', 'Awaiting Confirmation'])
        ->select(['id', 'doctor', 'date', 'time', 'status'])
        ->get();

    $doctors = Doctor::active()
        ->orderBy('id')
        ->get(['id', 'name', 'specialty', 'consultation_fee', 'room', 'email', 'phone', 'is_active']);

    return inertia('welcome', [
        'bookedSlots' => $bookedSlots,
        'doctors' => $doctors,
    ]);
})->name('home');

Route::get('/staff', fn () => auth()->check()
    ? redirect()->route(auth()->user()->defaultHomeRouteName())
    : redirect()->route('login'))->name('staff.portal');
Route::inertia('/error', 'ErrorPages/wentWrong')->name('error');

// PUBLIC APPOINTMENT & DOCTOR APIS
Route::post('/api/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
Route::get('/api/appointments/booked-slots', [AppointmentController::class, 'bookedSlots'])->name('appointments.booked-slots');
Route::get('/api/doctors', [DoctorController::class, 'index'])->name('doctors.index');
Route::get('/appointments/confirm-email/{token}', [AppointmentController::class, 'confirmViaEmail'])->name('appointments.email-confirm');

// AUTH ROUTES
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // DISPENSARY RECEIPT PDF (Accessible to Admin, Inventory roles, or owning Doctor)
    Route::get('/api/inventory/transactions/{id}/receipt.pdf', [DispensaryController::class, 'receiptPdf'])
        ->name('inventory.transactions.receipt');

    // CLINICAL CRM & FRONT-DESK SHARED ROUTES (Admin, Doctors, Receptionist)
    Route::middleware('role:admin,doctor,receptionist')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
        Route::get('/leads/{id}', [LeadController::class, 'show'])->name('leads.show');
        Route::get('/appointments', [AppointmentController::class, 'registry'])->name('appointments.index');

        // APPOINTMENT MANAGEMENT APIS
        Route::get('/api/patients', [AppointmentController::class, 'patients'])->name('patients.index');
        Route::patch('/api/appointments/{id}', [AppointmentController::class, 'update'])->name('appointments.update');
        Route::patch('/appointments/{id}', [AppointmentController::class, 'update']);
        Route::post('/api/appointments/{id}/confirm', [AppointmentController::class, 'confirm'])->name('appointments.confirm');
        Route::post('/api/appointments/{id}/decline', [AppointmentController::class, 'decline'])->name('appointments.decline');

        // PATIENT REGISTRATION & DIAGNOSTIC / REPORT ATTACHMENTS
        Route::post('/api/leads', [LeadController::class, 'store'])->name('leads.store');
        Route::post('/api/leads/{id}/documents', [LeadDocumentController::class, 'store'])->name('leads.documents.store');
        Route::get('/api/leads/{id}/documents/{documentId}/stream', [LeadDocumentController::class, 'stream'])->name('leads.documents.stream');
        Route::get('/api/leads/{id}/documents/{documentId}/download', [LeadDocumentController::class, 'download'])->name('leads.documents.download');

        // OPD DESK, QUEUE, VITALS, POST-CONSULTATION BILLING & PDFS
        Route::get('/opd', [OpdController::class, 'index'])->name('opd.index');
        Route::get('/api/opd/patients/search', [OpdController::class, 'searchPatients'])->name('opd.patients.search');
        Route::post('/api/opd/visits', [OpdController::class, 'registerVisit'])->name('opd.visits.store');
        Route::post('/api/opd/visits/{id}/vitals', [OpdController::class, 'saveVitals'])->name('opd.visits.vitals');
        Route::post('/api/opd/visits/{id}/post-bill', [OpdController::class, 'collectPostConsultationBill'])->name('opd.visits.post-bill');
        Route::post('/api/opd/visits/{id}/follow-up', [OpdController::class, 'bookFollowUp'])->name('opd.visits.follow-up');
        Route::post('/api/opd/investigations/{id}', [OpdController::class, 'updateInvestigation'])->name('opd.investigations.update');
        Route::get('/opd/visits/{id}/prescription.pdf', [OpdController::class, 'prescriptionPdf'])->name('opd.visits.prescription-pdf');
        Route::get('/opd/visits/{id}/receipt.pdf', [OpdController::class, 'receiptPdf'])->name('opd.visits.receipt-pdf');
        Route::get('/opd/visits/{id}/summary.pdf', [OpdController::class, 'summaryPdf'])->name('opd.visits.summary-pdf');
    });

    // DOCTOR & ADMIN CLINICAL ACTIONS (Blocked for Receptionist & Inventory roles)
    Route::middleware('role:admin,doctor')->group(function () {
        Route::get('/pipeline', [PipelineController::class, 'index'])->name('pipeline');
        Route::patch('/api/leads/{id}/status', [LeadController::class, 'updateStatus'])->name('leads.update-status');
        Route::post('/api/leads/{id}/notes', [LeadController::class, 'addNote'])->name('leads.add-note');
        Route::post('/api/leads/{id}/documents/{documentId}/void', [LeadDocumentController::class, 'void'])->name('leads.documents.void');
        Route::post('/api/opd/visits/{id}/consultation', [OpdController::class, 'saveConsultation'])->name('opd.visits.consultation');

        // PATIENT-SCOPED DISPENSARY (Single Patient Page)
        Route::post('/api/leads/{id}/preview-fefo', [DispensaryController::class, 'previewFefoForLead'])->name('leads.dispensary.preview-fefo');
        Route::post('/api/leads/{id}/dispense', [DispensaryController::class, 'storeForLead'])->name('leads.dispensary.store');
    });

    // INVENTORY CATALOG, STOCK INTAKE & REMOVAL REQUESTS (Admin & Inventory Manager only)
    Route::middleware('role:admin,inventory_manager')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/api/inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items.store');
        Route::patch('/api/inventory/items/{id}', [InventoryController::class, 'updateItem'])->name('inventory.items.update');
        Route::post('/api/inventory/batches', [InventoryController::class, 'storeBatch'])->name('inventory.batches.store');
        Route::post('/api/inventory/batches/{id}/write-off', [InventoryController::class, 'writeOffBatch'])->name('inventory.batches.write-off');
    });

    // PRESCRIPTION DISPENSARY COUNTER (Admin & Prescription Dispensary Staff only)
    Route::middleware('role:admin,inventory_staff')->group(function () {
        Route::get('/dispensary', [DispensaryController::class, 'index'])->name('dispensary.index');
        Route::get('/api/inventory/patients/search', [DispensaryController::class, 'searchPatients'])
            ->name('inventory.patients.search');
        Route::get('/api/inventory/patients/{id}/prescriptions', [DispensaryController::class, 'patientPrescriptions'])
            ->name('inventory.patients.prescriptions');
        Route::post('/api/inventory/patients/{id}/dispense-prescribed', [DispensaryController::class, 'dispenseForPatient'])
            ->name('inventory.patients.dispense-prescribed');
        Route::post('/api/inventory/preview-fefo', [DispensaryController::class, 'previewFefo'])
            ->name('inventory.preview-fefo');
        Route::post('/api/inventory/prescriptions/{id}/dispense', [DispensaryController::class, 'dispensePrescription'])
            ->name('inventory.prescriptions.dispense');
        Route::post('/api/inventory/transactions/{id}/payments', [DispensaryController::class, 'recordPayment'])
            ->name('inventory.transactions.payments');
    });

    // ADMIN ONLY INVENTORY & DISPENSARY CONTROLS
    Route::middleware('admin')->group(function () {
        Route::post('/api/inventory/dispense', [DispensaryController::class, 'store'])
            ->name('inventory.dispense');
        Route::post('/api/inventory/transactions/{id}/void', [DispensaryController::class, 'voidTransaction'])
            ->name('inventory.transactions.void');
        Route::post('/api/inventory/removal-requests/{id}/approve', [InventoryController::class, 'approveRemovalRequest'])
            ->name('inventory.removal-requests.approve');
        Route::post('/api/inventory/removal-requests/{id}/reject', [InventoryController::class, 'rejectRemovalRequest'])
            ->name('inventory.removal-requests.reject');
    });

    // ADMIN ONLY ROUTES
    Route::middleware('admin')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/xlsx', [ReportController::class, 'exportXlsx'])->name('reports.export.xlsx');
        Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');

        Route::post('/api/appointments/reset-demo', [AppointmentController::class, 'resetDemo'])->name('appointments.reset-demo');

        // SETTINGS & LEAD FORM FIELDS
        Route::get('/settings/leads', [LeadController::class, 'settings'])->name('settings.leads');
        Route::get('/api/settings/lead-fields', [LeadFormFieldController::class, 'index'])->name('lead-fields.index');
        Route::post('/api/settings/lead-fields', [LeadFormFieldController::class, 'store'])->name('lead-fields.store');
        Route::patch('/api/settings/lead-fields/{id}/status', [LeadFormFieldController::class, 'updateStatus'])->name('lead-fields.update-status');
        Route::delete('/api/settings/lead-fields/{id}', [LeadFormFieldController::class, 'destroy'])->name('lead-fields.destroy');

        // DOCTOR MANAGEMENT
        Route::get('/settings/doctors', [DoctorController::class, 'settings'])->name('settings.doctors');
        Route::post('/api/doctors', [DoctorController::class, 'store'])->name('doctors.store');
        Route::patch('/api/doctors/{id}', [DoctorController::class, 'update'])->name('doctors.update');
        Route::delete('/api/doctors/{id}', [DoctorController::class, 'destroy'])->name('doctors.destroy');

        // INVENTORY STAFF & MANAGER ACCOUNT MANAGEMENT
        Route::get('/settings/staff', [StaffUserController::class, 'index'])->name('settings.staff');
        Route::post('/api/settings/staff', [StaffUserController::class, 'store'])->name('settings.staff.store');
        Route::patch('/api/settings/staff/{id}', [StaffUserController::class, 'update'])->name('settings.staff.update');
    });
});
