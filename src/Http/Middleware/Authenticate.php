<?php

namespace BrendonPietro\AdminPanel\Http\Middleware;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Auth\SessionGuard;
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

        if (! AdminPanel::isActive($guard->user())) {
            $this->signOut($request, $guards, 'admin-panel::messages.auth_inactive');
        }

        if (AccountSecurity::enabled() && $request->hasSession()
            && ! app(AccountSecurity::class)->sessionIsCurrent($request->session(), $guard->user())) {
            $this->signOut($request, $guards, 'admin-panel::messages.auth_password_was_changed');
        }
    }

    /**
     * @param  array<int, string>  $guards
     */
    protected function signOut(Request $request, array $guards, string $message): never
    {
        $guard = $this->auth->guard();

        if ($guard instanceof StatefulGuard) {
            // The other one gives the user a new "remember me" token, which signs out every device.
            $guard instanceof SessionGuard && AccountSecurity::enabled() ? $guard->logoutCurrentDevice() : $guard->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag([
                Fortify::username() => [__($message)],
            ])));
        }

        throw new AuthenticationException('Unauthenticated.', $guards, $this->redirectTo($request));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('admin-panel.login');
    }
}
