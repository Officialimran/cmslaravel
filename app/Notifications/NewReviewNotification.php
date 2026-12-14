<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\ReviewStatus;
use App\Models\ProductReview;

/**
 * To staff: a customer reviewed a product (and the review may be waiting for approval).
 */
class NewReviewNotification extends StoreNotification
{
    public function __construct(ProductReview $review)
    {
        $review->loadMissing('product:id,name');
        $pending = $review->status === ReviewStatus::Pending;

        parent::__construct(
            event: NotificationEvent::NewReview,
            title: "{$review->rating}-star review of {$review->product->name}",
            message: "{$review->author_name} reviewed {$review->product->name}".($pending ? '. The review is waiting for approval.' : '.'),
            lines: array_filter([$review->title, mb_strimwidth($review->body, 0, 300, '…')]),
            adminUrl: route('admin.reviews.index', ['status' => $pending ? ReviewStatus::Pending->value : null]),
            meta: ['product_review_id' => $review->id, 'product_id' => $review->product_id, 'rating' => $review->rating],
        );
    }
}
