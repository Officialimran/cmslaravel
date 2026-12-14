{{--
    A dropdown panel for desktop. Recursive: each level with children opens a fly-out, to any depth.
    Expects: $items, $nested (bool: fly-out beside its parent instead of below it).
--}}
<ul class="site-nav-panel site-nav-dropdown {{ $nested ? 'left-full top-0 -mt-2' : 'left-0 top-full' }}" data-nav-panel>
    @foreach ($items as $child)
        @continue($child['visibility'] === 'mobile')

        <li class="relative" data-nav-item>
            <div class="flex items-stretch">
                @include('navigation.partials.link', ['item' => $child, 'class' => 'site-nav-dropdown-link', 'showDescription' => true])

                @if ($child['children'] !== [])
                    <button type="button" class="site-nav-toggle" data-nav-toggle aria-expanded="false" aria-label="Show submenu for {{ $child['label'] }}">
                        @include('navigation.partials.icon', ['path' => 'm8.25 4.5 7.5 7.5-7.5 7.5', 'class' => 'size-4'])
                    </button>
                @endif
            </div>

            @if ($child['children'] !== [])
                @include('navigation.partials.dropdown', ['items' => $child['children'], 'nested' => true])
            @endif
        </li>
    @endforeach
</ul>
