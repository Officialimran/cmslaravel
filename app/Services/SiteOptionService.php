<?php

namespace App\Services;

use App\Models\SiteOption;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Global website settings ("site options"): logos, footer, social links, contact details and addresses.
 *
 * - Options are stored as key/value rows; the constants below are the catalogue of known keys.
 *   To add a setting, add its key here, a validation rule in SaveSiteOptionsRequest and a field
 *   on the admin page — no migration is needed.
 * - Updates are partial: only the keys present in the input change. `social_links` and
 *   `notification_emails` are always replaced as a whole, in the given order.
 * - Notification emails are private: they are never part of the public payload.
 * - Uploaded images live on the configured media disk; replaced or removed files are deleted
 *   only after the database update succeeds, and new uploads are deleted again if it fails.
 * - The public payload (website + `GET /api/v1/siteoption`) is cached and refreshed on every update.
 *
 * @phpstan-type SocialLink array{id: string, platform: string, label: string|null, url: string, icon_path: string|null, is_active: bool}
 */
class SiteOptionService
{
    /**
     * Plain text options.
     *
     * @var list<string>
     */
    public const TEXT_OPTIONS = [
        'footer_content',
        'copyright_text',
        'phone_1',
        'phone_2',
        'email_1',
        'email_2',
        'general_address',
        'office_address',
        'corporate_office_address',
        'google_maps_address',
    ];

    /**
     * Image options: key => storage directory. Each can be replaced by an upload under the same
     * key, or cleared with a "remove_{key}" flag.
     *
     * @var array<string, string>
     */
    public const IMAGE_OPTIONS = [
        'primary_logo' => 'site/logos',
        'secondary_logo' => 'site/logos',
        'footer_logo' => 'site/logos',
        'favicon' => 'site/favicons',
    ];

    public const SOCIAL_LINKS = 'social_links';

    /**
     * Addresses that receive an email whenever a website form is submitted.
     */
    public const NOTIFICATION_EMAILS = 'notification_emails';

    /**
     * Copyright line used until one is configured. Placeholders: {year}, {site}.
     */
    public const DEFAULT_COPYRIGHT = '© {year} {site}. All rights reserved.';

    private const SOCIAL_ICON_DIRECTORY = 'site/social-icons';

    private const CACHE_KEY = 'site-options:public';

    /**
     * Stored values of every known option: text and image paths are null when unset, social links a list.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $stored = SiteOption::query()
            ->whereIn('key', [...self::TEXT_OPTIONS, ...array_keys(self::IMAGE_OPTIONS), self::SOCIAL_LINKS, self::NOTIFICATION_EMAILS])
            ->get()
            ->pluck('value', 'key');

        $values = [];

        foreach ([...self::TEXT_OPTIONS, ...array_keys(self::IMAGE_OPTIONS)] as $key) {
            $value = $stored->get($key);
            $values[$key] = is_string($value) && $value !== '' ? $value : null;
        }

        $values[self::SOCIAL_LINKS] = $this->normalizeSocialLinks($stored->get(self::SOCIAL_LINKS));
        $values[self::NOTIFICATION_EMAILS] = $this->normalizeEmails($stored->get(self::NOTIFICATION_EMAILS));

        return $values;
    }

    /**
     * Recipients of website form submission notifications (empty when none are configured).
     *
     * @return list<string>
     */
    public function notificationEmails(): array
    {
        return $this->values()[self::NOTIFICATION_EMAILS];
    }

    /**
     * Every option as the admin edits it: text values, image URLs and all social links (inactive included).
     *
     * @return array<string, mixed>
     */
    public function forAdmin(): array
    {
        $values = $this->values();
        $options = Arr::only($values, self::TEXT_OPTIONS);

        foreach (array_keys(self::IMAGE_OPTIONS) as $key) {
            $options["{$key}_url"] = $this->url($values[$key]);
        }

        $options[self::SOCIAL_LINKS] = array_map(fn (array $link): array => [
            'id' => $link['id'],
            'platform' => $link['platform'],
            'label' => $link['label'],
            'url' => $link['url'],
            'icon_url' => $this->url($link['icon_path']),
            'is_active' => $link['is_active'],
        ], $values[self::SOCIAL_LINKS]);

        $options[self::NOTIFICATION_EMAILS] = $values[self::NOTIFICATION_EMAILS];

        return $options;
    }

