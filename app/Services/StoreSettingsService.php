<?php

namespace App\Services;

use App\Enums\TaxBasis;
use App\Models\SiteOption;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDOException;
use Throwable;

/**
 * Store-wide details, currency, checkout, stock, tax, shipping, payment, invoice, return, review
 * and email settings.
 *
 * Kept in the site_options table under "store." keys (site options only read the keys they
 * define, so the two never collide). Values not saved yet fall back to the defaults below; the
 * settings that started life in config/ecommerce.php (currency, country, order prefix, low stock
 * level) fall back to that config, and once saved they replace it for the whole application
 * (see applyToConfig()).
 */
class StoreSettingsService
{
    /**
     * Every setting with its default value.
     *
     * @var array<string, bool|string>
     */
    public const DEFAULTS = [
        'store_name' => '',
        'store_email' => '',
        'store_phone' => '',
        'store_address' => '',
        'store_logo' => '',
        'currency' => '',
        'currency_symbol' => '',
        'currency_position' => 'left',
        'thousand_separator' => 'comma',
        'decimal_separator' => 'dot',
        'price_decimals' => '2',
        'default_country' => '',
        'order_prefix' => '',
        'low_stock_threshold' => '',
        'tax_enabled' => true,
        'prices_include_tax' => true,
        'tax_based_on' => 'shipping',
        'shipping_tax_class' => 'standard',
        'shipping_enabled' => true,
        'guest_checkout' => true,
        'cod_paid_on_delivery' => true,
        'invoice_generation' => 'order',
        'invoice_prefix' => 'INV-',
        'credit_note_prefix' => 'CN-',
        'invoice_footer' => 'Thank you for shopping with us.',
        'returns_enabled' => true,
        'return_window_days' => '14',
        'reviews_enabled' => true,
        'reviews_require_approval' => true,
        'reviews_verified_only' => false,
        'email_new_order' => true,
        'email_new_customer' => true,
        'email_stock_alert' => true,
        'email_return_requested' => true,
        'email_new_review' => false,
        'email_order_placed' => true,
        'email_order_status' => true,
        'email_payment_confirmed' => true,
        'email_refund_update' => true,
        'email_shipping_update' => true,
    ];

    /**
     * When invoices are created automatically: when the order is placed, when it is fully paid, or
     * never (staff create them from the order page).
     *
     * @var list<string>
     */
    public const INVOICE_GENERATION = ['order', 'payment', 'manual'];

    /**
     * Where the currency symbol goes: "৳100", "100৳", "৳ 100" or "100 ৳".
     *
     * @var list<string>
     */
    public const CURRENCY_POSITIONS = ['left', 'right', 'left_space', 'right_space'];

    /**
     * Digit group and decimal separators by name (names survive request trimming; a space does not).
     *
     * @var array<string, string>
     */
    public const SEPARATORS = ['comma' => ',', 'dot' => '.', 'space' => ' ', 'apostrophe' => "'", 'none' => ''];

    /**
     * Settings that fall back to (and, once saved, override) a config value.
     *
     * @var array<string, string>
     */
    private const CONFIG_KEYS = [
        'store_name' => 'app.name',
        'currency' => 'ecommerce.currency',
        'default_country' => 'ecommerce.default_country',
        'order_prefix' => 'ecommerce.orders.number_prefix',
        'low_stock_threshold' => 'ecommerce.low_stock_threshold',
    ];

    /**
     * Settings applied to the config on boot (the store name stays separate from the site name).
     *
     * @var list<string>
     */
    private const APPLIED_TO_CONFIG = ['currency', 'default_country', 'order_prefix', 'low_stock_threshold'];

    private const LOGO_DIRECTORY = 'store';

    private const PREFIX = 'store.';

    private const CACHE_KEY = 'store-settings';

    /**
     * @return array<string, bool|string>
     */
    public function all(): array
    {
        $stored = $this->stored();
        $settings = [];

        foreach (self::DEFAULTS as $key => $default) {
            $value = $stored[$key] ?? $default;
            $settings[$key] = is_bool($default) ? (bool) $value : (string) $value;

            if ($settings[$key] === '' && isset(self::CONFIG_KEYS[$key])) {
                $settings[$key] = (string) config(self::CONFIG_KEYS[$key]);
            }
        }

        if (! in_array($settings['currency_position'], self::CURRENCY_POSITIONS, true)) {
            $settings['currency_position'] = self::DEFAULTS['currency_position'];
        }

        foreach (['thousand_separator', 'decimal_separator'] as $key) {
            if (! array_key_exists($settings[$key], self::SEPARATORS)) {
                $settings[$key] = self::DEFAULTS[$key];
            }
        }

        if (TaxBasis::tryFrom($settings['tax_based_on']) === null) {
            $settings['tax_based_on'] = self::DEFAULTS['tax_based_on'];
        }

        if (! in_array($settings['invoice_generation'], self::INVOICE_GENERATION, true)) {
            $settings['invoice_generation'] = self::DEFAULTS['invoice_generation'];
        }

        return $settings;
    }

