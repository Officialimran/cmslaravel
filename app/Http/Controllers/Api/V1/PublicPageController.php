<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PageResource;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only access to published pages.
 */
class PublicPageController extends Controller
{
    /**
     * Filters: search. Sorting: ?sort=title (default: newest).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $pages = Page::query()
            ->published()
            ->with('author:id,name')
            ->filter($request->only('search'))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request, 10, 50))
            ->withQueryString();

        return PageResource::collection($pages);
    }

    public function show(string $slug): PageResource
    {
        $page = Page::query()
            ->published()
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        return new PageResource($page);
    }
}
