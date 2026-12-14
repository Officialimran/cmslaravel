<?php

namespace App\Contracts;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentInitiation;

/**
 * A payment driver. Each payment method names the gateway that handles it, so new online
 * gateways plug in by implementing this contract and registering the class in
 * config('ecommerce.payment_gateways').
 */
interface PaymentGateway
{
    /**
     * Human-readable name for the admin panel.
     */
    public function label(): string;

    /**
     * Whether refunds are sent back through the gateway (otherwise the admin pays back by hand
     * and only records it).
     */
    public function supportsRefunds(): bool;

    /**
     * Called right after an order is placed: tells the storefront what to do next (nothing,
     * show payment instructions, or send the customer to a payment page).
     */
    public function initiate(Order $order, PaymentMethod $method): PaymentInitiation;

    /**
     * Send money back to the customer for a completed payment.
     *
     * @return string|null The gateway's refund transaction ID.
     *
     * @throws PaymentGatewayException when the gateway refuses the refund.
     */
    public function refund(Payment $payment, string $amount, ?string $reason): ?string;
}
