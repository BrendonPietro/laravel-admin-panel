<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class UsersTable extends TableComponent
{
    protected ?string $defaultSort = 'name';

    protected function query(): Builder
    {
        return Role::userModel()::query()->with('roles');
    }

    protected function columns(): array
    {
        return [
            Column::make('name', __('admin-panel::messages.profile_name'))->searchable()->sortable(),
            Column::make('email', __('admin-panel::messages.auth_email'))->searchable()->sortable(),
            Column::make('roles', __('admin-panel::messages.roles'))
                ->value(fn (Model $user) => $user->roles->pluck('name')->sort()->implode(', ')),
            Column::make('two_factor', __('admin-panel::messages.two_factor_short'))
                ->value(fn (Model $user) => AdminPanel::hasTwoFactor($user))
                ->boolean()
                ->toggleable(),
            Column::make('created_at', __('admin-panel::messages.created_at'))->date()->sortable()->toggleable()->hiddenByDefault(),
        ];
    }

    protected function filters(): array
    {
        return [
            SelectFilter::make('role', __('admin-panel::messages.role'))
                ->options(Role::query()->orderBy('name')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, mixed $role) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey($role))),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('edit', __('admin-panel::messages.edit'))
                ->icon('pencil')
                ->url(fn (Model $user) => route('admin-panel.users.edit', $user->getKey()))
                ->visible(fn (Model $user) => Gate::allows('users.update') && UserForm::canManage($user)),
            Action::make('delete', __('admin-panel::messages.delete'))
                ->icon('trash')
                ->danger()
                ->confirm(__('admin-panel::messages.user_delete_confirm'))
                ->visible(fn (Model $user) => Gate::allows('users.delete') && UserForm::canManage($user) && ! $user->is(AdminPanel::user()))
                ->handle(fn (Model $user) => $this->deleteUser($user)),
        ];
    }

    protected function headerActions(): array
    {
        return [
            Action::make('create', __('admin-panel::messages.user_new'))
                ->icon('plus')
                ->url(fn () => route('admin-panel.users.create'))
                ->visible(fn () => Gate::allows('users.create')),
        ];
    }

    protected function deleteUser(Model $user): void
    {
        if ($user->isSuperAdmin() && SuperAdmins::isLast($user->getKey())) {
            $this->toast('error', __('admin-panel::messages.last_super_admin'));

            return;
        }

        $user->delete();

        $this->toast('success', __('admin-panel::messages.user_deleted'));
    }

    protected function label(): ?string
    {
        return __('admin-panel::messages.users');
    }

    protected function tableKey(): string
    {
        return 'admin-panel.users';
    }
}
