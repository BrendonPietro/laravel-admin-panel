<form wire:submit="save" class="ap-settings" novalidate>
    @if (count($groups) > 1)
        <nav class="ap-settings__nav" aria-label="{{ __('admin-panel::messages.settings_sections') }}">
            @foreach ($groups as $group)
                <a href="#settings-{{ $group->name }}" class="ap-settings__nav-link">{{ $group->label() }}</a>
            @endforeach
        </nav>
    @endif

    @forelse ($groups as $group)
        <x-admin-panel::card :title="$group->label()" :description="$group->getDescription()" id="settings-{{ $group->name }}" wire:key="settings-{{ $group->name }}">
            <div class="ap-grid">
                @foreach ($group->settings() as $setting)
                    @php
                        $name = 'values['.$group->name.']['.$setting->name.']';
                        $model = 'values.'.$group->name.'.'.$setting->name;
                        $value = $values[$group->name][$setting->name] ?? null;
                        $wide = in_array($setting->type, ['list', 'json', 'boolean'], true) || ($setting->type === 'text' && $setting->isMultiline());
                        $class = $wide ? 'ap-col-12' : 'ap-col-md-6';
                        $hint = $setting->type === 'list'
                            ? trim(($setting->getHint() ?? '').' '.__('admin-panel::messages.settings_list_hint'))
                            : $setting->getHint();
                    @endphp

                    @switch($setting->type)
                        @case('boolean')
                            <x-admin-panel::toggle :class="$class" :name="$name" wire:model="{{ $model }}" :checked="(bool) $value" :label="$setting->label()" :hint="$hint" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @break

                        @case('money')
                            <x-admin-panel::currency :class="$class" :name="$name" wire:model="{{ $model }}" :value="$value" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @break

                        @case('weight')
                            <x-admin-panel::weight :class="$class" :name="$name" wire:model="{{ $model }}" :value="$value" :unit="$setting->getUnit()" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @break

                        @case('select')
                            <x-admin-panel::select :class="$class" :name="$name" wire:model="{{ $model }}" :value="$value" :options="$setting->getOptions()" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @break

                        @case('list')
                        @case('json')
                            <x-admin-panel::textarea :class="$class.($setting->type === 'json' ? ' ap-settings__code' : '')" :name="$name" wire:model="{{ $model }}" :value="$value" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" rows="5" autosize wire:key="{{ $model }}" />
                            @break

                        @case('phone')
                            <x-admin-panel::input :class="$class" :name="$name" mask="phone" wire:model="{{ $model }}" :value="$value" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @break

                        @case('text')
                            @if ($setting->isMultiline())
                                <x-admin-panel::textarea :class="$class" :name="$name" wire:model="{{ $model }}" :value="$value" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" rows="3" autosize wire:key="{{ $model }}" />
                            @else
                                <x-admin-panel::input :class="$class" :name="$name" wire:model="{{ $model }}" :value="$value" :label="$setting->label()" :hint="$hint" :required="$setting->isRequired()" :disabled="! $canEdit" wire:key="{{ $model }}" />
                            @endif
                            @break

                        @default
                            <x-admin-panel::input
                                :class="$class"
                                :name="$name"
                                :type="$setting->type === 'date' ? 'date' : 'number'"
                                wire:model="{{ $model }}"
                                :value="$value"
                                :label="$setting->label()"
                                :hint="$hint"
                                :required="$setting->isRequired()"
                                :disabled="! $canEdit"
                                :step="$setting->type === 'number' ? 'any' : null"
                                wire:key="{{ $model }}"
                            />
                    @endswitch
                @endforeach
            </div>
        </x-admin-panel::card>
    @empty
        <x-admin-panel::card>
            <x-admin-panel::empty-state icon="settings" :title="__('admin-panel::messages.settings_empty')" />
        </x-admin-panel::card>
    @endforelse

    @if ($groups !== [] && $canEdit)
        {{-- Stays at the bottom of the screen while the form scrolls. --}}
        <div class="ap-settings__actions">
            <x-admin-panel::button type="submit" wire:target="save">{{ __('admin-panel::messages.save') }}</x-admin-panel::button>
        </div>
    @elseif ($groups !== [])
        <p class="ap-text-muted">{{ __('admin-panel::messages.settings_read_only') }}</p>
    @endif
</form>
