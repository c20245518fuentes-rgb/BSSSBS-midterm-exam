<?php

namespace App\Http\Controllers;

use App\Http\Requests\RescheduleAppointmentRequest;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\Client;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use App\Services\AppointmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if (! $user->canManageStudio()) {
            $client = $user->client()->firstOrFail();
            $appointments = $client->appointments()
                ->select(['id', 'client_id', 'stylist_id', 'service_id', 'recurring_appointment_series_id', 'appointment_datetime', 'status'])
                ->with([
                    'stylist:id,name',
                    'service:id,name',
                    'billingInvoice:id,appointment_id,total_amount,payment_status',
                    'recurringAppointmentSeries:id,frequency',
                ])
                ->orderByDesc('appointment_datetime')
                ->paginate(15);
            $appointments->getCollection()->each(function (Appointment $appointment): void {
                $appointment->setAttribute('can_reschedule', $this->canReschedule($appointment));
            });

            return Inertia::render('Appointments/CustomerIndex', [
                'appointments' => $appointments,
            ]);
        }

        return Inertia::render('Appointments/Index', [
            'appointments' => Appointment::query()
                ->select(['id', 'client_id', 'stylist_id', 'service_id', 'appointment_datetime', 'status'])
                ->with([
                    'client:id,name,phone',
                    'stylist:id,name,specialization',
                    'service:id,name,duration_min,price',
                    'billingInvoice:id,appointment_id,total_amount,payment_status',
                ])
                ->orderByDesc('appointment_datetime')
                ->paginate(15),
            'clients' => Client::query()->select(['id', 'name'])->orderBy('name')->get(),
            'stylists' => Stylist::query()
                ->where('is_archived', false)
                ->select(['id', 'name'])
                ->orderBy('name')
                ->get(),
            'services' => Service::query()->select(['id', 'name'])->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        $canManageStudio = $request->user()->canManageStudio();

        return Inertia::render('Appointments/Create', [
            'isStudio' => $canManageStudio,
            'minAppointmentDateTime' => now()->addMinute()->startOfMinute()->format('Y-m-d\TH:i'),
            'maxAppointmentDateTime' => now()->addYear()->startOfMinute()->format('Y-m-d\TH:i'),
            'clients' => $canManageStudio
                ? Client::query()->select(['id', 'name', 'phone'])->orderBy('name')->get()
                : collect(),
            'stylists' => Stylist::query()
                ->where('is_archived', false)
                ->select(['id', 'name', 'specialization'])
                ->orderBy('name')
                ->get(),
            'services' => Service::query()
                ->select(['id', 'name', 'duration_min', 'price'])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function availability(Request $request, AppointmentService $appointmentService): JsonResponse
    {
        $validated = $request->validate([
            'stylist_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'ignore_appointment_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'slots' => $appointmentService->getAvailableSlots(
                (int) $validated['stylist_id'],
                (int) $validated['service_id'],
                $validated['date'],
                isset($validated['ignore_appointment_id']) ? (int) $validated['ignore_appointment_id'] : null,
            ),
        ]);
    }

    public function store(StoreAppointmentRequest $request, AppointmentService $appointmentService): RedirectResponse
    {
        $data = $request->validated();
        $isCustomerBooking = ! $request->user()->canManageStudio();
        if ($isCustomerBooking) {
            $data['client_id'] = $request->user()->client()->firstOrFail()->id;
        }

        $frequency = $data['recurrence_frequency'] ?? 'none';
        if ($frequency !== 'none') {
            $appointments = $appointmentService->createRecurringAppointments([
                ...$data,
                'recurrence_frequency' => $frequency,
            ]);

            foreach ($appointments as $appointment) {
                $this->notifyAppointmentOwner($appointment, 'booked');
                if ($isCustomerBooking) {
                    $this->notifyStudioUsers($appointment, 'new_booking');
                }
            }

            return to_route('appointments.index')->with(
                'success',
                count($appointments).' recurring appointments booked with invoices.',
            );
        }

        $appointment = $appointmentService->createAppointment($data);
        $this->notifyAppointmentOwner(
            $appointment,
            $appointment->status === Appointment::STATUS_CANCELLED ? 'cancelled' : 'booked',
        );
        if ($isCustomerBooking) {
            $this->notifyStudioUsers($appointment, 'new_booking');
        }

        return to_route('appointments.index')->with('success', 'Appointment booked and invoice created.');
    }

    public function update(
        UpdateAppointmentRequest $request,
        string $id,
        AppointmentService $appointmentService,
    ): RedirectResponse {
        abort_unless($request->user()->canManageStudio(), 403);

        $appointment = Appointment::query()->with(['service', 'stylist'])->findOrFail((int) $id);
        $originalValues = [
            $appointment->appointment_datetime->timestamp,
            $appointment->service_id,
            $appointment->stylist_id,
            $appointment->status,
        ];
        $updatedAppointment = $appointmentService->updateAppointment($appointment->id, $request->validated());
        $wasCancelled = $updatedAppointment->status === Appointment::STATUS_CANCELLED
            && $originalValues[3] !== Appointment::STATUS_CANCELLED;
        $wasRescheduled = $updatedAppointment->status !== Appointment::STATUS_CANCELLED
            && $originalValues !== [
                $updatedAppointment->appointment_datetime->timestamp,
                $updatedAppointment->service_id,
                $updatedAppointment->stylist_id,
                $updatedAppointment->status,
            ];

        if ($wasCancelled || $wasRescheduled) {
            $this->notifyAppointmentOwner($updatedAppointment, $wasCancelled ? 'cancelled' : 'rescheduled');
        }

        return to_route('appointments.index')->with('success', 'Appointment updated successfully.');
    }

    public function cancel(
        Request $request,
        Appointment $appointment,
        AppointmentService $appointmentService,
    ): RedirectResponse {
        abort_unless(! $request->user()->canManageStudio(), 403);

        $client = $request->user()->client()->firstOrFail();
        abort_unless($appointment->client_id === $client->id, 403);

        $cancelledAppointment = $appointmentService->cancelAppointment($appointment->id);
        $this->notifyAppointmentOwner($cancelledAppointment, 'cancelled');
        $this->notifyStudioUsers($cancelledAppointment, 'customer_cancelled');

        return to_route('appointments.index')->with('success', 'Appointment cancelled successfully.');
    }

    public function rescheduleForm(Request $request, Appointment $appointment): Response
    {
        $this->authorizeCustomerAppointment($request, $appointment);
        abort_unless($this->canReschedule($appointment), 403);
        $appointment->load(['service:id,name,duration_min', 'stylist:id,name,specialization']);

        return Inertia::render('Appointments/Reschedule', [
            'appointment' => [
                'id' => $appointment->id,
                'stylist_id' => $appointment->stylist_id,
                'service_id' => $appointment->service_id,
                'appointment_date' => $appointment->appointment_datetime->format('Y-m-d'),
                'appointment_time' => $appointment->appointment_datetime->format('H:i'),
            ],
            'stylists' => Stylist::query()
                ->where('is_archived', false)
                ->select(['id', 'name', 'specialization'])
                ->orderBy('name')
                ->get(),
            'services' => Service::query()
                ->select(['id', 'name', 'duration_min', 'price'])
                ->orderBy('name')
                ->get(),
            'minDate' => now()->addMinute()->format('Y-m-d'),
            'maxDate' => now()->addYear()->format('Y-m-d'),
        ]);
    }

    public function reschedule(
        RescheduleAppointmentRequest $request,
        Appointment $appointment,
        AppointmentService $appointmentService,
    ): RedirectResponse {
        $client = $request->user()->client()->firstOrFail();
        $updatedAppointment = $appointmentService->rescheduleAppointment(
            $appointment->id,
            $client->id,
            $request->validated(),
        );
        $this->notifyAppointmentOwner($updatedAppointment, 'rescheduled');

        return to_route('appointments.index')->with('success', 'Appointment rescheduled successfully.');
    }

    private function authorizeCustomerAppointment(Request $request, Appointment $appointment): void
    {
        $clientId = $request->user()->client()->value('id');
        abort_unless(! $request->user()->canManageStudio() && $clientId === $appointment->client_id, 403);
    }

    private function canReschedule(Appointment $appointment): bool
    {
        $invoice = $appointment->relationLoaded('billingInvoice')
            ? $appointment->billingInvoice
            : $appointment->billingInvoice()->first();

        return $appointment->status === Appointment::STATUS_SCHEDULED
            && $invoice?->payment_status === BillingInvoice::PAYMENT_UNPAID
            && $appointment->appointment_datetime->gt(now()->addHours(24));
    }

    private function notifyAppointmentOwner(Appointment $appointment, string $event): void
    {
        $appointment->loadMissing('client.user');
        $appointment->client?->user?->notify(new AppointmentNotification($appointment, $event));
    }

    private function notifyStudioUsers(Appointment $appointment, string $event): void
    {
        $appointment->loadMissing(['client', 'service', 'stylist']);

        User::query()
            ->where(function (Builder $query): void {
                $query->whereIn('role', [User::ROLE_STUDIO, User::ROLE_ADMIN])
                    ->orWhere('is_admin', true);
            })
            ->each(fn (User $user) => $user->notify(new AppointmentNotification($appointment, $event)));
    }
}
