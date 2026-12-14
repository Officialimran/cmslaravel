<?php

namespace App\Services;

use App\Enums\AddressType;
use App\Enums\CustomerActivityType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Admin;
use App\Models\CustomerActivity;
use App\Models\CustomerAddress;
use App\Models\CustomerGroup;
use App\Models\CustomerNote;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Customers are frontend users (the `users` table). This service adds the store side: customer
 * group, saved addresses, internal notes, activity history and spending statistics. Account
 * changes go through UserService, so password, status and token rules stay in one place.
 */
class CustomerService
{
    public function __construct(private readonly UserService $users) {}

    /**
     * Query parameters understood by list().
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status', 'customer_group_id', 'orders'];

    /**
     * List sort options (query value => column).
     *
     * @var array<string, string>
     */
    private const SORTABLE = [
        'name' => 'name',
        'created_at' => 'created_at',
        'orders_count' => 'orders_count',
        'total_spent' => 'total_spent',
        'last_order_at' => 'last_order_at',
    ];

    /**
     * Customers with their order count, spending and last order date.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<User>
     */
    public function list(array $filters, mixed $sort = null): Builder
    {
        $filters = array_filter($filters, is_scalar(...));
        $sort = is_string($sort) && isset(self::SORTABLE[ltrim($sort, '-')]) ? $sort : '-created_at';
        $counted = fn (Builder $query) => $query->counted();

        return User::query()
            ->with('customerGroup:id,name')
            ->withCount(['orders as orders_count' => $counted])
            ->withSum(['orders as total_spent' => $counted], 'grand_total')
            ->withMax('orders as last_order_at', 'placed_at')
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when(UserStatus::tryFrom((string) ($filters['status'] ?? '')), fn (Builder $query, UserStatus $status) => $query->where('status', $status))
            ->when(($filters['customer_group_id'] ?? '') === 'none', fn (Builder $query) => $query->whereNull('customer_group_id'))
            ->when((int) ($filters['customer_group_id'] ?? 0), fn (Builder $query, int $id) => $query->where('customer_group_id', $id))
            ->when(($filters['orders'] ?? '') === 'with', fn (Builder $query) => $query->whereHas('orders'))
            ->when(($filters['orders'] ?? '') === 'without', fn (Builder $query) => $query->whereDoesntHave('orders'))
            ->orderBy(self::SORTABLE[ltrim($sort, '-')], str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderByDesc('id');
    }

    /**
     * Headline numbers for the customer list.
     *
     * @return array{total: int, active: int, with_orders: int, new_this_month: int}
     */
    public function summary(): array
    {
        return [
            'total' => User::query()->count(),
            'active' => User::query()->where('status', UserStatus::Active)->count(),
            'with_orders' => User::query()->whereHas('orders')->count(),
            'new_this_month' => User::query()->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = $this->users->create([...$data, 'roles' => [UserRole::Customer->value]]);
            $user->forceFill(['customer_group_id' => $data['customer_group_id'] ?? CustomerGroup::default()?->id])->save();

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, ?Admin $admin = null): User
    {
        return DB::transaction(function () use ($user, $data, $admin): User {
            $oldStatus = $user->status;
            $oldGroup = $user->customerGroup;

            $this->users->update($user, Arr::except($data, ['roles', 'customer_group_id']));

            if (array_key_exists('customer_group_id', $data)) {
                $user->forceFill(['customer_group_id' => $data['customer_group_id']])->save();
            }

            if ($user->status !== $oldStatus) {
                $this->log($user, CustomerActivityType::StatusChanged, "Account status changed from {$oldStatus->value} to {$user->status->value}.", ['from' => $oldStatus->value, 'to' => $user->status->value], $admin);
            }

            if ($user->customer_group_id !== $oldGroup?->id) {
                $newGroup = $user->customerGroup()->first();
                $this->log($user, CustomerActivityType::GroupChanged, sprintf('Customer group changed from %s to %s.', $oldGroup->name ?? 'none', $newGroup->name ?? 'none'), [], $admin);
            }

            if ($user->wasChanged(['name', 'email', 'phone'])) {
                $this->log($user, CustomerActivityType::ProfileUpdated, 'Profile details updated.', ['fields' => array_keys(Arr::only($user->getChanges(), ['name', 'email', 'phone']))], $admin);
            }

            return $user;
        });
    }

    /**
     * Create or update a saved address. The first address of a type becomes the default, and
     * marking one as default unmarks the others of that type.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveAddress(User $user, array $data, ?CustomerAddress $address = null, ?Admin $admin = null): CustomerAddress
    {
        return DB::transaction(function () use ($user, $data, $address, $admin): CustomerAddress {
            $isNew = $address === null;
            $address ??= $user->addresses()->make();
            $address->fill(Arr::only($data, ['type', 'label', 'first_name', 'last_name', 'company', 'phone', 'email', 'address_line_1', 'address_line_2', 'city', 'state', 'postcode', 'country']));

            $type = $address->type instanceof AddressType ? $address->type : AddressType::from((string) $address->type);
            $hasDefault = $user->addresses()->where('type', $type)->where('is_default', true)->whereKeyNot($address->id ?? 0)->exists();
            $address->is_default = (bool) ($data['is_default'] ?? false) || ! $hasDefault;

            if ($address->is_default) {
                $user->addresses()->where('type', $type)->whereKeyNot($address->id ?? 0)->update(['is_default' => false]);
            }

            $address->save();

            $this->log(
                $user,
                $isNew ? CustomerActivityType::AddressAdded : CustomerActivityType::AddressUpdated,
                sprintf('%s address %s: %s', $type->label(), $isNew ? 'added' : 'updated', $address->summary()),
                ['address_id' => $address->id],
                $admin,
            );

            return $address;
        });
    }

    public function deleteAddress(CustomerAddress $address, ?Admin $admin = null): void
    {
        DB::transaction(function () use ($address, $admin): void {
            $user = $address->user;
            $address->delete();

            if ($address->is_default) {
                $user->addresses()->where('type', $address->type)->oldest('id')->first()?->forceFill(['is_default' => true])->save();
            }

            $this->log($user, CustomerActivityType::AddressDeleted, sprintf('%s address deleted: %s', $address->type->label(), $address->summary()), [], $admin);
        });
    }

    public function addNote(User $user, Admin $admin, string $body): CustomerNote
    {
        return $user->customerNotes()->create(['admin_id' => $admin->id, 'body' => $body]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(User $user, CustomerActivityType $type, string $description, array $properties = [], ?Admin $admin = null, ?string $ipAddress = null): CustomerActivity
    {
        return $user->customerActivities()->create([
            'type' => $type,
            'description' => $description,
            'properties' => $properties ?: null,
            'admin_id' => $admin?->id,
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Order statistics of one customer. Cancelled, refunded and failed orders are not counted
     * as spending.
     *
     * @return array{orders_count: int, counted_orders: int, total_spent: string, average_order: string, first_order_at: string|null, last_order_at: string|null}
     */
    public function stats(User $user): array
    {
        $all = Order::query()->where('user_id', $user->id)
            ->selectRaw('COUNT(*) as orders_count, MIN(placed_at) as first_order_at, MAX(placed_at) as last_order_at')
            ->first();

        $counted = Order::query()->where('user_id', $user->id)->counted()
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(grand_total), 0) as total_spent')
            ->first();

        $countedOrders = (int) $counted->orders_count;
        $spent = (float) $counted->total_spent;

        return [
            'orders_count' => (int) $all->orders_count,
            'counted_orders' => $countedOrders,
            'total_spent' => number_format($spent, 2, '.', ''),
            'average_order' => number_format($countedOrders > 0 ? $spent / $countedOrders : 0, 2, '.', ''),
            'first_order_at' => $all->first_order_at,
            'last_order_at' => $all->last_order_at,
        ];
    }
}
