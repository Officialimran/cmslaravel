{{--
    Site header: brand, desktop navigation (dropdowns + mega menus) and the mobile menu.
    The component's slot replaces the default brand (the application name).
--}}
@php
    $hasMobileItems = ! empty($mobileMenu['items']);
@endphp
<header
    {{ $attributes->class('site-header sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95') }}
    data-site-nav
>
    <div class="relative mx-auto flex h-16 max-w-7xl items-center gap-6 px-4 sm:px-6 lg:px-8">
        <a href="{{ url('/') }}" class="flex shrink-0 items-center gap-2 text-lg font-semibold text-slate-900 dark:text-white">
            @if ($slot->hasActualContent())
                {{ $slot }}
            @else
                {{ config('app.name') }}
            @endif
        </a>

        @if (! empty($menu['items']))
            <nav class="hidden flex-1 lg:flex" aria-label="{{ $menu['name'] }}">
                <ul class="flex items-center gap-1">
                    @foreach ($menu['items'] as $item)
                        @continue($item['visibility'] === 'mobile')

                        @php
                            $hasChildren = $item['children'] !== [];
                            $isMega = $hasChildren && $item['is_mega'];
                            $topClass = 'site-nav-top-link'.($isActiveTrail($item) ? ' is-active' : '');
                        @endphp

                        <li class="{{ $isMega ? 'static' : 'relative' }} flex items-center" data-nav-item>
                            @if ($hasChildren && $item['url'] === null)
                                {{-- No page of its own: the whole label toggles the submenu. --}}
                                <button type="button" class="{{ $topClass }} {{ $item['css_class'] }}" data-nav-toggle aria-expanded="false">
                                    @if ($item['icon_path'])
                                        @include('navigation.partials.icon', ['path' => $item['icon_path'], 'class' => 'size-4 shrink-0 opacity-70'])
                                    @endif
                                    {{ $item['label'] }}
                                    @if ($item['badge'])
                                        <span class="site-nav-badge">{{ $item['badge'] }}</span>
                                    @endif
                                    @include('navigation.partials.icon', ['path' => 'm19.5 8.25-7.5 7.5-7.5-7.5', 'class' => 'site-nav-chevron size-3.5 shrink-0 transition-transform'])
                                </button>
                            @else
                                @include('navigation.partials.link', ['item' => $item, 'class' => $topClass])

                                @if ($hasChildren)
                                    <button type="button" class="site-nav-toggle -ml-2" data-nav-toggle aria-expanded="false" aria-label="Show submenu for {{ $item['label'] }}">
                                        @include('navigation.partials.icon', ['path' => 'm19.5 8.25-7.5 7.5-7.5-7.5', 'class' => 'site-nav-chevron size-3.5 transition-transform'])
                                    </button>
                                @endif
                            @endif

                            @if ($isMega)
                                @include('navigation.partials.mega', ['item' => $item])
                            @elseif ($hasChildren)
                                @include('navigation.partials.dropdown', ['items' => $item['children'], 'nested' => false])
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        @if ($hasMobileItems)
            <button
                type="button"
                class="ml-auto rounded-md p-2 text-slate-600 hover:bg-slate-100 lg:hidden dark:text-slate-300 dark:hover:bg-slate-800"
                data-nav-drawer-toggle
                aria-controls="site-nav-mobile"
                aria-expanded="false"
                aria-label="Open menu"
            >
                @include('navigation.partials.icon', ['path' => 'M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5', 'class' => 'size-6'])
            </button>
        @endif
    </div>

    @if ($hasMobileItems)
        <div class="fixed inset-0 z-40 h-dvh bg-slate-900/50 lg:hidden" data-nav-backdrop hidden></div>

        <div
            id="site-nav-mobile"
            class="fixed inset-y-0 right-0 z-50 flex h-dvh w-80 max-w-[85vw] flex-col bg-white shadow-xl lg:hidden dark:bg-slate-900"
            data-nav-drawer
            hidden
        >
            <div class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 px-4 dark:border-slate-800">
                <span class="font-semibold text-slate-900 dark:text-white">{{ $mobileMenu['name'] }}</span>
                <button type="button" class="rounded-md p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" data-nav-drawer-toggle aria-label="Close menu">
                    @include('navigation.partials.icon', ['path' => 'M6 18 18 6M6 6l12 12', 'class' => 'size-6'])
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto p-4" aria-label="{{ $mobileMenu['name'] }} (mobile)">
                @include('navigation.partials.mobile-items', ['items' => $mobileMenu['items'], 'depth' => 0])
            </nav>
        </div>
    @endif
</header>
