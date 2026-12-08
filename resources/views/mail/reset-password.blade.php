<x-admin-panel::mail.layout :title="__('admin-panel::messages.auth_reset_title')">
    <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#1f2937;">
        {{ $name ? __('admin-panel::messages.auth_reset_mail_greeting', ['name' => $name]) : __('admin-panel::messages.auth_reset_mail_greeting_anonymous') }}
    </h1>

    <p style="margin:0 0 24px;">{{ __('admin-panel::messages.auth_reset_mail_intro') }}</p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td style="border-radius:8px;background:#1f2937;">
                <a href="{{ $url }}" style="display:inline-block;padding:12px 24px;color:#ffffff;font-weight:600;text-decoration:none;border-radius:8px;">
                    {{ __('admin-panel::messages.auth_reset_mail_action') }}
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 8px;color:#5b6472;font-size:14px;">{{ __('admin-panel::messages.auth_reset_mail_expire', ['count' => $minutes]) }}</p>
    <p style="margin:0 0 24px;color:#5b6472;font-size:14px;">{{ __('admin-panel::messages.auth_reset_mail_ignore') }}</p>

    <p style="margin:0;padding-top:16px;border-top:1px solid #e1e4ea;color:#5b6472;font-size:13px;">
        {{ __('admin-panel::messages.auth_reset_mail_fallback') }}<br>
        <a href="{{ $url }}" style="color:#1f2937;word-break:break-all;">{{ $url }}</a>
    </p>
</x-admin-panel::mail.layout>
