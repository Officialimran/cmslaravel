<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's star rating and review of a product. Only approved reviews are public and count
 * towards the product's cached rating. A shop reply can be added by staff.
 */
#[Fillable([
    'product_id', 'user_id', 'order_id', 'author_name', 'author_email', 'rating', 'title', 'body', 'status',
    'is_verified_purchase', 'reply', 'reply_admin_id', 'replied_at', 'moderated_by', 'moderated_at', 'ip_address',
])]
class ProductReview extends Model
{
    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status', 'rating', 'verified', 'product_id', 'replied'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'rating' => 'integer',
            'is_verified_purchase' => 'boolean',
            'replied_at' => 'datetime',
            'moderated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function replyAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reply_admin_id')->withTrashed();
    }

    /**
     * @param  Builder<ProductReview>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', ReviewStatus::Approved);
    }

    /**
     * @param  Builder<ProductReview>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));
        $rating = (int) ($filters['rating'] ?? 0);

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('author_name', 'like', "%{$search}%")
                ->orWhere('author_email', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhere('body', 'like', "%{$search}%")
                ->orWhereHas('product', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))))
            ->when(ReviewStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, ReviewStatus $status) => $query->where('status', $status))
            ->when($rating >= 1 && $rating <= 5, fn (Builder $query) => $query->where('rating', $rating))
            ->when(in_array($filters['verified'] ?? null, ['1', '0'], true), fn (Builder $query) => $query->where('is_verified_purchase', $filters['verified'] === '1'))
            ->when(in_array($filters['replied'] ?? null, ['1', '0'], true), fn (Builder $query) => $filters['replied'] === '1' ? $query->whereNotNull('reply') : $query->whereNull('reply'))
            ->when((int) ($filters['product_id'] ?? 0), fn (Builder $query, int $id) => $query->where('product_id', $id));
    }
}
