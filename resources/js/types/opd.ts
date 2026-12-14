export interface OpdPatientSummary {
    id: number;
    uhid: string | null;
    name: string;
    phone: string;
    email: string | null;
    age: string | null;
    dob: string | null;
    gender: string | null;
    blood_group: string | null;
    address: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    abha_id: string | null;
    known_allergies: string | null;
    treatment_consent_at: string | null;
    doctor_id?: number | null;
    doctor?: string | null;
    eligible_free_followup?: boolean;
}

export interface OpdDoctorInfo {
    id: number;
    name: string;
    specialty: string;
    qualification?: string | null;
    registration_number?: string | null;
    consultation_fee: number;
    room?: string | null;
}

export interface OpdTriageVital {
    id: number;
    weight_kg: number | null;
    height_cm: number | null;
    bmi: number | null;
    bp_systolic: number | null;
    bp_diastolic: number | null;
    pulse_bpm: number | null;
    temperature_c: number | null;
    spo2_percent: number | null;
    respiratory_rate: number | null;
    chief_complaint: string | null;
    is_red_flag: boolean;
    red_flag_notes: string | null;
    recorded_by_name?: string | null;
}

export interface OpdPrescriptionLine {
    id?: number;
    inventory_item_id: number | null;
    medicine_name: string;
    generic_name?: string | null;
    dose?: string | null;
    frequency?: string | null;
    duration_days?: number | null;
    qty_base: number;
    dosage_slots: string[];
    food_timing?: "Before Food" | "After Food" | "" | null;
    instructions?: string | null;
    linked_dispense_transaction_id?: number | null;
}

export interface OpdInvestigationLine {
    id?: number;
    item_type: "lab" | "radiology" | "procedure" | "injection" | "dressing";
    name: string;
    instructions?: string | null;
    fee: number;
    status: "ordered" | "sample_collected" | "completed" | "cancelled";
    result_summary?: string | null;
    result_document_id?: number | null;
    opd_invoice_id?: number | null;
}

export interface OpdConsultation {
    id: number;
    history_of_present_illness: string | null;
    past_history: string | null;
    allergies: string | null;
    current_medications: string | null;
    clinical_examination: string | null;
    provisional_diagnosis: string | null;
    final_diagnosis: string | null;
    icd_code: string | null;
    advice: string | null;
    diet_instructions: string | null;
    follow_up_date: string | null;
    referral_notes: string | null;
    procedures_done: string | null;
    certificates_notes: string | null;
    private_notes?: string | null;
    completed_at: string | null;
    prescriptions: OpdPrescriptionLine[];
}

export interface OpdInvoice {
    id: number;
    invoice_number: string;
    bill_phase: "consultation" | "post_consultation";
    line_items: Array<{
        description: string;
        qty: number;
        unit_price: number;
        amount: number;
    }>;
    total_amount: number;
    payment_status: "Paid" | "Pending";
    payment_method: string | null;
    notes: string | null;
    collected_by_name: string | null;
    paid_at: string | null;
}

export interface OpdVisit {
    id: number;
    visit_number: string;
    token_number: number;
    visit_date: string;
    lead_id: number;
    doctor_id: number;
    appointment_id: number | null;
    visit_type: "new" | "follow_up" | "emergency";
    arrival_channel: "walk_in" | "appointment";
    queue_status:
        | "registered"
        | "triage"
        | "waiting_doctor"
        | "in_consultation"
        | "post_consultation"
        | "completed"
        | "cancelled"
        | "no_show";
    priority_order: number;
    chief_complaint_brief: string | null;
    is_free_followup: boolean;
    consultation_fee: number;
    expected_wait_minutes: number | null;
    checked_in_at: string | null;
    patient: OpdPatientSummary | null;
    doctor: OpdDoctorInfo | null;
    vitals: OpdTriageVital | null;
    consultation: OpdConsultation | null;
    investigations: OpdInvestigationLine[];
    invoices: OpdInvoice[];
    pdf_urls: {
        prescription: string;
        receipt: string;
        summary: string;
    };
}

export interface DueFollowUpRow {
    consultation_id: number;
    opd_visit_id: number;
    visit_number: string | null;
    lead_id: number;
    uhid: string | null;
    patient_name: string | null;
    patient_phone: string | null;
    doctor_id: number;
    doctor_name: string | null;
    follow_up_date: string | null;
    is_due_today: boolean;
}

export interface FollowUpReminderRow {
    id: number;
    opd_visit_id: number;
    lead_id: number;
    follow_up_date: string;
    channel: string;
    status: string;
    error_message: string | null;
    sent_at: string | null;
    lead?: { id: number; uhid?: string | null; name: string; phone: string } | null;
    visit?: { id: number; visit_number: string } | null;
}
