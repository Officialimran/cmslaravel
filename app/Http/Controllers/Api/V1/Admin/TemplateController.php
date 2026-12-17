<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTemplateRequest;
use App\Http\Resources\TemplateResource;
use App\Models\Template;
use App\Services\TemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class TemplateController extends Controller
{
    public function __construct(private readonly TemplateService $templates) {}

    /**
     * Paginated list, or every template when ?all=1 (for select inputs).
     * Filters: search (name), status (1 = active, 0 = inactive).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Template::query()
            ->filter($request->only(['search', 'status']))
            ->orderBy('name');

        return TemplateResource::collection(
            $request->boolean('all') ? $query->get() : $query->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function store(SaveTemplateRequest $request): JsonResponse
    {
        $template = $this->templates->create($request->validated());

        return (new TemplateResource($template))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Template $template): TemplateResource
    {
        return new TemplateResource($template);
    }

    public function update(SaveTemplateRequest $request, Template $template): TemplateResource
    {
        return new TemplateResource($this->templates->update($template, $request->validated()));
    }

    public function destroy(Template $template): Response
    {
        $this->templates->delete($template);

        return response()->noContent();
    }
}
