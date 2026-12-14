<?php

namespace App\Models;

use Database\Factories\CustomerGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A segment of customers (retail, wholesale, VIP…). New customers join the default group.
 */
#[Fillable(['name', 'slug', 'description', 'is_default', 'status'])]
class CustomerGroup extends Model
{
    /** @use HasFactory<CustomerGroupFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'status' => 'integer',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @param  Builder<CustomerGroup>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', 1);
    }

    /**
     * The group new customers join, if one is marked as default and active.
     */
    public static function default(): ?self
    {
        return self::query()->active()->where('is_default', true)->first();
    }
}
