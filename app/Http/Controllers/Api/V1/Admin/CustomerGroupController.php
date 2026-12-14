<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerGroupRequest;
use App\Http\Resources\CustomerGroupResource;
use App\Models\CustomerGroup;
use App\Services\CustomerGroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Customer groups. Route permissions: customer-groups.{view,create,update,delete}.
 */
class CustomerGroupController extends Controller
{
    public function __construct(private readonly CustomerGroupService $groups) {}

    public function index(): AnonymousResourceCollection
    {
        return CustomerGroupResource::collection(CustomerGroup::query()->withCount('customers')->orderByDesc('is_default')->orderBy('name')->get());
    }

    public function store(SaveCustomerGroupRequest $request): JsonResponse
    {
        return (new CustomerGroupResource($this->groups->create($request->validated())))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(CustomerGroup $customerGroup): CustomerGroupResource
    {
        return new CustomerGroupResource($customerGroup->loadCount('customers'));
    }

    public function update(SaveCustomerGroupRequest $request, CustomerGroup $customerGroup): CustomerGroupResource
    {
        return new CustomerGroupResource($this->groups->update($customerGroup, $request->validated()));
    }

    public function destroy(CustomerGroup $customerGroup): Response
    {
        $this->groups->delete($customerGroup);

        return response()->noContent();
    }
}
