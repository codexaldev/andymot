<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TaxRate;
use App\Support\Math\DecimalCalculator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class TaxRateService
{
    public function __construct(
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @return Collection<int, TaxRate>
     */
    public function listAll(): Collection
    {
        return TaxRate::query()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): TaxRate
    {
        return DB::transaction(function () use ($data): TaxRate {
            $isDefault = (bool) ($data['is_default'] ?? false);
            $isActive = $isDefault ? true : (bool) ($data['is_active'] ?? true);

            if ($isDefault) {
                TaxRate::query()->where('is_default', true)->update(['is_default' => false]);
            }

            return TaxRate::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'rate' => $this->calculator->roundUnit((string) $data['rate']),
                'sunat_code' => $this->nullableTrim($data['sunat_code'] ?? null),
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TaxRate $taxRate, array $data): TaxRate
    {
        return DB::transaction(function () use ($taxRate, $data): TaxRate {
            $isDefault = (bool) ($data['is_default'] ?? $taxRate->is_default);
            $isActive = (bool) ($data['is_active'] ?? $taxRate->is_active);

            if ($taxRate->is_default && ! $isDefault) {
                $hasAnotherDefault = TaxRate::query()
                    ->whereKeyNot($taxRate->id)
                    ->where('is_default', true)
                    ->exists();

                if (! $hasAnotherDefault) {
                    throw ValidationException::withMessages([
                        'is_default' => 'Debe existir al menos una tasa de impuesto predeterminada activa.',
                    ]);
                }
            }

            if ($isDefault && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => 'No se puede desactivar la tasa de impuesto predeterminada.',
                ]);
            }

            if ($isDefault) {
                TaxRate::query()
                    ->whereKeyNot($taxRate->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $taxRate->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'rate' => $this->calculator->roundUnit((string) $data['rate']),
                'sunat_code' => $this->nullableTrim($data['sunat_code'] ?? null),
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);

            $taxRate->save();

            return $taxRate->refresh();
        });
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
