<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCustomerAddressRequest;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Http\Requests\Admin\StoreInternalNoteRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Models\Admin;
use App\Models\CustomerActivity;
use App\Models\CustomerAddress;
use App\Models\CustomerGroup;
use App\Models\CustomerNote;
use App\Models\User;
use App\Services\CustomerService;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer management: the store view of frontend users (orders, spending, group, addresses,
 * notes and activity). Route permissions: customers.{view,create,update,delete}.
 */
class CustomerController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(CustomerService::FILTERS);

        return Inertia::render('Customers/Index', [
            'customers' => CustomerResource::collection($this->customers->list($filters, $request->query('sort'))->paginate($this->perPage($request))->withQueryString()),
            'filters' => [...$filters, 'sort' => $request->query('sort', '')],
            'summary' => fn (): array => $this->customers->summary(),
            'groups' => $this->groupOptions(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customers/Form', [
            'customer' => null,
            'groups' => $this->groupOptions(),
            'defaultGroupId' => CustomerGroup::default()?->id,
        ]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = $this->customers->create($request->validated());
        $this->toast('Customer created.');

        return redirect()->route('admin.customers.show', $customer);
    }

    public function show(Request $request, User $customer): Response
    {
        $customer->load('customerGroup:id,name');

        return Inertia::render('Customers/Show', [
            'customer' => (new CustomerResource($customer))->resolve($request),
            'stats' => $this->customers->stats($customer),
            'addresses' => CustomerAddressResource::collection($customer->addresses()->orderByDesc('is_default')->orderBy('id')->get())->resolve($request),
            'orders' => OrderResource::collection($customer->orders()->latest('placed_at')->limit(10)->get())->resolve($request),
            'notes' => $customer->customerNotes()->with('admin:id,name')->latest('id')->get()->map(fn (CustomerNote $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'admin' => $note->admin?->name,
                'created_at' => $note->created_at,
            ]),
            'activities' => $this->timeline($customer),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function edit(Request $request, User $customer): Response
    {
        return Inertia::render('Customers/Form', [
            'customer' => (new CustomerResource($customer))->resolve($request),
            'groups' => $this->groupOptions(),
            'defaultGroupId' => null,
        ]);
    }

    public function update(SaveCustomerRequest $request, User $customer): RedirectResponse
    {
        $this->customers->update($customer, $request->validated(), $this->admin($request));
        $this->toast('Customer updated.');

        return redirect()->route('admin.customers.show', $customer);
    }

    public function destroy(User $customer, UserService $users): RedirectResponse
    {
        $users->delete($customer);
        $this->toast('Customer deleted. Their orders are kept.');

        return redirect()->route('admin.customers.index');
    }

    public function storeAddress(SaveCustomerAddressRequest $request, User $customer): RedirectResponse
    {
        $this->customers->saveAddress($customer, $request->validated(), null, $this->admin($request));
        $this->toast('Address added.');

        return back();
    }

    public function updateAddress(SaveCustomerAddressRequest $request, User $customer, CustomerAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $customer->id, 404);
        $this->customers->saveAddress($customer, $request->validated(), $address, $this->admin($request));
        $this->toast('Address updated.');

        return back();
    }

    public function destroyAddress(Request $request, User $customer, CustomerAddress $address): RedirectResponse
    {
        abort_unless($address->user_id === $customer->id, 404);
        $this->customers->deleteAddress($address, $this->admin($request));
        $this->toast('Address deleted.');

        return back();
    }

    public function storeNote(StoreInternalNoteRequest $request, User $customer): RedirectResponse
    {
        $this->customers->addNote($customer, $this->admin($request), $request->validated('body'));
        $this->toast('Note added.');

        return back();
    }

    public function destroyNote(User $customer, CustomerNote $note): RedirectResponse
    {
        abort_unless($note->user_id === $customer->id, 404);
        $note->delete();
        $this->toast('Note deleted.');

        return back();
    }

    /**
     * Recorded activity plus the account's sign-up and last sign-in, newest first.
     *
     * @return list<array{id: string, type: string, description: string, by: string|null, ip_address: string|null, created_at: mixed}>
     */
    private function timeline(User $customer): array
    {
        $entries = $customer->customerActivities()->with('admin:id,name')->latest('id')->limit(100)->get()
            ->map(fn (CustomerActivity $activity): array => [
                'id' => "activity-{$activity->id}",
                'type' => $activity->type->value,
                'description' => $activity->description,
                'by' => $activity->admin?->name,
                'ip_address' => $activity->ip_address,
                'created_at' => $activity->created_at,
            ]);

        if ($customer->last_login_at !== null) {
            $entries->push(['id' => 'login', 'type' => 'login', 'description' => 'Last signed in.', 'by' => null, 'ip_address' => $customer->last_login_ip, 'created_at' => $customer->last_login_at]);
        }

        $entries->push(['id' => 'registered', 'type' => 'registered', 'description' => 'Account created.', 'by' => null, 'ip_address' => null, 'created_at' => $customer->created_at]);

        return $entries->sortByDesc(fn (array $entry): int => $entry['created_at']?->getTimestamp() ?? 0)->values()->all();
    }

    /**
     * @return list<array{id: int, name: string, is_default: bool, status: int}>
     */
    private function groupOptions(): array
    {
        return CustomerGroup::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default', 'status'])->toArray();
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
