<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\TaxRate;
use Illuminate\Database\Seeder;

final class TaxRateSeeder extends Seeder
{
    public function run(): void
    {
        $rates = [
            [
                'code' => 'IGV',
                'name' => 'IGV 18%',
                'rate' => '18.0000',
                'sunat_code' => '1000',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'code' => 'EXO',
                'name' => 'Exonerado (0%)',
                'rate' => '0.0000',
                'sunat_code' => '9997',
                'is_default' => false,
                'is_active' => true,
            ],
            [
                'code' => 'INA',
                'name' => 'Inafecto (0%)',
                'rate' => '0.0000',
                'sunat_code' => '9998',
                'is_default' => false,
                'is_active' => true,
            ],
        ];

        foreach ($rates as $rateData) {
            TaxRate::query()->firstOrCreate(
                ['code' => $rateData['code']],
                $rateData,
            );
        }
    }
}
