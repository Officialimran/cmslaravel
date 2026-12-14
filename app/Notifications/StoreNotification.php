<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Admin;
use App\Services\StoreSettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base of every store notification. The wording is worked out when the notification is created
 * (so a queued notification describes the moment it happened, not the order's state when the
 * queue gets to it) and kept as plain strings.
 *
 * Staff and signed-up customers always get a database notification; email follows the event's
 * store setting. Guests (anonymous notifiables) only ever get email.
 */
abstract class StoreNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines  Extra lines for the email.
     * @param  string|null  $adminUrl  Where the notification leads in the admin panel.
     * @param  string|null  $customerPath  Path on the storefront (see ecommerce.notifications.storefront_url).
     * @param  array<string, scalar|null>  $meta  Ids and numbers stored with the database notification.
     */
    public function __construct(
        public NotificationEvent $event,
        public string $title,
        public string $message,
        public array $lines = [],
        public ?string $adminUrl = null,
        public ?string $customerPath = null,
        public array $meta = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $email = (bool) app(StoreSettingsService::class)->get($this->event->settingKey());

        if ($notifiable instanceof AnonymousNotifiable) {
            return $email ? ['mail'] : [];
        }

        return $email && filled($notifiable->routeNotificationFor('mail', $this)) ? ['database', 'mail'] : ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->event->value;
    }

    /**
     * @return array{title: string, message: string, url: string|null, meta: array<string, scalar|null>}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $notifiable instanceof Admin ? $this->adminUrl : $this->customerPath,
            'meta' => $this->meta,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title)->line($this->message);

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        $url = $notifiable instanceof Admin ? $this->adminUrl : $this->customerUrl();

        if ($url !== null) {
            $mail->action($notifiable instanceof Admin ? 'Open in the admin panel' : 'View your order', $url);
        }

        return $mail;
    }

    protected static function money(string $currency, string|int|float|null $amount): string
    {
        return app(StoreSettingsService::class)->formatMoney($amount, $currency);
    }

    private function customerUrl(): ?string
    {
        $base = config('ecommerce.notifications.storefront_url');

        return is_string($base) && $base !== '' && $this->customerPath !== null ? rtrim($base, '/').$this->customerPath : null;
    }
}
