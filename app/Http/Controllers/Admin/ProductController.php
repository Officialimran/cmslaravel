<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkProductRequest;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ShippingClass;
use App\Services\ProductService;
use App\Services\TaxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product management pages. Route permissions: products.{view,create,update,delete}.
 */
class ProductController extends Controller
{
    use FlashesToasts;

    /**
     * Relations shown in the product list.
     *
     * @var list<string>
     */
    private const LIST_RELATIONS = ['brand:id,name,slug,logo_path', 'categories:id,name,slug'];

    /**
     * Relations needed by the product form.
     *
     * @var list<string>
     */
    private const FORM_RELATIONS = ['brand', 'categories:id,name,slug', 'tags', 'specifications', 'related:id,name,slug,featured_image_path', 'images', 'variations'];

    public function __construct(private readonly ProductService $products) {}

    public function index(Request $request): Response
    {
        $filters = $request->only([...Product::FILTERS, 'sort']);

        $products = Product::query()
            ->with(self::LIST_RELATIONS)
            ->withCount('variations')
            ->withSum('variations', 'quantity')
            ->withMin('variations', 'price')
            ->withMax('variations', 'price')
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Products/Index', [
            'products' => ProductResource::collection($products),
            'filters' => $filters,
            'categories' => $this->categoryOptions(),
            'brands' => $this->brandOptions(),
            'summary' => fn (): array => $this->summary(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Products/Form', [
            'product' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = $this->products->create($request->validated(), $request->user());
        $this->toast('Product created.');

        return redirect()->route('admin.products.edit', $product);
    }

    public function edit(Request $request, Product $product): Response
    {
        return Inertia::render('Products/Form', [
            'product' => (new ProductResource($product->load(self::FORM_RELATIONS)))->resolve($request),
            ...$this->formOptions(),
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        $this->products->update($product, $request->validated(), $request->user());
        $this->toast('Product updated.');

        return redirect()->route('admin.products.index');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->products->delete($product);
        $this->toast('Product deleted.');

        return back();
    }

    public function bulk(BulkProductRequest $request): RedirectResponse
    {
        $count = $this->products->bulk($request->validated('action'), $request->validated('ids'));
        $this->toast("{$count} ".str('product')->plural($count).' updated.');

        return back();
    }

    /**
     * Product lookup for pickers (related products): id, name, SKU and image, at most 20 results.
     */
    public function search(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $exclude = $request->integer('exclude');

        $products = Product::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->when($exclude > 0, fn (Builder $query) => $query->whereKeyNot($exclude))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'slug', 'sku', 'featured_image_path']);

        return response()->json([
            'data' => $products->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'featured_image_url' => $product->featured_image_url,
            ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'categories' => $this->categoryOptions(),
            'brands' => $this->brandOptions(),
            'sizes' => config('ecommerce.sizes'),
            'taxClasses' => collect(app(TaxService::class)->classOptions())->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'shippingClasses' => ShippingClass::query()->orderBy('name')->get(['id', 'name'])->map(fn (ShippingClass $class): array => ['value' => $class->id, 'label' => $class->name])->values(),
            'currency' => config('ecommerce.currency'),
            'maxGalleryImages' => (int) config('ecommerce.max_gallery_images'),
        ];
    }

    /**
     * @return list<array{id: int, name: string, parent_id: int|null, depth: int}>
     */
    private function categoryOptions(): array
    {
        return ProductCategory::treeOptions();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function brandOptions(): array
    {
        return Brand::query()->orderBy('name')->get(['id', 'name'])->toArray();
    }

    /**
     * Catalog counters shown above the product list.
     *
     * @return array{total: int, active: int, inactive: int, out_of_stock: int, low_stock: int, on_sale: int}
     */
    private function summary(): array
    {
        return [
            'total' => Product::query()->count(),
            'active' => Product::query()->where('status', ProductStatus::Active)->count(),
            'inactive' => Product::query()->where('status', ProductStatus::Inactive)->count(),
            'out_of_stock' => Product::query()->where('stock_status', StockStatus::OutOfStock)->count(),
            'low_stock' => Product::query()->lowStock()->count(),
            'on_sale' => Product::query()->onSale()->count(),
        ];
    }
}
