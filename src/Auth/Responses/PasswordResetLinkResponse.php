<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

/**
 * Answer to "forgot password": the same message whether or not the e-mail
 * has an account; only throttling is reported as an error.
 */
class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(protected string $status) {}

    public function toResponse($request)
    {
        $message = PasswordStatus::message($this->status);

        if ($this->status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([Fortify::email() => [$message]]);
        }

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : back()->with('status', $message);
    }
}
