<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Supplier;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class SupplierService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Supplier>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Supplier::query()
            ->orderByDesc('is_active')
            ->orderBy('business_name');

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('ruc', 'like', $term)
                    ->orWhere('business_name', 'like', $term)
                    ->orWhere('trade_name', 'like', $term)
                    ->orWhere('contact_name', 'like', $term);
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Supplier
    {
        return DB::transaction(function () use ($data): Supplier {
            return Supplier::query()->create([
                'ruc' => trim((string) $data['ruc']),
                'business_name' => trim((string) $data['business_name']),
                'trade_name' => $this->nullableTrim($data['trade_name'] ?? null),
                'contact_name' => $this->nullableTrim($data['contact_name'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data): Supplier {
            $supplier->fill([
                'ruc' => trim((string) $data['ruc']),
                'business_name' => trim((string) $data['business_name']),
                'trade_name' => $this->nullableTrim($data['trade_name'] ?? null),
                'contact_name' => $this->nullableTrim($data['contact_name'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $supplier->is_active),
            ]);
            $supplier->save();

            return $supplier->refresh();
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
