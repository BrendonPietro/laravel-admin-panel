<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use Illuminate\Contracts\View\View;

class ProfileController
{
    public function __invoke(): View
    {
        return view('admin-panel::pages.profile');
    }
}
