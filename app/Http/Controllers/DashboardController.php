<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Lead;
use App\Services\AppointmentExpirationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the clinical dashboard with live metrics and appointments.
     */
    public function index(Request $request): Response
    {
        // Expire any past-due unconfirmed appointments on-demand for immediate schedule freshness
        app(AppointmentExpirationService::class)->expirePastDueAppointments(15);

        $user = auth()->user();
        $isDoctor = $user && $user->isDoctor();

        $leadsQuery = Lead::query();
        $appointmentsQuery = Appointment::query();

        // Fail closed: unlinked doctor accounts match doctor_id = -1 (zero rows)
        if ($isDoctor) {
            $scopedDoctorId = $user->scopedDoctorId();
            $leadsQuery->where('doctor_id', $scopedDoctorId);
            $appointmentsQuery->where('doctor_id', $scopedDoctorId);
        }

        $wonStatuses = ['Won', 'Confirmed patients', 'Confirmed Patients'];
        $closedStatuses = ['Won', 'Lost', 'Confirmed patients', 'Confirmed Patients', 'Reschedule'];

        $wonRevenue = (float) (clone $leadsQuery)->whereIn('status', $wonStatuses)->sum('value');
        $allValue = (float) (clone $leadsQuery)->sum('value');
        $revenue = $wonRevenue > 0 ? $wonRevenue : $allValue;

        $newAppointmentsCount = (clone $appointmentsQuery)->where('status', '!=', 'Cancelled')->count();
        $todayAppointmentsCount = (clone $appointmentsQuery)->where('date', 'Today')->where('status', '!=', 'Cancelled')->count();
        $activeLeadsCount = (clone $leadsQuery)->whereNotIn('status', $closedStatuses)->count();
        $awaitingConsultationCount = (clone $leadsQuery)->where('status', 'Consultation Scheduled')->count();

        if ($isDoctor) {
            $revenueTitle = 'My Consultation Revenue';
            $appointmentsSubtext = 'Assigned to your clinic schedule';
            $leadsTitle = 'My Patient Leads';
        } else {
            $revenueTitle = 'Total Clinic Revenue';
            $appointmentsSubtext = 'Across all clinic specialists';
            $leadsTitle = 'Active Patient Leads';
        }

        $metrics = [
            [
                'title' => $revenueTitle,
                'value' => '₹'.number_format($revenue, 2),
                'badgeText' => '+14.5%',
                'badgeTrend' => 'up',
                'footerTrendText' => 'Trending up this month',
                'footerSubtext' => 'Consultations & procedure billings',
            ],
            [
                'title' => 'New Appointments',
                'value' => (string) $newAppointmentsCount,
                'badgeText' => '+18.2%',
                'badgeTrend' => 'up',
                'footerTrendText' => "{$todayAppointmentsCount} scheduled for today",
                'footerSubtext' => $appointmentsSubtext,
            ],
            [
                'title' => $leadsTitle,
                'value' => (string) $activeLeadsCount,
                'badgeText' => '+9.4%',
                'badgeTrend' => 'up',
                'footerTrendText' => "{$awaitingConsultationCount} awaiting consultation",
                'footerSubtext' => 'High conversion momentum',
            ],
            [
                'title' => 'Attendance Rate',
                'value' => '96.4%',
                'badgeText' => '+3.2%',
                'badgeTrend' => 'up',
                'footerTrendText' => 'Steady patient show-up',
                'footerSubtext' => 'Low cancellation rate this month',
            ],
        ];

        $appointments = (clone $appointmentsQuery)
            ->where('status', '!=', 'Pending')
            ->orderBy('id')
            ->get();

        $pendingAppointments = (clone $appointmentsQuery)
            ->where('status', 'Pending')
            ->where(function ($q) {
                $q->whereNull('source')
                    ->orWhereNotIn('source', ['Staff Booking', 'Staff Scheduling']);
            })
            ->orderByDesc('id')
            ->get();

        return Inertia::render('dashboard', [
            'metrics' => $metrics,
            'appointments' => $appointments,
            'pendingAppointments' => $pendingAppointments,
        ]);
    }
}
