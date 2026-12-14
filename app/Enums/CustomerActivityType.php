<?php

namespace App\Enums;

/**
 * Events shown on a customer's activity history.
 */
enum CustomerActivityType: string
{
    case OrderPlaced = 'order_placed';
    case OrderCancelled = 'order_cancelled';
    case AddressAdded = 'address_added';
    case AddressUpdated = 'address_updated';
    case AddressDeleted = 'address_deleted';
    case ProfileUpdated = 'profile_updated';
    case StatusChanged = 'status_changed';
    case GroupChanged = 'group_changed';
    case ReturnRequested = 'return_requested';
    case ReviewPosted = 'review_posted';

    public function label(): string
    {
        return match ($this) {
            self::OrderPlaced => 'Placed an order',
            self::OrderCancelled => 'Order cancelled',
            self::AddressAdded => 'Address added',
            self::AddressUpdated => 'Address updated',
            self::AddressDeleted => 'Address deleted',
            self::ProfileUpdated => 'Profile updated',
            self::StatusChanged => 'Account status changed',
            self::GroupChanged => 'Customer group changed',
            self::ReturnRequested => 'Asked for a return',
            self::ReviewPosted => 'Reviewed a product',
        };
    }
}
