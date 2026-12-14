<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBlogCategoryRequest;
use App\Http\Resources\BlogCategoryResource;
use App\Models\BlogCategory;
use App\Services\BlogCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Blog category management pages. Route permissions: blog-categories.{view,create,update,delete}.
 */
class BlogCategoryController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly BlogCategoryService $categories) {}

    public function index(Request $request): Response
    {
        $categories = BlogCategory::query()
            ->withCount('blogs')
            ->filter($request->only(['search', 'status']))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('BlogCategories/Index', [
            'categories' => BlogCategoryResource::collection($categories),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('BlogCategories/Form', [
            'category' => null,
        ]);
    }

    public function store(SaveBlogCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->validated());
        $this->toast('Blog category created.');

        return redirect()->route('admin.blog-categories.index');
    }

    public function edit(Request $request, BlogCategory $blogCategory): Response
    {
        return Inertia::render('BlogCategories/Form', [
            'category' => (new BlogCategoryResource($blogCategory))->resolve($request),
        ]);
    }

    public function update(SaveBlogCategoryRequest $request, BlogCategory $blogCategory): RedirectResponse
    {
        $this->categories->update($blogCategory, $request->validated());
        $this->toast('Blog category updated.');

        return redirect()->route('admin.blog-categories.index');
    }

    public function destroy(BlogCategory $blogCategory): RedirectResponse
    {
        $this->categories->delete($blogCategory);
        $this->toast('Blog category deleted.');

        return back();
    }
}