    public function get(string $key): bool|string
    {
        return $this->all()[$key] ?? self::DEFAULTS[$key];
    }

    /**
     * Make saved currency, country, order prefix and low stock settings the application's config,
     * so every part of the store uses them. Called on boot; does nothing before the database is
     * ready (fresh installs, migrations).
     */
    public function applyToConfig(): void
    {
        try {
            $stored = $this->stored();
        } catch (QueryException|PDOException) {
            return;
        }

        foreach (self::APPLIED_TO_CONFIG as $key) {
            $value = trim((string) ($stored[$key] ?? ''));

            if ($value !== '') {
                config([self::CONFIG_KEYS[$key] => $key === 'low_stock_threshold' ? (int) $value : $value]);
            }
        }
    }

    /**
     * How money in the store currency is displayed.
     *
     * @return array{code: string, symbol: string, position: string, decimals: int, thousand_separator: string, decimal_separator: string}
     */
    public function currencyFormat(): array
    {
        $settings = $this->all();

        return [
            'code' => strtoupper($settings['currency']),
            'symbol' => $settings['currency_symbol'],
            'position' => $settings['currency_position'],
            'decimals' => max(0, min(2, (int) $settings['price_decimals'])),
            'thousand_separator' => self::SEPARATORS[$settings['thousand_separator']],
            'decimal_separator' => self::SEPARATORS[$settings['decimal_separator']],
        ];
    }

    /**
     * An amount formatted for display. Amounts in another currency (orders placed before the store
     * currency changed) show that currency's code instead of the store's symbol.
     */
    public function formatMoney(string|int|float|null $amount, ?string $currency = null): string
    {
        $format = $this->currencyFormat();
        $own = $currency === null || strtoupper($currency) === $format['code'];
        $symbol = $own && $format['symbol'] !== '' ? $format['symbol'] : strtoupper($currency ?? $format['code']);
        $value = (float) ($amount ?? 0);
        $number = number_format(abs($value), $format['decimals'], $format['decimal_separator'], $format['thousand_separator']);
        $space = ! $own || $format['symbol'] === '' || str_ends_with($format['position'], '_space') ? ' ' : '';
        $formatted = str_starts_with($format['position'], 'right') ? $number.$space.$symbol : $symbol.$space.$number;

        return ($value < 0 ? '-' : '').$formatted;
    }

    /**
     * Store name and contact details for invoices, reports and emails.
     *
     * @return array{name: string, email: string|null, phone: string|null, address: string|null, logo_url: string|null}
     */
    public function details(): array
    {
        $settings = $this->all();
        $blank = fn (string $value): ?string => trim($value) !== '' ? trim($value) : null;

        return [
            'name' => $settings['store_name'],
            'email' => $blank($settings['store_email']),
            'phone' => $blank($settings['store_phone']),
            'address' => $blank($settings['store_address']),
            'logo_url' => $this->logoUrl(),
        ];
    }

    public function logoUrl(): ?string
    {
        $path = (string) $this->get('store_logo');

        return $path !== '' ? Storage::disk(config('cms.media_disk'))->url($path) : null;
    }

    /**
     * Days after delivery during which customers may ask for a return (0 = no limit).
     */
    public function returnWindowDays(): int
    {
        return max(0, (int) $this->get('return_window_days'));
    }

    public function taxBasis(): TaxBasis
    {
        return TaxBasis::from($this->all()['tax_based_on']);
    }

    /**
     * Save the given settings (unknown keys are ignored). A new logo upload ("logo") replaces the
     * current one and "remove_logo" clears it; the old file is deleted once saved.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): void
    {
        $disk = Storage::disk(config('cms.media_disk'));
        $currentLogo = (string) $this->get('store_logo');
        $logo = $values['logo'] ?? null;
        unset($values['store_logo']);
        $newLogo = $logo instanceof UploadedFile ? MediaStorage::store($logo, self::LOGO_DIRECTORY) : null;

        if ($newLogo !== null) {
            $values['store_logo'] = $newLogo;
        } elseif (! empty($values['remove_logo'])) {
            $values['store_logo'] = '';
        }

        try {
            DB::transaction(function () use ($values): void {
                foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
                    SiteOption::query()->updateOrCreate(
                        ['key' => self::PREFIX.$key],
                        ['value' => is_bool(self::DEFAULTS[$key]) ? (bool) $value : (string) $value],
                    );
                }
            });
        } catch (Throwable $exception) {
            if ($newLogo !== null) {
                $disk->delete($newLogo);
            }

            throw $exception;
        }

        Cache::forget(self::CACHE_KEY);

        if ($currentLogo !== '' && array_key_exists('store_logo', $values) && $values['store_logo'] !== $currentLogo) {
            $disk->delete($currentLogo);
        }
    }

    /**
     * Saved values by setting key (without the "store." prefix).
     *
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, fn (): array => SiteOption::query()
            ->where('key', 'like', self::PREFIX.'%')
            ->pluck('value', 'key')
            ->mapWithKeys(fn (mixed $value, string $key): array => [substr($key, strlen(self::PREFIX)) => $value])
            ->all());
    }
}
