{{--
    Livewire mode of <x-admin-panel::repeater model="items">: the rows live in an
    array property of the component (WithRepeaters) and are rendered on the server
    by the <x-admin-panel::repeater.row> elements in the slot.
--}}
@use('BrendonPietro\AdminPanel\Forms\Field')
@use('BrendonPietro\AdminPanel\Forms\RepeaterTexts')

@php
    $component = \Livewire\Livewire::current();

    throw_unless(
        $component !== null && method_exists($component, 'repeaterDefinition'),
        new \LogicException('<x-admin-panel::repeater model="'.$model.'"> needs a Livewire component using '.\BrendonPietro\AdminPanel\Livewire\Concerns\WithRepeaters::class.'.'),
    );

    $definition = $component->repeaterDefinition($model);
    $count = count((array) data_get($component, $model, []));
    $field = Field::make($name ?? $model, null, null, $errors ?? null);
    $error = ($errors ?? null)?->first($model);
    $texts = RepeaterTexts::make((array) $labels, $itemLabel, $addLabel);
    $full = $definition->max !== null && $count >= $definition->max;

    // Optional attributes are built here rather than with Blade conditionals inside a tag, which break Livewire's morph markers.
    $bag = fn (array $attributes) => new \Illuminate\View\ComponentAttributeBag(array_filter($attributes, fn ($value) => $value !== null));
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :label-for="false" :class="$attributes->get('class')">
    <div
        class="ap-repeater"
        role="group"
        {{ $bag(['aria-labelledby' => $label !== null ? $field->id.'-label' : null]) }}
        data-ap-repeater="{{ $model }}"
        x-data="apLivewireRepeater({
            model: @js($model),
            labels: @js(collect($texts)->only(['added', 'removed', 'moved'])->all()),
        })"
        {{ $attributes->except('class') }}
    >
        <ol class="ap-repeater__list" {{ $bag(['x-sort' => $sortable ? 'sort($key, $position)' : null]) }}>
            {{ $slot }}
        </ol>

        @if ($count === 0)
            <p class="ap-repeater__empty">{{ $texts['empty'] }}</p>
        @endif

        @if ($error)
            <p class="ap-field__error" role="alert">{{ $error }}</p>
        @endif

        <div class="ap-repeater__footer">
            <button type="button" class="ap-btn ap-btn--outline ap-btn--sm" x-ref="add" @disabled($full) x-on:click="add()">
                <x-admin-panel::icon name="plus" size="sm" />
                {{ $texts['add'] }}
            </button>

            @isset($footer)
                <div {{ $footer->attributes->class('ap-repeater__total') }}>{{ $footer }}</div>
            @endisset
        </div>

        <div class="ap-sr-only" aria-live="polite" wire:ignore x-text="announcement"></div>
    </div>
</x-admin-panel::field>
