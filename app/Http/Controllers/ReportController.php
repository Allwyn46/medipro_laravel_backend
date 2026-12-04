<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\Doctor;
use App\Services\ClinicReportService;
use App\Services\XlsxExportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(
        public ClinicReportService $reportService,
        public XlsxExportService $xlsxService,
    ) {}

    /**
     * Display the admin-only clinic reports workspace.
     */
    public function index(ReportFilterRequest $request): Response
    {
        $filters = $request->filters();
        $tab = $filters['tab'];

        return Inertia::render('reports/index', [
            'filters' => $filters,
            'filterOptions' => $this->reportService->filterOptions(),
            'report' => $this->reportService->buildReport($tab, $filters),
        ]);
    }

    /**
     * Download the active report module as a multi-sheet .xlsx workbook.
     */
    public function exportXlsx(ReportFilterRequest $request): BinaryFileResponse
    {
        $filters = $request->filters();
        $tab = $filters['tab'];
        $report = $this->reportService->buildReport($tab, $filters);

        $filePath = $this->xlsxService->generateTempFile($tab, $report, $filters);
        $filename = "clinic-{$tab}-report-".now()->format('Y-m-d').'.xlsx';

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Download the active report module as a landscape A4 .pdf file.
     */
    public function exportPdf(ReportFilterRequest $request): HttpResponse
    {
        $filters = $request->filters();
        $tab = $filters['tab'];
        $report = $this->reportService->buildReport($tab, $filters);

        $doctorLabel = 'All Specialists';
        if ($filters['doctor_id'] === 'unassigned') {
            $doctorLabel = 'Unassigned / Clinic General';
        } elseif (! empty($filters['doctor_id'])) {
            $doctor = Doctor::find((int) $filters['doctor_id']);
            $doctorLabel = $doctor?->name ?? "Specialist #{$filters['doctor_id']}";
        }

        $pdf = Pdf::loadView('reports.pdf', [
            'tab' => $tab,
            'filters' => $filters,
            'report' => $report,
            'doctorLabel' => $doctorLabel,
            'generatedAt' => now()->format('Y-m-d H:i'),
            'generatedBy' => $request->user()?->name ?? 'Clinic Administrator',
        ])->setPaper('a4', 'landscape');

        $filename = "clinic-{$tab}-report-".now()->format('Y-m-d').'.pdf';

        return $pdf->download($filename);
    }
}
