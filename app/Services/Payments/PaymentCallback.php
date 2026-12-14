<?php

namespace App\Services\Payments;

use App\Enums\PaymentTransactionStatus;

/**
 * A verified payment result reported by a gateway.
 */
final readonly class PaymentCallback
{
    /**
     * @param  array<string, mixed>  $response  Raw gateway data kept for reference.
     */
    public function __construct(
        public string $orderNumber,
        public string $transactionId,
        public string $amount,
        public PaymentTransactionStatus $status,
        public array $response = [],
    ) {}
}
