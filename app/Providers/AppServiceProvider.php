<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\Order;
use App\Models\Post;
use App\Models\Service;
use App\Services\StoreSettingsService;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request / queued job, so widget type definitions are loaded from the database once.
        $this->app->scoped(WidgetTypeRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Store settings saved in the admin panel (currency, country, order prefix, low stock level).
        $this->app->make(StoreSettingsService::class)->applyToConfig();

        $this->configureAuthorization();
        $this->configurePasswordRules();
        $this->configureRateLimiting();
        $this->configureAdminPanelErrors();

        // Short, stable names for content that owns widgets (widgets.widgetable_type).
        Relation::morphMap(['post' => Post::class, 'blog' => Blog::class, 'service' => Service::class, 'order' => Order::class]);
    }

    /**
     * Admin panel (Inertia) error UX. API and other routes keep Laravel's default rendering.
     *
     * - Failed actions (403 from a permission or business rule, 419 expired session,
     *   429 throttled) return to the previous page with an error toast instead of an error page.
     * - Page visits that hit 403/404 (and 500/503 outside debug mode) render the
     *   Inertia "Error" page inside the panel.
     */
    private function configureAdminPanelErrors(): void
    {
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            $request = $response->request;
            $status = $response->statusCode();

            if (! $request->is('admin', 'admin/*') || $request->expectsJson()) {
                return null;
            }

            if (in_array($status, [403, 419, 429], true) && ! $request->isMethod('GET')) {
                $message = match ($status) {
                    419 => 'Your session expired. Please try again.',
                    429 => 'Too many attempts. Please wait a moment and try again.',
                    default => $response->exception->getMessage() ?: 'You are not allowed to perform this action.',
                };

                Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

                return back();
            }

            $renderErrorPage = in_array($status, [403, 404], true)
                || (in_array($status, [500, 503], true) && ! config('app.debug'));

            return $renderErrorPage
                ? $response->render('Error', ['status' => $status])->usingMiddleware(HandleInertiaRequests::class)->withSharedData()
                : null;
        });
    }

    /**
     * Super Admins implicitly pass every permission check on the admin guard.
     * Returning null (not false) lets normal checks run for everyone else.
     */
    private function configureAuthorization(): void
    {
        Gate::before(function (mixed $account): ?bool {
            return $account instanceof Admin && $account->isSuperAdmin() ? true : null;
        });
    }

    private function configurePasswordRules(): void
    {
        Password::defaults(function (): Password {
            $rule = Password::min(8)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->symbols()->uncompromised() : $rule;
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            $account = $request->user('admin') ?? $request->user('user');

            return $account
                ? Limit::perMinute(120)->by($account::class.':'.$account->getKey())
                : Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('auth', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('checkout', function (Request $request): Limit {
            $customer = $request->user('user');

            return Limit::perMinute(10)->by($customer ? 'user:'.$customer->getKey() : $request->ip());
        });
    }
}
