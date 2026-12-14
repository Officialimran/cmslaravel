<?php

namespace App\Enums;

/**
 * Store events that send notifications. Admin events always appear in the admin panel's
 * notification list; each event's email can be switched off in the store settings.
 */
enum NotificationEvent: string
{
    case NewOrder = 'new_order';
    case NewCustomer = 'new_customer';
    case StockAlert = 'stock_alert';
    case ReturnRequested = 'return_requested';
    case NewReview = 'new_review';
    case OrderPlaced = 'order_placed';
    case OrderStatus = 'order_status';
    case PaymentConfirmed = 'payment_confirmed';
    case RefundUpdate = 'refund_update';
    case ShippingUpdate = 'shipping_update';

    public function label(): string
    {
        return match ($this) {
            self::NewOrder => 'New order (to staff)',
            self::NewCustomer => 'New customer account (to staff)',
            self::StockAlert => 'Low stock and out of stock alerts (to staff)',
            self::ReturnRequested => 'New return request (to staff)',
            self::NewReview => 'New product review (to staff)',
            self::OrderPlaced => 'Order confirmation (to customer)',
            self::OrderStatus => 'Order status changes (to customer)',
            self::PaymentConfirmed => 'Payment received (to customer)',
            self::RefundUpdate => 'Returns and refunds (to customer)',
            self::ShippingUpdate => 'Shipping updates (to customer)',
        };
    }

    /**
     * Whether the event is sent to staff (true) or to the customer (false).
     */
    public function forStaff(): bool
    {
        return in_array($this, [self::NewOrder, self::NewCustomer, self::StockAlert, self::ReturnRequested, self::NewReview], true);
    }

    /**
     * The store setting that switches this event's email on or off.
     */
    public function settingKey(): string
    {
        return "email_{$this->value}";
    }

    /**
     * @return list<array{key: string, label: string, staff: bool}>
     */
    public static function settings(): array
    {
        return array_map(fn (self $case): array => ['key' => $case->settingKey(), 'label' => $case->label(), 'staff' => $case->forStaff()], self::cases());
    }
}
