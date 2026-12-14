<?php

namespace App\Http\Requests\Shop;

use App\Enums\AuthGuard;
use App\Http\Requests\Concerns\ValidatesAddress;
use App\Models\CustomerAddress;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checkout. Guests give an email and addresses; signed-in customers may use saved addresses.
 * The client never sends prices or totals. expected_total is optional: when given and different
 * from the server's total, checkout stops so the customer can review the changed prices.
 * An idempotency key (checkout_key or the Idempotency-Key header) makes retries safe.
 * shipping_method_id picks a delivery option of the address's zone (the first one when left out)
 * and coupon_code overrides the cart's coupon; both are checked again by the CheckoutService.
 */
class CheckoutRequest extends FormRequest
{
    use ValidatesAddress;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $customer = $this->customer();
        $usesSavedBilling = $customer !== null && $this->filled('billing_address_id');
        $needsShipping = ! $this->boolean('ship_to_billing', true) && ! ($customer !== null && $this->filled('shipping_address_id'));

        return [
            'email' => [$customer === null ? 'required' : 'nullable', 'email', 'max:255'],
            'billing_address_id' => $this->savedAddressRule($customer),
            'billing' => [$usesSavedBilling ? 'nullable' : 'required', 'array'],
            ...($usesSavedBilling ? [] : $this->addressRules('billing.', 'required', true)),
            'ship_to_billing' => ['sometimes', 'boolean'],
            'shipping_address_id' => $this->savedAddressRule($customer),
            'shipping' => [$needsShipping ? 'required' : 'nullable', 'array'],
            ...($needsShipping ? $this->addressRules('shipping.') : []),
            'payment_method' => ['required', 'string', Rule::exists(PaymentMethod::class, 'code')->where('is_active', true)],
            'shipping_method_id' => ['nullable', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'checkout_key' => ['nullable', 'string', 'min:8', 'max:100', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'expected_total' => ['nullable', 'numeric', 'min:0'],
            'save_addresses' => [$customer === null ? 'prohibited' : 'sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...$this->addressAttributes('billing.', 'billing'),
            ...$this->addressAttributes('shipping.', 'shipping'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['payment_method.exists' => 'Choose an available payment method.'];
    }

    public function customer(): ?User
    {
        $user = $this->user(AuthGuard::User->value);

        return $user instanceof User ? $user : null;
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('checkout_key')) && filled($this->header('Idempotency-Key'))) {
            $this->merge(['checkout_key' => $this->header('Idempotency-Key')]);
        }

        foreach (['billing', 'shipping'] as $type) {
            if (is_array($this->input($type))) {
                $this->merge([$type => [...$this->input($type), 'country' => strtoupper((string) ($this->input("{$type}.country") ?: 'BD'))]]);
            }
        }
    }

    /**
     * A saved address of the signed-in customer (either type may be used for billing or shipping).
     *
     * @return list<mixed>
     */
    private function savedAddressRule(?User $customer): array
    {
        if ($customer === null) {
            return ['prohibited'];
        }

        return ['nullable', 'integer', Rule::exists(CustomerAddress::class, 'id')->where('user_id', $customer->id)];
    }
}
