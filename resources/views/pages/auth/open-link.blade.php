{{-- The link of the e-mail has its token after the "#", which browsers keep to
     themselves: it is in no server log and no Referer. This page takes it out of
     the address and sends it on. --}}
<x-admin-panel::auth-layout :title="__('admin-panel::messages.auth_reset_title')">
    <form method="POST" action="{{ route('admin-panel.password.open') }}" id="ap-open-link" class="ap-auth__form">
        @csrf
        <input type="hidden" name="link" autocomplete="off">
        <noscript><p class="ap-auth__description">{{ __('admin-panel::messages.recovery_needs_javascript') }}</p></noscript>
    </form>

    <script>
        (() => {
            const form = document.getElementById('ap-open-link');

            form.elements.link.value = window.location.hash.slice(1);
            window.history.replaceState(null, '', window.location.pathname);
            form.submit();
        })();
    </script>
</x-admin-panel::auth-layout>
