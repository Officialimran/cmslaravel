<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\ServiceService;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Service management pages. Route permissions: services.{view,create,update,delete}.
 */
class ServiceController extends Controller
{
    use FlashesToasts;

    /**
     * Relations shown with every service.
     *
     * @var list<string>
     */
    private const RELATIONS = ['categories:id,name,slug', 'author:id,name'];

    public function __construct(
        private readonly ServiceService $services,
        private readonly WidgetTypeRegistry $widgetTypes,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only([...Service::FILTERS, 'sort']);

        $services = Service::query()
            ->with(self::RELATIONS)
            ->filter($filters)
            ->sorted($request->query('sort'))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Services/Index', [
            'services' => ServiceResource::collection($services),
            'filters' => $filters,
            'categories' => $this->categoryOptions($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Services/Form', [
            'service' => null,
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function store(SaveServiceRequest $request): RedirectResponse
    {
        $this->services->create($request->validated(), $request->user());
        $this->toast('Service created.');

        return redirect()->route('admin.services.index');
    }

    public function edit(Request $request, Service $service): Response
    {
        return Inertia::render('Services/Form', [
            'service' => (new ServiceResource($service->load([...self::RELATIONS, 'widgets'])))->resolve($request),
            'categories' => $this->categoryOptions($request),
            'widgetTypes' => array_values($this->widgetTypes->all()),
        ]);
    }

    public function update(SaveServiceRequest $request, Service $service): RedirectResponse
    {
        $this->services->update($service, $request->validated());
        $this->toast('Service updated.');

        return redirect()->route('admin.services.index');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $this->services->delete($service);
        $this->toast('Service deleted.');

        return back();
    }

    /**
     * Service categories for the multi-select and the list filter, straight from the database on every visit.
     *
     * @return Collection<int, ServiceCategory>
     */
    private function categoryOptions(Request $request): Collection
    {
        return $request->user()->can(AdminPermission::ServiceCategoriesView->value)
            ? ServiceCategory::query()->orderBy('name')->get(['id', 'name'])
            : new Collection;
    }
}
