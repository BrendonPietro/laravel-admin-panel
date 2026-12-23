<?php

namespace BrendonPietro\AdminPanel\Http\Controllers\Auth;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The panel's sign-in screens. The forms post to Laravel Fortify.
 */
class AuthPageController
{
    public function login(): View
    {
        return view('admin-panel::pages.auth.login');
    }

    public function forgotPassword(): View
    {
        return view(AccountSecurity::enabled() ? 'admin-panel::pages.auth.recover-password' : 'admin-panel::pages.auth.forgot-password');
    }

    public function resetPassword(Request $request, string $token): View
    {
        return view('admin-panel::pages.auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function twoFactorChallenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.id')) {
            return redirect()->route('admin-panel.login');
        }

        return view('admin-panel::pages.auth.two-factor-challenge', [
            'recovery' => (bool) $request->session()->get('admin-panel.recovery', false),
        ]);
    }
}
