<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductCategoryRequest;
use App\Http\Resources\ProductCategoryResource;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product category management pages. Route permissions: product-categories.{view,create,update,delete}.
 */
class ProductCategoryController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly ProductCategoryService $categories) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'parent_id', 'sort']);

        $categories = ProductCategory::query()
            ->with('parent:id,name,slug')
            ->withCount(['products', 'children'])
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('ProductCategories/Index', [
            'categories' => ProductCategoryResource::collection($categories),
            'filters' => $filters,
            'parents' => ProductCategory::treeOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('ProductCategories/Form', [
            'category' => null,
            'parents' => ProductCategory::treeOptions(),
        ]);
    }

    public function store(SaveProductCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->validated());
        $this->toast('Product category created.');

        return redirect()->route('admin.product-categories.index');
    }

    public function edit(Request $request, ProductCategory $productCategory): Response
    {
        $excluded = $productCategory->selfAndDescendantIds();

        return Inertia::render('ProductCategories/Form', [
            'category' => (new ProductCategoryResource($productCategory))->resolve($request),
            'parents' => array_values(array_filter(ProductCategory::treeOptions(), fn (array $option): bool => ! in_array($option['id'], $excluded, true))),
        ]);
    }

    public function update(SaveProductCategoryRequest $request, ProductCategory $productCategory): RedirectResponse
    {
        $this->categories->update($productCategory, $request->validated());
        $this->toast('Product category updated.');

        return redirect()->route('admin.product-categories.index');
    }

    public function destroy(ProductCategory $productCategory): RedirectResponse
    {
        $this->categories->delete($productCategory);
        $this->toast('Product category deleted.');

        return back();
    }
}
