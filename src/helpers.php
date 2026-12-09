<?php

use BrendonPietro\AdminPanel\Settings\SettingsRepository;

if (! function_exists('settings')) {
    /**
     * Reads a setting with its declared type, or returns the settings
     * repository when called without a key.
     *
     *     settings('store.whatsapp');
     *     settings()->set('store.whatsapp', '…');
     */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $settings = app(SettingsRepository::class);

        return $key === null ? $settings : $settings->get($key, $default);
    }
}
