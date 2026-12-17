<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TemplateResource;
use App\Models\Template;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only list of active templates for the website frontend.
 */
class PublicTemplateController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $templates = Template::query()
            ->active()
            ->orderBy('name')
            ->get();

        return TemplateResource::collection($templates);
    }

    public function show(string $slug): TemplateResource
    {
        $template = Template::query()
            ->active()
            ->where('slug', $slug)
            ->firstOrFail();

        return new TemplateResource($template);
    }
}
