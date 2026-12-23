<?php

namespace BrendonPietro\AdminPanel\Navigation;

use Illuminate\Contracts\Auth\Access\Gate;

/**
 * A titled section of the sidebar, holding menu items.
 */
class MenuGroup
{
    protected ?string $ability = null;

    protected int $sort = 0;

    /** @var array<int, MenuItem> */
    protected array $items = [];

    final public function __construct(protected string $label) {}

    /**
     * @param  string  $label  Plain text or a translation key (translated when rendered).
     */
    public static function make(string $label): static
    {
        return new static($label);
    }

    public function add(MenuItem ...$items): static
    {
        array_push($this->items, ...$items);

        return $this;
    }

    /**
     * @param  array<int, MenuItem>  $items
     */
    public function items(array $items): static
    {
        $this->items = $items;

        return $this;
    }

    public function can(string $ability): static
    {
        $this->ability = $ability;

        return $this;
    }

    public function sort(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    public function label(): string
    {
        return __($this->label);
    }

    /**
     * Stable across languages: what the browser remembers the section by.
     */
    public function key(): string
    {
        return substr(md5($this->label), 0, 8);
    }

    public function getSort(): int
    {
        return $this->sort;
    }

    /**
     * @return array<int, MenuItem>
     */
    public function visibleItems(Gate $gate): array
    {
        if ($this->ability !== null && ! $gate->allows($this->ability)) {
            return [];
        }

        return Menu::sortEntries(array_values(array_filter(
            $this->items,
            fn (MenuItem $item) => $item->isVisible($gate),
        )));
    }
}
