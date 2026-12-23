<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Deletes audit log entries older than admin-panel.audit.retention_days.
 * Schedule it in routes/console.php:
 *
 *     Schedule::command('admin-panel:audit-prune')->daily();
 */
#[AsCommand(name: 'admin-panel:audit-prune')]
class PruneAuditLogCommand extends Command
{
    protected $signature = 'admin-panel:audit-prune
        {--days= : Keep this many days instead of the configured retention}
        {--security : Only the sign-ins and passwords, by their own retention}';

    protected $description = 'Delete audit log entries older than the retention period';

    public function handle(): int
    {
        if ($this->option('security')) {
            return $this->prune(AuditLog::query()->whereIn('event', AccountSecurity::EVENTS), $this->option('days') ?? config('admin-panel.account_security.retention_days'));
        }

        if (AccountSecurity::enabled() && $this->option('days') === null && (int) config('admin-panel.account_security.retention_days') > 0) {
            $this->prune(AuditLog::query()->whereIn('event', AccountSecurity::EVENTS), config('admin-panel.account_security.retention_days'));
        }

        return $this->prune(AuditLog::query(), $this->option('days') ?? config('admin-panel.audit.retention_days'));
    }

    /**
     * @param  Builder<AuditLog>  $entries
     */
    protected function prune(Builder $entries, mixed $days): int
    {
        if ($days === null || $days === '' || (int) $days <= 0) {
            $this->components->info(__('admin-panel::messages.audit_prune_off'));

            return self::SUCCESS;
        }

        $deleted = $entries->olderThan((int) $days)->delete();

        $this->components->info(trans_choice('admin-panel::messages.audit_pruned', $deleted, ['count' => $deleted, 'days' => (int) $days]));

        return self::SUCCESS;
    }
}
