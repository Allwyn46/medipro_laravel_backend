import * as React from "react";
import { Link, router } from "@inertiajs/react";
import {
    ActivityIcon,
    AlertTriangleIcon,
    CalendarCheckIcon,
    ClipboardListIcon,
    FileTextIcon,
    FlaskConicalIcon,
    IndianRupeeIcon,
    PlusIcon,
    PrinterIcon,
    ReceiptIcon,
    SearchIcon,
    StethoscopeIcon,
    UserCheckIcon,
    UserPlusIcon,
} from "lucide-react";
import { toast } from "sonner";

import Layout from "../layout/Layout";
import api from "@/lib/api";
import {
    bookFollowUp,
    collectPostConsultationBill,
    registerVisit,
    saveVitals,
    searchPatients,
    updateInvestigation,
} from "@/actions/App/Http/Controllers/OpdController";
import type { InventoryItem } from "@/types/inventory";
import type {
    DueFollowUpRow,
    FollowUpReminderRow,
    OpdDoctorInfo,
    OpdInvestigationLine,
    OpdPatientSummary,
    OpdVisit,
} from "@/types/opd";
import { OpdConsultationDialog } from "@/components/opd/opd-consultation-dialog";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
interface ScheduledAppointmentRow {
    id: number;
    lead_id: number | null;
    patient_name: string;
    patient_phone: string;
    patient_email: string;
    doctor: string;
    doctor_id: number | null;
    date: string;
    time: string;
    status: string;
}

interface Props {
    visitDate: string;
    visits: OpdVisit[];
    doctors: OpdDoctorInfo[];
    dispensaryItems: InventoryItem[];
    dueFollowUps: DueFollowUpRow[];
    recentReminders: FollowUpReminderRow[];
    scheduledAppointments: ScheduledAppointmentRow[];
    freeFollowupDays: number;
    permissions: {
        isAdmin: boolean;
        isDoctor: boolean;
        isReceptionist: boolean;
        canEditClinical: boolean;
        canRegisterVisit: boolean;
    };
}

function getErrMsg(err: unknown, fallback: string): string {
    const e = err as {
        response?: { data?: { message?: string; errors?: Record<string, string[]> } };
    };
    const firstErr = e?.response?.data?.errors
        ? Object.values(e.response.data.errors).flat()[0]
        : null;
    return firstErr || e?.response?.data?.message || fallback;
}

function queueBadge(status: string, isRedFlag: boolean, visitType: string) {
    if (isRedFlag || visitType === "emergency") {
        return <Badge variant="destructive" className="text-[10px]">PRIORITY / RED FLAG</Badge>;
    }
    const map: Record<string, string> = {
        registered: "Registered",
        triage: "Awaiting Vitals",
        waiting_doctor: "Waiting Doctor",
        in_consultation: "In Consultation",
        post_consultation: "Step 6 Billing / Rx",
        completed: "Completed",
    };
    return <Badge variant="outline" className="text-[10px]">{map[status] || status}</Badge>;
}

