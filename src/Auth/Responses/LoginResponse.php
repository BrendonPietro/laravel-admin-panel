<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;

class LoginResponse implements LoginResponseContract, TwoFactorLoginResponse
{
    public function toResponse($request)
    {
        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->intended(AdminPanel::homeUrl());
    }
}
