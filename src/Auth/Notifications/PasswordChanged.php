<?php

namespace BrendonPietro\AdminPanel\Auth\Notifications;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * "Your password changed", with no link: whoever it was, the way to act is known.
 */
class PasswordChanged extends Notification
{
    public function __construct(public int $changedAt) {}

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('admin-panel::messages.password_changed_mail_subject', ['app' => config('admin-panel.brand.name')]))
            ->view(['admin-panel::mail.password-changed', 'admin-panel::mail.password-changed-text'], [
                'name' => $notifiable->name ?? null,
                'when' => Carbon::createFromTimestamp($this->changedAt, config('app.timezone'))->translatedFormat(__('admin-panel::messages.datetime_format')),
            ]);

        return AdminPanel::addMailSender($message);
    }
}