    /**
     * Render-ready settings for the website and the public API. Inactive social links are left out.
     *
     * @return array{
     *     branding: array{primary_logo: string|null, secondary_logo: string|null, footer_logo: string|null, favicon: string|null},
     *     footer: array{content: string|null, copyright: string},
     *     social_links: list<array{platform: string, name: string, url: string, icon_url: string|null}>,
     *     contact: array{phone_1: string|null, phone_1_url: string|null, phone_2: string|null, phone_2_url: string|null, email_1: string|null, email_1_url: string|null, email_2: string|null, email_2_url: string|null},
     *     addresses: array{general: string|null, office: string|null, corporate_office: string|null},
     *     map: array{address: string|null, embed_url: string|null, url: string|null},
     * }
     */
    public function forWebsite(): array
    {
        $options = Cache::remember(self::CACHE_KEY, config('site-options.cache_ttl'), fn (): array => $this->build($this->values()));

        // Resolved per request so the cached copy never carries a stale year.
        $options['footer']['copyright'] = strtr($options['footer']['copyright'], [
            '{year}' => (string) now()->year,
            '{site}' => (string) config('app.name'),
        ]);

        return $options;
    }

    /**
     * Save the options present in the input.
     *
     * @param  array<string, mixed>  $data  Validated input (see SaveSiteOptionsRequest).
     */
    public function update(array $data): void
    {
        $current = $this->values();
        $changes = [];
        $stored = [];
        $obsolete = [];

        try {
            foreach (self::TEXT_OPTIONS as $key) {
                if (array_key_exists($key, $data)) {
                    $changes[$key] = filled($data[$key]) ? trim((string) $data[$key]) : null;
                }
            }

            foreach (self::IMAGE_OPTIONS as $key => $directory) {
                $upload = $data[$key] ?? null;

                if ($upload instanceof UploadedFile) {
                    $stored[] = $changes[$key] = MediaStorage::store($upload, $directory);
                    $obsolete[] = $current[$key];
                } elseif (! empty($data["remove_{$key}"]) && $current[$key] !== null) {
                    $changes[$key] = null;
                    $obsolete[] = $current[$key];
                }
            }

            if (array_key_exists(self::NOTIFICATION_EMAILS, $data)) {
                $changes[self::NOTIFICATION_EMAILS] = $this->normalizeEmails($data[self::NOTIFICATION_EMAILS]);
            }

            if (array_key_exists(self::SOCIAL_LINKS, $data)) {
                $links = $this->buildSocialLinks($data[self::SOCIAL_LINKS] ?? [], $current[self::SOCIAL_LINKS], $stored);
                $changes[self::SOCIAL_LINKS] = $links;

                $obsolete = [...$obsolete, ...array_diff(
                    array_filter(array_column($current[self::SOCIAL_LINKS], 'icon_path')),
                    array_filter(array_column($links, 'icon_path')),
                )];
            }

            DB::transaction(function () use ($changes): void {
                foreach ($changes as $key => $value) {
                    SiteOption::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                }
            });
        } catch (Throwable $exception) {
            $this->disk()->delete(array_values(array_filter($stored)));

            throw $exception;
        }

        $this->disk()->delete(array_values(array_filter($obsolete)));
        $this->flush();
    }

