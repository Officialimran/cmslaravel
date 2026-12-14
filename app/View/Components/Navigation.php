<?php

namespace App\View\Components;

use App\Services\NavigationService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\View\Component;

/**
 * Renders the menu assigned to a website location.
 *
 *   <x-navigation location="header" variant="header" />
 *   <x-navigation location="footer" variant="footer" />
 *   <x-navigation location="footer_legal" />
 *
 * Templates name a location only; which menu appears there — and its whole
 * structure — is managed in the admin panel. Pass `slug` instead of a
 * location to place one specific menu.
 *
 * Variants: "header" (bar with dropdowns, mega menus and the mobile menu),
 * "footer" (link columns) and "inline" (a single row of links).
 */
class Navigation extends Component
{
    /** @var list<string> */
    private const VARIANTS = ['inline', 'header', 'footer'];

    /** @var array<string, mixed>|null */
    public ?array $menu;

    /**
     * Menu shown in the mobile menu of the header: the "mobile" location when one is assigned, else the header menu.
     *
     * @var array<string, mixed>|null
     */
    public ?array $mobileMenu = null;

    public string $variant;

    public function __construct(
        NavigationService $navigation,
        private readonly Request $request,
        public ?string $location = null,
        ?string $slug = null,
        string $variant = 'inline',
    ) {
        $this->variant = in_array($variant, self::VARIANTS, true) ? $variant : 'inline';

        $this->menu = match (true) {
            $slug !== null => $navigation->forSlug($slug),
            $location !== null => $navigation->forLocation($location),
            default => null,
        };

        if ($this->variant === 'header') {
            $this->mobileMenu = $navigation->forLocation('mobile') ?? $this->menu;
        }
    }

    /**
     * The header bar is always shown (brand + menu button); other variants only when they have links.
     */
    public function shouldRender(): bool
    {
        return $this->variant === 'header' || ! empty($this->menu['items']);
    }

    /**
     * Whether the item links to the page being viewed.
     *
     * @param  array<string, mixed>  $item
     */
    public function isActive(array $item): bool
    {
        $url = $item['url'] ?? null;

        if (! is_string($url) || $url === '' || $url[0] === '#') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (is_string($host) && strcasecmp($host, $this->request->getHost()) !== 0) {
            return false;
        }

        return trim((string) parse_url($url, PHP_URL_PATH), '/') === trim($this->request->path(), '/');
    }

    /**
     * Whether the item or anything nested under it links to the page being viewed.
     *
     * @param  array<string, mixed>  $item
     */
    public function isActiveTrail(array $item): bool
    {
        if ($this->isActive($item)) {
            return true;
        }

        foreach ($item['children'] as $child) {
            if ($this->isActiveTrail($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.navigation');
    }
}
