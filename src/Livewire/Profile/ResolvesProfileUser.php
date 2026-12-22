<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Database\Eloquent\Model;

/**
 * @internal Shared by the profile components.
 */
trait ResolvesProfileUser
{
    /**
     * On every request of the component: a locked profile takes no action.
     */
    public function bootResolvesProfileUser(): void
    {
        abort_if(AdminPanel::user() !== null && ! AdminPanel::canEditProfile(), 403);
    }

    protected function user(): Model
    {
        $user = AdminPanel::user();

        abort_unless($user instanceof Model, 403);

        return $user;
    }
}
