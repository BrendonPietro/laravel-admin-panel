{{-- The panel's toast stack (rendered once by the layout). See resources/js/admin-panel.js. --}}
@php
    $initial = app(\BrendonPietro\AdminPanel\Feedback\ToastManager::class)->pull();
    $icons = ['success' => 'circle-check', 'error' => 'circle-x', 'warning' => 'triangle-exclamation-point', 'info' => 'info'];
    $labels = collect($icons)->keys()->mapWithKeys(fn ($type) => [$type => __('admin-panel::messages.toast_'.$type)]);
@endphp

<section
    class="ap-toasts"
    aria-label="{{ __('admin-panel::messages.notifications') }}"
    x-data="apToasts(@js($initial), @js(config('admin-panel.toasts.durations', [])), @js((int) config('admin-panel.toasts.limit', 5)))"
    x-on:toast.window="add($event.detail)"
>
    <div class="ap-toasts__list" aria-live="polite" aria-relevant="additions text">
        <template x-for="toast in toasts" x-bind:key="toast.id">
            <div
                class="ap-toast"
                x-bind:class="'ap-toast--' + toast.type"
                x-bind:role="toast.type === 'error' ? 'alert' : null"
                x-on:mouseenter="pause(toast)"
                x-on:mouseleave="resume(toast)"
                x-on:focusin="pause(toast)"
                x-on:focusout="resume(toast)"
                x-transition:enter-start="ap-toast--entering"
                x-transition:leave-end="ap-toast--entering"
            >
                <span class="ap-toast__icon" aria-hidden="true">
                    @foreach ($icons as $type => $icon)
                        <span x-show="toast.type === @js($type)"><x-admin-panel::icon :name="$icon" /></span>
                    @endforeach
                </span>

                <div class="ap-toast__content">
                    <span class="ap-sr-only" x-text="@js($labels) [toast.type] + ':'"></span>
                    <p class="ap-toast__title" x-show="toast.title" x-text="toast.title"></p>
                    <p class="ap-toast__message" x-text="toast.message"></p>
                </div>

                <button type="button" class="ap-btn ap-btn--ghost ap-btn--icon ap-btn--sm ap-toast__close" x-on:click="dismiss(toast.id)">
                    <x-admin-panel::icon name="x" size="sm" :label="__('admin-panel::messages.dismiss_notification')" />
                </button>
            </div>
        </template>
    </div>
</section>
