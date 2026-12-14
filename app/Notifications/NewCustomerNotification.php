<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\User;

/**
 * To staff: someone created a customer account.
 */
class NewCustomerNotification extends StoreNotification
{
    public function __construct(User $customer)
    {
        parent::__construct(
            event: NotificationEvent::NewCustomer,
            title: 'New customer account',
            message: "{$customer->name} ({$customer->email}) created an account.",
            adminUrl: route('admin.customers.show', $customer),
            meta: ['user_id' => $customer->id],
        );
    }
}
