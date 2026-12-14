<?php

namespace App\Http\Requests\Admin;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');
        $type = CouponType::tryFrom((string) $this->input('type'));

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9\-_]+$/', Rule::unique(Coupon::class)->ignore($coupon)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CouponType::class)],
            'amount' => $type === CouponType::FreeShipping
                ? ['nullable']
                : ['required', 'numeric', 'gt:0', $type === CouponType::Percentage ? 'max:100' : 'max:9999999999', 'decimal:0,2'],
            'max_discount' => $type === CouponType::Percentage ? ['nullable', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'] : ['nullable'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'exclude_sale_items' => ['sometimes', 'boolean'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'product_ids' => ['nullable', 'array', 'max:500'],
            'product_ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')->whereNull('deleted_at')],
            'category_ids' => ['nullable', 'array', 'max:200'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(ProductCategory::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Use letters, numbers, dashes and underscores only (e.g. EID25).',
            'amount.max' => 'A percentage discount cannot be more than 100%.',
            'expires_at.after' => 'The expiry date must be after the start date.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['product_ids' => 'products', 'category_ids' => 'categories', 'usage_limit_per_customer' => 'limit per customer'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }
}
