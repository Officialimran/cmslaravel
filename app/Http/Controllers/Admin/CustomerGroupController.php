<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerGroupRequest;
use App\Http\Resources\CustomerGroupResource;
use App\Models\CustomerGroup;
use App\Services\CustomerGroupService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer groups page (create and edit happen in a dialog).
 * Route permissions: customer-groups.{view,create,update,delete}.
 */
class CustomerGroupController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly CustomerGroupService $groups) {}

    public function index(): Response
    {
        return Inertia::render('CustomerGroups/Index', [
            'groups' => CustomerGroupResource::collection(
                CustomerGroup::query()->withCount('customers')->orderByDesc('is_default')->orderBy('name')->get()
            ),
        ]);
    }

    public function store(SaveCustomerGroupRequest $request): RedirectResponse
    {
        $this->groups->create($request->validated());
        $this->toast('Customer group created.');

        return back();
    }

    public function update(SaveCustomerGroupRequest $request, CustomerGroup $customerGroup): RedirectResponse
    {
        $this->groups->update($customerGroup, $request->validated());
        $this->toast('Customer group updated.');

        return back();
    }

    public function destroy(CustomerGroup $customerGroup): RedirectResponse
    {
        $this->groups->delete($customerGroup);
        $this->toast('Customer group deleted.');

        return back();
    }
}
