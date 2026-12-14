<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceCategoryResource;
use App\Models\ServiceCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only list of active service categories for the website frontend.
 */
class PublicServiceCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = ServiceCategory::query()
            ->active()
            ->withCount(['services' => fn ($query) => $query->published()])
            ->orderBy('name')
            ->get();

        return ServiceCategoryResource::collection($categories);
    }

    public function show(string $slug): ServiceCategoryResource
    {
        $category = ServiceCategory::query()
            ->active()
            ->withCount(['services' => fn ($query) => $query->published()])
            ->where('slug', $slug)
            ->firstOrFail();

        return new ServiceCategoryResource($category);
    }
}
