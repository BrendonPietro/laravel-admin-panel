<?php

namespace BrendonPietro\AdminPanel\Auth\Jobs;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Auth\Recovery\RecoveryLink;
use BrendonPietro\AdminPanel\Auth\Usernames;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Looks for the account and sends its link. All of it is here, away from the
 * request, so the answer (and how long it takes) is the same for every account.
 *
 * The token is created here too: it never goes to the queue.
 *
 * @internal
 */
class SendRecoveryLink extends AccountMailJob
{
    /**
     * @param  array{ip_address: string|null, user_agent: string|null, url: string|null, created_at: string}  $origin
     */
    private function __construct(
        #[\SensitiveParameter] public ?string $login,
        public int|string|null $userKey,
        public int|string|null $requestedBy,
        public array $origin,
    ) {
        $this->language = app()->getLocale();
    }

    /**
     * Asked for on the sign-in screens, with whatever was typed there.
     */
    public static function askedWith(#[\SensitiveParameter] string $login, Request $request): self
    {
        return new self($login, null, null, self::originOf($request));
    }

    /**
     * Sent by a super admin on the users screen.
     */
    public static function sentBy(Model $admin, Model $user, Request $request): self
    {
        return new self(null, $user->getKey(), $admin->getKey(), self::originOf($request));
    }

    public function handle(): void
    {
        $user = $this->user();

        if ($this->attempts() <= 1) {
            $outcome = $this->outcome($user);

            app(Auditor::class)->record(
                'recovery_requested',
                $user,
                properties: ['outcome' => $outcome],
                actor: $this->requestedBy !== null ? Role::userModel()::query()->find($this->requestedBy) : null,
                origin: $this->origin,
            );

            if ($outcome !== 'accepted') {
                return;
            }
        } elseif ($user === null || (string) $user->email === '' || ! AdminPanel::isActive($user)) {
            return;
        }

        $broker = RecoveryLink::broker();
        $result = $this->deliver(
            // Replaces the token of an earlier request.
            fn () => $user->sendPasswordResetNotification($broker->createToken($user)),
            fn () => $broker->deleteToken($user),
        );

        if ($result === true) {
            $this->audit('recovery_sent', $user);
        } elseif (is_string($result)) {
            $this->audit('recovery_failed', $user, ['reason' => $result]);
        }
    }

    public function failed(): void
    {
        $this->audit('recovery_failed', $this->user(), ['reason' => 'mail_unconfirmed']);
    }

    private function user(): ?Model
    {
        $query = Role::userModel()::query();

        if ($this->userKey !== null) {
            return $query->find($this->userKey);
        }

        $login = Str::trim((string) $this->login);

        return match (true) {
            $login === '' => null,
            str_contains($login, '@') || ! AdminPanel::signsInWithUsername() => $query->whereIn('email', [$login, Str::lower($login)])->first(),
            default => $query->where('username', Usernames::normalize($login))->first(),
        };
    }

    private function outcome(?Model $user): string
    {
        return match (true) {
            $user === null => 'unknown_account',
            ! AdminPanel::isActive($user) => 'inactive',
            (string) $user->email === '' => 'no_email',
            $this->requestedBy === null && $this->isLimited($user) => 'limited',
            default => 'accepted',
        };
    }

    private function isLimited(Model $user): bool
    {
        $key = 'admin-panel.recovery|'.$user->getKey();

        if (RecoveryLink::broker()->getRepository()->recentlyCreatedToken($user)
            || RateLimiter::tooManyAttempts($key, (int) config('admin-panel.account_security.links_per_hour', 3))) {
            return true;
        }

        RateLimiter::hit($key, 3600);

        return false;
    }

    /**
     * @return array{ip_address: string|null, user_agent: string|null, url: string|null, created_at: string}
     */
    private static function originOf(Request $request): array
    {
        return [
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'url' => null,
            'created_at' => now()->toDateTimeString(),
        ];
    }
}
