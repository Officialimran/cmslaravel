{{-- A single row of links (top-level items only), e.g. the legal bar under the footer. --}}
<nav {{ $attributes }} aria-label="{{ $menu['name'] }}">
    <ul class="flex flex-wrap items-center gap-x-5 gap-y-2">
        @foreach ($menu['items'] as $item)
            <li>
                @include('navigation.partials.link', ['item' => $item, 'class' => 'site-nav-list-link'])
            </li>
        @endforeach
    </ul>
</nav>
