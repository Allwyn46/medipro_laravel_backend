import * as React from "react";
import axios from "axios";
import {
    AlertCircleIcon,
    IndianRupeeIcon,
    PlusIcon,
    SearchIcon,
    SparklesIcon,
    StethoscopeIcon,
    Trash2Icon,
    UserCheckIcon,
} from "lucide-react";
import { toast } from "sonner";

import api from "@/lib/api";
import {
    previewFefo,
    searchPatients,
    store as storeDispense,
} from "@/actions/App/Http/Controllers/DispensaryController";
import type {
    DispensaryDoctorOption,
    DispensaryPatientOption,
    DispenseTransaction,
    FefoPreviewResponse,
    InventoryItem,
} from "@/types/inventory";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";

const DOSAGE_SLOTS = ["Morning", "Afternoon", "Evening"] as const;

export interface PrefillCartLine {
    item_id: number;
    packs: number;
    loose_units: number;
    food_timing?: string | null;
    dosage_slots?: string[];
}

interface CartLineState {
    key: string;
    item_id: string;
    packs: string;
    loose_units: string;
    food_timing: string;
    dosage_slots: string[];
}

interface PatientDispenseFormProps {
    items: InventoryItem[];
    doctors: DispensaryDoctorOption[];
    lockedPatient?: DispensaryPatientOption | null;
    initialDoctorId?: number | null;
    initialCartLines?: PrefillCartLine[];
    prefillSourceReceipt?: string | null;
    previewEndpoint?: string;
    dispenseEndpoint?: string;
    onSuccess?: (transaction: DispenseTransaction) => void;
    compact?: boolean;
}

function getErrorMessage(error: unknown, fallback: string): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as
            | { message?: string; errors?: Record<string, string[]> }
            | undefined;
        if (data?.errors) {
            const first = Object.values(data.errors).flat()[0];
            if (first) return first;
        }
        if (data?.message) return data.message;
    }
    return fallback;
}

function buildCartState(
    items: InventoryItem[],
    initialCartLines?: PrefillCartLine[],
): CartLineState[] {
    if (initialCartLines && initialCartLines.length > 0) {
        return initialCartLines.map((line, index) => ({
            key: `prefill-${line.item_id}-${index}`,
            item_id: String(line.item_id),
            packs: String(line.packs),
            loose_units: String(line.loose_units),
            food_timing: line.food_timing || "",
            dosage_slots: Array.isArray(line.dosage_slots)
                ? line.dosage_slots
                : [],
        }));
    }

    if (items.length > 0) {
        return [
            {
                key: "line-1",
                item_id: String(items[0].id),
                packs: "0",
                loose_units: "1",
                food_timing: "",
                dosage_slots: [],
            },
        ];
    }

    return [];
}

