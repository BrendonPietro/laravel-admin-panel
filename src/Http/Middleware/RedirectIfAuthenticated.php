<?php

namespace BrendonPietro\AdminPanel\Http\Middleware;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps signed-in users away from the login screens.
 */
class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminPanel::guard()->check()) {
            return redirect(AdminPanel::homeUrl());
        }

        return $next($request);
    }
}
