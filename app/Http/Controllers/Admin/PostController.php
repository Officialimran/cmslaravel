<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Category;
use App\Models\Post;
use App\Services\PostService;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Post management pages. Route permissions: posts.{view,create,update,delete};
 * activating a post additionally requires posts.publish (enforced in PostService).
 */
class PostController extends Controller
{
    use FlashesToasts;

    public function __construct(
        private readonly PostService $posts,
        private readonly WidgetTypeRegistry $widgetTypes,
    ) {}

    public function index(Request $request): Response
    {
        $posts = Post::query()
            ->with(['categories:id,name,slug', 'author:id,name'])
            ->filter($request->only(['search', 'status', 'category_id']))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Posts/Index', [
            'posts' => PostResource::collection($posts),
            'filters' => $request->only(['search', 'status', 'category_id']),
            'categories' => $this->categoryOptions($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Posts/Form', [
            'post' => null,
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function store(SavePostRequest $request): RedirectResponse
    {
        $this->posts->create($request->validated(), $request->user());
        $this->toast('Post created.');

        return redirect()->route('admin.posts.index');
    }

    public function edit(Request $request, Post $post): Response
    {
        return Inertia::render('Posts/Form', [
            'post' => (new PostResource($post->load(['categories:id,name,slug', 'author:id,name', 'widgets'])))->resolve($request),
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function update(SavePostRequest $request, Post $post): RedirectResponse
    {
        $this->posts->update($post, $request->validated(), $request->user());
        $this->toast('Post updated.');

        return redirect()->route('admin.posts.index');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();
        $this->toast('Post deleted.');

        return back();
    }

    /**
     * @return Collection<int, Category>
     */
    private function categoryOptions(Request $request): Collection
    {
        return $request->user()->can(AdminPermission::CategoriesView->value)
            ? Category::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }
}
