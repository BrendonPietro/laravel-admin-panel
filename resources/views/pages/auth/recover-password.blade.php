@php($withUsername = \BrendonPietro\AdminPanel\Facades\AdminPanel::signsInWithUsername())

<x-admin-panel::auth-layout
    :title="__('admin-panel::messages.auth_forgot_title')"
    :description="__($withUsername ? 'admin-panel::messages.recovery_description_username' : 'admin-panel::messages.recovery_description')"
>
    <form method="POST" action="{{ route('admin-panel.password.email') }}" class="ap-auth__form" novalidate>
        @csrf

        @if (\BrendonPietro\AdminPanel\Facades\AdminPanel::emailIsOptional())
            <p class="ap-auth__description">{{ __('admin-panel::messages.recovery_without_email') }}</p>
        @endif

        <x-admin-panel::input
            name="login"
            :type="$withUsername ? 'text' : 'email'"
            :label="__($withUsername ? 'admin-panel::messages.recovery_login' : 'admin-panel::messages.auth_email')"
            autocomplete="username"
            autocapitalize="none"
            autocorrect="off"
            spellcheck="false"
            required
            autofocus
        />

        <x-admin-panel::button type="submit" class="ap-w-full">
            {{ __('admin-panel::messages.auth_send_reset_link') }}
        </x-admin-panel::button>
    </form>

    <x-slot:footer>
        <a href="{{ route('admin-panel.login') }}" class="ap-auth__link">{{ __('admin-panel::messages.auth_back_to_login') }}</a>
    </x-slot:footer>
</x-admin-panel::auth-layout>
