<?php

namespace App\Http\Requests\Admin;

use App\Enums\BackorderPolicy;
use App\Enums\DiscountType;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Models\ShippingClass;
use App\Models\TaxClass;
use App\Services\ContentSanitizer;
use App\Services\Pricing\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

/**
 * Create (POST) or update a product. Sent as multipart/form-data so images can be attached;
 * updates use POST with `_method=PUT`. Structured lists (variations, specifications, tags,
 * related products, gallery order) arrive as JSON strings and are decoded before validation.
 *
 * Only base data is accepted: final prices, discount amounts and stock statuses of managed
 * products are always derived on the server.
 */
class SaveProductRequest extends FormRequest
{
    /**
     * Fields sent as JSON strings by the admin panel (API clients may send real arrays).
     *
     * @var list<string>
     */
    private const JSON_FIELDS = ['variations', 'specifications', 'tags', 'related_ids', 'gallery_order', 'category_ids', 'remove_gallery_ids'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->product();
        $isVariable = $this->input('type') === ProductType::Variable->value;
        $isSimple = ! $isVariable;
        $money = ['numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'type' => ['required', Rule::enum(ProductType::class)],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Product::class)->ignore($product)],
            'sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/', Rule::unique(Product::class)->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:64'],
            'short_description' => ['nullable', 'string', 'max:20000'],
            'description' => ['nullable', 'string', 'max:1000000'],
            'brand_id' => ['nullable', 'integer', Rule::exists(Brand::class, 'id')],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(ProductCategory::class, 'id')],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:50'],
            'related_ids' => ['nullable', 'array', 'max:30'],
            'related_ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')->withoutTrashed(), Rule::notIn(array_filter([$product?->id]))],
            'specifications' => ['nullable', 'array', 'max:50'],
            'specifications.*.name' => ['required', 'string', 'max:100'],
            'specifications.*.value' => ['required', 'string', 'max:255'],
            'is_featured' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::enum(ProductStatus::class)],

            // Pricing.
            'regular_price' => [Rule::requiredIf($isSimple), 'nullable', ...$money],
            'cost_price' => ['nullable', ...$money],
            'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'discount_value' => ['nullable', 'required_with:discount_type', 'numeric', 'gt:0', 'decimal:0,2', Rule::when(
                $this->input('discount_type') === DiscountType::Percentage->value,
                ['max:100'],
                ['max:9999999999.99'],
            )],
            'discount_starts_at' => ['nullable', 'date'],
            'discount_ends_at' => ['nullable', 'date', 'after_or_equal:discount_starts_at'],

            // Inventory.
            'manage_stock' => ['sometimes', 'boolean'],
            'stock_quantity' => [Rule::requiredIf($isSimple && $this->boolean('manage_stock')), 'nullable', 'integer', 'min:0', 'max:10000000'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'backorders' => ['required', Rule::enum(BackorderPolicy::class)],
            'stock_status' => ['nullable', Rule::enum(StockStatus::class)],

            // Shipping.
            'weight' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,3'],
            'length' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'width' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'height' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'shipping_class_id' => ['nullable', 'integer', Rule::exists(ShippingClass::class, 'id')],
            'tax_class' => ['nullable', 'string', Rule::exists(TaxClass::class, 'slug')],

            // SEO.
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_keyword' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],

            // Images.
            'featured_image' => ['nullable', File::image()->types(['jpeg', 'png', 'webp'])->max(3 * 1024)],
            'remove_featured_image' => ['sometimes', 'boolean'],
            'gallery' => ['nullable', 'array', 'max:'.config('ecommerce.max_gallery_images')],
            'gallery.*' => [File::image()->types(['jpeg', 'png', 'webp'])->max(3 * 1024)],
            'remove_gallery_ids' => ['nullable', 'array'],
            'remove_gallery_ids.*' => ['integer', Rule::exists(ProductImage::class, 'id')->where('product_id', $product?->id ?? 0)],
            'gallery_order' => ['nullable', 'array'],
            'gallery_order.*' => ['integer'],

            // Variations: exactly color, size, SKU, quantity and price.
            'variations' => [Rule::requiredIf($isVariable), 'nullable', 'array', $isVariable ? 'min:1' : 'max:0', 'max:'.config('ecommerce.max_variations')],
            'variations.*.id' => ['nullable', 'integer', Rule::exists(ProductVariation::class, 'id')->where('product_id', $product?->id ?? 0)],
            'variations.*.color_name' => ['required', 'string', 'max:50'],
            'variations.*.color_code' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variations.*.size' => ['required', 'string', 'max:30'],
            'variations.*.sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/', 'distinct:ignore_case'],
            'variations.*.quantity' => ['required', 'integer', 'min:0', 'max:10000000'],
            'variations.*.price' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * Cross-field checks: unique color + size per product, variation SKUs not used by other
     * products, total gallery size, and a fixed discount that does not exceed a simple product's price.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->validateVariationCombinations($validator);
                $this->validateVariationSkus($validator);
                $this->validateFixedDiscount($validator);
                $this->validateGalleryCount($validator);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'variations.*.color_name' => 'color name',
            'variations.*.color_code' => 'color',
            'variations.*.size' => 'size',
            'variations.*.sku' => 'variation SKU',
            'variations.*.quantity' => 'quantity',
            'variations.*.price' => 'price',
            'specifications.*.name' => 'attribute name',
            'specifications.*.value' => 'attribute value',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'variations.required' => 'A variable product needs at least one variation.',
            'variations.min' => 'A variable product needs at least one variation.',
            'variations.max' => 'Only variable products can have variations.',
            'variations.*.sku.distinct' => 'Each variation needs its own SKU.',
            'variations.*.color_code.regex' => 'Pick a color.',
            'variations.*.id.exists' => 'This variation no longer belongs to the product. Reload the page.',
            'discount_value.max' => $this->input('discount_type') === DiscountType::Percentage->value
                ? 'A percentage discount cannot be more than 100%.'
                : 'The discount value is too large.',
            'related_ids.*.not_in' => 'A product cannot be related to itself.',
            'category_ids.*.exists' => 'One of the selected categories no longer exists.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->string('name'))]);
        }

        foreach (self::JSON_FIELDS as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $this->merge([$field => $value === '' ? [] : (is_array($decoded) ? $decoded : $value)]);
            }
        }

        foreach (['short_description', 'description'] as $field) {
            if (is_string($this->input($field)) && ContentSanitizer::isBlank($this->input($field))) {
                $this->merge([$field => null]);
            }
        }

        foreach (['brand_id', 'discount_type', 'discount_value', 'discount_starts_at', 'discount_ends_at', 'shipping_class_id', 'tax_class', 'cost_price', 'low_stock_threshold', 'regular_price', 'stock_quantity', 'stock_status', 'sku'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        if (is_array($this->input('variations'))) {
            $this->merge(['variations' => array_values(array_map(
                fn (mixed $row): mixed => is_array($row) ? array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $row) : $row,
                $this->input('variations'),
            ))]);
        }
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    private function validateVariationCombinations(Validator $validator): void
    {
        $seen = [];

        foreach ($this->input('variations') ?? [] as $index => $row) {
            $key = Str::lower($row['color_name']).'|'.Str::lower($row['size']);

            if (isset($seen[$key])) {
                $validator->errors()->add("variations.{$index}.size", "{$row['color_name']} / {$row['size']} is already listed. Each color and size combination can only be added once.");
            }

            $seen[$key] = true;
        }
    }

    /**
     * Variation SKUs must be unique across the catalog. Rows of this product may keep (or swap)
     * their own SKUs; any other owner is a conflict.
     */
    private function validateVariationSkus(Validator $validator): void
    {
        $rows = $this->input('variations') ?? [];

        if ($rows === []) {
            return;
        }

        $taken = ProductVariation::query()
            ->whereIn('sku', array_column($rows, 'sku'))
            ->when($this->product(), fn ($query, Product $product) => $query->where('product_id', '!=', $product->id))
            ->pluck('sku')
            ->map(fn (string $sku): string => Str::lower($sku))
            ->all();

        foreach ($rows as $index => $row) {
            if (in_array(Str::lower($row['sku']), $taken, true)) {
                $validator->errors()->add("variations.{$index}.sku", "The SKU {$row['sku']} is already used by another product.");
            }
        }
    }

    private function validateFixedDiscount(Validator $validator): void
    {
        if ($this->input('type') !== ProductType::Simple->value || $this->input('discount_type') !== DiscountType::Fixed->value) {
            return;
        }

        if (Money::toMinor($this->input('discount_value')) > Money::toMinor($this->input('regular_price'))) {
            $validator->errors()->add('discount_value', 'A fixed discount cannot be more than the regular price.');
        }
    }

    private function validateGalleryCount(Validator $validator): void
    {
        $product = $this->product();
        $existing = $product ? $product->images()->reorder()->count() - count($this->input('remove_gallery_ids') ?? []) : 0;
        $max = (int) config('ecommerce.max_gallery_images');

        if ($existing + count($this->file('gallery') ?? []) > $max) {
            $validator->errors()->add('gallery', "A product can have at most {$max} gallery images.");
        }
    }
}
