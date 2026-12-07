<?php

namespace App\Services;

use App\Models\Stylist;
use Illuminate\Support\Facades\DB;

class StylistCatalogService
{
    /**
     * @param  array{name: string, phone: string, specialization: string}  $data
     */
    public function createStylist(array $data): Stylist
    {
        return DB::transaction(fn (): Stylist => Stylist::query()->create([
            'name' => $this->cleanText($data['name']),
            'phone' => $this->cleanPhone($data['phone']),
            'specialization' => $this->cleanText($data['specialization']),
        ]));
    }

    /**
     * @param  array{name: string, phone: string, specialization: string}  $data
     */
    public function updateStylist(Stylist $stylist, array $data): Stylist
    {
        return DB::transaction(function () use ($stylist, $data): Stylist {
            $stylist->update([
                'name' => $this->cleanText($data['name']),
                'phone' => $this->cleanPhone($data['phone']),
                'specialization' => $this->cleanText($data['specialization']),
            ]);

            return $stylist->refresh();
        });
    }

    public function archiveStylist(Stylist $stylist): Stylist
    {
        $stylist->update(['is_archived' => true]);

        return $stylist->refresh();
    }

    public function unarchiveStylist(Stylist $stylist): Stylist
    {
        $stylist->update(['is_archived' => false]);

        return $stylist->refresh();
    }

    private function cleanPhone(string $phone): string
    {
        $trimmedPhone = trim($phone);
        $digits = preg_replace('/\D+/', '', $trimmedPhone) ?? '';

        return str_starts_with($trimmedPhone, '+') ? '+'.$digits : $digits;
    }

    private function cleanText(string $value): string
    {
        return trim(strip_tags($value));
    }
}
