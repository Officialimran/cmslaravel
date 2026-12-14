{{--
    One menu item: a link, or a plain label when the item has no URL (heading).
    Expects: $item, $class. Optional: $showDescription (bool).
--}}
@php
    $isLink = $item['url'] !== null;
    $tag = $isLink ? 'a' : 'span';
    $linkAttributes = new \Illuminate\View\ComponentAttributeBag(array_filter([
        'href' => $item['url'],
        'target' => $isLink && $item['target'] === '_blank' ? '_blank' : null,
        'rel' => $isLink ? $item['rel'] : null,
        'aria-current' => $isLink && $isActive($item) ? 'page' : null,
        'class' => trim(($isLink && $item['style'] === 'button' ? 'site-nav-button' : $class).' '.$item['css_class']),
    ], fn (?string $value): bool => $value !== null));
@endphp
<{{ $tag }} {{ $linkAttributes }}>
    @if ($item['icon_path'])
        @include('navigation.partials.icon', ['path' => $item['icon_path'], 'class' => 'size-4 shrink-0 opacity-70'])
    @endif
    <span class="min-w-0">
        <span class="flex items-center gap-2">
            {{ $item['label'] }}
            @if ($item['badge'])
                <span class="site-nav-badge">{{ $item['badge'] }}</span>
            @endif
        </span>
        @if (($showDescription ?? false) && $item['description'])
            <span class="mt-0.5 block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $item['description'] }}</span>
        @endif
    </span>
</{{ $tag }}>
