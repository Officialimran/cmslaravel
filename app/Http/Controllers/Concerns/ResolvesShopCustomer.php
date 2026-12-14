<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AuthGuard;
use App\Exceptions\ActionNotAllowedException;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Storefront endpoints work for guests and signed-in customers alike: a valid customer bearer
 * token is used when sent, without being required.
 */
trait ResolvesShopCustomer
{
    protected function shopCustomer(Request $request): ?User
    {
        $user = $request->user(AuthGuard::User->value);

        if (! $user instanceof User) {
            return null;
        }

        if (! $user->isActive()) {
            throw new ActionNotAllowedException(__('This account is not active. Please contact support.'));
        }

        return $user;
    }

    protected function cartToken(Request $request): ?string
    {
        $token = $request->header('X-Cart-Token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
