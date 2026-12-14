import * as React from "react";
import axios from "axios";
import {
    AlertCircleIcon,
    IndianRupeeIcon,
    PillIcon,
    PlusIcon,
    SearchIcon,
    Trash2Icon,
    UserCheckIcon,
} from "lucide-react";
import { toast } from "sonner";

import api from "@/lib/api";
import {
    dispenseForPatient,
    patientPrescriptions,
    previewFefo,
    searchPatients,
} from "@/actions/App/Http/Controllers/DispensaryController";
import type {
    DispensaryPatientOption,
    DispenseTransaction,
    FefoPreviewResponse,
} from "@/types/inventory";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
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

interface PrescribedItemOption {
    item_id: number;
    sku: string;
    name: string;
    category: string;
    base_unit_name: string;
    pack_unit_name: string | null;
    units_per_pack: number;
    selling_price_base: number;
    available_base: number;
    formatted_available: string;
    prescribed_qty_base: number;
    food_timing: string | null;
    dosage_slots: string[];
    in_latest: boolean;
}

interface PatientRxPayload {
    lead_id: number;
    source_receipt: string | null;
    source_status: string | null;
    prescription_id: number | null;
    doctor_name: string | null;
    prescribed_items: PrescribedItemOption[];
}

interface CartRow {
    key: string;
    item_id: string;
    packs: string;
    loose_units: string;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSuccess: (transaction: DispenseTransaction) => void;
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

export function PrescribedDispenseDialog({
    open,
    onOpenChange,
    onSuccess,
}: Props) {
    const [patientQuery, setPatientQuery] = React.useState("");
    const [patients, setPatients] = React.useState<DispensaryPatientOption[]>(
        [],
    );
    const [isSearchingPatients, setIsSearchingPatients] = React.useState(false);
    const [selectedPatient, setSelectedPatient] =
        React.useState<DispensaryPatientOption | null>(null);

    const [isLoadingRx, setIsLoadingRx] = React.useState(false);
    const [rxPayload, setRxPayload] = React.useState<PatientRxPayload | null>(
        null,
    );
    const [cart, setCart] = React.useState<CartRow[]>([]);

    const [paymentMethod, setPaymentMethod] = React.useState("Cash");
    const [notes, setNotes] = React.useState("");

    const [fefoPreview, setFefoPreview] =
        React.useState<FefoPreviewResponse | null>(null);
    const [isPreviewLoading, setIsPreviewLoading] = React.useState(false);
    const [isSubmitting, setIsSubmitting] = React.useState(false);

    // Reset state whenever dialog closes cleanly
    React.useEffect(() => {
        if (!open) {
            setPatientQuery("");
            setSelectedPatient(null);
            setRxPayload(null);
            setCart([]);
            setFefoPreview(null);
            setNotes("");
        }
    }, [open]);

    // Debounced patient search
    React.useEffect(() => {
        if (!open || selectedPatient) return;
        const timer = setTimeout(async () => {
            setIsSearchingPatients(true);
            try {
                const res = await api.get<{
                    patients: DispensaryPatientOption[];
                }>(
                    searchPatients.url({
                        query: patientQuery.trim()
                            ? { q: patientQuery.trim() }
                            : undefined,
                    }),
                );
                setPatients(res.data.patients || []);
            } catch {
                // ignore search transient error
            } finally {
                setIsSearchingPatients(false);
            }
        }, 200);
        return () => clearTimeout(timer);
    }, [open, selectedPatient, patientQuery]);

    const handleSelectPatient = async (patient: DispensaryPatientOption) => {
        setSelectedPatient(patient);
        setIsLoadingRx(true);
        setRxPayload(null);
        setCart([]);
        setFefoPreview(null);

        try {
            const res = await api.get<PatientRxPayload>(
                patientPrescriptions.url({ id: patient.id }),
            );
            const data = res.data;
            setRxPayload(data);

            const prefillRows = data.prescribed_items
                .filter((it) => it.in_latest || data.prescribed_items.length > 0)
                .map((it, idx) => ({
                    key: `rx-${it.item_id}-${idx}`,
                    item_id: String(it.item_id),
                    packs: "0",
                    loose_units: String(Math.max(1, it.prescribed_qty_base)),
                }));
            setCart(prefillRows);
        } catch (err) {
            toast.error(
                getErrorMessage(
                    err,
                    "Failed to load patient prescribed medicines.",
                ),
            );
        } finally {
            setIsLoadingRx(false);
        }
    };

    // Live FEFO preview for current prescribed cart
    React.useEffect(() => {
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

        if (!selectedPatient || validLines.length === 0) {
            setFefoPreview(null);
            return;
        }

        const timer = setTimeout(async () => {
            setIsPreviewLoading(true);
            try {
                const res = await api.post<FefoPreviewResponse>(
                    previewFefo.url(),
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
    }, [cart, selectedPatient]);

    const prescribedOptions = rxPayload?.prescribed_items || [];
    const itemById = React.useMemo(() => {
        const map = new Map<number, PrescribedItemOption>();
        prescribedOptions.forEach((it) => map.set(it.item_id, it));
        return map;
    }, [prescribedOptions]);

    const addPrescribedLine = () => {
        if (prescribedOptions.length === 0) return;
        const first = prescribedOptions[0];
        setCart((prev) => [
            ...prev,
            {
                key: `rx-${Date.now()}-${Math.random()}`,
                item_id: String(first.item_id),
                packs: "0",
                loose_units: String(Math.max(1, first.prescribed_qty_base)),
            },
        ]);
    };

    const removeLine = (key: string) => {
        setCart((prev) => prev.filter((r) => r.key !== key));
    };

    const updateLine = (key: string, field: keyof CartRow, value: string) => {
        setCart((prev) =>
            prev.map((r) => (r.key === key ? { ...r, [field]: value } : r)),
        );
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedPatient) {
            toast.error("Select a patient first.");
            return;
        }

        const payloadItems = cart
            .map((line) => ({
                item_id: Number(line.item_id),
                packs: Math.max(0, Number.parseInt(line.packs || "0", 10) || 0),
                loose_units: Math.max(
                    0,
                    Number.parseInt(line.loose_units || "0", 10) || 0,
                ),
            }))
            .filter((l) => l.item_id > 0 && (l.packs > 0 || l.loose_units > 0));

        if (payloadItems.length === 0) {
            toast.error("Enter a valid quantity (> 0) for at least one prescribed medicine.");
            return;
        }

        setIsSubmitting(true);
        try {
            const payload: Record<string, unknown> = {
                prescription_id: rxPayload?.prescription_id ?? null,
                payment_status: "Paid",
                payment_method: paymentMethod,
                notes: notes.trim() || null,
                items: payloadItems,
            };

            const res = await api.post<{
                message: string;
                transaction: DispenseTransaction;
            }>(
                dispenseForPatient.url({ id: selectedPatient.id }),
                payload,
            );

            toast.success(res.data.message || "Prescribed medicine dispensed.");
            onOpenChange(false);
            onSuccess(res.data.transaction);
        } catch (err) {
            toast.error(
                getErrorMessage(err, "Failed to dispense prescribed medicine."),
            );
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-4xl max-h-[90vh] overflow-y-auto p-5 sm:p-6">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-base">
                        <PillIcon className="size-4 text-primary" />
                        Dispense Medicine (Prescribed Only)
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        Search and choose a patient to auto-fetch their doctor-prescribed medicines, enter quantities, and issue a dispensary receipt.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4">
                    {/* Patient Search & Select Field */}
                    <div className="space-y-2 rounded-lg border p-3.5 bg-muted/20">
                        <div className="flex items-center justify-between">
                            <Label className="text-xs font-semibold flex items-center gap-1.5">
                                <UserCheckIcon className="size-3.5 text-primary" />
                                Select Patient
                            </Label>
                            {selectedPatient && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-6 text-[11px] cursor-pointer"
                                    onClick={() => {
                                        setSelectedPatient(null);
                                        setRxPayload(null);
                                        setCart([]);
                                        setFefoPreview(null);
                                    }}
                                >
                                    Change Patient
                                </Button>
                            )}
                        </div>

                        {selectedPatient ? (
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-background px-3 py-2 text-xs">
                                <div>
                                    <div className="font-semibold">
                                        {selectedPatient.name}{" "}
                                        <span className="text-muted-foreground font-normal">
                                            (#{selectedPatient.id})
                                        </span>
                                    </div>
                                    <div className="text-[11px] text-muted-foreground">
                                        {selectedPatient.phone || "No phone"} ·{" "}
                                        {selectedPatient.service || "General"}
                                        {rxPayload?.doctor_name ||
                                        selectedPatient.doctor
                                            ? ` · Dr. ${rxPayload?.doctor_name || selectedPatient.doctor}`
                                            : ""}
                                    </div>
                                </div>
                                {rxPayload?.source_receipt && (
                                    <Badge variant="outline" className="text-[10px] font-mono">
                                        Rx: {rxPayload.source_receipt}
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
                                        autoFocus
                                    />
                                </div>
                                <div className="max-h-44 overflow-y-auto rounded-md border bg-background divide-y">
                                    {isSearchingPatients ? (
                                        <div className="p-2.5 text-[11px] text-muted-foreground">
                                            Searching patients...
                                        </div>
                                    ) : patients.length === 0 ? (
                                        <div className="p-2.5 text-[11px] text-muted-foreground">
                                            No matching patients found.
                                        </div>
                                    ) : (
                                        patients.map((p) => (
                                            <button
                                                key={p.id}
                                                type="button"
                                                onClick={() =>
                                                    handleSelectPatient(p)
                                                }
                                                className="w-full text-left px-3 py-2 hover:bg-muted/50 flex items-center justify-between text-xs cursor-pointer"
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

                    {/* Auto-Fetched Prescribed Medicines Section */}
                    {selectedPatient && (
                        <>
                            {isLoadingRx ? (
                                <div className="rounded-md border p-4 text-xs text-muted-foreground">
                                    Loading prescribed medicines for {selectedPatient.name}...
                                </div>
                            ) : prescribedOptions.length === 0 ? (
                                <div className="rounded-md border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-900 flex items-center gap-2">
                                    <AlertCircleIcon className="size-4 shrink-0 text-amber-600" />
                                    <span>
                                        No prescribed medicines found for{" "}
                                        <strong>{selectedPatient.name}</strong>. Only doctor-prescribed medicines can be dispensed.
                                    </span>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                                    <div className="lg:col-span-2 space-y-4">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <Label className="text-xs font-semibold">
                                                    Prescribed Medicines &amp; Quantity
                                                </Label>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={addPrescribedLine}
                                                    className="h-7 text-xs cursor-pointer"
                                                >
                                                    <PlusIcon className="size-3 mr-1" />
                                                    Add Prescribed Item
                                                </Button>
                                            </div>

                                            <div className="space-y-2">
                                                {cart.map((line) => {
                                                    const med = itemById.get(
                                                        Number(line.item_id),
                                                    );
                                                    return (
                                                        <div
                                                            key={line.key}
                                                            className="grid grid-cols-12 gap-2 items-end rounded-md border p-2.5 bg-background"
                                                        >
                                                            <div className="col-span-12 sm:col-span-5 space-y-1">
                                                                <Label className="text-[11px] text-muted-foreground">
                                                                    Prescribed Medicine (Avail:{" "}
                                                                    {med?.formatted_available ||
                                                                        "0"}
                                                                    )
                                                                </Label>
                                                                <Select
                                                                    value={
                                                                        line.item_id
                                                                    }
                                                                    onValueChange={(
                                                                        v,
                                                                    ) =>
                                                                        updateLine(
                                                                            line.key,
                                                                            "item_id",
                                                                            v ||
                                                                                "",
                                                                        )
                                                                    }
                                                                >
                                                                    <SelectTrigger className="w-full h-8 text-xs">
                                                                        <SelectValue>
                                                                            {med
                                                                                ? `${med.name} (₹${med.selling_price_base.toFixed(2)})`
                                                                                : "Select prescribed medicine"}
                                                                        </SelectValue>
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        {prescribedOptions.map(
                                                                            (
                                                                                opt,
                                                                            ) => (
                                                                                <SelectItem
                                                                                    key={
                                                                                        opt.item_id
                                                                                    }
                                                                                    value={String(
                                                                                        opt.item_id,
                                                                                    )}
                                                                                >
                                                                                    {
                                                                                        opt.name
                                                                                    }{" "}
                                                                                    ·{" "}
                                                                                    {
                                                                                        opt.formatted_available
                                                                                    }{" "}
                                                                                    (₹
                                                                                    {opt.selling_price_base.toFixed(
                                                                                        2,
                                                                                    )}
                                                                                    )
                                                                                </SelectItem>
                                                                            ),
                                                                        )}
                                                                    </SelectContent>
                                                                </Select>
                                                            </div>

                                                            <div className="col-span-5 sm:col-span-3 space-y-1">
                                                                <Label className="text-[11px] text-muted-foreground">
                                                                    Packs (
                                                                    {med?.pack_unit_name ||
                                                                        `x${med?.units_per_pack ?? 1}`}
                                                                    )
                                                                </Label>
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={
                                                                        line.packs
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateLine(
                                                                            line.key,
                                                                            "packs",
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    className="h-8 text-xs"
                                                                />
                                                            </div>

                                                            <div className="col-span-5 sm:col-span-3 space-y-1">
                                                                <Label className="text-[11px] text-muted-foreground">
                                                                    Qty (
                                                                    {med?.base_unit_name ||
                                                                        "Units"}
                                                                    )
                                                                </Label>
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={
                                                                        line.loose_units
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateLine(
                                                                            line.key,
                                                                            "loose_units",
                                                                            e
                                                                                .target
                                                                                .value,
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
                                                                        removeLine(
                                                                            line.key,
                                                                        )
                                                                    }
                                                                    disabled={
                                                                        cart.length <=
                                                                        1
                                                                    }
                                                                    className="h-8 w-8 p-0 text-muted-foreground hover:text-destructive cursor-pointer"
                                                                >
                                                                    <Trash2Icon className="size-3.5" />
                                                                </Button>
                                                            </div>

                                                            {med &&
                                                                (med.dosage_slots
                                                                    .length >
                                                                    0 ||
                                                                    med.food_timing ||
                                                                    med.prescribed_qty_base >
                                                                        0) && (
                                                                    <div className="col-span-12 pt-1.5 border-t text-[11px] text-muted-foreground flex flex-wrap gap-2">
                                                                        <span>
                                                                            Prescribed:{" "}
                                                                            <strong className="text-foreground">
                                                                                x
                                                                                {
                                                                                    med.prescribed_qty_base
                                                                                }{" "}
                                                                                {
                                                                                    med.base_unit_name
                                                                                }
                                                                            </strong>
                                                                        </span>
                                                                        {med
                                                                            .dosage_slots
                                                                            .length >
                                                                            0 && (
                                                                            <span className="text-primary font-medium">
                                                                                ·{" "}
                                                                                {med.dosage_slots.join(
                                                                                    ", ",
                                                                                )}
                                                                            </span>
                                                                        )}
                                                                        {med.food_timing && (
                                                                            <span className="text-primary font-medium">
                                                                                ·{" "}
                                                                                {
                                                                                    med.food_timing
                                                                                }
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>

                                        {/* Payment Controls */}
                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-lg border p-3 bg-muted/20">
                                            <div className="space-y-1">
                                                <Label className="text-xs font-semibold flex items-center gap-1">
                                                    <IndianRupeeIcon className="size-3.5" />
                                                    Full Bill Settlement
                                                </Label>
                                                <Input
                                                    value="Paid (Full Amount Required)"
                                                    readOnly
                                                    className="h-9 text-xs bg-muted/40"
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <Label className="text-xs">
                                                    Payment Method
                                                </Label>
                                                <Select
                                                    value={paymentMethod}
                                                    onValueChange={(v) =>
                                                        setPaymentMethod(
                                                            v || "Cash",
                                                        )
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

                                        <div className="space-y-1">
                                            <Label className="text-xs">
                                                Counter Notes (Optional)
                                            </Label>
                                            <Input
                                                value={notes}
                                                onChange={(e) =>
                                                    setNotes(e.target.value)
                                                }
                                                placeholder="Optional pharmacist note"
                                                className="h-9 text-xs"
                                            />
                                        </div>
                                    </div>

                                    {/* Live FEFO Allocation Preview */}
                                    <div className="rounded-lg border p-3.5 space-y-3 h-fit bg-card">
                                        <div className="text-xs font-semibold">
                                            FEFO Batch Allocation
                                        </div>
                                        {isPreviewLoading ? (
                                            <div className="text-xs text-muted-foreground">
                                                Calculating FEFO...
                                            </div>
                                        ) : !fefoPreview ||
                                          fefoPreview.lines.length === 0 ? (
                                            <div className="text-xs text-muted-foreground">
                                                Enter quantities to preview batches &amp; total.
                                            </div>
                                        ) : (
                                            <>
                                                <div className="space-y-2">
                                                    {fefoPreview.lines.map(
                                                        (line) => (
                                                            <div
                                                                key={
                                                                    line.item_id
                                                                }
                                                                className="rounded border p-2 text-xs space-y-1"
                                                            >
                                                                <div className="flex items-center justify-between font-semibold">
                                                                    <span>
                                                                        {
                                                                            line.item_name
                                                                        }
                                                                    </span>
                                                                    <span className="tabular-nums">
                                                                        ₹
                                                                        {line.line_total.toFixed(
                                                                            2,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                                {!line.sufficient && (
                                                                    <div className="text-[11px] text-red-600 font-medium">
                                                                        Insufficient stock (Avail:{" "}
                                                                        {
                                                                            line.available_base
                                                                        }
                                                                        )
                                                                    </div>
                                                                )}
                                                                {line.allocations.map(
                                                                    (alloc) => (
                                                                        <div
                                                                            key={
                                                                                alloc.batch_id
                                                                            }
                                                                            className="flex justify-between text-[11px] text-muted-foreground"
                                                                        >
                                                                            <span className="font-mono">
                                                                                {
                                                                                    alloc.batch_number
                                                                                }
                                                                            </span>
                                                                            <span>
                                                                                x
                                                                                {
                                                                                    alloc.take_base
                                                                                }
                                                                            </span>
                                                                        </div>
                                                                    ),
                                                                )}
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                                <div className="rounded bg-muted/50 p-2.5 flex items-center justify-between">
                                                    <span className="text-xs font-medium">
                                                        Total
                                                    </span>
                                                    <span className="text-base font-bold tabular-nums">
                                                        ₹
                                                        {fefoPreview.total_amount.toFixed(
                                                            2,
                                                        )}
                                                    </span>
                                                </div>
                                            </>
                                        )}
                                    </div>
                                </div>
                            )}
                        </>
                    )}

                    <div className="flex justify-end gap-2 pt-2 border-t">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                isSubmitting ||
                                !selectedPatient ||
                                prescribedOptions.length === 0 ||
                                (fefoPreview !== null && !fefoPreview.sufficient)
                            }
                            className="cursor-pointer"
                        >
                            {isSubmitting
                                ? "Dispensing..."
                                : "Confirm Dispense & Issue Receipt"}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
