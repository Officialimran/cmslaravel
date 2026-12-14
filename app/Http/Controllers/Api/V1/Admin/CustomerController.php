<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Resources\CustomerResource;
use App\Models\Admin;
use App\Models\User;
use App\Services\CustomerService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Customers (frontend users with their store data). Route permissions: customers.{view,create,update,delete}.
 */
class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    /**
     * Filters: search, status, customer_group_id (id|none), orders (with|without).
     * Sorting: ?sort=-created_at | name | -orders_count | -total_spent | -last_order_at.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CustomerResource::collection(
            $this->customers->list($request->only(CustomerService::FILTERS), $request->query('sort'))
                ->paginate($this->perPage($request))
                ->withQueryString()
        );
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        $customer = $this->customers->create($request->validated());

        return (new CustomerResource($customer->load('customerGroup')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(User $customer): CustomerResource
    {
        return (new CustomerResource($customer->load('customerGroup')))->additional([
            'stats' => $this->customers->stats($customer),
            'addresses' => CustomerAddressResource::collection($customer->addresses()->orderByDesc('is_default')->get()),
        ]);
    }

    public function update(SaveCustomerRequest $request, User $customer): CustomerResource
    {
        /** @var Admin $admin */
        $admin = $request->user(AuthGuard::Admin->value);
        $this->customers->update($customer, $request->validated(), $admin);

        return $this->show($customer->refresh());
    }

    public function destroy(User $customer, UserService $users): Response
    {
        $users->delete($customer);

        return response()->noContent();
    }
}
