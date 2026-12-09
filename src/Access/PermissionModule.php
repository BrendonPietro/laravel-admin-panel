<?php

namespace BrendonPietro\AdminPanel\Access;

/**
 * A module of the app (orders, users…) and the actions that can be granted on it.
 * Each action becomes the permission "{module}.{action}".
 */
class PermissionModule
{
    /** The standard actions, translated by the package. */
    public const STANDARD_ACTIONS = ['view', 'create', 'update', 'delete'];

    /** @var array<string, string|null> action => label (null: standard label) */
    protected array $actions = [];

    protected int $sort = 0;

    /**
     * @param  string  $label  Plain text or a translation key.
     */
    public function __construct(public readonly string $name, protected string $label) {}

    /**
     * Adds the standard actions: view, create, update and delete.
     */
    public function crud(): static
    {
        return $this->actions(self::STANDARD_ACTIONS);
    }

    /**
     * @param  array<int|string, string>  $actions  Names (['view', 'export']) or name => label.
     */
    public function actions(array $actions): static
    {
        foreach ($actions as $key => $value) {
            is_int($key) ? $this->action($value) : $this->action($key, $value);
        }

        return $this;
    }

    /**
     * Adds an action. Custom actions need a label (plain text or a translation key).
     */
    public function action(string $name, ?string $label = null): static
    {
        $this->actions[$name] = $label;

        return $this;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function hasAction(string $name): bool
    {
        return array_key_exists($name, $this->actions);
    }

    public function sort(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    public function getSort(): int
    {
        return $this->sort;
    }

    public function label(): string
    {
        return __($this->label);
    }

    public function permission(string $action): string
    {
        return $this->name.'.'.$action;
    }

    /**
     * @return list<string>
     */
    public function actionNames(): array
    {
        return array_keys($this->actions);
    }

    public function actionLabel(string $action): string
    {
        $label = $this->actions[$action] ?? null;

        if ($label !== null) {
            return __($label);
        }

        // Standard actions, import and export have built-in labels.
        $key = 'admin-panel::messages.permission_'.$action;

        return in_array($action, [...self::STANDARD_ACTIONS, 'import', 'export'], true) ? __($key) : $action;
    }

    /**
     * @return array<string, string> permission name => action label
     */
    public function permissions(): array
    {
        $permissions = [];

        foreach (array_keys($this->actions) as $action) {
            $permissions[$this->permission($action)] = $this->actionLabel($action);
        }

        return $permissions;
    }
}
