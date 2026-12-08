<?php

namespace BrendonPietro\AdminPanel\Auth;

use BrendonPietro\AdminPanel\Auth\Notifications\ResetPassword;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Use on the app's user model (next to Notifiable) to sign in to the panel:
 * two-factor authentication and the panel's password reset e-mail.
 */
trait AdminPanelUser
{
    use TwoFactorAuthenticatable;

    /**
     * Sends the password reset link with the panel's e-mail.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
