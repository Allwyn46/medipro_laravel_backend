export type ReportTabKey =
    | "revenue"
    | "appointments"
    | "pipeline"
    | "documents"
    | "demographics"
    | "activity"
    | "inventory";

export type PaymentTabKey = "paid" | "partially_paid" | "pending" | "lost";

export interface ReportFilters {
    tab: ReportTabKey;
    payment_status: PaymentTabKey;
    from: string | null;
    to: string | null;
    doctor_id: string | null;
    department: string | null;
    doc_status: "active" | "voided" | "all";
}

export interface ReportDoctorOption {
    id: string;
    name: string;
    specialty: string;
    room?: string | null;
    consultation_fee: number;
    is_active: boolean;
}

export interface ReportFilterOptions {
    doctors: ReportDoctorOption[];
    departments: string[];
}

export interface ReportSummaryCard {
    label: string;
    value: string;
    subtext?: string;
}

export interface RevenueDoctorAggregate {
    key: string;
    id: string | null;
    name: string;
    specialty: string;
    room?: string | null;
    consultationFee: number;
    is_active: boolean;
    isUnassigned: boolean;
    casesCount: number;
    totalCases: number;
    appointmentsCount: number;
    totalValue: number;
    collectedAmount: number;
    balanceDue: number;
    sharePercent: number;
    paidValue: number;
    partially_paidValue: number;
    partialBilledValue: number;
    pendingValue: number;
    lostValue: number;
    totalCollected: number;
}

export interface RevenueCaseRecord {
    id: number;
    patientName: string;
    phone: string;
    email: string;
    service: string;
    doctorId: string | null;
    doctorName: string;
    department: string;
    status: string;
    rawStatus: string;
    paymentStatus: string;
    totalValue: number;
    paidAmount: number;
    balanceDue: number;
    createdAt: string;
    source: string;
}

export interface PaymentTabData {
    key: PaymentTabKey;
    label: string;
    count: number;
    totalValue: number;
    collectedAmount: number;
    balanceDue: number;
    avgValue: number;
    doctors: RevenueDoctorAggregate[];
    records: RevenueCaseRecord[];
}

export interface DoctorRevenueReport {
    key: "revenue";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    doctorSummary: RevenueDoctorAggregate[];
    paymentTabs: Record<PaymentTabKey, PaymentTabData>;
}

export interface AppointmentsReport {
    key: "appointments";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    statusBreakdown: { label: string; count: number; sharePercent: number }[];
    typeBreakdown: { label: string; count: number; sharePercent: number }[];
    doctorBreakdown: {
        key: string;
        id: string | null;
        name: string;
        specialty: string;
        room: string;
        is_active: boolean;
        isUnassigned: boolean;
        total: number;
        confirmed: number;
        pending: number;
        cancelled: number;
        minutes: number;
        hours: number;
        confirmationRate: number;
    }[];
    records: {
        id: number;
        patientName: string;
        patientPhone: string;
        service: string;
        doctorName: string;
        department: string;
        resolvedDate: string;
        rawDate: string;
        time: string;
        status: string;
        confirmationStatus: string;
        type: string;
        room: string;
        duration: string;
        minutes: number;
        source: string;
    }[];
}

export interface PipelineReport {
    key: "pipeline";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    stageBreakdown: {
        stage: string;
        count: number;
        sharePercent: number;
        value: number;
    }[];
    sourceBreakdown: {
        source: string;
        leadsCount: number;
        wonCount: number;
        lostCount: number;
        conversionRate: number;
        wonValue: number;
        pipelineValue: number;
    }[];
    records: {
        id: number;
        patientName: string;
        service: string;
        doctorName: string;
        department: string;
        stage: string;
        rawStatus: string;
        priority: string;
        source: string;
        value: number;
        paymentStatus: string;
        createdAt: string;
    }[];
}

export interface DocumentsReport {
    key: "documents";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    categoryBreakdown: {
        category: string;
        count: number;
        totalBytes: number;
        formattedSize: string;
        sharePercent: number;
    }[];
    doctorBreakdown: {
        doctorName: string;
        department: string;
        count: number;
        totalBytes: number;
        formattedSize: string;
    }[];
    records: {
        id: number;
        leadId: number;
        patientName: string;
        doctorName: string;
        department: string;
        category: string;
        originalName: string;
        mimeType: string;
        fileSize: number;
        formattedSize: string;
        status: "active" | "voided";
        voidedReason?: string | null;
        uploadedBy: string;
        voidedBy?: string | null;
        createdAt: string;
        downloadUrl: string;
        streamUrl: string;
    }[];
}

export interface DemographicsReport {
    key: "demographics";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    ageBreakdown: { label: string; count: number; sharePercent: number }[];
    bloodBreakdown: { label: string; count: number; sharePercent: number }[];
    serviceBreakdown: { label: string; count: number; sharePercent: number }[];
    customFieldsBreakdown: {
        name: string;
        label: string;
        type: string;
        isActive: boolean;
        responsesCount: number;
        completionRate: number;
        sampleSummary: string;
    }[];
    records: {
        id: number;
        patientName: string;
        age: string;
        ageBracket: string;
        bloodGroup: string;
        service: string;
        doctorName: string;
        department: string;
        customFieldsSummary: string;
        createdAt: string;
    }[];
}

export interface ActivityAuditReport {
    key: "activity";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    typeBreakdown: { label: string; count: number; sharePercent: number }[];
    actorBreakdown: {
        actor: string;
        count: number;
        sharePercent: number;
    }[];
    records: {
        id: string;
        leadId: number;
        patientName: string;
        doctorName: string;
        department: string;
        type: string;
        title: string;
        description: string;
        actor: string;
        actorAttribution: string;
        timestamp: string;
    }[];
}

export interface InventoryReport {
    key: "inventory";
    title: string;
    description: string;
    summary: ReportSummaryCard[];
    paymentBreakdown: { label: string; amount: number }[];
    stockSummary: {
        id: number;
        sku: string;
        name: string;
        category: string;
        availableBase: number;
        formattedAvailable: string;
        reorderLevelBase: number;
        isLowStock: boolean;
        expiringBase: number;
        expiredBase: number;
        earliestExpiry: string;
        costValuation: number;
        retailValuation: number;
    }[];
    records: {
        id: number;
        receiptNumber: string;
        type: string;
        patientName: string;
        doctorName: string;
        dispensedBy: string;
        itemsCount: number;
        itemsSummary: string;
        paymentStatus: string;
        status: string;
        totalAmount: number;
        paidAmount: number;
        balanceDue: number;
        costEstimate: number;
        createdAt: string;
    }[];
    movements: {
        id: number;
        itemName: string;
        sku: string;
        batchNumber: string;
        movementType: string;
        qtyDelta: number;
        balanceAfter: number;
        reason: string;
        performedBy: string;
        approvedBy: string;
        createdAt: string;
    }[];
}

export type AnyClinicReport =
    | DoctorRevenueReport
    | AppointmentsReport
    | PipelineReport
    | DocumentsReport
    | DemographicsReport
    | ActivityAuditReport
    | InventoryReport;
