<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FuelType;
use App\Models\Client;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class VehicleService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public static function normalizeIdentifier(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $collapsed = preg_replace('/\s+/', '', trim($value)) ?? '';

        return $collapsed === '' ? null : strtoupper($collapsed);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Vehicle>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Vehicle::query()
            ->with('currentOwner')
            ->orderByDesc('id');

        $fuelType = $filters['fuel_type'] ?? null;
        if (is_string($fuelType) && in_array($fuelType, FuelType::values(), true)) {
            $query->where('fuel_type', $fuelType);
        }

        if (($filters['without_plate'] ?? null) === '1') {
            $query->whereNull('plate');
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('plate', 'like', $term)
                    ->orWhere('vin', 'like', $term)
                    ->orWhere('engine_number', 'like', $term)
                    ->orWhere('municipal_code', 'like', $term)
                    ->orWhere('model', 'like', $term)
                    ->orWhereHas('currentOwner', static function ($ownerQuery) use ($term): void {
                        $ownerQuery->where('full_name', 'like', $term)
                            ->orWhere('document_number', 'like', $term);
                    });
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Vehicle
    {
        $plate = self::normalizeIdentifier($data['plate'] ?? null);
        $vin = self::normalizeIdentifier($data['vin'] ?? null);
        $engineNumber = self::normalizeIdentifier($data['engine_number'] ?? null);

        $this->assertHasIdentifier($plate, $vin, $engineNumber);

        $ownerId = isset($data['current_owner_id']) && is_numeric($data['current_owner_id'])
            ? (int) $data['current_owner_id']
            : null;

        if ($ownerId !== null) {
            $this->assertEligibleOwner($ownerId, 'current_owner_id');
        }

        return DB::transaction(function () use ($data, $plate, $vin, $engineNumber, $ownerId): Vehicle {
            $vehicle = Vehicle::query()->create([
                'plate' => $plate,
                'vin' => $vin,
                'engine_number' => $engineNumber,
                'municipal_code' => $this->nullableUpperTrim($data['municipal_code'] ?? null),
                'brand' => $this->nonEmptyString($data['brand'] ?? null, 'Bajaj'),
                'model' => trim((string) $data['model']),
                'year' => isset($data['year']) && is_numeric($data['year']) ? (int) $data['year'] : null,
                'color' => $this->nullableTrim($data['color'] ?? null),
                'engine_displacement_cc' => isset($data['engine_displacement_cc']) && is_numeric($data['engine_displacement_cc'])
                    ? (int) $data['engine_displacement_cc']
                    : null,
                'fuel_type' => FuelType::from((string) $data['fuel_type']),
                'current_odometer_km' => isset($data['current_odometer_km']) && is_numeric($data['current_odometer_km'])
                    ? max(0, (int) $data['current_odometer_km'])
                    : 0,
                'current_owner_id' => $ownerId,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            if ($ownerId !== null) {
                VehicleOwner::query()->create([
                    'vehicle_id' => $vehicle->id,
                    'client_id' => $ownerId,
                    'started_at' => now(),
                    'ended_at' => null,
                    'is_current' => true,
                    'notes' => 'Propietario inicial registrado al alta de la mototaxi.',
                ]);
            }

            return $vehicle->load('currentOwner');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Vehicle $vehicle, array $data): Vehicle
    {
        $plate = self::normalizeIdentifier($data['plate'] ?? null);
        $vin = self::normalizeIdentifier($data['vin'] ?? null);
        $engineNumber = self::normalizeIdentifier($data['engine_number'] ?? null);

        $this->assertHasIdentifier($plate, $vin, $engineNumber);

        return DB::transaction(function () use ($vehicle, $data, $plate, $vin, $engineNumber): Vehicle {
            $vehicle->fill([
                'plate' => $plate,
                'vin' => $vin,
                'engine_number' => $engineNumber,
                'municipal_code' => $this->nullableUpperTrim($data['municipal_code'] ?? null),
                'brand' => $this->nonEmptyString($data['brand'] ?? null, 'Bajaj'),
                'model' => trim((string) $data['model']),
                'year' => isset($data['year']) && is_numeric($data['year']) ? (int) $data['year'] : null,
                'color' => $this->nullableTrim($data['color'] ?? null),
                'engine_displacement_cc' => isset($data['engine_displacement_cc']) && is_numeric($data['engine_displacement_cc'])
                    ? (int) $data['engine_displacement_cc']
                    : null,
                'fuel_type' => FuelType::from((string) $data['fuel_type']),
                'current_odometer_km' => isset($data['current_odometer_km']) && is_numeric($data['current_odometer_km'])
                    ? max(0, (int) $data['current_odometer_km'])
                    : $vehicle->current_odometer_km,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $vehicle->is_active),
            ]);

            $vehicle->save();

            return $vehicle->refresh()->load('currentOwner');
        });
    }

    /**
     * Atomically transfers vehicle ownership in vehicle_owners without altering past records (CA-03-04).
     */
    public function transferOwner(User $actor, Vehicle $vehicle, int $newOwnerId, ?string $notes = null): Vehicle
    {
        $this->assertEligibleOwner($newOwnerId, 'new_owner_id');

        return DB::transaction(function () use ($actor, $vehicle, $newOwnerId, $notes): Vehicle {
            $locked = Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_owner_id === $newOwnerId) {
                throw ValidationException::withMessages([
                    'new_owner_id' => 'El cliente seleccionado ya figura como propietario vigente de esta mototaxi.',
                ]);
            }

            $previousOwnerId = $locked->current_owner_id;
            $transitionTime = now();

            VehicleOwner::query()
                ->where('vehicle_id', $locked->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'ended_at' => $transitionTime,
                ]);

            VehicleOwner::query()->create([
                'vehicle_id' => $locked->id,
                'client_id' => $newOwnerId,
                'started_at' => $transitionTime,
                'ended_at' => null,
                'is_current' => true,
                'notes' => $this->nullableTrim($notes) ?? 'Transferencia de propiedad registrada.',
            ]);

            $locked->current_owner_id = $newOwnerId;
            $locked->save();

            $this->auditLogger->log(
                logName: 'vehicles',
                event: 'owner_transferred',
                description: 'Cambio de propietario registrado para la mototaxi #'.$locked->id.'.',
                subject: $locked,
                causer: $actor,
                properties: [
                    'vehicle_id' => $locked->id,
                    'plate' => $locked->plate,
                    'previous_owner_id' => $previousOwnerId,
                    'new_owner_id' => $newOwnerId,
                    'notes' => $this->nullableTrim($notes),
                ],
            );

            return $locked->refresh()->load(['currentOwner', 'ownershipHistory.client']);
        });
    }

    private function assertHasIdentifier(?string $plate, ?string $vin, ?string $engineNumber): void
    {
        if ($plate === null && $vin === null && $engineNumber === null) {
            throw ValidationException::withMessages([
                'plate' => 'Si la mototaxi no tiene placa, debes ingresar el VIN o el número de motor.',
            ]);
        }
    }

    private function assertEligibleOwner(int $clientId, string $field): void
    {
        $client = Client::query()->find($clientId);

        if (! $client instanceof Client || $client->is_anonymized || ! $client->is_active) {
            throw ValidationException::withMessages([
                $field => 'El propietario seleccionado debe ser un cliente activo y no anonimizado.',
            ]);
        }
    }

    private function nonEmptyString(mixed $value, string $fallback): string
    {
        if (! is_string($value) || trim($value) === '') {
            return $fallback;
        }

        return trim($value);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpperTrim(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }
}
