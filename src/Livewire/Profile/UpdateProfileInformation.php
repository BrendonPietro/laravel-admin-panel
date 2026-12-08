<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * "My profile": name and e-mail of the signed-in user.
 */
class UpdateProfileInformation extends Component
{
    use InteractsWithFeedback;
    use ResolvesProfileUser;

    public string $name = '';

    public string $email = '';

    public function mount(): void
    {
        $user = $this->user();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
    }

    public function save(): void
    {
        $user = $this->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($user::class, 'email')->ignore($user->getKey(), $user->getKeyName())],
        ], attributes: [
            'name' => __('admin-panel::messages.profile_name'),
            'email' => __('admin-panel::messages.auth_email'),
        ]);

        $user->forceFill($validated)->save();

        $this->toast('success', __('admin-panel::messages.profile_saved'));
    }

    public function render(): View
    {
        return view('admin-panel::livewire.profile.information');
    }
}
