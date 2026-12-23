<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Auth\Usernames;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * "My profile": name, username (when users sign in with it) and e-mail of the signed-in user.
 */
class UpdateProfileInformation extends Component
{
    use InteractsWithFeedback;
    use ResolvesProfileUser;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->name = (string) $user->name;
        $this->username = AdminPanel::signsInWithUsername() ? (string) $user->username : '';
        $this->email = (string) $user->email;
    }

    public function save(): void
    {
        $user = $this->user();

        $withUsername = AdminPanel::signsInWithUsername();
        $this->username = $withUsername ? (string) Usernames::normalize($this->username) : '';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            // A username can be changed, never taken away; without one, the e-mail signs in.
            ...($withUsername ? ['username' => Usernames::rules($user::class, $user->username !== null, $user->getKey())] : []),
            'email' => [AdminPanel::emailIsOptional() && $this->username !== '' ? 'nullable' : 'required', 'string', 'email', 'max:255', Rule::unique($user::class, 'email')->ignore($user->getKey(), $user->getKeyName())],
        ], Usernames::messages(), [
            'name' => __('admin-panel::messages.profile_name'),
            'username' => __('admin-panel::messages.auth_username'),
            'email' => __('admin-panel::messages.auth_email'),
        ]);

        if ($withUsername) {
            $validated['username'] = $this->username === '' ? null : $this->username;
            $validated['email'] = $this->email === '' ? null : $this->email;
        }

        $user->forceFill($validated)->save();

        $this->toast('success', __('admin-panel::messages.profile_saved'));
    }

    public function render(): View
    {
        return view('admin-panel::livewire.profile.information', [
            'withUsername' => AdminPanel::signsInWithUsername(),
            'emailOptional' => AdminPanel::emailIsOptional(),
            'usernameRequired' => AdminPanel::signsInWithUsername() && $this->user()->username !== null,
        ]);
    }
}
