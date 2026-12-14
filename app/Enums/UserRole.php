<?php

namespace App\Enums;

/**
 * System roles for the frontend `user` guard.
 */
enum UserRole: string
{
    case Customer = 'Customer';
    case Subscriber = 'Subscriber';

    /**
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Customer => [
                UserPermission::ProfileView->value,
                UserPermission::ProfileUpdate->value,
                UserPermission::ContentView->value,
                UserPermission::OrdersView->value,
                UserPermission::OrdersCreate->value,
            ],
            self::Subscriber => [
                UserPermission::ProfileView->value,
                UserPermission::ProfileUpdate->value,
                UserPermission::ContentView->value,
                UserPermission::ContentPremium->value,
                UserPermission::NewsletterSubscribe->value,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
