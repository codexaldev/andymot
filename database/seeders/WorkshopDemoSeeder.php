<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\FuelType;
use App\Enums\MechanicSpecialty;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use App\Support\Branch\BranchContext;
use App\Support\Validation\PeruvianRucValidator;
use Illuminate\Database\Seeder;

final class WorkshopDemoSeeder extends Seeder
{
    public function run(): void
    {
        $mainBranch = Branch::query()->where('code', 'SUC-01')->first();
        $northBranch = Branch::query()->where('code', 'SUC-02')->first();

        if (! $mainBranch instanceof Branch || ! $northBranch instanceof Branch) {
            return;
        }

        $branchContext = app(BranchContext::class);

        // 1. Seed mechanics/employees isolated per branch (without user_id by default)
        $branchContext->runForBranch($mainBranch->id, static function () use ($mainBranch): void {
            $employees = [
                [
                    'document_type' => DocumentType::Dni,
                    'document_number' => '45218734',
                    'full_name' => 'Carlos Quispe Huamán',
                    'phone' => '+51984512301',
                    'specialty' => MechanicSpecialty::Engine,
                    'commission_type' => CommissionType::PercentageLabor,
                    'commission_value' => '30.0000',
                ],
                [
                    'document_type' => DocumentType::Dni,
                    'document_number' => '46891205',
                    'full_name' => 'Luis Mendoza Rojas',
                    'phone' => '+51976234118',
                    'specialty' => MechanicSpecialty::Electrical,
                    'commission_type' => CommissionType::FixedPerService,
                    'commission_value' => '15.0000',
                ],
            ];

            foreach ($employees as $data) {
                Employee::query()->firstOrCreate(
                    [
                        'branch_id' => $mainBranch->id,
                        'document_type' => $data['document_type']->value,
                        'document_number' => $data['document_number'],
                    ],
                    [
                        ...$data,
                        'branch_id' => $mainBranch->id,
                        'user_id' => null,
                        'is_active' => true,
                    ],
                );
            }
        });

        $branchContext->runForBranch($northBranch->id, static function () use ($northBranch): void {
            $employees = [
                [
                    'document_type' => DocumentType::Dni,
                    'document_number' => '47903412',
                    'full_name' => 'Jorge Paredes Chávez',
                    'phone' => '+51991345602',
                    'specialty' => MechanicSpecialty::Bodywork,
                    'commission_type' => CommissionType::PercentageLabor,
                    'commission_value' => '25.0000',
                ],
                [
                    'document_type' => DocumentType::Dni,
                    'document_number' => '48112233',
                    'full_name' => 'Miguel Salazar Flores',
                    'phone' => '+51992887766',
                    'specialty' => MechanicSpecialty::General,
                    'commission_type' => CommissionType::None,
                    'commission_value' => '0.0000',
                ],
            ];

            foreach ($employees as $data) {
                Employee::query()->firstOrCreate(
                    [
                        'branch_id' => $northBranch->id,
                        'document_type' => $data['document_type']->value,
                        'document_number' => $data['document_number'],
                    ],
                    [
                        ...$data,
                        'branch_id' => $northBranch->id,
                        'user_id' => null,
                        'is_active' => true,
                    ],
                );
            }
        });

        // 2. Seed shared Peruvian clients (DNI, valid SUNAT RUC, CE)
        $validAssociationRuc = '2054128963'.PeruvianRucValidator::calculateCheckDigit('2054128963');

        $client1 = Client::query()->firstOrCreate(
            ['document_type' => DocumentType::Dni->value, 'document_number' => '43219876'],
            [
                'full_name' => 'Juan Carlos Mamani Condori',
                'phone_whatsapp' => '+51987654321',
                'address' => 'Jr. Los Próceres 342, San Juan de Lurigancho, Lima',
                'email' => 'j.mamani@correo.pe',
                'whatsapp_operational_consent' => true,
                'whatsapp_marketing_consent' => true,
                'consent_recorded_at' => now(),
                'is_active' => true,
            ],
        );

        $client2 = Client::query()->firstOrCreate(
            ['document_type' => DocumentType::Ruc->value, 'document_number' => $validAssociationRuc],
            [
                'full_name' => 'ASOCIACIÓN DE MOTOTAXISTAS LOS OLIVOS S.A.C.',
                'phone_whatsapp' => '+51945112233',
                'address' => 'Av. Las Palmeras 1240, Los Olivos, Lima',
                'email' => 'flota@mototaxisolivos.pe',
                'whatsapp_operational_consent' => true,
                'whatsapp_marketing_consent' => false,
                'consent_recorded_at' => now(),
                'is_active' => true,
            ],
        );

        $client3 = Client::query()->firstOrCreate(
            ['document_type' => DocumentType::Dni->value, 'document_number' => '71234568'],
            [
                'full_name' => 'Pedro Antonio Ramírez Vargas',
                'phone_whatsapp' => '+51965432198',
                'address' => 'Mz. C Lt. 14, Comas, Lima',
                'email' => null,
                'whatsapp_operational_consent' => true,
                'whatsapp_marketing_consent' => false,
                'consent_recorded_at' => now(),
                'is_active' => true,
            ],
        );

        // 3. Seed Bajaj 3-wheel mototaxis (with plate and without plate) + vehicle_owners history
        $vehicles = [
            [
                'lookup' => ['plate' => 'B1-4821'],
                'attributes' => [
                    'plate' => 'B1-4821',
                    'vin' => 'MD2A45AZ5RWG10482',
                    'engine_number' => 'AZZWPG10482',
                    'municipal_code' => 'MUNI-SJL-0482',
                    'brand' => 'Bajaj',
                    'model' => 'Torito RE 4T',
                    'year' => 2024,
                    'color' => 'Azul',
                    'engine_displacement_cc' => 199,
                    'fuel_type' => FuelType::DualLpg,
                    'current_odometer_km' => 18450,
                    'current_owner_id' => $client1->id,
                ],
            ],
            [
                'lookup' => ['plate' => 'A4-9102'],
                'attributes' => [
                    'plate' => 'A4-9102',
                    'vin' => 'MD2A45AZ8NWG91021',
                    'engine_number' => 'AZZWNG91021',
                    'municipal_code' => 'MUNI-LO-0910',
                    'brand' => 'Bajaj',
                    'model' => 'Maxima Z',
                    'year' => 2023,
                    'color' => 'Rojo',
                    'engine_displacement_cc' => 236,
                    'fuel_type' => FuelType::Lpg,
                    'current_odometer_km' => 32100,
                    'current_owner_id' => $client2->id,
                ],
            ],
            [
                'lookup' => ['vin' => 'MD2A45AZ9SWG00981'],
                'attributes' => [
                    'plate' => null,
                    'vin' => 'MD2A45AZ9SWG00981',
                    'engine_number' => 'AZZWSG00981',
                    'municipal_code' => null,
                    'brand' => 'Bajaj',
                    'model' => 'Torito Crom',
                    'year' => 2025,
                    'color' => 'Verde',
                    'engine_displacement_cc' => 199,
                    'fuel_type' => FuelType::DualCng,
                    'current_odometer_km' => 1250,
                    'current_owner_id' => $client3->id,
                    'notes' => 'Unidad nueva en trámite de placa.',
                ],
            ],
            [
                'lookup' => ['engine_number' => 'AZZWMX55120'],
                'attributes' => [
                    'plate' => null,
                    'vin' => null,
                    'engine_number' => 'AZZWMX55120',
                    'municipal_code' => 'MUNI-COM-0551',
                    'brand' => 'Bajaj',
                    'model' => 'Maxima C',
                    'year' => 2022,
                    'color' => 'Amarillo',
                    'engine_displacement_cc' => 236,
                    'fuel_type' => FuelType::Gasoline,
                    'current_odometer_km' => 41800,
                    'current_owner_id' => $client2->id,
                    'notes' => 'Identificada por número de motor.',
                ],
            ],
        ];

        foreach ($vehicles as $entry) {
            $vehicle = Vehicle::query()->firstOrCreate($entry['lookup'], $entry['attributes']);

            if ($vehicle->current_owner_id !== null && ! VehicleOwner::query()->where('vehicle_id', $vehicle->id)->exists()) {
                VehicleOwner::query()->create([
                    'vehicle_id' => $vehicle->id,
                    'client_id' => $vehicle->current_owner_id,
                    'started_at' => now()->subMonths(2),
                    'ended_at' => null,
                    'is_current' => true,
                    'notes' => 'Propietario inicial sembrado.',
                ]);
            }
        }
    }
}
