import * as React from "react";
import { Link, router } from "@inertiajs/react";
import axios from "axios";
import {
    BanIcon,
    BoxesIcon,
    CheckCircle2Icon,
    CreditCardIcon,
    DownloadIcon,
    PillIcon,
    ShieldAlertIcon,
} from "lucide-react";
import { toast } from "sonner";

import Layout from "../layout/Layout";
import api from "@/lib/api";
import { PatientDispenseForm } from "@/components/dispensary/patient-dispense-form";
import { index as inventoryIndex } from "@/actions/App/Http/Controllers/InventoryController";
import {
    receiptPdf,
    recordPayment,
    voidTransaction,
} from "@/actions/App/Http/Controllers/DispensaryController";
import type {
    DispensaryDoctorOption,
    DispenseTransaction,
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";

interface Props {
    items: InventoryItem[];
    doctors: DispensaryDoctorOption[];
    transactions: DispenseTransaction[];
    canSupervise: boolean;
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

function paymentBadge(status: string) {
    if (status === "Paid") {
        return (
            <Badge className="bg-emerald-50 text-emerald-700 border-emerald-200 text-[10px]">
                Paid
            </Badge>
        );
    }
    if (status === "Partially Paid") {
        return (
            <Badge className="bg-amber-50 text-amber-800 border-amber-300 text-[10px]">
                Partially Paid
            </Badge>
        );
    }
    if (status === "Pending") {
        return (
            <Badge className="bg-red-50 text-red-700 border-red-200 text-[10px]">
                Pending
            </Badge>
        );
    }
    return (
        <Badge variant="outline" className="text-[10px]">
            {status}
        </Badge>
    );
}

export default function DispensaryPage({
    items,
    doctors,
    transactions,
    canSupervise,
}: Props) {
    const [isSubmitting, setIsSubmitting] = React.useState(false);

    // Register filter & modals
    const [txFilter, setTxFilter] = React.useState("all");
    const [txSearch, setTxSearch] = React.useState("");

    const [paymentModalTx, setPaymentModalTx] =
        React.useState<DispenseTransaction | null>(null);
    const [settleAmount, setSettleAmount] = React.useState("");
    const [settleMethod, setSettleMethod] = React.useState("Cash");
    const [settleNotes, setSettleNotes] = React.useState("");

    const [voidModalTx, setVoidModalTx] =
        React.useState<DispenseTransaction | null>(null);
    const [voidReason, setVoidReason] = React.useState("");

    const handleRecordPayment = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!paymentModalTx) return;
        setIsSubmitting(true);
        try {
            const res = await api.post(
                recordPayment.url({ id: paymentModalTx.id }),
                {
                    amount: Number(settleAmount || 0),
                    payment_method: settleMethod,
                    notes: settleNotes.trim() || null,
                },
            );
            toast.success(res.data.message || "Payment recorded.");
            setPaymentModalTx(null);
            setSettleNotes("");
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to record payment."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleVoid = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!voidModalTx) return;
        setIsSubmitting(true);
        try {
            const res = await api.post(
                voidTransaction.url({ id: voidModalTx.id }),
                {
                    reason: voidReason,
                },
            );
            toast.success(res.data.message || "Receipt voided.");
            setVoidModalTx(null);
            setVoidReason("");
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to void receipt."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const filteredTransactions = React.useMemo(() => {
        const q = txSearch.trim().toLowerCase();
        return transactions.filter((tx) => {
            if (txFilter === "patient" && tx.type !== "patient_dispense")
                return false;
            if (txFilter === "clinic" && tx.type !== "clinic_use") return false;
            if (
                txFilter === "due" &&
                (tx.status !== "completed" || tx.balance_due <= 0)
            )
                return false;
            if (txFilter === "voided" && tx.status !== "voided") return false;

            if (q !== "") {
                return (
                    tx.receipt_number.toLowerCase().includes(q) ||
                    (tx.patient_name || "").toLowerCase().includes(q) ||
                    (tx.department_or_room || "").toLowerCase().includes(q) ||
                    (tx.dispensed_by_name || "").toLowerCase().includes(q)
                );
            }
            return true;
        });
    }, [transactions, txFilter, txSearch]);

    return (
        <Layout>
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6 max-w-7xl mx-auto w-full">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b pb-5">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2.5">
                            <PillIcon className="size-6 text-primary" />
                            Dispensary Counter &amp; Internal Issue
                        </h1>
                        <p className="text-xs sm:text-sm text-muted-foreground mt-1">
                            Dispense medicines against patient records with separate billing, or issue clinic consumables internally via automatic FEFO batch selection.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            render={
                                <Link
                                    href={inventoryIndex.url()}
                                    className="text-xs inline-flex items-center gap-1.5"
                                />
                            }
                        >
                            <BoxesIcon className="size-3.5" />
                            Back to Stock &amp; Batches
                        </Button>
                    </div>
                </div>

                {/* No Returns Policy Banner */}
                <div className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50/70 dark:bg-amber-950/30 dark:border-amber-800 px-3.5 py-2.5 text-xs text-amber-900 dark:text-amber-200">
                    <ShieldAlertIcon className="size-4 shrink-0 mt-0.5 text-amber-600" />
                    <div>
                        <span className="font-semibold">
                            Strict No-Returns Dispensary Policy:
                        </span>{" "}
                        Medicines cannot be returned once handed to a patient. Only an{" "}
                        <span className="font-medium">
                            Inventory Manager or Administrator
                        </span>{" "}
                        can authorize a clerical void reversal before handoff.
                    </div>
                </div>

                {/* Shared Checkout Form + Live FEFO Preview */}
                <PatientDispenseForm
                    items={items}
                    doctors={doctors}
                    onSuccess={() => router.reload()}
                />

                {/* Dispensary & Internal Issue Register */}
                <Card>
                    <CardHeader className="pb-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <CardTitle className="text-base">
                                    Dispensary Receipts &amp; Clinic Use Register
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    Separate billing records from clinic consultations. Download PDF receipts, collect due balances, or perform supervisor voids.
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    value={txSearch}
                                    onChange={(e) =>
                                        setTxSearch(e.target.value)
                                    }
                                    placeholder="Search receipt #, patient, staff..."
                                    className="w-56 h-8 text-xs"
                                />
                                <Tabs
                                    value={txFilter}
                                    onValueChange={(v) =>
                                        setTxFilter(v || "all")
                                    }
                                >
                                    <TabsList className="h-8">
                                        <TabsTrigger
                                            value="all"
                                            className="text-[11px] px-2.5"
                                        >
                                            All
                                        </TabsTrigger>
                                        <TabsTrigger
                                            value="patient"
                                            className="text-[11px] px-2.5"
                                        >
                                            Patient
                                        </TabsTrigger>
                                        <TabsTrigger
                                            value="clinic"
                                            className="text-[11px] px-2.5"
                                        >
                                            Clinic Use
                                        </TabsTrigger>
                                        <TabsTrigger
                                            value="due"
                                            className="text-[11px] px-2.5"
                                        >
                                            Due
                                        </TabsTrigger>
                                        <TabsTrigger
                                            value="voided"
                                            className="text-[11px] px-2.5"
                                        >
                                            Voided
                                        </TabsTrigger>
                                    </TabsList>
                                </Tabs>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow className="text-xs bg-muted/40">
                                        <TableHead>Receipt #</TableHead>
                                        <TableHead>Type &amp; Date</TableHead>
                                        <TableHead>
                                            Patient / Department
                                        </TableHead>
                                        <TableHead>Items &amp; Batches</TableHead>
                                        <TableHead>Billing</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {filteredTransactions.length === 0 ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={7}
                                                className="text-center py-8 text-xs text-muted-foreground"
                                            >
                                                No dispensary records match your filter.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        filteredTransactions.map((tx) => (
                                            <TableRow
                                                key={tx.id}
                                                className="text-xs"
                                            >
                                                <TableCell className="font-mono font-semibold whitespace-nowrap">
                                                    {tx.receipt_number}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {tx.type ===
                                                        "patient_dispense"
                                                            ? "Patient Dispense"
                                                            : "Clinic Use"}
                                                    </div>
                                                    <div className="text-[10px] text-muted-foreground">
                                                        {tx.created_at} · By{" "}
                                                        {tx.dispensed_by_name}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {tx.patient_name ||
                                                            tx.department_or_room ||
                                                            "Clinic Internal"}
                                                    </div>
                                                    <div className="text-[10px] text-muted-foreground">
                                                        {tx.patient_phone ||
                                                            tx.doctor_name ||
                                                            "—"}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="max-w-xs">
                                                    <div className="space-y-0.5 text-[11px]">
                                                        {tx.items.map((l) => (
                                                            <div key={l.id}>
                                                                {l.item_name}{" "}
                                                                <strong>
                                                                    x
                                                                    {l.qty_base}
                                                                </strong>{" "}
                                                                <span className="text-muted-foreground font-mono">
                                                                    (
                                                                    {
                                                                        l.batch_number
                                                                    }
                                                                    )
                                                                </span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="space-y-0.5">
                                                        <div className="font-semibold tabular-nums">
                                                            ₹
                                                            {tx.total_amount.toFixed(
                                                                2,
                                                            )}
                                                        </div>
                                                        {tx.type ===
                                                            "patient_dispense" &&
                                                            tx.balance_due >
                                                                0 && (
                                                                <div className="text-[10px] text-amber-600 tabular-nums">
                                                                    Due: ₹
                                                                    {tx.balance_due.toFixed(
                                                                        2,
                                                                    )}
                                                                </div>
                                                            )}
                                                        {paymentBadge(
                                                            tx.payment_status,
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    {tx.status === "voided" ? (
                                                        <div className="space-y-0.5">
                                                            <Badge className="bg-red-600 text-white text-[10px]">
                                                                Voided
                                                            </Badge>
                                                            <div className="text-[10px] text-muted-foreground">
                                                                {tx.void_reason}
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        <Badge className="bg-emerald-600 text-white text-[10px] gap-1">
                                                            <CheckCircle2Icon className="size-3" />
                                                            Completed
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 text-[11px]"
                                                            render={
                                                                <a
                                                                    href={receiptPdf.url(
                                                                        {
                                                                            id: tx.id,
                                                                        },
                                                                    )}
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                />
                                                            }
                                                        >
                                                            <DownloadIcon className="size-3 mr-1" />
                                                            PDF
                                                        </Button>

                                                        {tx.status ===
                                                            "completed" &&
                                                            tx.type ===
                                                                "patient_dispense" &&
                                                            tx.balance_due >
                                                                0 && (
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 text-[11px] cursor-pointer"
                                                                    onClick={() => {
                                                                        setPaymentModalTx(
                                                                            tx,
                                                                        );
                                                                        setSettleAmount(
                                                                            String(
                                                                                tx.balance_due,
                                                                            ),
                                                                        );
                                                                    }}
                                                                >
                                                                    <CreditCardIcon className="size-3 mr-1" />
                                                                    Collect
                                                                </Button>
                                                            )}

                                                        {canSupervise &&
                                                            tx.status ===
                                                                "completed" && (
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 text-[11px] text-destructive hover:text-destructive cursor-pointer"
                                                                    onClick={() =>
                                                                        setVoidModalTx(
                                                                            tx,
                                                                        )
                                                                    }
                                                                >
                                                                    <BanIcon className="size-3 mr-1" />
                                                                    Void
                                                                </Button>
                                                            )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>

                {/* Follow-up Payment Settlement Dialog */}
                <Dialog
                    open={Boolean(paymentModalTx)}
                    onOpenChange={(open) => !open && setPaymentModalTx(null)}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>
                                Record Dispensary Payment
                            </DialogTitle>
                            <DialogDescription>
                                Receipt {paymentModalTx?.receipt_number} — Balance Due: ₹
                                {paymentModalTx?.balance_due.toFixed(2)}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            onSubmit={handleRecordPayment}
                            className="space-y-3"
                        >
                            <div className="space-y-1">
                                <Label>Amount Received (₹)</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0.01}
                                    max={paymentModalTx?.balance_due ?? 0}
                                    value={settleAmount}
                                    onChange={(e) =>
                                        setSettleAmount(e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label>Payment Method</Label>
                                <Select
                                    value={settleMethod}
                                    onValueChange={(v) =>
                                        setSettleMethod(v || "Cash")
                                    }
                                >
                                    <SelectTrigger className="w-full h-9">
                                        <SelectValue>
                                            {settleMethod}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Cash">Cash</SelectItem>
                                        <SelectItem value="UPI">UPI</SelectItem>
                                        <SelectItem value="Card">Card</SelectItem>
                                        <SelectItem value="Insurance">
                                            Insurance
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label>Reference / Notes (Optional)</Label>
                                <Input
                                    value={settleNotes}
                                    onChange={(e) =>
                                        setSettleNotes(e.target.value)
                                    }
                                    placeholder="UPI ref or settlement note"
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setPaymentModalTx(null)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={isSubmitting}>
                                    {isSubmitting
                                        ? "Recording..."
                                        : "Record Payment"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Supervisor Clerical Void Dialog */}
                <Dialog
                    open={Boolean(voidModalTx)}
                    onOpenChange={(open) => !open && setVoidModalTx(null)}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>
                                Void Receipt ({voidModalTx?.receipt_number})
                            </DialogTitle>
                            <DialogDescription>
                                Supervisor pre-handoff clerical void only (no patient returns). Restores stock to original batches and writes an immutable void reversal entry.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleVoid} className="space-y-3">
                            <div className="space-y-1">
                                <Label htmlFor="void-reason">
                                    Mandatory Void Reason
                                </Label>
                                <Input
                                    id="void-reason"
                                    value={voidReason}
                                    onChange={(e) =>
                                        setVoidReason(e.target.value)
                                    }
                                    placeholder="e.g. Wrong patient selected before handoff"
                                    minLength={3}
                                    required
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setVoidModalTx(null)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={isSubmitting}
                                >
                                    {isSubmitting
                                        ? "Voiding..."
                                        : "Confirm Clerical Void"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </Layout>
    );
}
