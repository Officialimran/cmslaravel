<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePageRequest;
use App\Http\Resources\PageResource;
use App\Models\Page;
use App\Services\PageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Page management. Route-level permissions: pages.{view,create,update,delete}.
 */
class PageController extends Controller
{
    public function __construct(private readonly PageService $pages) {}

    /**
     * Filters: search, status (active|inactive). Sorting: ?sort=title or ?sort=-published_at
     * (see Page::SORTABLE). Pagination: page, per_page.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $pages = Page::query()
            ->with('author:id,name')
            ->filter($request->only(Page::FILTERS))
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return PageResource::collection($pages);
    }

    public function store(SavePageRequest $request): JsonResponse
    {
        $page = $this->pages->create($request->validated(), $request->user(AuthGuard::Admin->value));

        return (new PageResource($page->load('author:id,name')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Page $page): PageResource
    {
        return new PageResource($page->load('author:id,name'));
    }

    public function update(SavePageRequest $request, Page $page): PageResource
    {
        return new PageResource($this->pages->update($page, $request->validated())->load('author:id,name'));
    }

    public function destroy(Page $page): Response
    {
        $this->pages->delete($page);

        return response()->noContent();
    }
}
