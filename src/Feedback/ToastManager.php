<?php

namespace BrendonPietro\AdminPanel\Feedback;

use Illuminate\Contracts\Session\Session;

/**
 * Flashes toasts to the session, to be shown on the next page the panel
 * renders (typically after a redirect):
 *
 *     AdminPanel::toast()->success(__('orders.saved'));
 *     return redirect()->route('orders.index');
 *
 * Inside a Livewire component that stays on the page, dispatch a browser
 * event instead (see Livewire\Concerns\InteractsWithFeedback).
 */
class ToastManager
{
    public const SESSION_KEY = 'admin-panel.toasts';

    public function __construct(protected Session $session) {}

    public function success(string $message, ?string $title = null, ?int $duration = null): static
    {
        return $this->add(new Toast('success', $message, $title, $duration));
    }

    public function error(string $message, ?string $title = null, ?int $duration = null): static
    {
        return $this->add(new Toast('error', $message, $title, $duration));
    }

    public function warning(string $message, ?string $title = null, ?int $duration = null): static
    {
        return $this->add(new Toast('warning', $message, $title, $duration));
    }

    public function info(string $message, ?string $title = null, ?int $duration = null): static
    {
        return $this->add(new Toast('info', $message, $title, $duration));
    }

    public function add(Toast $toast): static
    {
        $this->session->flash(self::SESSION_KEY, [...$this->pending(), $toast->toArray()]);

        return $this;
    }

    /**
     * Toasts flashed with this helper and not shown yet.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pending(): array
    {
        return array_values((array) $this->session->get(self::SESSION_KEY, []));
    }

    /**
     * Everything to show on the page being rendered: toasts flashed with this
     * helper (removed so they show only once) plus the usual Laravel flash
     * keys mapped in admin-panel.toasts.session_keys (e.g. ->with('success', '…')).
     *
     * @return array<int, array<string, mixed>>
     */
    public function pull(): array
    {
        $toasts = $this->pending();
        $this->session->forget(self::SESSION_KEY);

        foreach ((array) config('admin-panel.toasts.session_keys', []) as $key => $type) {
            $message = $this->session->get($key);

            if (is_string($message) && $message !== '' && in_array($type, Toast::TYPES, true)) {
                $toasts[] = (new Toast($type, $message))->toArray();
            }
        }

        return $toasts;
    }
}
