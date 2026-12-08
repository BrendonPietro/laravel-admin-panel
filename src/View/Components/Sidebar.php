<?php

namespace BrendonPietro\AdminPanel\View\Components;

use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\View\Component;

class Sidebar extends Component
{
    /** @var array<int, MenuItem|MenuGroup> */
    public array $entries;

    public function __construct(Menu $menu, public Gate $gate, public Request $request)
    {
        $this->entries = $menu->visibleEntries($gate);
    }

    public function render(): View
    {
        return view('admin-panel::components.sidebar');
    }
}
