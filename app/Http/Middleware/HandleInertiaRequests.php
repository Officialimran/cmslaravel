<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\NotificationController;
use App\Http\Resources\AdminSessionResource;
use App\Models\Admin;
use App\Services\AdminNavigation;
use App\Services\StoreSettingsService;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia middleware for the admin panel (applied to the admin route group only).
 */
class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'admin';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props shared with every admin page. `auth` carries the signed-in admin and
     * their effective permissions, which drive navigation and UI visibility.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
            ],
            'store' => fn (): array => [
                'name' => (string) app(StoreSettingsService::class)->get('store_name'),
                'currency' => app(StoreSettingsService::class)->currencyFormat(),
            ],
            'auth' => function () use ($request): ?array {
                $admin = $request->user(Admin::WEB_GUARD);

                return $admin instanceof Admin
                    ? (new AdminSessionResource($admin))->resolve($request)
                    : null;
            },
            'notifications' => function () use ($request): ?array {
                $admin = $request->user(Admin::WEB_GUARD);

                if (! $admin instanceof Admin) {
                    return null;
                }

                return [
                    'unread' => $admin->unreadNotifications()->count(),
                    'latest' => $admin->notifications()->limit(6)->get()->map(NotificationController::present(...))->all(),
                ];
            },
            'navigation' => function () use ($request): array {
                $admin = $request->user(Admin::WEB_GUARD);

                return $admin instanceof Admin ? app(AdminNavigation::class)->for($admin, $request) : [];
            },
        ];
    }
}
