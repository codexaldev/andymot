<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FuelLevel;
use App\Enums\InspectionItemStatus;
use App\Enums\ServiceOrderPayerType;
use App\Enums\ServiceOrderServiceType;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Workshop\ServiceOrderService;
use App\Support\Branch\BranchContext;
use Illuminate\Database\Seeder;

/**
 * Idempotent Phase 06 demo seeder for Bajaj 3-wheel reception, inspection, contingency, and patio control.
 */
final class WorkshopServiceOrderSeeder extends Seeder
{
    public function run(): void
    {
        if (ServiceOrder::query()->withoutBranchScope()->exists()) {
            return;
        }

        $mainBranch = Branch::query()->where('code', 'SUC-01')->first();
        $northBranch = Branch::query()->where('code', 'SUC-02')->first();
        $admin = User::query()->role(UserRole::GeneralAdmin->value)->first();

        if (! $mainBranch instanceof Branch || ! $northBranch instanceof Branch || ! $admin instanceof User) {
            return;
        }

        $torito = Vehicle::query()->where('plate', 'B1-4821')->first();
        $maxima = Vehicle::query()->where('plate', 'A4-9102')->first();
        $toritoNoPlate = Vehicle::query()->where('vin', 'MD2A45AZ9SWG00981')->first();

        if (! $torito instanceof Vehicle || ! $maxima instanceof Vehicle || ! $toritoNoPlate instanceof Vehicle) {
            return;
        }

        $clientTorito = $torito->currentOwner ?? Client::query()->first();
        $clientMaxima = $maxima->currentOwner ?? $clientTorito;
        $clientNoPlate = $toritoNoPlate->currentOwner ?? $clientTorito;

        if (! $clientTorito instanceof Client || ! $clientMaxima instanceof Client || ! $clientNoPlate instanceof Client) {
            return;
        }

        $mechanicMain = Employee::query()
            ->withoutBranchScope()
            ->where('branch_id', $mainBranch->id)
            ->orderBy('id')
            ->first();

        $mechanicNorth = Employee::query()
            ->withoutBranchScope()
            ->where('branch_id', $northBranch->id)
            ->orderBy('id')
            ->first();

        $service = app(ServiceOrderService::class);
        $branchContext = app(BranchContext::class);

        // SUC-01 demo orders: 1 in_progress, 1 quote, 1 contingency order (received_at != recorded_at)
        $branchContext->runForBranch($mainBranch->id, static function () use (
            $service,
            $admin,
            $torito,
            $maxima,
            $toritoNoPlate,
            $clientTorito,
            $clientMaxima,
            $clientNoPlate,
            $mechanicMain,
        ): void {
            $order1 = $service->create($admin, [
                'initial_status' => ServiceOrderStatus::Received->value,
                'client_id' => $clientTorito->id,
                'vehicle_id' => $torito->id,
                'lead_employee_id' => $mechanicMain?->id,
                'driver_name' => 'Miguel Condori Quispe',
                'driver_phone' => '+51987112233',
                'service_type' => ServiceOrderServiceType::Corrective->value,
                'payer_type' => ServiceOrderPayerType::Client->value,
                'mileage' => 18620,
                'fuel_level' => FuelLevel::Half->value,
                'gas_level' => FuelLevel::Quarter->value,
                'reported_issue' => 'Patinaje de embrague en subida y ruido metálico en freno trasero.',
                'diagnosis_notes' => 'Discos de embrague desgastados y zapatas traseras cristalizadas.',
                'estimated_delivery_at' => now()->addHours(5)->format('Y-m-d H:i:s'),
                'inspection' => [
                    'spare_tire' => InspectionItemStatus::Ok->value,
                    'jack_and_wrench' => InspectionItemStatus::Ok->value,
                    'canopy_roof' => InspectionItemStatus::Ok->value,
                    'windshield' => InspectionItemStatus::Ok->value,
                    'wiper' => InspectionItemStatus::Damaged->value,
                    'doors_curtains' => InspectionItemStatus::Ok->value,
                    'mirrors' => InspectionItemStatus::Ok->value,
                    'radio_speakers' => InspectionItemStatus::Ok->value,
                    'battery' => InspectionItemStatus::Ok->value,
                    'gas_tank_valve' => InspectionItemStatus::Ok->value,
                    'ownership_card_soat' => InspectionItemStatus::Ok->value,
                    'exterior_condition_tags' => ['scratches'],
                    'exterior_notes' => 'Rayón superficial en guardafango delantero.',
                    'valuables_notes' => 'Sin objetos de valor en cabina.',
                ],
            ]);

            $service->transitionStatus(
                actor: $admin,
                serviceOrder: $order1,
                toStatus: ServiceOrderStatus::InProgress,
                expectedLockVersion: $order1->lock_version,
                reason: 'Unidad asignada a bahía de motor y frenos.',
            );

            // Quote ready for 1-click conversion on patio board
            $service->create($admin, [
                'initial_status' => ServiceOrderStatus::Quote->value,
                'client_id' => $clientNoPlate->id,
                'vehicle_id' => $toritoNoPlate->id,
                'lead_employee_id' => $mechanicMain?->id,
                'service_type' => ServiceOrderServiceType::Preventive->value,
                'payer_type' => ServiceOrderPayerType::Client->value,
                'mileage' => 1500,
                'fuel_level' => FuelLevel::ThreeQuarters->value,
                'gas_level' => FuelLevel::Half->value,
                'reported_issue' => 'Presupuesto para primer mantenimiento preventivo 1,500 km y afinamiento GNV.',
                'estimated_delivery_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'inspection' => [
                    'exterior_condition_tags' => ['good_condition'],
                ],
            ]);

            // Contingency offline order (received 3 hours earlier with paper manual_ticket_number)
            $service->create($admin, [
                'initial_status' => ServiceOrderStatus::Received->value,
                'client_id' => $clientMaxima->id,
                'vehicle_id' => $maxima->id,
                'lead_employee_id' => $mechanicMain?->id,
                'driver_name' => 'José Luis Huertas',
                'driver_phone' => '+51944887766',
                'service_type' => ServiceOrderServiceType::Corrective->value,
                'payer_type' => ServiceOrderPayerType::Client->value,
                'mileage' => 32450,
                'fuel_level' => FuelLevel::Quarter->value,
                'gas_level' => FuelLevel::Empty->value,
                'reported_issue' => 'Falla intermitente de encendido y olor a GLP al ralentí.',
                'is_contingency' => true,
                'manual_ticket_number' => 'MAN-SUC01-0014',
                'received_at' => now()->subHours(3)->format('Y-m-d H:i:s'),
                'estimated_delivery_at' => now()->addHours(4)->format('Y-m-d H:i:s'),
                'inspection' => [
                    'spare_tire' => InspectionItemStatus::Missing->value,
                    'gas_tank_valve' => InspectionItemStatus::Damaged->value,
                    'exterior_condition_tags' => ['dents', 'oil_leak'],
                    'exterior_notes' => 'Abolladura menor en puerta lateral derecha.',
                ],
            ]);
        });

