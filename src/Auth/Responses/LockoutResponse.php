<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LockoutResponse as LockoutResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class LockoutResponse implements LockoutResponseContract
{
    public function __construct(protected LoginRateLimiter $limiter) {}

    public function toResponse($request)
    {
        $seconds = $this->limiter->availableIn($request);

        throw ValidationException::withMessages([
            Fortify::username() => [trans_choice('admin-panel::messages.auth_throttle', $seconds, ['seconds' => $seconds])],
        ])->status(429);
    }
}
