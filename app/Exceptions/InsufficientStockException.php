<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a stock change would take a warehouse below zero (overselling or over-removal).
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly string $item,
        public readonly string $warehouse,
        public readonly int $available,
        public readonly int $requested,
    ) {
        parent::__construct("Only {$available} of {$item} available in {$warehouse} ({$requested} needed).");
    }
}
