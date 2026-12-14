<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Social Platforms
    |--------------------------------------------------------------------------
    |
    | Platforms selectable for a social link, as key => display name. The key
    | is returned by the public API (`social_links.*.platform`), so a frontend
    | can map it onto its own icon set (e.g. "fa-brands fa-{platform}") when
    | no custom icon was uploaded for the link.
    |
    */

    'social_platforms' => [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'x' => 'X (Twitter)',
        'linkedin' => 'LinkedIn',
        'youtube' => 'YouTube',
        'tiktok' => 'TikTok',
        'pinterest' => 'Pinterest',
        'threads' => 'Threads',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'github' => 'GitHub',
        'website' => 'Website',
        'other' => 'Other',
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */

    'max_social_links' => 30,

    'max_notification_emails' => 20,

    /*
    |--------------------------------------------------------------------------
    | Cache Lifetime
    |--------------------------------------------------------------------------
    |
    | Seconds the public site options payload is cached. Saving the options
    | clears the cache, so this is only a safety net.
    |
    */

    'cache_ttl' => (int) env('SITE_OPTIONS_CACHE_TTL', 3600),

];
