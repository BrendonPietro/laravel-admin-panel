<?php

namespace BrendonPietro\AdminPanel\Auth;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Session\Session;

/**
 * The "account security" mode (admin-panel.account_security): passwords recovered
 * through the queue, sessions that end when the password changes, passwords of
 * others changed only by super admins, and their log of sign-ins and passwords.
 */
class AccountSecurity
{
    /** What the "Sign-ins and passwords" screen shows. */
    public const EVENTS = [
        'login', 'logout', 'login_failed', 'login_locked',
        'recovery_requested', 'recovery_sent', 'recovery_failed', 'recovery_link_invalid',
        'password_changed', 'password_notice_failed',
        'two_factor_enabled', 'two_factor_disabled', 'two_factor_recovery_codes_generated',
        'user_activated', 'user_deactivated',
    ];

    /** How a password was changed: on "My profile", with the link of the e-mail or by a super admin. */
    public const VIA_PROFILE = 'profile';

    public const VIA_LINK = 'link';

    public const VIA_ADMIN = 'admin';

    private const SESSION_KEY = 'admin-panel.password';

    private ?string $via = null;

    public static function enabled(): bool
    {
        return (bool) config('admin-panel.account_security.enabled');
    }

    public static function isSuperAdmin(): bool
    {
        $user = AdminPanel::user();

        return $user !== null && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
    }

    /**
     * Runs the callback that changes a password, so the audit log tells how.
     */
    public function changing(string $via, Closure $callback): mixed
    {
        $this->via = $via;

        try {
            return $callback();
        } finally {
            $this->via = null;
        }
    }

    public function via(): ?string
    {
        return $this->via;
    }

    /**
     * Ties the session to the user's current password.
     */
    public function keepSession(Session $session, Authenticatable $user): void
    {
        $session->put(self::SESSION_KEY, $this->fingerprint($user));
    }

    /**
     * Whether the session was opened with the password the user has now. One from
     * before the mode was turned on, or where the app put another user, is tied to it
     * from here on.
     */
    public function sessionIsCurrent(Session $session, Authenticatable $user): bool
    {
        $known = $session->get(self::SESSION_KEY);

        if (! is_string($known) || ! str_starts_with($known, $user->getAuthIdentifier().'|')) {
            $this->keepSession($session, $user);

            return true;
        }

        return hash_equals($known, $this->fingerprint($user));
    }

    private function fingerprint(Authenticatable $user): string
    {
        $id = $user->getAuthIdentifier();

        return $id.'|'.hash_hmac('sha256', $id.'|'.$user->getAuthPassword(), (string) config('app.key'));
    }

    /**
     * Leaves the work to the queue, so answering takes the same time for every
     * account. Without a queue ("sync") it runs after the answer is sent.
     */
    public static function dispatch(ShouldQueue $job): void
    {
        $connection = config('admin-panel.account_security.queue_connection') ?? config('queue.default');

        if (config("queue.connections.{$connection}.driver") === 'sync') {
            dispatch($job)->afterResponse();

            return;
        }

        dispatch($job)->onConnection($connection)->onQueue(config('admin-panel.account_security.queue'));
    }
}
