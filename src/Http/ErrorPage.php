<?php

namespace BrendonPietro\AdminPanel\Http;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * "Access denied" (403) and "page not found" (404) pages for the panel's
 * URLs, in the panel layout and language. Other URLs, other errors and JSON
 * requests keep the app's own error handling.
 */
class ErrorPage
{
    /** @var list<int> */
    public const STATUSES = [403, 404];

    public static function render(HttpExceptionInterface $exception, Request $request): ?Response
    {
        $status = $exception->getStatusCode();

        if (! config('admin-panel.error_pages')
            || ! in_array($status, self::STATUSES, true)
            || $request->expectsJson()
            || ! static::isPanelRequest($request)) {
            return null;
        }

        // Signed-in users get the full panel; anyone else a page without the menu.
        $view = AdminPanel::user() !== null ? 'admin-panel::pages.error' : 'admin-panel::pages.error-guest';

        return response()->view($view, ['status' => $status], $status, $exception->getHeaders());
    }

    public static function isPanelRequest(Request $request): bool
    {
        $path = trim((string) config('admin-panel.path'), '/');

        return $path === '' || $request->is($path, $path.'/*');
    }
}
