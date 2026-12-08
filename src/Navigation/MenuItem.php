<?php

namespace BrendonPietro\AdminPanel\Navigation;

use Closure;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;

/**
 * A link in the sidebar. An item with children renders as a collapsible
 * parent instead of a link.
 */
class MenuItem
{
    protected ?string $url = null;

    protected ?string $route = null;

    /** @var array<string, mixed> */
    protected array $routeParameters = [];

    protected ?string $icon = null;

    protected ?string $ability = null;

    /** @var array<int, mixed> */
    protected array $abilityArguments = [];

    protected ?Closure $visibleWhen = null;

    /** @var array<int, string> */
    protected array $activePatterns = [];

    protected int|string|Closure|null $badge = null;

    protected int $sort = 0;

    /** @var array<int, MenuItem> */
    protected array $children = [];

    final public function __construct(protected string $label) {}

    /**
     * @param  string  $label  Plain text or a translation key (translated when rendered).
     */
    public static function make(string $label): static
    {
        return new static($label);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function route(string $name, array $parameters = []): static
    {
        $this->route = $name;
        $this->routeParameters = $parameters;

        return $this;
    }

    public function url(string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Only show the item when the current user passes this Gate ability.
     *
     * @param  array<int, mixed>|mixed  $arguments
     */
    public function can(string $ability, mixed $arguments = []): static
    {
        $this->ability = $ability;
        $this->abilityArguments = is_array($arguments) ? $arguments : [$arguments];

        return $this;
    }

    /**
     * Extra visibility rule, evaluated on every request.
     */
    public function visibleWhen(Closure $callback): static
    {
        $this->visibleWhen = $callback;

        return $this;
    }

    /**
     * Route name patterns that mark the item as active (defaults to the route and its children: "orders", "orders.*").
     */
    public function activeOn(string ...$patterns): static
    {
        $this->activePatterns = $patterns;

        return $this;
    }

    public function badge(int|string|Closure|null $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    public function sort(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    /**
     * @param  array<int, MenuItem>  $children
     */
    public function children(array $children): static
    {
        $this->children = $children;

        return $this;
    }

    public function label(): string
    {
        return __($this->label);
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function getSort(): int
    {
        return $this->sort;
    }

    public function getUrl(): ?string
    {
        if ($this->route !== null) {
            return route($this->route, $this->routeParameters);
        }

        return $this->url;
    }

    public function getBadge(): int|string|null
    {
        $badge = $this->badge instanceof Closure ? ($this->badge)() : $this->badge;

        return $badge === '' || $badge === 0 ? null : $badge;
    }

    public function hasChildren(): bool
    {
        return $this->children !== [];
    }

    /**
     * @return array<int, MenuItem>
     */
    public function visibleChildren(Gate $gate): array
    {
        return Menu::sortEntries(array_values(array_filter(
            $this->children,
            fn (MenuItem $child) => $child->isVisible($gate),
        )));
    }

    public function isVisible(Gate $gate): bool
    {
        if ($this->ability !== null && ! $gate->allows($this->ability, $this->abilityArguments)) {
            return false;
        }

        if ($this->visibleWhen !== null && ! ($this->visibleWhen)()) {
            return false;
        }

        if ($this->hasChildren()) {
            return $this->visibleChildren($gate) !== [];
        }

        return true;
    }

    public function isActive(Request $request): bool
    {
        foreach ($this->children as $child) {
            if ($child->isActive($request)) {
                return true;
            }
        }

        $patterns = $this->activePatterns;

        if ($patterns === [] && $this->route !== null) {
            $patterns = [$this->route, $this->route.'.*'];
        }

        if ($patterns !== []) {
            return $request->routeIs(...$patterns);
        }

        if ($this->url !== null) {
            return rtrim($request->url(), '/') === rtrim(url($this->url), '/');
        }

        return false;
    }
}
