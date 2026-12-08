<?php

namespace BrendonPietro\AdminPanel\Auth\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password reset link, sent with the panel's e-mail layout.
 */
class ResetPassword extends Notification
{
    public function __construct(public string $token) {}

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $broker = config('admin-panel.auth.passwords');

        $data = [
            'url' => $this->resetUrl($notifiable),
            'name' => $notifiable->name ?? null,
            'minutes' => (int) config("auth.passwords.{$broker}.expire", 60),
        ];

        return (new MailMessage)
            ->subject(__('admin-panel::messages.auth_reset_mail_subject', ['app' => config('admin-panel.brand.name')]))
            ->view(['admin-panel::mail.reset-password', 'admin-panel::mail.reset-password-text'], $data);
    }

    public function resetUrl(mixed $notifiable): string
    {
        return route('admin-panel.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
