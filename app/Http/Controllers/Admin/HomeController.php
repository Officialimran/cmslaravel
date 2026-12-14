<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * `/admin` sends each admin to the first section their permissions allow.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, AdminNavigation $navigation): RedirectResponse
    {
        return redirect()->route($navigation->homeRouteFor($request->user()));
    }
}
