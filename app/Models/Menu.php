<?php

namespace App\Models;

use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'is_active'])]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Menu list filters shared by the API and the admin panel.
     *
     * @param  Builder<Menu>  $query
     * @param  array{search?: string|null}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $query->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where('name', 'like', "%{$search}%"));
    }

    /**
     * Every item of the menu, at any depth, in sibling order.
     *
     * @return HasMany<MenuItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The website locations this menu is displayed in.
     *
     * @return HasMany<MenuLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(MenuLocation::class);
    }
}
