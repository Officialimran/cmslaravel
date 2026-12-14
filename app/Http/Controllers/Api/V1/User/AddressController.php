<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The signed-in customer's saved billing and shipping addresses.
 */
class AddressController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return CustomerAddressResource::collection($this->customer($request)->addresses()->orderBy('type')->orderByDesc('is_default')->orderBy('id')->get());
    }

    public function store(SaveCustomerAddressRequest $request): JsonResponse
    {
        $address = $this->customers->saveAddress($this->customer($request), $request->validated());

        return (new CustomerAddressResource($address))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveCustomerAddressRequest $request, int $address): CustomerAddressResource
    {
        $customer = $this->customer($request);

        return new CustomerAddressResource($this->customers->saveAddress($customer, $request->validated(), $this->find($customer, $address)));
    }

    public function destroy(Request $request, int $address): Response
    {
        $customer = $this->customer($request);
        $this->customers->deleteAddress($this->find($customer, $address));

        return response()->noContent();
    }

    private function find(User $customer, int $id): CustomerAddress
    {
        return $customer->addresses()->findOrFail($id);
    }

    private function customer(Request $request): User
    {
        /** @var User */
        return $request->user(AuthGuard::User->value);
    }
}
