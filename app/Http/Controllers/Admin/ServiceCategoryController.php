<?php

namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceCategoryRequest;
use App\Http\Resources\ServiceCategoryResource;
use App\Models\ServiceCategory;
use App\Services\ServiceCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;


/**
 * Service category management pages. Route permissions: service-categories.{view,create,update,delete}.
 */
class ServiceCategoryController extends Controller
{

    use FlashesToasts;

    public function __construct(private readonly ServiceCategoryService $categories) {}

    public function index(Request $request): Response
    {
        $categories = ServiceCategory::query()
            ->withCount('services')
            ->filter($request->only(['search', 'status']))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('ServiceCategories/Index', [
            'categories' => ServiceCategoryResource::collection($categories),
            'filters' => $request->only(['search', 'status']),
        ]);
    }


    public function create(): Response
    {
        return Inertia::render('ServiceCategories/Form', [
            'category' => null,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SaveServiceCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->validated());
        $this->toast('Service category created.');

        return redirect()->route('admin.service-categories.index');
    }

    public function edit(Request $request, ServiceCategory $serviceCategory): Response
    {
        return Inertia::render('ServiceCategories/Form', [
            'category' => (new ServiceCategoryResource($serviceCategory))->resolve($request),
        ]);
    }


    /**
     * Update the specified resource in storage.
     */
    public function update(SaveServiceCategoryRequest $request, ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->categories->update($serviceCategory, $request->validated());
        $this->toast('Service category updated.');

        return redirect()->route('admin.service-categories.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ServiceCategory $serviceCategory): RedirectResponse
    {
        $this->categories->delete($serviceCategory);
        $this->toast('Service category deleted.');

        return back();
    }
}
