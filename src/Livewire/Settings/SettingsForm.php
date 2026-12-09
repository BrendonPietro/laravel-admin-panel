<?php

namespace BrendonPietro\AdminPanel\Livewire\Settings;

use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use BrendonPietro\AdminPanel\Settings\SettingDefinition;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use BrendonPietro\AdminPanel\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * The settings screen: one section per declared group, each setting with
 * the form field of its type. Saving needs settings.edit; every change goes
 * to the audit log.
 */
class SettingsForm extends Component
{
    use InteractsWithFeedback;

    /** @var array<string, array<string, mixed>> group => name => form value */
    public array $values = [];

    public function mount(): void
    {
        Gate::authorize('settings.view');

        $repository = app(SettingsRepository::class);

        foreach ($this->definitions() as $definition) {
            $this->values[$definition->group][$definition->name] = $definition->toForm($repository->raw($definition->key()));
        }
    }

    public function save(): void
    {
        Gate::authorize('settings.edit');

        $rules = [];
        $attributes = [];

        foreach ($this->definitions() as $definition) {
            $field = 'values.'.$definition->key();
            $rules[$field] = $definition->validationRules();
            $attributes[$field] = $definition->label();
        }

        $this->validate($rules, attributes: $attributes);

        $values = [];

        foreach ($this->definitions() as $definition) {
            $values[$definition->key()] = $this->values[$definition->group][$definition->name] ?? null;
        }

        app(SettingsRepository::class)->setMany($values);

        // Show the values as saved (e.g. list lines trimmed, JSON reformatted).
        $repository = app(SettingsRepository::class);

        foreach ($this->definitions() as $definition) {
            $this->values[$definition->group][$definition->name] = $definition->toForm($repository->raw($definition->key()));
        }

        $this->toast('success', __('admin-panel::messages.settings_saved'));
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function definitions(): array
    {
        $definitions = [];

        foreach (app(SettingsRegistry::class)->groups() as $group) {
            array_push($definitions, ...array_values($group->settings()));
        }

        return $definitions;
    }

    public function render(): View
    {
        return view('admin-panel::livewire.settings.form', [
            'groups' => array_filter(app(SettingsRegistry::class)->groups(), fn ($group) => $group->settings() !== []),
            'canEdit' => Gate::allows('settings.edit'),
        ]);
    }
}
