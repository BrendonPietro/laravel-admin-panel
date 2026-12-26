{{-- The panel's single confirmation dialog (rendered once by the layout). See resources/js/admin-panel.js. --}}
@php
    $defaults = [
        'title' => __('admin-panel::messages.confirm_title'),
        'message' => __('admin-panel::messages.confirm_message'),
        'confirmText' => __('admin-panel::messages.confirm'),
        'cancelText' => __('admin-panel::messages.cancel'),
        'dangerTitle' => __('admin-panel::messages.confirm_delete_title'),
        'dangerMessage' => __('admin-panel::messages.confirm_delete_message'),
        'dangerConfirmText' => __('admin-panel::messages.delete'),
    ];
@endphp

<div x-data="apConfirm(@js($defaults))" x-on:confirm-action.window="ask($event.detail)" class="ap-confirm">
    <div class="ap-modal" x-show="isOpen" x-cloak x-transition.opacity.duration.150ms>
        <div class="ap-modal__backdrop" aria-hidden="true" x-on:click="cancel()"></div>

        <div
            class="ap-modal__panel ap-modal__panel--sm"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="ap-confirm-title"
            aria-describedby="ap-confirm-message"
            x-show="isOpen"
            x-trap.inert="isOpen"
            x-ap-scroll-lock="isOpen"
            x-on:keydown.escape.stop="cancel()"
            x-transition:enter="ap-modal__panel--enter"
            x-transition:enter-start="ap-modal__panel--entering"
            x-transition:leave-end="ap-modal__panel--entering"
        >
            <div class="ap-modal__body ap-confirm__body">
                <span class="ap-confirm__icon" x-bind:class="variant === 'danger' && 'ap-confirm__icon--danger'" aria-hidden="true">
                    <span x-show="variant === 'danger'"><x-admin-panel::icon name="triangle-exclamation-point" /></span>
                    <span x-show="variant !== 'danger'"><x-admin-panel::icon name="circle-question-mark" /></span>
                </span>

                <div class="ap-confirm__text">
                    <h2 id="ap-confirm-title" class="ap-modal__title" x-text="title"></h2>
                    <p id="ap-confirm-message" class="ap-confirm__message" x-text="message"></p>
                </div>
            </div>

            <footer class="ap-modal__footer">
                {{-- Cancel comes first, so it gets the focus: the safe choice. --}}
                <button type="button" class="ap-btn ap-btn--outline" x-on:click="cancel()" x-text="cancelText"></button>
                <button
                    type="button"
                    class="ap-btn"
                    x-bind:class="variant === 'danger' ? 'ap-btn--danger' : 'ap-btn--primary'"
                    x-on:click="accept()"
                    x-text="confirmText"
                ></button>
            </footer>
        </div>
    </div>
</div>
