<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePageRequest;
use App\Http\Resources\PageResource;
use App\Models\Page;
use App\Services\PageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page management pages. Route permissions: pages.{view,create,update,delete}.
 */
class PageController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly PageService $pages) {}

    public function index(Request $request): Response
    {
        $filters = $request->only([...Page::FILTERS, 'sort']);

        $pages = Page::query()
            ->with('author:id,name')
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Pages/Index', [
            'pages' => PageResource::collection($pages),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Pages/Form', ['page' => null]);
    }

    public function store(SavePageRequest $request): RedirectResponse
    {
        $this->pages->create($request->validated(), $request->user());
        $this->toast('Page created.');

        return redirect()->route('admin.pages.index');
    }

    public function edit(Request $request, Page $page): Response
    {
        return Inertia::render('Pages/Form', [
            'page' => (new PageResource($page))->resolve($request),
        ]);
    }

    public function update(SavePageRequest $request, Page $page): RedirectResponse
    {
        $this->pages->update($page, $request->validated());
        $this->toast('Page updated.');

        return redirect()->route('admin.pages.index');
    }

    public function destroy(Page $page): RedirectResponse
    {
        $this->pages->delete($page);
        $this->toast('Page deleted.');

        return back();
    }
}
