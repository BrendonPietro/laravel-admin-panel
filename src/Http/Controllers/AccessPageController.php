<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Contracts\View\View;

/**
 * Pages of the users and roles screens; the work happens in their Livewire components.
 */
class AccessPageController
{
    public function users(): View
    {
        return view('admin-panel::pages.access.users');
    }

    public function createUser(): View
    {
        return view('admin-panel::pages.access.user-form', ['userKey' => null]);
    }

    public function editUser(string $user): View
    {
        $model = Role::userModel();

        return view('admin-panel::pages.access.user-form', ['userKey' => $model::query()->findOrFail($user)->getKey()]);
    }

    public function roles(): View
    {
        return view('admin-panel::pages.access.roles');
    }

    public function createRole(): View
    {
        return view('admin-panel::pages.access.role-form', ['roleId' => null]);
    }

    public function editRole(Role $role): View
    {
        return view('admin-panel::pages.access.role-form', ['roleId' => $role->id]);
    }
}
