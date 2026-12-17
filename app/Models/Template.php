<?php

namespace App\Models;

use App\Observers\NavigationContentObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;


#[Fillable(['name', 'slug', 'description', 'status'])]
class Template extends Model
{
    use HasFactory;

      /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }


    /**
     * Filter templates by search and status.
     *
     * @param Builder<Template> $query
     * @param array{search?: string|null, status?: bool|int|string|null} $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $query
            ->when(
                filled($filters['search'] ?? null),
                fn (Builder $query) => $query->where('name', 'like', '%' . trim($filters['search']) . '%')
            )
            ->when(
                isset($filters['status']) && in_array($filters['status'], [0, 1, '0', '1', true, false], true),
                fn (Builder $query) => $query->where('status', (bool) $filters['status'])
            );    
    }

    /**
     * Only active templates.
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', true);
    }

    

}
