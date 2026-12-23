<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\BooleanFilter;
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
            ...(AdminPanel::signsInWithUsername()
                ? [Column::make('username', __('admin-panel::messages.auth_username'))->searchable()->sortable()]
                : []),
            Column::make('email', __('admin-panel::messages.auth_email'))->searchable()->sortable(),
            Column::make('roles', __('admin-panel::messages.roles'))
                ->value(fn (Model $user) => $user->roles->pluck('name')->sort()->implode(', ')),
            Column::make('active', __('admin-panel::messages.user_status'))
                ->value(fn (Model $user) => AdminPanel::isActive($user))
                ->badge(['1' => 'success', '0' => 'secondary'], [
                    '1' => __('admin-panel::messages.user_status_active'),
                    '0' => __('admin-panel::messages.user_status_inactive'),
                ])
                ->sortable(),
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
            BooleanFilter::make('active', __('admin-panel::messages.user_status'))
                ->labels(__('admin-panel::messages.user_status_active_plural'), __('admin-panel::messages.user_status_inactive_plural')),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('edit', __('admin-panel::messages.edit'))
                ->icon('pencil')
                ->url(fn (Model $user) => route('admin-panel.users.edit', $user->getKey()))
                ->visible(fn (Model $user) => Gate::allows('users.update') && UserForm::canManage($user)),
            // Deactivating is the usual way out: the user and their history stay.
            Action::make('deactivate', __('admin-panel::messages.user_deactivate'))
                ->icon('user-x')
                ->confirm(
                    __('admin-panel::messages.user_deactivate_confirm'),
                    __('admin-panel::messages.user_deactivate_title'),
                    __('admin-panel::messages.user_deactivate'),
                )
                ->visible(fn (Model $user) => AdminPanel::isActive($user) && $this->canChangeStatus($user))
                ->handle(fn (Model $user) => $this->setActive($user, false)),
            Action::make('activate', __('admin-panel::messages.user_activate'))
                ->icon('user-check')
                ->visible(fn (Model $user) => ! AdminPanel::isActive($user) && $this->canChangeStatus($user))
                ->handle(fn (Model $user) => $this->setActive($user, true)),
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

    protected function canChangeStatus(Model $user): bool
    {
        return Gate::allows('users.update') && UserForm::canManage($user) && ! $user->is(AdminPanel::user());
    }

    protected function setActive(Model $user, bool $active): void
    {
        if (! $active && ($error = UserForm::deactivationError($user)) !== null) {
            $this->toast('error', $error);

            return;
        }

        $user->forceFill(['active' => $active])->save();

        $this->toast('success', __($active ? 'admin-panel::messages.user_activated' : 'admin-panel::messages.user_deactivated'));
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
