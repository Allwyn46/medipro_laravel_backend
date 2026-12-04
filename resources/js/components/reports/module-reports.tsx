import * as React from "react";
import { Link } from "@inertiajs/react";
import { DownloadIcon, ExternalLinkIcon } from "lucide-react";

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
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { ReportTable, type ReportTableColumn } from "@/components/reports/report-table";
import type {
    ActivityAuditReport,
    AppointmentsReport,
    DemographicsReport,
    DocumentsReport,
    InventoryReport,
    PipelineReport,
} from "@/types/report";

function formatInr(amount: number): string {
    return `₹${Number(amount || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

function BreakdownList({
    title,
    description,
    items,
}: {
    title: string;
    description?: string;
    items: { label: string; count: number; sharePercent: number; meta?: string }[];
}) {
    return (
        <Card className="border shadow-xs bg-card">
            <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium">{title}</CardTitle>
                {description && (
                    <CardDescription className="text-xs">
                        {description}
                    </CardDescription>
                )}
            </CardHeader>
            <CardContent className="flex flex-col gap-3">
                {items.length > 0 ? (
                    items.map((item) => (
                        <div key={item.label} className="flex flex-col gap-1">
                            <div className="flex items-center justify-between text-xs">
                                <span className="font-medium text-foreground truncate pr-2">
                                    {item.label}
                                </span>
                                <span className="text-muted-foreground tabular-nums shrink-0">
                                    {item.count} ({item.sharePercent}%)
                                    {item.meta ? ` · ${item.meta}` : ""}
                                </span>
                            </div>
                            <div className="w-full bg-muted rounded-full h-1.5 overflow-hidden">
                                <div
                                    className="bg-[#0369a1] dark:bg-sky-500 h-1.5 rounded-full"
                                    style={{
                                        width: `${Math.max(
                                            item.sharePercent,
                                            item.count > 0 ? 3 : 0,
                                        )}%`,
                                    }}
                                />
                            </div>
                        </div>
                    ))
                ) : (
                    <p className="text-xs text-muted-foreground">
                        No data for the selected filters.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export function AppointmentsReportView({
    report,
}: {
    report: AppointmentsReport;
}) {
    const doctorCols: ReportTableColumn<
        AppointmentsReport["doctorBreakdown"][number]
    >[] = [
        {
            key: "name",
            header: "Specialist",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium text-foreground">
                        {r.name}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                        {r.specialty}
                    </span>
                </div>
            ),
        },
        { key: "room", header: "Room", render: (r) => r.room },
        {
            key: "total",
            header: "Total",
            align: "right",
            render: (r) => r.total,
        },
        {
            key: "confirmed",
            header: "Confirmed / Active",
            align: "right",
            render: (r) => r.confirmed,
        },
        {
            key: "pending",
            header: "Pending / Awaiting",
            align: "right",
            render: (r) => r.pending,
        },
        {
            key: "cancelled",
            header: "Cancelled",
            align: "right",
            render: (r) => r.cancelled,
        },
        {
            key: "rate",
            header: "Confirmed %",
            align: "right",
            render: (r) => `${r.confirmationRate}%`,
        },
        {
            key: "hours",
            header: "Scheduled",
            align: "right",
            render: (r) => `${r.hours} hrs`,
        },
    ];

    const recordCols: ReportTableColumn<
        AppointmentsReport["records"][number]
    >[] = [
        {
            key: "patient",
            header: "Patient",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium text-foreground">
                        {r.patientName}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                        {r.patientPhone}
                    </span>
                </div>
            ),
        },
        { key: "doctor", header: "Doctor", render: (r) => r.doctorName },
        { key: "service", header: "Service", render: (r) => r.service },
        {
            key: "date",
            header: "Date & Time",
            render: (r) => (
                <span className="tabular-nums">
                    {r.resolvedDate} · {r.time}
                </span>
            ),
        },
        {
            key: "status",
            header: "Status",
            render: (r) => (
                <Badge variant="outline" className="text-[11px] font-normal">
                    {r.status}
                </Badge>
            ),
        },
        { key: "type", header: "Type", render: (r) => r.type },
        { key: "room", header: "Room", render: (r) => r.room },
        { key: "duration", header: "Duration", render: (r) => r.duration },
    ];

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <BreakdownList
                    title="Appointments by Status"
                    description="Volume across confirmed, pending, rescheduled, and cancelled bookings."
                    items={report.statusBreakdown}
                />
                <BreakdownList
                    title="Consultation Types"
                    description="Initial consultations vs. follow-up and diagnostic visits."
                    items={report.typeBreakdown}
                />
            </div>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Specialist & Suite Schedule Summary
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.doctorBreakdown}
                        columns={doctorCols}
                        getRowKey={(r) => r.key}
                        pageSize={8}
                    />
                </CardContent>
            </Card>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Appointment Register
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={recordCols}
                        getRowKey={(r) => r.id}
                        searchPlaceholder="Search patient, doctor, service, or status..."
                        searchableText={(r) =>
                            `${r.patientName} ${r.doctorName} ${r.service} ${r.status} ${r.room} ${r.resolvedDate}`
                        }
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export function PipelineReportView({ report }: { report: PipelineReport }) {
    const sourceCols: ReportTableColumn<
        PipelineReport["sourceBreakdown"][number]
    >[] = [
        {
            key: "source",
            header: "Referral Source",
            render: (r) => (
                <span className="font-medium text-foreground">{r.source}</span>
            ),
        },
        {
            key: "leadsCount",
            header: "Leads",
            align: "right",
            render: (r) => r.leadsCount,
        },
        {
            key: "wonCount",
            header: "Confirmed",
            align: "right",
            render: (r) => r.wonCount,
        },
        {
            key: "lostCount",
            header: "Lost",
            align: "right",
            render: (r) => r.lostCount,
        },
        {
            key: "conversionRate",
            header: "Conversion %",
            align: "right",
            render: (r) => `${r.conversionRate}%`,
        },
        {
            key: "wonValue",
            header: "Confirmed Value",
            align: "right",
            render: (r) => formatInr(r.wonValue),
        },
        {
            key: "pipelineValue",
            header: "Total Quoted",
            align: "right",
            render: (r) => formatInr(r.pipelineValue),
        },
    ];

    const recordCols: ReportTableColumn<PipelineReport["records"][number]>[] = [
        {
            key: "patient",
            header: "Patient",
            render: (r) => (
                <Link
                    href={`/leads/${r.id}`}
                    prefetch
                    className="font-medium text-foreground hover:underline"
                >
                    {r.patientName}
                </Link>
            ),
        },
        { key: "service", header: "Service", render: (r) => r.service },
        { key: "doctor", header: "Doctor", render: (r) => r.doctorName },
        {
            key: "stage",
            header: "Normalized Stage",
            render: (r) => (
                <Badge variant="outline" className="text-[11px] font-normal">
                    {r.stage}
                </Badge>
            ),
        },
        { key: "source", header: "Source", render: (r) => r.source },
        {
            key: "value",
            header: "Case Value",
            align: "right",
            render: (r) => formatInr(r.value),
        },
        {
            key: "createdAt",
            header: "Created",
            render: (r) => (
                <span className="tabular-nums text-muted-foreground">
                    {r.createdAt}
                </span>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-1 lg:grid-cols-5 gap-6">
                <div className="lg:col-span-2">
                    <BreakdownList
                        title="Normalized Lead Funnel"
                        description="All pipeline status variants grouped into canonical clinical stages."
                        items={report.stageBreakdown.map((s) => ({
                            label: s.stage,
                            count: s.count,
                            sharePercent: s.sharePercent,
                            meta: formatInr(s.value),
                        }))}
                    />
                </div>
                <Card className="lg:col-span-3 border shadow-xs bg-card">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Referral Source ROI
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Intake volume, conversion rate, and confirmed billings by channel.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ReportTable
                            data={report.sourceBreakdown}
                            columns={sourceCols}
                            getRowKey={(r) => r.source}
                            pageSize={8}
                        />
                    </CardContent>
                </Card>
            </div>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Patient Lead Conversion Log
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={recordCols}
                        getRowKey={(r) => r.id}
                        searchPlaceholder="Search patient, stage, doctor, or source..."
                        searchableText={(r) =>
                            `${r.patientName} ${r.stage} ${r.doctorName} ${r.service} ${r.source}`
                        }
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export function DocumentsReportView({
    report,
    docStatus,
    onDocStatusChange,
}: {
    report: DocumentsReport;
    docStatus: "active" | "voided" | "all";
    onDocStatusChange: (status: "active" | "voided" | "all") => void;
}) {
    const docCols: ReportTableColumn<DocumentsReport["records"][number]>[] = [
        {
            key: "patient",
            header: "Patient",
            render: (r) => (
                <Link
                    href={`/leads/${r.leadId}`}
                    prefetch
                    className="font-medium text-foreground hover:underline inline-flex items-center gap-1"
                >
                    <span>{r.patientName}</span>
                    <ExternalLinkIcon className="size-3 text-muted-foreground" />
                </Link>
            ),
        },
        { key: "category", header: "Category", render: (r) => r.category },
        {
            key: "file",
            header: "File",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium text-foreground">
                        {r.originalName}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                        {r.formattedSize} · {r.doctorName}
                    </span>
                </div>
            ),
        },
        {
            key: "status",
            header: "Status",
            render: (r) => (
                <Badge
                    variant={r.status === "voided" ? "destructive" : "outline"}
                    className="text-[11px]"
                >
                    {r.status === "voided" ? "Voided" : "Active"}
                </Badge>
            ),
        },
        { key: "uploader", header: "Uploaded By", render: (r) => r.uploadedBy },
        {
            key: "createdAt",
            header: "Uploaded At",
            render: (r) => (
                <span className="tabular-nums text-muted-foreground">
                    {r.createdAt}
                </span>
            ),
        },
        {
            key: "actions",
            header: "File",
            align: "right",
            render: (r) => (
                <Button
                    variant="outline"
                    size="sm"
                    className="h-7 px-2 text-xs gap-1"
                    render={<a href={r.downloadUrl} download={r.originalName} />}
                >
                    <DownloadIcon className="size-3" />
                    Download
                </Button>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <BreakdownList
                    title="Documents by Diagnostic Category"
                    description="Breakdown across X-Rays, blood tests, lab reports, and prescriptions."
                    items={report.categoryBreakdown.map((c) => ({
                        label: c.category,
                        count: c.count,
                        sharePercent: c.sharePercent,
                        meta: c.formattedSize,
                    }))}
                />
                <Card className="border shadow-xs bg-card">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Documents by Assigned Specialist
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Linked via patient lead record. Raw storage paths stay hidden.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-2.5">
                        {report.doctorBreakdown.length > 0 ? (
                            report.doctorBreakdown.map((d) => (
                                <div
                                    key={d.doctorName}
                                    className="flex items-center justify-between text-xs border-b border-border/60 pb-2 last:border-b-0"
                                >
                                    <div>
                                        <span className="font-medium text-foreground block">
                                            {d.doctorName}
                                        </span>
                                        <span className="text-[11px] text-muted-foreground">
                                            {d.department}
                                        </span>
                                    </div>
                                    <span className="tabular-nums text-muted-foreground">
                                        {d.count} files ({d.formattedSize})
                                    </span>
                                </div>
                            ))
                        ) : (
                            <p className="text-xs text-muted-foreground">
                                No matching uploads.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-2">
                    <div>
                        <CardTitle className="text-sm font-medium">
                            Clinical Prescription & Document Register
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Switch between active, voided, or all clinical document entries.
                        </CardDescription>
                    </div>
                    <Select
                        value={docStatus}
                        onValueChange={(val) => {
                            if (val) {
                                onDocStatusChange(
                                    val as "active" | "voided" | "all",
                                );
                            }
                        }}
                    >
                        <SelectTrigger className="w-40 h-8 text-xs">
                            <SelectValue placeholder="Document status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="active" className="text-xs">
                                    Active Only
                                </SelectItem>
                                <SelectItem value="voided" className="text-xs">
                                    Voided Only
                                </SelectItem>
                                <SelectItem value="all" className="text-xs">
                                    All Documents
                                </SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={docCols}
                        getRowKey={(r) => r.id}
                        searchPlaceholder="Search patient, category, filename, or staff..."
                        searchableText={(r) =>
                            `${r.patientName} ${r.category} ${r.originalName} ${r.doctorName} ${r.uploadedBy}`
                        }
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export function DemographicsReportView({
    report,
}: {
    report: DemographicsReport;
}) {
    const customFieldCols: ReportTableColumn<
        DemographicsReport["customFieldsBreakdown"][number]
    >[] = [
        {
            key: "label",
            header: "Custom Field",
            render: (r) => (
                <div className="flex items-center gap-2">
                    <span className="font-medium text-foreground">
                        {r.label}
                    </span>
                    {!r.isActive && (
                        <Badge variant="secondary" className="text-[10px]">
                            Inactive
                        </Badge>
                    )}
                </div>
            ),
        },
        { key: "type", header: "Type", render: (r) => r.type },
        {
            key: "responsesCount",
            header: "Responses",
            align: "right",
            render: (r) => r.responsesCount,
        },
        {
            key: "completionRate",
            header: "Coverage",
            align: "right",
            render: (r) => `${r.completionRate}%`,
        },
        {
            key: "sample",
            header: "Top Values",
            render: (r) => (
                <span className="text-muted-foreground">
                    {r.sampleSummary || "—"}
                </span>
            ),
        },
    ];

    const recordCols: ReportTableColumn<
        DemographicsReport["records"][number]
    >[] = [
        {
            key: "patient",
            header: "Patient",
            render: (r) => (
                <Link
                    href={`/leads/${r.id}`}
                    prefetch
                    className="font-medium text-foreground hover:underline"
                >
                    {r.patientName}
                </Link>
            ),
        },
        { key: "age", header: "Age", render: (r) => r.age },
        {
            key: "bloodGroup",
            header: "Blood Group",
            render: (r) => (
                <Badge variant="outline" className="text-[11px] font-normal">
                    {r.bloodGroup}
                </Badge>
            ),
        },
        { key: "service", header: "Service", render: (r) => r.service },
        { key: "doctor", header: "Doctor", render: (r) => r.doctorName },
        {
            key: "custom",
            header: "Custom Intake Fields",
            render: (r) => (
                <span className="text-muted-foreground">
                    {r.customFieldsSummary || "—"}
                </span>
            ),
        },
        {
            key: "createdAt",
            header: "Date",
            render: (r) => (
                <span className="tabular-nums text-muted-foreground">
                    {r.createdAt}
                </span>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                <BreakdownList
                    title="Age Distribution"
                    items={report.ageBreakdown}
                />
                <BreakdownList
                    title="Blood Group Breakdown"
                    items={report.bloodBreakdown}
                />
                <BreakdownList
                    title="Requested Services"
                    items={report.serviceBreakdown}
                />
            </div>

            {report.customFieldsBreakdown.length > 0 && (
                <Card className="border shadow-xs bg-card">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Custom Intake Field Coverage (Active & Historical)
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ReportTable
                            data={report.customFieldsBreakdown}
                            columns={customFieldCols}
                            getRowKey={(r) => r.name}
                            pageSize={8}
                        />
                    </CardContent>
                </Card>
            )}

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Patient Demographics & Intake Register
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={recordCols}
                        getRowKey={(r) => r.id}
                        searchPlaceholder="Search patient, blood group, service, or custom response..."
                        searchableText={(r) =>
                            `${r.patientName} ${r.bloodGroup} ${r.service} ${r.doctorName} ${r.customFieldsSummary}`
                        }
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export function ActivityAuditReportView({
    report,
}: {
    report: ActivityAuditReport;
}) {
    const auditCols: ReportTableColumn<
        ActivityAuditReport["records"][number]
    >[] = [
        {
            key: "timestamp",
            header: "Timestamp",
            render: (r) => (
                <span className="tabular-nums text-muted-foreground whitespace-nowrap">
                    {r.timestamp}
                </span>
            ),
        },
        {
            key: "type",
            header: "Event",
            render: (r) => (
                <Badge variant="outline" className="text-[11px] font-normal">
                    {r.type}
                </Badge>
            ),
        },
        {
            key: "patient",
            header: "Patient",
            render: (r) => (
                <Link
                    href={`/leads/${r.leadId}`}
                    prefetch
                    className="font-medium text-foreground hover:underline"
                >
                    {r.patientName}
                </Link>
            ),
        },
        {
            key: "details",
            header: "Activity & Details",
            render: (r) => (
                <div className="flex flex-col max-w-md">
                    <span className="font-medium text-foreground">
                        {r.title}
                    </span>
                    <span className="text-[11px] text-muted-foreground line-clamp-2">
                        {r.description}
                    </span>
                </div>
            ),
        },
        {
            key: "actor",
            header: "Actor",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium text-foreground">
                        {r.actor}
                    </span>
                    <span className="text-[10px] text-muted-foreground">
                        {r.actorAttribution}
                    </span>
                </div>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <BreakdownList
                    title="Events by Activity Type"
                    description="Notes, calls, emails, consultations, status changes, and document uploads."
                    items={report.typeBreakdown}
                />
                <BreakdownList
                    title="Activity by Recorded Actor"
                    description="Document actions map to authenticated user accounts; CRM notes store recorded clinician/staff labels."
                    items={report.actorBreakdown.slice(0, 8).map((a) => ({
                        label: a.actor,
                        count: a.count,
                        sharePercent: a.sharePercent,
                    }))}
                />
            </div>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Chronological Staff & System Audit Trail
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={auditCols}
                        getRowKey={(r) => r.id}
                        searchPlaceholder="Search patient, actor, event type, or description..."
                        searchableText={(r) =>
                            `${r.patientName} ${r.actor} ${r.type} ${r.title} ${r.description}`
                        }
                    />
                </CardContent>
            </Card>
        </div>
    );
}

export function InventoryReportView({
    report,
}: {
    report: InventoryReport;
}) {
    const stockCols: ReportTableColumn<InventoryReport["stockSummary"][number]>[] = [
        {
            key: "item",
            header: "Item & SKU",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium text-foreground">{r.name}</span>
                    <span className="text-[10px] font-mono text-muted-foreground">
                        {r.sku} · {r.category}
                    </span>
                </div>
            ),
        },
        {
            key: "available",
            header: "Available Stock",
            render: (r) => (
                <div className="flex items-center gap-1.5">
                    <span className="font-medium">{r.formattedAvailable}</span>
                    {r.isLowStock && (
                        <Badge className="bg-amber-100 text-amber-800 border-amber-300 text-[10px]">
                            Low
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            key: "expiry",
            header: "Earliest Expiry",
            render: (r) => (
                <div className="flex flex-col text-[11px]">
                    <span>{r.earliestExpiry}</span>
                    {(r.expiringBase > 0 || r.expiredBase > 0) && (
                        <span className="text-red-600">
                            {r.expiringBase} exp soon · {r.expiredBase} expired
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: "cost",
            header: "Cost Valuation",
            align: "right",
            render: (r) => (
                <span className="tabular-nums font-medium">
                    {formatInr(r.costValuation)}
                </span>
            ),
        },
        {
            key: "retail",
            header: "Retail Valuation",
            align: "right",
            render: (r) => (
                <span className="tabular-nums">
                    {formatInr(r.retailValuation)}
                </span>
            ),
        },
    ];

    const txCols: ReportTableColumn<InventoryReport["records"][number]>[] = [
        {
            key: "receipt",
            header: "Receipt & Date",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-mono font-medium">{r.receiptNumber}</span>
                    <span className="text-[10px] text-muted-foreground">{r.createdAt}</span>
                </div>
            ),
        },
        {
            key: "type",
            header: "Type / Status",
            render: (r) => (
                <div className="flex items-center gap-1.5">
                    <Badge variant="outline" className="text-[10px]">
                        {r.type}
                    </Badge>
                    {r.status === "Voided" && (
                        <Badge className="bg-red-600 text-white text-[10px]">Voided</Badge>
                    )}
                </div>
            ),
        },
        {
            key: "patient",
            header: "Patient / Room",
            render: (r) => (
                <div className="flex flex-col">
                    <span className="font-medium">{r.patientName}</span>
                    <span className="text-[10px] text-muted-foreground">
                        {r.doctorName} · Staff: {r.dispensedBy}
                    </span>
                </div>
            ),
        },
        {
            key: "items",
            header: "Dispensed Items",
            render: (r) => (
                <span className="text-xs text-muted-foreground line-clamp-2 max-w-xs">
                    {r.itemsSummary}
                </span>
            ),
        },
        {
            key: "payment",
            header: "Payment",
            render: (r) => (
                <Badge variant="outline" className="text-[10px]">
                    {r.paymentStatus}
                </Badge>
            ),
        },
        {
            key: "total",
            header: "Billed / Paid",
            align: "right",
            render: (r) => (
                <div className="flex flex-col text-right tabular-nums">
                    <span className="font-medium">{formatInr(r.totalAmount)}</span>
                    <span className="text-[10px] text-muted-foreground">
                        Paid: {formatInr(r.paidAmount)}
                    </span>
                </div>
            ),
        },
    ];

    return (
        <div className="flex flex-col gap-6">
            {/* Payment Breakdown Strip */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                {report.paymentBreakdown.map((item) => (
                    <Card key={item.label} className="border shadow-xs bg-card">
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs">
                                {item.label}
                            </CardDescription>
                            <CardTitle className="text-lg font-semibold tabular-nums">
                                {formatInr(item.amount)}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                ))}
            </div>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Dispensary Receipts &amp; Clinic Use Register
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.records}
                        columns={txCols}
                        getRowKey={(r) => String(r.id)}
                        searchPlaceholder="Search receipt #, patient, doctor, or staff..."
                        searchableText={(r) =>
                            `${r.receiptNumber} ${r.patientName} ${r.doctorName} ${r.dispensedBy} ${r.itemsSummary}`
                        }
                    />
                </CardContent>
            </Card>

            <Card className="border shadow-xs bg-card">
                <CardHeader className="pb-2">
                    <CardTitle className="text-sm font-medium">
                        Current Stock Valuation &amp; Expiry Status
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <ReportTable
                        data={report.stockSummary}
                        columns={stockCols}
                        getRowKey={(r) => String(r.id)}
                        searchPlaceholder="Search SKU, item name, or category..."
                        searchableText={(r) => `${r.sku} ${r.name} ${r.category}`}
                    />
                </CardContent>
            </Card>
        </div>
    );
}
