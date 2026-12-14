<?php

namespace Database\Seeders;

use App\Enums\AddressType;
use App\Enums\OrderStatus;
use App\Enums\PaymentTransactionStatus;
use App\Enums\ProductStatus;
use App\Enums\ShipmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\Courier;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CustomerService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sample sales data for local development: customer groups, customers with addresses and notes,
 * about two months of orders in every status, and a few abandoned carts.
 *
 * Orders go through the real cart, checkout, payment, shipment and status services (backdated),
 * so prices, coupons, shipping, tax, stock movements, payments, tracking and status history are
 * exactly what the live system would record. Run StoreSetupDemoSeeder first for shipping zones,
 * tax rates, couriers and coupons.
 * Skipped when orders already exist, so it is safe to run repeatedly.
 */
class SalesDemoSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string}> name, city, area
     */
    private const CUSTOMERS = [
        ['Ayesha Rahman', 'Dhaka', 'Dhanmondi'],
        ['Tanvir Hasan', 'Dhaka', 'Mirpur'],
        ['Nusrat Jahan', 'Chattogram', 'Agrabad'],
        ['Mahmudul Karim', 'Sylhet', 'Zindabazar'],
        ['Farzana Akter', 'Dhaka', 'Uttara'],
        ['Rakibul Islam', 'Khulna', 'Sonadanga'],
        ['Sadia Afrin', 'Rajshahi', 'Shaheb Bazar'],
        ['Imran Hossain', 'Dhaka', 'Gulshan'],
        ['Mehjabin Chowdhury', 'Chattogram', 'Nasirabad'],
        ['Arif Mahmud', 'Barishal', 'Sadar Road'],
        ['Shirin Sultana', 'Dhaka', 'Mohammadpur'],
        ['Kamrul Hasan', 'Cumilla', 'Kandirpar'],
        ['Tahmina Begum', 'Dhaka', 'Banani'],
        ['Sabbir Ahmed', 'Mymensingh', 'Ganginarpar'],
        ['Rumana Yasmin', 'Sylhet', 'Amberkhana'],
        ['Jahid Hasan', 'Gazipur', 'Tongi'],
    ];

    /**
     * @var list<array{0: string, 1: string}> guest name, city
     */
    private const GUESTS = [
        ['Shafiq Rahman', 'Dhaka'], ['Lamia Islam', 'Chattogram'], ['Habibur Rahman', 'Narayanganj'],
        ['Maliha Tasnim', 'Dhaka'], ['Ashraful Alam', 'Bogura'], ['Nabila Haque', 'Sylhet'],
    ];

    private const ORDER_NOTES = [
        'Customer called to confirm the delivery address.',
        'Packed with gift wrap as requested.',
        'Courier pickup scheduled for tomorrow morning.',
        'Customer asked to deliver after 5 pm.',
        'Verified phone number before confirming.',
    ];

    /**
     * Coupons customers sometimes try at checkout (those that do not apply are simply skipped).
     *
     * @var list<string>
     */
    private const COUPONS = ['WELCOME10', 'FLAT200', 'FREESHIP', 'VIP15', 'SOUND300'];

    private const CUSTOMER_NOTES = [
        'Prefers cash on delivery. Usually orders for the whole family.',
        'Wholesale buyer for a boutique in Chattogram; asks for bulk pricing.',
        'Requested that we call before delivery.',
        'Returned an item once due to size; recommend checking the size guide with them.',
    ];

    private ?Admin $admin = null;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly CartService $carts,
        private readonly CheckoutService $checkout,
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly ShipmentService $shipments,
    ) {}

    public function run(): void
    {
        if (Order::query()->exists()) {
            $this->command?->info('Sales demo data already exists; skipping.');

            return;
        }

        $items = $this->purchasableItems();

        if ($items->isEmpty()) {
            $this->command?->warn('No products to sell; run EcommerceDemoSeeder first.');

            return;
        }

        $this->admin = Admin::query()->orderBy('id')->first();
        $groups = $this->seedGroups();
        // Sample orders should not email anyone or fill the admins' notification bell.
        $notifying = config('ecommerce.notifications.enabled');
        config(['ecommerce.notifications.enabled' => false]);

        try {
            $customers = $this->seedCustomers($groups);
            $placed = $this->seedOrders($customers, $items);
            $this->seedAbandonedCarts($items);
        } finally {
            Carbon::setTestNow();
            config(['ecommerce.notifications.enabled' => $notifying]);
        }

        $this->command?->info("Seeded {$customers->count()} customers and {$placed} orders.");
    }

    /**
     * @return array<string, CustomerGroup>
     */
    private function seedGroups(): array
    {
        $definitions = [
            'retail' => ['Retail', 'Regular customers buying for themselves.', true, 1],
            'wholesale' => ['Wholesale', 'Shops and resellers buying in bulk.', false, 1],
            'vip' => ['VIP', 'Our most loyal, high-spending customers.', false, 1],
            'corporate' => ['Corporate', 'Company gifting accounts (paused).', false, 0],
        ];

        $groups = [];

        foreach ($definitions as $slug => [$name, $description, $isDefault, $status]) {
            $groups[$slug] = CustomerGroup::query()->firstOrCreate(['slug' => $slug], [
                'name' => $name, 'description' => $description, 'is_default' => $isDefault, 'status' => $status,
            ]);
        }

        // Accounts created before groups existed join the default group.
        User::query()->whereNull('customer_group_id')->update(['customer_group_id' => $groups['retail']->id]);

        return $groups;
    }

    /**
     * @param  array<string, CustomerGroup>  $groups
     * @return Collection<int, User>
     */
    private function seedCustomers(array $groups): Collection
    {
        foreach (self::CUSTOMERS as $index => [$name, $city, $area]) {
            $email = strtolower(str_replace(' ', '.', $name)).'@example.com';

            if (User::query()->where('email', $email)->exists()) {
                continue;
            }

            Carbon::setTestNow(now()->subDays(random_int(65, 120))->setTime(random_int(8, 22), random_int(0, 59)));

            $group = match (true) {
                $index % 7 === 3 => $groups['wholesale'],
                $index % 5 === 2 => $groups['vip'],
                default => $groups['retail'],
            };

            $customer = $this->customers->create([
                'name' => $name,
                'email' => $email,
                'password' => 'Password123',
                'phone' => '+8801'.random_int(3, 9).str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                'status' => $index === 9 ? UserStatus::Inactive->value : UserStatus::Active->value,
                'customer_group_id' => $group->id,
            ]);

            [$first, $last] = explode(' ', $name, 2);
            $address = [
                'first_name' => $first, 'last_name' => $last, 'phone' => $customer->phone, 'country' => 'BD', 'city' => $city,
                'address_line_1' => 'House '.random_int(1, 120).', Road '.random_int(1, 30).", {$area}", 'postcode' => (string) random_int(1000, 9400),
            ];

            $this->customers->saveAddress($customer, [...$address, 'type' => AddressType::Billing->value, 'label' => 'Home', 'email' => $email]);
            $this->customers->saveAddress($customer, [...$address, 'type' => AddressType::Shipping->value, 'label' => 'Home']);

            if ($index % 4 === 1) {
                $this->customers->saveAddress($customer, [...$address, 'type' => AddressType::Shipping->value, 'label' => 'Office', 'address_line_1' => 'Level '.random_int(2, 12).', '.$area.' Tower', 'is_default' => false]);
            }

            if ($this->admin !== null && $index % 4 === 0) {
                $this->customers->addNote($customer, $this->admin, self::CUSTOMER_NOTES[intdiv($index, 4) % count(self::CUSTOMER_NOTES)]);
            }
        }

        Carbon::setTestNow();

        return User::query()
            ->where('status', UserStatus::Active)
            ->whereHas('roles', fn ($query) => $query->where('name', UserRole::Customer->value))
            ->with('addresses')
            ->get();
    }

    /**
     * Roughly 70 orders over the last 60 days, each advanced through realistic status changes.
     *
     * @param  Collection<int, User>  $customers
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function seedOrders(Collection $customers, Collection $items): int
    {
        $placed = 0;

        for ($daysAgo = 60; $daysAgo >= 0; $daysAgo--) {
            $ordersToday = $daysAgo % 6 === 0 ? 2 : random_int(0, 2);

            for ($n = 0; $n < $ordersToday; $n++) {
                $placedAt = now()->subDays($daysAgo)->setTime(random_int(9, 22), random_int(0, 59));

                if ($placedAt->isFuture()) {
                    $placedAt = now()->subMinutes(random_int(10, 300));
                }

                Carbon::setTestNow($placedAt);
                $customer = random_int(1, 100) <= 75 ? $customers->random() : null;
                $order = $this->placeOrder($customer, $items);

                if ($order !== null) {
                    $this->advance($order, $daysAgo);
                    $placed++;
                }

                Carbon::setTestNow();
            }
        }

        return $placed;
    }

    /**
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function placeOrder(?User $customer, Collection $items): ?Order
    {
        $cart = $this->carts->findOrCreate(null, $customer);
        $this->carts->clear($cart);

        foreach ($items->random(random_int(1, 3)) as $item) {
            try {
                $this->carts->add($cart, $item['product'], $item['variation'], random_int(1, 100) <= 80 ? 1 : random_int(2, 3));
            } catch (ValidationException) {
                // Sold out by an earlier demo order: skip the line.
            }
        }

        if ($cart->items()->count() === 0) {
            return null;
        }

        $data = $customer !== null ? $this->customerCheckout($customer) : $this->guestCheckout();

        if (random_int(1, 100) <= 30) {
            try {
                $this->carts->applyCoupon($cart, self::COUPONS[array_rand(self::COUPONS)], $customer, $data['email'] ?? null);
            } catch (ValidationException) {
                // The coupon does not apply to this cart: check out without it.
            }
        }

        $data['shipping_method_id'] = $this->chooseShipping($cart, $data, $customer);

        try {
            return $this->checkout->place($cart, $data, $customer)['order'];
        } catch (ValidationException) {
            $this->carts->clear($cart);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function customerCheckout(User $customer): array
    {
        $billing = $customer->addresses->firstWhere('type', AddressType::Billing);
        $shipping = $customer->addresses->where('type', AddressType::Shipping)->shuffle()->first();

        return [
            'billing_address_id' => $billing?->id,
            'billing' => $billing ? null : $this->guestAddress($customer->name, 'Dhaka'),
            'ship_to_billing' => $shipping === null,
            'shipping_address_id' => $shipping?->id,
            'payment_method' => $this->pick(['cod' => 60, 'bank_transfer' => 25, 'bkash' => 15]),
            'customer_note' => random_int(1, 100) <= 15 ? 'Please call before delivery.' : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function guestCheckout(): array
    {
        [$name, $city] = self::GUESTS[array_rand(self::GUESTS)];

        return [
            'email' => strtolower(str_replace(' ', '.', $name)).'@guest.example.com',
            'billing' => $this->guestAddress($name, $city),
            'ship_to_billing' => true,
            'payment_method' => $this->pick(['cod' => 80, 'bkash' => 20]),
        ];
    }

    /**
     * A delivery option for the order's address: usually the first (standard), sometimes another.
     *
     * @param  array<string, mixed>  $data
     */
    private function chooseShipping(Cart $cart, array $data, ?User $customer): ?int
    {
        $address = ! ($data['ship_to_billing'] ?? true) && ! empty($data['shipping_address_id'])
            ? $customer?->addresses->firstWhere('id', $data['shipping_address_id'])
            : (! empty($data['billing_address_id']) ? $customer?->addresses->firstWhere('id', $data['billing_address_id']) : null);
        $city = $address->city ?? ($data['billing']['city'] ?? null);
        $methods = collect($this->carts->summarize($cart, ['country' => 'BD', 'city' => $city], $customer)['shipping_methods']);

        if ($methods->isEmpty()) {
            return null;
        }

        return random_int(1, 100) <= 70 ? $methods->first()['id'] : $methods->random()['id'];
    }

    /**
     * @param  array<string, int>  $weights  value => weight
     */
    private function pick(array $weights): string
    {
        $roll = random_int(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }

    /**
     * @return array<string, string>
     */
    private function guestAddress(string $name, string $city): array
    {
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');

        return [
            'first_name' => $first, 'last_name' => $last, 'phone' => '+88017'.random_int(10000000, 99999999),
            'address_line_1' => 'House '.random_int(1, 99).', Lane '.random_int(1, 15), 'city' => $city, 'country' => 'BD',
        ];
    }

    /**
     * Move an order along its lifecycle according to its age, recording each step a few hours apart.
     */
    private function advance(Order $order, int $daysAgo): void
    {
        $roll = random_int(1, 100);

        $path = match (true) {
            $daysAgo <= 1 => $roll <= 60 ? [] : [OrderStatus::Confirmed],
            $daysAgo <= 3 => $roll <= 50 ? [OrderStatus::Confirmed, OrderStatus::Processing] : [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped],
            $roll <= 8 => [OrderStatus::Cancelled],
            $roll <= 11 => [OrderStatus::Failed],
            $roll <= 14 => [OrderStatus::OnHold],
            $roll <= 18 => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Refunded],
            $daysAgo <= 6 => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped],
            default => [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered],
        };

        Carbon::setTestNow();
        $realNow = now();
        $at = $order->placed_at->copy();

        foreach ($path as $status) {
            $at = $at->addHours(random_int(3, 30));

            if ($at->greaterThan($realNow)) {
                break;
            }

            Carbon::setTestNow($at);
            $note = match ($status) {
                OrderStatus::Cancelled => 'Customer asked to cancel by phone.',
                OrderStatus::Failed => 'Could not reach the customer to confirm.',
                OrderStatus::OnHold => 'Waiting for payment confirmation.',
                OrderStatus::Refunded => 'Item returned in original condition.',
                default => null,
            };

            match ($status) {
                OrderStatus::Shipped => $this->ship($order),
                OrderStatus::Delivered => $this->deliver($order),
                OrderStatus::Refunded => $this->refund($order, $note),
                default => $this->orders->changeStatus($order, $status, $this->admin, $note),
            };

            if ($status === OrderStatus::Confirmed && $this->isPrepaid($order)) {
                $this->settlePayment($order, true);
            }

            if ($status === OrderStatus::OnHold && $this->isPrepaid($order)) {
                $this->settlePayment($order, false);
            }

            $order->refresh();
        }

        // Some customers report their transfer before the order is confirmed.
        if ($path === [] && $this->isPrepaid($order) && random_int(1, 100) <= 50) {
            $this->settlePayment($order, false);
        }

        if ($this->admin !== null && random_int(1, 100) <= 20) {
            $this->orders->addNote($order, $this->admin, self::ORDER_NOTES[array_rand(self::ORDER_NOTES)]);
        }
    }

    private function isPrepaid(Order $order): bool
    {
        return in_array($order->payment_method, ['bank_transfer', 'bkash'], true);
    }

    /**
     * The customer reports their transfer reference; staff confirm it when $confirm is true.
     */
    private function settlePayment(Order $order, bool $confirm): void
    {
        $prefix = $order->payment_method === 'bkash' ? 'BK' : 'CBL';
        $payment = $order->payments()->where('status', PaymentTransactionStatus::Pending)->first()
            ?? $this->payments->submitReference($order, $prefix.strtoupper(bin2hex(random_bytes(4))));

        if ($confirm) {
            $this->payments->confirm($payment, $this->admin, null, 'Matched against the statement.');
        }
    }

    /**
     * Hand the order to a courier: a shipment with a tracking number, then "in transit"
     * (which marks the order shipped).
     */
    private function ship(Order $order): void
    {
        $courier = Courier::query()->where('is_active', true)->inRandomOrder()->first();
        $shipment = $this->shipments->create($order, [
            'courier_id' => $courier?->id,
            'courier_name' => $courier === null ? 'Store delivery' : null,
            'tracking_number' => strtoupper(substr($courier->code ?? 'DL', 0, 2)).random_int(10000000, 99999999),
            'cost' => (string) random_int(60, 150),
        ], $this->admin);

        Carbon::setTestNow(now()->addHour());
        $this->shipments->track($shipment, ['status' => ShipmentStatus::InTransit->value, 'location' => 'Dhaka sorting hub'], $this->admin);
    }

    /**
     * Out for delivery, then delivered (which marks the order delivered and, for cash on
     * delivery, records the collected cash).
     */
    private function deliver(Order $order): void
    {
        $shipment = $order->shipments()->latest('id')->first();

        if ($shipment === null) {
            $this->orders->changeStatus($order, OrderStatus::Delivered, $this->admin);

            return;
        }

        $deliveredAt = now();
        Carbon::setTestNow($deliveredAt->copy()->subHours(3));
        $this->shipments->track($shipment, ['status' => ShipmentStatus::OutForDelivery->value, 'location' => $order->shipping_address['city'] ?? null], $this->admin);
        Carbon::setTestNow($deliveredAt);
        $this->shipments->track($shipment, ['status' => ShipmentStatus::Delivered->value, 'note' => 'Received by the customer.'], $this->admin);
    }

    /**
     * The customer returned the order: pay the money back and put the items back in stock.
     */
    private function refund(Order $order, ?string $note): void
    {
        $order->refresh();

        if (bccomp($order->refundableAmount(), '0', 2) > 0) {
            $this->payments->refund($order, ['amount' => $order->refundableAmount(), 'note' => $note], $this->admin);
        }

        $this->orders->changeStatus($order, OrderStatus::Refunded, $this->admin, $note, true);
    }

    /**
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function seedAbandonedCarts(Collection $items): void
    {
        foreach ([2, 5, 9] as $daysAgo) {
            Carbon::setTestNow(now()->subDays($daysAgo));
            $cart = $this->carts->findOrCreate(null, null);

            foreach ($items->random(2) as $item) {
                try {
                    $this->carts->add($cart, $item['product'], $item['variation'], 1);
                } catch (ValidationException) {
                    // Out of stock: leave it out.
                }
            }

            Carbon::setTestNow();
        }

        Cart::query()->whereDoesntHave('items')->delete();
    }

    /**
     * Active products that can be sold: variations of variable products, and simple products.
     *
     * @return Collection<int, array{product: Product, variation: ProductVariation|null}>
     */
    private function purchasableItems(): Collection
    {
        return Product::query()
            ->where('status', ProductStatus::Active)
            ->with('variations')
            ->get()
            ->flatMap(fn (Product $product): array => $product->isVariable()
                ? $product->variations->where('quantity', '>', 2)->map(fn (ProductVariation $variation): array => ['product' => $product, 'variation' => $variation])->all()
                : [['product' => $product, 'variation' => null]])
            ->values();
    }
}
