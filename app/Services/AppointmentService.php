<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\RecurringAppointmentSeries;
use App\Models\Service;
use App\Models\Stylist;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    private const SHOP_OPENING_HOUR = 8;

    private const SHOP_CLOSING_HOUR = 20;

    /**
     * @param  array{client_id: int|string, stylist_id: int|string, service_id: int|string, appointment_datetime: string, status?: string}  $data
     */
    public function createAppointment(array $data): Appointment
    {
        return DB::transaction(function () use ($data): Appointment {
            $stylist = Stylist::query()
                ->where('is_archived', false)
                ->lockForUpdate()
                ->findOrFail($data['stylist_id']);
            $service = Service::query()->findOrFail($data['service_id']);
            $startsAt = Carbon::parse($data['appointment_datetime']);

            if (($data['status'] ?? Appointment::STATUS_SCHEDULED) !== Appointment::STATUS_CANCELLED) {
                $this->ensureAppointmentFitsShopHours($service, $startsAt);
                $this->ensureStylistIsAvailable($stylist, $service, $startsAt);
            }

            $appointment = Appointment::query()->create([
                'client_id' => $data['client_id'],
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => $startsAt,
                'status' => $data['status'] ?? Appointment::STATUS_SCHEDULED,
            ]);

            $appointment->billingInvoice()->create([
                'total_amount' => $service->price,
                'payment_status' => BillingInvoice::PAYMENT_UNPAID,
            ]);

            return $appointment->load(['client', 'stylist', 'service', 'billingInvoice']);
        });
    }

    /**
     * @param  array{client_id: int|string, stylist_id: int|string, service_id: int|string, appointment_datetime: string, recurrence_frequency: string}  $data
     * @return list<Appointment>
     */
    public function createRecurringAppointments(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $frequency = $data['recurrence_frequency'];
            $stylist = Stylist::query()
                ->where('is_archived', false)
                ->lockForUpdate()
                ->findOrFail($data['stylist_id']);
            $service = Service::query()->findOrFail($data['service_id']);
            $firstStart = Carbon::parse($data['appointment_datetime']);
            $seriesEndsAt = now()->addMonthsNoOverflow(3)->endOfDay();

            if (($data['status'] ?? Appointment::STATUS_SCHEDULED) !== Appointment::STATUS_SCHEDULED) {
                throw ValidationException::withMessages([
                    'recurrence_frequency' => 'Recurring appointments must be scheduled.',
                ]);
            }

            if ($firstStart->gt($seriesEndsAt)) {
                throw ValidationException::withMessages([
                    'appointment_datetime' => 'Recurring appointments must start within the next three months.',
                ]);
            }

            $series = RecurringAppointmentSeries::query()->create([
                'client_id' => $data['client_id'],
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'frequency' => $frequency,
                'starts_at' => $firstStart,
                'ends_at' => $seriesEndsAt,
            ]);

            $appointments = [];
            $occurrence = $firstStart->copy();

            while ($occurrence->lte($seriesEndsAt)) {
                $this->ensureAppointmentFitsShopHours($service, $occurrence);
                $this->ensureStylistIsAvailable($stylist, $service, $occurrence);

                $appointment = $series->appointments()->create([
                    'client_id' => $data['client_id'],
                    'stylist_id' => $stylist->id,
                    'service_id' => $service->id,
                    'appointment_datetime' => $occurrence,
                    'status' => Appointment::STATUS_SCHEDULED,
                ]);

                $appointment->billingInvoice()->create([
                    'total_amount' => $service->price,
                    'payment_status' => BillingInvoice::PAYMENT_UNPAID,
                ]);
                $appointments[] = $appointment->load(['client', 'stylist', 'service', 'billingInvoice']);

                $occurrence = $frequency === 'weekly'
                    ? $occurrence->copy()->addWeek()
                    : $occurrence->copy()->addMonthNoOverflow();
            }

            return $appointments;
        });
    }

    /**
     * @return list<string>
     */
    public function getAvailableSlots(
        int $stylistId,
        int $serviceId,
        string $date,
        ?int $ignoreAppointmentId = null,
    ): array {
        $stylist = Stylist::query()
            ->where('is_archived', false)
            ->findOrFail($stylistId);
        $service = Service::query()->findOrFail($serviceId);
        $day = Carbon::createFromFormat('!Y-m-d', $date);
        $opensAt = $day->copy()->setTime(self::SHOP_OPENING_HOUR, 0);
        $closesAt = $day->copy()->setTime(self::SHOP_CLOSING_HOUR, 0);
        $appointments = Appointment::query()
            ->select(['id', 'service_id', 'appointment_datetime'])
            ->where('stylist_id', $stylist->id)
            ->where('status', '!=', Appointment::STATUS_CANCELLED)
            ->where('appointment_datetime', '>=', $opensAt->copy()->subMinutes(Service::MAX_DURATION_MINUTES))
            ->where('appointment_datetime', '<', $closesAt)
            ->when($ignoreAppointmentId !== null, fn ($query) => $query->where('id', '!=', $ignoreAppointmentId))
            ->with('service:id,duration_min')
            ->get();

        $availableSlots = [];
        for ($slot = $opensAt; $slot->copy()->addMinutes($service->duration_min)->lte($closesAt); $slot->addMinutes(30)) {
            $slotEndsAt = $slot->copy()->addMinutes($service->duration_min);

            if ($slot->lt(now()->addMinute()->startOfMinute())) {
                continue;
            }

            $hasOverlap = $appointments->contains(function (Appointment $appointment) use ($slot, $slotEndsAt): bool {
                $appointmentStartsAt = Carbon::parse($appointment->appointment_datetime);
                $appointmentEndsAt = $appointmentStartsAt->copy()->addMinutes($appointment->service->duration_min);

                return $slot->lt($appointmentEndsAt) && $slotEndsAt->gt($appointmentStartsAt);
            });

            if (! $hasOverlap) {
                $availableSlots[] = $slot->format('Y-m-d\TH:i');
            }
        }

        return $availableSlots;
    }

    /**
     * @param  array{client_id: int|string, stylist_id: int|string, service_id: int|string, appointment_datetime: string, status?: string}  $data
     */
    public function updateAppointment(int $id, array $data): Appointment
    {
        return DB::transaction(function () use ($id, $data): Appointment {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($id);

            return $this->updateAppointmentWithinTransaction($appointment, $data);
        });
    }

    /**
     * @param  array{stylist_id: int|string, service_id: int|string, appointment_datetime: string}  $data
     */
    public function rescheduleAppointment(int $id, int $clientId, array $data): Appointment
    {
        return DB::transaction(function () use ($id, $clientId, $data): Appointment {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($id);

            if ($appointment->client_id !== $clientId) {
                abort(403);
            }

            if ($appointment->status !== Appointment::STATUS_SCHEDULED) {
                throw ValidationException::withMessages([
                    'appointment' => 'Only scheduled appointments can be rescheduled.',
                ]);
            }

            if ($appointment->appointment_datetime->lte(now()->addHours(24))) {
                throw ValidationException::withMessages([
                    'appointment' => 'Appointments can only be rescheduled at least 24 hours in advance.',
                ]);
            }

            if (! $appointment->billingInvoice()
                ->where('payment_status', BillingInvoice::PAYMENT_UNPAID)
                ->exists()) {
                throw ValidationException::withMessages([
                    'appointment' => 'Only appointments with an unpaid invoice can be rescheduled.',
                ]);
            }

            return $this->updateAppointmentWithinTransaction($appointment, [
                ...$data,
                'client_id' => $appointment->client_id,
                'status' => Appointment::STATUS_SCHEDULED,
            ]);
        });
    }

    /**
     * @param  array{client_id: int|string, stylist_id: int|string, service_id: int|string, appointment_datetime: string, status?: string}  $data
     */
    private function updateAppointmentWithinTransaction(Appointment $appointment, array $data): Appointment
    {
        if ($appointment->billingInvoice()->where('payment_status', BillingInvoice::PAYMENT_PAID)->exists()) {
            throw ValidationException::withMessages([
                'appointment' => 'A paid appointment cannot be rescheduled or changed.',
            ]);
        }

        if ($appointment->status === Appointment::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'appointment' => 'A completed appointment cannot be changed.',
            ]);
        }

        if ($appointment->status === Appointment::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'appointment' => 'A cancelled appointment cannot be edited.',
            ]);
        }

        $stylist = Stylist::query()
            ->where('is_archived', false)
            ->lockForUpdate()
            ->findOrFail($data['stylist_id']);
        $service = Service::query()->findOrFail($data['service_id']);
        $startsAt = Carbon::parse($data['appointment_datetime']);

        if (($data['status'] ?? $appointment->status) !== Appointment::STATUS_CANCELLED) {
            $this->ensureAppointmentFitsShopHours($service, $startsAt);
            $this->ensureStylistIsAvailable($stylist, $service, $startsAt, $appointment->id);
        }

        $appointment->update([
            'client_id' => $data['client_id'],
            'stylist_id' => $stylist->id,
            'service_id' => $service->id,
            'appointment_datetime' => $startsAt,
            'status' => $data['status'] ?? $appointment->status,
        ]);

        $invoice = $appointment->billingInvoice;
        if ($invoice?->payment_status === BillingInvoice::PAYMENT_UNPAID) {
            $invoice->update(['total_amount' => $service->price]);
        }

        return $appointment->refresh()->load(['client', 'stylist', 'service', 'billingInvoice']);
    }

    public function cancelAppointment(int $id): Appointment
    {
        return DB::transaction(function () use ($id): Appointment {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($id);

            if ($appointment->billingInvoice()->where('payment_status', BillingInvoice::PAYMENT_PAID)->exists()) {
                throw ValidationException::withMessages([
                    'appointment' => 'A paid appointment cannot be cancelled.',
                ]);
            }

            if ($appointment->status === Appointment::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'appointment' => 'A completed appointment cannot be cancelled.',
                ]);
            }

            if ($appointment->status !== Appointment::STATUS_CANCELLED) {
                $appointment->update(['status' => Appointment::STATUS_CANCELLED]);
            }

            return $appointment->refresh()->load(['client', 'stylist', 'service', 'billingInvoice']);
        });
    }

    private function ensureAppointmentFitsShopHours(Service $service, Carbon $startsAt): void
    {
        $opensAt = $startsAt->copy()->startOfDay()->setTime(self::SHOP_OPENING_HOUR, 0);
        $closesAt = $startsAt->copy()->startOfDay()->setTime(self::SHOP_CLOSING_HOUR, 0);
        $endsAt = $startsAt->copy()->addMinutes($service->duration_min);

        if ($startsAt->lt($opensAt) || $endsAt->gt($closesAt)) {
            throw ValidationException::withMessages([
                'appointment_datetime' => 'Appointments must start at or after 8:00 AM and finish by 8:00 PM.',
            ]);
        }
    }

    private function ensureStylistIsAvailable(
        Stylist $stylist,
        Service $service,
        Carbon $startsAt,
        ?int $ignoreAppointmentId = null,
    ): void {
        $endsAt = $startsAt->copy()->addMinutes($service->duration_min);
        $earliestPossibleOverlap = $startsAt->copy()->subMinutes(Service::MAX_DURATION_MINUTES);

        $appointments = Appointment::query()
            ->select(['id', 'service_id', 'appointment_datetime'])
            ->where('stylist_id', $stylist->id)
            ->where('status', '!=', Appointment::STATUS_CANCELLED)
            ->where('appointment_datetime', '>=', $earliestPossibleOverlap)
            ->where('appointment_datetime', '<', $endsAt)
            ->when($ignoreAppointmentId !== null, fn ($query) => $query->where('id', '!=', $ignoreAppointmentId))
            ->with('service:id,duration_min')
            ->get();

        foreach ($appointments as $existingAppointment) {
            $existingStart = Carbon::parse($existingAppointment->appointment_datetime);
            $existingEnd = $existingStart->copy()->addMinutes($existingAppointment->service->duration_min);

            if ($startsAt->lt($existingEnd) && $endsAt->gt($existingStart)) {
                throw ValidationException::withMessages([
                    'appointment_datetime' => 'This stylist already has an appointment during that time.',
                ]);
            }
        }
    }
}
