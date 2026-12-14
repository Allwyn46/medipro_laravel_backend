<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\FollowUpReminder;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadDocument;
use App\Models\OpdConsultation;
use App\Models\OpdInvestigation;
use App\Models\OpdInvoice;
use App\Models\OpdPrescriptionItem;
use App\Models\OpdTriageVital;
use App\Models\OpdVisit;
use App\Models\User;
use App\Services\DispensaryBillingService;
use App\Services\InventoryFefoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OpdController extends Controller
{
    public function __construct(
        private readonly DispensaryBillingService $billingService,
        private readonly InventoryFefoService $fefoService,
    ) {}

    /**
     * Render the Outpatient (OPD) Desk, Queue, Vitals, Consultation, and Billing workspace.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $visitDate = $request->query('date') ?: now()->format('Y-m-d');

        $visitsQuery = OpdVisit::query()
            ->with([
                'lead',
                'doctor',
                'appointment',
                'vitals.recorder:id,name',
                'consultation.prescriptions.inventoryItem:id,name,sku,base_unit_name',
                'consultation.investigations',
                'investigations.resultDocument',
                'invoices.collector:id,name',
                'followUpReminders',
            ])
            ->whereDate('visit_date', $visitDate)
            ->orderBy('priority_order')
            ->orderBy('token_number')
            ->orderBy('id');

        if ($user && $user->isDoctor()) {
            $visitsQuery->where('doctor_id', $user->scopedDoctorId());
        }

        $visits = $visitsQuery->get()
            ->map(fn (OpdVisit $v): array => $this->serializeVisit($v, $user))
            ->values()
            ->all();

        $dueFollowUpsQuery = OpdConsultation::query()
            ->with(['lead:id,uhid,name,phone,email', 'doctor:id,name,specialty', 'visit:id,visit_number,visit_date'])
            ->whereDate('follow_up_date', '>=', now()->subDays(1)->format('Y-m-d'))
            ->whereDate('follow_up_date', '<=', now()->addDays(7)->format('Y-m-d'))
            ->orderBy('follow_up_date');

        if ($user && $user->isDoctor()) {
            $dueFollowUpsQuery->where('doctor_id', $user->scopedDoctorId());
        }

        $dueFollowUps = $dueFollowUpsQuery->limit(50)->get()->map(fn (OpdConsultation $c): array => [
            'consultation_id' => $c->id,
            'opd_visit_id' => $c->opd_visit_id,
            'visit_number' => $c->visit?->visit_number,
            'lead_id' => $c->lead_id,
            'uhid' => $c->lead?->uhid,
            'patient_name' => $c->lead?->name,
            'patient_phone' => $c->lead?->phone,
            'doctor_id' => $c->doctor_id,
            'doctor_name' => $c->doctor?->name,
            'follow_up_date' => $c->follow_up_date?->format('Y-m-d'),
            'is_due_today' => $c->follow_up_date?->isToday() ?? false,
        ])->values()->all();

        $remindersQuery = FollowUpReminder::query()
            ->with(['lead:id,uhid,name,phone', 'visit:id,visit_number,doctor_id'])
            ->orderByDesc('id')
            ->limit(30);

        if ($user && $user->isDoctor()) {
            $scopedId = $user->scopedDoctorId();
            $remindersQuery->whereHas('visit', fn ($q) => $q->where('doctor_id', $scopedId));
        }

        $doctors = Doctor::active()
            ->orderBy('name')
            ->get(['id', 'name', 'specialty', 'qualification', 'registration_number', 'consultation_fee', 'room']);

        $scheduledAppointmentsQuery = Appointment::query()
            ->with('doctorProfile:id,name,specialty,consultation_fee,room')
            ->whereIn('status', ['Confirmed', 'Scheduled', 'Awaiting Confirmation'])
            ->orderByDesc('id')
            ->limit(40);

        if ($user && $user->isDoctor()) {
            $scheduledAppointmentsQuery->where('doctor_id', $user->scopedDoctorId());
        }

        return Inertia::render('opd/index', [
            'visitDate' => $visitDate,
            'visits' => $visits,
            'doctors' => $doctors,
            'dispensaryItems' => DispensaryController::availableCatalogItems($this->fefoService),
            'dueFollowUps' => $dueFollowUps,
            'recentReminders' => $remindersQuery->get(),
            'scheduledAppointments' => $scheduledAppointmentsQuery->get(),
            'freeFollowupDays' => (int) config('opd.free_followup_days', 7),
            'permissions' => [
                'isAdmin' => $user?->isAdmin() ?? false,
                'isDoctor' => $user?->isDoctor() ?? false,
                'isReceptionist' => $user?->isReceptionist() ?? false,
                'canEditClinical' => ($user?->isAdmin() || $user?->isDoctor()) ?? false,
                'canRegisterVisit' => ($user?->isAdmin() || $user?->isReceptionist() || $user?->isDoctor()) ?? false,
            ],
        ]);
    }

    /**
     * Phone-first / UHID / Name search for arrival registration, including free follow-up window check.
     */
    public function searchPatients(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $doctorId = $request->filled('doctor_id') ? (int) $request->query('doctor_id') : null;
        $freeDays = (int) config('opd.free_followup_days', 7);

        $query = Lead::query();
        if ($user && $user->isDoctor()) {
            $query->where('doctor_id', $user->scopedDoctorId());
        }

        if ($q !== '') {
            $normalized = Lead::normalizePhone($q);
            $query->where(function ($sub) use ($q, $normalized) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('uhid', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
                if ($normalized) {
                    $sub->orWhere('phone_normalized', 'like', "%{$normalized}%");
                }
            });
        }

        $patients = $query->orderByDesc('id')->limit(20)->get();

        $results = $patients->map(function (Lead $lead) use ($doctorId, $freeDays): array {
            $freeEligible = false;
            if ($doctorId) {
                $freeEligible = $this->isEligibleForFreeFollowup($lead->id, $doctorId, $freeDays);
            }

            return [
                'id' => $lead->id,
                'uhid' => $lead->uhid,
                'name' => $lead->name,
                'phone' => $lead->phone,
                'email' => $lead->email,
                'age' => $lead->age,
                'dob' => $lead->dob?->format('Y-m-d'),
                'gender' => $lead->gender,
                'blood_group' => $lead->blood_group,
                'address' => $lead->address,
                'emergency_contact_name' => $lead->emergency_contact_name,
                'emergency_contact_phone' => $lead->emergency_contact_phone,
                'abha_id' => $lead->abha_id,
                'known_allergies' => $lead->known_allergies,
                'treatment_consent_at' => $lead->treatment_consent_at?->toIso8601String(),
                'doctor_id' => $lead->doctor_id,
                'doctor' => $lead->doctor,
                'eligible_free_followup' => $freeEligible,
            ];
        })->values()->all();

        return response()->json([
            'patients' => $results,
            'free_followup_days' => $freeDays,
        ]);
    }

    /**
     * Step 2 & 3: Arrival registration, UHID/visit creation, token issuance, and consultation fee invoice.
     */
    public function registerVisit(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'visit_type' => ['required', 'string', Rule::in(['new', 'follow_up', 'emergency'])],
            'arrival_channel' => ['required', 'string', Rule::in(['walk_in', 'appointment'])],
            'chief_complaint_brief' => ['nullable', 'string', 'max:500'],
            // Patient intake (required when creating new patient)
            'name' => ['required_without:lead_id', 'nullable', 'string', 'max:255'],
            'phone' => ['required_without:lead_id', 'nullable', 'string', 'max:50'],
            'age' => ['nullable', 'string', 'max:20'],
            'dob' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', Rule::in(['Male', 'Female', 'Other'])],
            'email' => ['nullable', 'email', 'max:255'],
            'blood_group' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'abha_id' => ['nullable', 'string', 'max:32'],
            'known_allergies' => ['nullable', 'string', 'max:1000'],
            'source' => ['nullable', 'string', 'max:100'],
            'treatment_consent' => ['required_without:lead_id', 'nullable', 'boolean'],
            // Step 3 Billing (Strictly Paid or Pending, no Partially Paid)
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'fee_override_reason' => ['nullable', 'string', 'max:255'],
            'payment_status' => ['required', 'string', Rule::in(['Paid', 'Pending'])],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'billing_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (empty($validated['lead_id'])) {
            if (empty($validated['age']) && empty($validated['dob'])) {
                return response()->json([
                    'message' => 'Age or Date of Birth is required for patient registration.',
                    'errors' => ['age' => ['Enter either age or date of birth.']],
                ], 422);
            }
            if (empty($validated['gender'])) {
                return response()->json([
                    'message' => 'Gender is required for patient registration.',
                    'errors' => ['gender' => ['Select patient gender.']],
                ], 422);
            }
            if (empty($validated['treatment_consent'])) {
                return response()->json([
                    'message' => 'Data and treatment consent is required before check-in.',
                    'errors' => ['treatment_consent' => ['Patient consent checkbox must be checked.']],
                ], 422);
            }
        }

        $doctor = Doctor::findOrFail((int) $validated['doctor_id']);
        if ($user && $user->isDoctor() && $user->scopedDoctorId() !== $doctor->id) {
            abort(403, 'Doctors can only register OPD visits for their own schedule.');
        }

        $visit = DB::transaction(function () use ($validated, $doctor, $user): OpdVisit {
            $lead = null;
            if (! empty($validated['lead_id'])) {
                $lead = Lead::findOrFail((int) $validated['lead_id']);
                if ($user && $user->isDoctor() && $lead->doctor_id !== $doctor->id) {
                    abort(403, 'Unauthorized to access another specialist\'s patient.');
                }

                $patientUpdates = ['last_contact_date' => now()->format('Y-m-d')];
                if (! $lead->doctor_id) {
                    $patientUpdates['doctor_id'] = $doctor->id;
                    $patientUpdates['doctor'] = $doctor->name;
                }
                foreach (['address', 'emergency_contact_name', 'emergency_contact_phone', 'abha_id', 'blood_group', 'known_allergies', 'gender', 'dob', 'age'] as $field) {
                    if (! empty($validated[$field]) && empty($lead->{$field})) {
                        $patientUpdates[$field] = $validated[$field];
                    }
                }
                if (! empty($validated['treatment_consent']) && ! $lead->treatment_consent_at) {
                    $patientUpdates['treatment_consent_at'] = now();
                    $patientUpdates['consent_recorded_by'] = $user?->id;
                }
                $lead->update($patientUpdates);
            } else {
                $lead = Lead::create([
                    'name' => trim((string) $validated['name']),
                    'phone' => trim((string) $validated['phone']),
                    'email' => $validated['email'] ?? '',
                    'age' => $validated['age'] ?? null,
                    'dob' => $validated['dob'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'blood_group' => $validated['blood_group'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
                    'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? null,
                    'abha_id' => $validated['abha_id'] ?? null,
                    'known_allergies' => $validated['known_allergies'] ?? null,
                    'treatment_consent_at' => now(),
                    'consent_recorded_by' => $user?->id,
                    'service' => $doctor->specialty,
                    'doctor' => $doctor->name,
                    'doctor_id' => $doctor->id,
                    'status' => 'Consultation Scheduled',
                    'priority' => $validated['visit_type'] === 'emergency' ? 'High' : 'Medium',
                    'value' => (float) $doctor->consultation_fee,
                    'paid_amount' => 0.0,
                    'payment_status' => 'Pending',
                    'source' => $validated['source'] ?? ($validated['arrival_channel'] === 'appointment' ? 'Appointment Check-In' : 'Walk-In Registration'),
                    'last_contact_date' => now()->format('Y-m-d'),
                ]);
            }

            $today = now()->format('Y-m-d');
            $nextToken = ((int) OpdVisit::whereDate('visit_date', $today)
                ->where('doctor_id', $doctor->id)
                ->max('token_number')) + 1;

            $waitingCount = OpdVisit::whereDate('visit_date', $today)
                ->where('doctor_id', $doctor->id)
                ->whereIn('queue_status', ['registered', 'triage', 'waiting_doctor'])
                ->count();

            $freeDays = (int) config('opd.free_followup_days', 7);
            $isFreeFollowup = $validated['visit_type'] === 'follow_up'
                && $this->isEligibleForFreeFollowup($lead->id, $doctor->id, $freeDays);

            $fee = array_key_exists('consultation_fee', $validated) && $validated['consultation_fee'] !== null
                ? (float) $validated['consultation_fee']
                : ($isFreeFollowup ? 0.0 : (float) $doctor->consultation_fee);

            $visit = OpdVisit::create([
                'visit_number' => $this->generateVisitNumber(),
                'token_number' => $nextToken,
                'visit_date' => $today,
                'lead_id' => $lead->id,
                'doctor_id' => $doctor->id,
                'appointment_id' => $validated['appointment_id'] ?? null,
                'visit_type' => $validated['visit_type'],
                'arrival_channel' => $validated['arrival_channel'],
                'queue_status' => 'triage',
                'priority_order' => $validated['visit_type'] === 'emergency' ? 0 : 10,
                'chief_complaint_brief' => $validated['chief_complaint_brief'] ?? null,
                'is_free_followup' => $isFreeFollowup && $fee == 0.0,
                'fee_override_reason' => $validated['fee_override_reason'] ?? null,
                'consultation_fee' => $fee,
                'expected_wait_minutes' => $validated['visit_type'] === 'emergency' ? 0 : ($waitingCount * 15),
                'registered_by' => $user?->id,
                'checked_in_at' => now(),
            ]);

            $paymentStatus = $fee <= 0 ? 'Paid' : $validated['payment_status'];

            OpdInvoice::create([
                'invoice_number' => $this->generateInvoiceNumber('OPD-INV'),
                'opd_visit_id' => $visit->id,
                'lead_id' => $lead->id,
                'doctor_id' => $doctor->id,
                'bill_phase' => 'consultation',
                'line_items' => [[
                    'description' => $isFreeFollowup && $fee == 0.0
                        ? "Follow-Up Consultation (Free within {$freeDays}-day window) — {$doctor->name}"
                        : "OPD Consultation ({$doctor->specialty}) — {$doctor->name}",
                    'qty' => 1,
                    'unit_price' => $fee,
                    'amount' => $fee,
                ]],
                'total_amount' => $fee,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentStatus === 'Paid' ? (($validated['payment_method'] ?? null) ?: 'Cash') : (($validated['payment_method'] ?? null) ?: 'Credit'),
                'notes' => $validated['billing_notes'] ?? null,
                'collected_by' => $paymentStatus === 'Paid' ? $user?->id : null,
                'paid_at' => $paymentStatus === 'Paid' ? now() : null,
            ]);

            if (! empty($validated['appointment_id'])) {
                Appointment::where('id', (int) $validated['appointment_id'])->update([
                    'status' => 'In Progress',
                ]);
            }

            LeadActivity::create([
                'lead_id' => $lead->id,
                'type' => 'Consultation',
                'title' => "OPD Check-In: {$visit->visit_number} (Token #{$nextToken})",
                'description' => "Checked in for {$doctor->name} ({$validated['visit_type']}). Consultation Fee: ₹".number_format($fee, 2)." ({$paymentStatus}).",
                'doctor' => $doctor->name,
                'date' => now()->format('Y-m-d H:i'),
            ]);

            return $visit;
        });

        return response()->json([
            'success' => true,
            'message' => "Registered {$visit->visit_number} (Token #{$visit->token_number}).",
            'visit' => $this->serializeVisit($this->loadVisitRelations($visit), $user),
        ], 201);
    }

    /**
     * Step 4: Save triage vitals, BMI calculation, and red-flag escalation.
     */
    public function saveVitals(Request $request, int $id): JsonResponse
    {
        $visit = OpdVisit::findOrFail($id);
        $user = $request->user();
        $this->authorizeVisitReadOrFrontDesk($user, $visit);

        $validated = $request->validate([
            'weight_kg' => ['nullable', 'numeric', 'min:0.5', 'max:400'],
            'height_cm' => ['nullable', 'numeric', 'min:30', 'max:260'],
            'bp_systolic' => ['nullable', 'integer', 'min:40', 'max:300'],
            'bp_diastolic' => ['nullable', 'integer', 'min:20', 'max:200'],
            'pulse_bpm' => ['nullable', 'integer', 'min:20', 'max:250'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'spo2_percent' => ['nullable', 'integer', 'min:40', 'max:100'],
            'respiratory_rate' => ['nullable', 'integer', 'min:5', 'max:80'],
            'chief_complaint' => ['nullable', 'string', 'max:1000'],
            'is_red_flag' => ['nullable', 'boolean'],
            'red_flag_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $vital = OpdTriageVital::updateOrCreate(
            ['opd_visit_id' => $visit->id],
            array_merge($validated, [
                'is_red_flag' => (bool) ($validated['is_red_flag'] ?? false),
                'recorded_by' => $user?->id,
            ])
        );

        $visitUpdates = ['triaged_at' => $visit->triaged_at ?? now()];
        if (in_array($visit->queue_status, ['registered', 'triage'], true)) {
            $visitUpdates['queue_status'] = 'waiting_doctor';
        }
        if ($vital->is_red_flag || $visit->visit_type === 'emergency') {
            $visitUpdates['priority_order'] = 0;
        }
        $visit->update($visitUpdates);

        return response()->json([
            'success' => true,
            'message' => $vital->is_red_flag
                ? 'Vitals saved with RED FLAG priority escalation.'
                : 'Triage vitals saved; patient ready for doctor consultation.',
            'visit' => $this->serializeVisit($this->loadVisitRelations($visit->fresh()), $user),
        ]);
    }

    /**
     * Step 5: Doctor saves clinical history, examination, diagnosis, investigations, Rx, advice, and follow-up date.
     */
    public function saveConsultation(Request $request, int $id): JsonResponse
    {
        $visit = OpdVisit::with(['lead', 'doctor'])->findOrFail($id);
        $user = $request->user();

        if ($user && $user->isDoctor() && $visit->doctor_id !== $user->scopedDoctorId()) {
            abort(403, 'Unauthorized. You can only consult on your own assigned OPD visits.');
        }

        $validated = $request->validate([
            'history_of_present_illness' => ['nullable', 'string', 'max:5000'],
            'past_history' => ['nullable', 'string', 'max:5000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'current_medications' => ['nullable', 'string', 'max:2000'],
            'clinical_examination' => ['nullable', 'string', 'max:5000'],
            'provisional_diagnosis' => ['nullable', 'string', 'max:500'],
            'final_diagnosis' => ['nullable', 'string', 'max:500'],
            'icd_code' => ['nullable', 'string', 'max:30'],
            'advice' => ['nullable', 'string', 'max:5000'],
            'diet_instructions' => ['nullable', 'string', 'max:2000'],
            'follow_up_date' => ['nullable', 'date', 'after_or_equal:today'],
            'referral_notes' => ['nullable', 'string', 'max:2000'],
            'procedures_done' => ['nullable', 'string', 'max:2000'],
            'certificates_notes' => ['nullable', 'string', 'max:2000'],
            'private_notes' => ['nullable', 'string', 'max:5000'],
            'mark_completed' => ['nullable', 'boolean'],
            'prescriptions' => ['nullable', 'array'],
            'prescriptions.*.inventory_item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'prescriptions.*.medicine_name' => ['required', 'string', 'max:255'],
            'prescriptions.*.generic_name' => ['nullable', 'string', 'max:255'],
            'prescriptions.*.dose' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.frequency' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'prescriptions.*.qty_base' => ['nullable', 'integer', 'min:1'],
            'prescriptions.*.dosage_slots' => ['nullable', 'array'],
            'prescriptions.*.dosage_slots.*' => ['string', Rule::in(['Morning', 'Afternoon', 'Evening', 'Night'])],
            'prescriptions.*.food_timing' => ['nullable', 'string', Rule::in(['Before Food', 'After Food'])],
            'prescriptions.*.instructions' => ['nullable', 'string', 'max:500'],
            'investigations' => ['nullable', 'array'],
            'investigations.*.item_type' => ['required', 'string', Rule::in(['lab', 'radiology', 'procedure', 'injection', 'dressing'])],
            'investigations.*.name' => ['required', 'string', 'max:255'],
            'investigations.*.instructions' => ['nullable', 'string', 'max:500'],
            'investigations.*.fee' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($validated, $visit, $user): void {
            $consultation = OpdConsultation::updateOrCreate(
                ['opd_visit_id' => $visit->id],
                [
                    'lead_id' => $visit->lead_id,
                    'doctor_id' => $visit->doctor_id,
                    'history_of_present_illness' => $validated['history_of_present_illness'] ?? null,
                    'past_history' => $validated['past_history'] ?? null,
                    'allergies' => $validated['allergies'] ?? null,
                    'current_medications' => $validated['current_medications'] ?? null,
                    'clinical_examination' => $validated['clinical_examination'] ?? null,
                    'provisional_diagnosis' => $validated['provisional_diagnosis'] ?? null,
                    'final_diagnosis' => $validated['final_diagnosis'] ?? null,
                    'icd_code' => $validated['icd_code'] ?? null,
                    'advice' => $validated['advice'] ?? null,
                    'diet_instructions' => $validated['diet_instructions'] ?? null,
                    'follow_up_date' => $validated['follow_up_date'] ?? null,
                    'referral_notes' => $validated['referral_notes'] ?? null,
                    'procedures_done' => $validated['procedures_done'] ?? null,
                    'certificates_notes' => $validated['certificates_notes'] ?? null,
                    'private_notes' => $validated['private_notes'] ?? null,
                    'completed_at' => ! empty($validated['mark_completed']) ? now() : null,
                ]
            );

            if (! empty($validated['allergies']) && $visit->lead) {
                $visit->lead->update(['known_allergies' => $validated['allergies']]);
            }

            if (array_key_exists('prescriptions', $validated)) {
                $consultation->prescriptions()->delete();
                $stockedItemsPayload = [];
                $rxModels = [];

                foreach ($validated['prescriptions'] ?? [] as $line) {
                    $qty = max(1, (int) ($line['qty_base'] ?? $line['duration_days'] ?? 1));
                    $rxModel = OpdPrescriptionItem::create([
                        'opd_consultation_id' => $consultation->id,
                        'inventory_item_id' => $line['inventory_item_id'] ?? null,
                        'medicine_name' => trim($line['medicine_name']),
                        'generic_name' => $line['generic_name'] ?? null,
                        'dose' => $line['dose'] ?? null,
                        'frequency' => $line['frequency'] ?? null,
                        'duration_days' => $line['duration_days'] ?? null,
                        'qty_base' => $qty,
                        'dosage_slots' => $line['dosage_slots'] ?? [],
                        'food_timing' => $line['food_timing'] ?? null,
                        'instructions' => $line['instructions'] ?? null,
                    ]);
                    $rxModels[] = $rxModel;

                    if (! empty($line['inventory_item_id'])) {
                        $slots = array_values(array_intersect($line['dosage_slots'] ?? [], ['Morning', 'Afternoon', 'Evening']));
                        $stockedItemsPayload[] = [
                            'item_id' => (int) $line['inventory_item_id'],
                            'packs' => 0,
                            'loose_units' => $qty,
                            'food_timing' => $line['food_timing'] ?? null,
                            'dosage_slots' => $slots,
                        ];
                    }
                }

                // Route stocked prescription medicines automatically to Pharmacy Dispensary Counter
                if ($stockedItemsPayload !== [] && $user) {
                    $tx = $this->billingService->prescribeForLead([
                        'lead_id' => $visit->lead_id,
                        'doctor_id' => $visit->doctor_id,
                        'notes' => "OPD Visit {$visit->visit_number}",
                        'items' => $stockedItemsPayload,
                    ], $user);

                    foreach ($rxModels as $rm) {
                        if ($rm->inventory_item_id) {
                            $rm->update(['linked_dispense_transaction_id' => $tx->id]);
                        }
                    }
                }
            }

            if (array_key_exists('investigations', $validated)) {
                // Keep already billed/completed items; replace only unbilled ordered lines
                $visit->investigations()->whereNull('opd_invoice_id')->where('status', 'ordered')->delete();
                foreach ($validated['investigations'] ?? [] as $inv) {
                    OpdInvestigation::create([
                        'opd_visit_id' => $visit->id,
                        'opd_consultation_id' => $consultation->id,
                        'lead_id' => $visit->lead_id,
                        'item_type' => $inv['item_type'],
                        'name' => trim($inv['name']),
                        'instructions' => $inv['instructions'] ?? null,
                        'fee' => isset($inv['fee']) ? (float) $inv['fee'] : 0.0,
                        'status' => 'ordered',
                    ]);
                }
            }

            $visit->update([
                'queue_status' => ! empty($validated['mark_completed']) ? 'post_consultation' : 'in_consultation',
                'consultation_started_at' => $visit->consultation_started_at ?? now(),
                'consultation_ended_at' => ! empty($validated['mark_completed']) ? now() : null,
            ]);

            if (! empty($validated['mark_completed']) && $visit->lead) {
                $diag = $consultation->final_diagnosis ?: $consultation->provisional_diagnosis ?: 'Consultation Completed';
                LeadActivity::create([
                    'lead_id' => $visit->lead_id,
                    'type' => 'Consultation',
                    'title' => "OPD Consultation Completed — {$visit->visit_number}",
                    'description' => "Diagnosis: {$diag}".($consultation->follow_up_date ? " | Follow-up: {$consultation->follow_up_date->format('Y-m-d')}" : ''),
                    'doctor' => $visit->doctor?->name ?? 'Doctor',
                    'date' => now()->format('Y-m-d H:i'),
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => ! empty($validated['mark_completed'])
                ? 'Consultation completed and sent to Reception / Pharmacy.'
                : 'Consultation draft saved.',
            'visit' => $this->serializeVisit($this->loadVisitRelations($visit->fresh()), $user),
        ]);
    }

    /**
     * Step 6: Collect post-consultation fees for procedures, injections, dressings, or lab/radiology orders,
     * or settle a Pending invoice in full (Paid / Pending only).
     */
    public function collectPostConsultationBill(Request $request, int $id): JsonResponse
    {
        $visit = OpdVisit::with(['doctor', 'lead', 'investigations'])->findOrFail($id);
        $user = $request->user();
        $this->authorizeVisitReadOrFrontDesk($user, $visit);

        $validated = $request->validate([
            'settle_invoice_id' => ['nullable', 'integer', 'exists:opd_invoices,id'],
            'investigation_ids' => ['nullable', 'array'],
            'investigation_ids.*' => ['integer', 'exists:opd_investigations,id'],
            'extra_items' => ['nullable', 'array'],
            'extra_items.*.description' => ['required', 'string', 'max:255'],
            'extra_items.*.amount' => ['required', 'numeric', 'min:0'],
            'payment_status' => ['required', 'string', Rule::in(['Paid', 'Pending'])],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
            'mark_visit_completed' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['settle_invoice_id'])) {
            $invoice = OpdInvoice::where('opd_visit_id', $visit->id)->findOrFail((int) $validated['settle_invoice_id']);
            $invoice->update([
                'payment_status' => 'Paid',
                'payment_method' => ($validated['payment_method'] ?? null) ?: 'Cash',
                'collected_by' => $user?->id,
                'paid_at' => now(),
                'notes' => $validated['notes'] ?? $invoice->notes,
            ]);

            if (! empty($validated['mark_visit_completed'])) {
                $visit->update(['queue_status' => 'completed']);
            }

            return response()->json([
                'success' => true,
                'message' => "Invoice {$invoice->invoice_number} settled in full.",
                'visit' => $this->serializeVisit($this->loadVisitRelations($visit->fresh()), $user),
            ]);
        }

        $unbilledInvestigations = OpdInvestigation::query()
            ->where('opd_visit_id', $visit->id)
            ->whereNull('opd_invoice_id')
            ->when(
                ! empty($validated['investigation_ids']),
                fn ($q) => $q->whereIn('id', $validated['investigation_ids'])
            )
            ->get();

        $lineItems = [];
        $total = 0.0;

        foreach ($unbilledInvestigations as $inv) {
            $fee = (float) $inv->fee;
            $lineItems[] = [
                'description' => ucfirst($inv->item_type).": {$inv->name}",
                'qty' => 1,
                'unit_price' => $fee,
                'amount' => $fee,
            ];
            $total += $fee;
        }

        foreach ($validated['extra_items'] ?? [] as $extra) {
            $amt = (float) $extra['amount'];
            $lineItems[] = [
                'description' => trim($extra['description']),
                'qty' => 1,
                'unit_price' => $amt,
                'amount' => $amt,
            ];
            $total += $amt;
        }

        if ($lineItems === []) {
            return response()->json([
                'message' => 'Select at least one ordered investigation/procedure or enter an extra charge to bill.',
            ], 422);
        }

        DB::transaction(function () use ($visit, $unbilledInvestigations, $lineItems, $total, $validated, $user): void {
            $status = $total <= 0 ? 'Paid' : $validated['payment_status'];

            $invoice = OpdInvoice::create([
                'invoice_number' => $this->generateInvoiceNumber('OPD-PRC'),
                'opd_visit_id' => $visit->id,
                'lead_id' => $visit->lead_id,
                'doctor_id' => $visit->doctor_id,
                'bill_phase' => 'post_consultation',
                'line_items' => $lineItems,
                'total_amount' => round($total, 2),
                'payment_status' => $status,
                'payment_method' => $status === 'Paid' ? (($validated['payment_method'] ?? null) ?: 'Cash') : (($validated['payment_method'] ?? null) ?: 'Credit'),
                'notes' => $validated['notes'] ?? null,
                'collected_by' => $status === 'Paid' ? $user?->id : null,
                'paid_at' => $status === 'Paid' ? now() : null,
            ]);

            foreach ($unbilledInvestigations as $inv) {
                $inv->update(['opd_invoice_id' => $invoice->id]);
            }

            if (! empty($validated['mark_visit_completed'])) {
                $visit->update(['queue_status' => 'completed']);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Post-consultation charges billed cleanly.',
            'visit' => $this->serializeVisit($this->loadVisitRelations($visit->fresh()), $user),
        ]);
    }

    /**
     * Step 6: Book the follow-up appointment from an OPD visit using doctor-recommended follow-up date.
     */
    public function bookFollowUp(Request $request, int $id): JsonResponse
    {
        $visit = OpdVisit::with(['lead', 'doctor', 'consultation'])->findOrFail($id);
        $user = $request->user();
        $this->authorizeVisitReadOrFrontDesk($user, $visit);

        $validated = $request->validate([
            'date' => ['required', 'string', 'max:50'],
            'time' => ['required', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
            'mark_visit_completed' => ['nullable', 'boolean'],
        ]);

        $appointment = Appointment::create([
            'patient_name' => $visit->lead?->name ?? 'Patient',
            'patient_email' => $visit->lead?->email ?? '',
            'patient_phone' => $visit->lead?->phone ?? '',
            'service' => $visit->doctor?->specialty ?? 'Follow-Up Consultation',
            'doctor' => $visit->doctor?->name ?? '',
            'doctor_id' => $visit->doctor_id,
            'date' => $validated['date'],
            'time' => $validated['time'],
            'status' => 'Confirmed',
            'type' => 'Follow-Up Visit',
            'room' => $visit->doctor?->room ?? 'Consultation Suite 1',
            'duration' => '30 mins',
            'lead_id' => $visit->lead_id,
            'notes' => $validated['notes'] ?? "Follow-up booked from {$visit->visit_number}",
            'source' => 'OPD Follow-Up',
            'requested_at' => 'Just now',
        ]);

        if (! empty($validated['mark_visit_completed']) || $visit->queue_status === 'post_consultation') {
            $visit->update(['queue_status' => 'completed']);
        }

        if ($visit->lead) {
            LeadActivity::create([
                'lead_id' => $visit->lead_id,
                'type' => 'Consultation',
                'title' => "Follow-Up Appointment Booked ({$validated['date']} {$validated['time']})",
                'description' => "Booked with {$visit->doctor?->name} following {$visit->visit_number}.",
                'doctor' => $visit->doctor?->name ?? 'Reception',
                'date' => now()->format('Y-m-d H:i'),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Follow-up appointment booked for {$validated['date']} at {$validated['time']}.",
            'appointment' => $appointment,
            'visit' => $this->serializeVisit($this->loadVisitRelations($visit->fresh()), $user),
        ], 201);
    }

    /**
     * Step 7: Track lab/radiology/procedure completion and attach report file back into patient record.
     */
    public function updateInvestigation(Request $request, int $id): JsonResponse
    {
        $investigation = OpdInvestigation::with(['visit', 'lead'])->findOrFail($id);
        $user = $request->user();
        $this->authorizeVisitReadOrFrontDesk($user, $investigation->visit);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['ordered', 'sample_collected', 'completed', 'cancelled'])],
            'result_summary' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ]);

        $docId = $investigation->result_document_id;

        if ($request->hasFile('file') && $investigation->lead) {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension() ?: 'bin';
            $fileName = Str::uuid()->toString().'.'.$extension;
            $filePath = $file->storeAs("leads/{$investigation->lead_id}/documents", $fileName, 'local');

            $doc = LeadDocument::create([
                'lead_id' => $investigation->lead_id,
                'category' => $investigation->item_type === 'radiology' ? 'MRI / CT / X-Ray' : 'Lab Report',
                'title' => "{$investigation->name} Result",
                'original_name' => $originalName,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'file_size' => $file->getSize(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'uploaded_by' => $user?->id,
                'status' => 'active',
            ]);
            $docId = $doc->id;
        }

        $investigation->update([
            'status' => $validated['status'],
            'result_summary' => $validated['result_summary'] ?? $investigation->result_summary,
            'result_document_id' => $docId,
        ]);

        if ($validated['status'] === 'completed' && $investigation->lead) {
            LeadActivity::create([
                'lead_id' => $investigation->lead_id,
                'type' => 'Note',
                'title' => "Report Ready: {$investigation->name}",
                'description' => $investigation->result_summary ?: 'Diagnostic/procedure report uploaded and attached to patient record.',
                'doctor' => $user?->name ?? 'Clinic Staff',
                'date' => now()->format('Y-m-d H:i'),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Investigation status updated.',
            'visit' => $this->serializeVisit($this->loadVisitRelations($investigation->visit->fresh()), $user),
        ]);
    }

    /**
     * DomPDF 1: Medical Prescription Slip PDF (doctor registration #, diagnosis, medicines, investigations, advice, signature).
     */
    public function prescriptionPdf(Request $request, int $id): HttpResponse
    {
        $visit = $this->loadVisitRelations(OpdVisit::findOrFail($id));
        $this->authorizeVisitReadOrFrontDesk($request->user(), $visit);

        $signatureDataUri = $this->doctorSignatureDataUri($visit->doctor);

        $pdf = Pdf::loadView('opd.prescription', [
            'visit' => $visit,
            'clinic' => config('opd'),
            'signatureDataUri' => $signatureDataUri,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("{$visit->visit_number}-prescription.pdf");
    }

    /**
     * DomPDF 2: Financial Consultation & Procedure Receipt PDF (no clinical diagnosis or private notes).
     */
    public function receiptPdf(Request $request, int $id): HttpResponse
    {
        $visit = $this->loadVisitRelations(OpdVisit::findOrFail($id));
        $this->authorizeVisitReadOrFrontDesk($request->user(), $visit);

        $pdf = Pdf::loadView('opd.receipt', [
            'visit' => $visit,
            'clinic' => config('opd'),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("{$visit->visit_number}-receipt.pdf");
    }

    /**
     * DomPDF 3: Combined Visit Summary PDF (clinical summary + billing, strictly omitting private_notes).
     */
    public function summaryPdf(Request $request, int $id): HttpResponse
    {
        $visit = $this->loadVisitRelations(OpdVisit::findOrFail($id));
        $this->authorizeVisitReadOrFrontDesk($request->user(), $visit);

        $signatureDataUri = $this->doctorSignatureDataUri($visit->doctor);

        $pdf = Pdf::loadView('opd.summary', [
            'visit' => $visit,
            'clinic' => config('opd'),
            'signatureDataUri' => $signatureDataUri,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("{$visit->visit_number}-visit-summary.pdf");
    }

    private function authorizeVisitReadOrFrontDesk(?User $user, OpdVisit $visit): void
    {
        if (! $user) {
            abort(401);
        }
        if ($user->isDoctor() && $visit->doctor_id !== $user->scopedDoctorId()) {
            abort(403, 'Unauthorized. You do not have access to another doctor\'s OPD visit.');
        }
    }

    private function isEligibleForFreeFollowup(int $leadId, int $doctorId, int $freeDays): bool
    {
        if ($freeDays <= 0) {
            return false;
        }

        $cutoff = now()->subDays($freeDays)->format('Y-m-d');

        return OpdVisit::query()
            ->where('lead_id', $leadId)
            ->where('doctor_id', $doctorId)
            ->where('visit_date', '>=', $cutoff)
            ->whereHas('invoices', function ($q): void {
                $q->where('bill_phase', 'consultation')->where('payment_status', 'Paid');
            })
            ->exists();
    }

    private function loadVisitRelations(OpdVisit $visit): OpdVisit
    {
        return $visit->load([
            'lead',
            'doctor',
            'appointment',
            'vitals.recorder:id,name',
            'consultation.prescriptions.inventoryItem:id,name,sku,base_unit_name',
            'consultation.investigations',
            'investigations.resultDocument',
            'invoices.collector:id,name',
            'followUpReminders',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeVisit(OpdVisit $visit, ?User $viewer = null): array
    {
        $hidePrivateNotes = $viewer && $viewer->isReceptionist();
        $consultation = $visit->consultation;

        return [
            'id' => $visit->id,
            'visit_number' => $visit->visit_number,
            'token_number' => $visit->token_number,
            'visit_date' => $visit->visit_date?->format('Y-m-d'),
            'lead_id' => $visit->lead_id,
            'doctor_id' => $visit->doctor_id,
            'appointment_id' => $visit->appointment_id,
            'visit_type' => $visit->visit_type,
            'arrival_channel' => $visit->arrival_channel,
            'queue_status' => $visit->queue_status,
            'priority_order' => $visit->priority_order,
            'chief_complaint_brief' => $visit->chief_complaint_brief,
            'is_free_followup' => (bool) $visit->is_free_followup,
            'consultation_fee' => (float) $visit->consultation_fee,
            'expected_wait_minutes' => $visit->expected_wait_minutes,
            'checked_in_at' => $visit->checked_in_at?->format('Y-m-d H:i'),
            'patient' => $visit->lead ? [
                'id' => $visit->lead->id,
                'uhid' => $visit->lead->uhid,
                'name' => $visit->lead->name,
                'phone' => $visit->lead->phone,
                'email' => $visit->lead->email,
                'age' => $visit->lead->age,
                'dob' => $visit->lead->dob?->format('Y-m-d'),
                'gender' => $visit->lead->gender,
                'blood_group' => $visit->lead->blood_group,
                'address' => $visit->lead->address,
                'emergency_contact_name' => $visit->lead->emergency_contact_name,
                'emergency_contact_phone' => $visit->lead->emergency_contact_phone,
                'abha_id' => $visit->lead->abha_id,
                'known_allergies' => $visit->lead->known_allergies,
                'treatment_consent_at' => $visit->lead->treatment_consent_at?->format('Y-m-d H:i'),
            ] : null,
            'doctor' => $visit->doctor ? [
                'id' => $visit->doctor->id,
                'name' => $visit->doctor->name,
                'specialty' => $visit->doctor->specialty,
                'qualification' => $visit->doctor->qualification,
                'registration_number' => $visit->doctor->registration_number,
                'consultation_fee' => (float) $visit->doctor->consultation_fee,
                'room' => $visit->doctor->room,
            ] : null,
            'vitals' => $visit->vitals ? [
                'id' => $visit->vitals->id,
                'weight_kg' => $visit->vitals->weight_kg,
                'height_cm' => $visit->vitals->height_cm,
                'bmi' => $visit->vitals->bmi,
                'bp_systolic' => $visit->vitals->bp_systolic,
                'bp_diastolic' => $visit->vitals->bp_diastolic,
                'pulse_bpm' => $visit->vitals->pulse_bpm,
                'temperature_c' => $visit->vitals->temperature_c,
                'spo2_percent' => $visit->vitals->spo2_percent,
                'respiratory_rate' => $visit->vitals->respiratory_rate,
                'chief_complaint' => $visit->vitals->chief_complaint,
                'is_red_flag' => (bool) $visit->vitals->is_red_flag,
                'red_flag_notes' => $visit->vitals->red_flag_notes,
                'recorded_by_name' => $visit->vitals->recorder?->name,
            ] : null,
            'consultation' => $consultation ? [
                'id' => $consultation->id,
                'history_of_present_illness' => $consultation->history_of_present_illness,
                'past_history' => $consultation->past_history,
                'allergies' => $consultation->allergies,
                'current_medications' => $consultation->current_medications,
                'clinical_examination' => $consultation->clinical_examination,
                'provisional_diagnosis' => $consultation->provisional_diagnosis,
                'final_diagnosis' => $consultation->final_diagnosis,
                'icd_code' => $consultation->icd_code,
                'advice' => $consultation->advice,
                'diet_instructions' => $consultation->diet_instructions,
                'follow_up_date' => $consultation->follow_up_date?->format('Y-m-d'),
                'referral_notes' => $consultation->referral_notes,
                'procedures_done' => $consultation->procedures_done,
                'certificates_notes' => $consultation->certificates_notes,
                'private_notes' => $hidePrivateNotes ? null : $consultation->private_notes,
                'completed_at' => $consultation->completed_at?->format('Y-m-d H:i'),
                'prescriptions' => $consultation->prescriptions->map(fn (OpdPrescriptionItem $rx): array => [
                    'id' => $rx->id,
                    'inventory_item_id' => $rx->inventory_item_id,
                    'medicine_name' => $rx->medicine_name,
                    'generic_name' => $rx->generic_name,
                    'dose' => $rx->dose,
                    'frequency' => $rx->frequency,
                    'duration_days' => $rx->duration_days,
                    'qty_base' => $rx->qty_base,
                    'dosage_slots' => $rx->dosage_slots ?? [],
                    'food_timing' => $rx->food_timing,
                    'instructions' => $rx->instructions,
                    'linked_dispense_transaction_id' => $rx->linked_dispense_transaction_id,
                ])->values()->all(),
            ] : null,
            'investigations' => $visit->investigations->map(fn (OpdInvestigation $inv): array => [
                'id' => $inv->id,
                'item_type' => $inv->item_type,
                'name' => $inv->name,
                'instructions' => $inv->instructions,
                'fee' => (float) $inv->fee,
                'status' => $inv->status,
                'result_summary' => $inv->result_summary,
                'result_document_id' => $inv->result_document_id,
                'opd_invoice_id' => $inv->opd_invoice_id,
            ])->values()->all(),
            'invoices' => $visit->invoices->map(fn (OpdInvoice $inv): array => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'bill_phase' => $inv->bill_phase,
                'line_items' => $inv->line_items,
                'total_amount' => (float) $inv->total_amount,
                'payment_status' => $inv->payment_status,
                'payment_method' => $inv->payment_method,
                'notes' => $inv->notes,
                'collected_by_name' => $inv->collector?->name,
                'paid_at' => $inv->paid_at?->format('Y-m-d H:i'),
            ])->values()->all(),
            'pdf_urls' => [
                'prescription' => route('opd.visits.prescription-pdf', ['id' => $visit->id]),
                'receipt' => route('opd.visits.receipt-pdf', ['id' => $visit->id]),
                'summary' => route('opd.visits.summary-pdf', ['id' => $visit->id]),
            ],
        ];
    }

    private function doctorSignatureDataUri(?Doctor $doctor): ?string
    {
        if (! $doctor || ! $doctor->signature_path || ! Storage::disk('local')->exists($doctor->signature_path)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($doctor->signature_path);
        $mime = Storage::disk('local')->mimeType($doctor->signature_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function generateVisitNumber(): string
    {
        $datePart = now()->format('Ymd');
        $count = OpdVisit::whereDate('visit_date', now()->format('Y-m-d'))->count() + 1;

        do {
            $candidate = sprintf('OPD-%s-%04d', $datePart, $count);
            $count++;
        } while (OpdVisit::where('visit_number', $candidate)->exists());

        return $candidate;
    }

    private function generateInvoiceNumber(string $prefix): string
    {
        do {
            $candidate = $prefix.'-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
        } while (OpdInvoice::where('invoice_number', $candidate)->exists());

        return $candidate;
    }
}
