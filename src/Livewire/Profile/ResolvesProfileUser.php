<?php

namespace BrendonPietro\AdminPanel\Livewire\Profile;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Database\Eloquent\Model;

/**
 * @internal Shared by the profile components.
 */
trait ResolvesProfileUser
{
    protected function user(): Model
    {
        $user = AdminPanel::user();

        abort_unless($user instanceof Model, 403);

        return $user;
    }
}
