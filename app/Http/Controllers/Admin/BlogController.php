<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBlogRequest;
use App\Http\Resources\BlogResource;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Services\BlogService;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Blog management pages. Route permissions: blogs.{view,create,update,delete}.
 */
class BlogController extends Controller
{
    use FlashesToasts;

    /**
     * Relations shown with every blog.
     *
     * @var list<string>
     */
    private const RELATIONS = ['categories:id,name,slug', 'author:id,name'];

    public function __construct(
        private readonly BlogService $blogs,
        private readonly WidgetTypeRegistry $widgetTypes,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only([...Blog::FILTERS, 'sort']);

        $blogs = Blog::query()
            ->with(self::RELATIONS)
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Blogs/Index', [
            'blogs' => BlogResource::collection($blogs),
            'filters' => $filters,
            'categories' => $this->categoryOptions($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Blogs/Form', [
            'blog' => null,
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function store(SaveBlogRequest $request): RedirectResponse
    {
        $this->blogs->create($request->validated(), $request->user());
        $this->toast('Blog created.');

        return redirect()->route('admin.blogs.index');
    }

    public function edit(Request $request, Blog $blog): Response
    {
        return Inertia::render('Blogs/Form', [
            'blog' => (new BlogResource($blog->load([...self::RELATIONS, 'widgets'])))->resolve($request),
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function update(SaveBlogRequest $request, Blog $blog): RedirectResponse
    {
        $this->blogs->update($blog, $request->validated());
        $this->toast('Blog updated.');

        return redirect()->route('admin.blogs.index');
    }

    public function destroy(Blog $blog): RedirectResponse
    {
        $this->blogs->delete($blog);
        $this->toast('Blog deleted.');

        return back();
    }

    /**
     * Blog categories for the multi-select and the list filter, straight from the database on every visit.
     *
     * @return Collection<int, BlogCategory>
     */
    private function categoryOptions(Request $request): Collection
    {
        return $request->user()->can(AdminPermission::BlogCategoriesView->value)
            ? BlogCategory::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }
}
