<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Enums\OrderStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Enums\ReviewStatus;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Notifications\NewCustomerNotification;
use App\Notifications\NewOrderNotification;
use App\Notifications\NewReviewNotification;
use App\Notifications\ReturnRequestedNotification;
use App\Services\InvoiceService;
use App\Services\ReturnService;
use App\Services\ReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sample after-sales data for local development: invoices for the existing orders, returns in
 * every status (with refunds, credit notes and restocked items), product reviews with replies,
 * and a few admin notifications.
 *
 * Everything goes through the real invoice, return and review services (backdated), so refunds,
 * credit notes, stock movements and ratings are what the live system would record. Run
 * SalesDemoSeeder first. Skipped when returns or reviews already exist.
 */
class AfterSalesDemoSeeder extends Seeder
{
    /**
     * What happens to each sample return, in order: type, final status, return all units.
     *
     * @var list<array{0: ReturnType, 1: ReturnStatus, 2: bool}>
     */
    private const RETURNS = [
        [ReturnType::Return, ReturnStatus::Completed, false],
        [ReturnType::RefundOnly, ReturnStatus::Completed, false],
        [ReturnType::Return, ReturnStatus::Completed, true],
        [ReturnType::Return, ReturnStatus::Received, false],
        [ReturnType::Return, ReturnStatus::Approved, false],
        [ReturnType::Return, ReturnStatus::Requested, false],
        [ReturnType::RefundOnly, ReturnStatus::Requested, false],
        [ReturnType::Return, ReturnStatus::Rejected, false],
        [ReturnType::Return, ReturnStatus::Cancelled, false],
    ];

    /**
     * @var array<string, string>
     */
    private const RETURN_NOTES = [
        'damaged' => 'The box was crushed and the item inside is scratched.',
        'defective' => 'It stopped working after two days.',
        'wrong_item' => 'I received a different colour from the one I ordered.',
        'not_as_described' => 'The material feels very different from the photos.',
        'size_or_fit' => 'Too small, I need one size up.',
        'arrived_late' => 'It arrived after the event I bought it for.',
        'changed_mind' => 'I found something that suits me better.',
        'other' => 'Please call me to discuss.',
    ];

    /**
     * @var array<int, list<array{0: string, 1: string}>> rating => title, body
     */
    private const REVIEWS = [
        5 => [
            ['Excellent quality', 'Exactly as pictured and the quality is better than I expected. Will buy again.'],
            ['Highly recommended', 'Fast delivery, well packed and works perfectly. Very happy with this purchase.'],
            ['Worth every taka', 'Great value for the price. My whole family loves it.'],
        ],
        4 => [
            ['Very good', 'Good product overall. Delivery took a day longer than expected, but no complaints otherwise.'],
            ['Nice, fits well', 'Nice finish and comfortable. Colour is slightly darker than the photo.'],
        ],
        3 => [
            ['It is okay', 'Does the job, but the packaging could be better. Average for the price.'],
        ],
        2 => [
            ['Not great', 'The quality is lower than I hoped and the size runs small.'],
        ],
        1 => [
            ['Disappointed', 'Stopped working within a week. I have asked for a return.'],
        ],
    ];

    /**
     * @var list<string>
     */
    private const REPLIES = [
        'Thank you for your kind words! We are glad you love it.',
        'Thanks for the feedback. We have shared your note about the colour with our photography team.',
        'Sorry to hear this. Our support team will contact you to make it right.',
    ];

