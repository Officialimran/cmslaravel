<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBrandRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Services\BrandService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Brand management pages. Route permissions: brands.{view,create,update,delete}.
 */
class BrandController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly BrandService $brands) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'sort']);

        $brands = Brand::query()
            ->withCount('products')
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Brands/Index', [
            'brands' => BrandResource::collection($brands),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Brands/Form', ['brand' => null]);
    }

    public function store(SaveBrandRequest $request): RedirectResponse
    {
        $this->brands->create($request->validated());
        $this->toast('Brand created.');

        return redirect()->route('admin.brands.index');
    }

    public function edit(Request $request, Brand $brand): Response
    {
        return Inertia::render('Brands/Form', [
            'brand' => (new BrandResource($brand))->resolve($request),
        ]);
    }

    public function update(SaveBrandRequest $request, Brand $brand): RedirectResponse
    {
        $this->brands->update($brand, $request->validated());
        $this->toast('Brand updated.');

        return redirect()->route('admin.brands.index');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        $this->brands->delete($brand);
        $this->toast('Brand deleted.');

        return back();
    }
}
