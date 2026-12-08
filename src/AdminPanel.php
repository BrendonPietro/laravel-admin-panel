<?php

namespace BrendonPietro\AdminPanel;

use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Navigation\Menu;
use Closure;

/**
 * Entry point for apps to configure the panel at boot time.
 *
 * @see Facades\AdminPanel
 */
class AdminPanel
{
    /** @var array<int, Closure(Menu): mixed> */
    protected array $menuBuilders = [];

    public function __construct(protected IconRegistry $icons) {}

    /**
     * Registers a sidebar menu builder:
     *
     *     AdminPanel::menu(fn (Menu $menu) => $menu->add(MenuItem::make('Orders')->route('orders.index')));
     *
     * @param  Closure(Menu): mixed  $builder
     */
    public function menu(Closure $builder): static
    {
        $this->menuBuilders[] = $builder;

        return $this;
    }

    /**
     * @return array<int, Closure(Menu): mixed>
     */
    public function menuBuilders(): array
    {
        return $this->menuBuilders;
    }

    /**
     * Registers a directory of SVG icons. Directories registered later win,
     * so an app can override package icons or add its own.
     */
    public function icons(string $directory): static
    {
        $this->icons->addDirectory($directory);

        return $this;
    }

    public function iconRegistry(): IconRegistry
    {
        return $this->icons;
    }

    /**
     * Flashes toasts for the next page: AdminPanel::toast()->success('Saved').
     */
    public function toast(): ToastManager
    {
        return app(ToastManager::class);
    }
}
