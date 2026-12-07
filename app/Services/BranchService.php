<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BranchService
{
    /**
     * @return Collection<int, Branch>
     */
    public function listAll(): Collection
    {
        return Branch::query()
            ->withCount('users')
            ->orderByDesc('is_main')
            ->orderBy('code')
            ->get();
    }

    /**
     * @return Collection<int, Branch>
     */
    public function listActive(): Collection
    {
        return Branch::query()
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('code')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Branch
    {
        return DB::transaction(function () use ($data): Branch {
            $hasAnyBranch = Branch::query()->exists();
            $isMain = $hasAnyBranch ? (bool) ($data['is_main'] ?? false) : true;
            $isActive = $isMain ? true : (bool) ($data['is_active'] ?? true);

            if ($isMain) {
                Branch::query()->where('is_main', true)->update(['is_main' => false]);
            }

            return Branch::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'fiscal_address' => $this->nullableTrim($data['fiscal_address'] ?? null),
                'ubigeo' => $this->nullableTrim($data['ubigeo'] ?? null),
                'sunat_establishment_code' => $this->normalizeEstablishmentCode($data['sunat_establishment_code'] ?? '0000'),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'is_main' => $isMain,
                'is_active' => $isActive,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data): Branch {
            $isMain = (bool) ($data['is_main'] ?? $branch->is_main);
            $isActive = (bool) ($data['is_active'] ?? $branch->is_active);

            if ($branch->is_main && ! $isMain) {
                $hasAnotherMain = Branch::query()
                    ->whereKeyNot($branch->id)
                    ->where('is_main', true)
                    ->exists();

                if (! $hasAnotherMain) {
                    throw ValidationException::withMessages([
                        'is_main' => 'Debe existir al menos una sucursal principal activa.',
                    ]);
                }
            }

            if ($isMain && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => 'No se puede desactivar la sucursal principal. Marca otra sede como principal primero.',
                ]);
            }

            if ($branch->is_active && ! $isActive) {
                $otherActiveExists = Branch::query()
                    ->whereKeyNot($branch->id)
                    ->where('is_active', true)
                    ->exists();

                if (! $otherActiveExists) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Debe permanecer al menos una sucursal activa en el sistema.',
                    ]);
                }
            }

            if ($isMain) {
                Branch::query()
                    ->whereKeyNot($branch->id)
                    ->where('is_main', true)
                    ->update(['is_main' => false]);
            }

            $branch->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'fiscal_address' => $this->nullableTrim($data['fiscal_address'] ?? null),
                'ubigeo' => $this->nullableTrim($data['ubigeo'] ?? null),
                'sunat_establishment_code' => $this->normalizeEstablishmentCode($data['sunat_establishment_code'] ?? $branch->sunat_establishment_code),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'is_main' => $isMain,
                'is_active' => $isActive,
            ]);

            $branch->save();

            return $branch->refresh();
        });
    }

    private function normalizeEstablishmentCode(mixed $value): string
    {
        $raw = is_string($value) ? trim($value) : '0000';

        return $raw === '' ? '0000' : str_pad($raw, 4, '0', STR_PAD_LEFT);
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
