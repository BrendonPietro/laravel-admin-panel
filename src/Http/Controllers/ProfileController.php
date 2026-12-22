<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Contracts\View\View;

class ProfileController
{
    public function __invoke(): View
    {
        abort_unless(AdminPanel::canEditProfile(), 403);

        return view('admin-panel::pages.profile');
    }
}
