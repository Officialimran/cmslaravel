<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * A gateway refused or could not process a request.
 */
class PaymentGatewayException extends RuntimeException {}
