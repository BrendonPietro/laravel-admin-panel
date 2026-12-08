<x-admin-panel::auth-layout
    :title="__('admin-panel::messages.auth_reset_title')"
    :description="__('admin-panel::messages.auth_reset_description')"
>
    <form method="POST" action="{{ route('admin-panel.password.update') }}" class="ap-auth__form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-admin-panel::input
            name="email"
            type="email"
            :value="$email"
            :label="__('admin-panel::messages.auth_email')"
            autocomplete="username"
            required
            :autofocus="! $email"
        />

        <x-admin-panel::input
            name="password"
            type="password"
            :label="__('admin-panel::messages.auth_new_password')"
            autocomplete="new-password"
            required
            :autofocus="(bool) $email"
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
