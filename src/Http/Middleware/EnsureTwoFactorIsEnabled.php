<?php

namespace BrendonPietro\AdminPanel\Http\Middleware;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When two-factor authentication is required (admin-panel.auth.two_factor.required),
 * users without it are sent to their profile to turn it on.
 */
class EnsureTwoFactorIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = AdminPanel::user();

        if (
            ! AdminPanel::twoFactorRequired()
            || $user === null
            || AdminPanel::hasTwoFactor($user)
            || $request->routeIs('admin-panel.profile', 'admin-panel.logout')
        ) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('admin-panel::messages.auth_two_factor_required'));
        }

        return redirect()->route('admin-panel.profile');
    }
}
