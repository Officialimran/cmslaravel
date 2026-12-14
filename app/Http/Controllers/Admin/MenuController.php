<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMenuRequest;
use App\Http\Resources\MenuResource;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Navigation menu pages: the menu list and the drag-and-drop menu builder.
 * Route permissions: menus.{view,create,update,delete}.
 */
class MenuController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly MenuService $menus) {}

    public function index(Request $request): Response
    {
        $menus = Menu::query()
            ->with('locations')
            ->withCount('items')
            ->filter($request->only(['search']))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Menus/Index', [
            'menus' => MenuResource::collection($menus),
            'filters' => $request->only(['search']),
            'locations' => $this->menus->locations(),
            'menuOptions' => Menu::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveMenuRequest $request): RedirectResponse
    {
        $menu = $this->menus->create($request->validated());
        $this->toast('Menu created. Add some items to it.');

        return redirect()->route('admin.menus.edit', $menu);
    }

    public function edit(Request $request, Menu $menu): Response
    {
        return Inertia::render('Menus/Edit', [
            'menu' => (new MenuResource($this->menus->loadForEditing($menu)))->resolve($request),
            'locations' => $this->menus->locations(),
            'icons' => config('navigation.icons'),
            'options' => [
                'targets' => MenuItem::TARGETS,
                'styles' => MenuItem::STYLES,
                'visibilities' => MenuItem::VISIBILITIES,
                'megaColumns' => ['min' => MenuItem::MIN_MEGA_COLUMNS, 'max' => MenuItem::MAX_MEGA_COLUMNS],
                'maxItems' => config('navigation.max_items_per_menu'),
            ],
            'categoryOptions' => Category::query()->orderBy('name')->get(['id', 'name']),
            'postOptions' => Post::query()
                ->filter(['search' => $request->query('post_search')])
                ->latest('id')
                ->limit(30)
                ->get(['id', 'title'])
                ->map(fn (Post $post): array => ['id' => $post->id, 'name' => $post->title]),
            'postSearch' => (string) $request->query('post_search', ''),
        ]);
    }

    public function update(SaveMenuRequest $request, Menu $menu): RedirectResponse
    {
        $this->menus->update($menu, $request->validated());
        $this->toast('Menu saved.');

        return back();
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        $this->menus->delete($menu);
        $this->toast('Menu deleted.');

        return redirect()->route('admin.menus.index');
    }
}
