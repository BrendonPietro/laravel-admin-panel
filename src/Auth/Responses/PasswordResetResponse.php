<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Fortify;

class PasswordResetResponse implements FailedPasswordResetResponse, PasswordResetResponseContract
{
    public function __construct(protected string $status) {}

    public function toResponse($request)
    {
        $message = PasswordStatus::message($this->status);

        if ($this->status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([Fortify::email() => [$message]]);
        }

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : redirect()->route('admin-panel.login')->with('status', $message);
    }
}
