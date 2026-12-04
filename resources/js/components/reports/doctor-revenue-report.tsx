import * as React from "react";
import { Link } from "@inertiajs/react";
import { IndianRupeeIcon } from "lucide-react";
import { Bar, BarChart, CartesianGrid, Tooltip, XAxis, YAxis } from "recharts";

import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import { ChartContainer } from "@/components/ui/chart";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { ReportTable, type ReportTableColumn } from "@/components/reports/report-table";
import { cn } from "@/lib/utils";
import type {
    DoctorRevenueReport,
    PaymentTabKey,
    RevenueCaseRecord,
    RevenueDoctorAggregate,
} from "@/types/report";

function formatInr(amount: number): string {
    return `₹${Number(amount || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

function getInitials(name: string): string {
    return (
        name
            .replace(/^Dr\.?\s+/i, "")
            .split(" ")
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0])
            .join("")
            .toUpperCase() || "DR"
    );
}

interface DoctorRevenueReportViewProps {
    report: DoctorRevenueReport;
    activePaymentTab: PaymentTabKey;
    selectedDoctorId: string | null;
    onPaymentTabChange: (tab: PaymentTabKey) => void;
    onDoctorSelect: (doctorId: string | null) => void;
}

export function DoctorRevenueReportView({
    report,
    activePaymentTab,
    selectedDoctorId,
    onPaymentTabChange,
    onDoctorSelect,
}: DoctorRevenueReportViewProps) {
    const tabOrder: PaymentTabKey[] = [
        "paid",
        "partially_paid",
        "pending",
        "lost",
    ];
    const currentTab =
        report.paymentTabs[activePaymentTab] ?? report.paymentTabs.paid;

    const chartData = React.useMemo(
        () =>
            report.doctorSummary.map((doc) => ({
                name: doc.name.replace(/^Dr\.?\s+/i, "Dr. "),
                paid: doc.paidValue,
                partialCollected: doc.partially_paidValue,
                pendingAndDue: doc.pendingValue + doc.balanceDue,
            })),
        [report.doctorSummary],
    );

    const caseColumns = React.useMemo<ReportTableColumn<RevenueCaseRecord>[]>(
        () => [
            {
                key: "patient",
                header: "Patient",
                render: (row) => (
                    <div className="flex flex-col">
                        <Link
                            href={`/leads/${row.id}`}
                            prefetch
                            className="font-medium text-foreground hover:underline"
                        >
                            {row.patientName}
                        </Link>
                        <span className="text-[11px] text-muted-foreground">
                            {row.phone}
                        </span>
                    </div>
                ),
            },
            {
                key: "doctor",
                header: "Specialist",
                render: (row) => (
                    <div className="flex flex-col">
                        <span className="font-medium text-foreground">
                            {row.doctorName}
                        </span>
                        <span className="text-[11px] text-muted-foreground">
                            {row.department}
                        </span>
                    </div>
                ),
            },
            {
                key: "service",
                header: "Service",
                render: (row) => (
                    <span className="text-foreground/90">{row.service}</span>
                ),
            },
            {
                key: "stage",
                header: "Stage",
                render: (row) => (
                    <Badge variant="outline" className="text-[11px] font-normal">
                        {row.status}
                    </Badge>
                ),
            },
            {
                key: "totalValue",
                header: "Total Value",
                align: "right",
                render: (row) => (
                    <span className="font-medium text-foreground">
                        {formatInr(row.totalValue)}
                    </span>
                ),
            },
            {
                key: "paidAmount",
                header: "Paid Amount",
                align: "right",
                render: (row) => (
                    <span className="text-emerald-700 dark:text-emerald-400 font-medium">
                        {formatInr(row.paidAmount)}
                    </span>
                ),
            },
            {
                key: "balanceDue",
                header: "Balance Due",
                align: "right",
                render: (row) => (
                    <span
                        className={
                            row.balanceDue > 0
                                ? "text-amber-700 dark:text-amber-400 font-medium"
                                : "text-muted-foreground"
                        }
                    >
                        {formatInr(row.balanceDue)}
                    </span>
                ),
            },
            {
                key: "createdAt",
                header: "Date",
                render: (row) => (
                    <span className="text-muted-foreground tabular-nums">
                        {row.createdAt}
                    </span>
                ),
            },
        ],
        [],
    );

    const summaryColumns = React.useMemo<
        ReportTableColumn<RevenueDoctorAggregate>[]
    >(
        () => [
            {
                key: "doctor",
                header: "Specialist",
                render: (row) => (
                    <div className="flex items-center gap-2">
                        <span className="font-medium text-foreground">
                            {row.name}
                        </span>
                        {!row.is_active && (
                            <Badge variant="secondary" className="text-[10px]">
                                Inactive
                            </Badge>
                        )}
                    </div>
                ),
            },
            {
                key: "department",
                header: "Department",
                render: (row) => (
                    <span className="text-muted-foreground">{row.specialty}</span>
                ),
            },
            {
                key: "paid",
                header: "Paid Settled",
                align: "right",
                render: (row) => formatInr(row.paidValue),
            },
            {
                key: "partial",
                header: "Partial Collected",
                align: "right",
                render: (row) => formatInr(row.partially_paidValue),
            },
            {
                key: "due",
                header: "Balance Due",
                align: "right",
                render: (row) => formatInr(row.balanceDue),
            },
            {
                key: "pending",
                header: "Pending Receivables",
                align: "right",
                render: (row) => formatInr(row.pendingValue),
            },
            {
                key: "lost",
                header: "Lost Cases",
                align: "right",
                render: (row) => formatInr(row.lostValue),
            },
            {
                key: "collected",
                header: "Total Collected",
                align: "right",
                render: (row) => (
                    <span className="font-semibold text-foreground">
                        {formatInr(row.totalCollected)}
                    </span>
                ),
            },
        ],
        [],
    );

    return (
        <div className="flex flex-col gap-6">
            {/* Payment Status Sub-Tabs: Paid, Partially Paid, Pending, Lost */}
            <Card className="border shadow-xs bg-card">
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between pb-3 border-b">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <IndianRupeeIcon className="size-5" strokeWidth={1.5} />
                        </div>
                        <div>
                            <CardTitle className="text-base font-semibold text-foreground">
                                Doctor-Wise Revenue Breakdown
                            </CardTitle>
                            <CardDescription className="text-xs text-muted-foreground">
                                Separated by payment status. Click a specialist card to filter this report.
                            </CardDescription>
                        </div>
                    </div>

                    <Tabs
                        value={activePaymentTab}
                        onValueChange={(val) => {
                            if (val) onPaymentTabChange(val as PaymentTabKey);
                        }}
                    >
                        <TabsList className="h-9 flex-wrap">
                            {tabOrder.map((key) => {
                                const tabItem = report.paymentTabs[key];
                                const figure =
                                    key === "partially_paid"
                                        ? tabItem.collectedAmount
                                        : tabItem.totalValue;
                                return (
                                    <TabsTrigger
                                        key={key}
                                        value={key}
                                        className="text-xs px-3 gap-1.5"
                                    >
                                        <span>{tabItem.label}</span>
                                        <span className="text-[11px] text-muted-foreground tabular-nums">
                                            ({tabItem.count} · {formatInr(figure)})
                                        </span>
                                    </TabsTrigger>
                                );
                            })}
                        </TabsList>
                    </Tabs>
                </CardHeader>

                <CardContent className="pt-5 flex flex-col gap-5">
                    {activePaymentTab === "partially_paid" && (
                        <div className="rounded-lg border border-amber-200 dark:border-amber-900/50 bg-amber-50/50 dark:bg-amber-950/20 px-4 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2">
                            <span className="text-foreground/90">
                                Partially Paid totals separate{" "}
                                <strong>Collected ({formatInr(currentTab.collectedAmount)})</strong>{" "}
                                from{" "}
                                <strong>Remaining Balance Due ({formatInr(currentTab.balanceDue)})</strong>{" "}
                                out of {formatInr(currentTab.totalValue)} billed.
                            </span>
                        </div>
                    )}

                    {/* Doctor Breakdown Cards for Selected Payment Tab */}
                    {currentTab.doctors.length > 0 ? (
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {currentTab.doctors.map((doc) => {
                                const isSelected =
                                    selectedDoctorId !== null &&
                                    selectedDoctorId === doc.id;
                                const primaryAmount =
                                    activePaymentTab === "partially_paid"
                                        ? doc.collectedAmount
                                        : doc.totalValue;
                                const barColor =
                                    activePaymentTab === "paid"
                                        ? "bg-emerald-600 dark:bg-emerald-500"
                                        : activePaymentTab === "partially_paid"
                                          ? "bg-amber-500"
                                          : activePaymentTab === "pending"
                                            ? "bg-sky-600"
                                            : "bg-zinc-500";

                                return (
                                    <button
                                        key={doc.key}
                                        type="button"
                                        onClick={() =>
                                            onDoctorSelect(
                                                isSelected ? null : doc.id,
                                            )
                                        }
                                        className={cn(
                                            "flex flex-col justify-between p-4 rounded-xl border text-left transition-colors cursor-pointer",
                                            isSelected
                                                ? "border-primary bg-primary/5 ring-2 ring-primary/20"
                                                : "border-border/70 bg-muted/20 hover:border-primary/40 hover:bg-muted/40",
                                        )}
                                    >
                                        <div className="flex flex-col gap-2 w-full">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground font-medium text-xs border">
                                                        {getInitials(doc.name)}
                                                    </div>
                                                    <div className="min-w-0">
                                                        <div className="font-medium text-xs text-foreground truncate">
                                                            {doc.name}
                                                            {!doc.is_active && (
                                                                <span className="ml-1 text-[10px] text-muted-foreground">
                                                                    (Inactive)
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div className="text-[11px] text-muted-foreground truncate">
                                                            {doc.specialty}
                                                        </div>
                                                    </div>
                                                </div>
                                                {isSelected && (
                                                    <Badge className="text-[10px] shrink-0">
                                                        Filtered
                                                    </Badge>
                                                )}
                                            </div>

                                            <div className="mt-2">
                                                <div className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                                    {formatInr(primaryAmount)}
                                                </div>
                                                {activePaymentTab ===
                                                    "partially_paid" && (
                                                    <div className="text-[11px] text-amber-700 dark:text-amber-400 tabular-nums mt-0.5">
                                                        Balance due:{" "}
                                                        {formatInr(
                                                            doc.balanceDue,
                                                        )}
                                                    </div>
                                                )}
                                                <div className="flex items-center justify-between text-[11px] text-muted-foreground mt-1.5">
                                                    <span>
                                                        Share of{" "}
                                                        {currentTab.label}
                                                    </span>
                                                    <span className="font-medium text-foreground tabular-nums">
                                                        {doc.sharePercent}%
                                                    </span>
                                                </div>
                                                <div className="w-full bg-muted rounded-full h-1.5 mt-1 overflow-hidden">
                                                    <div
                                                        className={`h-1.5 rounded-full ${barColor}`}
                                                        style={{
                                                            width: `${Math.max(
                                                                doc.sharePercent,
                                                                primaryAmount >
                                                                    0
                                                                    ? 4
                                                                    : 0,
                                                            )}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between pt-3 mt-3 border-t border-border/60 text-[11px] text-muted-foreground w-full tabular-nums">
                                            <span>
                                                {doc.casesCount}{" "}
                                                {doc.casesCount === 1
                                                    ? "Case"
                                                    : "Cases"}
                                            </span>
                                            <span>
                                                Fee: ₹
                                                {Number(
                                                    doc.consultationFee,
                                                ).toLocaleString()}
                                            </span>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="rounded-lg border border-dashed p-8 text-center text-xs text-muted-foreground">
                            No {currentTab.label.toLowerCase()} cases found for
                            the active filters.
                        </div>
                    )}

                    {/* Detailed Line Items Table for Selected Tab */}
                    <div className="pt-2">
                        <h3 className="text-sm font-medium text-foreground mb-3">
                            {currentTab.label} Cases ({currentTab.count})
                        </h3>
                        <ReportTable
                            data={currentTab.records}
                            columns={caseColumns}
                            getRowKey={(row) => row.id}
                            searchPlaceholder="Search patient, doctor, or service..."
                            searchableText={(row) =>
                                `${row.patientName} ${row.doctorName} ${row.service} ${row.department} ${row.phone}`
                            }
                            emptyMessage={`No ${currentTab.label.toLowerCase()} records match these filters.`}
                        />
                    </div>
                </CardContent>
            </Card>

            {/* Doctor Comparison Chart + Cross-Status Summary Table */}
            <div className="grid grid-cols-1 lg:grid-cols-5 gap-6">
                <Card className="lg:col-span-2 border shadow-xs bg-card">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            Collected vs. Receivables by Doctor
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Comparison of settled Paid, Partial deposits, and Pending/Due balances.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {chartData.length > 0 ? (
                            <ChartContainer
                                config={{
                                    paid: {
                                        label: "Paid Settled",
                                        color: "#059669",
                                    },
                                    partialCollected: {
                                        label: "Partial Collected",
                                        color: "#d97706",
                                    },
                                    pendingAndDue: {
                                        label: "Pending & Due",
                                        color: "#64748b",
                                    },
                                }}
                                className="h-[260px] w-full"
                            >
                                <BarChart
                                    data={chartData}
                                    margin={{ left: 8, right: 8, top: 8 }}
                                >
                                    <CartesianGrid
                                        vertical={false}
                                        strokeDasharray="3 3"
                                    />
                                    <XAxis
                                        dataKey="name"
                                        tickLine={false}
                                        axisLine={false}
                                        tick={{ fontSize: 11 }}
                                    />
                                    <YAxis
                                        tickLine={false}
                                        axisLine={false}
                                        tick={{ fontSize: 11 }}
                                    />
                                    <Tooltip />
                                    <Bar
                                        dataKey="paid"
                                        stackId="rev"
                                        fill="#059669"
                                        radius={[0, 0, 0, 0]}
                                    />
                                    <Bar
                                        dataKey="partialCollected"
                                        stackId="rev"
                                        fill="#d97706"
                                        radius={[0, 0, 0, 0]}
                                    />
                                    <Bar
                                        dataKey="pendingAndDue"
                                        stackId="rev"
                                        fill="#64748b"
                                        radius={[4, 4, 0, 0]}
                                    />
                                </BarChart>
                            </ChartContainer>
                        ) : (
                            <div className="h-[220px] flex items-center justify-center text-xs text-muted-foreground">
                                No chart data for current filters.
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="lg:col-span-3 border shadow-xs bg-card">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm font-medium">
                            All-Status Doctor Comparison
                        </CardTitle>
                        <CardDescription className="text-xs">
                            Totals across Paid, Partially Paid, Pending, and Lost cases.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ReportTable
                            data={report.doctorSummary}
                            columns={summaryColumns}
                            getRowKey={(row) => row.key}
                            pageSize={8}
                        />
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
