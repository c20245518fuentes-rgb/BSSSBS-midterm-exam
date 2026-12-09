<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\BillingInvoice;
use App\Models\Client;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppointmentConvenienceFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_availability_lookup_omits_overlapping_slots_and_includes_adjacent_slots(): void
    {
        $customer = $this->createCustomer();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create(['duration_min' => 60]);
        $date = now()->addDays(30)->format('Y-m-d');
        Appointment::factory()->create([
            'stylist_id' => $stylist->id,
            'service_id' => $service->id,
            'appointment_datetime' => $date.' 10:00:00',
        ]);

        $response = $this->actingAs($customer)->getJson(route('appointments.availability', [
            'stylist_id' => $stylist->id,
            'service_id' => $service->id,
            'date' => $date,
        ]))->assertOk();

        $slots = $response->json('slots');
        $this->assertNotContains($date.'T10:00', $slots);
        $this->assertNotContains($date.'T10:30', $slots);
        $this->assertContains($date.'T11:00', $slots);
    }

    public function test_customers_can_reschedule_owned_unpaid_appointments_within_the_cutoff(): void
    {
        $customer = $this->createCustomer();
        $client = $customer->client()->firstOrFail();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create(['price' => 750]);
        $newStylist = Stylist::factory()->create();
        $newService = Service::factory()->create(['price' => 1200]);
        $newAppointmentDateTime = $this->appointmentDateTime(31, '11:00:00');
        $appointment = Appointment::factory()->create([
            'client_id' => $client->id,
            'stylist_id' => $stylist->id,
            'service_id' => $service->id,
            'appointment_datetime' => $this->appointmentDateTime(30),
        ]);
        $appointment->billingInvoice()->create([
            'total_amount' => 750,
            'payment_status' => BillingInvoice::PAYMENT_UNPAID,
        ]);

        $this->actingAs($customer)
            ->patch(route('appointments.reschedule.update', $appointment), [
                'stylist_id' => $newStylist->id,
                'service_id' => $newService->id,
                'appointment_datetime' => $newAppointmentDateTime,
            ])
            ->assertRedirect(route('appointments.index'));

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'stylist_id' => $newStylist->id,
            'service_id' => $newService->id,
            'appointment_datetime' => $newAppointmentDateTime,
        ]);
        $this->assertDatabaseHas('billing_invoices', [
            'appointment_id' => $appointment->id,
            'total_amount' => '1200.00',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
        ]);
    }

    public function test_customers_cannot_reschedule_inside_the_24_hour_cutoff_or_another_clients_appointment(): void
    {
        $customer = $this->createCustomer();
        $appointment = Appointment::factory()->create([
            'client_id' => $customer->client()->value('id'),
            'appointment_datetime' => now()->addHours(12),
        ]);
        $appointment->billingInvoice()->create([
            'total_amount' => 500,
            'payment_status' => BillingInvoice::PAYMENT_UNPAID,
        ]);
        $payload = [
            'stylist_id' => $appointment->stylist_id,
            'service_id' => $appointment->service_id,
            'appointment_datetime' => $this->appointmentDateTime(30),
        ];

        $this->actingAs($customer)
            ->get(route('appointments.reschedule', $appointment))
            ->assertForbidden();

        $this->patch(route('appointments.reschedule.update', $appointment), $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('appointment');

        $otherCustomer = $this->createCustomer();
        $this->actingAs($otherCustomer)
            ->patch(route('appointments.reschedule.update', $appointment), $payload)
            ->assertForbidden();
    }

    public function test_customers_cannot_reschedule_paid_or_cancelled_appointments(): void
    {
        $customer = $this->createCustomer();
        $clientId = $customer->client()->value('id');
        $paidAppointment = Appointment::factory()->create([
            'client_id' => $clientId,
            'appointment_datetime' => $this->appointmentDateTime(30),
        ]);
        $paidAppointment->billingInvoice()->create([
            'total_amount' => 500,
            'payment_status' => BillingInvoice::PAYMENT_PAID,
        ]);
        $cancelledAppointment = Appointment::factory()->create([
            'client_id' => $clientId,
            'status' => Appointment::STATUS_CANCELLED,
            'appointment_datetime' => $this->appointmentDateTime(30),
        ]);
        $cancelledAppointment->billingInvoice()->create([
            'total_amount' => 500,
            'payment_status' => BillingInvoice::PAYMENT_UNPAID,
        ]);
        $payload = [
            'stylist_id' => $paidAppointment->stylist_id,
            'service_id' => $paidAppointment->service_id,
            'appointment_datetime' => $this->appointmentDateTime(31),
        ];

        $this->actingAs($customer)
            ->patch(route('appointments.reschedule.update', $paidAppointment), $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('appointment');

        $payload['stylist_id'] = $cancelledAppointment->stylist_id;
        $payload['service_id'] = $cancelledAppointment->service_id;
        $this->patch(route('appointments.reschedule.update', $cancelledAppointment), $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('appointment');
    }

    public function test_customer_bookings_notify_all_studio_and_admin_users(): void
    {
        $studioUser = User::factory()->studio()->create();
        $adminUser = User::factory()->admin()->create();
        $customer = $this->createCustomer();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create();
        Notification::fake();

        $this->actingAs($customer)
            ->post(route('appointments.store'), [
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => $this->appointmentDateTime(30),
            ])
            ->assertRedirect(route('appointments.index'));

        foreach ([$studioUser, $adminUser] as $studioRecipient) {
            Notification::assertSentTo($studioRecipient, AppointmentNotification::class, fn (AppointmentNotification $notification): bool => $notification->event === 'new_booking');
        }
    }

    public function test_customer_cancellations_notify_all_studio_and_admin_users(): void
    {
        $studioUser = User::factory()->studio()->create();
        $adminUser = User::factory()->admin()->create();
        $customer = $this->createCustomer();
        $appointment = Appointment::factory()->create([
            'client_id' => $customer->client()->value('id'),
            'appointment_datetime' => $this->appointmentDateTime(30),
        ]);
        $appointment->billingInvoice()->create([
            'total_amount' => 500,
            'payment_status' => BillingInvoice::PAYMENT_UNPAID,
        ]);
        Notification::fake();

        $this->actingAs($customer)
            ->patch(route('appointments.cancel', $appointment))
            ->assertRedirect(route('appointments.index'));

        foreach ([$studioUser, $adminUser] as $studioRecipient) {
            Notification::assertSentTo($studioRecipient, AppointmentNotification::class, fn (AppointmentNotification $notification): bool => $notification->event === 'customer_cancelled');
        }
    }

    public function test_weekly_recurring_bookings_create_separate_invoiced_appointments_for_three_months(): void
    {
        $customer = $this->createCustomer();
        $client = $customer->client()->firstOrFail();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create(['duration_min' => 60]);
        $firstAppointment = Carbon::parse($this->appointmentDateTime(8));
        $endDate = now()->addMonthsNoOverflow(3)->endOfDay();
        $expectedCount = 0;
        for ($occurrence = $firstAppointment->copy(); $occurrence->lte($endDate); $occurrence->addWeek()) {
            $expectedCount++;
        }

        $this->actingAs($customer)
            ->from(route('appointments.create'))
            ->post(route('appointments.store'), [
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => $firstAppointment->format('Y-m-d H:i:s'),
                'recurrence_frequency' => 'weekly',
            ])
            ->assertRedirect(route('appointments.index'));

        $seriesId = Appointment::query()->value('recurring_appointment_series_id');
        $this->assertDatabaseHas('recurring_appointment_series', [
            'id' => $seriesId,
            'client_id' => $client->id,
            'frequency' => 'weekly',
        ]);
        $this->assertSame($expectedCount, Appointment::query()->where('recurring_appointment_series_id', $seriesId)->count());
        $this->assertSame($expectedCount, BillingInvoice::query()->count());
    }

    public function test_monthly_recurring_bookings_use_calendar_month_intervals(): void
    {
        $customer = $this->createCustomer();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create();
        $firstAppointment = Carbon::parse($this->appointmentDateTime(8));
        $endDate = now()->addMonthsNoOverflow(3)->endOfDay();
        $expectedCount = 0;
        for ($occurrence = $firstAppointment->copy(); $occurrence->lte($endDate); $occurrence->addMonthNoOverflow()) {
            $expectedCount++;
        }

        $this->actingAs($customer)
            ->post(route('appointments.store'), [
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => $firstAppointment->format('Y-m-d H:i:s'),
                'recurrence_frequency' => 'monthly',
            ])
            ->assertRedirect(route('appointments.index'));

        $series = Appointment::query()->firstOrFail()->recurringAppointmentSeries;
        $this->assertSame('monthly', $series->frequency);
        $this->assertSame($expectedCount, $series->appointments()->count());
    }

    public function test_recurring_booking_rolls_back_all_generated_appointments_when_a_later_slot_conflicts(): void
    {
        $customer = $this->createCustomer();
        $stylist = Stylist::factory()->create();
        $service = Service::factory()->create(['duration_min' => 60]);
        Appointment::factory()->create([
            'stylist_id' => $stylist->id,
            'service_id' => $service->id,
            'appointment_datetime' => $this->appointmentDateTime(22),
        ]);

        $this->actingAs($customer)
            ->from(route('appointments.create'))
            ->post(route('appointments.store'), [
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => $this->appointmentDateTime(8),
                'recurrence_frequency' => 'weekly',
            ])
            ->assertRedirect(route('appointments.create'))
            ->assertSessionHasErrors('appointment_datetime');

        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('recurring_appointment_series', 0);
        $this->assertDatabaseCount('billing_invoices', 0);
    }

    public function test_notification_center_shows_users_own_notifications_and_marks_them_as_read(): void
    {
        $customer = $this->createCustomer();
        $appointment = Appointment::factory()->create([
            'client_id' => $customer->client()->value('id'),
        ]);
        $customer->notify(new AppointmentNotification($appointment, 'booked'));
        $notification = $customer->notifications()->firstOrFail();

        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->where('unreadCount', 1)
                ->has('notifications.data', 1));

        $this->patch(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $customer->fresh()->unreadNotifications()->count());
    }

    public function test_reminder_command_sends_one_email_and_in_app_notification_per_appointment(): void
    {
        $this->travelTo(now()->startOfMinute());
        Notification::fake();
        $customer = $this->createCustomer();
        $appointment = Appointment::factory()->create([
            'client_id' => $customer->client()->value('id'),
            'appointment_datetime' => now()->addHours(24),
        ]);
        $appointment->billingInvoice()->create([
            'total_amount' => 500,
            'payment_status' => BillingInvoice::PAYMENT_UNPAID,
        ]);

        $this->artisan('appointments:send-reminders')->assertSuccessful();
        $this->artisan('appointments:send-reminders')->assertSuccessful();

        Notification::assertSentTo($customer, AppointmentNotification::class, function (AppointmentNotification $notification) use ($customer): bool {
            return $notification->event === 'reminder'
                && $notification->via($customer) === ['database', 'mail'];
        });
        Notification::assertSentToTimes($customer, AppointmentNotification::class, 1);
        $this->assertNotNull($appointment->fresh()->reminder_sent_at);
    }

    private function createCustomer(): User
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Client::factory()->create([
            'user_id' => $customer->id,
            'name' => $customer->name,
        ]);

        return $customer;
    }

    private function appointmentDateTime(int $daysAhead, string $time = '10:00:00'): string
    {
        return now()->addDays($daysAhead)->setTimeFromTimeString($time)->format('Y-m-d H:i:s');
    }
}
