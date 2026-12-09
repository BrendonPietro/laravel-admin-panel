<?php

namespace BrendonPietro\AdminPanel\Settings;

use Closure;

/**
 * The settings the app declares, in groups:
 *
 *     AdminPanel::settings(function (SettingsRegistry $settings) {
 *         $settings->group('store', 'settings.store', function (SettingsGroup $group) {
 *             $group->text('whatsapp', 'settings.whatsapp')->rules(['required']);
 *             $group->money('hourly_rate', 'settings.hourly_rate')->default(5000);
 *         });
 *     });
 *
 * Builders run on first use, so labels can be translation keys or __() calls.
 */
class SettingsRegistry
{
    /** @var array<int, Closure(SettingsRegistry): mixed> */
    protected array $builders = [];

    /** @var array<string, SettingsGroup>|null */
    protected ?array $groups = null;

    /**
     * @param  Closure(SettingsRegistry): mixed  $builder
     */
    public function register(Closure $builder): static
    {
        $this->builders[] = $builder;
        $this->groups = null;

        return $this;
    }

    /**
     * Declares a group (or returns it, to add settings declared elsewhere).
     *
     * @param  string|null  $label  Plain text or a translation key.
     * @param  (Closure(SettingsGroup): mixed)|null  $settings
     */
    public function group(string $name, ?string $label = null, ?Closure $settings = null): SettingsGroup
    {
        $group = $this->groups[$name] ??= new SettingsGroup($name, $label ?? $name);

        if ($settings !== null) {
            $settings($group);
        }

        return $group;
    }

    /**
     * @return array<string, SettingsGroup>
     */
    public function groups(): array
    {
        if ($this->groups === null) {
            $this->groups = [];

            foreach ($this->builders as $builder) {
                $builder($this);
            }

            uasort($this->groups, fn (SettingsGroup $a, SettingsGroup $b) => $a->getSort() <=> $b->getSort());
        }

        return $this->groups;
    }

    public function find(string $key): ?SettingDefinition
    {
        [$group, $name] = array_pad(explode('.', $key, 2), 2, null);

        return $name === null ? null : (($this->groups()[$group] ?? null)?->settings()[$name] ?? null);
    }
}
