@if ($valid)
    <x-admin-panel::auth-layout
        :title="__('admin-panel::messages.auth_reset_title')"
        :description="__('admin-panel::messages.recovery_choose_description')"
    >
        <form method="POST" action="{{ route('admin-panel.password.update') }}" class="ap-auth__form" novalidate>
            @csrf
            {{-- Lets password managers tie the new password to the account. --}}
            <input type="text" name="username" value="{{ \BrendonPietro\AdminPanel\Facades\AdminPanel::loginName($link->user) }}" autocomplete="username" class="ap-sr-only" tabindex="-1" aria-hidden="true" readonly>

            <x-admin-panel::input
                name="password"
                type="password"
                :label="__('admin-panel::messages.auth_new_password')"
                autocomplete="new-password"
                required
                autofocus
            />

            <x-admin-panel::input
                name="password_confirmation"
                type="password"
                :label="__('admin-panel::messages.auth_confirm_password')"
                autocomplete="new-password"
                required
            />

            <x-admin-panel::button type="submit" class="ap-w-full">
                {{ __('admin-panel::messages.auth_reset_button') }}
            </x-admin-panel::button>
        </form>

        <x-slot:footer>
            <a href="{{ route('admin-panel.login') }}" class="ap-auth__link">{{ __('admin-panel::messages.auth_back_to_login') }}</a>
        </x-slot:footer>
    </x-admin-panel::auth-layout>
@else
    <x-admin-panel::auth-layout
        :title="__('admin-panel::messages.recovery_link_invalid_title')"
        :description="__('admin-panel::messages.recovery_link_invalid_text')"
    >
        <x-admin-panel::button :href="route('admin-panel.password.request')" class="ap-w-full">
            {{ __('admin-panel::messages.recovery_ask_again') }}
        </x-admin-panel::button>

        <x-slot:footer>
            <a href="{{ route('admin-panel.login') }}" class="ap-auth__link">{{ __('admin-panel::messages.auth_back_to_login') }}</a>
        </x-slot:footer>
    </x-admin-panel::auth-layout>
@endif