        // SUC-02 demo order for same Torito B1-4821 to demonstrate cross-branch R-BR-02 technical history
        $branchContext->runForBranch($northBranch->id, static function () use (
            $service,
            $admin,
            $torito,
            $clientTorito,
            $mechanicNorth,
        ): void {
            $orderNorth = $service->create($admin, [
                'initial_status' => ServiceOrderStatus::Received->value,
                'client_id' => $clientTorito->id,
                'vehicle_id' => $torito->id,
                'lead_employee_id' => $mechanicNorth?->id,
                'service_type' => ServiceOrderServiceType::Preventive->value,
                'payer_type' => ServiceOrderPayerType::Client->value,
                'mileage' => 15200,
                'fuel_level' => FuelLevel::Full->value,
                'gas_level' => FuelLevel::ThreeQuarters->value,
                'reported_issue' => 'Mantenimiento preventivo 15,000 km en sede Norte.',
                'diagnosis_notes' => 'Cambio de aceite 20W50, filtro de aire y regulación de válvulas.',
                'is_contingency' => true,
                'manual_ticket_number' => 'MAN-SUC02-0007',
                'received_at' => now()->subDays(15)->format('Y-m-d H:i:s'),
                'inspection' => [
                    'exterior_condition_tags' => ['good_condition'],
                ],
            ]);

            $orderNorth = $service->transitionStatus($admin, $orderNorth, ServiceOrderStatus::InProgress, $orderNorth->lock_version);
            $orderNorth = $service->transitionStatus($admin, $orderNorth, ServiceOrderStatus::Ready, $orderNorth->lock_version);
            $service->transitionStatus($admin, $orderNorth, ServiceOrderStatus::Delivered, $orderNorth->lock_version, 'Unidad entregada conforme.');
        });
    }
}
