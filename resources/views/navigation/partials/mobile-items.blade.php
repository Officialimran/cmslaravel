{{--
    Collapsible list for the mobile menu. Recursive, any depth; uses native
    <details> so it works without JavaScript. The branch containing the current page starts open.
    Expects: $items, $depth.
--}}
<ul class="{{ $depth > 0 ? 'mt-1 ml-3 border-l border-slate-200 pl-3 dark:border-slate-700' : '' }} space-y-1">
    @foreach ($items as $child)
        @continue($child['visibility'] === 'desktop')

        <li>
            @if ($child['children'] === [])
                @include('navigation.partials.link', ['item' => $child, 'class' => 'site-nav-mobile-link'])
            @else
                <details class="site-nav-details" @if ($isActiveTrail($child)) open @endif>
                    <summary class="site-nav-mobile-link cursor-pointer list-none justify-between [&::-webkit-details-marker]:hidden">
                        <span class="flex items-center gap-2">
                            @if ($child['icon_path'])
                                @include('navigation.partials.icon', ['path' => $child['icon_path'], 'class' => 'size-4 shrink-0 opacity-70'])
                            @endif
                            {{ $child['label'] }}
                            @if ($child['badge'])
                                <span class="site-nav-badge">{{ $child['badge'] }}</span>
                            @endif
                        </span>
                        @include('navigation.partials.icon', ['path' => 'm19.5 8.25-7.5 7.5-7.5-7.5', 'class' => 'site-nav-chevron size-4 shrink-0 transition-transform'])
                    </summary>

                    @if ($child['url'] !== null)
                        {{-- The parent's own page, since tapping the row only expands it. --}}
                        <div class="mt-1 ml-3 border-l border-slate-200 pl-3 dark:border-slate-700">
                            @include('navigation.partials.link', ['item' => [...$child, 'icon_path' => null, 'badge' => null], 'class' => 'site-nav-mobile-link font-normal'])
                        </div>
                    @endif

                    @include('navigation.partials.mobile-items', ['items' => $child['children'], 'depth' => $depth + 1])
                </details>
            @endif
        </li>
    @endforeach
</ul>
