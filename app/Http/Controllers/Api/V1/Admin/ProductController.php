<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkProductRequest;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Product management. Route-level permissions: products.{view,create,update,delete}.
 */
class ProductController extends Controller
{
    /**
     * Relations returned with a single product.
     *
     * @var list<string>
     */
    private const RELATIONS = ['brand', 'categories:id,name,slug', 'tags', 'specifications', 'related:id,name,slug,featured_image_path', 'images', 'variations', 'author:id,name'];

    public function __construct(private readonly ProductService $products) {}

    /**
     * Filters: see Product::FILTERS. Sorting: ?sort=name | -regular_price | -created_at (Product::SORTABLE).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->with(['brand', 'categories:id,name,slug'])
            ->withCount('variations')
            ->withSum('variations', 'quantity')
            ->withMin('variations', 'price')
            ->withMax('variations', 'price')
            ->filter($request->only(Product::FILTERS))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function store(SaveProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new ProductResource($product->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(self::RELATIONS));
    }

    public function update(SaveProductRequest $request, Product $product): ProductResource
    {
        return new ProductResource($this->products->update($product, $request->validated(), $request->user(AuthGuard::Admin->value))->load(self::RELATIONS));
    }

    public function destroy(Product $product): Response
    {
        $this->products->delete($product);

        return response()->noContent();
    }

    /**
     * Body: { action: activate|deactivate|feature|unfeature|delete, ids: int[] }.
     */
    public function bulk(BulkProductRequest $request): JsonResponse
    {
        $count = $this->products->bulk($request->validated('action'), $request->validated('ids'));

        return response()->json(['affected' => $count]);
    }
}
