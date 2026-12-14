<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in admin's own notifications (no permission needed).
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $unreadOnly = $request->query('filter') === 'unread';

        $notifications = $this->admin($request)->notifications()
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->paginate($this->perPage($request, 25))
            ->withQueryString();

        return Inertia::render('Notifications/Index', [
            'notifications' => $this->paginated($notifications->through(fn (DatabaseNotification $notification): array => self::present($notification))),
            'filters' => ['filter' => $unreadOnly ? 'unread' : null],
        ]);
    }

    /**
     * Mark one notification read and go where it points.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification $found */
        $found = $this->admin($request)->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();
        // Only follow links into the admin panel, on whatever host the panel is open on.
        $url = is_string($found->data['url'] ?? null) ? $found->data['url'] : '';
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return str_starts_with($path, '/admin/') ? redirect()->to($path.($query ? "?{$query}" : '')) : to_route('admin.notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->admin($request)->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /**
     * @return array{id: string, type: string, title: string, message: string, url: string|null, read: bool, created_at: mixed}
     */
    public static function present(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => (string) ($notification->data['title'] ?? 'Notification'),
            'message' => (string) ($notification->data['message'] ?? ''),
            'url' => $notification->data['url'] ?? null,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at,
        ];
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