export function PatientDispenseForm({
    items,
    doctors,
    lockedPatient = null,
    initialDoctorId = null,
    initialCartLines,
    prefillSourceReceipt = null,
    previewEndpoint,
    dispenseEndpoint,
    onSuccess,
    compact = false,
}: PatientDispenseFormProps) {
    const isLockedToPatient = Boolean(lockedPatient);
    const [mode, setMode] = React.useState<"patient_dispense" | "clinic_use">(
        "patient_dispense",
    );

    // Patient lookup state (disabled when lockedPatient is provided)
    const [patientQuery, setPatientQuery] = React.useState("");
    const [patientResults, setPatientResults] = React.useState<
        DispensaryPatientOption[]
    >([]);
    const [isSearchingPatients, setIsSearchingPatients] = React.useState(false);
    const [selectedPatient, setSelectedPatient] =
        React.useState<DispensaryPatientOption | null>(lockedPatient);

    React.useEffect(() => {
        if (lockedPatient) {
            setSelectedPatient(lockedPatient);
            setMode("patient_dispense");
        }
    }, [lockedPatient]);

    // Clinic & Payment fields
    const [doctorId, setDoctorId] = React.useState<string>(() =>
        initialDoctorId ? String(initialDoctorId) : "",
    );
    const [departmentOrRoom, setDepartmentOrRoom] = React.useState("");
    const [paymentStatus, setPaymentStatus] = React.useState<
        "Paid" | "Partially Paid" | "Pending"
    >("Paid");
    const [paidAmount, setPaidAmount] = React.useState("");
    const [paymentMethod, setPaymentMethod] = React.useState("Cash");
    const [notes, setNotes] = React.useState("");

    const [cart, setCart] = React.useState<CartLineState[]>(() =>
        buildCartState(items, initialCartLines),
    );

    React.useEffect(() => {
        if (initialDoctorId) {
            setDoctorId(String(initialDoctorId));
        }
    }, [initialDoctorId]);

    const [fefoPreview, setFefoPreview] =
        React.useState<FefoPreviewResponse | null>(null);
    const [isPreviewLoading, setIsPreviewLoading] = React.useState(false);
    const [isSubmitting, setIsSubmitting] = React.useState(false);

    const fetchPatients = React.useCallback(async (q: string) => {
        setIsSearchingPatients(true);
        try {
            const res = await api.get<{ patients: DispensaryPatientOption[] }>(
                searchPatients.url({ query: q ? { q } : undefined }),
            );
            setPatientResults(res.data.patients || []);
        } catch {
            // Silent ignore on debounce search error
        } finally {
            setIsSearchingPatients(false);
        }
    }, []);

    React.useEffect(() => {
        if (isLockedToPatient) return;
        const timer = setTimeout(() => {
            fetchPatients(patientQuery);
        }, 220);
        return () => clearTimeout(timer);
    }, [isLockedToPatient, patientQuery, fetchPatients]);

    // Live FEFO preview whenever cart changes (counter mode only)
    React.useEffect(() => {
        if (isLockedToPatient) return;

        const validLines = cart
            .map((line) => ({
                item_id: Number(line.item_id),
                packs: Math.max(0, Number.parseInt(line.packs || "0", 10) || 0),
                loose_units: Math.max(
                    0,
                    Number.parseInt(line.loose_units || "0", 10) || 0,
                ),
            }))
            .filter((l) => l.item_id > 0 && (l.packs > 0 || l.loose_units > 0));

        if (validLines.length === 0) {
            setFefoPreview(null);
            return;
        }

        const timer = setTimeout(async () => {
            setIsPreviewLoading(true);
            try {
                const res = await api.post<FefoPreviewResponse>(
                    previewEndpoint || previewFefo.url(),
                    { items: validLines },
                );
                setFefoPreview(res.data);
            } catch {
                setFefoPreview(null);
            } finally {
                setIsPreviewLoading(false);
            }
        }, 200);

        return () => clearTimeout(timer);
    }, [cart, isLockedToPatient, previewEndpoint]);

    const addCartLine = () => {
        const nextItem = items[0];
        if (!nextItem) return;
        setCart((prev) => [
            ...prev,
            {
                key: `line-${Date.now()}-${Math.random()}`,
                item_id: String(nextItem.id),
                packs: "0",
                loose_units: "1",
                food_timing: "",
                dosage_slots: [],
            },
        ]);
    };

    const removeCartLine = (key: string) => {
        setCart((prev) => prev.filter((l) => l.key !== key));
    };

    const updateCartLine = (
        key: string,
        field: "item_id" | "packs" | "loose_units" | "food_timing",
        value: string,
    ) => {
        setCart((prev) =>
            prev.map((l) => (l.key === key ? { ...l, [field]: value } : l)),
        );
    };

    const toggleCartSlot = (key: string, slot: string) => {
        setCart((prev) =>
            prev.map((l) => {
                if (l.key !== key) return l;
                const exists = l.dosage_slots.includes(slot);
                const nextSlots = exists
                    ? l.dosage_slots.filter((s) => s !== slot)
                    : DOSAGE_SLOTS.filter(
                          (s) => s === slot || l.dosage_slots.includes(s),
                      );
                return { ...l, dosage_slots: nextSlots };
            }),
        );
    };

    const activePatient = lockedPatient || selectedPatient;

    const handleSubmitDispense = async (e: React.FormEvent) => {
        e.preventDefault();

        const isPatientMode = isLockedToPatient || mode === "patient_dispense";
        // shortcut: doctor modal maps No. of Days directly into loose_units (packs = 0) without changing backend schema
        const payloadItems = cart
            .map((line) => ({
                item_id: Number(line.item_id),
                packs: isLockedToPatient
                    ? 0
                    : Math.max(0, Number.parseInt(line.packs || "0", 10) || 0),
                loose_units: Math.max(
                    0,
                    Number.parseInt(line.loose_units || "0", 10) || 0,
                ),
                ...(isPatientMode
                    ? {
                          food_timing: line.food_timing || null,
                          dosage_slots: line.dosage_slots,
                      }
                    : {}),
            }))
            .filter((l) => l.item_id > 0 && (l.packs > 0 || l.loose_units > 0));

        if (payloadItems.length === 0) {
            toast.error("Please add at least one item with quantity > 0.");
            return;
        }

        if (mode === "patient_dispense" && !activePatient) {
            toast.error(
                "Please select a patient record before dispensing medicines.",
            );
            return;
        }

        setIsSubmitting(true);
        try {
            const payload: Record<string, unknown> = {
                type: isLockedToPatient ? "patient_dispense" : mode,
                lead_id: activePatient?.id ?? null,
                doctor_id: doctorId ? Number(doctorId) : null,
                department_or_room:
                    !isLockedToPatient && mode === "clinic_use"
                        ? departmentOrRoom || null
                        : null,
                notes: notes.trim() || null,
                items: payloadItems,
            };

            if (isLockedToPatient) {
                payload.payment_status = "Pending";
            } else if (mode === "patient_dispense") {
                payload.payment_status = paymentStatus;
                payload.payment_method = paymentMethod;
                if (paymentStatus === "Partially Paid") {
                    payload.paid_amount = Number(paidAmount || 0);
                }
            }

            const res = await api.post<{
                message: string;
                transaction: DispenseTransaction;
            }>(dispenseEndpoint || storeDispense.url(), payload);

            toast.success(res.data.message || "Dispensary record logged.");
            setNotes("");
            setPaidAmount("");
            setDepartmentOrRoom("");
            if (!isLockedToPatient && items.length > 0) {
                setCart([
                    {
                        key: `line-${Date.now()}`,
                        item_id: String(items[0].id),
                        packs: "0",
                        loose_units: "1",
                        food_timing: "",
                        dosage_slots: [],
                    },
                ]);
            }
            onSuccess?.(res.data.transaction);
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to process dispense."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const itemById = React.useMemo(() => {
        const map = new Map<number, InventoryItem>();
        items.forEach((it) => map.set(it.id, it));
        return map;
    }, [items]);

    return (
        <div
            className={`grid grid-cols-1 lg:grid-cols-3 ${compact ? "gap-4" : "gap-6"}`}
        >
            <Card className={isLockedToPatient ? "lg:col-span-3" : "lg:col-span-2"}>
                <CardHeader className="pb-4">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <CardTitle className="text-base">
                                {isLockedToPatient
                                    ? "Prescription Details"
                                    : "New Issue / Dispense Entry"}
                            </CardTitle>
                            <CardDescription className="text-xs">
                                {isLockedToPatient
                                    ? "Select medicines, number of days, food timing, and dosage schedule."
                                    : "Choose Patient Dispense (separate medicine bill) or Clinic Use (zero charge)."}
                            </CardDescription>
                        </div>
                        {!isLockedToPatient && (
                            <Tabs
                                value={mode}
                                onValueChange={(v) =>
                                    setMode(
                                        v === "clinic_use"
                                            ? "clinic_use"
                                            : "patient_dispense",
                                    )
                                }
                            >
                                <TabsList className="h-8">
                                    <TabsTrigger
                                        value="patient_dispense"
                                        className="text-xs px-3"
                                    >
                                        Patient Dispense
                                    </TabsTrigger>
                                    <TabsTrigger
                                        value="clinic_use"
                                        className="text-xs px-3"
                                    >
                                        Clinic Use (₹0)
                                    </TabsTrigger>
                                </TabsList>
                            </Tabs>
                        )}
                    </div>
                </CardHeader>

                <CardContent>
                    <form onSubmit={handleSubmitDispense} className="space-y-4">
                        {/* Patient Identity Selector (Locked when opened from Single Lead page) */}
                        <div className="space-y-2 rounded-lg border p-3.5 bg-muted/20">
                            <div className="flex items-center justify-between">
                                <Label className="text-xs font-semibold flex items-center gap-1.5">
                                    <UserCheckIcon className="size-3.5 text-primary" />
                                    {isLockedToPatient
                                        ? "Patient Record"
                                        : mode === "patient_dispense"
                                          ? "Patient Record (Required)"
                                          : "Patient Attribution (Optional for Clinic Use)"}
                                </Label>
                                {!isLockedToPatient && activePatient && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-6 text-[11px] cursor-pointer"
                                        onClick={() => setSelectedPatient(null)}
                                    >
                                        Change Patient
                                    </Button>
                                )}
                            </div>

                            {activePatient ? (
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-background px-3 py-2 text-xs">
                                    <div>
                                        <div className="font-semibold">
                                            {activePatient.name}{" "}
                                            <span className="text-muted-foreground font-normal">
                                                (#{activePatient.id})
                                            </span>
                                        </div>
                                        <div className="text-[11px] text-muted-foreground">
                                            {activePatient.phone || "No phone"}{" "}
                                            ·{" "}
                                            {activePatient.service || "General"}
                                            {activePatient.doctor
                                                ? ` · ${activePatient.doctor}`
                                                : ""}
                                        </div>
                                    </div>
                                    {!isLockedToPatient && (
                                        <Badge className="bg-emerald-600 text-white text-[10px]">
                                            Selected
                                        </Badge>
                                    )}
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    <div className="relative">
                                        <SearchIcon className="size-3.5 text-muted-foreground absolute left-2.5 top-2.5" />
                                        <Input
                                            value={patientQuery}
                                            onChange={(e) =>
                                                setPatientQuery(e.target.value)
                                            }
                                            placeholder="Search patient by name, phone, or ID..."
                                            className="pl-8 h-8 text-xs bg-background"
                                        />
                                    </div>
                                    <div className="max-h-36 overflow-y-auto rounded-md border bg-background divide-y">
                                        {isSearchingPatients ? (
                                            <div className="p-2 text-[11px] text-muted-foreground">
                                                Searching patients...
                                            </div>
                                        ) : patientResults.length === 0 ? (
                                            <div className="p-2 text-[11px] text-muted-foreground">
                                                No matching patients found.
                                            </div>
                                        ) : (
                                            patientResults.map((p) => (
                                                <button
                                                    key={p.id}
                                                    type="button"
                                                    onClick={() =>
                                                        setSelectedPatient(p)
                                                    }
                                                    className="w-full text-left px-3 py-1.5 hover:bg-muted/50 flex items-center justify-between text-xs cursor-pointer"
                                                >
                                                    <div>
                                                        <span className="font-medium">
                                                            {p.name}
                                                        </span>
                                                        <span className="text-muted-foreground ml-1.5 text-[11px]">
                                                            {p.phone || ""}
                                                        </span>
                                                    </div>
                                                    <span className="text-[10px] text-muted-foreground">
                                                        {p.doctor ||
                                                            p.service ||
                                                            `ID #${p.id}`}
                                                    </span>
                                                </button>
                                            ))
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>

                        {prefillSourceReceipt && (
                            <div className="flex items-center gap-2 rounded-md border border-blue-200 bg-blue-50/70 dark:bg-blue-950/30 dark:border-blue-800 px-3 py-2 text-[11px] text-blue-800 dark:text-blue-200">
                                <SparklesIcon className="size-3.5 shrink-0 text-blue-600" />
                                <span>
                                    Previously prescribed / dispensed medicines pre-filled from{" "}
                                    <strong className="font-mono">
                                        {prefillSourceReceipt}
                                    </strong>
                                    . Review or adjust quantities before confirming.
                                </span>
                            </div>
                        )}

                        {/* Doctor & Notes */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs flex items-center gap-1">
                                    <StethoscopeIcon className="size-3.5 text-muted-foreground" />
                                    Prescribing / Requesting Doctor
                                </Label>
                                <Select
                                    value={doctorId || "none"}
                                    onValueChange={(v) =>
                                        setDoctorId(v === "none" ? "" : v || "")
                                    }
                                >
                                    <SelectTrigger className="w-full h-9 text-xs">
                                        <SelectValue>
                                            {doctors.find(
                                                (d) =>
                                                    String(d.id) === doctorId,
                                            )?.name || "Optional / None"}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Optional / None
                                        </SelectItem>
                                        {doctors.map((d) => (
                                            <SelectItem
                                                key={d.id}
                                                value={String(d.id)}
                                            >
                                                {d.name}
                                                {d.room ? ` (${d.room})` : ""}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {!isLockedToPatient && mode === "clinic_use" ? (
                                <div className="space-y-1">
                                    <Label
                                        htmlFor="dept-room"
                                        className="text-xs"
                                    >
                                        Department / Procedure Room
                                    </Label>
                                    <Input
                                        id="dept-room"
                                        value={departmentOrRoom}
                                        onChange={(e) =>
                                            setDepartmentOrRoom(e.target.value)
                                        }
                                        placeholder="e.g. OT-1, Dental Suite 2"
                                        className="h-9 text-xs"
                                    />
                                </div>
                            ) : (
                                <div className="space-y-1">
                                    <Label
                                        htmlFor="dispense-notes"
                                        className="text-xs"
                                    >
                                        Dosage / Counter Notes
                                    </Label>
                                    <Input
                                        id="dispense-notes"
                                        value={notes}
                                        onChange={(e) =>
                                            setNotes(e.target.value)
                                        }
                                        placeholder="Optional pharmacist note"
                                        className="h-9 text-xs"
                                    />
                                </div>
                            )}
                        </div>

                        {/* Medicine / Consumable Cart Lines */}
                        <div className="space-y-2.5">
                            <div className="flex items-center justify-between">
                                <Label className="text-xs font-semibold">
                                    {isLockedToPatient
                                        ? "Prescribed Medicines"
                                        : "Items to Dispense"}
                                </Label>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addCartLine}
                                    disabled={items.length === 0}
                                    className="h-7 text-xs cursor-pointer"
                                >
                                    <PlusIcon className="size-3 mr-1" />
                                    {isLockedToPatient
                                        ? "Add Medicine"
                                        : "Add Item Line"}
                                </Button>
                            </div>

                            {items.length === 0 ? (
                                <div className="rounded-md border p-4 text-xs text-muted-foreground">
                                    No active inventory items found. Ask an inventory manager to add catalog items and receive batches first.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {cart.map((line) => {
                                        const item = itemById.get(
                                            Number(line.item_id),
                                        );
                                        return (
                                            <div
                                                key={line.key}
                                                className="grid grid-cols-12 gap-2 items-end rounded-md border p-2.5 bg-background"
                                            >
                                                <div
                                                    className={
                                                        isLockedToPatient
                                                            ? "col-span-12 sm:col-span-7 space-y-1"
                                                            : "col-span-12 sm:col-span-5 space-y-1"
                                                    }
                                                >
                                                    <Label className="text-[11px] text-muted-foreground">
                                                        Item (Available:{" "}
                                                        {item?.formatted_available ||
                                                            "0"}
                                                        )
                                                    </Label>
                                                    <Select
                                                        value={line.item_id}
                                                        onValueChange={(v) =>
                                                            updateCartLine(
                                                                line.key,
                                                                "item_id",
                                                                v || "",
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger className="w-full h-8 text-xs">
                                                            <SelectValue>
                                                                {item
                                                                    ? `${item.name} (₹${item.selling_price_base.toFixed(2)})`
                                                                    : "Select item"}
                                                            </SelectValue>
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {items.map((it) => (
                                                                <SelectItem
                                                                    key={it.id}
                                                                    value={String(
                                                                        it.id,
                                                                    )}
                                                                >
                                                                    {it.name} ·{" "}
                                                                    {
                                                                        it.formatted_available
                                                                    }{" "}
                                                                    (₹
                                                                    {it.selling_price_base.toFixed(
                                                                        2,
                                                                    )}
                                                                    )
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                {!isLockedToPatient && (
                                                    <div className="col-span-5 sm:col-span-3 space-y-1">
                                                        <Label className="text-[11px] text-muted-foreground">
                                                            Packs (
                                                            {item?.pack_unit_name ||
                                                                `x${item?.units_per_pack ?? 1}`}
                                                            )
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            value={line.packs}
                                                            onChange={(e) =>
                                                                updateCartLine(
                                                                    line.key,
                                                                    "packs",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="h-8 text-xs"
                                                        />
                                                    </div>
                                                )}
                                                <div
                                                    className={
                                                        isLockedToPatient
                                                            ? "col-span-10 sm:col-span-4 space-y-1"
                                                            : "col-span-5 sm:col-span-3 space-y-1"
                                                    }
                                                >
                                                    <Label className="text-[11px] text-muted-foreground">
                                                        {isLockedToPatient
                                                            ? "No. of Days"
                                                            : `Loose ${item?.base_unit_name || "Units"}`}
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        min={isLockedToPatient ? 1 : 0}
                                                        value={line.loose_units}
                                                        onChange={(e) =>
                                                            updateCartLine(
                                                                line.key,
                                                                "loose_units",
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-8 text-xs"
                                                    />
                                                </div>
                                                <div className="col-span-2 sm:col-span-1 flex justify-end">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            removeCartLine(
                                                                line.key,
                                                            )
                                                        }
                                                        disabled={
                                                            cart.length <= 1
                                                        }
                                                        className="h-8 w-8 p-0 text-muted-foreground hover:text-destructive cursor-pointer"
                                                    >
                                                        <Trash2Icon className="size-3.5" />
                                                    </Button>
                                                </div>

                                                {(isLockedToPatient ||
                                                    mode ===
                                                        "patient_dispense") && (
                                                    <div className="col-span-12 pt-2 mt-0.5 border-t grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                                                        <div className="space-y-1">
                                                            <Label className="text-[11px] text-muted-foreground">
                                                                Food Timing
                                                            </Label>
                                                            <Select
                                                                value={
                                                                    line.food_timing ||
                                                                    "none"
                                                                }
                                                                onValueChange={(
                                                                    v,
                                                                ) =>
                                                                    updateCartLine(
                                                                        line.key,
                                                                        "food_timing",
                                                                        v ===
                                                                            "none"
                                                                            ? ""
                                                                            : v ||
                                                                                  "",
                                                                    )
                                                                }
                                                            >
                                                                <SelectTrigger className="w-full h-8 text-xs">
                                                                    <SelectValue>
                                                                        {line.food_timing ||
                                                                            "Before / After Food"}
                                                                    </SelectValue>
                                                                </SelectTrigger>
                                                                <SelectContent>
                                                                    <SelectItem value="none">
                                                                        Any / Not specified
                                                                    </SelectItem>
                                                                    <SelectItem value="Before Food">
                                                                        Before Food
                                                                    </SelectItem>
                                                                    <SelectItem value="After Food">
                                                                        After Food
                                                                    </SelectItem>
                                                                </SelectContent>
                                                            </Select>
                                                        </div>

                                                        <div className="space-y-1">
                                                            <Label className="text-[11px] text-muted-foreground">
                                                                Schedule (Multi-select)
                                                            </Label>
                                                            <div
                                                                className="flex flex-wrap gap-1.5"
                                                                role="group"
                                                                aria-label="Dosage time slots"
                                                            >
                                                                {DOSAGE_SLOTS.map(
                                                                    (slot) => {
                                                                        const selected =
                                                                            line.dosage_slots.includes(
                                                                                slot,
                                                                            );
                                                                        return (
                                                                            <Button
                                                                                key={
                                                                                    slot
                                                                                }
                                                                                type="button"
                                                                                size="sm"
                                                                                variant={
                                                                                    selected
                                                                                        ? "default"
                                                                                        : "outline"
                                                                                }
                                                                                aria-pressed={
                                                                                    selected
                                                                                }
                                                                                onClick={() =>
                                                                                    toggleCartSlot(
                                                                                        line.key,
                                                                                        slot,
                                                                                    )
                                                                                }
                                                                                className="h-7 px-2.5 text-[11px] cursor-pointer"
                                                                            >
                                                                                {
                                                                                    slot
                                                                                }
                                                                            </Button>
                                                                        );
                                                                    },
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>

                        {/* Separate Dispensary Payment Controls (Counter Mode Only) */}
                        {!isLockedToPatient && mode === "patient_dispense" && (
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-lg border p-3.5 bg-muted/20">
                                <div className="space-y-1">
                                    <Label className="text-xs font-semibold flex items-center gap-1">
                                        <IndianRupeeIcon className="size-3.5" />
                                        Dispensary Payment Status
                                    </Label>
                                    <Select
                                        value={paymentStatus}
                                        onValueChange={(v) =>
                                            setPaymentStatus(
                                                (v as
                                                    | "Paid"
                                                    | "Partially Paid"
                                                    | "Pending") || "Paid",
                                            )
                                        }
                                    >
                                        <SelectTrigger className="w-full h-9 text-xs bg-background">
                                            <SelectValue>
                                                {paymentStatus}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Paid">
                                                Paid
                                            </SelectItem>
                                            <SelectItem value="Partially Paid">
                                                Partially Paid
                                            </SelectItem>
                                            <SelectItem value="Pending">
                                                Pending
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                {paymentStatus === "Partially Paid" && (
                                    <div className="space-y-1">
                                        <Label className="text-xs">
                                            Amount Collected Now (₹)
                                        </Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min={0.01}
                                            value={paidAmount}
                                            onChange={(e) =>
                                                setPaidAmount(e.target.value)
                                            }
                                            placeholder="e.g. 100"
                                            className="h-9 text-xs bg-background"
                                            required
                                        />
                                    </div>
                                )}

                                <div className="space-y-1">
                                    <Label className="text-xs">
                                        Payment Method
                                    </Label>
                                    <Select
                                        value={paymentMethod}
                                        onValueChange={(v) =>
                                            setPaymentMethod(v || "Cash")
                                        }
                                    >
                                        <SelectTrigger className="w-full h-9 text-xs bg-background">
                                            <SelectValue>
                                                {paymentMethod}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="Cash">
                                                Cash
                                            </SelectItem>
                                            <SelectItem value="UPI">
                                                UPI
                                            </SelectItem>
                                            <SelectItem value="Card">
                                                Card
                                            </SelectItem>
                                            <SelectItem value="Insurance">
                                                Insurance
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                        )}

                        {!isLockedToPatient && mode === "clinic_use" && (
                            <div className="space-y-1">
                                <Label
                                    htmlFor="clinic-notes"
                                    className="text-xs"
                                >
                                    Internal Usage Notes
                                </Label>
                                <Input
                                    id="clinic-notes"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder="Procedure / dressing / ward issue notes"
                                    className="h-9 text-xs"
                                />
                            </div>
                        )}

                        <div className="flex justify-end">
                            <Button
                                type="submit"
                                disabled={
                                    isSubmitting ||
                                    items.length === 0 ||
                                    (!isLockedToPatient &&
                                        fefoPreview !== null &&
                                        !fefoPreview.sufficient)
                                }
                                className="cursor-pointer"
                            >
                                {isSubmitting
                                    ? "Saving..."
                                    : isLockedToPatient
                                      ? "Save Prescription"
                                      : mode === "patient_dispense"
                                        ? "Confirm Patient Dispense & Issue Receipt"
                                        : "Log Clinic Use Issue (₹0.00)"}
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {/* Live FEFO Allocation Preview (Counter Mode Only) */}
            {!isLockedToPatient && (
                <Card className="h-fit">
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">
                        Live FEFO Batch Allocation
                    </CardTitle>
                    <CardDescription className="text-xs">
                        Automatically selects non-expired, non-quarantined batches expiring soonest.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {isPreviewLoading ? (
                        <div className="text-xs text-muted-foreground py-4">
                            Calculating FEFO batch splits...
                        </div>
                    ) : !fefoPreview || fefoPreview.lines.length === 0 ? (
                        <div className="text-xs text-muted-foreground py-4">
                            Add quantities to inspect batch allocations and subtotal.
                        </div>
                    ) : (
                        <>
                            <div className="space-y-3">
                                {fefoPreview.lines.map((line) => (
                                    <div
                                        key={line.item_id}
                                        className="rounded-md border p-2.5 text-xs space-y-1.5"
                                    >
                                        <div className="flex items-center justify-between font-semibold">
                                            <span>{line.item_name}</span>
                                            <span className="tabular-nums">
                                                {!isLockedToPatient &&
                                                mode === "clinic_use"
                                                    ? "₹0.00"
                                                    : `₹${line.line_total.toFixed(2)}`}
                                            </span>
                                        </div>
                                        <div className="text-[11px] text-muted-foreground flex items-center justify-between">
                                            <span>
                                                Req: {line.requested_base} base
                                            </span>
                                            <span>
                                                Avail: {line.available_base}
                                            </span>
                                        </div>
                                        {!line.sufficient && (
                                            <div className="text-[11px] text-red-600 font-medium flex items-center gap-1">
                                                <AlertCircleIcon className="size-3" />
                                                Insufficient unexpired stock
                                            </div>
                                        )}
                                        <div className="space-y-1 pt-1 border-t">
                                            {line.allocations.map((alloc) => (
                                                <div
                                                    key={alloc.batch_id}
                                                    className="flex items-center justify-between text-[11px]"
                                                >
                                                    <span className="font-mono">
                                                        {alloc.batch_number}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {alloc.expiry_date ||
                                                            "No Exp"}{" "}
                                                        ·{" "}
                                                        <strong className="text-foreground">
                                                            x{alloc.take_base}
                                                        </strong>
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="rounded-lg bg-muted/50 p-3 flex items-center justify-between">
                                <span className="text-xs font-medium">
                                    {isLockedToPatient ||
                                    mode === "patient_dispense"
                                        ? "Separate Dispensary Total"
                                        : "Clinic Use Patient Charge"}
                                </span>
                                <span className="text-lg font-bold tabular-nums">
                                    ₹
                                    {isLockedToPatient ||
                                    mode === "patient_dispense"
                                        ? fefoPreview.total_amount.toFixed(2)
                                        : "0.00"}
                                </span>
                            </div>
                        </>
                    )}
                </CardContent>
            </Card>
            )}
        </div>
    );
}
