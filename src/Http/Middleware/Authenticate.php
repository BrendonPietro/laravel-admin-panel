<?php

namespace BrendonPietro\AdminPanel\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

/**
 * Requires a signed-in user on the panel's guard; guests go to the panel login.
 */
class Authenticate extends Middleware
{
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('admin-panel.login');
    }
}
