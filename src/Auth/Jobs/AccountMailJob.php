<?php

namespace BrendonPietro\AdminPanel\Auth\Jobs;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Auth\Recovery\MailFailure;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Throwable;

/**
 * An e-mail about someone's password. Encrypted in the queue, and it handles its
 * own failures: an exception left to the queue would be written to failed_jobs.
 *
 * @internal
 */
abstract class AccountMailJob implements ShouldBeEncrypted, ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** Seconds before the second and the third try. */
    protected const RETRY_AFTER = [60, 300];

    public string $language;

    /**
     * Sends in the language of who asked. Returns why it failed for good, or null
     * when it will be tried again, or true when it was sent.
     */
    protected function deliver(Closure $send, ?Closure $afterFailure = null): string|bool|null
    {
        $language = app()->getLocale();
        app()->setLocale($this->language);

        try {
            MailFailure::ensureMailLeavesTheServer();
            $send();

            return true;
        } catch (Throwable $exception) {
            $reason = MailFailure::report($exception);

            if ($afterFailure !== null) {
                $afterFailure();
            }

            if ($this->job !== null && ! $this->job instanceof SyncJob && $this->attempts() < $this->tries) {
                $this->release(self::RETRY_AFTER[$this->attempts() - 1] ?? 300);

                return null;
            }

            return $reason;
        } finally {
            app()->setLocale($language);
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    protected function audit(string $event, ?Model $user, array $properties = []): void
    {
        app(Auditor::class)->record($event, $user, properties: $properties);
    }
}
