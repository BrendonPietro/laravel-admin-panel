<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Models\AuditLog;
use Illuminate\Console\Command;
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
    protected $signature = 'admin-panel:audit-prune {--days= : Keep this many days instead of the configured retention}';

    protected $description = 'Delete audit log entries older than the retention period';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('admin-panel.audit.retention_days');

        if ($days === null || $days === '' || (int) $days <= 0) {
            $this->components->info(__('admin-panel::messages.audit_prune_off'));

            return self::SUCCESS;
        }

        $deleted = AuditLog::query()->olderThan((int) $days)->delete();

        $this->components->info(trans_choice('admin-panel::messages.audit_pruned', $deleted, ['count' => $deleted, 'days' => (int) $days]));

        return self::SUCCESS;
    }
}
