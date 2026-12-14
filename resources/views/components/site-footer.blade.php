{{--
    Website footer. Expects the site options payload (App\Services\SiteOptionService::forWebsite()).
    Every block hides itself while its options are empty.
--}}
@props(['site'])
@php
    $logo = $site['branding']['footer_logo'] ?? $site['branding']['primary_logo'];
    $contact = $site['contact'];
    $map = $site['map'];
    $contactLinks = [];
    foreach (['phone_1' => 'phone', 'phone_2' => 'phone', 'email_1' => 'envelope', 'email_2' => 'envelope'] as $field => $icon) {
        if ($contact[$field]) {
            $contactLinks[] = ['text' => $contact[$field], 'url' => $contact["{$field}_url"], 'icon' => $icon];
        }
    }
    $addresses = array_filter([
        'Address' => $site['addresses']['general'],
        'Office' => $site['addresses']['office'],
        'Corporate office' => $site['addresses']['corporate_office'],
    ]);
@endphp
<footer class="border-t border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="grid gap-10 py-12 md:grid-cols-2 lg:grid-cols-12">
            <div class="md:col-span-2 lg:col-span-4">
                <a href="{{ url('/') }}" class="inline-flex items-center text-lg font-semibold text-slate-900 dark:text-white">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="{{ config('app.name') }}" class="h-10 w-auto max-w-56 object-contain">
                    @else
                        {{ config('app.name') }}
                    @endif
                </a>

                @if ($site['footer']['content'])
                    <p class="mt-4 max-w-sm text-sm leading-6 text-slate-600 dark:text-slate-400">{!! nl2br(e($site['footer']['content'])) !!}</p>
                @endif

                @if ($site['social_links'] !== [])
                    <ul class="mt-6 flex flex-wrap gap-2" aria-label="Social media">
                        @foreach ($site['social_links'] as $link)
                            <li>
                                <a
                                    href="{{ $link['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="{{ $link['name'] }}"
                                    class="flex size-10 items-center justify-center overflow-hidden rounded-full border border-slate-200 bg-white text-sm font-semibold text-slate-600 transition hover:border-indigo-300 hover:text-indigo-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-indigo-500 dark:hover:text-indigo-400"
                                >
                                    @if ($link['icon_url'])
                                        <img src="{{ $link['icon_url'] }}" alt="" class="size-5 object-contain">
                                    @else
                                        <span aria-hidden="true">{{ mb_strtoupper(mb_substr($link['name'], 0, 1)) }}</span>
                                    @endif
                                    <span class="sr-only">{{ $link['name'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @if ($contactLinks !== [])
                <div class="lg:col-span-3">
                    <h2 class="site-nav-footer-title">Contact</h2>
                    <ul class="mt-4 space-y-3 text-sm text-slate-600 dark:text-slate-400">
                        @foreach ($contactLinks as $link)
                            <li>
                                <a href="{{ $link['url'] }}" class="inline-flex items-center gap-2 break-all hover:text-indigo-600 dark:hover:text-indigo-400">
                                    @include('navigation.partials.icon', ['path' => config("navigation.icons.{$link['icon']}"), 'class' => 'size-4 shrink-0 opacity-70'])
                                    {{ $link['text'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($addresses !== [])
                <div class="grid gap-8 sm:grid-cols-2 lg:col-span-5 lg:grid-cols-3">
                    @foreach ($addresses as $heading => $address)
                        <div>
                            <h2 class="site-nav-footer-title">{{ $heading }}</h2>
                            <address class="mt-4 text-sm leading-6 text-slate-600 not-italic dark:text-slate-400">{!! nl2br(e($address)) !!}</address>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <x-navigation location="footer" variant="footer" class="border-t border-slate-200 py-10 dark:border-slate-800" />

        @if ($map['embed_url'])
            <div class="border-t border-slate-200 py-10 dark:border-slate-800">
                <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <iframe
                        src="{{ $map['embed_url'] }}"
                        title="{{ $map['address'] ? 'Map: '.$map['address'] : 'Map' }}"
                        class="h-72 w-full"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        allowfullscreen
                    ></iframe>
                </div>
                @if ($map['url'])
                    <a href="{{ $map['url'] }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400">
                        @include('navigation.partials.icon', ['path' => config('navigation.icons.map-pin'), 'class' => 'size-4 shrink-0'])
                        Open in Google Maps
                    </a>
                @endif
            </div>
        @endif

        <div class="flex flex-col gap-3 border-t border-slate-200 py-6 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:text-slate-400">
            <p>{{ $site['footer']['copyright'] }}</p>
            <x-navigation location="footer_legal" />
        </div>
    </div>
</footer>
