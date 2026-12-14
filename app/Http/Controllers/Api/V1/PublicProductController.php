<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Closure;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only storefront catalog: active products with calculated selling prices.
 */
class PublicProductController extends Controller
{
    /**
     * Filters: search, category (slug, includes sub-categories), category_id, brand (slug), brand_id,
     * type, stock_status, is_featured, on_sale, min_price, max_price.
     * Sorting: ?sort=name | -created_at | regular_price. Pagination: page, per_page (max 60).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->active()
            ->with(['brand', 'categories' => $this->activeCategories()])
            ->withSum('variations', 'quantity')
            ->withMin('variations', 'price')
            ->withMax('variations', 'price')
            ->filter($request->only(array_diff(Product::FILTERS, ['status'])))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request, 12, 60))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(string $slug): ProductResource
    {
        $product = Product::query()
            ->active()
            ->with([
                'brand',
                'categories' => $this->activeCategories(),
                'tags',
                'specifications',
                'images',
                'variations',
                'related' => fn (BelongsToMany $query) => $query->active()->select(['products.id', 'name', 'slug', 'featured_image_path']),
            ])
            ->where('slug', $slug)
            ->firstOrFail();

        return new ProductResource($product);
    }

    private function activeCategories(): Closure
    {
        return fn (BelongsToMany $query) => $query->active()->select(['product_categories.id', 'name', 'slug']);
    }
}
