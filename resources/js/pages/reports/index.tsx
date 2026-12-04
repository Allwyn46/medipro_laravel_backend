import * as React from "react";
import { router } from "@inertiajs/react";
import {
    ActivityIcon,
    CalendarIcon,
    FileChartColumnIcon,
    FileSpreadsheetIcon,
    FileTextIcon,
    FilterXIcon,
    GitBranchIcon,
    IndianRupeeIcon,
    PackageIcon,
    UsersIcon,
} from "lucide-react";

import {
    exportPdf,
    exportXlsx,
    index as reportsIndex,
} from "@/actions/App/Http/Controllers/ReportController";
import { DoctorRevenueReportView } from "@/components/reports/doctor-revenue-report";
import {
    ActivityAuditReportView,
    AppointmentsReportView,
    DemographicsReportView,
    DocumentsReportView,
    InventoryReportView,
    PipelineReportView,
} from "@/components/reports/module-reports";
import { Button } from "@/components/ui/button";
import {
    Card,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import Layout from "../layout/Layout";
import type {
    AnyClinicReport,
    PaymentTabKey,
    ReportFilterOptions,
    ReportFilters,
    ReportTabKey,
} from "@/types/report";

interface ReportsPageProps {
    filters: ReportFilters;
    filterOptions: ReportFilterOptions;
    report: AnyClinicReport;
}

function formatDateLocal(d: Date): string {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

export default function ReportsPage({
    filters,
    filterOptions,
    report,
}: ReportsPageProps) {
    const buildQuery = React.useCallback(
        (overrides: Partial<ReportFilters> = {}) => {
            const merged = { ...filters, ...overrides };
            const params: Record<string, string> = {
                tab: merged.tab,
            };

            if (merged.tab === "revenue" && merged.payment_status) {
                params.payment_status = merged.payment_status;
            }
            if (merged.from) params.from = merged.from;
            if (merged.to) params.to = merged.to;
            if (merged.doctor_id) params.doctor_id = merged.doctor_id;
            if (merged.department) params.department = merged.department;
            if (merged.tab === "documents" && merged.doc_status) {
                params.doc_status = merged.doc_status;
            }

            return params;
        },
        [filters],
    );

    const navigateFilters = React.useCallback(
        (overrides: Partial<ReportFilters>) => {
            const query = buildQuery(overrides);
            router.get(reportsIndex.url({ query }), {}, {
                preserveState: true,
                preserveScroll: true,
            });
        },
        [buildQuery],
    );

    const applyPreset = (
        preset: "all" | "today" | "7d" | "month" | "last_month",
    ) => {
        const now = new Date();
        if (preset === "all") {
            navigateFilters({ from: null, to: null });
            return;
        }
        if (preset === "today") {
            const today = formatDateLocal(now);
            navigateFilters({ from: today, to: today });
            return;
        }
        if (preset === "7d") {
            const start = new Date(now);
            start.setDate(start.getDate() - 6);
            navigateFilters({
                from: formatDateLocal(start),
                to: formatDateLocal(now),
            });
            return;
        }
        if (preset === "month") {
            const start = new Date(now.getFullYear(), now.getMonth(), 1);
            navigateFilters({
                from: formatDateLocal(start),
                to: formatDateLocal(now),
            });
            return;
        }
        const prevStart = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const prevEnd = new Date(now.getFullYear(), now.getMonth(), 0);
        navigateFilters({
            from: formatDateLocal(prevStart),
            to: formatDateLocal(prevEnd),
        });
    };

    const hasActiveFilters = Boolean(
        filters.from ||
            filters.to ||
            filters.doctor_id ||
            filters.department ||
            (filters.tab === "documents" && filters.doc_status !== "active"),
    );

    const activeQuery = React.useMemo(() => buildQuery(), [buildQuery]);
    const xlsxDownloadUrl = exportXlsx.url({ query: activeQuery });
    const pdfDownloadUrl = exportPdf.url({ query: activeQuery });

    const moduleTabs: {
        key: ReportTabKey;
        label: string;
        icon: React.ReactNode;
    }[] = [
        {
            key: "revenue",
            label: "Doctor Revenue",
            icon: <IndianRupeeIcon className="size-3.5" />,
        },
        {
            key: "appointments",
            label: "Appointments",
            icon: <CalendarIcon className="size-3.5" />,
        },
        {
            key: "pipeline",
            label: "Pipeline & Sources",
            icon: <GitBranchIcon className="size-3.5" />,
        },
        {
            key: "documents",
            label: "Prescriptions & Docs",
            icon: <FileTextIcon className="size-3.5" />,
        },
        {
            key: "demographics",
            label: "Demographics & Intake",
            icon: <UsersIcon className="size-3.5" />,
        },
        {
            key: "activity",
            label: "Staff Audit",
            icon: <ActivityIcon className="size-3.5" />,
        },
        {
            key: "inventory",
            label: "Inventory & Dispensary",
            icon: <PackageIcon className="size-3.5" />,
        },
    ];

    return (
        <Layout title="Clinic Reports">
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Page Header & Direct Export Actions */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-start gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg border bg-muted/50 text-foreground">
                            <FileChartColumnIcon
                                className="size-5"
                                strokeWidth={1.5}
                            />
                        </div>
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                                Clinic Reports & Analytics
                            </h1>
                            <p className="text-xs text-muted-foreground mt-0.5">
                                {report.description}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            className="h-9 px-3 text-xs gap-1.5 cursor-pointer"
                            render={<a href={xlsxDownloadUrl} />}
                        >
                            <FileSpreadsheetIcon
                                className="size-4 text-emerald-600 dark:text-emerald-400"
                                strokeWidth={1.5}
                            />
                            <span>Export Excel (.xlsx)</span>
                        </Button>
                        <Button
                            size="sm"
                            className="h-9 px-3 text-xs gap-1.5 cursor-pointer"
                            render={<a href={pdfDownloadUrl} />}
                        >
                            <FileTextIcon className="size-4" strokeWidth={1.5} />
                            <span>Download PDF (.pdf)</span>
                        </Button>
                    </div>
                </div>

                {/* Shared Filter Bar */}
                <div className="rounded-xl border bg-card p-4 shadow-xs flex flex-col gap-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span className="text-xs font-medium text-muted-foreground mr-1">
                                Period:
                            </span>
                            <Button
                                type="button"
                                variant={
                                    !filters.from && !filters.to
                                        ? "secondary"
                                        : "ghost"
                                }
                                size="sm"
                                onClick={() => applyPreset("all")}
                                className="h-7 px-2.5 text-xs"
                            >
                                All Time
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => applyPreset("today")}
                                className="h-7 px-2.5 text-xs"
                            >
                                Today
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => applyPreset("7d")}
                                className="h-7 px-2.5 text-xs"
                            >
                                Last 7 Days
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => applyPreset("month")}
                                className="h-7 px-2.5 text-xs"
                            >
                                This Month
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => applyPreset("last_month")}
                                className="h-7 px-2.5 text-xs"
                            >
                                Last Month
                            </Button>
                        </div>

                        {hasActiveFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    navigateFilters({
                                        from: null,
                                        to: null,
                                        doctor_id: null,
                                        department: null,
                                        doc_status: "active",
                                    })
                                }
                                className="h-7 px-2.5 text-xs text-muted-foreground hover:text-foreground gap-1"
                            >
                                <FilterXIcon className="size-3.5" />
                                Clear Filters
                            </Button>
                        )}
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="flex flex-col gap-1.5">
                            <Label
                                htmlFor="report-from-date"
                                className="text-xs font-medium text-muted-foreground"
                            >
                                From Date
                            </Label>
                            <Input
                                id="report-from-date"
                                type="date"
                                value={filters.from || ""}
                                onChange={(e) =>
                                    navigateFilters({
                                        from: e.target.value || null,
                                    })
                                }
                                className="h-8 text-xs tabular-nums"
                            />
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label
                                htmlFor="report-to-date"
                                className="text-xs font-medium text-muted-foreground"
                            >
                                To Date
                            </Label>
                            <Input
                                id="report-to-date"
                                type="date"
                                min={filters.from || undefined}
                                value={filters.to || ""}
                                onChange={(e) =>
                                    navigateFilters({
                                        to: e.target.value || null,
                                    })
                                }
                                className="h-8 text-xs tabular-nums"
                            />
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label className="text-xs font-medium text-muted-foreground">
                                Specialist / Doctor
                            </Label>
                            <Select
                                value={filters.doctor_id || "all"}
                                onValueChange={(val) => {
                                    navigateFilters({
                                        doctor_id:
                                            !val || val === "all" ? null : val,
                                    });
                                }}
                            >
                                <SelectTrigger className="w-full h-8 text-xs">
                                    <SelectValue placeholder="All Specialists" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="all" className="text-xs">
                                            All Specialists
                                        </SelectItem>
                                        <SelectItem
                                            value="unassigned"
                                            className="text-xs"
                                        >
                                            Unassigned / Clinic General
                                        </SelectItem>
                                        {filterOptions.doctors.map((doc) => (
                                            <SelectItem
                                                key={doc.id}
                                                value={doc.id}
                                                className="text-xs"
                                            >
                                                {doc.name}
                                                {!doc.is_active
                                                    ? " (Inactive)"
                                                    : ""}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <Label className="text-xs font-medium text-muted-foreground">
                                Department / Specialty
                            </Label>
                            <Select
                                value={filters.department || "all"}
                                onValueChange={(val) => {
                                    navigateFilters({
                                        department:
                                            !val || val === "all" ? null : val,
                                    });
                                }}
                            >
                                <SelectTrigger className="w-full h-8 text-xs">
                                    <SelectValue placeholder="All Departments" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="all" className="text-xs">
                                            All Departments
                                        </SelectItem>
                                        {filterOptions.departments.map(
                                            (dept) => (
                                                <SelectItem
                                                    key={dept}
                                                    value={dept}
                                                    className="text-xs"
                                                >
                                                    {dept}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                {/* Six Report Module Tabs */}
                <Tabs
                    value={filters.tab}
                    onValueChange={(val) => {
                        if (val) {
                            navigateFilters({ tab: val as ReportTabKey });
                        }
                    }}
                    className="flex flex-col gap-5"
                >
                    <div className="overflow-x-auto pb-1">
                        <TabsList className="h-9 bg-muted/70 p-1">
                            {moduleTabs.map((item) => (
                                <TabsTrigger
                                    key={item.key}
                                    value={item.key}
                                    className="text-xs px-3 gap-1.5 cursor-pointer"
                                >
                                    {item.icon}
                                    <span>{item.label}</span>
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </div>

                    {/* Top 4 Summary Cards for Active Report */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        {report.summary.map((kpi) => (
                            <Card
                                key={kpi.label}
                                className="border shadow-xs bg-card"
                            >
                                <CardHeader className="py-4 px-5 gap-1">
                                    <CardDescription className="text-xs text-muted-foreground">
                                        {kpi.label}
                                    </CardDescription>
                                    <CardTitle className="text-2xl font-semibold tabular-nums text-foreground">
                                        {kpi.value}
                                    </CardTitle>
                                    {kpi.subtext && (
                                        <p className="text-[11px] text-muted-foreground mt-0.5">
                                            {kpi.subtext}
                                        </p>
                                    )}
                                </CardHeader>
                            </Card>
                        ))}
                    </div>

                    {/* Active Module View */}
                    {report.key === "revenue" && (
                        <DoctorRevenueReportView
                            report={report}
                            activePaymentTab={filters.payment_status}
                            selectedDoctorId={filters.doctor_id}
                            onPaymentTabChange={(paymentStatus: PaymentTabKey) =>
                                navigateFilters({
                                    payment_status: paymentStatus,
                                })
                            }
                            onDoctorSelect={(doctorId) =>
                                navigateFilters({ doctor_id: doctorId })
                            }
                        />
                    )}
                    {report.key === "appointments" && (
                        <AppointmentsReportView report={report} />
                    )}
                    {report.key === "pipeline" && (
                        <PipelineReportView report={report} />
                    )}
                    {report.key === "documents" && (
                        <DocumentsReportView
                            report={report}
                            docStatus={filters.doc_status}
                            onDocStatusChange={(docStatus) =>
                                navigateFilters({ doc_status: docStatus })
                            }
                        />
                    )}
                    {report.key === "demographics" && (
                        <DemographicsReportView report={report} />
                    )}
                    {report.key === "activity" && (
                        <ActivityAuditReportView report={report} />
                    )}
                    {report.key === "inventory" && (
                        <InventoryReportView report={report} />
                    )}
                </Tabs>
            </div>
        </Layout>
    );
}
