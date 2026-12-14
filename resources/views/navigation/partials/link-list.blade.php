{{--
    A vertical list of links, nested lists indented. Recursive, any depth.
    Used inside mega menu columns and footer columns. Expects: $items, $hide (visibility value to skip).
--}}
<ul class="space-y-1">
    @foreach ($items as $child)
        @continue($child['visibility'] === $hide)

        <li>
            @include('navigation.partials.link', ['item' => $child, 'class' => 'site-nav-list-link', 'showDescription' => true])

            @if ($child['children'] !== [])
                <div class="mt-1 ml-3 border-l border-slate-200 pl-3 dark:border-slate-700">
                    @include('navigation.partials.link-list', ['items' => $child['children'], 'hide' => $hide])
                </div>
            @endif
        </li>
    @endforeach
</ul>
