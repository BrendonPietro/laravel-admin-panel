<?php

namespace BrendonPietro\AdminPanel\Audit;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Who changed a record since a point of the audit log, and when: what a
 * screen says when it refuses to save over that change.
 *
 *     $entry = RecordChange::mark();           // before reading the record
 *     …
 *     $change = RecordChange::since($entry, $product);
 *     $change->sentence();                     // "Ada changed it today at 14:32."
 */
final class RecordChange
{
    private function __construct(public readonly ?AuditLog $log) {}

    /**
     * The last entry there is now; later ones are what happened from here on.
     */
    public static function mark(): int
    {
        return (int) AuditLog::query()->max('id');
    }

    /**
     * The last change after $mark: the latest one by someone else, or else the
     * user's own (another tab or device). A record without a model of its own
     * is named by type and, if the type holds several, by its audit label.
     */
    public static function since(int $mark, Model|string $record, ?string $label = null): self
    {
        $type = $record instanceof Model ? $record->getMorphClass() : $record;
        $key = $record instanceof Model ? $record->getKey() : null;

        $entries = AuditLog::query()
            ->where('id', '>', $mark)
            ->where('auditable_type', $type)
            ->when($key !== null, fn ($query) => $query->where('auditable_id', (string) $key))
            ->when($label !== null, fn ($query) => $query->where('auditable_label', $label))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $me = self::currentUser();

        return new self($entries->first(fn (AuditLog $log) => $me === null || $log->user_id !== $me) ?? $entries->first());
    }

    /**
     * The one to report among the changes of several records: one by someone
     * else before the user's own, and then the latest.
     *
     * @param  non-empty-list<self>  $changes
     */
    public static function latestOf(array $changes): self
    {
        $me = self::currentUser();
        $found = collect($changes)
            ->filter(fn (self $change) => $change->log !== null)
            ->sortByDesc(fn (self $change) => $change->log->id);

        return $found->first(fn (self $change) => $me === null || $change->log->user_id !== $me) ?? $found->first() ?? $changes[0];
    }

    /**
     * "Ada Lovelace changed it today at 14:32.", or that someone did and
     * nothing says who (a command, or the audit log turned off).
     */
    public function sentence(): string
    {
        if ($this->log === null) {
            return (string) __('admin-panel::messages.stale_unknown');
        }

        $deleted = $this->log->event === 'deleted';
        $who = match (true) {
            $this->log->actor_type !== AuditLog::ACTOR_USER => (string) __('admin-panel::messages.audit_actor_system'),
            $this->log->user_id === self::currentUser() => null,
            default => $this->log->user_name ?? '#'.$this->log->user_id,
        };

        $key = 'admin-panel::messages.stale_'.($deleted ? 'deleted' : 'changed').($who === null ? '_by_you' : '_by');

        return (string) __($key, ['name' => $who, 'when' => $this->when()]);
    }

    /**
     * "today at 14:32" or "on 22/12/2026 at 09:05".
     */
    private function when(): string
    {
        $at = $this->log->created_at;
        $time = $at->format('H:i');

        return (string) ($at->isToday()
            ? __('admin-panel::messages.stale_today', ['time' => $time])
            : __('admin-panel::messages.stale_on', ['date' => $at->isoFormat('L'), 'time' => $time]));
    }

    private static function currentUser(): ?string
    {
        $id = AdminPanel::user()?->getAuthIdentifier();

        return $id === null ? null : (string) $id;
    }
}
