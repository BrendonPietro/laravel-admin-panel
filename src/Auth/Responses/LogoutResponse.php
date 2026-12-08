<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;

class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request)
    {
        return $request->wantsJson()
            ? response()->noContent()
            : redirect()->route('admin-panel.login');
    }
}
