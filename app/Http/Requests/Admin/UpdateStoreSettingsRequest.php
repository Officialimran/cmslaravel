<?php

namespace App\Http\Requests\Admin;

use App\Enums\NotificationEvent;
use App\Enums\TaxBasis;
use App\Models\TaxClass;
use App\Services\StoreSettingsService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class UpdateStoreSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Codes are stored upper case ("bd" → "BD", "usd" → "USD").
     */
    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn (mixed $value): mixed => is_string($value) ? strtoupper(trim($value)) : $value,
            $this->only(['currency', 'default_country']),
        ));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $separators = array_keys(StoreSettingsService::SEPARATORS);

        return [
            'store_name' => ['required', 'string', 'max:100'],
            'store_email' => ['nullable', 'email', 'max:191'],
            'store_phone' => ['nullable', 'string', 'max:30'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)],
            'remove_logo' => ['sometimes', 'boolean'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'currency_symbol' => ['nullable', 'string', 'max:5'],
            'currency_position' => ['required', Rule::in(StoreSettingsService::CURRENCY_POSITIONS)],
            'thousand_separator' => ['required', Rule::in($separators)],
            'decimal_separator' => ['required', Rule::in(['dot', 'comma']), 'different:thousand_separator'],
            'price_decimals' => ['required', 'integer', 'between:0,2'],
            'default_country' => ['required', 'string', 'size:2', 'alpha'],
            'order_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'tax_enabled' => ['required', 'boolean'],
            'prices_include_tax' => ['required', 'boolean'],
            'tax_based_on' => ['required', Rule::enum(TaxBasis::class)],
            'shipping_tax_class' => ['required', 'string', Rule::exists(TaxClass::class, 'slug')],
            'shipping_enabled' => ['required', 'boolean'],
            'guest_checkout' => ['required', 'boolean'],
            'cod_paid_on_delivery' => ['required', 'boolean'],
            'invoice_generation' => ['required', Rule::in(StoreSettingsService::INVOICE_GENERATION)],
            'invoice_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'credit_note_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]+$/', 'different:invoice_prefix'],
            'invoice_footer' => ['nullable', 'string', 'max:300'],
            'returns_enabled' => ['required', 'boolean'],
            'return_window_days' => ['required', 'integer', 'min:0', 'max:365'],
            'reviews_enabled' => ['required', 'boolean'],
            'reviews_require_approval' => ['required', 'boolean'],
            'reviews_verified_only' => ['required', 'boolean'],
            ...collect(NotificationEvent::cases())->mapWithKeys(fn (NotificationEvent $event): array => [$event->settingKey() => ['required', 'boolean']])->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'currency.regex' => 'Use the three-letter ISO currency code, e.g. BDT or USD.',
            'decimal_separator.different' => 'The decimal separator must differ from the thousands separator.',
            'order_prefix.regex' => 'Use letters, numbers, dashes and slashes only.',
            'invoice_prefix.regex' => 'Use letters, numbers, dashes and slashes only.',
            'credit_note_prefix.regex' => 'Use letters, numbers, dashes and slashes only.',
            'credit_note_prefix.different' => 'Credit notes need a different prefix from invoices.',
        ];
    }
}
