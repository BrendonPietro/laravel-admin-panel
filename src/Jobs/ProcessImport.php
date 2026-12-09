<?php

namespace BrendonPietro\AdminPanel\Jobs;

use BrendonPietro\AdminPanel\Imports\ImportProcessor;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;

/**
 * Analyzes or imports a large spreadsheet in the queue, as the user who sent
 * it (so the records it saves are logged as theirs).
 */
class ProcessImport implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * @param  string  $phase  analyze or import
     */
    public function __construct(public Import $import, public string $phase, public ?string $mode = null)
    {
        $this->onConnection(config('admin-panel.imports.queue_connection'));
        $this->onQueue(config('admin-panel.imports.queue'));
    }

    public function handle(): void
    {
        $guard = Auth::guard(config('admin-panel.auth.guard'));
        $user = $this->import->user_id !== null ? Role::userModel()::query()->find($this->import->user_id) : null;

        if ($user !== null) {
            $guard->setUser($user);
        }

        try {
            $processor = ImportProcessor::for($this->import);
            $this->phase === 'analyze' ? $processor->analyze() : $processor->import((string) $this->mode);
        } finally {
            if ($user !== null && method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
    }
}
