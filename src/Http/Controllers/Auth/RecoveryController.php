<?php

namespace BrendonPietro\AdminPanel\Http\Controllers\Auth;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Auth\Jobs\SendPasswordChangedNotice;
use BrendonPietro\AdminPanel\Auth\Jobs\SendRecoveryLink;
use BrendonPietro\AdminPanel\Auth\Recovery\RecoveryLink;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Password recovery of the "account security" mode, in place of Fortify's.
 */
class RecoveryController
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['login' => ['required', 'string', 'max:255']], attributes: [
            'login' => __(AdminPanel::signsInWithUsername() ? 'admin-panel::messages.recovery_login' : 'admin-panel::messages.auth_email'),
        ]);

        AccountSecurity::dispatch(SendRecoveryLink::askedWith($request->input('login'), $request));

        return redirect()->route('admin-panel.password.request')->with('status', __('admin-panel::messages.recovery_answer'));
    }

    /**
     * The page of the link in the e-mail, which posts what comes after the "#" to open().
     */
    public function link(): Response
    {
        return $this->page('admin-panel::pages.auth.open-link');
    }

    public function open(Request $request): RedirectResponse
    {
        $link = $request->input('link');
        $response = redirect()->route('admin-panel.password.choose');

        // Empty when the browser comes back to the page: the link was already opened.
        return is_string($link) && $link !== '' ? $response->withCookie(RecoveryLink::cookie(mb_substr($link, 0, 500))) : $response;
    }

    public function edit(Request $request): Response
    {
        $link = RecoveryLink::from($request);

        if ($link?->error !== null) {
            app(Auditor::class)->record('recovery_link_invalid', $link->user, properties: ['reason' => 'link_'.$link->error]);
        }

        $page = $this->page('admin-panel::pages.auth.choose-password', [
            'valid' => $link !== null && $link->error === null,
            'link' => $link,
        ]);

        return $link?->error !== null ? $page->withoutCookie(RecoveryLink::COOKIE) : $page;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $view, array $data = []): Response
    {
        return response()->view($view, $data)->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private']);
    }

    public function update(Request $request): RedirectResponse
    {
        // Two answers at the same time don't use the same link twice.
        return Cache::lock('admin-panel.recovery|'.sha1((string) $request->cookie(RecoveryLink::COOKIE)), 10)
            ->block(5, fn () => $this->change($request));
    }

    protected function change(Request $request): RedirectResponse
    {
        $link = RecoveryLink::from($request);

        if ($link === null || $link->error !== null) {
            return redirect()->route('admin-panel.password.choose');
        }

        app(AccountSecurity::class)->changing(AccountSecurity::VIA_LINK, fn () => app(ResetsUserPasswords::class)->reset(
            $link->user,
            $request->only('password', 'password_confirmation'),
        ));

        event(new PasswordReset($link->user));
        AccountSecurity::dispatch(new SendPasswordChangedNotice($link->user));

        return redirect()->route('admin-panel.login')
            ->with('status', __('admin-panel::messages.auth_password_reset'))
            ->withoutCookie(RecoveryLink::COOKIE);
    }
}
