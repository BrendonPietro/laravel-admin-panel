{!! $name ? __('admin-panel::messages.auth_reset_mail_greeting', ['name' => $name]) : __('admin-panel::messages.auth_reset_mail_greeting_anonymous') !!}

{!! __('admin-panel::messages.password_changed_mail_intro', ['when' => $when]) !!}

{!! __('admin-panel::messages.password_changed_mail_help') !!}

{!! config('admin-panel.brand.name') !!}
