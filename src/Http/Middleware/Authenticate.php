<?php

namespace BrendonPietro\AdminPanel\Http\Middleware;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Laravel\Fortify\Fortify;

/**
 * Requires a signed-in, active user on the panel's guard. Guests go to the
 * panel login; users deactivated while signed in are signed out there.
 */
class Authenticate extends Middleware
{
    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        // parent::authenticate() made the matching guard the default one.
        $guard = $this->auth->guard();

        if (AdminPanel::isActive($guard->user())) {
            return;
        }

        if ($guard instanceof StatefulGuard) {
            $guard->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag([
                Fortify::username() => [__('admin-panel::messages.auth_inactive')],
            ])));
        }

        throw new AuthenticationException('Unauthenticated.', $guards, $this->redirectTo($request));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('admin-panel.login');
    }
}
