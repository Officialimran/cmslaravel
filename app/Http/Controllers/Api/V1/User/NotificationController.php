<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Enums\AuthGuard;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The signed-in customer's notifications (order, payment, refund and shipping updates).
 */
class NotificationController extends Controller
{
    /**
     * Filters: filter=unread. Pagination: page, per_page.
     */
    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $page = $customer->notifications()
            ->when($request->query('filter') === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->paginate($this->perPage($request, 20, 50));

        return response()->json([
            ...$this->paginated($page->through(fn (DatabaseNotification $notification): array => AdminNotificationController::present($notification))),
            'unread' => $customer->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $notification): Response
    {
        $this->customer($request)->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $this->customer($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    private function customer(Request $request): User
    {
        /** @var User */
        return $request->user(AuthGuard::User->value);
    }
}
