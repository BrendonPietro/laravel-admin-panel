<?php

namespace BrendonPietro\AdminPanel\Auth\Jobs;

use BrendonPietro\AdminPanel\Auth\Notifications\PasswordChanged;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Database\Eloquent\Model;

/**
 * Tells someone that their password changed, whoever changed it.
 *
 * @internal
 */
class SendPasswordChangedNotice extends AccountMailJob
{
    public int|string $userKey;

    public int $changedAt;

    public function __construct(Model $user)
    {
        $this->userKey = $user->getKey();
        $this->changedAt = now()->getTimestamp();
        $this->language = app()->getLocale();
    }

    public function handle(): void
    {
        $user = Role::userModel()::query()->find($this->userKey);

        if ($user === null || (string) $user->email === '') {
            return;
        }

        $result = $this->deliver(fn () => $user->notify(new PasswordChanged($this->changedAt)));

        if (is_string($result)) {
            $this->audit('password_notice_failed', $user, ['reason' => $result]);
        }
    }
}
