<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Media Library page (route permission: media.view). The page hosts the media
 * browser, which loads and changes folders and files through the JSON
 * endpoints of the Api\V1\Admin media controllers.
 */
class MediaLibraryController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Media/Index');
    }
}
