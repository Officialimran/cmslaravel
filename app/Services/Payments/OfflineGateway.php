<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;

/**
 * Payments handled outside the store: cash on delivery, bank transfer, mobile banking sent by
 * hand. The customer sees the method's instructions; staff record the money when it arrives.
 */
class OfflineGateway implements PaymentGateway
{
    public function label(): string
    {
        return 'Offline (recorded by staff)';
    }

    public function supportsRefunds(): bool
    {
        return false;
    }

    public function initiate(Order $order, PaymentMethod $method): PaymentInitiation
    {
        $instructions = filled($method->instructions)
            ? str_replace('{order_number}', $order->order_number, (string) $method->instructions)
            : null;

        return new PaymentInitiation(
            $instructions !== null ? PaymentInitiation::INSTRUCTIONS : PaymentInitiation::NONE,
            $instructions,
            null,
            $method->customer_reference,
        );
    }

    public function refund(Payment $payment, string $amount, ?string $reason): ?string
    {
        return null;
    }
}
