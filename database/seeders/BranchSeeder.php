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
        $company = CompanySetting::query()->first();

        Branch::query()->firstOrCreate(
            ['code' => 'SUC-01'],
            [
                'name' => 'Sede Principal',
                'address' => $company?->address ?: 'Av. Principal 123, Lima, Perú',
                'fiscal_address' => $company?->address ?: 'Av. Principal 123, Lima, Perú',
                'ubigeo' => '150101',
                'sunat_establishment_code' => '0000',
                'phone' => $company?->phone,
                'is_main' => true,
                'is_active' => true,
            ],
        );

        Branch::query()->firstOrCreate(
            ['code' => 'SUC-02'],
            [
                'name' => 'Sede Lima Norte',
                'address' => 'Av. Túpac Amaru 2450, Los Olivos, Lima',
                'fiscal_address' => 'Av. Túpac Amaru 2450, Los Olivos, Lima',
                'ubigeo' => '150117',
                'sunat_establishment_code' => '0001',
                'phone' => '+51 999 222 333',
                'is_main' => false,
                'is_active' => true,
            ],
        );
    }
}
