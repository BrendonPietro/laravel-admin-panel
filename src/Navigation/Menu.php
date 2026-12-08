<?php

namespace BrendonPietro\AdminPanel\Navigation;

use Closure;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * Sidebar menu of the current request. Apps register builders with
 * AdminPanel::menu() (usually in a service provider); they run lazily, on
 * the first render, so route() and translations work and the menu can
 * depend on the current user.
 */
class Menu
{
    /** @var array<int, MenuItem|MenuGroup> */
    protected array $entries = [];

    protected bool $built = false;

    /**
     * @param  array<int, Closure(Menu): mixed>  $builders
     */
    public function __construct(protected array $builders = []) {}

    public function add(MenuItem|MenuGroup ...$entries): static
    {
        array_push($this->entries, ...$entries);

        return $this;
    }

    /**
     * Adds a group and fills it in place: $menu->group('Sales', fn (MenuGroup $group) => $group->add(...)).
     *
     * @param  Closure(MenuGroup): mixed|null  $callback
     */
    public function group(string $label, ?Closure $callback = null): MenuGroup
    {
        $group = MenuGroup::make($label);

        if ($callback !== null) {
            $callback($group);
        }

        $this->add($group);

        return $group;
    }

    /**
     * Every registered entry, unfiltered.
     *
     * @return array<int, MenuItem|MenuGroup>
     */
    public function entries(): array
    {
        $this->build();

        return $this->entries;
    }

    /**
     * Entries the current user can see, sorted. Empty groups are dropped.
     *
     * @return array<int, MenuItem|MenuGroup>
     */
    public function visibleEntries(Gate $gate): array
    {
        $visible = array_filter($this->entries(), function (MenuItem|MenuGroup $entry) use ($gate) {
            return $entry instanceof MenuGroup
                ? $entry->visibleItems($gate) !== []
                : $entry->isVisible($gate);
        });

        return static::sortEntries(array_values($visible));
    }

    /**
     * Stable sort by the `sort` value, keeping registration order for ties.
     *
     * @template T of MenuItem|MenuGroup
     *
     * @param  array<int, T>  $entries
     * @return array<int, T>
     */
    public static function sortEntries(array $entries): array
    {
        $indexed = array_map(null, $entries, array_keys($entries));

        usort($indexed, fn (array $a, array $b) => [$a[0]->getSort(), $a[1]] <=> [$b[0]->getSort(), $b[1]]);

        return array_column($indexed, 0);
    }

    protected function build(): void
    {
        if ($this->built) {
            return;
        }

        $this->built = true;
        $this->entries = [];

        foreach ($this->builders as $builder) {
            $builder($this);
        }
    }
}
