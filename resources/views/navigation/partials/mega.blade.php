{{--
    A mega menu panel spanning the header. Each child of the top-level item is a
    column (title, optional image and description); its own children are the links.
    Expects: $item (the top-level item).
--}}
<div class="site-nav-panel site-nav-mega" data-nav-panel>
    <div
        class="grid gap-x-8 gap-y-6 p-6 sm:grid-cols-2 lg:grid-cols-[repeat(var(--mega-columns),minmax(0,1fr))]"
        style="--mega-columns: {{ (int) $item['mega_columns'] }}"
    >
        @foreach ($item['children'] as $column)
            @continue($column['visibility'] === 'mobile')

            <div class="min-w-0">
                @if ($column['image_url'])
                    <img src="{{ $column['image_url'] }}" alt="" loading="lazy" class="mb-3 aspect-video w-full rounded-lg object-cover">
                @endif

                @include('navigation.partials.link', ['item' => $column, 'class' => 'site-nav-mega-title', 'showDescription' => true])

                @if ($column['children'] !== [])
                    <div class="mt-3">
                        @include('navigation.partials.link-list', ['items' => $column['children'], 'hide' => 'mobile'])
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
