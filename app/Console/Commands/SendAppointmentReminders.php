<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Notifications\AppointmentNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Signature('appointments:send-reminders')]
#[Description('Send in-app and email reminders for appointments scheduled in 24 hours')]
class SendAppointmentReminders extends Command
{
    public function handle(): int
    {
        $windowStart = Carbon::now()->addHours(24)->startOfMinute();
        $windowEnd = $windowStart->copy()->addMinute();
        $appointments = Appointment::query()
            ->with(['client.user', 'stylist', 'service'])
            ->where('status', Appointment::STATUS_SCHEDULED)
            ->whereNull('reminder_sent_at')
            ->whereBetween('appointment_datetime', [$windowStart, $windowEnd])
            ->whereHas('billingInvoice', fn ($query) => $query->where('payment_status', BillingInvoice::PAYMENT_UNPAID))
            ->get();

        $remindersSent = 0;
        foreach ($appointments as $appointment) {
            $user = $appointment->client->user;
            if ($user === null) {
                continue;
            }

            DB::transaction(function () use ($appointment, $user, &$remindersSent): void {
                $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
                if ($lockedAppointment->reminder_sent_at !== null) {
                    return;
                }

                $user->notify(new AppointmentNotification($appointment, 'reminder'));
                $lockedAppointment->update(['reminder_sent_at' => now()]);
                $remindersSent++;
            });
        }

        $this->info("Sent {$remindersSent} appointment reminder(s).");

        return self::SUCCESS;
    }
}
