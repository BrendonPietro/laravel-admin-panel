<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class RolesTable extends TableComponent
{
    protected ?string $defaultSort = 'name';

    protected function query(): Builder
    {
        return Role::query()->withCount(['users', 'permissions']);
    }

    protected function columns(): array
    {
        return [
            Column::make('name', __('admin-panel::messages.role_name'))->searchable()->sortable(),
            Column::make('description', __('admin-panel::messages.role_description'))->searchable()->toggleable(),
            Column::make('is_super_admin', __('admin-panel::messages.super_admin'))->boolean()->sortable(),
            Column::make('permissions_count', __('admin-panel::messages.permissions'))
                ->value(fn (Role $role) => $role->is_super_admin ? __('admin-panel::messages.permissions_all') : $role->permissions_count)
                ->alignEnd(),
            Column::make('users_count', __('admin-panel::messages.users'))->number()->sortable()->alignEnd(),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('edit', __('admin-panel::messages.edit'))
                ->icon('pencil')
                ->url(fn (Role $role) => route('admin-panel.roles.edit', $role))
                ->visible(fn (Role $role) => Gate::allows('roles.update') && RoleForm::canManage($role)),
            Action::make('delete', __('admin-panel::messages.delete'))
                ->icon('trash')
                ->danger()
                ->confirm(__('admin-panel::messages.role_delete_confirm'))
                ->visible(fn (Role $role) => Gate::allows('roles.delete') && RoleForm::canManage($role))
                ->handle(fn (Role $role) => $this->deleteRole($role)),
        ];
    }

    protected function headerActions(): array
    {
        return [
            Action::make('create', __('admin-panel::messages.role_new'))
                ->icon('plus')
                ->url(fn () => route('admin-panel.roles.create'))
                ->visible(fn () => Gate::allows('roles.create')),
        ];
    }

    protected function deleteRole(Role $role): void
    {
        if (SuperAdmins::dependOn($role)) {
            $this->toast('error', __('admin-panel::messages.last_super_admin_role'));

            return;
        }

        $role->delete();

        $this->toast('success', __('admin-panel::messages.role_deleted'));
    }

    protected function label(): ?string
    {
        return __('admin-panel::messages.roles');
    }

    protected function tableKey(): string
    {
        return 'admin-panel.roles';
    }
}
