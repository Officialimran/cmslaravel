<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A frontend user seen as a customer (admin panel and admin API).
 *
 * @mixin User
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'status' => $this->status,
            'customer_group_id' => $this->customer_group_id,
            'customer_group' => $this->whenLoaded('customerGroup', fn () => $this->customerGroup ? ['id' => $this->customerGroup->id, 'name' => $this->customerGroup->name] : null),
            'orders_count' => $this->when(isset($this->orders_count), fn (): int => (int) $this->orders_count),
            'total_spent' => $this->when(isset($this->orders_count), fn (): string => number_format((float) ($this->total_spent ?? 0), 2, '.', '')),
            'last_order_at' => $this->when(isset($this->orders_count), fn () => $this->last_order_at),
            'email_verified_at' => $this->email_verified_at,
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
