<?php

namespace Tests\Feature;

use Database\Seeders\StylistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StylistSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_studio_stylists_and_can_be_run_more_than_once(): void
    {
        $this->seed(StylistSeeder::class);

        $this->assertDatabaseCount('stylists', 5);
        $this->assertDatabaseHas('stylists', [
            'name' => 'Alex Ramos',
            'phone' => '+639991234567',
            'specialization' => 'Hair Colorist',
        ]);
        $this->assertDatabaseHas('stylists', [
            'name' => 'Ethan Tan',
            'phone' => '+639995678901',
            'specialization' => 'Makeup Artist',
        ]);

        $this->seed(StylistSeeder::class);

        $this->assertDatabaseCount('stylists', 5);
    }
}
