<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\CustomerActivityType;
use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Notifications\NewReviewNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Product reviews: customers write them (one per product), staff approve, reject, reply and
 * delete. The product's rating_average and rating_count are recalculated from approved reviews
 * whenever a review is added, moderated or removed.
 */
class ReviewService
{
    public function __construct(
        private readonly StoreSettingsService $settings,
        private readonly CustomerService $customers,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * Why the customer cannot review this product (null when they can).
     */
    public function customerIssue(Product $product, User $customer): ?string
    {
        if (! $this->settings->get('reviews_enabled')) {
            return 'Product reviews are switched off.';
        }

        if ($product->reviews()->where('user_id', $customer->id)->exists()) {
            return 'You have already reviewed this product.';
        }

        if ($this->settings->get('reviews_verified_only') && $this->purchaseOf($product, $customer) === null) {
            return 'Only customers who have received this product can review it.';
        }

        return null;
    }

    /**
     * The customer's latest delivered order containing the product (which makes the review a
     * verified purchase).
     */
    public function purchaseOf(Product $product, User $customer): ?Order
    {
        return $customer->orders()
            ->where('status', OrderStatus::Delivered)
            ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
            ->latest('placed_at')
            ->first();
    }

    /**
     * @param  array{rating: int, title?: string|null, body: string}  $data
     *
     * @throws ActionNotAllowedException when the customer may not review the product.
     * @throws ValidationException when they already reviewed it.
     */
    public function create(Product $product, User $customer, array $data, ?string $ip = null): ProductReview
    {
        if (($issue = $this->customerIssue($product, $customer)) !== null) {
            throw new ActionNotAllowedException($issue);
        }

        $purchase = $this->purchaseOf($product, $customer);

        try {
            $review = DB::transaction(function () use ($product, $customer, $data, $ip, $purchase): ProductReview {
                $review = $product->reviews()->create([
                    'user_id' => $customer->id,
                    'order_id' => $purchase?->id,
                    'author_name' => $customer->name,
                    'author_email' => $customer->email,
                    'rating' => $data['rating'],
                    'title' => $data['title'] ?? null,
                    'body' => $data['body'],
                    'status' => $this->settings->get('reviews_require_approval') ? ReviewStatus::Pending : ReviewStatus::Approved,
                    'is_verified_purchase' => $purchase !== null,
                    'ip_address' => $ip,
                ]);

                $this->refreshRating($product->id);
                $this->customers->log($customer, CustomerActivityType::ReviewPosted, "Reviewed {$product->name} ({$review->rating} stars).", ['product_id' => $product->id, 'product_review_id' => $review->id], null, $ip);
                $this->notifier->staff(AdminPermission::ReviewsView, new NewReviewNotification($review->setRelation('product', $product)));

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['body' => 'You have already reviewed this product.']);
        }

        return $review;
    }

    /**
     * Approve or reject reviews.
     *
     * @param  list<int>  $ids
     * @return int Reviews changed.
     */
    public function moderate(array $ids, ReviewStatus $status, Admin $admin): int
    {
        return DB::transaction(function () use ($ids, $status, $admin): int {
            $reviews = ProductReview::query()->whereKey($ids)->where('status', '!=', $status)->lockForUpdate()->get();

            ProductReview::query()->whereKey($reviews->modelKeys())->update([
                'status' => $status,
                'moderated_by' => $admin->id,
                'moderated_at' => now(),
            ]);

            $reviews->pluck('product_id')->unique()->each(fn (int $productId) => $this->refreshRating($productId));

            return $reviews->count();
        });
    }

    /**
     * Add, change or (with an empty text) remove the shop's reply.
     */
    public function reply(ProductReview $review, ?string $reply, Admin $admin): ProductReview
    {
        $reply = $reply !== null && trim($reply) !== '' ? trim($reply) : null;

        $review->forceFill([
            'reply' => $reply,
            'reply_admin_id' => $reply !== null ? $admin->id : null,
            'replied_at' => $reply !== null ? now() : null,
        ])->save();

        return $review;
    }

    /**
     * @param  list<int>  $ids
     * @return int Reviews deleted.
     */
    public function delete(array $ids): int
    {
        return DB::transaction(function () use ($ids): int {
            $reviews = ProductReview::query()->whereKey($ids)->lockForUpdate()->get(['id', 'product_id']);
            ProductReview::query()->whereKey($reviews->modelKeys())->delete();
            $reviews->pluck('product_id')->unique()->each(fn (int $productId) => $this->refreshRating($productId));

            return $reviews->count();
        });
    }

    /**
     * Star rating summary of a product's approved reviews.
     *
     * @return array{average: string, count: int, distribution: array<int, int>}
     */
    public function summary(Product $product): array
    {
        $counts = $product->reviews()->approved()->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $distribution = [];

        foreach ([5, 4, 3, 2, 1] as $stars) {
            $distribution[$stars] = (int) ($counts[$stars] ?? 0);
        }

        return ['average' => number_format((float) $product->rating_average, 2, '.', ''), 'count' => (int) $product->rating_count, 'distribution' => $distribution];
    }

    /**
     * Recalculate a product's cached rating from its approved reviews.
     */
    public function refreshRating(int $productId): void
    {
        $stats = ProductReview::query()->approved()->where('product_id', $productId)->selectRaw('COUNT(*) as total, AVG(rating) as average')->first();

        Product::query()->withTrashed()->whereKey($productId)->toBase()->update([
            'rating_count' => (int) ($stats->total ?? 0),
            'rating_average' => round((float) ($stats->average ?? 0), 2),
        ]);
    }
}
