<?php

namespace BrendonPietro\AdminPanel\Auth\Responses;

use Illuminate\Support\Facades\Password;

/**
 * Translates the password broker statuses with the panel's messages.
 */
final class PasswordStatus
{
    public static function message(string $status): string
    {
        return __(match ($status) {
            // An unknown e-mail gets the same answer as a known one, so the form does not reveal who has an account.
            Password::RESET_LINK_SENT, Password::INVALID_USER => 'admin-panel::messages.auth_reset_link_sent',
            Password::RESET_THROTTLED => 'admin-panel::messages.auth_reset_throttled',
            Password::PASSWORD_RESET => 'admin-panel::messages.auth_password_reset',
            default => 'admin-panel::messages.auth_reset_invalid_token',
        });
    }
}
