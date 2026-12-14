<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCategoryResource;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to active product categories.
 */
class PublicProductCategoryController extends Controller
{
    /**
     * ?tree=1 returns active top-level categories with their active children nested (two levels);
     * otherwise a flat, paginated list filterable by search and parent_id.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        if ($request->boolean('tree')) {
            $active = fn (HasMany $query) => $query->active();

            return ProductCategoryResource::collection(
                ProductCategory::query()
                    ->active()
                    ->whereNull('parent_id')
                    ->with(['children' => $active, 'children.children' => $active])
                    ->orderBy('position')
                    ->orderBy('name')
                    ->get(),
            );
        }

        $categories = ProductCategory::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->active()])
            ->filter($request->only(['search', 'parent_id']))
            ->sorted($request->query('sort'), 'position')
            ->paginate($this->perPage($request, 50, 100))
            ->withQueryString();

        return ProductCategoryResource::collection($categories);
    }

    public function show(string $slug): ProductCategoryResource
    {
        $category = ProductCategory::query()
            ->active()
            ->with(['parent', 'children' => fn (HasMany $query) => $query->active()])
            ->where('slug', $slug)
            ->firstOrFail();

        return new ProductCategoryResource($category);
    }
}
