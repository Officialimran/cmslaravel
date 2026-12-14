<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BlogCategoryResource;
use App\Models\BlogCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only list of active blog categories for the website frontend.
 */
class PublicBlogCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = BlogCategory::query()
            ->active()
            ->withCount(['blogs' => fn ($query) => $query->published()])
            ->orderBy('name')
            ->get();

        return BlogCategoryResource::collection($categories);
    }

    public function show(string $slug): BlogCategoryResource
    {
        $category = BlogCategory::query()
            ->active()
            ->withCount(['blogs' => fn ($query) => $query->published()])
            ->where('slug', $slug)
            ->firstOrFail();

        return new BlogCategoryResource($category);
    }
}
