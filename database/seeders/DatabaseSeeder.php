<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            CompanySettingSeeder::class,
            TaxRateSeeder::class,
            PaymentCatalogSeeder::class,
            RolesAndPermissionsSeeder::class,
            BranchSeeder::class,
            BootstrapAdminSeeder::class,
            WorkshopDemoSeeder::class,
            CatalogAndSeriesSeeder::class,
            MaintenanceKitSeeder::class,
            InventoryAndPurchasesSeeder::class,
            WorkshopServiceOrderSeeder::class,
        ]);
    }
}
