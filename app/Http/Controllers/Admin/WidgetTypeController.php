<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveWidgetTypeRequest;
use App\Http\Resources\WidgetTypeResource;
use App\Models\WidgetType;
use App\Services\Widgets\WidgetTypeRegistry;
use App\Services\WidgetTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Widget type management: each type defines its custom fields, exposed through the API.
 * Route permissions: widget-types.{view,create,update,delete}.
 */
class WidgetTypeController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly WidgetTypeService $types) {}

    public function index(Request $request): Response
    {
        $types = WidgetType::query()->withCount('widgets')->orderBy('position')->orderBy('label')->get();

        return Inertia::render('WidgetTypes/Index', [
            'types' => WidgetTypeResource::collection($types)->resolve($request),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('WidgetTypes/Form', $this->formProps(null));
    }

    public function store(SaveWidgetTypeRequest $request): RedirectResponse
    {
        $this->types->create($request->validated());
        $this->toast('Widget created.');

        return redirect()->route('admin.widget-types.index');
    }

    public function edit(Request $request, WidgetType $widgetType): Response
    {
        return Inertia::render('WidgetTypes/Form', $this->formProps(
            (new WidgetTypeResource($widgetType->loadCount('widgets')))->resolve($request),
        ));
    }

    public function update(SaveWidgetTypeRequest $request, WidgetType $widgetType): RedirectResponse
    {
        $this->types->update($widgetType, $request->validated());
        $this->toast('Widget updated.');

        return redirect()->route('admin.widget-types.index');
    }

    public function destroy(WidgetType $widgetType): RedirectResponse
    {
        $this->types->delete($widgetType);
        $this->toast('Widget deleted.');

        return back();
    }

    /**
     * @param  array<string, mixed>|null  $type
     * @return array<string, mixed>
     */
    private function formProps(?array $type): array
    {
        return [
            'type' => $type,
            'commonFields' => array_keys(WidgetTypeRegistry::COMMON_FIELDS),
            'fieldTypes' => WidgetTypeRegistry::FIELD_TYPES,
        ];
    }
}
