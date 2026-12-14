<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignMenuLocationsRequest;
use App\Services\MenuService;
use Illuminate\Http\RedirectResponse;

/**
 * Assigns menus to website locations (header, footer, …). Route permission: menus.update.
 */
class MenuLocationController extends Controller
{
    use FlashesToasts;

    public function update(AssignMenuLocationsRequest $request, MenuService $menus): RedirectResponse
    {
        $menus->assignLocations($request->validated('locations'));
        $this->toast('Menu locations saved.');

        return back();
    }
}
