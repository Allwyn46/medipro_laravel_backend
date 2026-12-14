export type LeadStatus =
    | 'New patients'
    | 'Contacted patients'
    | 'Consultation Scheduled'
    | 'Consultation Booked'
    | 'Follow up patients'
    | 'Confirmed patients'
    | 'Reschedule'
    | 'New Patients'
    | 'Contacted Patients'
    | 'Follow-up Patients'
    | 'Confirmed Patients'
    | 'New'
    | 'Contacted'
    | 'Treatment Plan Sent'
    | 'Won'
    | 'Lost';

export type LeadPriority = 'High' | 'Medium' | 'Low';

export type PaymentStatus = 'Paid' | 'Pending';

export interface LeadActivity {
    id: number;
    type: 'Call' | 'Email' | 'Consultation' | 'Note' | 'Status Change';
    title: string;
    description: string;
    doctor?: string;
    date: string;
}

export interface LeadFormField {
    id: number;
    label: string;
    name: string;
    type: 'text' | 'dropdown';
    options: string[] | null;
    is_required: boolean;
    sort_order: number;
    is_active: boolean;
    created_at?: string;
    updated_at?: string;
}

export interface LeadDocument {
    id: number;
    lead_id: number;
    category: string;
    title?: string;
    original_name: string;
    file_name: string;
    file_path: string;
    file_size: number;
    mime_type: string;
    uploaded_by?: number;
    uploader?: {
        id: number;
        name: string;
    };
    status: 'active' | 'voided';
    voided_reason?: string;
    voided_at?: string;
    formattedSize: string;
    isImage: boolean;
    isPdf: boolean;
    streamUrl: string;
    downloadUrl: string;
    created_at: string;
    updated_at: string;
}

export interface Lead {
    id: number;
    uhid?: string | null;
    name: string;
    email: string;
    phone: string;
    age?: string;
    dob?: string | null;
    gender?: string | null;
    blood_group?: string;
    bloodGroup?: string;
    address?: string | null;
    emergency_contact_name?: string | null;
    emergency_contact_phone?: string | null;
    abha_id?: string | null;
    known_allergies?: string | null;
    treatment_consent_at?: string | null;
    service: string;
    status: LeadStatus;
    priority: LeadPriority;
    value: number;
    paid_amount?: number;
    paidAmount?: number;
    payment_status?: PaymentStatus;
    paymentStatus?: PaymentStatus;
    doctor: string;
    doctor_id?: number | null;
    source: string;
    createdAt: string;
    lastContactDate: string;
    notes?: string;
    custom_fields?: Record<string, any>;
    activities: LeadActivity[];
    documents?: LeadDocument[];
}
