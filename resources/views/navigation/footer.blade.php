{{-- Footer navigation: every top-level item is a column, its children are the links (nested to any depth). --}}
<nav {{ $attributes->class('grid grid-cols-2 gap-8 md:grid-cols-3 lg:grid-cols-4') }} aria-label="{{ $menu['name'] }}">
    @foreach ($menu['items'] as $column)
        <div class="min-w-0">
            @include('navigation.partials.link', ['item' => $column, 'class' => 'site-nav-footer-title'])

            @if ($column['children'] !== [])
                <div class="mt-3">
                    @include('navigation.partials.link-list', ['items' => $column['children'], 'hide' => 'none'])
                </div>
            @endif
        </div>
    @endforeach
</nav>
