<?php

namespace App\Services\Payments;

/**
 * What the storefront should do after checkout to get the order paid.
 */
final readonly class PaymentInitiation
{
    public const NONE = 'none';

    public const INSTRUCTIONS = 'instructions';

    public const REDIRECT = 'redirect';

    public function __construct(
        public string $type = self::NONE,
        public ?string $instructions = null,
        public ?string $redirectUrl = null,
        public bool $acceptsReference = false,
    ) {}

    /**
     * @return array{type: string, instructions: string|null, redirect_url: string|null, accepts_reference: bool}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'instructions' => $this->instructions,
            'redirect_url' => $this->redirectUrl,
            'accepts_reference' => $this->acceptsReference,
        ];
    }
}
