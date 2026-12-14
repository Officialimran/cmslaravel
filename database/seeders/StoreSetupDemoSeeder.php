<?php

namespace Database\Seeders;

use App\Enums\CouponType;
use App\Enums\FreeShippingRequirement;
use App\Enums\ShippingMethodType;
use App\Models\Coupon;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ShippingClass;
use App\Models\ShippingZone;
use App\Models\TaxClass;
use App\Models\TaxRate;
use App\Services\CouponService;
use App\Services\ShippingService;
use App\Services\StoreSettingsService;
use Illuminate\Database\Seeder;

/**
 * Sample store setup for local development: store details, VAT rates, shipping classes, zones for
 * Dhaka, the rest of Bangladesh and abroad, local couriers, an extra mobile-wallet payment method
 * and a range of coupons (active, expired, scheduled, restricted). Safe to run repeatedly.
 */
class StoreSetupDemoSeeder extends Seeder
{
    public function __construct(
        private readonly ShippingService $shipping,
        private readonly CouponService $coupons,
        private readonly StoreSettingsService $settings,
    ) {}

    public function run(): void
    {
        $this->seedStoreDetails();
        $this->seedTax();
        $bulky = $this->seedShippingClasses();
        $this->seedZones($bulky);
        $this->seedCouriers();
        $this->seedPaymentMethods();
        $this->seedCoupons();

        $this->command?->info('Seeded store details, tax rates, shipping zones, couriers, payment methods and coupons.');
    }

    /**
     * Contact details and price display for a Dhaka store; settings already filled in are kept.
     */
    private function seedStoreDetails(): void
    {
        $current = $this->settings->all();
        $details = [
            'store_email' => 'hello@deshi-bazaar.test',
            'store_phone' => '+880 1711-000000',
            'store_address' => "House 12, Road 5, Dhanmondi\nDhaka 1205, Bangladesh",
            'currency_symbol' => '৳',
        ];

        $this->settings->update(array_filter($details, fn (string $key): bool => $current[$key] === '', ARRAY_FILTER_USE_KEY));
    }

    private function seedTax(): void
    {
        $rates = [
            'standard' => [['VAT 15%', 'BD', null, '15.0000', true]],
            'reduced' => [['VAT 7.5%', 'BD', null, '7.5000', true]],
            'zero' => [['VAT exempt', null, null, '0.0000', false]],
        ];

        foreach ($rates as $slug => $classRates) {
            $class = TaxClass::query()->where('slug', $slug)->first();

            if ($class === null) {
                continue;
            }

            foreach ($classRates as [$name, $country, $region, $rate, $shipping]) {
                TaxRate::query()->updateOrCreate(
                    ['tax_class_id' => $class->id, 'country' => $country, 'region' => $region],
                    ['name' => $name, 'rate' => $rate, 'applies_to_shipping' => $shipping, 'is_active' => true],
                );
            }
        }

        // Children's clothing is taxed at the reduced rate in this demo.
        Product::query()->whereIn('slug', ['kids-dino-print-t-shirt', 'girls-tiered-party-frock', 'boys-denim-shorts'])->update(['tax_class' => 'reduced']);
    }

    private function seedShippingClasses(): ShippingClass
    {
        $bulky = ShippingClass::query()->updateOrCreate(['slug' => 'bulky'], ['name' => 'Bulky items', 'description' => 'Bedding, cookware and other large or heavy parcels.']);
        ShippingClass::query()->updateOrCreate(['slug' => 'fragile'], ['name' => 'Fragile', 'description' => 'Needs extra packaging.']);

        Product::query()->whereIn('slug', ['cotton-bedsheet-set-king', 'microfiber-comforter', 'non-stick-frying-pan-26cm'])->update(['shipping_class_id' => $bulky->id]);

        return $bulky;
    }

    private function seedZones(ShippingClass $bulky): void
    {
        if (ShippingZone::query()->exists()) {
            return;
        }

        $this->shipping->saveZone([
            'name' => 'Inside Dhaka',
            'locations' => [['country' => 'BD', 'region' => 'Dhaka']],
            'methods' => [
                ['type' => ShippingMethodType::FlatRate->value, 'name' => 'Standard delivery', 'delivery_estimate' => '1–2 days', 'cost' => '60', 'class_costs' => [$bulky->id => '100']],
                ['type' => ShippingMethodType::FlatRate->value, 'name' => 'Same-day express', 'delivery_estimate' => 'Today, order before 2 pm', 'cost' => '150', 'class_costs' => [$bulky->id => '150']],
                ['type' => ShippingMethodType::FreeShipping->value, 'name' => 'Free delivery', 'description' => 'On orders of 3,000 or more', 'delivery_estimate' => '1–3 days', 'free_shipping_requirement' => FreeShippingRequirement::MinAmountOrCoupon->value, 'min_amount' => '3000'],
                ['type' => ShippingMethodType::LocalPickup->value, 'name' => 'Pick up from Gulshan showroom', 'delivery_estimate' => 'Ready in 4 hours', 'cost' => '0'],
            ],
        ]);

        $this->shipping->saveZone([
            'name' => 'Outside Dhaka',
            'locations' => [['country' => 'BD']],
            'methods' => [
                ['type' => ShippingMethodType::FlatRate->value, 'name' => 'Standard delivery', 'delivery_estimate' => '3–5 days', 'cost' => '120', 'class_costs' => [$bulky->id => '150']],
                ['type' => ShippingMethodType::FreeShipping->value, 'name' => 'Free delivery', 'description' => 'On orders of 5,000 or more', 'delivery_estimate' => '3–6 days', 'free_shipping_requirement' => FreeShippingRequirement::MinAmountOrCoupon->value, 'min_amount' => '5000'],
            ],
        ]);

        $this->shipping->saveZone([
            'name' => 'International',
            'locations' => [['country' => 'IN'], ['country' => 'AE'], ['country' => 'GB'], ['country' => 'US']],
            'methods' => [
                ['type' => ShippingMethodType::FlatRate->value, 'name' => 'International courier', 'delivery_estimate' => '7–14 days', 'cost' => '2500', 'is_taxable' => false],
            ],
        ]);
    }

