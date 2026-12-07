<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StylistManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_admin_can_add_a_stylist_and_see_them_in_booking_options(): void
    {
        $this->get(route('stylists.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stylists/Index')
                ->has('stylists.data', 0)
                ->has('archivedStylists', 0));
        $this->get(route('stylists.create'))
            ->assertInertia(fn (Assert $page) => $page->component('Stylists/Create'));

        $this->post(route('stylists.store'), [
            'name' => ' <b>Jamie Test</b> ',
            'phone' => ' +63 (917) 123-4567 ',
            'specialization' => ' <i>Hair Colorist</i> ',
        ])->assertRedirect(route('stylists.index'));

        $this->assertDatabaseHas('stylists', [
            'name' => 'Jamie Test',
            'phone' => '+639171234567',
            'specialization' => 'Hair Colorist',
        ]);

        $this->get(route('stylists.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stylists/Index')
                ->where('stylists.data.0.name', 'Jamie Test'));
        $this->get(route('appointments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Appointments/Create')
                ->where('stylists.0.name', 'Jamie Test'));
    }

    public function test_stylist_phone_numbers_must_be_valid_and_unique(): void
    {
        $stylist = Stylist::factory()->create(['phone' => '+639171234567']);

        $this->from(route('stylists.create'))
            ->post(route('stylists.store'), [
                'name' => 'Another Stylist',
                'phone' => '+63 (917) 123-4567',
                'specialization' => 'Hair Colorist',
            ])
            ->assertRedirect(route('stylists.create'))
            ->assertSessionHasErrors('phone');

        $this->from(route('stylists.create'))
            ->post(route('stylists.store'), [
                'name' => 'Another Stylist',
                'phone' => 'not a phone',
                'specialization' => 'Hair Colorist',
            ])
            ->assertRedirect(route('stylists.create'))
            ->assertSessionHasErrors('phone');

        $this->assertDatabaseCount('stylists', 1);
        $this->assertDatabaseHas('stylists', ['id' => $stylist->id]);
    }

    public function test_admin_can_update_a_stylist_without_changing_their_phone(): void
    {
        $stylist = Stylist::factory()->create(['phone' => '+639171234567']);

        $this->get(route('stylists.edit', $stylist))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stylists/Edit')
                ->where('stylist.name', $stylist->name));

        $this->put(route('stylists.update', $stylist), [
            'name' => ' <b>Updated Stylist</b> ',
            'phone' => '+63 (917) 123-4567',
            'specialization' => ' <i>Nail Technician</i> ',
        ])->assertRedirect(route('stylists.index'));

        $this->assertDatabaseHas('stylists', [
            'id' => $stylist->id,
            'name' => 'Updated Stylist',
            'phone' => '+639171234567',
            'specialization' => 'Nail Technician',
        ]);
    }

    public function test_archiving_preserves_appointments_and_removes_stylist_from_new_bookings(): void
    {
        $stylist = Stylist::factory()->create();
        $appointment = Appointment::factory()->create(['stylist_id' => $stylist->id]);

        $this->patch(route('stylists.archive', $stylist))
            ->assertRedirect(route('stylists.index'));

        $this->assertDatabaseHas('stylists', [
            'id' => $stylist->id,
            'is_archived' => true,
        ]);
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id]);

        $this->get(route('stylists.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Stylists/Index')
                ->has('stylists.data', 0)
                ->where('archivedStylists.0.id', $stylist->id));
        $this->get(route('appointments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Appointments/Index')
                ->where('appointments.data.0.stylist.name', $stylist->name));

        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Client::factory()->create(['user_id' => $customer->id]);
        $service = Service::factory()->create();

        $this->actingAs($customer)
            ->get(route('appointments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Appointments/Create')
                ->has('stylists', 0));

        $this->from(route('appointments.create'))
            ->post(route('appointments.store'), [
                'stylist_id' => $stylist->id,
                'service_id' => $service->id,
                'appointment_datetime' => now()->addDays(30)->setTime(10, 0)->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('appointments.create'))
            ->assertSessionHasErrors('stylist_id');

        $this->actingAs(User::factory()->admin()->create())
            ->patch(route('stylists.unarchive', $stylist))
            ->assertRedirect(route('stylists.index'));

        $this->assertDatabaseHas('stylists', [
            'id' => $stylist->id,
            'is_archived' => false,
        ]);

        $this->actingAs($customer)
            ->get(route('appointments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Appointments/Create')
                ->where('stylists.0.id', $stylist->id));
    }

    public function test_customers_cannot_manage_stylists(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_CUSTOMER]));

        $this->get(route('stylists.index'))->assertForbidden();
        $this->get(route('stylists.create'))->assertForbidden();
        $this->post(route('stylists.store'), [
            'name' => 'Unauthorized Stylist',
            'phone' => '+639171234567',
            'specialization' => 'Hair Colorist',
        ])->assertForbidden();
        $stylist = Stylist::factory()->create();
        $this->put(route('stylists.update', $stylist), [])->assertForbidden();
        $this->patch(route('stylists.archive', $stylist))->assertForbidden();
        $this->patch(route('stylists.unarchive', $stylist))->assertForbidden();

        $this->assertDatabaseCount('stylists', 1);
    }
}
