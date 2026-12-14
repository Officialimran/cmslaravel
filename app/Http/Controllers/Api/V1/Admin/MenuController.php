<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignMenuLocationsRequest;
use App\Http\Requests\Admin\SaveMenuRequest;
use App\Http\Resources\MenuResource;
use App\Models\Menu;
use App\Services\MenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Navigation menu management. Route-level permissions: menus.{view,create,update,delete}.
 */
class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menus) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $menus = Menu::query()
            ->with('locations')
            ->withCount('items')
            ->filter($request->only(['search']))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return MenuResource::collection($menus);
    }

    public function store(SaveMenuRequest $request): JsonResponse
    {
        $menu = $this->menus->create($request->validated());

        return (new MenuResource($this->menus->loadForEditing($menu)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * The menu with its full item list (flat; see MenuItemResource).
     */
    public function show(Menu $menu): MenuResource
    {
        return new MenuResource($this->menus->loadForEditing($menu));
    }

    /**
     * Update the menu. When `items` is sent it replaces the whole item tree.
     */
    public function update(SaveMenuRequest $request, Menu $menu): MenuResource
    {
        $this->menus->update($menu, $request->validated());

        return new MenuResource($this->menus->loadForEditing($menu));
    }

    public function destroy(Menu $menu): Response
    {
        $this->menus->delete($menu);

        return response()->noContent();
    }

    /**
     * The configured website locations and the menu assigned to each.
     */
    public function locations(): JsonResponse
    {
        return response()->json(['data' => $this->menus->locations()]);
    }

    public function assignLocations(AssignMenuLocationsRequest $request): JsonResponse
    {
        $this->menus->assignLocations($request->validated('locations'));

        return $this->locations();
    }
}