    /**
     * Invalidate the cached public payload.
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Whether the value is a Google Maps embed link ("Share → Embed a map"), as opposed to a plain address.
     */
    public static function isMapEmbedUrl(string $value): bool
    {
        return (bool) preg_match('#^https://(www\.|maps\.)?google\.[a-z]{2,3}(\.[a-z]{2})?/maps/embed[/?]#i', $value);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function build(array $values): array
    {
        $platforms = config('site-options.social_platforms');

        return [
            'branding' => [
                'primary_logo' => $this->url($values['primary_logo']),
                'secondary_logo' => $this->url($values['secondary_logo']),
                'footer_logo' => $this->url($values['footer_logo']),
                'favicon' => $this->url($values['favicon']),
            ],
            'footer' => [
                'content' => $values['footer_content'],
                'copyright' => $values['copyright_text'] ?? self::DEFAULT_COPYRIGHT,
            ],
            'social_links' => collect($values[self::SOCIAL_LINKS])
                ->where('is_active', true)
                ->map(fn (array $link): array => [
                    'platform' => $link['platform'],
                    'name' => $link['label'] ?? $platforms[$link['platform']] ?? Str::headline($link['platform']),
                    'url' => $link['url'],
                    'icon_url' => $this->url($link['icon_path']),
                ])
                ->values()
                ->all(),
            'contact' => [
                'phone_1' => $values['phone_1'],
                'phone_1_url' => $this->phoneUrl($values['phone_1']),
                'phone_2' => $values['phone_2'],
                'phone_2_url' => $this->phoneUrl($values['phone_2']),
                'email_1' => $values['email_1'],
                'email_1_url' => $this->emailUrl($values['email_1']),
                'email_2' => $values['email_2'],
                'email_2_url' => $this->emailUrl($values['email_2']),
            ],
            'addresses' => [
                'general' => $values['general_address'],
                'office' => $values['office_address'],
                'corporate_office' => $values['corporate_office_address'],
            ],
            'map' => $this->map($values['google_maps_address']),
        ];
    }

    /**
     * A plain address becomes a keyless embed + a "view on Google Maps" link; an embed link is used as given.
     *
     * @return array{address: string|null, embed_url: string|null, url: string|null}
     */
    private function map(?string $value): array
    {
        if ($value === null) {
            return ['address' => null, 'embed_url' => null, 'url' => null];
        }

        if (self::isMapEmbedUrl($value)) {
            return ['address' => null, 'embed_url' => $value, 'url' => null];
        }

        $query = rawurlencode(preg_replace('/\s+/', ' ', $value));

        return [
            'address' => $value,
            'embed_url' => "https://maps.google.com/maps?q={$query}&output=embed",
            'url' => "https://www.google.com/maps/search/?api=1&query={$query}",
        ];
    }

    /**
     * Turn the submitted links into stored links. Links keep their id and icon unless a new icon is
     * uploaded or the icon is removed; links without a known id are new.
     *
     * @param  list<array<string, mixed>>|null  $input
     * @param  list<SocialLink>  $current
     * @param  list<string>  $stored  Receives the paths of newly stored icons.
     * @return list<SocialLink>
     */
    private function buildSocialLinks(?array $input, array $current, array &$stored): array
    {
        $existing = collect($current)->keyBy('id');
        $links = [];

        // validated() rebuilds the list rule by rule, so its keys can come back out of submission order.
        $input ??= [];
        ksort($input);

        foreach ($input as $data) {
            $previous = $existing->get($data['id'] ?? null);
            $iconPath = $previous['icon_path'] ?? null;
            $upload = $data['icon'] ?? null;

            if ($upload instanceof UploadedFile) {
                $stored[] = $iconPath = MediaStorage::store($upload, self::SOCIAL_ICON_DIRECTORY);
            } elseif (! empty($data['remove_icon'])) {
                $iconPath = null;
            }

            $links[] = [
                'id' => $previous['id'] ?? (string) Str::uuid(),
                'platform' => (string) $data['platform'],
                'label' => filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
                'url' => trim((string) $data['url']),
                'icon_path' => $iconPath,
                'is_active' => filter_var($data['is_active'] ?? true, FILTER_VALIDATE_BOOL),
            ];
        }

        return $links;
    }

    /**
     * @return list<SocialLink>
     */
    private function normalizeSocialLinks(mixed $links): array
    {
        if (! is_array($links)) {
            return [];
        }

        return array_values(array_map(fn (array $link): array => [
            'id' => (string) ($link['id'] ?? Str::uuid()),
            'platform' => (string) ($link['platform'] ?? 'other'),
            'label' => $link['label'] ?? null,
            'url' => (string) ($link['url'] ?? ''),
            'icon_path' => $link['icon_path'] ?? null,
            'is_active' => (bool) ($link['is_active'] ?? true),
        ], array_filter($links, is_array(...))));
    }

    /**
     * Trimmed, non-empty addresses without case-insensitive duplicates, in the given order.
     *
     * @return list<string>
     */
    private function normalizeEmails(mixed $emails): array
    {
        if (! is_array($emails)) {
            return [];
        }

        // validated() can return list keys out of submission order.
        ksort($emails);

        return collect($emails)
            ->map(fn (mixed $email): string => trim((string) $email))
            ->filter(fn (string $email): bool => $email !== '')
            ->unique(fn (string $email): string => mb_strtolower($email))
            ->values()
            ->all();
    }

    private function phoneUrl(?string $phone): ?string
    {
        return $phone !== null ? 'tel:'.preg_replace('/[^\d+]/', '', $phone) : null;
    }

    private function emailUrl(?string $email): ?string
    {
        return $email !== null ? "mailto:{$email}" : null;
    }

    private function url(?string $path): ?string
    {
        return $path !== null ? $this->disk()->url($path) : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('cms.media_disk'));
    }
}
