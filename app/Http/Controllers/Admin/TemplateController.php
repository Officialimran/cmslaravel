<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTemplateRequest;
use App\Http\Resources\TemplateResource;
use App\Models\Template;
use App\Services\TemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Template management pages. Route permissions: templates.{view,create,update,delete}.
 *
 * Status is a boolean column: true = Active, false = Inactive.
 */
class TemplateController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly TemplateService $templates) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status']);

        $templates = Template::query()
            ->filter($filters)
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Templates/Index', [
            'templates' => TemplateResource::collection($templates),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Templates/Form', ['template' => null]);
    }

    public function store(SaveTemplateRequest $request): RedirectResponse
    {
        $this->templates->create($request->validated());
        $this->toast('Template created.');

        return redirect()->route('admin.templates.index');
    }

    public function edit(Request $request, Template $template): Response
    {
        return Inertia::render('Templates/Form', [
            'template' => (new TemplateResource($template))->resolve($request),
        ]);
    }

    public function update(SaveTemplateRequest $request, Template $template): RedirectResponse
    {
        $this->templates->update($template, $request->validated());
        $this->toast('Template updated.');

        return redirect()->route('admin.templates.index');
    }

    public function destroy(Template $template): RedirectResponse
    {
        $this->templates->delete($template);
        $this->toast('Template deleted.');

        return back();
    }
}
