<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use App\Notifications\StoreNotification;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends store notifications to the right people.
 *
 * Notifications are handed over only once the surrounding database transaction has committed
 * (so nobody hears about an order that was rolled back), and a failure to send is reported
 * without undoing the action that triggered it.
 */
class StoreNotifier
{
    /**
     * Every active admin who may see the module the notification is about (Super Admins included).
     */
    public function staff(AdminPermission $permission, StoreNotification $notification): void
    {
        $this->afterCommit(function () use ($permission, $notification): void {
            $recipients = $this->staffWith($permission);

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, $notification);
            }
        });
    }

    /**
     * The customer of an order: their account when they have one, otherwise the order's email.
     */
    public function customer(Order $order, StoreNotification $notification): void
    {
        $userId = $order->user_id;
        $email = $order->customer_email;

        $this->afterCommit(function () use ($userId, $email, $notification): void {
            $user = $userId !== null ? User::query()->find($userId) : null;

            if ($user !== null) {
                $user->notify($notification);
            } elseif (filled($email)) {
                Notification::route('mail', $email)->notify($notification);
            }
        });
    }

    public function user(User $user, StoreNotification $notification): void
    {
        $this->afterCommit(fn () => $user->notify($notification));
    }

    /**
     * @return Collection<int, Admin>
     */
    public function staffWith(AdminPermission $permission): Collection
    {
        $find = function (Closure $scope): Collection {
            try {
                return $scope(Admin::query()->where('is_active', true))->get();
            } catch (Throwable) {
                return collect(); // The role or permission has not been seeded yet.
            }
        };

        return $find(fn ($query) => $query->role(AdminRole::SuperAdmin->value))
            ->concat($find(fn ($query) => $query->permission($permission->value)))
            ->unique('id')
            ->values();
    }

    private function afterCommit(Closure $send): void
    {
        if (! config('ecommerce.notifications.enabled', true)) {
            return;
        }

        DB::afterCommit(function () use ($send): void {
            try {
                $send();
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
