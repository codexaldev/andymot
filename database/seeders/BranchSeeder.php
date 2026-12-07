<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

final class BranchSeeder extends Seeder
{
    public function run(): void
    {
        if (Branch::query()->exists()) {
            return;
        }

        $company = CompanySetting::query()->first();

        Branch::query()->create([
            'code' => 'SUC-01',
            'name' => 'Sede Principal',
            'address' => $company?->address ?: 'Av. Principal 123, Lima, Perú',
            'fiscal_address' => $company?->address ?: 'Av. Principal 123, Lima, Perú',
            'ubigeo' => '150101',
            'sunat_establishment_code' => '0000',
            'phone' => $company?->phone,
            'is_main' => true,
            'is_active' => true,
        ]);
    }
}
