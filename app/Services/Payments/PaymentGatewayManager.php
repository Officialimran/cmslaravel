<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves the gateway driver of a payment method from config('ecommerce.payment_gateways').
 */
class PaymentGatewayManager
{
    public function __construct(private readonly Container $container) {}

    public function for(PaymentMethod $method): PaymentGateway
    {
        return $this->gateway($method->gateway);
    }

    public function gateway(string $key): PaymentGateway
    {
        $class = config("ecommerce.payment_gateways.{$key}");

        if (! is_string($class) || ! is_subclass_of($class, PaymentGateway::class)) {
            throw new InvalidArgumentException("Payment gateway [{$key}] is not configured.");
        }

        /** @var PaymentGateway */
        return $this->container->make($class);
    }

    /**
     * @return array<string, string> key => label
     */
    public function options(): array
    {
        $options = [];

        foreach (array_keys(config('ecommerce.payment_gateways', [])) as $key) {
            $options[$key] = $this->gateway($key)->label();
        }

        return $options;
    }
}
