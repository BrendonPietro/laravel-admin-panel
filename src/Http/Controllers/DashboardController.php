<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use Illuminate\Contracts\View\View;

class DashboardController
{
    public function __invoke(): View
    {
        return view(config('admin-panel.dashboard.view', 'admin-panel::pages.dashboard'));
    }
}
