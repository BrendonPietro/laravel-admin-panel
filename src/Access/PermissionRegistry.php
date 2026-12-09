<?php

namespace BrendonPietro\AdminPanel\Access;

use Closure;

/**
 * The permissions the app declares, grouped by module:
 *
 *     AdminPanel::permissions(function (PermissionRegistry $permissions) {
 *         $permissions->module('orders', 'orders.title')->crud()->action('export', 'orders.export');
 *     });
 *
 * Builders run on first use, so labels can be translation keys or __() calls.
 */
class PermissionRegistry
{
    /** @var array<int, Closure(PermissionRegistry): mixed> */
    protected array $builders = [];

    /** @var array<string, PermissionModule>|null */
    protected ?array $modules = null;

    /**
     * @param  Closure(PermissionRegistry): mixed  $builder
     */
    public function register(Closure $builder): static
    {
        $this->builders[] = $builder;
        $this->modules = null;

        return $this;
    }

    /**
     * Declares a module (or returns it, to add actions to a module declared elsewhere).
     *
     * @param  string  $label  Plain text or a translation key.
     */
    public function module(string $name, ?string $label = null): PermissionModule
    {
        $module = $this->modules[$name] ??= new PermissionModule($name, $label ?? $name);

        // A module first reached without a label (e.g. by an importer) takes the one declared later.
        if ($label !== null) {
            $module->setLabel($label);
        }

        return $module;
    }

    /**
     * @return array<string, PermissionModule>
     */
    public function modules(): array
    {
        if ($this->modules === null) {
            $this->modules = [];

            foreach ($this->builders as $builder) {
                $builder($this);
            }

            uasort($this->modules, fn (PermissionModule $a, PermissionModule $b) => $a->getSort() <=> $b->getSort());
        }

        return $this->modules;
    }

    /**
     * Every declared permission name.
     *
     * @return list<string>
     */
    public function all(): array
    {
        $names = [];

        foreach ($this->modules() as $module) {
            array_push($names, ...array_keys($module->permissions()));
        }

        return $names;
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->all(), true);
    }

    /**
     * A readable name for a permission: "View · Orders" (the name itself when not declared).
     */
    public function label(string $permission): string
    {
        foreach ($this->modules() as $module) {
            $label = $module->permissions()[$permission] ?? null;

            if ($label !== null) {
                return $label.' · '.$module->label();
            }
        }

        return $permission;
    }
}
