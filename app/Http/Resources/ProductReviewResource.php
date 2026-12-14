<?php

namespace App\Http\Resources;

use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product review. Email, IP address and moderation details are admin-only; the public sees the
 * author's first name and last initial.
 *
 * @mixin ProductReview
 */
class ProductReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->routeIs('admin.*', 'api.v1.admin.*');
        $isOwner = $request->routeIs('api.v1.user.*');

        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'author_name' => $isAdmin || $isOwner ? $this->author_name : $this->publicName(),
            'is_verified_purchase' => $this->is_verified_purchase,
            'status' => $this->when($isAdmin || $isOwner, $this->status),
            'status_label' => $this->when($isAdmin || $isOwner, fn (): string => $this->status->label()),
            'reply' => $this->reply,
            'replied_at' => $this->replied_at,
            'product' => $this->whenLoaded('product', fn (): array => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
            ]),
            'author_email' => $this->when($isAdmin, $this->author_email),
            'user_id' => $this->when($isAdmin, $this->user_id),
            'order' => $this->when($isAdmin, fn () => $this->whenLoaded('order', fn (): ?array => $this->order ? ['id' => $this->order->id, 'order_number' => $this->order->order_number] : null)),
            'reply_by' => $this->when($isAdmin, fn () => $this->whenLoaded('replyAdmin', fn (): ?string => $this->replyAdmin?->name)),
            'moderated_at' => $this->when($isAdmin, $this->moderated_at),
            'ip_address' => $this->when($isAdmin, $this->ip_address),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * "Rahim Uddin" becomes "Rahim U.".
     */
    private function publicName(): string
    {
        $parts = preg_split('/\s+/u', trim($this->author_name)) ?: [];
        $first = array_shift($parts) ?? 'Customer';
        $last = array_pop($parts);

        return $last !== null ? $first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.' : $first;
    }
}
