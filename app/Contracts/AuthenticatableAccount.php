<?php

namespace App\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Sanctum\Contracts\HasApiTokens;

/**
 * Behaviour shared by every account type that can sign in through a token guard.
 */
interface AuthenticatableAccount extends Authenticatable, HasApiTokens
{
    /**
     * Determine whether the account is allowed to sign in and use the API.
     */
    public function isActive(): bool;

    /**
     * Persist metadata about a successful sign-in.
     */
    public function recordLogin(?string $ipAddress): void;
}
