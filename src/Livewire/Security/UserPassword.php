<?php

namespace BrendonPietro\AdminPanel\Livewire\Security;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Auth\Jobs\SendPasswordChangedNotice;
use BrendonPietro\AdminPanel\Auth\Jobs\SendRecoveryLink;
use BrendonPietro\AdminPanel\Auth\Recovery\RecoveryLink;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Someone else's password, on the user's page: a super admin sets a new one,
 * giving their own, or sends the recovery link. Everyone changes their own
 * password on "My profile".
 */
class UserPassword extends Component
{
    use InteractsWithFeedback;

    #[Locked]
    public int|string $userKey;

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public string $own_password = '';

    /**
     * On every request, not only when the page opens.
     */
    public function boot(): void
    {
        abort_unless(AccountSecurity::enabled() && AccountSecurity::isSuperAdmin(), 403);
    }

    public function mount(int|string $userKey): void
    {
        $this->userKey = $userKey;
        $this->user();
    }

    public function save(): void
    {
        $user = $this->user();
        $admin = AdminPanel::user();

        $this->validate([
            'new_password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'own_password' => ['required', 'string'],
        ], attributes: [
            'new_password' => __('admin-panel::messages.auth_new_password'),
            'own_password' => __('admin-panel::messages.user_password_own'),
        ]);

        $key = 'admin-panel.confirm-password|'.$admin->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->addError('own_password', trans_choice('admin-panel::messages.auth_throttle', $seconds, ['seconds' => $seconds]));

            return;
        }

        if (! Hash::check($this->own_password, $admin->getAuthPassword())) {
            RateLimiter::hit($key);
            $this->reset('own_password');
            $this->addError('own_password', __('admin-panel::messages.auth_wrong_password'));

            return;
        }

        RateLimiter::clear($key);

        app(AccountSecurity::class)->changing(
            AccountSecurity::VIA_ADMIN,
            fn () => $user->forceFill(['password' => Hash::make($this->new_password)])->save(),
        );
        AccountSecurity::dispatch(new SendPasswordChangedNotice($user));

        $this->reset('new_password', 'new_password_confirmation', 'own_password');
        $this->toast('success', __('admin-panel::messages.user_password_saved'));
    }

    public function sendLink(): void
    {
        $user = $this->user();

        if (! $this->canReceiveLink($user)) {
            $this->toast('error', __('admin-panel::messages.user_password_no_link'));

            return;
        }

        if (RecoveryLink::broker()->getRepository()->recentlyCreatedToken($user)
            || ! RateLimiter::attempt('admin-panel.recovery-sent|'.$user->getKey(), 1, fn () => true, 60)) {
            $this->toast('warning', __('admin-panel::messages.user_password_link_wait'));

            return;
        }

        AccountSecurity::dispatch(SendRecoveryLink::sentBy(AdminPanel::user(), $user, request()));
        $this->toast('success', __('admin-panel::messages.user_password_link_sent'));
    }

    protected function canReceiveLink(Model $user): bool
    {
        return (string) $user->email !== '' && AdminPanel::isActive($user);
    }

    protected function user(): Model
    {
        $user = Role::userModel()::query()->findOrFail($this->userKey);
        abort_if($user->is(AdminPanel::user()), 403);

        return $user;
    }

    public function render(): View
    {
        $user = $this->user();

        return view('admin-panel::livewire.security.user-password', [
            'login' => AdminPanel::loginName($user),
            'canReceiveLink' => $this->canReceiveLink($user),
        ]);
    }
}
