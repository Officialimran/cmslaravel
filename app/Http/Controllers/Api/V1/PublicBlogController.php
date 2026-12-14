<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BlogResource;
use App\Models\Blog;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to active, published blogs for the website frontend.
 */
class PublicBlogController extends Controller
{
    /**
     * Filters: search, category (slug), category_id, is_featured, is_trending, is_home,
     * published_from, published_to. Sorting: ?sort=-published_at (default). Status is
     * not filterable here: only published blogs are ever returned.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $blogs = Blog::query()
            ->published()
            ->with($this->relations())
            ->filter($request->only(array_diff(Blog::FILTERS, ['status'])))
            ->sorted($request->query('sort'), '-published_at')
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return BlogResource::collection($blogs);
    }

    public function show(string $slug): BlogResource
    {
        $blog = Blog::query()
            ->published()
            ->with([...$this->relations(), 'widgets'])
            ->where('slug', $slug)
            ->firstOrFail();

        return new BlogResource($blog);
    }

    /**
     * Inactive categories are not exposed on the website.
     *
     * @return array<int|string, mixed>
     */
    private function relations(): array
    {
        return [
            'categories' => fn (BelongsToMany $query) => $query->active()->select(['blog_categories.id', 'name', 'slug']),
            'author:id,name',
        ];
    }
}
