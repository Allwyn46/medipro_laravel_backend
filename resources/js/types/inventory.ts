export type InventoryExpiryStatus =
    | "expired"
    | "expiring_30"
    | "expiring_90"
    | "good"
    | "no_expiry"
    | "quarantined";

export interface InventoryBatch {
    id: number;
    item_id: number;
    batch_number: string;
    expiry_date: string | null;
    expiry_status: InventoryExpiryStatus;
    qty_received_base: number;
    qty_remaining_base: number;
    formatted_remaining: string;
    unit_cost_base: number;
    supplier_name: string | null;
    invoice_ref: string | null;
    received_at: string | null;
    received_by_name: string;
    is_quarantined: boolean;
}

export interface InventoryItem {
    id: number;
    sku: string;
    name: string;
    category: "medicine" | "consumable";
    base_unit_name: string;
    pack_unit_name: string | null;
    units_per_pack: number;
    selling_price_base: number;
    reorder_level_base?: number;
    is_active?: boolean;
    available_base: number;
    formatted_available: string;
    expired_base?: number;
    expiring_soon_base?: number;
    quarantined_base?: number;
    is_low_stock?: boolean;
    batches?: InventoryBatch[];
}

export interface StockMovement {
    id: number;
    item_name: string;
    sku: string;
    batch_number: string;
    movement_type:
        | "intake"
        | "patient_dispense"
        | "clinic_use"
        | "write_off"
        | "void_reversal"
        | string;
    qty_delta_base: number;
    balance_after_base: number;
    reason: string | null;
    performed_by: string;
    approved_by: string | null;
    created_at: string | null;
}

export interface StaffOversightRow {
    id: number;
    name: string;
    email: string;
    role: string;
    is_active: boolean;
    patient_dispenses: number;
    clinic_uses: number;
    voided_count: number;
    total_billed: number;
    total_collected: number;
}

export interface DispenseItemLine {
    id: number;
    item_id: number;
    item_name: string;
    sku: string;
    base_unit_name: string;
    batch_number: string;
    expiry_date: string | null;
    qty_base: number;
    unit_price_base: number;
    line_total: number;
    food_timing?: "Before Food" | "After Food" | null;
    dosage_slots?: string[];
}

export interface DispenseTransaction {
    id: number;
    receipt_number: string;
    type: "patient_dispense" | "clinic_use";
    lead_id: number | null;
    patient_name: string | null;
    patient_phone: string | null;
    doctor_name: string | null;
    department_or_room: string | null;
    dispensed_by_name: string;
    total_amount: number;
    paid_amount: number;
    balance_due: number;
    payment_status: "Paid" | "Partially Paid" | "Pending" | "Not Applicable" | string;
    status: "completed" | "voided" | string;
    voided_by_name: string | null;
    voided_at: string | null;
    void_reason: string | null;
    notes: string | null;
    created_at: string | null;
    receipt_url: string;
    items: DispenseItemLine[];
}

export interface FefoAllocationChunk {
    batch_id: number;
    batch_number: string;
    expiry_date: string | null;
    take_base: number;
    unit_price_base: number;
}

export interface FefoPreviewLine {
    item_id: number;
    item_name: string;
    requested_base: number;
    available_base: number;
    sufficient: boolean;
    unit_price_base: number;
    line_total: number;
    allocations: FefoAllocationChunk[];
}

export interface FefoPreviewResponse {
    sufficient: boolean;
    total_amount: number;
    lines: FefoPreviewLine[];
}

export interface DispensaryPatientOption {
    id: number;
    name: string;
    phone: string | null;
    doctor: string | null;
    service: string | null;
}

export interface DispensaryDoctorOption {
    id: number;
    name: string;
    specialty: string | null;
    room: string | null;
}

export interface StockRemovalRequest {
    id: number;
    item_name: string;
    sku: string;
    base_unit_name: string;
    batch_id: number;
    batch_number: string;
    expiry_date: string | null;
    qty_base: number;
    quarantine: boolean;
    reason: string;
    status: "pending" | "approved" | "rejected" | string;
    requested_by: string;
    reviewed_by: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
    created_at: string | null;
}

export interface StaffUser {
    id: number;
    name: string;
    email: string;
    role: "admin" | "inventory_manager" | "inventory_staff" | string;
    is_active: boolean;
    created_at: string;
}
