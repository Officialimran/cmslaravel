<?php

namespace App\Enums;

/**
 * Catalogue of permissions available to the frontend `user` guard.
 */
enum UserPermission: string
{
    case ProfileView = 'profile.view';
    case ProfileUpdate = 'profile.update';
    case ContentView = 'content.view';
    case ContentPremium = 'content.premium';
    case OrdersView = 'orders.view';
    case OrdersCreate = 'orders.create';
    case NewsletterSubscribe = 'newsletter.subscribe';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
