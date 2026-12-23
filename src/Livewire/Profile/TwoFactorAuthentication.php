<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;
use Livewire\Component;

/**
 * "My profile": two-factor authentication (TOTP) with recovery codes.
 *
 * Turning it on shows a QR code and asks for a code from the app; turning it
 * off and showing or replacing the recovery codes ask for the password.
 */
class TwoFactorAuthentication extends Component
{
    use InteractsWithFeedback;
    use ResolvesProfileUser;

    /** Actions that run once the password is confirmed. */
    protected const PASSWORD_ACTIONS = ['disable', 'showRecoveryCodes', 'regenerateRecoveryCodes'];

    public string $code = '';

    public string $password = '';

    public ?string $pendingAction = null;

    public bool $showingRecoveryCodes = false;

    public function enable(): void
    {
        $user = $this->user();

        if (AdminPanel::hasTwoFactor($user)) {
            return;
        }

        app(EnableTwoFactorAuthentication::class)($user, true);

        $this->reset('code');
        $this->resetErrorBag();
    }

    public function confirm(): void
    {
        $user = $this->user();

        $this->validate(
            ['code' => ['required', 'string']],
            attributes: ['code' => __('admin-panel::messages.two_factor_code')],
        );

        try {
            app(ConfirmTwoFactorAuthentication::class)($user, preg_replace('/\s+/', '', $this->code));
        } catch (ValidationException) {
            $this->addError('code', __('admin-panel::messages.auth_two_factor_invalid_code'));

            return;
        }

        $this->reset('code');
        $this->showingRecoveryCodes = true;
        $this->toast('success', __('admin-panel::messages.two_factor_enabled'));
    }

    public function cancel(): void
    {
        $user = $this->user();

        if (! AdminPanel::hasTwoFactor($user)) {
            app(DisableTwoFactorAuthentication::class)($user);
        }

        $this->reset('code');
        $this->resetErrorBag();
    }

    /**
     * Asks for the password before one of PASSWORD_ACTIONS.
     */
    public function askPassword(string $action): void
    {
        abort_unless(in_array($action, self::PASSWORD_ACTIONS, true), 404);

        $this->pendingAction = $action;
        $this->reset('password');
        $this->resetErrorBag('password');
        $this->openModal('admin-panel-confirm-password');
    }

    public function confirmPassword(): void
    {
        $user = $this->user();
        $action = $this->pendingAction;

        abort_unless(in_array($action, self::PASSWORD_ACTIONS, true), 404);

        $this->resetErrorBag('password');

        $key = 'admin-panel.confirm-password|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->addError('password', trans_choice('admin-panel::messages.auth_throttle', $seconds, ['seconds' => $seconds]));

            return;
        }

        if ($this->password === '' || ! Hash::check($this->password, $user->getAuthPassword())) {
            RateLimiter::hit($key);
            $this->addError('password', __('admin-panel::messages.auth_wrong_password'));

            return;
        }

        RateLimiter::clear($key);
        $this->reset('password', 'pendingAction');
        $this->closeModal('admin-panel-confirm-password');

        $this->{$action}($user);
    }

    public function hideRecoveryCodes(): void
    {
        $this->showingRecoveryCodes = false;
    }

    protected function disable(mixed $user): void
    {
        abort_if(AdminPanel::twoFactorRequired(), 403);

        app(DisableTwoFactorAuthentication::class)($user);

        $this->showingRecoveryCodes = false;
        $this->toast('success', __('admin-panel::messages.two_factor_disabled'));
    }

    protected function showRecoveryCodes(mixed $user): void
    {
        $this->showingRecoveryCodes = true;
    }

    protected function regenerateRecoveryCodes(mixed $user): void
    {
        app(GenerateNewRecoveryCodes::class)($user);

        $this->showingRecoveryCodes = true;
        $this->toast('success', __('admin-panel::messages.two_factor_recovery_codes_regenerated'));
    }

    public function render(): View
    {
        $user = $this->user();
        $enabled = AdminPanel::hasTwoFactor($user);
        $settingUp = ! $enabled && $user->two_factor_secret !== null;

        return view('admin-panel::livewire.profile.two-factor', [
            'enabled' => $enabled,
            'settingUp' => $settingUp,
            'required' => AdminPanel::twoFactorRequired(),
            'qrCode' => $settingUp ? $this->qrCode($user) : null,
            'secret' => $settingUp ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $enabled && $this->showingRecoveryCodes ? $user->recoveryCodes() : [],
        ]);
    }

    /**
     * The QR code names the account by what the user signs in with.
     */
    protected function qrCode(Model $user): string
    {
        if (AdminPanel::signsInWithUsername() && $user->username === null) {
            $user = (clone $user)->setAttribute('username', $user->email);
        }

        return $user->twoFactorQrCodeSvg();
    }
}
