<?php

namespace App\Services\Auth;

use App\Contracts\AuthenticatableAccount;
use App\Enums\AuthGuard;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Authenticates admins and users for a specific guard: verifies credentials
 * (throttled), and issues or revokes Sanctum API tokens.
 *
 * Credentials are always resolved through the guard's own user provider, so an
 * admin login can only ever match a row in `admins` and a user login can only
 * ever match a row in `users`.
 */
class AccountAuthenticator
{
    /**
     * Validate credentials for the given guard and issue a new API token.
     *
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function login(AuthGuard $guard, array $credentials, Request $request, ?string $deviceName = null): NewAccessToken
    {
        $account = $this->attempt($guard, $credentials, $request);

        event(new Login($guard->value, $account, false));

        return $this->issueToken($account, $guard, $deviceName);
    }

    /**
     * Verify credentials against the guard's own provider (throttled), ensure the
     * account is active and record the sign-in. Used by both token and session logins.
     *
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function attempt(AuthGuard $guard, array $credentials, Request $request): AuthenticatableAccount
    {
        $throttleKey = $this->throttleKey($guard, $credentials['email'], $request);

        $this->ensureIsNotRateLimited($throttleKey, $request);

        $provider = Auth::createUserProvider(config("auth.guards.{$guard->value}.provider"));
        $account = $provider->retrieveByCredentials(['email' => $credentials['email']]);

        if (! $account || ! $provider->validateCredentials($account, ['password' => $credentials['password']])) {
            RateLimiter::hit($throttleKey, config('cms.login_decay_seconds'));
            event(new Failed($guard->value, $account, $credentials));

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        if (! $account instanceof AuthenticatableAccount || ! $account->isActive()) {
            throw ValidationException::withMessages([
                'email' => __('This account is not active. Please contact support.'),
            ]);
        }

        $provider->rehashPasswordIfRequired($account, ['password' => $credentials['password']]);

        $account->recordLogin($request->ip());

        return $account;
    }

    /**
     * Create a token scoped to the guard (the guard name is stored as its only ability).
     */
    public function issueToken(AuthenticatableAccount $account, AuthGuard $guard, ?string $deviceName = null): NewAccessToken
    {
        $expiration = config('sanctum.expiration');

        $token = $account->createToken(
            name: Str::limit($deviceName ?: "{$guard->value}-api", 100, ''),
            abilities: [$guard->value],
            expiresAt: $expiration ? now()->addMinutes((int) $expiration) : null,
        );

        $token->accessToken->setRelation('tokenable', $account);

        return $token;
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(AuthenticatableAccount $account): void
    {
        $token = $account->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /**
     * Revoke every token belonging to the account, optionally keeping the current one.
     */
    public function revokeAllTokens(AuthenticatableAccount $account, bool $exceptCurrent = false): void
    {
        $query = $account->tokens();
        $current = $account->currentAccessToken();

        if ($exceptCurrent && $current instanceof PersonalAccessToken) {
            $query->whereKeyNot($current->getKey());
        }

        $query->delete();
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(string $throttleKey, Request $request): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, config('cms.login_max_attempts'))) {
            return;
        }

        event(new Lockout($request));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => RateLimiter::availableIn($throttleKey),
                'minutes' => ceil(RateLimiter::availableIn($throttleKey) / 60),
            ]),
        ]);
    }

    private function throttleKey(AuthGuard $guard, string $email, Request $request): string
    {
        return $guard->value.'|'.Str::transliterate(Str::lower($email)).'|'.$request->ip();
    }
}
