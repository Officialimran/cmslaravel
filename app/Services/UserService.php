<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\NewCustomerNotification;
use App\Services\Auth\AccountAuthenticator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Frontend user account management.
 */
class UserService
{
    public function __construct(
        private readonly AccountAuthenticator $tokens,
        private readonly StoreNotifier $notifier,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, phone?: string|null}  $data
     */
    public function register(array $data, UserRole $role): User
    {
        return DB::transaction(function () use ($data, $role): User {
            $user = User::create([
                ...Arr::only($data, ['name', 'email', 'password', 'phone']),
                'status' => UserStatus::Active,
            ]);
            $user->assignRole($role->value);

            $this->notifier->staff(AdminPermission::CustomersView, new NewCustomerNotification($user));

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'status' => UserStatus::Active,
                ...Arr::only($data, ['name', 'email', 'password', 'phone', 'status']),
            ]);
            $user->syncRoles($data['roles'] ?? [UserRole::Customer->value]);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        $attributes = Arr::only($data, ['name', 'email', 'phone', 'status']);

        if (filled($data['password'] ?? null)) {
            $attributes['password'] = $data['password'];
        }

        return DB::transaction(function () use ($user, $data, $attributes): User {
            $user->update($attributes);

            if (array_key_exists('roles', $data)) {
                $user->syncRoles($data['roles']);
            }

            if (! $user->isActive() || array_key_exists('password', $attributes)) {
                $this->tokens->revokeAllTokens($user);
            }

            return $user;
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->tokens->revokeAllTokens($user);
            $user->delete();
        });
    }
}
