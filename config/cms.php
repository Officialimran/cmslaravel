<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin Self-Registration
    |--------------------------------------------------------------------------
    |
    | When enabled, the public admin registration endpoint accepts sign-ups.
    | New admins are created inactive and without roles, so a Super Admin must
    | approve them (activate + assign a role) before they can sign in.
    |
    */

    'admin_registration_enabled' => (bool) env('ADMIN_REGISTRATION_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Media Storage
    |--------------------------------------------------------------------------
    |
    | Filesystem disk for uploaded post images (thumbnails, covers and images
    | inserted in the editor). Use "public" locally (run `php artisan
    | storage:link`) or a cloud disk such as "s3" in production.
    |
    */

    'media_disk' => env('CMS_MEDIA_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | Login Throttling
    |--------------------------------------------------------------------------
    |
    | Maximum failed sign-in attempts per email + IP address combination
    | before the account is temporarily locked out.
    |
    */

    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),

    'login_decay_seconds' => (int) env('LOGIN_DECAY_SECONDS', 60),

    /*
    |--------------------------------------------------------------------------
    | Initial Super Admin
    |--------------------------------------------------------------------------
    |
    | Used by the database seeder to create the first Super Admin account.
    | When no password is configured a random one is generated and printed.
    |
    */

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
