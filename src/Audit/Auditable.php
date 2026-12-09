<?php

namespace BrendonPietro\AdminPanel\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Writes the model's changes to the audit log: created, updated (only the
 * fields that changed, before and after), deleted and, with soft deletes,
 * restored.
 *
 * Never logged: the fields in admin-panel.audit.exclude (passwords, tokens,
 * two-factor secrets, timestamps), the model's $hidden attributes and the
 * ones it lists in $auditExclude:
 *
 *     protected array $auditExclude = ['internal_notes'];
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            $model->auditModelEvent('created');
        });

        static::updated(function (Model $model) {
            $model->auditModelEvent('updated');
        });

        static::deleted(function (Model $model) {
            $model->auditModelEvent('deleted');
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model) {
                $model->auditModelEvent('restored');
            });
        }
    }

    /**
     * Attributes that never go to the audit log.
     *
     * @return list<string>
     */
    public function auditExcluded(): array
    {
        return array_values(array_unique([
            ...(array) config('admin-panel.audit.exclude', []),
            ...$this->getHidden(),
            ...(property_exists($this, 'auditExclude') ? (array) $this->auditExclude : []),
            // Attributes with their own audit events (e.g. a user's status).
            ...(method_exists($this, 'auditEventAttributes') ? $this->auditEventAttributes() : []),
        ]));
    }

    protected function auditModelEvent(string $event): void
    {
        $auditor = app(Auditor::class);

        if (! $auditor->enabled()) {
            return;
        }

        // The key is already in the entry (auditable_id).
        $excluded = [...$this->auditExcluded(), $this->getKeyName()];
        $keep = fn (array $keys) => array_values(array_diff($keys, $excluded));

        [$old, $new] = match ($event) {
            'created' => [[], $this->auditValues($keep(array_keys($this->getAttributes())), fn ($key) => $this->getAttribute($key))],
            'updated' => [
                $this->auditValues($changed = $keep(array_keys($this->getChanges())), fn ($key) => $this->getOriginal($key)),
                $this->auditValues($changed, fn ($key) => $this->getAttribute($key)),
            ],
            'deleted' => [$this->auditValues($keep(array_keys($this->getAttributes())), fn ($key) => $this->getAttribute($key)), []],
            default => [[], []],
        };

        if ($event === 'updated' && $new === []) {
            return;
        }

        $auditor->record($event, $this, $old, $new);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function auditValues(array $keys, callable $value): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $value($key);
        }

        return $values;
    }
}
