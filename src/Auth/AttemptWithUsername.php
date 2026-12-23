<?php

namespace BrendonPietro\AdminPanel\Auth;

use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Fortify;

/**
 * Login step of the "username" mode: signs the user in with LoginCredentials.
 */
class AttemptWithUsername extends AttemptToAuthenticate
{
    public function handle($request, $next)
    {
        if (Fortify::$authenticateUsingCallback) {
            return parent::handle($request, $next);
        }

        if ($this->guard->attempt(LoginCredentials::from($request), $request->boolean('remember'))) {
            return $next($request);
        }

        $this->throwFailedAuthenticationException($request);
    }
}