export default function OpdIndexPage({
    visitDate,
    visits: initialVisits,
    doctors,
    dispensaryItems,
    dueFollowUps,
    recentReminders,
    scheduledAppointments,
    freeFollowupDays,
    permissions,
}: Props) {
    const [visits, setVisits] = React.useState<OpdVisit[]>(initialVisits);
    const [queueSearch, setQueueSearch] = React.useState("");
    const [isSubmitting, setIsSubmitting] = React.useState(false);

    // Registration Modal State
    const [isRegisterOpen, setIsRegisterOpen] = React.useState(false);
    const [patientQuery, setPatientQuery] = React.useState("");
    const [patientResults, setPatientResults] = React.useState<OpdPatientSummary[]>([]);
    const [selectedPatient, setSelectedPatient] = React.useState<OpdPatientSummary | null>(null);
    const [regAppointmentId, setRegAppointmentId] = React.useState<number | null>(null);
    const [regDoctorId, setRegDoctorId] = React.useState<string>(
        doctors[0] ? String(doctors[0].id) : "",
    );
    const [regVisitType, setRegVisitType] = React.useState<"new" | "follow_up" | "emergency">("new");
    const [regChannel, setRegChannel] = React.useState<"walk_in" | "appointment">("walk_in");
    const [regBriefComplaint, setRegBriefComplaint] = React.useState("");

    // New Patient Fields
    const [regName, setRegName] = React.useState("");
    const [regPhone, setRegPhone] = React.useState("");
    const [regAge, setRegAge] = React.useState("");
    const [regDob, setRegDob] = React.useState("");
    const [regGender, setRegGender] = React.useState("Male");
    const [regEmail, setRegEmail] = React.useState("");
    const [regBloodGroup, setRegBloodGroup] = React.useState("");
    const [regAddress, setRegAddress] = React.useState("");
    const [regEmergencyName, setRegEmergencyName] = React.useState("");
    const [regEmergencyPhone, setRegEmergencyPhone] = React.useState("");
    const [regAbhaId, setRegAbhaId] = React.useState("");
    const [regAllergies, setRegAllergies] = React.useState("");
    const [regConsent, setRegConsent] = React.useState(true);
    const [regFee, setRegFee] = React.useState<string>(
        doctors[0] ? String(doctors[0].consultation_fee) : "1500",
    );
    const [regPayStatus, setRegPayStatus] = React.useState<"Paid" | "Pending">("Paid");
    const [regPayMethod, setRegPayMethod] = React.useState("Cash");

    // Vitals Modal State
    const [vitalsVisit, setVitalsVisit] = React.useState<OpdVisit | null>(null);
    const [vWeight, setVWeight] = React.useState("");
    const [vHeight, setVHeight] = React.useState("");
    const [vBpSys, setVBpSys] = React.useState("");
    const [vBpDia, setVBpDia] = React.useState("");
    const [vPulse, setVPulse] = React.useState("");
    const [vTemp, setVTemp] = React.useState("");
    const [vSpo2, setVSpo2] = React.useState("");
    const [vComplaint, setVComplaint] = React.useState("");
    const [vRedFlag, setVRedFlag] = React.useState(false);
    const [vRedNotes, setVRedNotes] = React.useState("");

    // Consultation Modal State (Doctor/Admin)
    const [consultVisit, setConsultVisit] = React.useState<OpdVisit | null>(null);

    // Step 6 Post-Consultation Billing / Investigation / Follow-Up Modal
    const [step6Visit, setStep6Visit] = React.useState<OpdVisit | null>(null);
    const [step6ExtraDesc, setStep6ExtraDesc] = React.useState("");
    const [step6ExtraAmt, setStep6ExtraAmt] = React.useState("");
    const [step6PayStatus, setStep6PayStatus] = React.useState<"Paid" | "Pending">("Paid");
    const [step6PayMethod, setStep6PayMethod] = React.useState("Cash");
    const [followUpDateInput, setFollowUpDateInput] = React.useState("");
    const [followUpTimeInput, setFollowUpTimeInput] = React.useState("10:00 AM");
    const [invUploadingId, setInvUploadingId] = React.useState<number | null>(null);

    React.useEffect(() => {
        setVisits(initialVisits);
    }, [initialVisits]);

    // Phone-first debounced patient search
    React.useEffect(() => {
        if (!isRegisterOpen || selectedPatient) return;
        const t = setTimeout(async () => {
            try {
                const res = await api.get<{ patients: OpdPatientSummary[] }>(
                    searchPatients.url({
                        query: {
                            ...(patientQuery.trim() ? { q: patientQuery.trim() } : {}),
                            ...(regDoctorId ? { doctor_id: regDoctorId } : {}),
                        },
                    }),
                );
                setPatientResults(res.data.patients || []);
            } catch {
                // Keep quiet on transient search typing
            }
        }, 250);
        return () => clearTimeout(t);
    }, [isRegisterOpen, patientQuery, regDoctorId, selectedPatient]);

    // Auto-compute fee based on selected doctor & free follow-up window
    React.useEffect(() => {
        const doc = doctors.find((d) => String(d.id) === regDoctorId);
        if (!doc) return;
        if (regVisitType === "follow_up" && selectedPatient?.eligible_free_followup) {
            setRegFee("0");
        } else {
            setRegFee(String(doc.consultation_fee));
        }
    }, [regDoctorId, regVisitType, selectedPatient, doctors]);

    const openRegisterNew = (prefillApt?: ScheduledAppointmentRow) => {
        setSelectedPatient(null);
        setPatientQuery(prefillApt?.patient_phone || "");
        setRegAppointmentId(prefillApt?.id ?? null);
        setRegName(prefillApt?.patient_name || "");
        setRegPhone(prefillApt?.patient_phone || "");
        setRegEmail(prefillApt?.patient_email || "");
        setRegAge("");
        setRegDob("");
        setRegGender("Male");
        setRegBloodGroup("");
        setRegAddress("");
        setRegEmergencyName("");
        setRegEmergencyPhone("");
        setRegAbhaId("");
        setRegAllergies("");
        setRegConsent(true);
        setRegChannel(prefillApt ? "appointment" : "walk_in");
        setRegVisitType("new");
        if (prefillApt?.doctor_id) {
            setRegDoctorId(String(prefillApt.doctor_id));
        }
        setRegBriefComplaint("");
        setIsRegisterOpen(true);
    };

    const handleRegisterSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        try {
            const payload: Record<string, unknown> = {
                doctor_id: Number(regDoctorId),
                visit_type: regVisitType,
                arrival_channel: regChannel,
                appointment_id: regAppointmentId,
                chief_complaint_brief: regBriefComplaint.trim() || null,
                consultation_fee: Number(regFee || 0),
                payment_status: regPayStatus,
                payment_method: regPayMethod,
                treatment_consent: regConsent,
            };

            if (selectedPatient) {
                payload.lead_id = selectedPatient.id;
            } else {
                payload.name = regName.trim();
                payload.phone = regPhone.trim();
                payload.age = regAge.trim() || null;
                payload.dob = regDob || null;
                payload.gender = regGender;
                payload.email = regEmail.trim() || null;
                payload.blood_group = regBloodGroup.trim() || null;
                payload.address = regAddress.trim() || null;
                payload.emergency_contact_name = regEmergencyName.trim() || null;
                payload.emergency_contact_phone = regEmergencyPhone.trim() || null;
                payload.abha_id = regAbhaId.trim() || null;
                payload.known_allergies = regAllergies.trim() || null;
            }

            const res = await api.post<{ message: string; visit: OpdVisit }>(
                registerVisit.url(),
                payload,
            );
            toast.success(res.data.message);
            setVisits((prev) => [...prev, res.data.visit]);
            setIsRegisterOpen(false);
            router.reload({ only: ["visits", "scheduledAppointments"] });
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to register OPD visit."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const openVitalsModal = (v: OpdVisit) => {
        setVitalsVisit(v);
        setVWeight(v.vitals?.weight_kg ? String(v.vitals.weight_kg) : "");
        setVHeight(v.vitals?.height_cm ? String(v.vitals.height_cm) : "");
        setVBpSys(v.vitals?.bp_systolic ? String(v.vitals.bp_systolic) : "");
        setVBpDia(v.vitals?.bp_diastolic ? String(v.vitals.bp_diastolic) : "");
        setVPulse(v.vitals?.pulse_bpm ? String(v.vitals.pulse_bpm) : "");
        setVTemp(v.vitals?.temperature_c ? String(v.vitals.temperature_c) : "");
        setVSpo2(v.vitals?.spo2_percent ? String(v.vitals.spo2_percent) : "");
        setVComplaint(v.vitals?.chief_complaint || v.chief_complaint_brief || "");
        setVRedFlag(Boolean(v.vitals?.is_red_flag));
        setVRedNotes(v.vitals?.red_flag_notes || "");
    };

    const liveBmi = React.useMemo(() => {
        const w = Number(vWeight);
        const h = Number(vHeight);
        if (w > 0 && h > 0) {
            const m = h / 100;
            return (w / (m * m)).toFixed(1);
        }
        return null;
    }, [vWeight, vHeight]);

    const handleSaveVitals = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!vitalsVisit) return;
        setIsSubmitting(true);
        try {
            const res = await api.post<{ message: string; visit: OpdVisit }>(
                saveVitals.url({ id: vitalsVisit.id }),
                {
                    weight_kg: vWeight ? Number(vWeight) : null,
                    height_cm: vHeight ? Number(vHeight) : null,
                    bp_systolic: vBpSys ? Number(vBpSys) : null,
                    bp_diastolic: vBpDia ? Number(vBpDia) : null,
                    pulse_bpm: vPulse ? Number(vPulse) : null,
                    temperature_c: vTemp ? Number(vTemp) : null,
                    spo2_percent: vSpo2 ? Number(vSpo2) : null,
                    chief_complaint: vComplaint.trim() || null,
                    is_red_flag: vRedFlag,
                    red_flag_notes: vRedNotes.trim() || null,
                },
            );
            toast.success(res.data.message);
            setVisits((prev) =>
                prev.map((row) => (row.id === res.data.visit.id ? res.data.visit : row)),
            );
            setVitalsVisit(null);
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to save vitals."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const openStep6Modal = (v: OpdVisit) => {
        setStep6Visit(v);
        setStep6ExtraDesc("");
        setStep6ExtraAmt("");
        setStep6PayStatus("Paid");
        setStep6PayMethod("Cash");
        setFollowUpDateInput(v.consultation?.follow_up_date || "");
        setFollowUpTimeInput("10:00 AM");
    };

    const handleSettleInvoice = async (invoiceId: number) => {
        if (!step6Visit) return;
        setIsSubmitting(true);
        try {
            const res = await api.post<{ message: string; visit: OpdVisit }>(
                collectPostConsultationBill.url({ id: step6Visit.id }),
                {
                    settle_invoice_id: invoiceId,
                    payment_status: "Paid",
                    payment_method: step6PayMethod,
                },
            );
            toast.success(res.data.message);
            setStep6Visit(res.data.visit);
            setVisits((prev) =>
                prev.map((r) => (r.id === res.data.visit.id ? res.data.visit : r)),
            );
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to settle invoice."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handlePostConsultationBill = async () => {
        if (!step6Visit) return;
        const unbilledIds = step6Visit.investigations
            .filter((i) => !i.opd_invoice_id && i.id)
            .map((i) => i.id as number);
        const extraItems =
            step6ExtraDesc.trim() && Number(step6ExtraAmt || 0) >= 0
                ? [{ description: step6ExtraDesc.trim(), amount: Number(step6ExtraAmt || 0) }]
                : [];

        setIsSubmitting(true);
        try {
            const res = await api.post<{ message: string; visit: OpdVisit }>(
                collectPostConsultationBill.url({ id: step6Visit.id }),
                {
                    investigation_ids: unbilledIds,
                    extra_items: extraItems,
                    payment_status: step6PayStatus,
                    payment_method: step6PayMethod,
                },
            );
            toast.success(res.data.message);
            setStep6Visit(res.data.visit);
            setVisits((prev) =>
                prev.map((r) => (r.id === res.data.visit.id ? res.data.visit : r)),
            );
            setStep6ExtraDesc("");
            setStep6ExtraAmt("");
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to generate post-consultation bill."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleBookFollowUp = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!step6Visit || !followUpDateInput) return;
        setIsSubmitting(true);
        try {
            const res = await api.post<{ message: string; visit: OpdVisit }>(
                bookFollowUp.url({ id: step6Visit.id }),
                {
                    date: followUpDateInput,
                    time: followUpTimeInput,
                    mark_visit_completed: true,
                },
            );
            toast.success(res.data.message);
            setStep6Visit(res.data.visit);
            setVisits((prev) =>
                prev.map((r) => (r.id === res.data.visit.id ? res.data.visit : r)),
            );
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to book follow-up appointment."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleInvestigationUpload = async (
        inv: OpdInvestigationLine,
        status: "sample_collected" | "completed",
        file?: File | null,
    ) => {
        if (!inv.id) return;
        setInvUploadingId(inv.id);
        try {
            const formData = new FormData();
            formData.append("status", status);
            if (file) {
                formData.append("file", file);
            }
            const res = await api.post<{ message: string; visit: OpdVisit }>(
                updateInvestigation.url({ id: inv.id }),
                formData,
            );
            toast.success(res.data.message);
            setStep6Visit(res.data.visit);
            setVisits((prev) =>
                prev.map((r) => (r.id === res.data.visit.id ? res.data.visit : r)),
            );
        } catch (err) {
            toast.error(getErrMsg(err, "Failed to update investigation."));
        } finally {
            setInvUploadingId(null);
        }
    };

    const filteredVisits = React.useMemo(() => {
        const q = queueSearch.trim().toLowerCase();
        return visits.filter((v) => {
            if (!q) return true;
            return (
                v.visit_number.toLowerCase().includes(q) ||
                (v.patient?.name || "").toLowerCase().includes(q) ||
                (v.patient?.phone || "").toLowerCase().includes(q) ||
                (v.patient?.uhid || "").toLowerCase().includes(q) ||
                (v.doctor?.name || "").toLowerCase().includes(q)
            );
        });
    }, [visits, queueSearch]);

    return (
        <Layout>
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6 w-full">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight flex items-center gap-2.5">
                            <ClipboardListIcon className="size-6 text-primary" />
                            OPD Front Desk &amp; Consultation Queue
                        </h1>
                        <p className="text-xs sm:text-sm text-muted-foreground mt-1">
                            Arrival registration (UHID), triage vitals with red-flag priority, doctor consultation, Step 6 billing, and follow-up scheduling for {visitDate}.
                        </p>
                    </div>
                    {permissions.canRegisterVisit && (
                        <Button
                            onClick={() => openRegisterNew()}
                            className="bg-primary text-primary-foreground text-xs cursor-pointer"
                        >
                            <UserPlusIcon className="size-4 mr-1.5" />
                            Register / Check-In Patient
                        </Button>
                    )}
                </div>

                {/* Metrics Strip */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs">Total OPD Queue ({visitDate})</CardDescription>
                            <CardTitle className="text-2xl">{visits.length}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs flex items-center gap-1 text-red-600">
                                <AlertTriangleIcon className="size-3.5" /> Red Flag / Emergency
                            </CardDescription>
                            <CardTitle className="text-2xl text-red-600">
                                {visits.filter((v) => v.vitals?.is_red_flag || v.visit_type === "emergency").length}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs">Step 6 / Post-Consult</CardDescription>
                            <CardTitle className="text-2xl">
                                {visits.filter((v) => v.queue_status === "post_consultation").length}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs">Follow-Ups Due (7d Window)</CardDescription>
                            <CardTitle className="text-2xl">{dueFollowUps.length}</CardTitle>
                        </CardHeader>
                    </Card>
                </div>

                <Tabs defaultValue="queue" className="w-full">
                    <TabsList className="h-9 flex-wrap">
                        <TabsTrigger value="queue" className="text-xs">
                            Live OPD Queue ({visits.length})
                        </TabsTrigger>
                        <TabsTrigger value="appointments" className="text-xs">
                            Scheduled Appointments ({scheduledAppointments.length})
                        </TabsTrigger>
                        <TabsTrigger value="followups" className="text-xs">
                            Follow-Ups &amp; Cron Reminders ({dueFollowUps.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="queue" className="mt-4">
                        <Card>
                            <CardHeader className="pb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <CardTitle className="text-base">Today&apos;s Token Queue</CardTitle>
                                    <CardDescription className="text-xs">
                                        Emergency and Red-Flag vitals automatically rise to the top of the doctor&apos;s queue.
                                    </CardDescription>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <SearchIcon className="absolute left-2.5 top-2.5 size-3.5 text-muted-foreground" />
                                    <Input
                                        value={queueSearch}
                                        onChange={(e) => setQueueSearch(e.target.value)}
                                        placeholder="Search UHID, name, phone, token..."
                                        className="pl-8 h-8 text-xs"
                                    />
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {filteredVisits.length === 0 ? (
                                    <div className="rounded-lg border border-dashed py-8 text-center text-xs text-muted-foreground">
                                        No OPD visits checked in for {visitDate}. Click &ldquo;Register / Check-In Patient&rdquo; to issue Token #1.
                                    </div>
                                ) : (
                                    filteredVisits.map((v) => (
                                        <div
                                            key={v.id}
                                            className={`rounded-lg border p-3.5 flex flex-col lg:flex-row lg:items-center justify-between gap-3 ${
                                                v.vitals?.is_red_flag || v.visit_type === "emergency"
                                                    ? "border-red-300 bg-red-50/40 dark:bg-red-950/20"
                                                    : "bg-card"
                                            }`}
                                        >
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge className="font-mono text-xs">
                                                        Token #{v.token_number}
                                                    </Badge>
                                                    <Link
                                                        href={`/leads/${v.lead_id}`}
                                                        className="font-semibold text-sm hover:underline"
                                                    >
                                                        {v.patient?.name}
                                                    </Link>
                                                    {v.patient?.uhid && (
                                                        <Badge variant="outline" className="text-[10px] font-mono">
                                                            {v.patient.uhid}
                                                        </Badge>
                                                    )}
                                                    {queueBadge(v.queue_status, Boolean(v.vitals?.is_red_flag), v.visit_type)}
                                                    {v.is_free_followup && (
                                                        <Badge variant="secondary" className="text-[10px]">
                                                            Free Follow-Up
                                                        </Badge>
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground flex flex-wrap gap-3">
                                                    <span>{v.patient?.phone}</span>
                                                    <span>Doctor: <strong>{v.doctor?.name}</strong></span>
                                                    <span>Visit: {v.visit_number} ({v.visit_type})</span>
                                                    {v.vitals && (
                                                        <span>
                                                            Vitals: BP {v.vitals.bp_systolic ?? "—"}/{v.vitals.bp_diastolic ?? "—"}, SpO2 {v.vitals.spo2_percent ?? "—"}%, Temp {v.vitals.temperature_c ?? "—"}°C
                                                        </span>
                                                    )}
                                                </div>
                                                {v.vitals?.is_red_flag && (
                                                    <div className="text-xs text-red-700 font-medium">
                                                        Red Flag Alert: {v.vitals.red_flag_notes}
                                                    </div>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="h-8 text-xs cursor-pointer"
                                                    onClick={() => openVitalsModal(v)}
                                                >
                                                    <ActivityIcon className="size-3.5 mr-1" />
                                                    Vitals
                                                </Button>

                                                {permissions.canEditClinical && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="h-8 text-xs cursor-pointer"
                                                        onClick={() => setConsultVisit(v)}
                                                    >
                                                        <StethoscopeIcon className="size-3.5 mr-1" />
                                                        Consult
                                                    </Button>
                                                )}

                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="h-8 text-xs cursor-pointer"
                                                    onClick={() => openStep6Modal(v)}
                                                >
                                                    <IndianRupeeIcon className="size-3.5 mr-1" />
                                                    Step 6 Billing &amp; Follow-Up
                                                </Button>

                                                <a
                                                    href={v.pdf_urls.prescription}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 rounded-md border px-2.5 h-8 text-xs hover:bg-muted"
                                                >
                                                    <PrinterIcon className="size-3.5" />
                                                    Rx PDF
                                                </a>
                                                <a
                                                    href={v.pdf_urls.receipt}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 rounded-md border px-2.5 h-8 text-xs hover:bg-muted"
                                                >
                                                    <ReceiptIcon className="size-3.5" />
                                                    Receipt PDF
                                                </a>
                                                <a
                                                    href={v.pdf_urls.summary}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 rounded-md border px-2.5 h-8 text-xs hover:bg-muted"
                                                >
                                                    <FileTextIcon className="size-3.5" />
                                                    Summary PDF
                                                </a>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="appointments" className="mt-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Scheduled / Confirmed Appointments</CardTitle>
                                <CardDescription className="text-xs">
                                    1-click check-in converts a booked appointment into an OPD Token.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-2.5">
                                {scheduledAppointments.map((apt) => (
                                    <div
                                        key={apt.id}
                                        className="rounded-lg border p-3 flex flex-wrap items-center justify-between gap-3 text-xs"
                                    >
                                        <div>
                                            <div className="font-semibold text-sm">{apt.patient_name}</div>
                                            <div className="text-muted-foreground">
                                                {apt.patient_phone} · {apt.doctor} · {apt.date} {apt.time} ({apt.status})
                                            </div>
                                        </div>
                                        <Button
                                            size="sm"
                                            className="h-8 text-xs cursor-pointer"
                                            onClick={() => openRegisterNew(apt)}
                                        >
                                            <UserCheckIcon className="size-3.5 mr-1" />
                                            Check-In to OPD
                                        </Button>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="followups" className="mt-4">
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Doctor-Scheduled Follow-Ups</CardTitle>
                                    <CardDescription className="text-xs">
                                        Follow-up dates entered during Step 5 consultation; automated reminder cron triggers on the follow-up date.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-2">
                                    {dueFollowUps.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">No upcoming follow-up dates recorded.</p>
                                    ) : (
                                        dueFollowUps.map((f) => (
                                            <div
                                                key={f.consultation_id}
                                                className="rounded border p-2.5 flex items-center justify-between text-xs"
                                            >
                                                <div>
                                                    <div className="font-semibold">
                                                        {f.patient_name} ({f.uhid})
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {f.patient_phone} · {f.doctor_name} · Due: {f.follow_up_date}
                                                    </div>
                                                </div>
                                                {f.is_due_today && (
                                                    <Badge className="text-[10px]">Due Today</Badge>
                                                )}
                                            </div>
                                        ))
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Follow-Up Cron Reminder Log</CardTitle>
                                    <CardDescription className="text-xs">
                                        Executed daily via `php artisan opd:send-followup-reminders`.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-2">
                                    {recentReminders.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">
                                            No cron reminders logged yet.
                                        </p>
                                    ) : (
                                        recentReminders.map((r) => (
                                            <div
                                                key={r.id}
                                                className="rounded border p-2.5 flex items-center justify-between text-xs"
                                            >
                                                <div>
                                                    <div className="font-semibold">
                                                        {r.lead?.name} ({r.lead?.uhid})
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {r.channel.toUpperCase()} · {r.follow_up_date}
                                                    </div>
                                                </div>
                                                <Badge variant="outline" className="text-[10px]">
                                                    {r.status}
                                                </Badge>
                                            </div>
                                        ))
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </TabsContent>
                </Tabs>

                {/* Arrival Registration & Consultation Fee Dialog */}
                <Dialog open={isRegisterOpen} onOpenChange={setIsRegisterOpen}>
                    <DialogContent className="sm:max-w-3xl max-h-[90vh] overflow-y-auto p-5">
                        <DialogHeader>
                            <DialogTitle>OPD Arrival Registration &amp; Token Issue</DialogTitle>
                            <DialogDescription className="text-xs">
                                Search by phone or UHID first to avoid duplicates. Full consultation payment (Paid or Pending credit) is recorded at registration.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleRegisterSubmit} className="space-y-4">
                            {/* Phone-First Lookup */}
                            <div className="rounded-lg border p-3 bg-muted/20 space-y-2">
                                <Label className="text-xs font-semibold">
                                    Search Returning Patient (Phone / UHID / Name)
                                </Label>
                                {selectedPatient ? (
                                    <div className="flex items-center justify-between rounded border bg-background p-2.5 text-xs">
                                        <div>
                                            <span className="font-semibold">{selectedPatient.name}</span>{" "}
                                            <Badge variant="outline" className="text-[10px] font-mono ml-1">
                                                {selectedPatient.uhid}
                                            </Badge>
                                            <div className="text-muted-foreground mt-0.5">
                                                {selectedPatient.phone} · {selectedPatient.age ?? "—"} yrs · {selectedPatient.gender ?? "—"}
                                                {selectedPatient.eligible_free_followup && (
                                                    <span className="ml-2 text-emerald-600 font-medium">
                                                        Eligible for free follow-up ({freeFollowupDays}d window)
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => setSelectedPatient(null)}
                                        >
                                            Switch / New
                                        </Button>
                                    </div>
                                ) : (
                                    <>
                                        <Input
                                            value={patientQuery}
                                            onChange={(e) => setPatientQuery(e.target.value)}
                                            placeholder="Enter mobile number, UHID, or name..."
                                            className="h-8 text-xs bg-background"
                                        />
                                        {patientResults.length > 0 && (
                                            <div className="max-h-36 overflow-y-auto divide-y rounded border bg-background">
                                                {patientResults.map((p) => (
                                                    <button
                                                        key={p.id}
                                                        type="button"
                                                        onClick={() => setSelectedPatient(p)}
                                                        className="w-full text-left px-3 py-2 text-xs hover:bg-muted flex items-center justify-between cursor-pointer"
                                                    >
                                                        <span>
                                                            <strong>{p.name}</strong> ({p.uhid}) — {p.phone}
                                                        </span>
                                                        {p.eligible_free_followup && (
                                                            <Badge variant="secondary" className="text-[10px]">
                                                                Free Follow-Up
                                                            </Badge>
                                                        )}
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </>
                                )}
                            </div>

                            {/* New Patient Demographics */}
                            {!selectedPatient && (
                                <div className="rounded-lg border p-3 space-y-3">
                                    <div className="text-xs font-semibold">New Patient Demographics &amp; Consent</div>
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <div className="space-y-1">
                                            <Label className="text-xs">Full Name *</Label>
                                            <Input value={regName} onChange={(e) => setRegName(e.target.value)} required className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Mobile Number *</Label>
                                            <Input value={regPhone} onChange={(e) => setRegPhone(e.target.value)} required className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Gender *</Label>
                                            <Select value={regGender} onValueChange={(v) => setRegGender(v || "Male")}>
                                                <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="Male">Male</SelectItem>
                                                    <SelectItem value="Female">Female</SelectItem>
                                                    <SelectItem value="Other">Other</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Age (or DOB below) *</Label>
                                            <Input value={regAge} onChange={(e) => setRegAge(e.target.value)} placeholder="e.g. 34" className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Date of Birth</Label>
                                            <Input type="date" value={regDob} onChange={(e) => setRegDob(e.target.value)} className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">ABHA ID (Optional)</Label>
                                            <Input value={regAbhaId} onChange={(e) => setRegAbhaId(e.target.value)} placeholder="14-digit ABHA" className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Email (Optional)</Label>
                                            <Input type="email" value={regEmail} onChange={(e) => setRegEmail(e.target.value)} className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Address / Area</Label>
                                            <Input value={regAddress} onChange={(e) => setRegAddress(e.target.value)} className="h-8 text-xs" />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Known Allergies</Label>
                                            <Input value={regAllergies} onChange={(e) => setRegAllergies(e.target.value)} className="h-8 text-xs" />
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2 pt-1">
                                        <Checkbox
                                            id="opd-consent"
                                            checked={regConsent}
                                            onCheckedChange={(c) => setRegConsent(Boolean(c))}
                                        />
                                        <Label htmlFor="opd-consent" className="text-xs">
                                            Patient has signed clinic data privacy &amp; OPD treatment consent *
                                        </Label>
                                    </div>
                                </div>
                            )}

                            {/* Visit Details & Step 3 Fee */}
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div className="space-y-1">
                                    <Label className="text-xs">Doctor *</Label>
                                    <Select value={regDoctorId} onValueChange={(v) => setRegDoctorId(v || "")}>
                                        <SelectTrigger className="h-8 text-xs">
                                            <SelectValue>
                                                {doctors.find((d) => String(d.id) === regDoctorId)?.name || "Select doctor"}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            {doctors.map((d) => (
                                                <SelectItem key={d.id} value={String(d.id)}>
                                                    {d.name} ({d.specialty})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Visit Type *</Label>
                                    <Select
                                        value={regVisitType}
                                        onValueChange={(v) => setRegVisitType((v as "new" | "follow_up" | "emergency") || "new")}
                                    >
                                        <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="new">New Visit</SelectItem>
                                            <SelectItem value="follow_up">Follow-Up</SelectItem>
                                            <SelectItem value="emergency">Emergency (Priority)</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Arrival Channel</Label>
                                    <Select
                                        value={regChannel}
                                        onValueChange={(v) => setRegChannel((v as "walk_in" | "appointment") || "walk_in")}
                                    >
                                        <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="walk_in">Walk-In</SelectItem>
                                            <SelectItem value="appointment">Appointment</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Consultation Fee (₹)</Label>
                                    <Input type="number" min={0} value={regFee} onChange={(e) => setRegFee(e.target.value)} className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Payment Status (Full Bill)</Label>
                                    <Select value={regPayStatus} onValueChange={(v) => setRegPayStatus((v as "Paid" | "Pending") || "Paid")}>
                                        <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Paid">Paid (Full Fee Received)</SelectItem>
                                            <SelectItem value="Pending">Pending (Insurance / Credit)</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Payment Mode</Label>
                                    <Select value={regPayMethod} onValueChange={(v) => setRegPayMethod(v || "Cash")}>
                                        <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Cash">Cash</SelectItem>
                                            <SelectItem value="UPI">UPI</SelectItem>
                                            <SelectItem value="Card">Card</SelectItem>
                                            <SelectItem value="Credit">Insurance / Corporate Credit</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs">Brief Chief Complaint</Label>
                                <Input
                                    value={regBriefComplaint}
                                    onChange={(e) => setRegBriefComplaint(e.target.value)}
                                    placeholder="Reason for visit in patient's words..."
                                    className="h-8 text-xs"
                                />
                            </div>

                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setIsRegisterOpen(false)}>Cancel</Button>
                                <Button type="submit" disabled={isSubmitting}>
                                    {isSubmitting ? "Issuing Token..." : "Register & Issue Token"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Triage & Vitals Modal */}
                <Dialog open={Boolean(vitalsVisit)} onOpenChange={(o) => !o && setVitalsVisit(null)}>
                    <DialogContent className="sm:max-w-lg p-5">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2">
                                Triage &amp; Vitals — {vitalsVisit?.patient?.name}
                                {liveBmi && <Badge variant="secondary" className="text-[10px]">BMI: {liveBmi}</Badge>}
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Critical BP or SpO2 automatically flags a Red Alert and bumps the patient to the top of the doctor queue.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleSaveVitals} className="space-y-3">
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div className="space-y-1">
                                    <Label className="text-xs">Weight (kg)</Label>
                                    <Input type="number" step="0.1" value={vWeight} onChange={(e) => setVWeight(e.target.value)} className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Height (cm)</Label>
                                    <Input type="number" step="0.1" value={vHeight} onChange={(e) => setVHeight(e.target.value)} className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">BP Systolic</Label>
                                    <Input type="number" value={vBpSys} onChange={(e) => setVBpSys(e.target.value)} placeholder="120" className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">BP Diastolic</Label>
                                    <Input type="number" value={vBpDia} onChange={(e) => setVBpDia(e.target.value)} placeholder="80" className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Pulse (bpm)</Label>
                                    <Input type="number" value={vPulse} onChange={(e) => setVPulse(e.target.value)} placeholder="72" className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Temp (°C)</Label>
                                    <Input type="number" step="0.1" value={vTemp} onChange={(e) => setVTemp(e.target.value)} placeholder="36.8" className="h-8 text-xs" />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">SpO2 (%)</Label>
                                    <Input type="number" value={vSpo2} onChange={(e) => setVSpo2(e.target.value)} placeholder="98" className="h-8 text-xs" />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs">Chief Complaint</Label>
                                <textarea rows={2} value={vComplaint} onChange={(e) => setVComplaint(e.target.value)} className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring" />
                            </div>
                            <div className="flex items-center gap-2">
                                <Checkbox id="red-flag" checked={vRedFlag} onCheckedChange={(c) => setVRedFlag(Boolean(c))} />
                                <Label htmlFor="red-flag" className="text-xs text-red-700 font-medium">
                                    Manual Red-Flag Alert (Bump to Emergency Priority)
                                </Label>
                            </div>
                            {vRedFlag && (
                                <Input
                                    value={vRedNotes}
                                    onChange={(e) => setVRedNotes(e.target.value)}
                                    placeholder="Red-flag reason..."
                                    className="h-8 text-xs"
                                />
                            )}
                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setVitalsVisit(null)}>Cancel</Button>
                                <Button type="submit" disabled={isSubmitting}>Save Vitals &amp; Send to Doctor</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Step 5 Doctor Consultation Dialog */}
                <OpdConsultationDialog
                    open={Boolean(consultVisit)}
                    visit={consultVisit}
                    dispensaryItems={dispensaryItems}
                    onOpenChange={(o) => !o && setConsultVisit(null)}
                    onSaved={(updated) => {
                        setVisits((prev) => prev.map((r) => (r.id === updated.id ? updated : r)));
                    }}
                />

                {/* Step 6 Post-Consultation Billing, Lab Tracking & Follow-Up Modal */}
                <Dialog open={Boolean(step6Visit)} onOpenChange={(o) => !o && setStep6Visit(null)}>
                    <DialogContent className="sm:max-w-3xl max-h-[90vh] overflow-y-auto p-5">
                        <DialogHeader>
                            <DialogTitle>Step 6 — Post-Consultation Billing, Reports &amp; Follow-Up</DialogTitle>
                            <DialogDescription className="text-xs">
                                {step6Visit?.visit_number} · {step6Visit?.patient?.name} ({step6Visit?.patient?.uhid})
                            </DialogDescription>
                        </DialogHeader>

                        {step6Visit && (
                            <div className="space-y-4 text-xs">
                                {/* Existing Invoices */}
                                <div className="rounded-lg border p-3 space-y-2">
                                    <div className="font-semibold">OPD Invoices (Paid / Pending Only)</div>
                                    {step6Visit.invoices.map((inv) => (
                                        <div key={inv.id} className="flex items-center justify-between border-b pb-1.5 last:border-b-0">
                                            <div>
                                                <span className="font-mono font-semibold">{inv.invoice_number}</span>{" "}
                                                ({inv.bill_phase}) — ₹{inv.total_amount.toFixed(2)}
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge variant={inv.payment_status === "Paid" ? "default" : "destructive"} className="text-[10px]">
                                                    {inv.payment_status}
                                                </Badge>
                                                {inv.payment_status === "Pending" && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-7 text-xs"
                                                        disabled={isSubmitting}
                                                        onClick={() => handleSettleInvoice(inv.id)}
                                                    >
                                                        Collect Full Bill
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {/* Bill Ordered Investigations / Procedures + Extra */}
                                <div className="rounded-lg border p-3 space-y-2.5">
                                    <div className="font-semibold flex items-center gap-1.5">
                                        <FlaskConicalIcon className="size-3.5 text-primary" />
                                        Ordered Procedures / Labs / Injections &amp; Results
                                    </div>
                                    {step6Visit.investigations.map((inv) => (
                                        <div key={inv.id} className="flex flex-wrap items-center justify-between gap-2 rounded bg-muted/20 p-2">
                                            <div>
                                                <strong>[{inv.item_type.toUpperCase()}] {inv.name}</strong> — ₹{inv.fee.toFixed(2)} · Status:{" "}
                                                <Badge variant="outline" className="text-[10px]">{inv.status}</Badge>
                                                {inv.opd_invoice_id ? (
                                                    <Badge variant="secondary" className="text-[10px] ml-1">Billed</Badge>
                                                ) : (
                                                    <Badge className="text-[10px] ml-1">Unbilled</Badge>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <label className="cursor-pointer rounded border bg-background px-2 py-1 text-[11px] hover:bg-muted">
                                                    {invUploadingId === inv.id ? "Uploading..." : "Attach Result File"}
                                                    <input
                                                        type="file"
                                                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                                                        className="hidden"
                                                        onChange={(e) => {
                                                            const f = e.target.files?.[0];
                                                            if (f) handleInvestigationUpload(inv, "completed", f);
                                                        }}
                                                    />
                                                </label>
                                            </div>
                                        </div>
                                    ))}

                                    <div className="grid grid-cols-1 sm:grid-cols-4 gap-2 pt-2">
                                        <Input
                                            placeholder="Extra charge (e.g. Dressing)"
                                            value={step6ExtraDesc}
                                            onChange={(e) => setStep6ExtraDesc(e.target.value)}
                                            className="h-8 text-xs sm:col-span-2"
                                        />
                                        <Input
                                            type="number"
                                            min={0}
                                            placeholder="Amount (₹)"
                                            value={step6ExtraAmt}
                                            onChange={(e) => setStep6ExtraAmt(e.target.value)}
                                            className="h-8 text-xs"
                                        />
                                        <Select value={step6PayMethod} onValueChange={(v) => setStep6PayMethod(v || "Cash")}>
                                            <SelectTrigger className="h-8 text-xs"><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="Cash">Cash</SelectItem>
                                                <SelectItem value="UPI">UPI</SelectItem>
                                                <SelectItem value="Card">Card</SelectItem>
                                                <SelectItem value="Credit">Insurance / Credit</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="flex items-center justify-between pt-1">
                                        <Select value={step6PayStatus} onValueChange={(v) => setStep6PayStatus((v as "Paid" | "Pending") || "Paid")}>
                                            <SelectTrigger className="w-48 h-8 text-xs"><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="Paid">Paid (Full Bill)</SelectItem>
                                                <SelectItem value="Pending">Pending (Credit)</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Button type="button" size="sm" disabled={isSubmitting} onClick={handlePostConsultationBill}>
                                            Generate Post-Consultation Bill
                                        </Button>
                                    </div>
                                </div>

                                {/* Book Follow-Up Appointment */}
                                <form onSubmit={handleBookFollowUp} className="rounded-lg border p-3 space-y-2.5">
                                    <div className="font-semibold flex items-center gap-1.5">
                                        <CalendarCheckIcon className="size-3.5 text-primary" />
                                        Book Follow-Up Appointment
                                        {step6Visit.consultation?.follow_up_date && (
                                            <Badge variant="secondary" className="text-[10px]">
                                                Doctor Suggested: {step6Visit.consultation.follow_up_date}
                                            </Badge>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input
                                            type="date"
                                            value={followUpDateInput}
                                            onChange={(e) => setFollowUpDateInput(e.target.value)}
                                            required
                                            className="h-8 text-xs w-44"
                                        />
                                        <Input
                                            value={followUpTimeInput}
                                            onChange={(e) => setFollowUpTimeInput(e.target.value)}
                                            placeholder="10:00 AM"
                                            required
                                            className="h-8 text-xs w-36"
                                        />
                                        <Button type="submit" size="sm" disabled={isSubmitting}>
                                            <PlusIcon className="size-3.5 mr-1" />
                                            Confirm Follow-Up Booking
                                        </Button>
                                    </div>
                                </form>
                            </div>
                        )}
                    </DialogContent>
                </Dialog>
            </div>
        </Layout>
    );
}
