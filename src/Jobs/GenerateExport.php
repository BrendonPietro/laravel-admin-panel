<?php

namespace BrendonPietro\AdminPanel\Jobs;

use BrendonPietro\AdminPanel\Models\Export;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Writes a large table export in the queue: rebuilds the table with the
 * state it had (search, filters, sort, visible columns) as the user who
 * asked for it, and keeps the file for download.
 */
class GenerateExport implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * @param  class-string<TableComponent>  $table
     * @param  array<string, mixed>  $state  the table's public properties
     */
    public function __construct(public Export $export, public string $table, public array $state)
    {
        $this->onConnection(config('admin-panel.exports.queue_connection'));
        $this->onQueue(config('admin-panel.exports.queue'));
    }

    public function handle(): void
    {
        $guard = Auth::guard(config('admin-panel.auth.guard'));
        $user = $this->export->user_id !== null ? Role::userModel()::query()->find($this->export->user_id) : null;

        if ($user !== null) {
            $guard->setUser($user);
        }

        $this->export->forceFill(['status' => Export::PROCESSING])->save();

        try {
            $table = app($this->table);

            foreach ($this->state as $property => $value) {
                if (property_exists($table, $property)) {
                    $table->{$property} = $value;
                }
            }

            // Protected on the table, so the browser cannot call it.
            (fn (Export $export) => $this->generateQueuedExport($export))->call($table, $this->export);
        } catch (Throwable $exception) {
            $this->export->forceFill([
                'status' => Export::FAILED,
                'message' => (string) __('admin-panel::messages.export_failed'),
                'finished_at' => now(),
            ])->save();

            throw $exception;
        } finally {
            if ($user !== null && method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
    }
}
