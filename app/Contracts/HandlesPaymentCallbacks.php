<?php

namespace App\Contracts;

use App\Models\PaymentMethod;
use App\Services\Payments\PaymentCallback;
use App\Services\Payments\PaymentGatewayException;
use Illuminate\Http\Request;

/**
 * A payment gateway that reports results back to the store (a webhook or IPN call). The
 * gateway must verify the request's signature itself before trusting anything in it.
 */
interface HandlesPaymentCallbacks
{
    /**
     * @throws PaymentGatewayException when the request is not a genuine, valid callback.
     */
    public function parseCallback(Request $request, PaymentMethod $method): PaymentCallback;
}
