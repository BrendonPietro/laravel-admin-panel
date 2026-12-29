<?php

namespace BrendonPietro\AdminPanel\Navigation;

use Illuminate\Support\Str;

/**
 * Changing screens without reloading the page (admin-panel.navigate): whether a
 * link does it, and what the page's script (resources/js/navigate.js) is told.
 */
final class PageNavigation
{
    /** Panel paths that answer with a file, or belong to who is signed out. */
    private const ALWAYS_RELOADED = [
        'login',
        'forgot-password',
        'reset-password/*',
        'exports/*/download',
        'import/*/template',
        'imports/*/errors',
    ];

    public static function enabled(): bool
    {
        // Configs published before the option existed don't have the key.
        return (bool) config('admin-panel.navigate.enabled', false);
    }

    /**
     * The paths, after the panel's, that load the page normally.
     *
     * @return list<string>
     */
    public static function except(): array
    {
        $own = array_map(fn (string $path) => trim($path, '/'), array_values((array) config('admin-panel.navigate.except', [])));

        return [...self::ALWAYS_RELOADED, ...$own];
    }

    /**
     * The panel's path as the browser sees it: "/admin", or "/folder/admin"
     * when the app lives in a folder.
     */
    public static function path(): string
    {
        return rtrim((string) parse_url(self::home(), PHP_URL_PATH), '/') ?: '/';
    }

    /**
     * Whether a link to this address changes screens without a reload.
     */
    public static function covers(?string $url): bool
    {
        if (! self::enabled() || blank($url) || str_starts_with($url, '#')) {
            return false;
        }

        $home = rtrim(self::home(), '/');
        $address = Str::before(Str::before(url($url), '#'), '?');

        if ($address !== $home && ! str_starts_with($address, $home.'/')) {
            return false;
        }

        return ! Str::is(self::except(), trim(Str::after($address, $home), '/'));
    }

    private static function home(): string
    {
        return url(trim((string) config('admin-panel.path'), '/'));
    }
}
