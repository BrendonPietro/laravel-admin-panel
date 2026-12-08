<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse as FailedTwoFactorLoginResponseContract;

class FailedTwoFactorLoginResponse implements FailedTwoFactorLoginResponseContract
{
    public function toResponse($request)
    {
        [$key, $message] = $request->filled('recovery_code')
            ? ['recovery_code', __('admin-panel::messages.auth_two_factor_invalid_recovery_code')]
            : ['code', __('admin-panel::messages.auth_two_factor_invalid_code')];

        if ($request->wantsJson()) {
            throw ValidationException::withMessages([$key => [$message]]);
        }

        // Without a pending sign-in (e.g. the session expired) there is nothing to challenge.
        if (! $request->session()->has('login.id')) {
            return redirect()->route('admin-panel.login');
        }

        return redirect()->route('admin-panel.two-factor.login')
            ->withErrors([$key => $message])
            ->with('admin-panel.recovery', $key === 'recovery_code');
    }
}
