<x-admin-panel::mail.layout :title="__('admin-panel::messages.password_changed_mail_title')">
    <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#1f2937;">
        {{ $name ? __('admin-panel::messages.auth_reset_mail_greeting', ['name' => $name]) : __('admin-panel::messages.auth_reset_mail_greeting_anonymous') }}
    </h1>
    <p style="margin:0 0 16px;">{{ __('admin-panel::messages.password_changed_mail_intro', ['when' => $when]) }}</p>
    <p style="margin:0;color:#5b6472;font-size:14px;">{{ __('admin-panel::messages.password_changed_mail_help') }}</p>
</x-admin-panel::mail.layout>
