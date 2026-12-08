<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use BrendonPietro\AdminPanel\Feedback\Toast;
use Livewire\Component;

/**
 * Feedback helpers for Livewire components rendered inside the panel.
 *
 *     use InteractsWithFeedback;
 *
 *     public function save(): void
 *     {
 *         // …
 *         $this->toast('success', __('orders.saved'));
 *         $this->closeModal('edit-order');
 *     }
 *
 *     public function askToDelete(int $id): void
 *     {
 *         $this->confirmAction('delete', [$id], message: __('orders.delete_confirm'), variant: 'danger');
 *     }
 *
 * @mixin Component
 */
trait InteractsWithFeedback
{
    /**
     * Shows a toast right away, without leaving the page.
     */
    protected function toast(string $type, string $message, ?string $title = null, ?int $duration = null): void
    {
        $this->dispatch('toast', ...(new Toast($type, $message, $title, $duration))->toArray());
    }

    /**
     * Opens the shared confirmation dialog; when the user confirms, $method is called on this component with $params.
     *
     * @param  array<int, mixed>  $params
     */
    protected function confirmAction(
        string $method,
        array $params = [],
        ?string $title = null,
        ?string $message = null,
        ?string $confirmText = null,
        ?string $cancelText = null,
        string $variant = 'primary',
    ): void {
        $this->dispatch('confirm-action', ...array_filter([
            'title' => $title,
            'message' => $message,
            'confirmText' => $confirmText,
            'cancelText' => $cancelText,
            'variant' => $variant,
            'livewire' => ['id' => $this->getId(), 'method' => $method, 'params' => array_values($params)],
        ], fn ($value) => $value !== null));
    }

    protected function openModal(string $name): void
    {
        $this->dispatch('open-modal', name: $name);
    }

    protected function closeModal(string $name): void
    {
        $this->dispatch('close-modal', name: $name);
    }
}
