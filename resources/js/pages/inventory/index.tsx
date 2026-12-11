import * as React from "react";
import { Link, router } from "@inertiajs/react";
import axios from "axios";
import {
    AlertTriangleIcon,
    BoxesIcon,
    CalendarClockIcon,
    ChevronDownIcon,
    ChevronRightIcon,
    ClipboardListIcon,
    Edit3Icon,
    PackagePlusIcon,
    PillIcon,
    PlusIcon,
    ShieldAlertIcon,
    Trash2Icon,
    UsersIcon,
} from "lucide-react";
import { toast } from "sonner";

import Layout from "../layout/Layout";
import api from "@/lib/api";
import {
    approveRemovalRequest,
    rejectRemovalRequest,
    storeBatch,
    storeItem,
    updateItem,
    writeOffBatch,
} from "@/actions/App/Http/Controllers/InventoryController";
import { index as dispensaryIndex } from "@/actions/App/Http/Controllers/DispensaryController";
import type {
    InventoryBatch,
    InventoryExpiryStatus,
    InventoryItem,
    StaffOversightRow,
    StockMovement,
    StockRemovalRequest,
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";

interface Props {
    items: InventoryItem[];
    movements: StockMovement[];
    staffOversight: StaffOversightRow[];
    removalRequests: StockRemovalRequest[];
    canSupervise: boolean;
    isAdmin: boolean;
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

function expiryBadge(status: InventoryExpiryStatus) {
    switch (status) {
        case "quarantined":
            return (
                <Badge className="bg-slate-700 text-white text-[10px]">
                    Quarantined
                </Badge>
            );
        case "expired":
            return (
                <Badge className="bg-red-600 text-white text-[10px]">
                    Expired
                </Badge>
            );
        case "expiring_30":
            return (
                <Badge className="bg-amber-600 text-white text-[10px]">
                    ≤ 30 Days
                </Badge>
            );
        case "expiring_90":
            return (
                <Badge className="bg-yellow-100 text-yellow-800 border-yellow-300 text-[10px]">
                    ≤ 90 Days
                </Badge>
            );
        case "no_expiry":
            return (
                <Badge variant="outline" className="text-[10px]">
                    No Expiry
                </Badge>
            );
        default:
            return (
                <Badge className="bg-emerald-50 text-emerald-700 border-emerald-200 text-[10px]">
                    Good
                </Badge>
            );
    }
}

function movementBadge(type: string) {
    switch (type) {
        case "intake":
            return (
                <Badge className="bg-emerald-50 text-emerald-700 border-emerald-200 text-[10px]">
                    Intake
                </Badge>
            );
        case "patient_dispense":
            return (
                <Badge className="bg-blue-50 text-blue-700 border-blue-200 text-[10px]">
                    Patient Dispense
                </Badge>
            );
        case "clinic_use":
            return (
                <Badge className="bg-purple-50 text-purple-700 border-purple-200 text-[10px]">
                    Clinic Use
                </Badge>
            );
        case "write_off":
            return (
                <Badge className="bg-red-50 text-red-700 border-red-200 text-[10px]">
                    Write-Off
                </Badge>
            );
        case "void_reversal":
            return (
                <Badge className="bg-amber-50 text-amber-800 border-amber-300 text-[10px]">
                    Void Reversal
                </Badge>
            );
        default:
            return (
                <Badge variant="outline" className="text-[10px]">
                    {type}
                </Badge>
            );
    }
}

export default function InventoryPage({
    items,
    movements,
    staffOversight,
    removalRequests = [],
    canSupervise,
    isAdmin,
}: Props) {
    const [search, setSearch] = React.useState("");
    const [categoryFilter, setCategoryFilter] = React.useState<string>("all");
    const [alertsOnly, setAlertsOnly] = React.useState(false);
    const [expandedIds, setExpandedIds] = React.useState<Record<number, boolean>>(
        () => {
            const firstFew: Record<number, boolean> = {};
            items.slice(0, 3).forEach((it) => {
                firstFew[it.id] = true;
            });
            return firstFew;
        },
    );

    const [isSaving, setIsSaving] = React.useState(false);

    // Add Item state
    const [isAddItemOpen, setIsAddItemOpen] = React.useState(false);
    const [sku, setSku] = React.useState("");
    const [name, setName] = React.useState("");
    const [category, setCategory] = React.useState<"medicine" | "consumable">(
        "medicine",
    );
    const [baseUnit, setBaseUnit] = React.useState("Tablet");
    const [packUnit, setPackUnit] = React.useState("Box");
    const [unitsPerPack, setUnitsPerPack] = React.useState("10");
    const [sellingPrice, setSellingPrice] = React.useState("15");
    const [reorderLevel, setReorderLevel] = React.useState("20");

    // Edit Item state
    const [editingItem, setEditingItem] = React.useState<InventoryItem | null>(
        null,
    );
    const [editName, setEditName] = React.useState("");
    const [editCategory, setEditCategory] = React.useState<
        "medicine" | "consumable"
    >("medicine");
    const [editBaseUnit, setEditBaseUnit] = React.useState("");
    const [editPackUnit, setEditPackUnit] = React.useState("");
    const [editUnitsPerPack, setEditUnitsPerPack] = React.useState("1");
    const [editPrice, setEditPrice] = React.useState("0");
    const [editReorder, setEditReorder] = React.useState("0");
    const [editActive, setEditActive] = React.useState(true);

    // Receive Batch state
    const [isBatchOpen, setIsBatchOpen] = React.useState(false);
    const [batchItemId, setBatchItemId] = React.useState<string>("");
    const [batchNumber, setBatchNumber] = React.useState("");
    const [expiryDate, setExpiryDate] = React.useState("");
    const [batchPacks, setBatchPacks] = React.useState("1");
    const [batchLoose, setBatchLoose] = React.useState("0");
    const [unitCostBase, setUnitCostBase] = React.useState("0");
    const [supplierName, setSupplierName] = React.useState("");
    const [invoiceRef, setInvoiceRef] = React.useState("");

    // Write-off / Quarantine state
    const [writeOffTarget, setWriteOffTarget] = React.useState<{
        item: InventoryItem;
        batch: InventoryBatch;
    } | null>(null);
    const [writeOffQty, setWriteOffQty] = React.useState("0");
    const [writeOffReason, setWriteOffReason] = React.useState("");
    const [writeOffQuarantine, setWriteOffQuarantine] = React.useState(false);

    const toggleExpand = (id: number) => {
        setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    const selectedBatchItem = React.useMemo(
        () => items.find((i) => String(i.id) === batchItemId) || null,
        [items, batchItemId],
    );

    const calculatedIntakeBase = React.useMemo(() => {
        if (!selectedBatchItem) return 0;
        const p = Math.max(0, Number.parseInt(batchPacks || "0", 10) || 0);
        const l = Math.max(0, Number.parseInt(batchLoose || "0", 10) || 0);
        return p * selectedBatchItem.units_per_pack + l;
    }, [selectedBatchItem, batchPacks, batchLoose]);

    const filteredItems = React.useMemo(() => {
        const q = search.trim().toLowerCase();
        return items.filter((item) => {
            if (categoryFilter !== "all" && item.category !== categoryFilter) {
                return false;
            }
            if (
                alertsOnly &&
                !item.is_low_stock &&
                (item.expiring_soon_base ?? 0) === 0 &&
                (item.expired_base ?? 0) === 0
            ) {
                return false;
            }
            if (q !== "") {
                const batchMatch = (item.batches || []).some((b) =>
                    b.batch_number.toLowerCase().includes(q),
                );
                return (
                    item.name.toLowerCase().includes(q) ||
                    item.sku.toLowerCase().includes(q) ||
                    batchMatch
                );
            }
            return true;
        });
    }, [items, search, categoryFilter, alertsOnly]);

    const lowStockCount = items.filter((i) => i.is_low_stock).length;
    const expiringSoonUnits = items.reduce(
        (sum, i) => sum + (i.expiring_soon_base ?? 0),
        0,
    );
    const expiredUnits = items.reduce(
        (sum, i) => sum + (i.expired_base ?? 0),
        0,
    );
    const quarantinedUnits = items.reduce(
        (sum, i) => sum + (i.quarantined_base ?? 0),
        0,
    );

    const openEditModal = (item: InventoryItem) => {
        setEditingItem(item);
        setEditName(item.name);
        setEditCategory(item.category);
        setEditBaseUnit(item.base_unit_name);
        setEditPackUnit(item.pack_unit_name || "");
        setEditUnitsPerPack(String(item.units_per_pack));
        setEditPrice(String(item.selling_price_base));
        setEditReorder(String(item.reorder_level_base ?? 0));
        setEditActive(item.is_active !== false);
    };

    const openReceiveBatchModal = (item?: InventoryItem) => {
        const defaultId = item?.id || items[0]?.id;
        setBatchItemId(defaultId ? String(defaultId) : "");
        setBatchNumber("");
        setExpiryDate("");
        setBatchPacks("1");
        setBatchLoose("0");
        setUnitCostBase("0");
        setSupplierName("");
        setInvoiceRef("");
        setIsBatchOpen(true);
    };

    const openWriteOffModal = (item: InventoryItem, batch: InventoryBatch) => {
        setWriteOffTarget({ item, batch });
        setWriteOffQty(String(batch.qty_remaining_base));
        setWriteOffReason(
            batch.expiry_status === "expired" ? "Expired stock disposal" : "",
        );
        setWriteOffQuarantine(batch.is_quarantined);
    };

    const handleAddItem = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        try {
            const res = await api.post(storeItem.url(), {
                sku,
                name,
                category,
                base_unit_name: baseUnit,
                pack_unit_name: packUnit.trim() || null,
                units_per_pack: Number(unitsPerPack),
                selling_price_base: Number(sellingPrice),
                reorder_level_base: Number(reorderLevel),
            });
            toast.success(res.data.message || "Catalog item created.");
            setIsAddItemOpen(false);
            setSku("");
            setName("");
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to create inventory item."));
        } finally {
            setIsSaving(false);
        }
    };

    const handleUpdateItem = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingItem) return;
        setIsSaving(true);
        try {
            const res = await api.patch(
                updateItem.url({ id: editingItem.id }),
                {
                    name: editName,
                    category: editCategory,
                    base_unit_name: editBaseUnit,
                    pack_unit_name: editPackUnit.trim() || null,
                    units_per_pack: Number(editUnitsPerPack),
                    selling_price_base: Number(editPrice),
                    reorder_level_base: Number(editReorder),
                    is_active: editActive,
                },
            );
            toast.success(res.data.message || "Catalog item updated.");
            setEditingItem(null);
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to update inventory item."));
        } finally {
            setIsSaving(false);
        }
    };

    const handleReceiveBatch = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!batchItemId) {
            toast.error("Please select an item.");
            return;
        }
        setIsSaving(true);
        try {
            const res = await api.post(storeBatch.url(), {
                item_id: Number(batchItemId),
                batch_number: batchNumber,
                expiry_date: expiryDate || null,
                packs: Number(batchPacks || 0),
                loose_units: Number(batchLoose || 0),
                unit_cost_base: Number(unitCostBase || 0),
                supplier_name: supplierName || null,
                invoice_ref: invoiceRef || null,
            });
            toast.success(res.data.message || "Stock batch received.");
            setIsBatchOpen(false);
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to receive stock batch."));
        } finally {
            setIsSaving(false);
        }
    };

    const handleWriteOff = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!writeOffTarget) return;
        setIsSaving(true);
        try {
            const res = await api.post(
                writeOffBatch.url({ id: writeOffTarget.batch.id }),
                {
                    qty_base: Number(writeOffQty || 0),
                    reason: writeOffReason,
                    quarantine: writeOffQuarantine,
                },
            );
            toast.success(res.data.message || "Batch write-off recorded.");
            setWriteOffTarget(null);
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to record batch write-off."));
        } finally {
            setIsSaving(false);
        }
    };

    const handleApproveRemoval = async (id: number) => {
        setIsSaving(true);
        try {
            const res = await api.post(approveRemovalRequest.url({ id }));
            toast.success(res.data.message || "Removal request approved.");
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to approve removal request."));
        } finally {
            setIsSaving(false);
        }
    };

    const handleRejectRemoval = async (id: number) => {
        setIsSaving(true);
        try {
            const res = await api.post(rejectRemovalRequest.url({ id }));
            toast.success(res.data.message || "Removal request rejected.");
            router.reload();
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to reject removal request."));
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <Layout>
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6 w-full">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b pb-5">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2.5">
                            <BoxesIcon className="size-6 text-primary" />
                            Inventory &amp; Batch Control
                        </h1>
                        <p className="text-xs sm:text-sm text-muted-foreground mt-1">
                            FEFO (First-Expire-First-Out) stock tracking, pack-to-unit intake conversion, and ledger audit.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {isAdmin && (
                            <Button
                                variant="outline"
                                render={
                                    <Link
                                        href={dispensaryIndex.url()}
                                        className="text-xs inline-flex items-center gap-1.5"
                                    />
                                }
                            >
                                <PillIcon className="size-3.5" />
                                Open Dispensary Counter
                            </Button>
                        )}
                        {canSupervise && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => openReceiveBatchModal()}
                                    disabled={items.length === 0}
                                    className="text-xs cursor-pointer"
                                >
                                    <PackagePlusIcon className="size-3.5 mr-1" />
                                    Receive Batch
                                </Button>
                                <Button
                                    onClick={() => setIsAddItemOpen(true)}
                                    className="bg-primary text-primary-foreground text-xs cursor-pointer"
                                >
                                    <PlusIcon className="size-3.5 mr-1" />
                                    Add Catalog Item
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {/* KPI Strip */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs">
                                Catalog Items
                            </CardDescription>
                            <CardTitle className="text-2xl font-bold">
                                {items.length}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-[11px] text-muted-foreground">
                            Medicines &amp; consumables tracked in base units
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs flex items-center gap-1">
                                <AlertTriangleIcon className="size-3.5 text-amber-500" />
                                Low Stock SKUs
                            </CardDescription>
                            <CardTitle className="text-2xl font-bold text-amber-600">
                                {lowStockCount}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-[11px] text-muted-foreground">
                            At or below configured reorder threshold
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs flex items-center gap-1">
                                <CalendarClockIcon className="size-3.5 text-orange-500" />
                                Expiring ≤ 90 Days
                            </CardDescription>
                            <CardTitle className="text-2xl font-bold">
                                {expiringSoonUnits}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-[11px] text-muted-foreground">
                            Units prioritized automatically by FEFO
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs flex items-center gap-1">
                                <ShieldAlertIcon className="size-3.5 text-red-500" />
                                Expired / Quarantined
                            </CardDescription>
                            <CardTitle className="text-2xl font-bold text-red-600">
                                {expiredUnits + quarantinedUnits}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-[11px] text-muted-foreground">
                            Blocked from dispensing ({expiredUnits} expired,{" "}
                            {quarantinedUnits} quarantined)
                        </CardContent>
                    </Card>
                </div>

                {/* Main Workspace Tabs */}
                <Tabs defaultValue="catalog" className="flex flex-col gap-4">
                    <TabsList className="w-fit">
                        <TabsTrigger value="catalog" className="text-xs gap-1.5">
                            <BoxesIcon className="size-3.5" />
                            Catalog &amp; Batches
                        </TabsTrigger>
                        {canSupervise && (
                            <TabsTrigger value="ledger" className="text-xs gap-1.5">
                                <ClipboardListIcon className="size-3.5" />
                                Stock Ledger ({movements.length})
                            </TabsTrigger>
                        )}
                        {canSupervise && (
                            <TabsTrigger
                                value="oversight"
                                className="text-xs gap-1.5"
                            >
                                <UsersIcon className="size-3.5" />
                                Staff Oversight ({staffOversight.length})
                            </TabsTrigger>
                        )}
                        {canSupervise && (
                            <TabsTrigger
                                value="removals"
                                className="text-xs gap-1.5"
                            >
                                <ShieldAlertIcon className="size-3.5" />
                                Removal Approvals (
                                {
                                    removalRequests.filter(
                                        (r) => r.status === "pending",
                                    ).length
                                }
                                )
                            </TabsTrigger>
                        )}
                    </TabsList>

                    {/* Catalog & Batch View */}
                    <TabsContent value="catalog" className="mt-0 space-y-4">
                        <Card>
                            <CardHeader className="pb-4">
                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="text-base">
                                            Active Stock &amp; FEFO Batch Breakdown
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Expand any row to inspect batch numbers, expiry dates, and supplier invoices.
                                        </CardDescription>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input
                                            value={search}
                                            onChange={(e) =>
                                                setSearch(e.target.value)
                                            }
                                            placeholder="Search SKU, medicine, batch..."
                                            className="w-56 h-8 text-xs"
                                        />
                                        <Select
                                            value={categoryFilter}
                                            onValueChange={(v) =>
                                                setCategoryFilter(v || "all")
                                            }
                                        >
                                            <SelectTrigger className="w-36 h-8 text-xs">
                                                <SelectValue>
                                                    {categoryFilter === "medicine"
                                                        ? "Medicines"
                                                        : categoryFilter ===
                                                            "consumable"
                                                          ? "Consumables"
                                                          : "All Categories"}
                                                </SelectValue>
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    All Categories
                                                </SelectItem>
                                                <SelectItem value="medicine">
                                                    Medicines
                                                </SelectItem>
                                                <SelectItem value="consumable">
                                                    Consumables
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                alertsOnly ? "default" : "outline"
                                            }
                                            onClick={() =>
                                                setAlertsOnly((prev) => !prev)
                                            }
                                            className="h-8 text-xs cursor-pointer"
                                        >
                                            Alerts Only
                                        </Button>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="text-xs bg-muted/40">
                                                <TableHead className="w-8" />
                                                <TableHead>Item &amp; SKU</TableHead>
                                                <TableHead>Category</TableHead>
                                                <TableHead>Unit Config</TableHead>
                                                <TableHead>Available Stock</TableHead>
                                                <TableHead>Sell Price</TableHead>
                                                <TableHead>Alerts</TableHead>
                                                {canSupervise && (
                                                    <TableHead className="text-right">
                                                        Supervisor Actions
                                                    </TableHead>
                                                )}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {filteredItems.length === 0 ? (
                                                <TableRow>
                                                    <TableCell
                                                        colSpan={
                                                            canSupervise ? 8 : 7
                                                        }
                                                        className="text-center py-10 text-xs text-muted-foreground"
                                                    >
                                                        No inventory items match your filter.
                                                    </TableCell>
                                                </TableRow>
                                            ) : (
                                                filteredItems.map((item) => {
                                                    const isOpen =
                                                        Boolean(
                                                            expandedIds[item.id],
                                                        );
                                                    const batches =
                                                        item.batches || [];

                                                    return (
                                                        <React.Fragment
                                                            key={item.id}
                                                        >
                                                            <TableRow
                                                                className="text-xs hover:bg-muted/30 cursor-pointer"
                                                                onClick={() =>
                                                                    toggleExpand(
                                                                        item.id,
                                                                    )
                                                                }
                                                            >
                                                                <TableCell>
                                                                    {isOpen ? (
                                                                        <ChevronDownIcon className="size-4 text-muted-foreground" />
                                                                    ) : (
                                                                        <ChevronRightIcon className="size-4 text-muted-foreground" />
                                                                    )}
                                                                </TableCell>
                                                                <TableCell>
                                                                    <div className="flex flex-col">
                                                                        <span className="font-semibold text-foreground">
                                                                            {
                                                                                item.name
                                                                            }
                                                                        </span>
                                                                        <span className="font-mono text-[10px] text-muted-foreground">
                                                                            {
                                                                                item.sku
                                                                            }
                                                                            {item.is_active ===
                                                                                false &&
                                                                                " · Inactive"}
                                                                        </span>
                                                                    </div>
                                                                </TableCell>
                                                                <TableCell>
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="text-[10px] capitalize"
                                                                    >
                                                                        {
                                                                            item.category
                                                                        }
                                                                    </Badge>
                                                                </TableCell>
                                                                <TableCell className="text-[11px] text-muted-foreground">
                                                                    {item.pack_unit_name
                                                                        ? `1 ${item.pack_unit_name} = ${item.units_per_pack} ${item.base_unit_name}`
                                                                        : `${item.base_unit_name} only`}
                                                                </TableCell>
                                                                <TableCell>
                                                                    <div className="flex flex-col">
                                                                        <span className="font-semibold">
                                                                            {
                                                                                item.formatted_available
                                                                            }
                                                                        </span>
                                                                        <span className="text-[10px] text-muted-foreground">
                                                                            {
                                                                                item.available_base
                                                                            }{" "}
                                                                            base ·
                                                                            Min{" "}
                                                                            {item.reorder_level_base ??
                                                                                0}
                                                                        </span>
                                                                    </div>
                                                                </TableCell>
                                                                <TableCell className="font-medium tabular-nums">
                                                                    ₹
                                                                    {item.selling_price_base.toFixed(
                                                                        2,
                                                                    )}
                                                                    <span className="text-[10px] text-muted-foreground">
                                                                        /
                                                                        {
                                                                            item.base_unit_name
                                                                        }
                                                                    </span>
                                                                </TableCell>
                                                                <TableCell>
                                                                    <div className="flex flex-wrap gap-1">
                                                                        {item.is_low_stock && (
                                                                            <Badge className="bg-amber-100 text-amber-800 border-amber-300 text-[10px]">
                                                                                Low
                                                                                Stock
                                                                            </Badge>
                                                                        )}
                                                                        {(item.expiring_soon_base ??
                                                                            0) >
                                                                            0 && (
                                                                            <Badge className="bg-orange-100 text-orange-800 border-orange-300 text-[10px]">
                                                                                {
                                                                                    item.expiring_soon_base
                                                                                }{" "}
                                                                                expiring
                                                                            </Badge>
                                                                        )}
                                                                        {(item.expired_base ??
                                                                            0) >
                                                                            0 && (
                                                                            <Badge className="bg-red-100 text-red-800 border-red-300 text-[10px]">
                                                                                {
                                                                                    item.expired_base
                                                                                }{" "}
                                                                                expired
                                                                            </Badge>
                                                                        )}
                                                                        {!item.is_low_stock &&
                                                                            (item.expiring_soon_base ??
                                                                                0) ===
                                                                                0 &&
                                                                            (item.expired_base ??
                                                                                0) ===
                                                                                0 && (
                                                                                <span className="text-[11px] text-emerald-600">
                                                                                    Healthy
                                                                                </span>
                                                                            )}
                                                                    </div>
                                                                </TableCell>
                                                                {canSupervise && (
                                                                    <TableCell
                                                                        className="text-right"
                                                                        onClick={(
                                                                            e,
                                                                        ) =>
                                                                            e.stopPropagation()
                                                                        }
                                                                    >
                                                                        <div className="flex items-center justify-end gap-1.5">
                                                                            <Button
                                                                                size="sm"
                                                                                variant="outline"
                                                                                className="h-7 text-[11px] cursor-pointer"
                                                                                onClick={() =>
                                                                                    openReceiveBatchModal(
                                                                                        item,
                                                                                    )
                                                                                }
                                                                            >
                                                                                + Batch
                                                                            </Button>
                                                                            <Button
                                                                                size="sm"
                                                                                variant="ghost"
                                                                                className="h-7 text-[11px] cursor-pointer"
                                                                                onClick={() =>
                                                                                    openEditModal(
                                                                                        item,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <Edit3Icon className="size-3" />
                                                                            </Button>
                                                                        </div>
                                                                    </TableCell>
                                                                )}
                                                            </TableRow>

                                                            {isOpen && (
                                                                <TableRow className="bg-muted/20">
                                                                    <TableCell
                                                                        colSpan={
                                                                            canSupervise
                                                                                ? 8
                                                                                : 7
                                                                        }
                                                                        className="p-3"
                                                                    >
                                                                        {batches.length ===
                                                                        0 ? (
                                                                            <div className="text-xs text-muted-foreground px-2 py-2">
                                                                                No batches received yet.
                                                                            </div>
                                                                        ) : (
                                                                            <div className="rounded-md border bg-background overflow-x-auto">
                                                                                <Table>
                                                                                    <TableHeader>
                                                                                        <TableRow className="text-[11px] bg-muted/40">
                                                                                            <TableHead>
                                                                                                Batch #
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                Expiry Date
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                FEFO Status
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                Remaining
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                Cost / Unit
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                Supplier / Invoice
                                                                                            </TableHead>
                                                                                            <TableHead>
                                                                                                Received
                                                                                            </TableHead>
                                                                                            {canSupervise && (
                                                                                                <TableHead className="text-right">
                                                                                                    Write-Off
                                                                                                </TableHead>
                                                                                            )}
                                                                                        </TableRow>
                                                                                    </TableHeader>
                                                                                    <TableBody>
                                                                                        {batches.map(
                                                                                            (
                                                                                                b,
                                                                                            ) => (
                                                                                                <TableRow
                                                                                                    key={
                                                                                                        b.id
                                                                                                    }
                                                                                                    className="text-[11px]"
                                                                                                >
                                                                                                    <TableCell className="font-mono font-medium">
                                                                                                        {
                                                                                                            b.batch_number
                                                                                                        }
                                                                                                    </TableCell>
                                                                                                    <TableCell>
                                                                                                        {b.expiry_date ||
                                                                                                            "No Expiry"}
                                                                                                    </TableCell>
                                                                                                    <TableCell>
                                                                                                        {expiryBadge(
                                                                                                            b.expiry_status,
                                                                                                        )}
                                                                                                    </TableCell>
                                                                                                    <TableCell>
                                                                                                        <span className="font-semibold">
                                                                                                            {
                                                                                                                b.formatted_remaining
                                                                                                            }
                                                                                                        </span>
                                                                                                        <span className="text-muted-foreground ml-1">
                                                                                                            (
                                                                                                            {
                                                                                                                b.qty_remaining_base
                                                                                                            }
                                                                                                            /
                                                                                                            {
                                                                                                                b.qty_received_base
                                                                                                            }
                                                                                                            )
                                                                                                        </span>
                                                                                                    </TableCell>
                                                                                                    <TableCell className="tabular-nums">
                                                                                                        ₹
                                                                                                        {b.unit_cost_base.toFixed(
                                                                                                            2,
                                                                                                        )}
                                                                                                    </TableCell>
                                                                                                    <TableCell className="text-muted-foreground">
                                                                                                        {b.supplier_name ||
                                                                                                            "—"}
                                                                                                        {b.invoice_ref
                                                                                                            ? ` · ${b.invoice_ref}`
                                                                                                            : ""}
                                                                                                    </TableCell>
                                                                                                    <TableCell className="text-muted-foreground">
                                                                                                        {b.received_by_name}{" "}
                                                                                                        ·{" "}
                                                                                                        {
                                                                                                            b.received_at
                                                                                                        }
                                                                                                    </TableCell>
                                                                                                    {canSupervise && (
                                                                                                        <TableCell className="text-right">
                                                                                                            {(b.qty_remaining_base >
                                                                                                                0 ||
                                                                                                                !b.is_quarantined) && (
                                                                                                                <Button
                                                                                                                    size="sm"
                                                                                                                    variant="ghost"
                                                                                                                    className="h-6 text-[11px] text-destructive hover:text-destructive cursor-pointer"
                                                                                                                    onClick={() =>
                                                                                                                        openWriteOffModal(
                                                                                                                            item,
                                                                                                                            b,
                                                                                                                        )
                                                                                                                    }
                                                                                                                >
                                                                                                                    <Trash2Icon className="size-3 mr-1" />
                                                                                                                    Write-Off
                                                                                                                </Button>
                                                                                                            )}
                                                                                                        </TableCell>
                                                                                                    )}
                                                                                                </TableRow>
                                                                                            ),
                                                                                        )}
                                                                                    </TableBody>
                                                                                </Table>
                                                                            </div>
                                                                        )}
                                                                    </TableCell>
                                                                </TableRow>
                                                            )}
                                                        </React.Fragment>
                                                    );
                                                })
                                            )}
                                        </TableBody>
                                    </Table>
                                </div>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    {/* Immutable Stock Ledger (Supervisor Only) */}
                    {canSupervise && (
                        <TabsContent value="ledger" className="mt-0">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Immutable Stock Movement Ledger
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Append-only audit trail of every batch intake, patient dispense, clinic issue, write-off, and void reversal.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="p-0">
                                    <div className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="text-xs bg-muted/40">
                                                    <TableHead>Timestamp</TableHead>
                                                    <TableHead>Item / Batch</TableHead>
                                                    <TableHead>Movement</TableHead>
                                                    <TableHead>Delta (Base)</TableHead>
                                                    <TableHead>Batch Balance</TableHead>
                                                    <TableHead>Reason / Reference</TableHead>
                                                    <TableHead>Performed / Approved</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {movements.length === 0 ? (
                                                    <TableRow>
                                                        <TableCell
                                                            colSpan={7}
                                                            className="text-center py-8 text-xs text-muted-foreground"
                                                        >
                                                            No stock movements recorded yet.
                                                        </TableCell>
                                                    </TableRow>
                                                ) : (
                                                    movements.map((m) => (
                                                        <TableRow
                                                            key={m.id}
                                                            className="text-xs"
                                                        >
                                                            <TableCell className="text-muted-foreground whitespace-nowrap">
                                                                {m.created_at}
                                                            </TableCell>
                                                            <TableCell>
                                                                <div className="font-medium">
                                                                    {m.item_name}
                                                                </div>
                                                                <div className="font-mono text-[10px] text-muted-foreground">
                                                                    {m.sku} · Batch{" "}
                                                                    {m.batch_number}
                                                                </div>
                                                            </TableCell>
                                                            <TableCell>
                                                                {movementBadge(
                                                                    m.movement_type,
                                                                )}
                                                            </TableCell>
                                                            <TableCell
                                                                className={`font-semibold tabular-nums ${
                                                                    m.qty_delta_base >=
                                                                    0
                                                                        ? "text-emerald-600"
                                                                        : "text-red-600"
                                                                }`}
                                                            >
                                                                {m.qty_delta_base >=
                                                                0
                                                                    ? `+${m.qty_delta_base}`
                                                                    : m.qty_delta_base}
                                                            </TableCell>
                                                            <TableCell className="tabular-nums">
                                                                {
                                                                    m.balance_after_base
                                                                }
                                                            </TableCell>
                                                            <TableCell className="max-w-xs text-muted-foreground">
                                                                {m.reason || "—"}
                                                            </TableCell>
                                                            <TableCell className="text-[11px]">
                                                                <div>
                                                                    {m.performed_by}
                                                                </div>
                                                                {m.approved_by && (
                                                                    <div className="text-muted-foreground">
                                                                        Sup:{" "}
                                                                        {
                                                                            m.approved_by
                                                                        }
                                                                    </div>
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ))
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsContent>
                    )}

                    {/* Staff Dispense Oversight (Supervisor Only) */}
                    {canSupervise && (
                        <TabsContent value="oversight" className="mt-0">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Inventory Staff &amp; Supervisor Oversight
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Review dispensing counts, internal clinic usage logs, voided receipts, and dispensary collections by staff member.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="p-0">
                                    <div className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="text-xs bg-muted/40">
                                                    <TableHead>Staff Member</TableHead>
                                                    <TableHead>Role</TableHead>
                                                    <TableHead>Status</TableHead>
                                                    <TableHead className="text-right">
                                                        Patient Dispenses
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Clinic Uses
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Voided
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Billed
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Collected
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {staffOversight.map((row) => (
                                                    <TableRow
                                                        key={row.id}
                                                        className="text-xs"
                                                    >
                                                        <TableCell>
                                                            <div className="font-semibold">
                                                                {row.name}
                                                            </div>
                                                            <div className="text-[11px] text-muted-foreground font-mono">
                                                                {row.email}
                                                            </div>
                                                        </TableCell>
                                                        <TableCell>
                                                            <Badge
                                                                variant="outline"
                                                                className="text-[10px]"
                                                            >
                                                                {row.role}
                                                            </Badge>
                                                        </TableCell>
                                                        <TableCell>
                                                            {row.is_active ? (
                                                                <Badge className="bg-emerald-600 text-white text-[10px]">
                                                                    Active
                                                                </Badge>
                                                            ) : (
                                                                <Badge
                                                                    variant="secondary"
                                                                    className="text-[10px]"
                                                                >
                                                                    Inactive
                                                                </Badge>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {
                                                                row.patient_dispenses
                                                            }
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums">
                                                            {row.clinic_uses}
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums text-amber-600">
                                                            {row.voided_count}
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums font-medium">
                                                            ₹
                                                            {row.total_billed.toFixed(
                                                                2,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right tabular-nums font-semibold text-emerald-600">
                                                            ₹
                                                            {row.total_collected.toFixed(
                                                                2,
                                                            )}
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsContent>
                    )}

                    {/* Stock Removal Requests (Non-Expiry Approval Queue) */}
                    {canSupervise && (
                        <TabsContent value="removals" className="mt-0">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Non-Expiry Stock Removal Requests
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Expired stock can be removed directly. Removing non-expired stock requires administrator approval.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="p-0">
                                    <div className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="text-xs bg-muted/40">
                                                    <TableHead>Requested</TableHead>
                                                    <TableHead>Item &amp; Batch</TableHead>
                                                    <TableHead>Qty (Base)</TableHead>
                                                    <TableHead>Reason</TableHead>
                                                    <TableHead>Status</TableHead>
                                                    <TableHead>Requested / Reviewed</TableHead>
                                                    {isAdmin && (
                                                        <TableHead className="text-right">
                                                            Actions
                                                        </TableHead>
                                                    )}
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {removalRequests.length === 0 ? (
                                                    <TableRow>
                                                        <TableCell
                                                            colSpan={isAdmin ? 7 : 6}
                                                            className="text-center py-8 text-xs text-muted-foreground"
                                                        >
                                                            No non-expiry removal requests recorded.
                                                        </TableCell>
                                                    </TableRow>
                                                ) : (
                                                    removalRequests.map((req) => (
                                                        <TableRow key={req.id} className="text-xs">
                                                            <TableCell className="text-muted-foreground whitespace-nowrap">
                                                                {req.created_at}
                                                            </TableCell>
                                                            <TableCell>
                                                                <div className="font-medium">{req.item_name}</div>
                                                                <div className="font-mono text-[10px] text-muted-foreground">
                                                                    {req.sku} · Batch {req.batch_number}
                                                                    {req.expiry_date ? ` (Exp ${req.expiry_date})` : ""}
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className="tabular-nums font-semibold">
                                                                {req.qty_base} {req.base_unit_name}
                                                                {req.quarantine && (
                                                                    <div className="text-[10px] text-amber-600">+ Quarantine</div>
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="max-w-xs text-muted-foreground">
                                                                {req.reason}
                                                            </TableCell>
                                                            <TableCell>
                                                                {req.status === "approved" ? (
                                                                    <Badge className="bg-emerald-600 text-white text-[10px]">
                                                                        Approved
                                                                    </Badge>
                                                                ) : req.status === "rejected" ? (
                                                                    <Badge className="bg-red-600 text-white text-[10px]">
                                                                        Rejected
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge className="bg-amber-100 text-amber-800 border-amber-300 text-[10px]">
                                                                        Pending Admin
                                                                    </Badge>
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="text-[11px]">
                                                                <div>By: {req.requested_by}</div>
                                                                {req.reviewed_by && (
                                                                    <div className="text-muted-foreground">
                                                                        Rev: {req.reviewed_by}
                                                                    </div>
                                                                )}
                                                            </TableCell>
                                                            {isAdmin && (
                                                                <TableCell className="text-right">
                                                                    {req.status === "pending" && (
                                                                        <div className="flex items-center justify-end gap-1.5">
                                                                            <Button
                                                                                size="sm"
                                                                                variant="outline"
                                                                                disabled={isSaving}
                                                                                onClick={() => handleApproveRemoval(req.id)}
                                                                                className="h-7 text-[11px] cursor-pointer"
                                                                            >
                                                                                Approve
                                                                            </Button>
                                                                            <Button
                                                                                size="sm"
                                                                                variant="ghost"
                                                                                disabled={isSaving}
                                                                                onClick={() => handleRejectRemoval(req.id)}
                                                                                className="h-7 text-[11px] text-destructive cursor-pointer"
                                                                            >
                                                                                Reject
                                                                            </Button>
                                                                        </div>
                                                                    )}
                                                                </TableCell>
                                                            )}
                                                        </TableRow>
                                                    ))
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsContent>
                    )}
                </Tabs>

                {/* Add Catalog Item Modal */}
                <Dialog open={isAddItemOpen} onOpenChange={setIsAddItemOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>Add Medicine / Consumable Item</DialogTitle>
                            <DialogDescription>
                                Configure base dispensing unit and purchase pack conversion.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleAddItem} className="space-y-3">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="item-sku">SKU / Code</Label>
                                    <Input
                                        id="item-sku"
                                        value={sku}
                                        onChange={(e) => setSku(e.target.value)}
                                        placeholder="MED-AMX-500"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="item-cat">Category</Label>
                                    <Select
                                        value={category}
                                        onValueChange={(v) =>
                                            setCategory(
                                                v === "consumable"
                                                    ? "consumable"
                                                    : "medicine",
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="item-cat"
                                            className="w-full h-9"
                                        >
                                            <SelectValue>
                                                {category === "consumable"
                                                    ? "Consumable"
                                                    : "Medicine"}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="medicine">
                                                Medicine
                                            </SelectItem>
                                            <SelectItem value="consumable">
                                                Consumable
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="item-name">Item Name</Label>
                                <Input
                                    id="item-name"
                                    value={name}
                                    onChange={(e) => setName(e.target.value)}
                                    placeholder="Amoxicillin 500mg Capsule"
                                    required
                                />
                            </div>
                            <div className="grid grid-cols-3 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="item-base">Base Unit</Label>
                                    <Input
                                        id="item-base"
                                        value={baseUnit}
                                        onChange={(e) =>
                                            setBaseUnit(e.target.value)
                                        }
                                        placeholder="Tablet"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="item-pack">
                                        Pack Unit (Optional)
                                    </Label>
                                    <Input
                                        id="item-pack"
                                        value={packUnit}
                                        onChange={(e) =>
                                            setPackUnit(e.target.value)
                                        }
                                        placeholder="Strip / Box"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="item-upp">
                                        Base Units / Pack
                                    </Label>
                                    <Input
                                        id="item-upp"
                                        type="number"
                                        min={1}
                                        value={unitsPerPack}
                                        onChange={(e) =>
                                            setUnitsPerPack(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="item-price">
                                        Selling Price / Base Unit (₹)
                                    </Label>
                                    <Input
                                        id="item-price"
                                        type="number"
                                        step="0.01"
                                        min={0}
                                        value={sellingPrice}
                                        onChange={(e) =>
                                            setSellingPrice(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="item-reorder">
                                        Reorder Level (Base Units)
                                    </Label>
                                    <Input
                                        id="item-reorder"
                                        type="number"
                                        min={0}
                                        value={reorderLevel}
                                        onChange={(e) =>
                                            setReorderLevel(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsAddItemOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={isSaving}>
                                    {isSaving ? "Saving..." : "Create Item"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Edit Catalog Item Modal */}
                <Dialog
                    open={Boolean(editingItem)}
                    onOpenChange={(open) => !open && setEditingItem(null)}
                >
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>
                                Edit Item ({editingItem?.sku})
                            </DialogTitle>
                            <DialogDescription>
                                Update pricing, unit conversion, or reorder threshold.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleUpdateItem} className="space-y-3">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Item Name</Label>
                                    <Input
                                        value={editName}
                                        onChange={(e) =>
                                            setEditName(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Category</Label>
                                    <Select
                                        value={editCategory}
                                        onValueChange={(v) =>
                                            setEditCategory(
                                                v === "consumable"
                                                    ? "consumable"
                                                    : "medicine",
                                            )
                                        }
                                    >
                                        <SelectTrigger className="w-full h-9">
                                            <SelectValue>
                                                {editCategory === "consumable"
                                                    ? "Consumable"
                                                    : "Medicine"}
                                            </SelectValue>
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="medicine">
                                                Medicine
                                            </SelectItem>
                                            <SelectItem value="consumable">
                                                Consumable
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-3">
                                <div className="space-y-1">
                                    <Label>Base Unit</Label>
                                    <Input
                                        value={editBaseUnit}
                                        onChange={(e) =>
                                            setEditBaseUnit(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Pack Unit</Label>
                                    <Input
                                        value={editPackUnit}
                                        onChange={(e) =>
                                            setEditPackUnit(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Units / Pack</Label>
                                    <Input
                                        type="number"
                                        min={1}
                                        value={editUnitsPerPack}
                                        onChange={(e) =>
                                            setEditUnitsPerPack(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Selling Price / Base (₹)</Label>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min={0}
                                        value={editPrice}
                                        onChange={(e) =>
                                            setEditPrice(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Reorder Level</Label>
                                    <Input
                                        type="number"
                                        min={0}
                                        value={editReorder}
                                        onChange={(e) =>
                                            setEditReorder(e.target.value)
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="edit-item-active"
                                    checked={editActive}
                                    onCheckedChange={(checked) =>
                                        setEditActive(Boolean(checked))
                                    }
                                />
                                <Label
                                    htmlFor="edit-item-active"
                                    className="text-xs font-normal"
                                >
                                    Active in dispensary catalog
                                </Label>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditingItem(null)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={isSaving}>
                                    {isSaving ? "Saving..." : "Save Changes"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Receive Batch Modal */}
                <Dialog open={isBatchOpen} onOpenChange={setIsBatchOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>Receive Stock Batch</DialogTitle>
                            <DialogDescription>
                                Enter pack/loose quantities. Stock automatically converts to base units and logs an immutable intake movement.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleReceiveBatch} className="space-y-3">
                            <div className="space-y-1">
                                <Label>Catalog Item</Label>
                                <Select
                                    value={batchItemId}
                                    onValueChange={(v) =>
                                        setBatchItemId(v || "")
                                    }
                                >
                                    <SelectTrigger className="w-full h-9">
                                        <SelectValue>
                                            {selectedBatchItem
                                                ? `${selectedBatchItem.name} (${selectedBatchItem.sku})`
                                                : "Select item"}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        {items.map((it) => (
                                            <SelectItem
                                                key={it.id}
                                                value={String(it.id)}
                                            >
                                                {it.name} ({it.sku})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="batch-num">
                                        Batch / Lot Number
                                    </Label>
                                    <Input
                                        id="batch-num"
                                        value={batchNumber}
                                        onChange={(e) =>
                                            setBatchNumber(e.target.value)
                                        }
                                        placeholder="LOT-2026-A"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-exp">
                                        Expiry Date (Optional for consumables)
                                    </Label>
                                    <Input
                                        id="batch-exp"
                                        type="date"
                                        value={expiryDate}
                                        onChange={(e) =>
                                            setExpiryDate(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="batch-packs">
                                        Packs (
                                        {selectedBatchItem?.pack_unit_name ||
                                            "Pack"}
                                        )
                                    </Label>
                                    <Input
                                        id="batch-packs"
                                        type="number"
                                        min={0}
                                        value={batchPacks}
                                        onChange={(e) =>
                                            setBatchPacks(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-loose">
                                        Loose (
                                        {selectedBatchItem?.base_unit_name ||
                                            "Unit"}
                                        )
                                    </Label>
                                    <Input
                                        id="batch-loose"
                                        type="number"
                                        min={0}
                                        value={batchLoose}
                                        onChange={(e) =>
                                            setBatchLoose(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-cost">
                                        Cost / Base Unit (₹)
                                    </Label>
                                    <Input
                                        id="batch-cost"
                                        type="number"
                                        step="0.01"
                                        min={0}
                                        value={unitCostBase}
                                        onChange={(e) =>
                                            setUnitCostBase(e.target.value)
                                        }
                                    />
                                </div>
                            </div>

                            {selectedBatchItem && (
                                <div className="rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                                    Total stock to add:{" "}
                                    <span className="font-semibold text-foreground">
                                        {calculatedIntakeBase}{" "}
                                        {selectedBatchItem.base_unit_name}
                                    </span>{" "}
                                    (1 pack = {selectedBatchItem.units_per_pack}{" "}
                                    {selectedBatchItem.base_unit_name})
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="batch-sup">
                                        Supplier Name
                                    </Label>
                                    <Input
                                        id="batch-sup"
                                        value={supplierName}
                                        onChange={(e) =>
                                            setSupplierName(e.target.value)
                                        }
                                        placeholder="MedSupply Distributors"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-inv">
                                        Invoice Reference
                                    </Label>
                                    <Input
                                        id="batch-inv"
                                        value={invoiceRef}
                                        onChange={(e) =>
                                            setInvoiceRef(e.target.value)
                                        }
                                        placeholder="INV-9821"
                                    />
                                </div>
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsBatchOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        isSaving || calculatedIntakeBase <= 0
                                    }
                                >
                                    {isSaving
                                        ? "Receiving..."
                                        : "Record Batch Intake"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Write-Off / Quarantine Modal */}
                <Dialog
                    open={Boolean(writeOffTarget)}
                    onOpenChange={(open) => !open && setWriteOffTarget(null)}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>
                                Write-Off / Quarantine Batch
                            </DialogTitle>
                            <DialogDescription>
                                {writeOffTarget?.item.name} — Batch{" "}
                                {writeOffTarget?.batch.batch_number} (
                                {writeOffTarget?.batch.qty_remaining_base}{" "}
                                {writeOffTarget?.item.base_unit_name} remaining)
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleWriteOff} className="space-y-3">
                            {!isAdmin &&
                                writeOffTarget &&
                                writeOffTarget.batch.expiry_status !==
                                    "expired" && (
                                    <div className="rounded-md border border-amber-200 bg-amber-50/70 px-3 py-2 text-[11px] text-amber-900">
                                        This batch is not expired. Submitting will send a removal request with your reason to the administrator for approval.
                                    </div>
                                )}
                            <div className="space-y-1">
                                <Label htmlFor="wo-qty">
                                    Quantity to Write-Off (Base Units)
                                </Label>
                                <Input
                                    id="wo-qty"
                                    type="number"
                                    min={0}
                                    max={
                                        writeOffTarget?.batch
                                            .qty_remaining_base ?? 0
                                    }
                                    value={writeOffQty}
                                    onChange={(e) =>
                                        setWriteOffQty(e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="wo-reason">
                                    Mandatory Audit Reason
                                </Label>
                                <Input
                                    id="wo-reason"
                                    value={writeOffReason}
                                    onChange={(e) =>
                                        setWriteOffReason(e.target.value)
                                    }
                                    placeholder="e.g. Damaged packaging / expired disposal / recall"
                                    required
                                />
                            </div>
                            <div className="flex items-center gap-2 pt-1">
                                <Checkbox
                                    id="wo-quarantine"
                                    checked={writeOffQuarantine}
                                    onCheckedChange={(checked) =>
                                        setWriteOffQuarantine(Boolean(checked))
                                    }
                                />
                                <Label
                                    htmlFor="wo-quarantine"
                                    className="text-xs font-normal"
                                >
                                    Quarantine batch (blocks any remaining units from FEFO dispensing)
                                </Label>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setWriteOffTarget(null)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={isSaving}
                                >
                                    {isSaving
                                        ? "Recording..."
                                        : "Confirm Write-Off"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </Layout>
    );
}
