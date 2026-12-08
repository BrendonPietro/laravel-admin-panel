{!! $name ? __('admin-panel::messages.auth_reset_mail_greeting', ['name' => $name]) : __('admin-panel::messages.auth_reset_mail_greeting_anonymous') !!}

{!! __('admin-panel::messages.auth_reset_mail_intro') !!}

{!! $url !!}

{!! __('admin-panel::messages.auth_reset_mail_expire', ['count' => $minutes]) !!}
{!! __('admin-panel::messages.auth_reset_mail_ignore') !!}

{!! config('admin-panel.brand.name') !!}
