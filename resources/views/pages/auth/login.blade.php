<x-admin-panel::auth-layout
    :title="__('admin-panel::messages.auth_login_title')"
    :description="__('admin-panel::messages.auth_login_description')"
>
    <form method="POST" action="{{ route('admin-panel.login.store') }}" class="ap-auth__form" novalidate>
        @csrf

        <x-admin-panel::input
            name="email"
            type="email"
            :label="__('admin-panel::messages.auth_email')"
            autocomplete="username"
            required
            autofocus
        />

        <x-admin-panel::input
            name="password"
            type="password"
            :label="__('admin-panel::messages.auth_password')"
            autocomplete="current-password"
            required
        />

        <div class="ap-auth__row">
            <label class="ap-check">
                <input type="checkbox" name="remember" value="1" class="ap-check__input" @checked(old('remember'))>
                <span>{{ __('admin-panel::messages.auth_remember') }}</span>
            </label>

            <a href="{{ route('admin-panel.password.request') }}" class="ap-auth__link">{{ __('admin-panel::messages.auth_forgot_password') }}</a>
        </div>

        <x-admin-panel::button type="submit" class="ap-w-full">
            {{ __('admin-panel::messages.auth_login_button') }}
        </x-admin-panel::button>
    </form>
</x-admin-panel::auth-layout>