    private function seedCouriers(): void
    {
        $couriers = [
            ['pathao', 'Pathao Courier', '09610003030', 'https://pathao.com', 'https://merchant.pathao.com/tracking?consignment_id={tracking}', true],
            ['steadfast', 'Steadfast Courier', '09678045045', 'https://steadfast.com.bd', 'https://steadfast.com.bd/t/{tracking}', true],
            ['redx', 'RedX', '09610007339', 'https://redx.com.bd', 'https://redx.com.bd/track-parcel/?trackingId={tracking}', true],
            ['sundarban', 'Sundarban Courier', '09612000000', 'https://sundarbancourierltd.com', null, true],
            ['ecourier', 'eCourier', null, 'https://ecourier.com.bd', null, false],
        ];

        foreach ($couriers as [$code, $name, $phone, $website, $tracking, $active]) {
            Courier::query()->updateOrCreate(['code' => $code], ['name' => $name, 'phone' => $phone, 'website' => $website, 'tracking_url' => $tracking, 'is_active' => $active]);
        }
    }

    private function seedPaymentMethods(): void
    {
        PaymentMethod::query()->where('code', 'bank_transfer')->update([
            'instructions' => "Transfer the total to:\nDemo Fashion Ltd · City Bank, Gulshan branch\nAccount no. 1234 5678 9012\nUse {order_number} as the reference, then send us your transaction ID.",
        ]);
        PaymentMethod::query()->where('code', 'cod')->update(['max_order_amount' => '50000']);

        PaymentMethod::query()->updateOrCreate(['code' => 'bkash'], [
            'name' => 'bKash (Send Money)',
            'description' => 'Pay from your bKash wallet and share the transaction ID.',
            'instructions' => 'Send Money to 01700-000000 (personal) with {order_number} as the reference, then enter the bKash transaction ID.',
            'gateway' => 'offline',
            'customer_reference' => true,
            'max_order_amount' => '25000',
            'is_active' => true,
            'position' => 3,
        ]);
        PaymentMethod::query()->updateOrCreate(['code' => 'nagad'], [
            'name' => 'Nagad',
            'description' => 'Coming soon.',
            'gateway' => 'offline',
            'customer_reference' => true,
            'is_active' => false,
            'position' => 4,
        ]);
    }

    private function seedCoupons(): void
    {
        $womens = ProductCategory::query()->whereIn('slug', ['womens-fashion', 'saree', 'kurti-tops', 'salwar-kameez'])->pluck('id')->all();
        $audio = Product::query()->whereIn('slug', ['wireless-earbuds-pro', 'over-ear-studio-headphones', 'portable-bluetooth-speaker'])->pluck('id')->all();

        $coupons = [
            ['code' => 'WELCOME10', 'description' => '10% off your first order (up to 500)', 'type' => CouponType::Percentage->value, 'amount' => '10', 'max_discount' => '500', 'min_order_amount' => '1000', 'usage_limit_per_customer' => 1],
            ['code' => 'FLAT200', 'description' => '200 off orders of 2,000 or more', 'type' => CouponType::FixedCart->value, 'amount' => '200', 'min_order_amount' => '2000', 'usage_limit' => 200],
            ['code' => 'FREESHIP', 'description' => 'Free delivery on orders of 1,500 or more', 'type' => CouponType::FreeShipping->value, 'min_order_amount' => '1500'],
            ['code' => 'VIP15', 'description' => "15% off women's fashion (not on sale items)", 'type' => CouponType::Percentage->value, 'amount' => '15', 'exclude_sale_items' => true, 'category_ids' => $womens],
            ['code' => 'SOUND300', 'description' => '300 off selected audio products', 'type' => CouponType::FixedCart->value, 'amount' => '300', 'product_ids' => $audio, 'usage_limit' => 50, 'usage_limit_per_customer' => 2],
            ['code' => 'EID25', 'description' => 'Eid sale: 25% off (ended)', 'type' => CouponType::Percentage->value, 'amount' => '25', 'max_discount' => '1500', 'starts_at' => now()->subDays(75), 'expires_at' => now()->subDays(45)],
            ['code' => 'NEWYEAR20', 'description' => 'New Year: 20% off', 'type' => CouponType::Percentage->value, 'amount' => '20', 'max_discount' => '1000', 'starts_at' => now()->addDays(20)->startOfDay(), 'expires_at' => now()->addDays(27)->endOfDay()],
            ['code' => 'SUMMER5', 'description' => 'Paused summer promotion', 'type' => CouponType::Percentage->value, 'amount' => '5', 'is_active' => false],
        ];

        foreach ($coupons as $data) {
            $this->coupons->save(
                ['is_active' => true, 'exclude_sale_items' => false, ...$data],
                Coupon::query()->where('code', $data['code'])->first(),
            );
        }
    }
}
