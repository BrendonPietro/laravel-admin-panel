<?php

namespace BrendonPietro\AdminPanel\Audit;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use Closure;
use Illuminate\Support\Str;

/**
 * Readable texts for audit log entries: event, who, which record, and the
 * changes field by field with the app's labels and formats.
 */
class AuditPresenter
{
    public function __construct(protected AuditRegistry $registry, protected SettingsRegistry $settings) {}

    public function event(AuditLog $log): string
    {
        return $this->registry->eventLabel($log->event);
    }

    public function actor(AuditLog $log): string
    {
        return match ($log->actor_type) {
            AuditLog::ACTOR_USER => $log->user_name ?? '#'.$log->user_id,
            AuditLog::ACTOR_GUEST => (string) __('admin-panel::messages.audit_actor_guest'),
            default => (string) __('admin-panel::messages.audit_actor_system'),
        };
    }

    public function type(AuditLog $log): string
    {
        return $this->typeLabelFor($log->auditable_type);
    }

    public function typeLabelFor(?string $type): string
    {
        return $this->registry->typeLabel($type);
    }

    /**
     * The record: its saved title, or its type and key.
     */
    public function subject(AuditLog $log): string
    {
        if ($this->hidesLogin($log) && $log->auditable_id === null) {
            return '';
        }

        $title = $log->auditable_label ?? ($log->auditable_id !== null ? '#'.$log->auditable_id : '');
        $type = $this->type($log);

        return trim($type !== '' && $title !== '' ? $type.' · '.$title : $type.$title);
    }

    /**
     * @return list<array{field: string, label: string, before: ?string, after: ?string, list: bool, added: list<string>, removed: list<string>}>
     */
    public function changes(AuditLog $log): array
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        $rows = [];

        foreach ($this->orderFields($log, array_unique([...array_keys($old), ...array_keys($new)])) as $field) {
            $field = (string) $field;
            $before = $old[$field] ?? null;
            $after = $new[$field] ?? null;
            $list = $this->isList($before) && $this->isList($after);

            $rows[] = [
                'field' => $field,
                'label' => $this->fieldLabel($log, $field),
                'before' => array_key_exists($field, $old) ? $this->format($log, $field, $before) : null,
                'after' => array_key_exists($field, $new) ? $this->format($log, $field, $after) : null,
                'list' => $list,
                'added' => $list ? $this->formatItems($log, $field, array_diff((array) $after, (array) $before)) : [],
                'removed' => $list ? $this->formatItems($log, $field, array_diff((array) $before, (array) $after)) : [],
            ];
        }

        return $rows;
    }

    /**
     * What was typed to sign in may be a password: entries from before the "account
     * security" mode have it, and it is not shown.
     */
    protected function hidesLogin(AuditLog $log): bool
    {
        return $log->event === 'login_failed' && AccountSecurity::enabled();
    }

    /**
     * How or why, in one line (the "Sign-ins and passwords" screen).
     */
    public function securityDetail(AuditLog $log): string
    {
        $known = array_flip(['reason', 'via', 'outcome']);

        return implode(' · ', array_column($this->properties(new AuditLog([
            'auditable_type' => $log->auditable_type,
            'properties' => array_intersect_key($log->properties ?? [], $known),
        ])), 'value'));
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function properties(AuditLog $log): array
    {
        $rows = [];

        foreach ($log->properties ?? [] as $key => $value) {
            $key = (string) $key;

            if (in_array($key, ['email', 'username'], true) && $this->hidesLogin($log)) {
                continue;
            }

            $labelKey = 'admin-panel::messages.audit_property_'.$key;
            $reasonKey = 'admin-panel::messages.audit_'.$key.'_'.(is_scalar($value) ? $value : '');

            $rows[] = [
                'label' => __($labelKey) !== $labelKey ? (string) __($labelKey) : $this->fieldLabel($log, $key),
                'value' => in_array($key, ['reason', 'via', 'outcome'], true) && __($reasonKey) !== $reasonKey ? (string) __($reasonKey) : $this->format($log, $key, $value),
            ];
        }

        return $rows;
    }

    /**
     * Settings in the order they are declared; model fields declared for the
     * audit screens first. (JSON columns may not keep the order they were saved in.)
     *
     * @param  array<int, int|string>  $fields
     * @return list<string>
     */
    protected function orderFields(AuditLog $log, array $fields): array
    {
        if ($log->auditable_type === AuditLog::SETTINGS) {
            $declared = [];

            foreach ($this->settings->groups() as $group) {
                foreach ($group->settings() as $setting) {
                    $declared[] = $setting->key();
                }
            }
        } else {
            $declared = $this->registry->modelFor($log->auditable_type)?->fieldNames() ?? [];
        }

        $fields = array_map('strval', array_values($fields));
        $position = array_flip($declared);
        $original = array_flip($fields);

        usort($fields, fn (string $a, string $b) => [$position[$a] ?? PHP_INT_MAX, $original[$a]] <=> [$position[$b] ?? PHP_INT_MAX, $original[$b]]);

        return $fields;
    }

    public function fieldLabel(AuditLog $log, string $field): string
    {
        if ($log->auditable_type === AuditLog::SETTINGS) {
            return $this->settings->find($field)?->label() ?? $field;
        }

        $label = $this->registry->modelFor($log->auditable_type)?->fieldLabel($field);

        if ($label !== null) {
            return $label;
        }

        $key = 'admin-panel::messages.audit_field_'.$field;

        return __($key) !== $key ? (string) __($key) : Str::headline($field);
    }

    public function format(AuditLog $log, string $field, mixed $value): string
    {
        if ($log->auditable_type === AuditLog::SETTINGS && ($setting = $this->settings->find($field)) !== null) {
            return $setting->format($value);
        }

        $format = $this->registry->modelFor($log->auditable_type)?->fieldFormat($field);

        if ($this->isList($value) && ($format instanceof Closure || $format === null)) {
            return implode(', ', $this->formatItems($log, $field, $value));
        }

        return ValueFormatter::format($value, $format);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    protected function formatItems(AuditLog $log, string $field, array $items): array
    {
        $format = $log->auditable_type === AuditLog::SETTINGS ? null : $this->registry->modelFor($log->auditable_type)?->fieldFormat($field);

        return array_values(array_map(fn ($item) => ValueFormatter::format($item, $format), $items));
    }

    protected function isList(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_scalar($item)) {
                return false;
            }
        }

        return true;
    }
}
