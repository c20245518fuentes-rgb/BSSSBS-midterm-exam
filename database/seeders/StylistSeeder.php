<?php

namespace Database\Seeders;

use App\Models\Stylist;
use Illuminate\Database\Seeder;

class StylistSeeder extends Seeder
{
    /** @var list<array{name: string, phone: string, specialization: string}> */
    public const STYLISTS = [
        ['name' => 'Alex Ramos', 'phone' => '+639991234567', 'specialization' => 'Hair Colorist'],
        ['name' => 'Bella Cruz', 'phone' => '+639992345678', 'specialization' => 'Senior Stylist'],
        ['name' => 'Carlo Diaz', 'phone' => '+639993456789', 'specialization' => 'Barber'],
        ['name' => 'Diana Lim', 'phone' => '+639994567890', 'specialization' => 'Nail Technician'],
        ['name' => 'Ethan Tan', 'phone' => '+639995678901', 'specialization' => 'Makeup Artist'],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::STYLISTS as $stylist) {
            Stylist::query()->firstOrCreate(
                ['phone' => $stylist['phone']],
                ['name' => $stylist['name'], 'specialization' => $stylist['specialization']],
            );
        }
    }
}
