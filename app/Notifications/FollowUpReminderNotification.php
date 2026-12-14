<?php

namespace App\Notifications;

use App\Models\OpdConsultation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FollowUpReminderNotification extends Notification
{
    public function __construct(
        private readonly OpdConsultation $consultation,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $patientName = $this->consultation->lead?->name ?? 'Patient';
        $uhid = $this->consultation->lead?->uhid ?? '';
        $doctorName = $this->consultation->doctor?->name ?? 'your specialist';
        $dateStr = $this->consultation->follow_up_date?->format('d M Y') ?? 'today';
        $clinicName = config('opd.clinic_name', config('app.name'));

        return (new MailMessage)
            ->subject("OPD Follow-Up Reminder — {$clinicName}")
            ->greeting("Hello {$patientName},")
            ->line("This is an automated reminder for your scheduled follow-up visit on {$dateStr} with {$doctorName}.")
            ->when($uhid !== '', fn (MailMessage $msg) => $msg->line("Patient UHID: {$uhid}"))
            ->line('Please reply or contact reception if you need to reschedule your slot.');
    }
}
