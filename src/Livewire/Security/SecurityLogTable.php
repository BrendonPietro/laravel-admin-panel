<?php

namespace BrendonPietro\AdminPanel\Livewire\Security;

use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Livewire\Audit\AuditLogsTable;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Access → Sign-ins and passwords: the security events of the audit log, for super admins only.
 */
class SecurityLogTable extends AuditLogsTable
{
    private const UNKNOWN = 'unknown';

    public function boot(): void
    {
        abort_unless(AccountSecurity::enabled() && AccountSecurity::isSuperAdmin(), 403);
    }

    protected function query(): Builder
    {
        return AuditLog::query()->whereIn('event', AccountSecurity::EVENTS);
    }

    protected function columns(): array
    {
        $present = app(AuditPresenter::class);

        return [
            Column::make('created_at', __('admin-panel::messages.audit_when'))->dateTime()->sortable()->toggleable(false),
            Column::make('person', __('admin-panel::messages.security_person'))
                // Without an account there is no name, and what was typed is not shown.
                ->value(fn (AuditLog $log) => $log->auditable_id === null
                    ? __('admin-panel::messages.security_unknown_account')
                    : ($log->auditable_label ?? '#'.$log->auditable_id))
                ->searchable(fn (Builder $query, string $term) => $query->where(fn (Builder $query) => $query
                    ->whereNotNull('auditable_id')
                    ->whereLike('auditable_label', '%'.$term.'%'))),
            Column::make('event', __('admin-panel::messages.audit_event'))
                ->value(fn (AuditLog $log) => $present->event($log))
                ->badge(fn (string $label, AuditLog $log) => $this->eventColor($log->event)),
            Column::make('detail', __('admin-panel::messages.audit_properties'))->value(fn (AuditLog $log) => $present->securityDetail($log)),
            Column::make('actor', __('admin-panel::messages.security_by'))->value(fn (AuditLog $log) => $present->actor($log)),
            Column::make('ip_address', __('admin-panel::messages.security_origin'))->toggleable(),
        ];
    }

    protected function filters(): array
    {
        $present = app(AuditPresenter::class);

        // Who is there now and who was deleted but is still in the log.
        $people = AuditLog::query()->whereIn('event', AccountSecurity::EVENTS)->whereNotNull('auditable_id')
            ->select(['auditable_id', 'auditable_label'])->distinct()->pluck('auditable_label', 'auditable_id')
            ->map(fn (?string $label, int|string $id) => $label ?? '#'.$id)
            ->replace(Role::userModel()::query()->get()->mapWithKeys(fn ($user) => [$user->getKey() => (string) $user->name]))
            ->sort()
            ->all();

        return [
            SelectFilter::make('person', __('admin-panel::messages.security_person'))
                ->options($people + [self::UNKNOWN => __('admin-panel::messages.security_unknown_account')])
                ->query(fn (Builder $query, string $person) => $person === self::UNKNOWN
                    ? $query->whereNull('auditable_id')
                    : $query->where(fn (Builder $query) => $query->where('auditable_id', $person)->orWhere('user_id', $person))),
            SelectFilter::make('event', __('admin-panel::messages.audit_event'))->options(
                collect(AccountSecurity::EVENTS)
                    ->mapWithKeys(fn (string $event) => [$event => $present->event(new AuditLog(['event' => $event]))])
                    ->all(),
            ),
            DateRangeFilter::make('created_at', __('admin-panel::messages.audit_period')),
        ];
    }

    protected function label(): ?string
    {
        return __('admin-panel::messages.security');
    }

    protected function emptyStateTitle(): string
    {
        return __('admin-panel::messages.security_empty');
    }

    protected function tableKey(): string
    {
        return 'admin-panel.security';
    }
}
