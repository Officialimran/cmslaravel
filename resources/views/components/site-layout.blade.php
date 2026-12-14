{{--
    Public website shell. Navigation comes from the menus assigned to locations in the admin
    panel (Appearance → Menus); logos, contact details, social links and the footer come from
    Appearance → Site Options — the same data the public API serves at /api/v1/siteoption.
--}}
@props(['title' => null])
@inject('siteOptions', 'App\Services\SiteOptionService')
@php
    $site = $siteOptions->forWebsite();
    $headerLogo = $site['branding']['primary_logo'] ?? $site['branding']['secondary_logo'];
    $darkHeaderLogo = $site['branding']['primary_logo'] ? $site['branding']['secondary_logo'] : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

        @if ($site['branding']['favicon'])
            <link rel="icon" href="{{ $site['branding']['favicon'] }}">
        @endif

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:shadow dark:focus:bg-slate-800">
            Skip to content
        </a>

        <x-navigation location="header" variant="header">
            @if ($headerLogo)
                <img src="{{ $headerLogo }}" alt="{{ config('app.name') }}" @class(['h-9 w-auto max-w-48 object-contain', 'dark:hidden' => $darkHeaderLogo])>
                @if ($darkHeaderLogo)
                    <img src="{{ $darkHeaderLogo }}" alt="{{ config('app.name') }}" class="hidden h-9 w-auto max-w-48 object-contain dark:block">
                @endif
            @endif
        </x-navigation>

        <main id="main" class="flex-1">
            {{ $slot }}
        </main>

        <x-site-footer :site="$site" />
    </body>
</html>
