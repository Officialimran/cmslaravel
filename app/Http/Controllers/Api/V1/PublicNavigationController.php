<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\NavigationService;
use Illuminate\Http\JsonResponse;

/**
 * Public, read-only navigation for the website frontend: render-ready, nested
 * menu trees containing only what visitors may see.
 */
class PublicNavigationController extends Controller
{
    public function __construct(private readonly NavigationService $navigation) {}

    /**
     * Every location with its menu (null when no menu is assigned) — one request renders the whole site chrome.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->navigation->all()]);
    }

    /**
     * The menu of a single location; `data` is null while nothing is assigned to it.
     */
    public function show(string $location): JsonResponse
    {
        abort_unless(array_key_exists($location, config('navigation.locations')), 404, 'Unknown navigation location.');

        return response()->json(['data' => $this->navigation->forLocation($location)]);
    }

    /**
     * A specific menu by slug, wherever (or whether) it is assigned.
     */
    public function menu(string $slug): JsonResponse
    {
        $menu = $this->navigation->forSlug($slug);

        abort_if($menu === null, 404, 'Menu not found.');

        return response()->json(['data' => $menu]);
    }
}
