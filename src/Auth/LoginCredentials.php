<?php

namespace BrendonPietro\AdminPanel\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * What the "username" login mode looks a user up by.
 *
 * Users without a username yet (the ones who were there before the mode was
 * turned on) sign in with their e-mail, so nobody is locked out. Once they have
 * a username, their e-mail no longer signs them in.
 */
final class LoginCredentials
{
    /**
     * @return array<string, string|null>
     */
    public static function from(Request $request): array
    {
        $login = Str::trim((string) $request->input('username'));

        return [
            ...(str_contains($login, '@')
                ? ['email' => $login, 'username' => null]
                : ['username' => Str::lower($login)]),
            'password' => (string) $request->input('password'),
        ];
    }
}
