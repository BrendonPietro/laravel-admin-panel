<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * The settings screen; the work happens in its Livewire component.
 */
class SettingsPageController
{
    public function __invoke(): View
    {
        return view('admin-panel::pages.settings');
    }
}
