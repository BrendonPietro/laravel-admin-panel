<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/**
 * "My profile": password change, asking for the current password.
 */
class UpdatePassword extends Component
{
    use InteractsWithFeedback;
    use ResolvesProfileUser;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(): void
    {
        $user = $this->user();

        $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], attributes: [
            'current_password' => __('admin-panel::messages.profile_current_password'),
            'password' => __('admin-panel::messages.profile_new_password'),
        ]);

        if (! Hash::check($this->current_password, $user->getAuthPassword())) {
            $this->addError('current_password', __('admin-panel::messages.auth_wrong_password'));

            return;
        }

        $user->forceFill(['password' => Hash::make($this->password)])->save();

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->toast('success', __('admin-panel::messages.profile_password_saved'));
    }

    public function render(): View
    {
        return view('admin-panel::livewire.profile.password');
    }
}
