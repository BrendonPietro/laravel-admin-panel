<?php

namespace BrendonPietro\AdminPanel\Auth;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Counts the wrong attempts without writing what was typed to the cache, which
 * may be a table of the database: people type their password in the wrong field.
 */
class PrivateLoginRateLimiter extends LoginRateLimiter
{
    protected function throttleKey(Request $request)
    {
        return 'admin-panel.login|'.hash_hmac('sha256', parent::throttleKey($request), (string) config('app.key'));
    }
}
