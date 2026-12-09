<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $sku = $this->input('sku');
        $barcode = $this->input('barcode');
        $oem = $this->input('bajaj_oem_code');
        $categoryId = $this->input('product_category_id');

        $this->merge([
            'sku' => is_string($sku) ? strtoupper(trim($sku)) : $sku,
            'barcode' => is_string($barcode) && trim($barcode) !== '' ? strtoupper(trim($barcode)) : null,
            'bajaj_oem_code' => is_string($oem) && trim($oem) !== '' ? strtoupper(trim($oem)) : null,
            'product_category_id' => $categoryId === '' ? null : $categoryId,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'product_category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')],
            'bajaj_oem_code' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'origin' => ['required', 'string', Rule::enum(ProductOrigin::class)],
            'compatible_models' => ['nullable', 'array', 'max:20'],
            'compatible_models.*' => ['string', 'max:80'],
            'sunat_unit_code' => ['required', 'string', Rule::in(SunatUnitCode::productValues())],
            'is_fractional' => ['sometimes', 'boolean'],
            'tax_affectation' => ['required', 'string', Rule::enum(TaxAffectation::class)],
            'base_sale_price' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'preferential_sale_price' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'vip_sale_price' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'cost_price' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
