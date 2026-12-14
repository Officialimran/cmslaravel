<?php

namespace App\Http\Middleware;

use App\Contracts\AuthenticatableAccount;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests from accounts that were deactivated or banned after they
 * signed in. Token guards: the token is revoked and a 403 returned.
 * Session guards: the session is ended and the browser sent to the login page.
 */
class EnsureAccountIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $guard, ?string $loginRoute = null): Response
    {
        $account = $request->user($guard);

        if (! $account instanceof AuthenticatableAccount || $account->isActive()) {
            return $next($request);
        }

        $message = __('This account is not active. Please contact support.');
        $authGuard = Auth::guard($guard);

        if ($authGuard instanceof StatefulGuard) {
            $authGuard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $loginRoute
                ? redirect()->route($loginRoute)->withErrors(['email' => $message])
                : abort(Response::HTTP_FORBIDDEN, $message);
        }

        $token = $account->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