    private ?Admin $admin = null;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly ReturnService $returns,
        private readonly ReviewService $reviews,
    ) {}

    public function run(): void
    {
        if (ReturnRequest::query()->exists() || ProductReview::query()->exists()) {
            $this->command?->info('After-sales demo data already exists; skipping.');

            return;
        }

        $this->admin = Admin::query()->orderBy('id')->first();

        if ($this->admin === null || ! Order::query()->exists()) {
            $this->command?->warn('No admins or orders; run SuperAdminSeeder and SalesDemoSeeder first.');

            return;
        }

        $notifying = config('ecommerce.notifications.enabled');
        config(['ecommerce.notifications.enabled' => false]);

        try {
            $issued = $this->seedInvoices();
            $returns = $this->seedReturns();
            $reviews = $this->seedReviews();
        } finally {
            Carbon::setTestNow();
            config(['ecommerce.notifications.enabled' => $notifying]);
        }

        $this->seedNotifications();

        $this->command?->info("Seeded {$issued} invoices, {$returns} returns and {$reviews} reviews.");
    }

    /**
     * Issue invoices for orders placed before invoicing existed, dated when each order was placed.
     */
    private function seedInvoices(): int
    {
        $issued = 0;
        $orders = Order::query()
            ->whereNotIn('status', [OrderStatus::Pending, OrderStatus::Cancelled, OrderStatus::Failed])
            ->whereDoesntHave('invoices')
            ->orderBy('placed_at')
            ->get();

        foreach ($orders as $order) {
            Carbon::setTestNow($order->placed_at);
            $this->invoices->issueFor($order);
            $this->invoices->syncStatus($order);
            $issued++;
        }

        Carbon::setTestNow();

        return $issued;
    }

    /**
     * Returns on delivered orders, opened a day or two after delivery and taken to the statuses
     * in RETURNS. Customers open their own; guest returns are opened by staff.
     */
    private function seedReturns(): int
    {
        $delivered = Order::query()
            ->where('status', OrderStatus::Delivered)
            ->with(['items', 'customer'])
            ->latest('placed_at')
            ->limit(count(self::RETURNS) * 3)
            ->get()
            ->shuffle();
        [$registered, $guests] = $delivered->partition(fn (Order $order): bool => $order->customer !== null);
        $reasons = ReturnReason::cases();
        $created = 0;

        foreach (self::RETURNS as $index => [$type, $status, $everything]) {
            // Only customers can ask (staff returns start approved), so requests that are still
            // waiting, rejected or cancelled come from registered customers; the rest from anyone.
            $customerOnly = in_array($status, [ReturnStatus::Requested, ReturnStatus::Rejected, ReturnStatus::Cancelled], true);
            /** @var Order|null $order */
            $order = $customerOnly || $guests->isEmpty() || $index % 2 === 0 ? $registered->shift() : $guests->shift();

            if ($order === null) {
                continue;
            }

            $deliveredAt = $this->returns->deliveredAt($order) ?? $order->placed_at->copy()->addDays(3);
            $at = $this->at($deliveredAt->copy()->addHours(random_int(10, 40)));
            $reason = $reasons[$index % count($reasons)];
            $items = $everything
                ? $order->items->map(fn (OrderItem $item): array => ['order_item_id' => $item->id, 'quantity' => $item->quantity])->all()
                : [['order_item_id' => $order->items->first()->id, 'quantity' => 1]];
            $data = [
                'type' => $type->value,
                'reason' => $reason->value,
                'customer_note' => self::RETURN_NOTES[$reason->value],
                'items' => $items,
            ];

            Carbon::setTestNow($at);
            $byCustomer = $order->customer !== null && $this->returns->customerIssue($order) === null;

            if ($customerOnly && ! $byCustomer) {
                continue;
            }

            $return = $byCustomer
                ? $this->returns->create($order, $data, $order->customer)
                : $this->returns->create($order, [...$data, 'admin_note' => 'Opened after a phone call with the customer.'], null, $this->admin);

            $this->advanceReturn($return, $status, $at);
            $created++;
        }

        return $created;
    }

    private function advanceReturn(ReturnRequest $return, ReturnStatus $status, Carbon $at): void
    {
        $step = function () use (&$at): void {
            $at = $this->at($at->copy()->addHours(random_int(4, 30)));
            Carbon::setTestNow($at);
        };

        if ($status === ReturnStatus::Requested) {
            return;
        }

        if ($status === ReturnStatus::Rejected) {
            $step();
            $this->returns->reject($return, $this->admin, 'The item shows signs of use, which our return policy does not cover.');

            return;
        }

        if ($status === ReturnStatus::Cancelled) {
            $step();
            $this->returns->cancel($return, null, $return->loadMissing('customer')->customer, 'I decided to keep it.');

            return;
        }

        if ($return->status === ReturnStatus::Requested) {
            $step();
            $return = $this->returns->approve($return, $this->admin, 'Approved. Please send the item back with the invoice.');
        }

        if ($status === ReturnStatus::Approved) {
            return;
        }

        if ($return->type === ReturnType::Return) {
            $step();
            $restock = $return->items()->pluck('quantity', 'order_item_id')->all();
            $return = $this->returns->receive($return, $this->admin, $restock, 'Parcel checked; item is in resellable condition.');
        }

        if ($status === ReturnStatus::Completed) {
            $step();
            $amount = $return->type === ReturnType::RefundOnly
                ? bcdiv($return->items_total, '2', 2)
                : $return->items_total;
            $this->returns->complete($return, $this->admin, [
                'amount' => $amount,
                'note' => $return->type === ReturnType::RefundOnly ? 'Half refund agreed with the customer; they keep the item.' : null,
            ]);
        }
    }

    /**
     * Reviews from customers of the products they received (verified) and a few from customers
     * who did not buy them. Most are approved; some wait for moderation and a few are rejected.
     */
    private function seedReviews(): int
    {
        $purchases = Order::query()
            ->where('status', OrderStatus::Delivered)
            ->whereNotNull('user_id')
            ->with(['items:id,order_id,product_id', 'customer'])
            ->get();
        $created = 0;

        foreach ($purchases as $order) {
            foreach ($order->items->unique('product_id') as $item) {
                $product = $item->product_id !== null ? Product::query()->find($item->product_id) : null;

                if ($product === null || random_int(1, 100) > 70) {
                    continue;
                }

                $at = $this->at(($this->returns->deliveredAt($order) ?? $order->placed_at)->copy()->addDays(random_int(1, 6)));
                $created += $this->review($product, $order->customer, $at, random_int(1, 100) <= 75 ? 5 - intdiv(random_int(0, 9), 6) : random_int(1, 3)) ? 1 : 0;
            }
        }

        $products = Product::query()->inRandomOrder()->limit(6)->get();
        $customers = User::query()->inRandomOrder()->limit(6)->get();

        foreach ($products as $index => $product) {
            if (($customer = $customers->get($index)) !== null) {
                $created += $this->review($product, $customer, now()->subDays(random_int(1, 20)), random_int(3, 5)) ? 1 : 0;
            }
        }

        return $created;
    }

    private function review(Product $product, User $customer, Carbon $at, int $rating): bool
    {
        if ($this->reviews->customerIssue($product, $customer) !== null) {
            return false;
        }

        $options = self::REVIEWS[$rating];
        [$title, $body] = $options[array_rand($options)];

        // Recent reviews often still wait for moderation.
        $recent = $at->diffInDays(now(), true) < 3;
        Carbon::setTestNow($at);
        $this->reviews->create($product, $customer, ['rating' => $rating, 'title' => $title, 'body' => $body], '127.0.0.1');
        $review = ProductReview::query()->where('product_id', $product->id)->where('user_id', $customer->id)->firstOrFail();

        if (random_int(1, 100) <= ($recent ? 70 : 8)) {
            Carbon::setTestNow();

            return true;
        }

        Carbon::setTestNow($this->at($at->copy()->addHours(random_int(2, 20))));
        $status = $rating <= 2 && random_int(1, 100) <= 40 ? ReviewStatus::Rejected : ReviewStatus::Approved;
        $this->reviews->moderate([$review->id], $status, $this->admin);

        if ($status === ReviewStatus::Approved && random_int(1, 100) <= 35) {
            $this->reviews->reply($review->refresh(), self::REPLIES[$rating >= 4 ? random_int(0, 1) : 2], $this->admin);
        }

        Carbon::setTestNow();

        return true;
    }

    /**
     * A few unread notifications in the Super Admins' bell for the latest activity.
     */
    private function seedNotifications(): void
    {
        $admins = Admin::role(AdminRole::SuperAdmin->value)->get();

        if ($admins->isEmpty()) {
            return;
        }

        $notifications = new Collection;

        Order::query()->latest('placed_at')->limit(3)->get()
            ->each(fn (Order $order) => $notifications->push(new NewOrderNotification($order)));

        if (($customer = User::query()->latest('id')->first()) !== null) {
            $notifications->push(new NewCustomerNotification($customer));
        }

        if (($return = ReturnRequest::query()->where('status', ReturnStatus::Requested)->latest('id')->first()) !== null) {
            $notifications->push(new ReturnRequestedNotification($return));
        }

        if (($review = ProductReview::query()->where('status', ReviewStatus::Pending)->latest('id')->first()) !== null) {
            $notifications->push(new NewReviewNotification($review));
        }

        foreach ($admins as $admin) {
            $notifications->each(fn ($notification) => $admin->notifyNow($notification, ['database']));
        }
    }

    /**
     * The moment, but never in the future.
     */
    private function at(Carbon $moment): Carbon
    {
        Carbon::setTestNow();

        return $moment->greaterThan(now()) ? now()->subMinutes(random_int(5, 90)) : $moment;
    }
}
