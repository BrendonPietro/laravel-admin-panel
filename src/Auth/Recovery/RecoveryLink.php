<?php

namespace BrendonPietro\AdminPanel\Auth\Recovery;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The link of a password recovery: "token.user key", after the "#" of the
 * address. Once opened it stays in an encrypted cookie, not in the session
 * (which may be a table of the database).
 */
final class RecoveryLink
{
    public const COOKIE = 'admin_panel_recovery';

    public const EXPIRED = 'expired';

    public const INVALID = 'invalid';

    public const INACTIVE = 'inactive';

    private function __construct(
        public readonly ?Model $user,
        public readonly ?string $error,
    ) {}

    public static function broker(): PasswordBroker
    {
        return Password::broker(config('admin-panel.auth.passwords'));
    }

    /**
     * On the app's own address (app.url): the Host header of a request may be anything.
     */
    public static function url(#[\SensitiveParameter] string $token, Model $user): string
    {
        return rtrim((string) config('app.url'), '/').route('admin-panel.password.reset', absolute: false).'#'.$token.'.'.$user->getKey();
    }

    public static function cookie(#[\SensitiveParameter] string $link): Cookie
    {
        return cookie(self::COOKIE, $link, self::minutes(), httpOnly: true, sameSite: 'lax');
    }

    public static function minutes(): int
    {
        return (int) config('auth.passwords.'.config('admin-panel.auth.passwords').'.expire', 60);
    }

    /**
     * The link the visitor opened, or null when there was none.
     */
    public static function from(Request $request): ?self
    {
        $link = $request->cookie(self::COOKIE);

        if (! is_string($link) || $link === '') {
            return null;
        }

        [$token, $key] = explode('.', $link, 2) + [1 => ''];
        $user = $token === '' || $key === '' ? null : self::find($key);

        return new self($user, match (true) {
            $user === null => self::INVALID,
            ! AdminPanel::isActive($user) => self::INACTIVE,
            self::broker()->tokenExists($user, $token) => null,
            self::isExpired($user, $token) => self::EXPIRED,
            default => self::INVALID,
        });
    }

    private static function find(string $key): ?Model
    {
        $user = Role::userModel()::query()->find($key);

        // MySQL finds the user 5 with "5abc".
        return $user !== null && (string) $user->getKey() === $key && (string) $user->email !== '' ? $user : null;
    }

    /**
     * Whether it is the right token, only too old. A used or replaced one is no longer known.
     */
    private static function isExpired(CanResetPassword $user, #[\SensitiveParameter] string $token): bool
    {
        $tokens = self::broker()->getRepository();
        $table = config('auth.passwords.'.config('admin-panel.auth.passwords').'.table');

        if (! $tokens instanceof DatabaseTokenRepository || ! is_string($table)) {
            return false;
        }

        $hash = $tokens->getConnection()->table($table)->where('email', $user->getEmailForPasswordReset())->value('token');

        return is_string($hash) && $tokens->getHasher()->check($token, $hash);
    }
}
