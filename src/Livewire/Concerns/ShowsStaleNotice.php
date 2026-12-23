<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * What a screen shows when a save is refused because the record changed: the
 * notice of <x-admin-panel::stale-notice :notice="$staleNotice" /> and a toast.
 * Screens that edit one record use GuardsStaleRecords, which includes this.
 *
 * @mixin Component
 */
trait ShowsStaleNotice
{
    /**
     * Set when a save was refused.
     *
     * @var array{messages: list<string>, attempt: int, gone: bool}|null
     */
    #[Locked]
    public ?array $staleNotice = null;

    /**
     * Fills the screen again with what is saved now, dropping what was typed.
     */
    abstract public function reloadRecord(): void;

    /**
     * @param  list<string>  $messages  who changed what
     * @param  bool  $gone  the record no longer exists
     */
    protected function showStaleNotice(array $messages, bool $gone = false): void
    {
        $this->staleNotice = ['messages' => $messages, 'attempt' => ($this->staleNotice['attempt'] ?? 0) + 1, 'gone' => $gone];

        // A screen of a record that is gone can't be drawn again: it stays as
        // it is, with what was typed, and only the message appears.
        if ($gone && ! $this->drawsWithoutRecord()) {
            $this->skipRender();
        }

        $this->dispatch('toast', type: 'error', message: implode(' ', [...$messages, __('admin-panel::messages.stale_nothing_saved')]), duration: $gone ? 0 : 10000);
    }

    /**
     * Whether the screen can still be drawn once its record is deleted.
     */
    protected function drawsWithoutRecord(): bool
    {
        return false;
    }
}
