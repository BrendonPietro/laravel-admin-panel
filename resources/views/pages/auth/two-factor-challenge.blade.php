<x-admin-panel::auth-layout :title="__('admin-panel::messages.auth_two_factor_title')">
    <div x-data="{ recovery: @js($recovery) }" class="ap-auth__stack">
        <p class="ap-auth__description" x-show="! recovery" @if ($recovery) x-cloak @endif>
            {{ __('admin-panel::messages.auth_two_factor_description') }}
        </p>
        <p class="ap-auth__description" x-show="recovery" @unless ($recovery) x-cloak @endunless>
            {{ __('admin-panel::messages.auth_two_factor_recovery_description') }}
        </p>

        <form method="POST" action="{{ route('admin-panel.two-factor.login.store') }}" class="ap-auth__form" novalidate>
            @csrf

            <div x-show="! recovery" @if ($recovery) x-cloak @endif>
                <x-admin-panel::input
                    name="code"
                    :label="__('admin-panel::messages.two_factor_code')"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    x-bind:disabled="recovery"
                    x-effect="if (! recovery) $nextTick(() => $el.focus())"
                    :disabled="$recovery"
                    :autofocus="! $recovery"
                />
            </div>

            <div x-show="recovery" @unless ($recovery) x-cloak @endunless>
                <x-admin-panel::input
                    name="recovery_code"
                    :label="__('admin-panel::messages.auth_recovery_code')"
                    autocomplete="off"
                    spellcheck="false"
                    x-bind:disabled="! recovery"
                    x-effect="if (recovery) $nextTick(() => $el.focus())"
                    :disabled="! $recovery"
                    :autofocus="$recovery"
                />
            </div>

            <x-admin-panel::button type="submit" class="ap-w-full">
                {{ __('admin-panel::messages.auth_verify') }}
            </x-admin-panel::button>
        </form>

        <button type="button" class="ap-link-button ap-auth__switch" x-on:click="recovery = ! recovery">
            <span x-show="! recovery" @if ($recovery) x-cloak @endif>{{ __('admin-panel::messages.auth_use_recovery_code') }}</span>
            <span x-show="recovery" @unless ($recovery) x-cloak @endunless>{{ __('admin-panel::messages.auth_use_authenticator') }}</span>
        </button>
    </div>

    <x-slot:footer>
        <a href="{{ route('admin-panel.login') }}" class="ap-auth__link">{{ __('admin-panel::messages.auth_back_to_login') }}</a>
    </x-slot:footer>
</x-admin-panel::auth-layout>
