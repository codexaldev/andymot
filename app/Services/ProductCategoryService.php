<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class ProductCategoryService
{
    /**
     * @return Collection<int, ProductCategory>
     */
    public function list(): Collection
    {
        return ProductCategory::query()
            ->withCount('products')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ProductCategory
    {
        $name = trim((string) $data['name']);
        $slug = $this->generateUniqueSlug($name);

        return DB::transaction(function () use ($data, $name, $slug): ProductCategory {
            return ProductCategory::query()->create([
                'name' => $name,
                'slug' => $slug,
                'description' => $this->nullableTrim($data['description'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ProductCategory $category, array $data): ProductCategory
    {
        $name = trim((string) $data['name']);
        $slug = $name !== $category->name
            ? $this->generateUniqueSlug($name, $category->id)
            : $category->slug;

        return DB::transaction(function () use ($category, $data, $name, $slug): ProductCategory {
            $category->fill([
                'name' => $name,
                'slug' => $slug,
                'description' => $this->nullableTrim($data['description'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $category->is_active),
            ]);
            $category->save();

            return $category->refresh();
        });
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'categoria';
        }

        $candidate = $base;
        $counter = 2;

        while (
            ProductCategory::query()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, static fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        return $candidate;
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
