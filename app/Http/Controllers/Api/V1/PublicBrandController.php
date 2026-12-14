<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to active brands.
 */
class PublicBrandController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $brands = Brand::query()
            ->active()
            ->withCount(['products' => fn ($query) => $query->active()])
            ->filter($request->only(['search']))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request, 50, 100))
            ->withQueryString();

        return BrandResource::collection($brands);
    }

    public function show(string $slug): BrandResource
    {
        return new BrandResource(Brand::query()->active()->where('slug', $slug)->firstOrFail());
    }
}
