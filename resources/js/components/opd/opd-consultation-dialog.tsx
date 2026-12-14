import * as React from "react";
import { Link } from "@inertiajs/react";
import {
    AlertTriangleIcon,
    CalendarIcon,
    ExternalLinkIcon,
    FlaskConicalIcon,
    PillIcon,
    PlusIcon,
    StethoscopeIcon,
    Trash2Icon,
} from "lucide-react";
import { toast } from "sonner";

import api from "@/lib/api";
import { saveConsultation } from "@/actions/App/Http/Controllers/OpdController";
import type { InventoryItem } from "@/types/inventory";
import type {
    OpdInvestigationLine,
    OpdPrescriptionLine,
    OpdVisit,
} from "@/types/opd";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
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
interface Props {
    open: boolean;
    visit: OpdVisit | null;
    dispensaryItems: InventoryItem[];
    onOpenChange: (open: boolean) => void;
    onSaved: (updated: OpdVisit) => void;
}

const SLOTS = ["Morning", "Afternoon", "Evening", "Night"] as const;

export function OpdConsultationDialog({
    open,
    visit,
    dispensaryItems,
    onOpenChange,
    onSaved,
}: Props) {
    const [isSaving, setIsSaving] = React.useState(false);

    const [hpi, setHpi] = React.useState("");
    const [pastHistory, setPastHistory] = React.useState("");
    const [allergies, setAllergies] = React.useState("");
    const [currentMeds, setCurrentMeds] = React.useState("");
    const [exam, setExam] = React.useState("");
    const [provisionalDx, setProvisionalDx] = React.useState("");
    const [finalDx, setFinalDx] = React.useState("");
    const [icdCode, setIcdCode] = React.useState("");
    const [advice, setAdvice] = React.useState("");
    const [diet, setDiet] = React.useState("");
    const [followUpDate, setFollowUpDate] = React.useState("");
    const [referralNotes, setReferralNotes] = React.useState("");
    const [proceduresDone, setProceduresDone] = React.useState("");
    const [certificatesNotes, setCertificatesNotes] = React.useState("");
    const [privateNotes, setPrivateNotes] = React.useState("");

    const [prescriptions, setPrescriptions] = React.useState<
        OpdPrescriptionLine[]
    >([]);
    const [investigations, setInvestigations] = React.useState<
        OpdInvestigationLine[]
    >([]);

    React.useEffect(() => {
        if (!visit || !open) return;
        const c = visit.consultation;
        setHpi(c?.history_of_present_illness || "");
        setPastHistory(c?.past_history || "");
        setAllergies(c?.allergies || visit.patient?.known_allergies || "");
        setCurrentMeds(c?.current_medications || "");
        setExam(c?.clinical_examination || "");
        setProvisionalDx(c?.provisional_diagnosis || "");
        setFinalDx(c?.final_diagnosis || "");
        setIcdCode(c?.icd_code || "");
        setAdvice(c?.advice || "");
        setDiet(c?.diet_instructions || "");
        setFollowUpDate(c?.follow_up_date || "");
        setReferralNotes(c?.referral_notes || "");
        setProceduresDone(c?.procedures_done || "");
        setCertificatesNotes(c?.certificates_notes || "");
        setPrivateNotes(c?.private_notes || "");
        setPrescriptions(c?.prescriptions ?? []);
        setInvestigations(
            visit.investigations.filter((i) => !i.opd_invoice_id) ?? [],
        );
    }, [visit, open]);

    if (!visit) return null;

    const addRxLine = () => {
        const firstStock = dispensaryItems[0];
        setPrescriptions((prev) => [
            ...prev,
            {
                inventory_item_id: firstStock?.id ?? null,
                medicine_name: firstStock?.name ?? "",
                generic_name: "",
                dose: "",
                frequency: "1-0-1",
                duration_days: 5,
                qty_base: 10,
                dosage_slots: ["Morning", "Evening"],
                food_timing: "After Food",
                instructions: "",
            },
        ]);
    };

    const addInvestigationLine = () => {
        setInvestigations((prev) => [
            ...prev,
            {
                item_type: "lab",
                name: "",
                instructions: "",
                fee: 0,
                status: "ordered",
            },
        ]);
    };

    const toggleSlot = (idx: number, slot: string) => {
        setPrescriptions((prev) =>
            prev.map((row, i) => {
                if (i !== idx) return row;
                const exists = row.dosage_slots.includes(slot);
                return {
                    ...row,
                    dosage_slots: exists
                        ? row.dosage_slots.filter((s) => s !== slot)
                        : [...row.dosage_slots, slot],
                };
            }),
        );
    };

    const submitConsultation = async (markCompleted: boolean) => {
        setIsSaving(true);
        try {
            const payload = {
                history_of_present_illness: hpi.trim() || null,
                past_history: pastHistory.trim() || null,
                allergies: allergies.trim() || null,
                current_medications: currentMeds.trim() || null,
                clinical_examination: exam.trim() || null,
                provisional_diagnosis: provisionalDx.trim() || null,
                final_diagnosis: finalDx.trim() || null,
                icd_code: icdCode.trim() || null,
                advice: advice.trim() || null,
                diet_instructions: diet.trim() || null,
                follow_up_date: followUpDate || null,
                referral_notes: referralNotes.trim() || null,
                procedures_done: proceduresDone.trim() || null,
                certificates_notes: certificatesNotes.trim() || null,
                private_notes: privateNotes.trim() || null,
                mark_completed: markCompleted,
                prescriptions: prescriptions
                    .filter((p) => p.medicine_name.trim() !== "")
                    .map((p) => ({
                        inventory_item_id: p.inventory_item_id || null,
                        medicine_name: p.medicine_name.trim(),
                        generic_name: p.generic_name?.trim() || null,
                        dose: p.dose?.trim() || null,
                        frequency: p.frequency?.trim() || null,
                        duration_days: p.duration_days
                            ? Number(p.duration_days)
                            : null,
                        qty_base: Math.max(1, Number(p.qty_base || 1)),
                        dosage_slots: p.dosage_slots,
                        food_timing: p.food_timing || null,
                        instructions: p.instructions?.trim() || null,
                    })),
                investigations: investigations
                    .filter((inv) => inv.name.trim() !== "")
                    .map((inv) => ({
                        item_type: inv.item_type,
                        name: inv.name.trim(),
                        instructions: inv.instructions?.trim() || null,
                        fee: Number(inv.fee || 0),
                    })),
            };

            const res = await api.post<{
                message: string;
                visit: OpdVisit;
            }>(saveConsultation.url({ id: visit.id }), payload);

            toast.success(res.data.message);
            onSaved(res.data.visit);
            onOpenChange(false);
        } catch (err: unknown) {
            const msg =
                (err as { response?: { data?: { message?: string } } })
                    ?.response?.data?.message || "Failed to save consultation.";
            toast.error(msg);
        } finally {
            setIsSaving(false);
        }
    };

    const v = visit.vitals;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-5xl max-h-[92vh] overflow-y-auto p-5 sm:p-6">
                <DialogHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <DialogTitle className="text-base sm:text-lg flex items-center gap-2">
                                <StethoscopeIcon className="size-5 text-primary" />
                                Consultation — {visit.patient?.name}
                                {visit.patient?.uhid && (
                                    <Badge variant="outline" className="text-[11px] font-mono">
                                        {visit.patient.uhid}
                                    </Badge>
                                )}
                                <Badge className="text-[11px]">
                                    Token #{visit.token_number}
                                </Badge>
                            </DialogTitle>
                            <DialogDescription className="text-xs mt-1">
                                {visit.patient?.age || "—"} yrs ·{" "}
                                {visit.patient?.gender || "—"} ·{" "}
                                {visit.patient?.phone} · Doctor:{" "}
                                {visit.doctor?.name}
                            </DialogDescription>
                        </div>
                        <Link
                            href={`/leads/${visit.lead_id}`}
                            className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                        >
                            Full Patient Timeline &amp; Scans
                            <ExternalLinkIcon className="size-3.5" />
                        </Link>
                    </div>
                </DialogHeader>

                <div className="space-y-4 mt-2">
                    {/* Vitals & Red Flag Banner */}
                    {v && (
                        <div
                            className={`rounded-lg border p-3 text-xs ${
                                v.is_red_flag
                                    ? "border-red-300 bg-red-50/80 dark:bg-red-950/30"
                                    : "bg-muted/30"
                            }`}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2 mb-1">
                                <span className="font-semibold flex items-center gap-1.5">
                                    {v.is_red_flag && (
                                        <AlertTriangleIcon className="size-4 text-red-600" />
                                    )}
                                    Triage Vitals
                                    {v.is_red_flag && (
                                        <Badge variant="destructive" className="text-[10px]">
                                            RED FLAG: {v.red_flag_notes || "Critical"}
                                        </Badge>
                                    )}
                                </span>
                                {v.chief_complaint && (
                                    <span className="text-muted-foreground">
                                        Chief Complaint: <strong>{v.chief_complaint}</strong>
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-4 text-[11px]">
                                <span>BP: <strong>{v.bp_systolic ?? "—"}/{v.bp_diastolic ?? "—"}</strong> mmHg</span>
                                <span>Pulse: <strong>{v.pulse_bpm ?? "—"}</strong> bpm</span>
                                <span>Temp: <strong>{v.temperature_c ?? "—"}</strong> °C</span>
                                <span>SpO2: <strong>{v.spo2_percent ?? "—"}%</strong></span>
                                <span>Wt: <strong>{v.weight_kg ?? "—"} kg</strong></span>
                                <span>Ht: <strong>{v.height_cm ?? "—"} cm</strong></span>
                                <span>BMI: <strong>{v.bmi ?? "—"}</strong></span>
                            </div>
                        </div>
                    )}

                    {/* History & Clinical Exam */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div className="space-y-1">
                            <Label className="text-xs">History of Present Illness</Label>
                            <textarea
                                rows={2}
                                value={hpi}
                                onChange={(e) => setHpi(e.target.value)}
                                placeholder="Symptoms, onset, duration..."
                                className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Clinical Examination Findings</Label>
                            <textarea
                                rows={2}
                                value={exam}
                                onChange={(e) => setExam(e.target.value)}
                                placeholder="Systemic / local examination..."
                                className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Past History</Label>
                            <Input
                                value={pastHistory}
                                onChange={(e) => setPastHistory(e.target.value)}
                                placeholder="Diabetes, HTN, prior surgeries..."
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <div className="space-y-1">
                                <Label className="text-xs">Known Allergies</Label>
                                <Input
                                    value={allergies}
                                    onChange={(e) => setAllergies(e.target.value)}
                                    placeholder="e.g. Penicillin, Sulfa"
                                    className="h-8 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs">Current Medications</Label>
                                <Input
                                    value={currentMeds}
                                    onChange={(e) => setCurrentMeds(e.target.value)}
                                    placeholder="Ongoing meds..."
                                    className="h-8 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    {/* Diagnosis */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div className="space-y-1">
                            <Label className="text-xs">Provisional Diagnosis</Label>
                            <Input
                                value={provisionalDx}
                                onChange={(e) => setProvisionalDx(e.target.value)}
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Final Diagnosis</Label>
                            <Input
                                value={finalDx}
                                onChange={(e) => setFinalDx(e.target.value)}
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">ICD Code (Optional)</Label>
                            <Input
                                value={icdCode}
                                onChange={(e) => setIcdCode(e.target.value)}
                                placeholder="e.g. J06.9"
                                className="h-8 text-xs"
                            />
                        </div>
                    </div>

                    {/* Prescriptions */}
                    <div className="rounded-lg border p-3 space-y-2.5">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold flex items-center gap-1.5">
                                <PillIcon className="size-3.5 text-primary" />
                                Prescription (Stocked Medicines Auto-Route to Dispensary)
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="h-7 text-xs"
                                onClick={addRxLine}
                            >
                                <PlusIcon className="size-3 mr-1" />
                                Add Medicine
                            </Button>
                        </div>

                        {prescriptions.map((row, idx) => (
                            <div
                                key={idx}
                                className="rounded border bg-muted/20 p-2.5 space-y-2"
                            >
                                <div className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                    <div className="sm:col-span-4 space-y-1">
                                        <Label className="text-[11px]">
                                            Inventory Medicine (or External)
                                        </Label>
                                        <Select
                                            value={
                                                row.inventory_item_id
                                                    ? String(row.inventory_item_id)
                                                    : "external"
                                            }
                                            onValueChange={(val) => {
                                                if (!val || val === "external") {
                                                    setPrescriptions((prev) =>
                                                        prev.map((r, i) =>
                                                            i === idx
                                                                ? { ...r, inventory_item_id: null }
                                                                : r,
                                                        ),
                                                    );
                                                    return;
                                                }
                                                const picked = dispensaryItems.find(
                                                    (it) => String(it.id) === val,
                                                );
                                                setPrescriptions((prev) =>
                                                    prev.map((r, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...r,
                                                                  inventory_item_id: Number(val),
                                                                  medicine_name:
                                                                      picked?.name || r.medicine_name,
                                                              }
                                                            : r,
                                                    ),
                                                );
                                            }}
                                        >
                                            <SelectTrigger className="h-8 text-xs">
                                                <SelectValue>
                                                    {row.inventory_item_id
                                                        ? dispensaryItems.find(
                                                              (it) => it.id === row.inventory_item_id,
                                                          )?.name || row.medicine_name
                                                        : "External / Custom Medicine"}
                                                </SelectValue>
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="external">
                                                    External / Custom Medicine
                                                </SelectItem>
                                                {dispensaryItems.map((it) => (
                                                    <SelectItem
                                                        key={it.id}
                                                        value={String(it.id)}
                                                    >
                                                        {it.name} ({it.available_base} avail)
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="sm:col-span-3 space-y-1">
                                        <Label className="text-[11px]">Medicine Name</Label>
                                        <Input
                                            value={row.medicine_name}
                                            onChange={(e) =>
                                                setPrescriptions((prev) =>
                                                    prev.map((r, i) =>
                                                        i === idx
                                                            ? { ...r, medicine_name: e.target.value }
                                                            : r,
                                                    ),
                                                )
                                            }
                                            placeholder="Drug / Generic Name"
                                            className="h-8 text-xs"
                                        />
                                    </div>

                                    <div className="sm:col-span-2 space-y-1">
                                        <Label className="text-[11px]">Dose / Freq</Label>
                                        <Input
                                            value={row.dose || ""}
                                            onChange={(e) =>
                                                setPrescriptions((prev) =>
                                                    prev.map((r, i) =>
                                                        i === idx ? { ...r, dose: e.target.value } : r,
                                                    ),
                                                )
                                            }
                                            placeholder="e.g. 500mg BD"
                                            className="h-8 text-xs"
                                        />
                                    </div>

                                    <div className="sm:col-span-1 space-y-1">
                                        <Label className="text-[11px]">Days</Label>
                                        <Input
                                            type="number"
                                            min={1}
                                            value={row.duration_days ?? ""}
                                            onChange={(e) =>
                                                setPrescriptions((prev) =>
                                                    prev.map((r, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...r,
                                                                  duration_days: Number(e.target.value || 1),
                                                              }
                                                            : r,
                                                    ),
                                                )
                                            }
                                            className="h-8 text-xs"
                                        />
                                    </div>

                                    <div className="sm:col-span-1 space-y-1">
                                        <Label className="text-[11px]">Qty</Label>
                                        <Input
                                            type="number"
                                            min={1}
                                            value={row.qty_base}
                                            onChange={(e) =>
                                                setPrescriptions((prev) =>
                                                    prev.map((r, i) =>
                                                        i === idx
                                                            ? {
                                                                  ...r,
                                                                  qty_base: Math.max(
                                                                      1,
                                                                      Number(e.target.value || 1),
                                                                  ),
                                                              }
                                                            : r,
                                                    ),
                                                )
                                            }
                                            className="h-8 text-xs"
                                        />
                                    </div>

                                    <div className="sm:col-span-1 flex justify-end">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            onClick={() =>
                                                setPrescriptions((prev) =>
                                                    prev.filter((_, i) => i !== idx),
                                                )
                                            }
                                        >
                                            <Trash2Icon className="size-3.5 text-destructive" />
                                        </Button>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-3 pt-1">
                                    <Select
                                        value={row.food_timing || "After Food"}
                                        onValueChange={(val) =>
                                            setPrescriptions((prev) =>
                                                prev.map((r, i) =>
                                                    i === idx
                                                        ? {
                                                              ...r,
                                                              food_timing: val as
                                                                  | "Before Food"
                                                                  | "After Food",
                                                          }
                                                        : r,
                                                ),
                                            )
                                        }
                                    >
                                        <SelectTrigger className="w-36 h-7 text-xs">
                                            <SelectValue>
                                                {row.food_timing || "After Food"}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Before Food">Before Food</SelectItem>
                                            <SelectItem value="After Food">After Food</SelectItem>
                                        </SelectContent>
                                    </Select>

                                    <div className="flex flex-wrap gap-1.5">
                                        {SLOTS.map((slot) => {
                                            const active = row.dosage_slots.includes(slot);
                                            return (
                                                <button
                                                    key={slot}
                                                    type="button"
                                                    onClick={() => toggleSlot(idx, slot)}
                                                    className={`px-2 py-0.5 rounded text-[11px] border cursor-pointer ${
                                                        active
                                                            ? "bg-primary text-primary-foreground border-primary"
                                                            : "bg-background text-muted-foreground"
                                                    }`}
                                                >
                                                    {slot}
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <Input
                                        value={row.instructions || ""}
                                        onChange={(e) =>
                                            setPrescriptions((prev) =>
                                                prev.map((r, i) =>
                                                    i === idx
                                                        ? { ...r, instructions: e.target.value }
                                                        : r,
                                                ),
                                            )
                                        }
                                        placeholder="Optional instructions"
                                        className="h-7 text-xs flex-1 min-w-[160px]"
                                    />
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* Investigations & Procedures Ordered */}
                    <div className="rounded-lg border p-3 space-y-2.5">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-semibold flex items-center gap-1.5">
                                <FlaskConicalIcon className="size-3.5 text-primary" />
                                Investigations &amp; Procedures Ordered (Billed in Step 6)
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="h-7 text-xs"
                                onClick={addInvestigationLine}
                            >
                                <PlusIcon className="size-3 mr-1" />
                                Order Lab / Procedure
                            </Button>
                        </div>

                        {investigations.map((inv, idx) => (
                            <div
                                key={idx}
                                className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center"
                            >
                                <div className="sm:col-span-2">
                                    <Select
                                        value={inv.item_type}
                                        onValueChange={(val) =>
                                            setInvestigations((prev) =>
                                                prev.map((r, i) =>
                                                    i === idx
                                                        ? {
                                                              ...r,
                                                              item_type: val as OpdInvestigationLine["item_type"],
                                                          }
                                                        : r,
                                                ),
                                            )
                                        }
                                    >
                                        <SelectTrigger className="h-8 text-xs">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="lab">Lab Test</SelectItem>
                                            <SelectItem value="radiology">X-Ray / Scan</SelectItem>
                                            <SelectItem value="procedure">Procedure</SelectItem>
                                            <SelectItem value="injection">Injection</SelectItem>
                                            <SelectItem value="dressing">Dressing</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <Input
                                    className="sm:col-span-4 h-8 text-xs"
                                    placeholder="e.g. CBC, Chest X-Ray, Wound Dressing"
                                    value={inv.name}
                                    onChange={(e) =>
                                        setInvestigations((prev) =>
                                            prev.map((r, i) =>
                                                i === idx ? { ...r, name: e.target.value } : r,
                                            ),
                                        )
                                    }
                                />
                                <Input
                                    className="sm:col-span-3 h-8 text-xs"
                                    placeholder="Instructions (e.g. Fasting)"
                                    value={inv.instructions || ""}
                                    onChange={(e) =>
                                        setInvestigations((prev) =>
                                            prev.map((r, i) =>
                                                i === idx
                                                    ? { ...r, instructions: e.target.value }
                                                    : r,
                                            ),
                                        )
                                    }
                                />
                                <Input
                                    type="number"
                                    min={0}
                                    step={50}
                                    className="sm:col-span-2 h-8 text-xs"
                                    placeholder="Fee (₹)"
                                    value={inv.fee}
                                    onChange={(e) =>
                                        setInvestigations((prev) =>
                                            prev.map((r, i) =>
                                                i === idx
                                                    ? { ...r, fee: Number(e.target.value || 0) }
                                                    : r,
                                            ),
                                        )
                                    }
                                />
                                <div className="sm:col-span-1 flex justify-end">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        onClick={() =>
                                            setInvestigations((prev) =>
                                                prev.filter((_, i) => i !== idx),
                                            )
                                        }
                                    >
                                        <Trash2Icon className="size-3.5 text-destructive" />
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* Advice, Diet, Follow-up Date, Referral, Private Notes */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div className="space-y-1">
                            <Label className="text-xs">Advice &amp; Diet Instructions</Label>
                            <textarea
                                rows={2}
                                value={advice}
                                onChange={(e) => setAdvice(e.target.value)}
                                placeholder="Clinical advice, lifestyle..."
                                className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Diet Instructions</Label>
                            <textarea
                                rows={2}
                                value={diet}
                                onChange={(e) => setDiet(e.target.value)}
                                placeholder="Diet instructions..."
                                className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs flex items-center gap-1">
                                <CalendarIcon className="size-3.5" />
                                Doctor-Recommended Follow-Up Date (Drives Cron Reminder)
                            </Label>
                            <Input
                                type="date"
                                value={followUpDate}
                                onChange={(e) => setFollowUpDate(e.target.value)}
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Referral Note</Label>
                            <Input
                                value={referralNotes}
                                onChange={(e) => setReferralNotes(e.target.value)}
                                placeholder="Specialist referral..."
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Procedures Done (Optional)</Label>
                            <Input
                                value={proceduresDone}
                                onChange={(e) => setProceduresDone(e.target.value)}
                                placeholder="In-room procedures performed..."
                                className="h-8 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label className="text-xs">Medical / Fitness Certificates (Optional)</Label>
                            <Input
                                value={certificatesNotes}
                                onChange={(e) => setCertificatesNotes(e.target.value)}
                                placeholder="Leave / fitness certificate notes..."
                                className="h-8 text-xs"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <Label className="text-xs font-medium text-amber-700 dark:text-amber-400">
                            Doctor Private Notes (Hidden from Receptionist &amp; Patient PDFs)
                        </Label>
                        <textarea
                            rows={2}
                            value={privateNotes}
                            onChange={(e) => setPrivateNotes(e.target.value)}
                            placeholder="Confidential clinical remarks..."
                            className="w-full rounded-md border bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                        />
                    </div>
                </div>

                <DialogFooter className="mt-4 gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={isSaving}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        disabled={isSaving}
                        onClick={() => submitConsultation(false)}
                    >
                        Save Draft
                    </Button>
                    <Button
                        type="button"
                        disabled={isSaving}
                        onClick={() => submitConsultation(true)}
                    >
                        Complete Consultation &amp; Route to Step 6
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
