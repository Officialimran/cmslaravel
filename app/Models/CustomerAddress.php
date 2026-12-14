<?php

namespace App\Models;

use App\Enums\AddressType;
use Database\Factories\CustomerAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved billing or shipping address of a customer. Orders keep their own copy.
 */
#[Fillable([
    'type', 'label', 'first_name', 'last_name', 'company', 'phone', 'email',
    'address_line_1', 'address_line_2', 'city', 'state', 'postcode', 'country', 'is_default',
])]
class CustomerAddress extends Model
{
    /** @use HasFactory<CustomerAddressFactory> */
    use HasFactory;

    /**
     * Fields copied onto an order.
     *
     * @var list<string>
     */
    public const SNAPSHOT_FIELDS = ['first_name', 'last_name', 'company', 'phone', 'email', 'address_line_1', 'address_line_2', 'city', 'state', 'postcode', 'country'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => AddressType::class,
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string|null>
     */
    public function toSnapshot(): array
    {
        return $this->only(self::SNAPSHOT_FIELDS);
    }

    public function summary(): string
    {
        return collect([$this->address_line_1, $this->city, $this->country])->filter()->implode(', ');
    }
}
