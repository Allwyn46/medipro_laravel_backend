<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadFormField;
use App\Models\User;
use App\Services\InventoryFefoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    /**
     * Display a listing of all leads.
     */
    public function index(): Response
    {
        return Inertia::render('leads/index', [
            'leads' => self::getLeads(),
            'customFields' => LeadFormField::active()->get(),
        ]);
    }

    /**
     * Display the specified lead.
     */
    public function show(int $id): Response
    {
        $allLeads = self::getLeads();
        $lead = Lead::with([
            'activities',
            'documents.uploader',
            'dispenseTransactions.dispenser:id,name',
            'dispenseTransactions.doctor:id,name',
            'dispenseTransactions.voider:id,name',
            'dispenseTransactions.items.item:id,name,sku,base_unit_name',
            'dispenseTransactions.items.batch:id,batch_number,expiry_date',
        ])->find($id);

        if (! $lead) {
            abort(404, 'Lead not found');
        }

        if (auth()->user()?->cannot('view', $lead)) {
            abort(403, 'Unauthorized. You do not have access to this patient lead.');
        }

        $dispenseTransactions = $lead->dispenseTransactions
            ->map(fn ($tx): array => DispensaryController::serializeTransaction($tx))
            ->values()
            ->all();

        $dispensaryItems = DispensaryController::availableCatalogItems(app(InventoryFefoService::class));
        $dispensaryDoctors = Doctor::active()
            ->orderBy('name')
            ->get(['id', 'name', 'specialty', 'room']);

        return Inertia::render('leads/show', [
            'lead' => $lead,
            'allLeads' => $allLeads,
            'customFields' => LeadFormField::all(),
            'documents' => $lead->documents,
            'dispenseTransactions' => $dispenseTransactions,
            'dispensaryItems' => $dispensaryItems,
            'dispensaryDoctors' => $dispensaryDoctors,
        ]);
    }

    /**
     * Display the lead custom fields settings page.
     */
    public function settings(): Response
    {
        return Inertia::render('settings/leads', [
            'fields' => LeadFormField::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    /**
     * Store a newly created lead in the database.
     */
    public function store(Request $request): JsonResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'age' => ['required', 'string', 'max:20'],
            'blood_group' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'service' => ['required', 'string', 'max:255'],
            'doctor' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', 'in:New patients,New Patients,Contacted patients,Contacted Patients,Consultation Scheduled,Follow up patients,Follow-up Patients,Confirmed patients,Confirmed Patients,Reschedule,New,Contacted,Treatment Plan Sent,Won,Lost'],
            'priority' => ['required', 'string', 'in:High,Medium,Low'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'source' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'custom_fields' => ['nullable', 'array'],
        ];

        $activeFields = LeadFormField::active()->get();
        foreach ($activeFields as $field) {
            $fieldRules = [];
            if ($field->is_required) {
                $fieldRules[] = 'required';
            } else {
                $fieldRules[] = 'nullable';
            }

            if ($field->type === 'dropdown') {
                $fieldRules[] = Rule::in($field->options ?? []);
            } else {
                $fieldRules[] = 'string';
                $fieldRules[] = 'max:1000';
            }

            $rules["custom_fields.{$field->name}"] = $fieldRules;
        }

        $rules['doctor_id'] = ['nullable', 'integer', 'exists:doctors,id'];

        $validated = $request->validate($rules);

        $doctorId = $validated['doctor_id'] ?? null;
        if (! $doctorId && ! empty($validated['doctor'])) {
            $doctorId = Doctor::where('name', $validated['doctor'])->value('id');
        }

        $lead = Lead::create([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? '',
            'phone' => $validated['phone'],
            'age' => $validated['age'],
            'blood_group' => $validated['blood_group'],
            'service' => $validated['service'],
            'doctor' => $validated['doctor'],
            'doctor_id' => $doctorId,
            'status' => $validated['status'] ?? 'New patients',
            'priority' => $validated['priority'] ?? 'Medium',
            'value' => isset($validated['value']) ? (float) $validated['value'] : 1500.00,
            'source' => $validated['source'] ?? 'Manual Entry',
            'notes' => $validated['notes'] ?? null,
            'custom_fields' => $validated['custom_fields'] ?? [],
            'payment_status' => 'Pending',
            'last_contact_date' => now()->format('Y-m-d'),
        ]);

        LeadActivity::create([
            'lead_id' => $lead->id,
            'type' => 'Note',
            'title' => 'Lead Created Manually',
            'description' => 'Patient lead recorded via clinic staff portal.'.(! empty($validated['notes']) ? " Notes: {$validated['notes']}" : ''),
            'doctor' => $lead->doctor ?: (auth()->user()?->name ?? 'Clinical Staff'),
            'date' => now()->format('Y-m-d H:i'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lead created successfully.',
            'lead' => $lead->fresh(['activities']),
        ], 201);
    }

    /**
     * Get all clinical leads with activities from the database.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getLeads(?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $query = Lead::with('activities')->orderBy('id');

        if ($user && $user->isDoctor() && $user->doctor) {
            $query->where('doctor_id', $user->doctor->id);
        }

        return $query->get()->toArray();
    }

    /**
     * Update lead status, amount/value, and payment status.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);

        if ($request->user()->cannot('update', $lead)) {
            abort(403, 'Unauthorized. You cannot modify a lead assigned to another specialist.');
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:New patients,New Patients,Contacted patients,Contacted Patients,Consultation Scheduled,Follow up patients,Follow-up Patients,Confirmed patients,Confirmed Patients,Reschedule,New,Contacted,Treatment Plan Sent,Won,Lost'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_status' => ['nullable', 'string', 'in:Pending,Partially Paid,Paid'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = $lead->status;
        $newStatus = $validated['status'];

        $updateData = [
            'status' => $newStatus,
            'last_contact_date' => now()->format('Y-m-d'),
        ];

        $effectiveValue = isset($validated['value'])
            ? (float) $validated['value']
            : (float) $lead->value;

        if (isset($validated['value'])) {
            $updateData['value'] = $effectiveValue;
        }

        $effectivePaymentStatus = $validated['payment_status'] ?? $lead->payment_status;

        if (isset($validated['payment_status'])) {
            $updateData['payment_status'] = $effectivePaymentStatus;
        }

        if ($effectivePaymentStatus === 'Paid') {
            $updateData['paid_amount'] = $effectiveValue;
        } elseif ($effectivePaymentStatus === 'Pending') {
            $updateData['paid_amount'] = 0.0;
        } elseif (array_key_exists('paid_amount', $validated) && $validated['paid_amount'] !== null) {
            $paid = (float) $validated['paid_amount'];
            if ($paid > $effectiveValue) {
                return response()->json([
                    'message' => 'Paid amount cannot exceed total treatment value.',
                    'errors' => [
                        'paid_amount' => ['Paid amount cannot exceed total treatment value.'],
                    ],
                ], 422);
            }
            $updateData['paid_amount'] = $paid;
        }

        $lead->update($updateData);

        // Record an activity in lead_activities
        $isWon = in_array($newStatus, ['Won', 'Confirmed patients', 'Confirmed Patients']);
        $activityType = $isWon ? 'Consultation' : 'Status Change';
        $activityTitle = $isWon
            ? ($newStatus === 'Won' ? 'Consultation Completed - Won' : "Consultation Completed - {$newStatus}")
            : "Status Changed to {$newStatus}";

        $activityDesc = $isWon
            ? "Consultation marked as {$newStatus} with Total Value of ₹".number_format($lead->value, 2)." (Payment: {$lead->payment_status}).".(! empty($validated['notes']) ? " Note: {$validated['notes']}" : '')
            : "Lead status updated from {$oldStatus} to {$newStatus} in clinic CRM.".(! empty($validated['notes']) ? " Note: {$validated['notes']}" : '');

        $activity = LeadActivity::create([
            'lead_id' => $lead->id,
            'type' => $activityType,
            'title' => $activityTitle,
            'description' => $activityDesc,
            'doctor' => $lead->doctor ?: (auth()->user()?->name ?? 'Clinical Staff'),
            'date' => now()->format('Y-m-d H:i'),
        ]);

        return response()->json([
            'success' => true,
            'message' => $isWon ? "Consultation completed and marked as {$newStatus}." : 'Lead status updated successfully.',
            'lead' => $lead->fresh(['activities']),
            'activity' => $activity,
        ]);
    }

    /**
     * Add a clinical note to lead activity history.
     */
    public function addNote(Request $request, int $id): JsonResponse
    {
        $lead = Lead::findOrFail($id);

        if ($request->user()->cannot('update', $lead)) {
            abort(403, 'Unauthorized. You cannot add notes to a lead assigned to another specialist.');
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $activity = LeadActivity::create([
            'lead_id' => $lead->id,
            'type' => 'Note',
            'title' => 'Staff Clinical Note',
            'description' => $validated['note'],
            'doctor' => auth()->user()?->name ?? ($lead->doctor ?: 'Clinic Staff'),
            'date' => now()->format('Y-m-d H:i'),
        ]);

        $lead->update([
            'last_contact_date' => now()->format('Y-m-d'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Clinical note saved.',
            'activity' => $activity,
        ]);
    }
}
