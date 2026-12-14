<?php

namespace App\Console\Commands;

use App\Models\FollowUpReminder;
use App\Models\OpdConsultation;
use App\Notifications\FollowUpReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class SendFollowUpReminders extends Command
{
    protected $signature = 'opd:send-followup-reminders {--date= : Override target Y-m-d follow-up date}';

    protected $description = 'Dispatch follow-up reminders on doctor-entered OPD follow_up_date (idempotent for Webuzo cron)';

    public function handle(): int
    {
        $targetDate = $this->option('date') ?: now()->format('Y-m-d');

        $consultations = OpdConsultation::query()
            ->with(['lead', 'doctor', 'visit'])
            ->whereDate('follow_up_date', $targetDate)
            ->get();

        $processed = 0;

        foreach ($consultations as $consultation) {
            if (! $consultation->visit || ! $consultation->lead) {
                continue;
            }

            // Always log an in-app reception due-today alert idempotently
            $this->firstOrCreateReminder($consultation, $targetDate, 'system', [
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            // Email channel reminder (gracefully logs or skips if patient email absent)
            $emailReminder = $this->firstOrCreateReminder($consultation, $targetDate, 'email', [
                'status' => 'pending',
            ]);

            if ($emailReminder->status === 'pending') {
                $patientEmail = trim((string) $consultation->lead->email);
                if ($patientEmail === '') {
                    $emailReminder->update([
                        'status' => 'skipped',
                        'error_message' => 'No patient email address on record.',
                    ]);
                } else {
                    try {
                        Notification::route('mail', $patientEmail)
                            ->notifyNow(new FollowUpReminderNotification($consultation));

                        $mailer = config('mail.default');
                        $emailReminder->update([
                            'status' => in_array($mailer, ['log', 'array'], true) ? 'logged' : 'sent',
                            'sent_at' => now(),
                        ]);
                    } catch (\Throwable $e) {
                        $emailReminder->update([
                            'status' => 'failed',
                            'error_message' => substr($e->getMessage(), 0, 500),
                        ]);
                    }
                }
            }

            // WhatsApp channel placeholder (ready once WhatsApp API credentials are configured)
            $this->firstOrCreateReminder($consultation, $targetDate, 'whatsapp', [
                'status' => 'skipped',
                'error_message' => 'WhatsApp gateway credentials not configured.',
            ]);

            $processed++;
        }

        $this->info("Processed {$processed} OPD follow-up reminder(s) for {$targetDate}.");

        return Command::SUCCESS;
    }

    /**
     * Find or create a reminder using whereDate so SQLite and MySQL behave identically.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function firstOrCreateReminder(
        OpdConsultation $consultation,
        string $targetDate,
        string $channel,
        array $attributes,
    ): FollowUpReminder {
        $existing = FollowUpReminder::query()
            ->where('opd_visit_id', $consultation->opd_visit_id)
            ->whereDate('follow_up_date', $targetDate)
            ->where('channel', $channel)
            ->first();

        if ($existing) {
            return $existing;
        }

        return FollowUpReminder::create(array_merge([
            'opd_visit_id' => $consultation->opd_visit_id,
            'opd_consultation_id' => $consultation->id,
            'lead_id' => $consultation->lead_id,
            'follow_up_date' => $targetDate,
            'channel' => $channel,
        ], $attributes));
    }
}
