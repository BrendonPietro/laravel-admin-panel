<div>
    <x-admin-panel::card :title="__('admin-panel::messages.two_factor_title')" :description="__('admin-panel::messages.two_factor_description')">
        <x-slot:header>
            <span @class(['ap-badge', 'ap-badge--success' => $enabled, 'ap-badge--secondary' => ! $enabled])>
                {{ $enabled ? __('admin-panel::messages.two_factor_on') : __('admin-panel::messages.two_factor_off') }}
            </span>
        </x-slot:header>

        <div class="ap-two-factor">
            @if ($required && ! $enabled)
                <div class="ap-alert ap-alert--warning" role="alert">
                    <x-admin-panel::icon name="triangle-exclamation-point" size="sm" />
                    <span>{{ __('admin-panel::messages.two_factor_required_notice') }}</span>
                </div>
            @endif

            @if ($settingUp)
                <p>{{ __('admin-panel::messages.two_factor_setup_text') }}</p>

                <div class="ap-two-factor__setup">
                    <div class="ap-two-factor__qr" role="img" aria-label="{{ __('admin-panel::messages.two_factor_qr_label') }}">
                        {!! $qrCode !!}
                    </div>

                    <div class="ap-two-factor__key">
                        <p class="ap-text-muted">{{ __('admin-panel::messages.two_factor_setup_key') }}</p>
                        <code class="ap-two-factor__secret">{{ trim(chunk_split($secret, 4, ' ')) }}</code>
                    </div>
                </div>

                <form wire:submit="confirm" class="ap-two-factor__confirm" novalidate>
                    <x-admin-panel::input
                        name="code"
                        wire:model="code"
                        :label="__('admin-panel::messages.two_factor_code')"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        required
                    />
                    <div class="ap-two-factor__actions">
                        <x-admin-panel::button type="submit" wire:target="confirm">{{ __('admin-panel::messages.two_factor_confirm') }}</x-admin-panel::button>
                        <x-admin-panel::button variant="ghost" wire:click="cancel">{{ __('admin-panel::messages.cancel') }}</x-admin-panel::button>
                    </div>
                </form>
            @elseif ($enabled)
                <p>{{ __('admin-panel::messages.two_factor_on_text') }}</p>

                @if ($recoveryCodes)
                    <div class="ap-two-factor__codes-box">
                        <h3 class="ap-two-factor__subtitle">{{ __('admin-panel::messages.two_factor_recovery_codes') }}</h3>
                        <p class="ap-text-muted">{{ __('admin-panel::messages.two_factor_recovery_codes_text') }}</p>
                        <ul class="ap-two-factor__codes">
                            @foreach ($recoveryCodes as $recoveryCode)
                                <li><code>{{ $recoveryCode }}</code></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="ap-two-factor__actions">
                    @if ($recoveryCodes)
                        <x-admin-panel::button variant="outline" wire:click="hideRecoveryCodes">{{ __('admin-panel::messages.two_factor_hide_recovery_codes') }}</x-admin-panel::button>
                        <x-admin-panel::button variant="outline" icon="refresh-cw" wire:click="askPassword('regenerateRecoveryCodes')">{{ __('admin-panel::messages.two_factor_regenerate_recovery_codes') }}</x-admin-panel::button>
                    @else
                        <x-admin-panel::button variant="outline" icon="key-round" wire:click="askPassword('showRecoveryCodes')">{{ __('admin-panel::messages.two_factor_show_recovery_codes') }}</x-admin-panel::button>
                    @endif

                    @unless ($required)
                        <x-admin-panel::button variant="danger" wire:click="askPassword('disable')">{{ __('admin-panel::messages.two_factor_disable') }}</x-admin-panel::button>
                    @endunless
                </div>
            @else
                <p>{{ __('admin-panel::messages.two_factor_off_text') }}</p>

                <div class="ap-two-factor__actions">
                    <x-admin-panel::button icon="shield-check" wire:click="enable">{{ __('admin-panel::messages.two_factor_enable') }}</x-admin-panel::button>
                </div>
            @endif
        </div>
    </x-admin-panel::card>

    <x-admin-panel::modal name="admin-panel-confirm-password" :title="__('admin-panel::messages.confirm_password_title')" :description="__('admin-panel::messages.confirm_password_text')" size="sm">
        <form wire:submit="confirmPassword" id="ap-confirm-password" novalidate>
            <x-admin-panel::input
                name="password"
                id="ap-confirm-password-input"
                type="password"
                wire:model="password"
                :label="__('admin-panel::messages.auth_password')"
                autocomplete="current-password"
                required
            />
        </form>

        <x-slot:footer>
            <x-admin-panel::button variant="ghost" x-on:click="close()">{{ __('admin-panel::messages.cancel') }}</x-admin-panel::button>
            <x-admin-panel::button type="submit" form="ap-confirm-password" wire:target="confirmPassword">{{ __('admin-panel::messages.confirm') }}</x-admin-panel::button>
        </x-slot:footer>
    </x-admin-panel::modal>
</div>
