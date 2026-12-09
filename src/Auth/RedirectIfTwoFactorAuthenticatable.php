<?php

namespace BrendonPietro\AdminPanel\Auth;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable as FortifyRedirect;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Fortify;

/**
 * Login step: checks the credentials, refuses inactive users and, when the
 * user has confirmed two-factor authentication, sends them to the panel's
 * challenge screen.
 */
class RedirectIfTwoFactorAuthenticatable extends FortifyRedirect
{
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        // Only after the right password, so the message doesn't reveal accounts.
        if (! AdminPanel::isActive($user)) {
            $this->fireFailedEvent($request, $user);

            throw ValidationException::withMessages([
                Fortify::username() => [__('admin-panel::messages.auth_inactive')],
            ]);
        }

        if (AdminPanel::twoFactorEnabled() && AdminPanel::hasTwoFactor($user)) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        return $next($request);
    }

    protected function throwFailedAuthenticationException($request)
    {
        $this->limiter->increment($request);

        throw ValidationException::withMessages([
            Fortify::username() => [__('admin-panel::messages.auth_failed')],
        ]);
    }

    protected function twoFactorChallengeResponse($request, $user)
    {
        $request->session()->put([
            'login.id' => $user->getKey(),
            'login.remember' => $request->boolean('remember'),
        ]);

        TwoFactorAuthenticationChallenged::dispatch($user);

        return $request->wantsJson()
            ? response()->json(['two_factor' => true])
            : redirect()->route('admin-panel.two-factor.login');
    }
}
