<?php

namespace BrendonPietro\AdminPanel\Livewire\Audit;

use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;

/**
 * Access → Audit: every audit log entry, newest first, filtered by user,
 * record type, event and period.
 */
class AuditLogsTable extends TableComponent
{
    protected ?string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected function query(): Builder
    {
        // In the "account security" mode these are for super admins, who also have a screen of their own.
        return AuditLog::query()->when(
            AccountSecurity::enabled() && ! AccountSecurity::isSuperAdmin(),
            fn (Builder $query) => $query->whereNotIn('event', AccountSecurity::EVENTS),
        );
    }

    protected function columns(): array
    {
        $present = app(AuditPresenter::class);

        return [
            Column::make('created_at', __('admin-panel::messages.audit_when'))->dateTime()->sortable()->toggleable(false),
            Column::make('actor', __('admin-panel::messages.audit_who'))
                ->value(fn (AuditLog $log) => $present->actor($log))
                ->searchable(fn (Builder $query, string $term) => $query->whereLike('user_name', '%'.$term.'%')),
            Column::make('event', __('admin-panel::messages.audit_event'))
                ->value(fn (AuditLog $log) => $present->event($log))
                ->badge(fn (string $label, AuditLog $log) => $this->eventColor($log->event)),
            Column::make('subject', __('admin-panel::messages.audit_record'))
                ->value(fn (AuditLog $log) => $present->subject($log))
                ->searchable(fn (Builder $query, string $term) => $query->whereLike('auditable_label', '%'.$term.'%')),
            Column::make('ip_address', __('admin-panel::messages.audit_ip'))->toggleable()->hiddenByDefault(),
        ];
    }

    protected function filters(): array
    {
        $present = app(AuditPresenter::class);

        $actors = [
            AuditLog::ACTOR_SYSTEM => __('admin-panel::messages.audit_actor_system'),
            AuditLog::ACTOR_GUEST => __('admin-panel::messages.audit_actor_guest'),
        ];

        $this->query()->whereNotNull('user_id')->select(['user_id', 'user_name'])->distinct()->orderBy('user_name')->get()
            ->each(function (AuditLog $log) use (&$actors) {
                $actors['user:'.$log->user_id] = $log->user_name ?? '#'.$log->user_id;
            });

        $types = $this->query()->whereNotNull('auditable_type')->distinct()->pluck('auditable_type')
            ->mapWithKeys(fn (string $type) => [$type => $present->typeLabelFor($type)])
            ->sort()
            ->all();

        $events = $this->query()->distinct()->pluck('event')
            ->mapWithKeys(fn (string $event) => [$event => $present->event(new AuditLog(['event' => $event]))])
            ->sort()
            ->all();

        return [
            SelectFilter::make('actor', __('admin-panel::messages.audit_who'))
                ->options($actors)
                ->query(fn (Builder $query, string $actor) => str_starts_with($actor, 'user:')
                    ? $query->where('user_id', substr($actor, 5))
                    : $query->where('actor_type', $actor)->whereNull('user_id')),
            SelectFilter::make('type', __('admin-panel::messages.audit_type'))->column('auditable_type')->options($types),
            SelectFilter::make('event', __('admin-panel::messages.audit_event'))->options($events),
            DateRangeFilter::make('created_at', __('admin-panel::messages.audit_period')),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('show', __('admin-panel::messages.audit_details'))
                ->icon('eye')
                ->url(fn (AuditLog $log) => route('admin-panel.audit.show', $log)),
        ];
    }

    protected function eventColor(string $event): string
    {
        return match ($event) {
            'created', 'restored', 'login', 'user_activated', 'two_factor_enabled', 'recovery_sent' => 'success',
            'deleted', 'login_failed', 'user_deactivated', 'two_factor_disabled', 'login_locked', 'recovery_failed', 'recovery_link_invalid', 'password_notice_failed' => 'danger',
            'updated', 'settings_updated', 'password_changed', 'two_factor_recovery_codes_generated', 'recovery_requested' => 'info',
            default => 'secondary',
        };
    }

    protected function label(): ?string
    {
        return __('admin-panel::messages.audit');
    }

    protected function emptyStateTitle(): string
    {
        return __('admin-panel::messages.audit_empty');
    }

    protected function tableKey(): string
    {
        return 'admin-panel.audit';
    }
}
