<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\DispenseTransaction;
use App\Models\Doctor;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadDocument;
use App\Models\LeadFormField;
use App\Models\StockMovement;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ClinicReportService
{
    /**
     * Normalized stage lookup covering legacy and current CRM lead statuses.
     */
    private const STATUS_MAP = [
        'new' => 'New',
        'new patients' => 'New',
        'contacted' => 'Contacted',
        'contacted patients' => 'Contacted',
        'consultation scheduled' => 'Consultation Scheduled',
        'consultation booked' => 'Consultation Scheduled',
        'treatment plan sent' => 'Follow-up',
        'follow up patients' => 'Follow-up',
        'follow-up patients' => 'Follow-up',
        'won' => 'Confirmed / Won',
        'confirmed patients' => 'Confirmed / Won',
        'reschedule' => 'Reschedule',
        'lost' => 'Lost',
    ];

    /**
     * Get shared filter dropdown options (all doctors including inactive, and distinct departments).
     *
     * @return array{
     *     doctors: array<int, array<string, mixed>>,
     *     departments: array<int, string>
     * }
     */
    public function filterOptions(): array
    {
        $doctors = Doctor::query()
            ->orderBy('name')
            ->get(['id', 'name', 'specialty', 'room', 'consultation_fee', 'is_active'])
            ->map(fn (Doctor $doc): array => [
                'id' => (string) $doc->id,
                'name' => $doc->name,
                'specialty' => $doc->specialty ?: 'General',
                'room' => $doc->room,
                'consultation_fee' => (float) $doc->consultation_fee,
                'is_active' => (bool) $doc->is_active,
            ])
            ->values()
            ->all();

        $departments = Doctor::query()
            ->whereNotNull('specialty')
            ->where('specialty', '!=', '')
            ->distinct()
            ->orderBy('specialty')
            ->pluck('specialty')
            ->values()
            ->all();

        return [
            'doctors' => $doctors,
            'departments' => $departments,
        ];
    }

    /**
     * Build the requested report module payload using shared filter parameters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildReport(string $tab, array $filters): array
    {
        return match ($tab) {
            'appointments' => $this->appointmentsUtilization($filters),
            'pipeline' => $this->pipelineConversion($filters),
            'documents' => $this->prescriptionsDiagnostics($filters),
            'demographics' => $this->patientDemographics($filters),
            'activity' => $this->staffActivityAudit($filters),
            'inventory' => $this->inventoryDispensary($filters),
            default => $this->doctorRevenue($filters),
        };
    }

    /**
     * Report 1: Doctor-Wise Revenue with Paid, Partially Paid, Pending, and Lost tabs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function doctorRevenue(array $filters): array
    {
        [$doctorsById, $doctorsByName, $allDoctors] = $this->doctorLookup();
        $leads = $this->filteredLeads($filters, $doctorsById, $doctorsByName);

        // Count active appointments per doctor for utilization context on revenue cards
        $appointmentsByDoctor = [];
        foreach ($this->filteredAppointments($filters, $doctorsById, $doctorsByName) as $apt) {
            if ($apt['model']->status === 'Cancelled') {
                continue;
            }
            $key = $apt['_doc']['key'];
            $appointmentsByDoctor[$key] = ($appointmentsByDoctor[$key] ?? 0) + 1;
        }

        $buckets = [
            'paid' => [],
            'partially_paid' => [],
            'pending' => [],
            'lost' => [],
        ];

        foreach ($leads as $lead) {
            $isLost = $this->normalizeLeadStatus($lead->status) === 'Lost';
            if ($isLost) {
                $buckets['lost'][] = $lead;

                continue;
            }

            $paymentStatus = $lead->payment_status ?: 'Pending';
            if ($paymentStatus === 'Paid') {
                $buckets['paid'][] = $lead;
            } elseif ($paymentStatus === 'Partially Paid') {
                $buckets['partially_paid'][] = $lead;
            } else {
                $buckets['pending'][] = $lead;
            }
        }

        // Compute per-doctor comparison table across all payment states
        $doctorSummaryMap = $this->initializeDoctorBuckets($allDoctors, $filters);

        $tabsData = [];
        $tabLabels = [
            'paid' => 'Paid',
            'partially_paid' => 'Partially Paid',
            'pending' => 'Pending',
            'lost' => 'Lost',
        ];

        foreach ($buckets as $tabKey => $tabLeads) {
            $perDoc = $this->initializeDoctorBuckets($allDoctors, $filters);
            $tabValueTotal = 0.0;
            $tabCollectedTotal = 0.0;
            $tabBalanceTotal = 0.0;
            $records = [];

            foreach ($tabLeads as $lead) {
                $doc = $lead->_resolved_doc;
                $docKey = $doc['key'];

                $value = (float) $lead->value;
                $collected = match ($tabKey) {
                    'paid' => $value,
                    'partially_paid' => (float) $lead->paid_amount,
                    default => 0.0,
                };
                $balanceDue = $tabKey === 'partially_paid'
                    ? max(0.0, $value - $collected)
                    : ($tabKey === 'pending' ? $value : 0.0);

                $tabValueTotal += $value;
                $tabCollectedTotal += $collected;
                $tabBalanceTotal += $balanceDue;

                if (! isset($perDoc[$docKey])) {
                    $perDoc[$docKey] = $this->makeDoctorAggregateRow($doc);
                }
                if (! isset($doctorSummaryMap[$docKey])) {
                    $doctorSummaryMap[$docKey] = $this->makeDoctorAggregateRow($doc);
                }

                $perDoc[$docKey]['casesCount']++;
                $perDoc[$docKey]['totalValue'] += $value;
                $perDoc[$docKey]['collectedAmount'] += $collected;
                $perDoc[$docKey]['balanceDue'] += $balanceDue;

                $doctorSummaryMap[$docKey]['totalCases']++;
                $doctorSummaryMap[$docKey]['appointmentsCount'] = $appointmentsByDoctor[$docKey] ?? 0;
                $doctorSummaryMap[$docKey][$tabKey.'Value'] += $tabKey === 'partially_paid' ? $collected : $value;
                if ($tabKey === 'partially_paid') {
                    $doctorSummaryMap[$docKey]['partialBilledValue'] += $value;
                    $doctorSummaryMap[$docKey]['balanceDue'] += $balanceDue;
                }

                $records[] = [
                    'id' => $lead->id,
                    'patientName' => $lead->name,
                    'phone' => $lead->phone,
                    'email' => $lead->email,
                    'service' => $lead->service,
                    'doctorId' => $doc['id'],
                    'doctorName' => $doc['name'],
                    'department' => $doc['specialty'],
                    'status' => $this->normalizeLeadStatus($lead->status),
                    'rawStatus' => $lead->status,
                    'paymentStatus' => $lead->payment_status ?: 'Pending',
                    'totalValue' => round($value, 2),
                    'paidAmount' => round($collected, 2),
                    'balanceDue' => round($balanceDue, 2),
                    'createdAt' => (string) ($lead->createdAt ?? ''),
                    'source' => $lead->source,
                ];
            }

            // Compute doctor percentage share inside this tab and strip empty unassigned row
            $tabMetricBasis = $tabKey === 'partially_paid' ? $tabCollectedTotal : $tabValueTotal;
            $doctorRows = array_values(array_filter($perDoc, function (array $row): bool {
                return ! $row['isUnassigned'] || $row['casesCount'] > 0;
            }));

            foreach ($doctorRows as &$row) {
                $rowValue = $tabKey === 'partially_paid' ? $row['collectedAmount'] : $row['totalValue'];
                $row['totalValue'] = round($row['totalValue'], 2);
                $row['collectedAmount'] = round($row['collectedAmount'], 2);
                $row['balanceDue'] = round($row['balanceDue'], 2);
                $row['appointmentsCount'] = $appointmentsByDoctor[$row['key']] ?? 0;
                $row['sharePercent'] = $tabMetricBasis > 0
                    ? round(($rowValue / $tabMetricBasis) * 100, 1)
                    : 0.0;
            }
            unset($row);

            usort($doctorRows, fn (array $a, array $b): int => $b['totalValue'] <=> $a['totalValue']);

            $count = count($records);
            $tabsData[$tabKey] = [
                'key' => $tabKey,
                'label' => $tabLabels[$tabKey],
                'count' => $count,
                'totalValue' => round($tabValueTotal, 2),
                'collectedAmount' => round($tabCollectedTotal, 2),
                'balanceDue' => round($tabBalanceTotal, 2),
                'avgValue' => $count > 0 ? round($tabValueTotal / $count, 2) : 0.0,
                'doctors' => $doctorRows,
                'records' => $records,
            ];
        }

        $doctorSummary = array_values(array_filter($doctorSummaryMap, function (array $row): bool {
            return ! $row['isUnassigned'] || $row['totalCases'] > 0;
        }));

        foreach ($doctorSummary as &$sumRow) {
            $sumRow['appointmentsCount'] = $appointmentsByDoctor[$sumRow['key']] ?? 0;
            $sumRow['paidValue'] = round($sumRow['paidValue'], 2);
            $sumRow['partially_paidValue'] = round($sumRow['partially_paidValue'], 2);
            $sumRow['partialBilledValue'] = round($sumRow['partialBilledValue'], 2);
            $sumRow['balanceDue'] = round($sumRow['balanceDue'], 2);
            $sumRow['pendingValue'] = round($sumRow['pendingValue'], 2);
            $sumRow['lostValue'] = round($sumRow['lostValue'], 2);
            $sumRow['totalCollected'] = round($sumRow['paidValue'] + $sumRow['partially_paidValue'], 2);
        }
        unset($sumRow);

        usort($doctorSummary, fn (array $a, array $b): int => $b['totalCollected'] <=> $a['totalCollected']);

        $totalSettled = $tabsData['paid']['totalValue'];
        $totalPartialCollected = $tabsData['partially_paid']['collectedAmount'];
        $totalPartialBalance = $tabsData['partially_paid']['balanceDue'];
        $totalPending = $tabsData['pending']['totalValue'];
        $totalLost = $tabsData['lost']['totalValue'];

        return [
            'key' => 'revenue',
            'title' => 'Doctor-Wise Revenue & Payment Breakdown',
            'description' => 'Separated clinical billings across Paid, Partially Paid, Pending receivables, and Lost cases.',
            'summary' => [
                [
                    'label' => 'Collected Revenue',
                    'value' => $this->formatInr($totalSettled + $totalPartialCollected),
                    'subtext' => 'Settled Paid + Partial deposits',
                ],
                [
                    'label' => 'Fully Paid Cases',
                    'value' => $this->formatInr($totalSettled),
                    'subtext' => "{$tabsData['paid']['count']} settled cases",
                ],
                [
                    'label' => 'Pending & Balance Due',
                    'value' => $this->formatInr($totalPending + $totalPartialBalance),
                    'subtext' => "{$tabsData['pending']['count']} pending, {$tabsData['partially_paid']['count']} partial",
                ],
                [
                    'label' => 'Lost Pipeline Value',
                    'value' => $this->formatInr($totalLost),
                    'subtext' => "{$tabsData['lost']['count']} lost cases isolated",
                ],
            ],
            'doctorSummary' => $doctorSummary,
            'paymentTabs' => $tabsData,
        ];
    }

    /**
     * Report 2: Appointments & Schedule Utilization.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function appointmentsUtilization(array $filters): array
    {
        [$doctorsById, $doctorsByName, $allDoctors] = $this->doctorLookup();
        $appointments = $this->filteredAppointments($filters, $doctorsById, $doctorsByName);

        $total = count($appointments);
        $confirmedOrCompleted = 0;
        $cancelledCount = 0;
        $pendingOrAwaiting = 0;
        $rescheduleCount = 0;
        $totalMinutes = 0;

        $statusCounts = [];
        $typeCounts = [];
        $doctorUtilization = $this->initializeSimpleDoctorMap($allDoctors, $filters);
        $records = [];

        foreach ($appointments as $item) {
            /** @var Appointment $apt */
            $apt = $item['model'];
            $doc = $item['_doc'];
            $status = $apt->status ?: 'Pending';
            $type = $apt->type ?: 'Initial Consultation';
            $minutes = $this->parseDurationMinutes($apt->duration);

            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;

            if (in_array($status, ['Confirmed', 'Completed', 'In Progress', 'Scheduled'], true)) {
                $confirmedOrCompleted++;
                $totalMinutes += $minutes;
            } elseif ($status === 'Cancelled') {
                $cancelledCount++;
            } elseif ($status === 'Reschedule') {
                $rescheduleCount++;
            } else {
                $pendingOrAwaiting++;
            }

            $docKey = $doc['key'];
            if (! isset($doctorUtilization[$docKey])) {
                $doctorUtilization[$docKey] = [
                    'key' => $docKey,
                    'id' => $doc['id'],
                    'name' => $doc['name'],
                    'specialty' => $doc['specialty'],
                    'room' => $doc['room'] ?: 'Suite 1',
                    'is_active' => $doc['is_active'],
                    'isUnassigned' => $doc['isUnassigned'],
                    'total' => 0,
                    'confirmed' => 0,
                    'pending' => 0,
                    'cancelled' => 0,
                    'minutes' => 0,
                ];
            }

            $doctorUtilization[$docKey]['total']++;
            if (in_array($status, ['Confirmed', 'Completed', 'In Progress', 'Scheduled'], true)) {
                $doctorUtilization[$docKey]['confirmed']++;
                $doctorUtilization[$docKey]['minutes'] += $minutes;
            } elseif ($status === 'Cancelled') {
                $doctorUtilization[$docKey]['cancelled']++;
            } else {
                $doctorUtilization[$docKey]['pending']++;
            }

            $records[] = [
                'id' => $apt->id,
                'patientName' => $apt->patient_name,
                'patientPhone' => $apt->patient_phone,
                'service' => $apt->service,
                'doctorName' => $doc['name'],
                'department' => $doc['specialty'],
                'resolvedDate' => $item['resolvedDate']->format('Y-m-d'),
                'rawDate' => $apt->date,
                'time' => $apt->time,
                'status' => $status,
                'confirmationStatus' => $apt->confirmation_status,
                'type' => $type,
                'room' => $apt->room ?: ($doc['room'] ?: 'Suite 1'),
                'duration' => $apt->duration ?: '45 mins',
                'minutes' => $minutes,
                'source' => $apt->source ?: 'Website Booking',
            ];
        }

        $doctorRows = array_values(array_filter($doctorUtilization, fn (array $r): bool => ! $r['isUnassigned'] || $r['total'] > 0));
        foreach ($doctorRows as &$row) {
            $row['hours'] = round($row['minutes'] / 60, 1);
            $row['confirmationRate'] = $row['total'] > 0
                ? round(($row['confirmed'] / $row['total']) * 100, 1)
                : 0.0;
        }
        unset($row);
        usort($doctorRows, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        $statusBreakdown = [];
        foreach ($statusCounts as $label => $count) {
            $statusBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }
        usort($statusBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $typeBreakdown = [];
        foreach ($typeCounts as $label => $count) {
            $typeBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }
        usort($typeBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $confirmationRate = $total > 0 ? round(($confirmedOrCompleted / $total) * 100, 1) : 0.0;
        $cancellationRate = $total > 0 ? round(($cancelledCount / $total) * 100, 1) : 0.0;
        $totalHours = round($totalMinutes / 60, 1);

        return [
            'key' => 'appointments',
            'title' => 'Appointments & Schedule Utilization',
            'description' => 'Consultation volume, confirmation vs. cancellation rates, appointment mix, and scheduled clinician hours.',
            'summary' => [
                [
                    'label' => 'Total Appointments',
                    'value' => (string) $total,
                    'subtext' => "{$pendingOrAwaiting} awaiting / pending, {$rescheduleCount} reschedule",
                ],
                [
                    'label' => 'Confirmed / Active Rate',
                    'value' => "{$confirmationRate}%",
                    'subtext' => "{$confirmedOrCompleted} confirmed or completed",
                ],
                [
                    'label' => 'Cancellation Rate',
                    'value' => "{$cancellationRate}%",
                    'subtext' => "{$cancelledCount} cancelled bookings",
                ],
                [
                    'label' => 'Scheduled Clinical Time',
                    'value' => "{$totalHours} hrs",
                    'subtext' => "{$totalMinutes} total booked minutes",
                ],
            ],
            'statusBreakdown' => $statusBreakdown,
            'typeBreakdown' => $typeBreakdown,
            'doctorBreakdown' => $doctorRows,
            'records' => $records,
        ];
    }

    /**
     * Report 3: Pipeline & Referral Conversion.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function pipelineConversion(array $filters): array
    {
        [$doctorsById, $doctorsByName] = $this->doctorLookup();
        $leads = $this->filteredLeads($filters, $doctorsById, $doctorsByName);

        $orderedStages = [
            'New',
            'Contacted',
            'Consultation Scheduled',
            'Follow-up',
            'Confirmed / Won',
            'Reschedule',
            'Lost',
        ];

        $stageStats = [];
        foreach ($orderedStages as $stage) {
            $stageStats[$stage] = ['stage' => $stage, 'count' => 0, 'value' => 0.0];
        }

        $sourceStats = [];
        $records = [];
        $totalLeads = count($leads);
        $wonCount = 0;
        $lostCount = 0;
        $totalPipelineValue = 0.0;
        $wonValue = 0.0;

        foreach ($leads as $lead) {
            $stage = $this->normalizeLeadStatus($lead->status);
            $source = trim((string) ($lead->source ?: 'Direct / Unknown'));
            $value = (float) $lead->value;
            $doc = $lead->_resolved_doc;

            if (! isset($stageStats[$stage])) {
                $stageStats[$stage] = ['stage' => $stage, 'count' => 0, 'value' => 0.0];
            }
            $stageStats[$stage]['count']++;
            $stageStats[$stage]['value'] += $value;
            $totalPipelineValue += $value;

            if ($stage === 'Confirmed / Won') {
                $wonCount++;
                $wonValue += $value;
            } elseif ($stage === 'Lost') {
                $lostCount++;
            }

            if (! isset($sourceStats[$source])) {
                $sourceStats[$source] = [
                    'source' => $source,
                    'leadsCount' => 0,
                    'wonCount' => 0,
                    'lostCount' => 0,
                    'pipelineValue' => 0.0,
                    'wonValue' => 0.0,
                ];
            }
            $sourceStats[$source]['leadsCount']++;
            $sourceStats[$source]['pipelineValue'] += $value;
            if ($stage === 'Confirmed / Won') {
                $sourceStats[$source]['wonCount']++;
                $sourceStats[$source]['wonValue'] += $value;
            } elseif ($stage === 'Lost') {
                $sourceStats[$source]['lostCount']++;
            }

            $records[] = [
                'id' => $lead->id,
                'patientName' => $lead->name,
                'service' => $lead->service,
                'doctorName' => $doc['name'],
                'department' => $doc['specialty'],
                'stage' => $stage,
                'rawStatus' => $lead->status,
                'priority' => $lead->priority,
                'source' => $source,
                'value' => round($value, 2),
                'paymentStatus' => $lead->payment_status ?: 'Pending',
                'createdAt' => (string) ($lead->createdAt ?? ''),
            ];
        }

        $stageBreakdown = [];
        foreach ($stageStats as $row) {
            $row['value'] = round($row['value'], 2);
            $row['sharePercent'] = $totalLeads > 0 ? round(($row['count'] / $totalLeads) * 100, 1) : 0.0;
            $stageBreakdown[] = $row;
        }

        $sourceBreakdown = [];
        foreach ($sourceStats as $row) {
            $row['pipelineValue'] = round($row['pipelineValue'], 2);
            $row['wonValue'] = round($row['wonValue'], 2);
            $row['conversionRate'] = $row['leadsCount'] > 0
                ? round(($row['wonCount'] / $row['leadsCount']) * 100, 1)
                : 0.0;
            $sourceBreakdown[] = $row;
        }
        usort($sourceBreakdown, fn (array $a, array $b): int => $b['leadsCount'] <=> $a['leadsCount']);

        $conversionRate = $totalLeads > 0 ? round(($wonCount / $totalLeads) * 100, 1) : 0.0;
        $dropOffRate = $totalLeads > 0 ? round(($lostCount / $totalLeads) * 100, 1) : 0.0;

        return [
            'key' => 'pipeline',
            'title' => 'Patient Pipeline & Referral Source Conversion',
            'description' => 'Normalized lead funnel stages, conversion velocity, and acquisition channel ROI.',
            'summary' => [
                [
                    'label' => 'Total Patient Leads',
                    'value' => (string) $totalLeads,
                    'subtext' => 'Filtered intake inquiries',
                ],
                [
                    'label' => 'Confirmed Conversion',
                    'value' => "{$conversionRate}%",
                    'subtext' => "{$wonCount} confirmed patients",
                ],
                [
                    'label' => 'Confirmed Pipeline Value',
                    'value' => $this->formatInr($wonValue),
                    'subtext' => 'Of '.$this->formatInr($totalPipelineValue).' total quoted',
                ],
                [
                    'label' => 'Lost / Drop-off Rate',
                    'value' => "{$dropOffRate}%",
                    'subtext' => "{$lostCount} lost inquiries",
                ],
            ],
            'stageBreakdown' => $stageBreakdown,
            'sourceBreakdown' => $sourceBreakdown,
            'records' => $records,
        ];
    }

    /**
     * Report 4: Prescriptions & Diagnostic Documents.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function prescriptionsDiagnostics(array $filters): array
    {
        [$doctorsById, $doctorsByName] = $this->doctorLookup();
        $docStatusFilter = $filters['doc_status'] ?? 'active';

        $allDocs = LeadDocument::with(['lead', 'uploader', 'voider'])
            ->latest()
            ->get();

        $activeTotalAll = 0;
        $voidedTotalAll = 0;
        $categoryStats = [];
        $doctorStats = [];
        $totalBytes = 0;
        $records = [];

        foreach ($allDocs as $doc) {
            $lead = $doc->lead;
            $resolvedDoc = $lead
                ? $this->resolveRecordDoctor($lead, $doctorsById, $doctorsByName)
                : $this->unassignedDoctor();

            if (! $this->matchesFilters($resolvedDoc, $doc->created_at, $filters)) {
                continue;
            }

            if ($doc->status === 'voided') {
                $voidedTotalAll++;
            } else {
                $activeTotalAll++;
            }

            if ($docStatusFilter !== 'all' && $doc->status !== $docStatusFilter) {
                continue;
            }

            $category = $doc->category ?: 'Uncategorized';
            $bytes = (int) $doc->file_size;
            $totalBytes += $bytes;

            if (! isset($categoryStats[$category])) {
                $categoryStats[$category] = [
                    'category' => $category,
                    'count' => 0,
                    'totalBytes' => 0,
                ];
            }
            $categoryStats[$category]['count']++;
            $categoryStats[$category]['totalBytes'] += $bytes;

            $docKey = $resolvedDoc['key'];
            if (! isset($doctorStats[$docKey])) {
                $doctorStats[$docKey] = [
                    'doctorName' => $resolvedDoc['name'],
                    'department' => $resolvedDoc['specialty'],
                    'count' => 0,
                    'totalBytes' => 0,
                ];
            }
            $doctorStats[$docKey]['count']++;
            $doctorStats[$docKey]['totalBytes'] += $bytes;

            $records[] = [
                'id' => $doc->id,
                'leadId' => $doc->lead_id,
                'patientName' => $lead?->name ?? "Patient #{$doc->lead_id}",
                'doctorName' => $resolvedDoc['name'],
                'department' => $resolvedDoc['specialty'],
                'category' => $category,
                'originalName' => $doc->original_name,
                'mimeType' => $doc->mime_type,
                'fileSize' => $bytes,
                'formattedSize' => $doc->formattedSize,
                'status' => $doc->status,
                'voidedReason' => $doc->voided_reason,
                'uploadedBy' => $doc->uploader?->name ?? 'System',
                'voidedBy' => $doc->voider?->name,
                'createdAt' => $doc->created_at?->format('Y-m-d H:i') ?? '',
                'downloadUrl' => $doc->downloadUrl,
                'streamUrl' => $doc->streamUrl,
            ];
        }

        $categoryBreakdown = [];
        $matchedCount = count($records);
        foreach ($categoryStats as $row) {
            $row['formattedSize'] = $this->formatBytes($row['totalBytes']);
            $row['sharePercent'] = $matchedCount > 0 ? round(($row['count'] / $matchedCount) * 100, 1) : 0.0;
            $categoryBreakdown[] = $row;
        }
        usort($categoryBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $doctorBreakdown = array_values($doctorStats);
        foreach ($doctorBreakdown as &$dRow) {
            $dRow['formattedSize'] = $this->formatBytes($dRow['totalBytes']);
        }
        unset($dRow);
        usort($doctorBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'key' => 'documents',
            'title' => 'Prescriptions & Diagnostic Documents',
            'description' => 'Uploaded clinical X-rays, blood panels, prescriptions, and voided record audit trail.',
            'summary' => [
                [
                    'label' => 'Shown Documents',
                    'value' => (string) $matchedCount,
                    'subtext' => 'Filter: '.ucfirst($docStatusFilter),
                ],
                [
                    'label' => 'Active Records',
                    'value' => (string) $activeTotalAll,
                    'subtext' => 'Valid clinical attachments',
                ],
                [
                    'label' => 'Voided Records',
                    'value' => (string) $voidedTotalAll,
                    'subtext' => 'Flagged / superseded uploads',
                ],
                [
                    'label' => 'Storage Volume',
                    'value' => $this->formatBytes($totalBytes),
                    'subtext' => count($categoryBreakdown).' diagnostic categories',
                ],
            ],
            'categoryBreakdown' => $categoryBreakdown,
            'doctorBreakdown' => $doctorBreakdown,
            'records' => $records,
        ];
    }

    /**
     * Report 5: Patient Demographics & Custom Intake.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function patientDemographics(array $filters): array
    {
        [$doctorsById, $doctorsByName] = $this->doctorLookup();
        $leads = $this->filteredLeads($filters, $doctorsById, $doctorsByName);
        $allFormFields = LeadFormField::orderBy('sort_order')->orderBy('id')->get();

        $ageBrackets = [
            '< 18' => 0,
            '18–30' => 0,
            '31–45' => 0,
            '46–60' => 0,
            '60+' => 0,
            'Unspecified' => 0,
        ];

        $bloodGroups = [];
        $services = [];
        $customFieldStats = [];

        foreach ($allFormFields as $field) {
            $customFieldStats[$field->name] = [
                'name' => $field->name,
                'label' => $field->label,
                'type' => $field->type,
                'isActive' => (bool) $field->is_active,
                'responsesCount' => 0,
                'topValues' => [],
            ];
        }

        $totalLeads = count($leads);
        $records = [];

        foreach ($leads as $lead) {
            $doc = $lead->_resolved_doc;
            $ageInt = is_numeric($lead->age) ? (int) $lead->age : null;

            if ($ageInt === null || $ageInt <= 0) {
                $bracket = 'Unspecified';
            } elseif ($ageInt < 18) {
                $bracket = '< 18';
            } elseif ($ageInt <= 30) {
                $bracket = '18–30';
            } elseif ($ageInt <= 45) {
                $bracket = '31–45';
            } elseif ($ageInt <= 60) {
                $bracket = '46–60';
            } else {
                $bracket = '60+';
            }
            $ageBrackets[$bracket]++;

            $blood = trim((string) ($lead->blood_group ?? ''));
            $bloodKey = $blood !== '' ? strtoupper($blood) : 'Unspecified';
            $bloodGroups[$bloodKey] = ($bloodGroups[$bloodKey] ?? 0) + 1;

            $service = trim((string) ($lead->service ?: 'Unspecified'));
            $services[$service] = ($services[$service] ?? 0) + 1;

            $customValues = is_array($lead->custom_fields) ? $lead->custom_fields : [];
            foreach ($customValues as $key => $val) {
                if ($val === null || $val === '') {
                    continue;
                }
                if (! isset($customFieldStats[$key])) {
                    $customFieldStats[$key] = [
                        'name' => $key,
                        'label' => ucwords(str_replace('_', ' ', $key)),
                        'type' => 'text',
                        'isActive' => false,
                        'responsesCount' => 0,
                        'topValues' => [],
                    ];
                }
                $customFieldStats[$key]['responsesCount']++;
                $valKey = (string) $val;
                $customFieldStats[$key]['topValues'][$valKey] = ($customFieldStats[$key]['topValues'][$valKey] ?? 0) + 1;
            }

            $records[] = [
                'id' => $lead->id,
                'patientName' => $lead->name,
                'age' => $lead->age ?: 'Unspecified',
                'ageBracket' => $bracket,
                'bloodGroup' => $bloodKey,
                'service' => $service,
                'doctorName' => $doc['name'],
                'department' => $doc['specialty'],
                'customFieldsSummary' => collect($customValues)
                    ->filter(fn ($v): bool => $v !== null && $v !== '')
                    ->map(fn ($v, $k): string => ($customFieldStats[$k]['label'] ?? $k).': '.$v)
                    ->values()
                    ->implode(', '),
                'createdAt' => (string) ($lead->createdAt ?? ''),
            ];
        }

        $ageBreakdown = [];
        foreach ($ageBrackets as $label => $count) {
            $ageBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0.0,
            ];
        }

        $bloodBreakdown = [];
        foreach ($bloodGroups as $label => $count) {
            $bloodBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0.0,
            ];
        }
        usort($bloodBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $serviceBreakdown = [];
        foreach ($services as $label => $count) {
            $serviceBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0.0,
            ];
        }
        usort($serviceBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $customFieldSummary = [];
        foreach ($customFieldStats as $stat) {
            arsort($stat['topValues']);
            $topSample = array_slice($stat['topValues'], 0, 3, true);
            $stat['completionRate'] = $totalLeads > 0 ? round(($stat['responsesCount'] / $totalLeads) * 100, 1) : 0.0;
            $stat['sampleSummary'] = collect($topSample)
                ->map(fn (int $c, string $v): string => "{$v} ({$c})")
                ->implode(', ');
            unset($stat['topValues']);
            $customFieldSummary[] = $stat;
        }

        $withAge = $totalLeads - $ageBrackets['Unspecified'];
        $withBlood = $totalLeads - ($bloodGroups['Unspecified'] ?? 0);

        return [
            'key' => 'demographics',
            'title' => 'Patient Demographics & Intake Coverage',
            'description' => 'Age brackets, blood group counts, service demand, and active/historical custom intake fields.',
            'summary' => [
                [
                    'label' => 'Total Patients',
                    'value' => (string) $totalLeads,
                    'subtext' => count($serviceBreakdown).' requested services',
                ],
                [
                    'label' => 'Age Recorded',
                    'value' => $totalLeads > 0 ? round(($withAge / $totalLeads) * 100, 1).'%' : '0%',
                    'subtext' => "{$withAge} of {$totalLeads} patients",
                ],
                [
                    'label' => 'Blood Group Recorded',
                    'value' => $totalLeads > 0 ? round(($withBlood / $totalLeads) * 100, 1).'%' : '0%',
                    'subtext' => "{$withBlood} of {$totalLeads} patients",
                ],
                [
                    'label' => 'Custom Intake Fields',
                    'value' => (string) count($customFieldSummary),
                    'subtext' => 'Active and historical schema',
                ],
            ],
            'ageBreakdown' => $ageBreakdown,
            'bloodBreakdown' => $bloodBreakdown,
            'serviceBreakdown' => $serviceBreakdown,
            'customFieldsBreakdown' => $customFieldSummary,
            'records' => $records,
        ];
    }

    /**
     * Report 6: Staff & Clinician Activity Audit.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function staffActivityAudit(array $filters): array
    {
        [$doctorsById, $doctorsByName] = $this->doctorLookup();

        $activities = LeadActivity::with('lead')->orderByDesc('id')->get();
        $documents = LeadDocument::with(['lead', 'uploader', 'voider'])->latest()->get();

        $typeCounts = [];
        $actorCounts = [];
        $records = [];

        foreach ($activities as $activity) {
            $lead = $activity->lead;
            $resolvedDoc = $lead
                ? $this->resolveRecordDoctor($lead, $doctorsById, $doctorsByName)
                : $this->unassignedDoctor();
            $eventDate = $this->resolveActivityDate($activity);

            if (! $this->matchesFilters($resolvedDoc, $eventDate, $filters)) {
                continue;
            }

            $type = $activity->type ?: 'Note';
            $actor = trim((string) ($activity->doctor ?: 'Clinical System'));

            $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
            $actorCounts[$actor] = ($actorCounts[$actor] ?? 0) + 1;

            $records[] = [
                'id' => 'act-'.$activity->id,
                'leadId' => $activity->lead_id,
                'patientName' => $lead?->name ?? "Patient #{$activity->lead_id}",
                'doctorName' => $resolvedDoc['name'],
                'department' => $resolvedDoc['specialty'],
                'type' => $type,
                'title' => $activity->title,
                'description' => $activity->description,
                'actor' => $actor,
                'actorAttribution' => 'Recorded Label',
                'timestamp' => $eventDate->format('Y-m-d H:i'),
            ];
        }

        // Include authenticated upload/void audit events from LeadDocument
        foreach ($documents as $doc) {
            $lead = $doc->lead;
            $resolvedDoc = $lead
                ? $this->resolveRecordDoctor($lead, $doctorsById, $doctorsByName)
                : $this->unassignedDoctor();

            if ($this->matchesFilters($resolvedDoc, $doc->created_at, $filters)) {
                $actor = $doc->uploader?->name ?? 'Clinic Staff';
                $type = 'Document Upload';
                $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
                $actorCounts[$actor] = ($actorCounts[$actor] ?? 0) + 1;

                $records[] = [
                    'id' => 'doc-up-'.$doc->id,
                    'leadId' => $doc->lead_id,
                    'patientName' => $lead?->name ?? "Patient #{$doc->lead_id}",
                    'doctorName' => $resolvedDoc['name'],
                    'department' => $resolvedDoc['specialty'],
                    'type' => $type,
                    'title' => "Uploaded {$doc->category}",
                    'description' => "{$doc->original_name} ({$doc->formattedSize})",
                    'actor' => $actor,
                    'actorAttribution' => 'Authenticated User',
                    'timestamp' => $doc->created_at?->format('Y-m-d H:i') ?? '',
                ];
            }

            if ($doc->status === 'voided' && $doc->voided_at && $this->matchesFilters($resolvedDoc, $doc->voided_at, $filters)) {
                $actor = $doc->voider?->name ?? 'Clinic Admin';
                $type = 'Document Voided';
                $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
                $actorCounts[$actor] = ($actorCounts[$actor] ?? 0) + 1;

                $records[] = [
                    'id' => 'doc-void-'.$doc->id,
                    'leadId' => $doc->lead_id,
                    'patientName' => $lead?->name ?? "Patient #{$doc->lead_id}",
                    'doctorName' => $resolvedDoc['name'],
                    'department' => $resolvedDoc['specialty'],
                    'type' => $type,
                    'title' => "Voided {$doc->category}",
                    'description' => $doc->voided_reason ?: $doc->original_name,
                    'actor' => $actor,
                    'actorAttribution' => 'Authenticated User',
                    'timestamp' => $doc->voided_at->format('Y-m-d H:i'),
                ];
            }
        }

        usort($records, fn (array $a, array $b): int => strcmp($b['timestamp'], $a['timestamp']));

        $totalEvents = count($records);
        $typeBreakdown = [];
        foreach ($typeCounts as $label => $count) {
            $typeBreakdown[] = [
                'label' => $label,
                'count' => $count,
                'sharePercent' => $totalEvents > 0 ? round(($count / $totalEvents) * 100, 1) : 0.0,
            ];
        }
        usort($typeBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        $actorBreakdown = [];
        foreach ($actorCounts as $label => $count) {
            $actorBreakdown[] = [
                'actor' => $label,
                'count' => $count,
                'sharePercent' => $totalEvents > 0 ? round(($count / $totalEvents) * 100, 1) : 0.0,
            ];
        }
        usort($actorBreakdown, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return [
            'key' => 'activity',
            'title' => 'Staff & Clinician Activity Audit',
            'description' => 'Chronological log of notes, calls, status changes, consultations, and prescription file events.',
            'summary' => [
                [
                    'label' => 'Total Audit Events',
                    'value' => (string) $totalEvents,
                    'subtext' => 'CRM logs and file actions',
                ],
                [
                    'label' => 'Notes & Consultations',
                    'value' => (string) (($typeCounts['Note'] ?? 0) + ($typeCounts['Consultation'] ?? 0)),
                    'subtext' => ($typeCounts['Call'] ?? 0).' calls, '.($typeCounts['Email'] ?? 0).' emails',
                ],
                [
                    'label' => 'Status Transitions',
                    'value' => (string) ($typeCounts['Status Change'] ?? 0),
                    'subtext' => 'Pipeline & payment updates',
                ],
                [
                    'label' => 'Document Audit Events',
                    'value' => (string) (($typeCounts['Document Upload'] ?? 0) + ($typeCounts['Document Voided'] ?? 0)),
                    'subtext' => 'Tracked by authenticated user ID',
                ],
            ],
            'typeBreakdown' => $typeBreakdown,
            'actorBreakdown' => $actorBreakdown,
            'records' => $records,
        ];
    }

    /**
     * Report 7: Inventory Valuation, Expiry Alerts, Dispensary Revenue, and Clinic Use Ledger.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function inventoryDispensary(array $filters): array
    {
        [$doctorsById, $doctorsByName] = $this->doctorLookup();
        $today = now()->toDateString();

        $allItems = InventoryItem::with('batches')->orderBy('name')->get();
        $stockSummary = [];
        $totalValuation = 0.0;
        $totalRetailValue = 0.0;
        $lowStockCount = 0;
        $expiringCount = 0;
        $expiredCount = 0;

        foreach ($allItems as $item) {
            $availableBase = 0;
            $itemCostVal = 0.0;
            $itemExpiring = 0;
            $itemExpired = 0;
            $earliestExpiry = null;

            foreach ($item->batches as $batch) {
                $rem = (int) $batch->qty_remaining_base;
                if ($rem <= 0) {
                    continue;
                }

                $status = $batch->expiryStatus;
                if ($batch->is_quarantined) {
                    continue;
                }

                if ($batch->expiry_date && $batch->expiry_date->format('Y-m-d') < $today) {
                    $itemExpired += $rem;
                    $expiredCount++;

                    continue;
                }

                $availableBase += $rem;
                $itemCostVal += $rem * (float) $batch->unit_cost_base;
                if (in_array($status, ['expiring_30', 'expiring_90'], true)) {
                    $itemExpiring += $rem;
                    if ($status === 'expiring_30') {
                        $expiringCount++;
                    }
                }
                if ($batch->expiry_date && ($earliestExpiry === null || $batch->expiry_date->format('Y-m-d') < $earliestExpiry)) {
                    $earliestExpiry = $batch->expiry_date->format('Y-m-d');
                }
            }

            $retailVal = $availableBase * (float) $item->selling_price_base;
            $totalValuation += $itemCostVal;
            $totalRetailValue += $retailVal;
            $isLow = $item->is_active && $availableBase <= (int) $item->reorder_level_base;
            if ($isLow) {
                $lowStockCount++;
            }

            $stockSummary[] = [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'category' => ucfirst($item->category),
                'availableBase' => $availableBase,
                'formattedAvailable' => $item->formatQuantity($availableBase),
                'reorderLevelBase' => (int) $item->reorder_level_base,
                'isLowStock' => $isLow,
                'expiringBase' => $itemExpiring,
                'expiredBase' => $itemExpired,
                'earliestExpiry' => $earliestExpiry ?? 'No Expiry',
                'costValuation' => round($itemCostVal, 2),
                'retailValuation' => round($retailVal, 2),
            ];
        }

        // Dispensary transactions filtered by shared date/doctor/department filters
        $transactions = DispenseTransaction::query()
            ->with(['lead', 'doctor', 'dispenser', 'items.item', 'items.batch'])
            ->orderByDesc('id')
            ->get();

        $paidTotal = 0.0;
        $partialCollected = 0.0;
        $partialBalanceDue = 0.0;
        $pendingReceivable = 0.0;
        $patientDispenseCount = 0;
        $clinicUseCount = 0;
        $clinicUseCost = 0.0;
        $voidedCount = 0;
        $records = [];

        foreach ($transactions as $tx) {
            $docContext = $tx->doctor_id
                ? $this->resolveRecordDoctor((object) ['doctor_id' => $tx->doctor_id, 'doctor' => $tx->doctor?->name], $doctorsById, $doctorsByName)
                : ($tx->lead ? $this->resolveRecordDoctor($tx->lead, $doctorsById, $doctorsByName) : $this->unassignedDoctor());

            if (! $this->matchesFilters($docContext, $tx->created_at, $filters)) {
                continue;
            }

            $lineCost = 0.0;
            foreach ($tx->items as $line) {
                $lineCost += (int) $line->qty_base * (float) ($line->batch?->unit_cost_base ?? 0);
            }

            if ($tx->status === 'prescribed') {
                continue;
            } elseif ($tx->status === 'voided') {
                $voidedCount++;
            } elseif ($tx->type === 'patient_dispense') {
                $patientDispenseCount++;
                $total = (float) $tx->total_amount;
                $paid = (float) $tx->paid_amount;

                if ($tx->payment_status === 'Paid') {
                    $paidTotal += $paid > 0 ? $paid : $total;
                } elseif ($tx->payment_status === 'Partially Paid') {
                    $partialCollected += $paid;
                    $partialBalanceDue += max(0.0, $total - $paid);
                } else {
                    $pendingReceivable += max(0.0, $total - $paid);
                }
            } else {
                $clinicUseCount++;
                $clinicUseCost += $lineCost;
            }

            $records[] = [
                'id' => $tx->id,
                'receiptNumber' => $tx->receipt_number,
                'type' => $tx->type === 'patient_dispense' ? 'Patient Dispense' : 'Clinic Use',
                'patientName' => $tx->lead?->name ?? ($tx->department_or_room ?: 'Clinic Internal'),
                'doctorName' => $docContext['name'],
                'dispensedBy' => $tx->dispenser?->name ?? 'Staff',
                'itemsCount' => $tx->items->count(),
                'itemsSummary' => $tx->items->map(fn ($l): string => ($l->item?->name ?? 'Item')." x{$l->qty_base}")->implode(', '),
                'paymentStatus' => $tx->payment_status,
                'status' => ucfirst($tx->status),
                'totalAmount' => round((float) $tx->total_amount, 2),
                'paidAmount' => round((float) $tx->paid_amount, 2),
                'balanceDue' => $tx->type === 'patient_dispense' ? round(max(0.0, (float) $tx->total_amount - (float) $tx->paid_amount), 2) : 0.0,
                'costEstimate' => round($lineCost, 2),
                'createdAt' => $tx->created_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        // Write-off and ledger records
        $writeOffCost = 0.0;
        $movements = [];
        $allMovements = StockMovement::query()
            ->with(['item', 'batch', 'performer', 'approver'])
            ->orderByDesc('id')
            ->limit(250)
            ->get();

        foreach ($allMovements as $m) {
            if ($m->created_at) {
                $dStr = $m->created_at->format('Y-m-d');
                if (! empty($filters['from']) && $dStr < $filters['from']) {
                    continue;
                }
                if (! empty($filters['to']) && $dStr > $filters['to']) {
                    continue;
                }
            }

            if ($m->movement_type === 'write_off') {
                $writeOffCost += abs((int) $m->qty_delta_base) * (float) ($m->batch?->unit_cost_base ?? 0);
            }

            $movements[] = [
                'id' => $m->id,
                'itemName' => $m->item?->name ?? 'Item',
                'sku' => $m->item?->sku ?? '',
                'batchNumber' => $m->batch?->batch_number ?? '',
                'movementType' => $m->movement_type,
                'qtyDelta' => (int) $m->qty_delta_base,
                'balanceAfter' => (int) $m->balance_after_base,
                'reason' => $m->reason ?? '',
                'performedBy' => $m->performer?->name ?? 'Staff',
                'approvedBy' => $m->approver?->name ?? '',
                'createdAt' => $m->created_at?->format('Y-m-d H:i') ?? '',
            ];
        }

        $totalCollected = $paidTotal + $partialCollected;
        $totalDue = $pendingReceivable + $partialBalanceDue;

        return [
            'key' => 'inventory',
            'title' => 'Inventory Valuation, Expiry & Dispensary Revenue',
            'description' => 'Active batch cost valuation, low-stock and expiry alerts, patient dispensary sales, clinic consumables, and stock ledger.',
            'summary' => [
                [
                    'label' => 'Active Stock Valuation',
                    'value' => $this->formatInr($totalValuation),
                    'subtext' => 'Retail value: '.$this->formatInr($totalRetailValue),
                ],
                [
                    'label' => 'Dispensary Collected',
                    'value' => $this->formatInr($totalCollected),
                    'subtext' => "{$patientDispenseCount} receipts · Due: ".$this->formatInr($totalDue),
                ],
                [
                    'label' => 'Clinic Use & Write-Offs',
                    'value' => $this->formatInr($clinicUseCost + $writeOffCost),
                    'subtext' => "{$clinicUseCount} clinic issues · {$voidedCount} voided",
                ],
                [
                    'label' => 'Stock & Expiry Alerts',
                    'value' => (string) ($lowStockCount + $expiringCount + $expiredCount),
                    'subtext' => "{$lowStockCount} low stock · {$expiringCount} expiring ≤30d · {$expiredCount} expired",
                ],
            ],
            'paymentBreakdown' => [
                ['label' => 'Paid Settled', 'amount' => round($paidTotal, 2)],
                ['label' => 'Partially Paid Collected', 'amount' => round($partialCollected, 2)],
                ['label' => 'Partial Balance Due', 'amount' => round($partialBalanceDue, 2)],
                ['label' => 'Pending Receivables', 'amount' => round($pendingReceivable, 2)],
            ],
            'stockSummary' => $stockSummary,
            'records' => $records,
            'movements' => $movements,
        ];
    }

    /**
     * Build lookup maps for all registered doctors (active and historical).
     *
     * @return array{0: Collection<int, Doctor>, 1: Collection<string, Doctor>, 2: Collection<int, Doctor>}
     */
    private function doctorLookup(): array
    {
        $allDoctors = Doctor::query()->orderBy('name')->get();
        $byId = $allDoctors->keyBy('id');
        $byName = $allDoctors->keyBy(fn (Doctor $d): string => strtolower(trim($d->name)));

        return [$byId, $byName, $allDoctors];
    }

    /**
     * Resolve doctor attribution on a Lead or Appointment cleanly without double-counting.
     *
     * @param  Collection<int, Doctor>  $doctorsById
     * @param  Collection<string, Doctor>  $doctorsByName
     * @return array{key: string, id: string|null, name: string, specialty: string, room: string|null, consultation_fee: float, is_active: bool, isUnassigned: bool}
     */
    private function resolveRecordDoctor(object $record, Collection $doctorsById, Collection $doctorsByName): array
    {
        $doctor = null;

        if (! empty($record->doctor_id) && $doctorsById->has((int) $record->doctor_id)) {
            $doctor = $doctorsById->get((int) $record->doctor_id);
        } elseif (! empty($record->doctor)) {
            $nameKey = strtolower(trim((string) $record->doctor));
            if ($doctorsByName->has($nameKey)) {
                $doctor = $doctorsByName->get($nameKey);
            }
        }

        if ($doctor instanceof Doctor) {
            return [
                'key' => 'doc-'.$doctor->id,
                'id' => (string) $doctor->id,
                'name' => $doctor->name,
                'specialty' => $doctor->specialty ?: 'General',
                'room' => $doctor->room,
                'consultation_fee' => (float) $doctor->consultation_fee,
                'is_active' => (bool) $doctor->is_active,
                'isUnassigned' => false,
            ];
        }

        return $this->unassignedDoctor();
    }

    /**
     * @return array{key: string, id: string|null, name: string, specialty: string, room: string|null, consultation_fee: float, is_active: bool, isUnassigned: bool}
     */
    private function unassignedDoctor(): array
    {
        return [
            'key' => 'unassigned',
            'id' => 'unassigned',
            'name' => 'Unassigned / Clinic General',
            'specialty' => 'Unassigned',
            'room' => null,
            'consultation_fee' => 0.0,
            'is_active' => true,
            'isUnassigned' => true,
        ];
    }

    /**
     * @param  Collection<int, Doctor>  $doctorsById
     * @param  Collection<string, Doctor>  $doctorsByName
     * @param  array<string, mixed>  $filters
     * @return array<int, Lead>
     */
    private function filteredLeads(array $filters, Collection $doctorsById, Collection $doctorsByName): array
    {
        $leads = Lead::query()->orderByDesc('id')->get();
        $result = [];

        foreach ($leads as $lead) {
            $doc = $this->resolveRecordDoctor($lead, $doctorsById, $doctorsByName);
            $leadDate = $this->resolveLeadDate($lead);
            if (! $this->matchesFilters($doc, $leadDate, $filters)) {
                continue;
            }
            $lead->_resolved_doc = $doc;
            $result[] = $lead;
        }

        return $result;
    }

    /**
     * @param  Collection<int, Doctor>  $doctorsById
     * @param  Collection<string, Doctor>  $doctorsByName
     * @param  array<string, mixed>  $filters
     * @return array<int, array{model: Appointment, resolvedDate: Carbon, _doc: array<string, mixed>}>
     */
    private function filteredAppointments(array $filters, Collection $doctorsById, Collection $doctorsByName): array
    {
        $appointments = Appointment::query()->orderByDesc('id')->get();
        $result = [];

        foreach ($appointments as $apt) {
            $doc = $this->resolveRecordDoctor($apt, $doctorsById, $doctorsByName);
            $resolvedDate = $this->resolveAppointmentDate($apt);

            if (! $this->matchesFilters($doc, $resolvedDate, $filters)) {
                continue;
            }

            $result[] = [
                'model' => $apt,
                'resolvedDate' => $resolvedDate,
                '_doc' => $doc,
            ];
        }

        return $result;
    }

    /**
     * Check date range, doctor, and department filter criteria.
     *
     * @param  array<string, mixed>  $resolvedDoc
     * @param  array<string, mixed>  $filters
     */
    private function matchesFilters(array $resolvedDoc, ?CarbonInterface $recordDate, array $filters): bool
    {
        if (! empty($filters['doctor_id'])) {
            if ($filters['doctor_id'] === 'unassigned') {
                if (! $resolvedDoc['isUnassigned']) {
                    return false;
                }
            } elseif ((string) $resolvedDoc['id'] !== (string) $filters['doctor_id']) {
                return false;
            }
        }

        if (! empty($filters['department'])) {
            if (strcasecmp((string) $resolvedDoc['specialty'], (string) $filters['department']) !== 0) {
                return false;
            }
        }

        if ($recordDate !== null) {
            $dateStr = $recordDate->format('Y-m-d');
            if (! empty($filters['from']) && $dateStr < $filters['from']) {
                return false;
            }
            if (! empty($filters['to']) && $dateStr > $filters['to']) {
                return false;
            }
        } elseif (! empty($filters['from']) || ! empty($filters['to'])) {
            return false;
        }

        return true;
    }

    /**
     * Initialize doctor aggregate buckets honoring active doctor/department filters.
     *
     * @param  Collection<int, Doctor>  $allDoctors
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>
     */
    private function initializeDoctorBuckets(Collection $allDoctors, array $filters): array
    {
        $buckets = [];

        foreach ($allDoctors as $doc) {
            $specialty = $doc->specialty ?: 'General';
            if (! $this->doctorMatchesFilter((string) $doc->id, $specialty, $filters)) {
                continue;
            }

            $resolved = [
                'key' => 'doc-'.$doc->id,
                'id' => (string) $doc->id,
                'name' => $doc->name,
                'specialty' => $specialty,
                'room' => $doc->room,
                'consultation_fee' => (float) $doc->consultation_fee,
                'is_active' => (bool) $doc->is_active,
                'isUnassigned' => false,
            ];

            $buckets[$resolved['key']] = $this->makeDoctorAggregateRow($resolved);
        }

        return $buckets;
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function makeDoctorAggregateRow(array $doc): array
    {
        return [
            'key' => $doc['key'],
            'id' => $doc['id'],
            'name' => $doc['name'],
            'specialty' => $doc['specialty'],
            'room' => $doc['room'],
            'consultationFee' => $doc['consultation_fee'],
            'is_active' => $doc['is_active'],
            'isUnassigned' => $doc['isUnassigned'],
            'casesCount' => 0,
            'totalCases' => 0,
            'appointmentsCount' => 0,
            'totalValue' => 0.0,
            'collectedAmount' => 0.0,
            'balanceDue' => 0.0,
            'sharePercent' => 0.0,
            'paidValue' => 0.0,
            'partially_paidValue' => 0.0,
            'partialBilledValue' => 0.0,
            'pendingValue' => 0.0,
            'lostValue' => 0.0,
            'totalCollected' => 0.0,
        ];
    }

    /**
     * @param  Collection<int, Doctor>  $allDoctors
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>
     */
    private function initializeSimpleDoctorMap(Collection $allDoctors, array $filters): array
    {
        $map = [];
        foreach ($allDoctors as $doc) {
            $specialty = $doc->specialty ?: 'General';
            if (! $this->doctorMatchesFilter((string) $doc->id, $specialty, $filters)) {
                continue;
            }

            $key = 'doc-'.$doc->id;
            $map[$key] = [
                'key' => $key,
                'id' => (string) $doc->id,
                'name' => $doc->name,
                'specialty' => $specialty,
                'room' => $doc->room ?: 'Suite 1',
                'is_active' => (bool) $doc->is_active,
                'isUnassigned' => false,
                'total' => 0,
                'confirmed' => 0,
                'pending' => 0,
                'cancelled' => 0,
                'minutes' => 0,
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function doctorMatchesFilter(string $doctorId, string $specialty, array $filters): bool
    {
        if (! empty($filters['doctor_id'])) {
            if ($filters['doctor_id'] === 'unassigned' || (string) $doctorId !== (string) $filters['doctor_id']) {
                return false;
            }
        }

        if (! empty($filters['department']) && strcasecmp($specialty, (string) $filters['department']) !== 0) {
            return false;
        }

        return true;
    }

    public function normalizeLeadStatus(?string $status): string
    {
        $key = strtolower(trim((string) $status));

        return self::STATUS_MAP[$key] ?? ($status ?: 'New');
    }

    private function resolveLeadDate(Lead $lead): ?Carbon
    {
        $raw = $lead->getRawOriginal('created_at') ?? $lead->createdAt;
        if (empty($raw)) {
            return null;
        }

        try {
            return Carbon::parse((string) $raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveAppointmentDate(Appointment $appointment): Carbon
    {
        $raw = strtolower(trim((string) ($appointment->date ?? '')));
        $created = $appointment->created_at ? Carbon::parse($appointment->created_at) : now();

        if ($raw === 'today') {
            return $created->copy()->startOfDay();
        }
        if ($raw === 'tomorrow') {
            return $created->copy()->addDay()->startOfDay();
        }

        try {
            if ($raw !== '') {
                return Carbon::parse($appointment->date)->startOfDay();
            }
        } catch (\Throwable) {
            // Fall through to created_at when date string is malformed
        }

        return $created->copy()->startOfDay();
    }

    private function resolveActivityDate(LeadActivity $activity): Carbon
    {
        if (! empty($activity->date)) {
            try {
                return Carbon::parse($activity->date);
            } catch (\Throwable) {
                // Fall back to created_at below
            }
        }

        return $activity->created_at ? Carbon::parse($activity->created_at) : now();
    }

    private function parseDurationMinutes(?string $duration): int
    {
        if (preg_match('/(\d+)/', (string) $duration, $matches) === 1) {
            return (int) $matches[1];
        }

        return 45;
    }

    private function formatInr(float $amount): string
    {
        return '₹'.number_format($amount, 2);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
