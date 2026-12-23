<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use Illuminate\Contracts\View\View;

/**
 * Access → Sign-ins and passwords, for super admins only.
 */
class SecurityPageController
{
    public function __invoke(): View
    {
        abort_unless(AccountSecurity::isSuperAdmin(), 403);

        return view('admin-panel::pages.security.index');
    }
}
