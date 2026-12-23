<?php

namespace BrendonPietro\AdminPanel\Audit;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;

/**
 * Sign-in events of the panel's guard in the audit log: login, failed
 * login (wrong password, inactive account or wrong two-factor code), logout
 * and new recovery codes. Password, two-factor and status changes are
 * logged by the AdminPanelUser trait.
 */
class SecurityEvents
{
    protected function auditor(): Auditor
    {
        return app(Auditor::class);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Logout::class => 'logout',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
            RecoveryCodesGenerated::class => 'recoveryCodesGenerated',
        ];
    }

    public function login(Login $event): void
    {
        if ($this->panelGuard($event->guard)) {
            $this->auditor()->record('login', $this->model($event->user), actor: $event->user);
        }
    }

    public function failed(Failed $event): void
    {
        if (! $this->panelGuard($event->guard)) {
            return;
        }

        // Only the username: the password never goes to the log.
        $username = $event->credentials[Fortify::username()] ?? null;
        $user = $this->model($event->user);
        $withUsername = AdminPanel::signsInWithUsername();
        $reason = match (true) {
            $user !== null && $event->user instanceof Authenticatable && ! AdminPanel::isActive($event->user) => 'inactive',
            $withUsername => 'username_credentials',
            default => 'credentials',
        };
        // In the "username" mode, users without a username yet type their e-mail.
        $property = $withUsername && ! (is_scalar($username) && str_contains((string) $username, '@')) ? 'username' : 'email';

        $this->auditor()->record(
            'login_failed',
            $user,
            properties: array_filter([$property => is_scalar($username) ? (string) $username : null, 'reason' => $reason]),
            label: $user === null && is_scalar($username) ? mb_substr((string) $username, 0, 255) : null,
        );
    }

    public function logout(Logout $event): void
    {
        if ($this->panelGuard($event->guard) && $event->user !== null) {
            $this->auditor()->record('logout', $this->model($event->user), actor: $event->user);
        }
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->auditor()->record('login_failed', $this->model($event->user), properties: ['reason' => 'two_factor']);
    }

    public function recoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->auditor()->record('two_factor_recovery_codes_generated', $this->model($event->user));
    }

    protected function panelGuard(?string $guard): bool
    {
        return $guard === config('admin-panel.auth.guard');
    }

    protected function model(mixed $user): ?Model
    {
        return $user instanceof Model ? $user : null;
    }
}
