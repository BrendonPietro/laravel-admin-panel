<?php

namespace BrendonPietro\AdminPanel\Audit;

use BrendonPietro\AdminPanel\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Readable names for the audit log, declared by the app:
 *
 *     AdminPanel::auditing(function (AuditRegistry $audit) {
 *         $audit->model(Order::class, 'orders.title')->field('total', 'orders.total', 'money');
 *         $audit->event('order.confirmed', 'orders.confirmed');
 *     });
 *
 * Builders run on first use, so labels can be translation keys or __() calls.
 */
class AuditRegistry
{
    /** @var array<int, Closure(AuditRegistry): mixed> */
    protected array $builders = [];

    protected bool $built = false;

    /** @var array<class-string, AuditModel> */
    protected array $models = [];

    /** @var array<string, string> event => label */
    protected array $events = [];

    /**
     * @param  Closure(AuditRegistry): mixed  $builder
     */
    public function register(Closure $builder): static
    {
        $this->builders[] = $builder;
        $this->built = false;
        $this->models = [];
        $this->events = [];

        return $this;
    }

    /**
     * Declares a model (or returns it, to add fields declared elsewhere).
     *
     * @param  class-string  $class
     * @param  string|null  $label  Plain text or a translation key.
     */
    public function model(string $class, ?string $label = null): AuditModel
    {
        $model = $this->models[$class] ??= new AuditModel($class);

        return $label !== null ? $model->setLabel($label) : $model;
    }

    /**
     * Names an event recorded with AdminPanel::audit().
     *
     * @param  string  $label  Plain text or a translation key.
     */
    public function event(string $name, string $label): static
    {
        $this->events[$name] = $label;

        return $this;
    }

    /**
     * The declaration for an auditable type (a morph class), if any.
     */
    public function modelFor(?string $type): ?AuditModel
    {
        if ($type === null) {
            return null;
        }

        $this->build();

        $class = Relation::getMorphedModel($type) ?? $type;

        foreach ($this->models as $declared => $model) {
            if ($declared === $class || is_subclass_of($class, $declared)) {
                return $model;
            }
        }

        return null;
    }

    public function eventLabel(string $event): string
    {
        $this->build();

        if (isset($this->events[$event])) {
            return (string) __($this->events[$event]);
        }

        $key = 'admin-panel::messages.audit_event_'.$event;

        return __($key) !== $key ? (string) __($key) : $event;
    }

    /**
     * @return array<string, string> every named event => label
     */
    public function eventLabels(): array
    {
        $this->build();

        return array_map(fn (string $label) => (string) __($label), $this->events);
    }

    public function typeLabel(?string $type): string
    {
        if ($type === null) {
            return '';
        }

        if ($type === AuditLog::SETTINGS) {
            return (string) __('admin-panel::messages.settings');
        }

        return $this->modelFor($type)?->label() ?? class_basename(Relation::getMorphedModel($type) ?? $type);
    }

    /**
     * The title saved with the entry: the declared title or the record's name, title or e-mail.
     */
    public function describe(Model $model): ?string
    {
        $title = ($this->modelFor($model->getMorphClass()) ?? new AuditModel($model::class))->describe($model);

        return $title === null ? null : mb_substr($title, 0, 255);
    }

    protected function build(): void
    {
        if ($this->built) {
            return;
        }

        $this->built = true;

        foreach ($this->builders as $builder) {
            $builder($this);
        }
    }
}
