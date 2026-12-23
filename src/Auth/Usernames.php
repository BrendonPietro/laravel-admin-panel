<?php

namespace BrendonPietro\AdminPanel\Auth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Usernames of the "username" login mode (admin-panel.auth.login): 3 to 50
 * letters without accents, numbers, dots, hyphens and underscores, starting
 * with a letter or a number and stored in lower case. They never have an "@",
 * so they can't be mistaken for an e-mail.
 */
final class Usernames
{
    public const MIN = 3;

    public const MAX = 50;

    public const PATTERN = '/^[a-z0-9][a-z0-9._-]*$/D';

    public static function normalize(?string $username): ?string
    {
        $username = Str::lower(Str::trim((string) $username));

        return $username === '' ? null : $username;
    }

    /**
     * Rules for an already normalized username.
     *
     * @param  class-string<Model>  $model
     * @return list<mixed>
     */
    public static function rules(string $model, bool $required = true, int|string|null $ignore = null): array
    {
        return [
            'bail',
            $required ? 'required' : 'nullable',
            'string',
            'min:'.self::MIN,
            'max:'.self::MAX,
            'regex:'.self::PATTERN,
            Rule::unique($model, 'username')->ignore($ignore, (new $model)->getKeyName()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['username.regex' => __('admin-panel::messages.username_format')];
    }
}
