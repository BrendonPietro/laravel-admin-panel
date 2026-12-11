@props([
    // Input name (regular forms); defaults to the model in Livewire mode.
    'name' => null,
    'id' => null,
    'label' => null,
    'hint' => null,
    'multiple' => true,
    // Images already saved: [['id' => 1, 'url' => '…', 'alt' => '…'], …] (arrays or objects).
    'existing' => [],
    // Most images allowed in total.
    'max' => null,
    'accept' => 'image/*',
    'required' => false,
    // Livewire mode: the array property holding the images (see WithImageUploads).
    // The limit, size and types then come from its #[ImageUpload] attribute.
    'model' => null,
])

@use('BrendonPietro\AdminPanel\Forms\Field')

@if ($model !== null)
    @include('admin-panel::forms.image-upload-livewire')
@else
@php
    $field = Field::make($name, $id, null, $errors ?? null, includeNested: true);
    $dot = $field->dot();

    $existing = collect($existing)->map(fn ($image) => [
        'id' => (string) data_get($image, 'id'),
        'url' => (string) data_get($image, 'url'),
        'alt' => (string) (data_get($image, 'alt') ?? ''),
    ])->filter(fn ($image) => $image['id'] !== '' && $image['url'] !== '')->values();

    // After a failed validation, keep the removals and order the user had chosen (new files must be picked again).
    $removed = array_map('strval', (array) old($dot.'_removed', []));
    $order = array_map('strval', (array) old($dot.'_order', []));
    $existing = $existing->reject(fn ($image) => in_array($image['id'], $removed, true))
        ->sortBy(fn ($image, $index) => ($position = array_search('existing:'.$image['id'], $order, true)) === false ? 1000 + $index : $position)
        ->values();

    $labels = [
        'cover' => __('admin-panel::messages.upload_cover'),
        'image' => __('admin-panel::messages.upload_image', ['number' => ':number']),
        'remove' => __('admin-panel::messages.upload_remove', ['number' => ':number']),
        'left' => __('admin-panel::messages.upload_move_left', ['number' => ':number']),
        'right' => __('admin-panel::messages.upload_move_right', ['number' => ':number']),
        'removed' => __('admin-panel::messages.upload_removed'),
        'added' => __('admin-panel::messages.upload_added', ['count' => ':count']),
        'moved' => __('admin-panel::messages.moved_to', ['position' => ':position']),
    ];
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    <div
        class="ap-upload"
        x-data="apImageUpload({
            existing: @js($existing),
            removed: @js($removed),
            multiple: @js((bool) $multiple),
            max: @js($max !== null ? (int) $max : null),
            labels: @js($labels),
        })"
        x-bind:class="{ 'is-dragging': dragging }"
        x-on:dragover.prevent="dragging = true"
        x-on:dragleave.self="dragging = false"
        x-on:drop.prevent="drop($event)"
    >
        {{-- Submitted with the form; filled from the list below in display order. --}}
        <input
            type="file"
            x-ref="files"
            name="{{ $name }}{{ $multiple ? '[]' : '' }}"
            accept="{{ $accept }}"
            @if ($multiple) multiple @endif
            hidden
            {{ $attributes->except('class') }}
        >
        <input type="file" x-ref="picker" accept="{{ $accept }}" @if ($multiple) multiple @endif hidden x-on:change="pick($event)">

        <template x-for="item in items" :key="item.key">
            <input type="hidden" name="{{ $name }}_order[]" x-bind:value="token(item)">
        </template>
        <template x-for="removedId in removed" :key="removedId">
            <input type="hidden" name="{{ $name }}_removed[]" x-bind:value="removedId">
        </template>

        <ul class="ap-upload__grid" x-show="items.length" x-cloak x-sort="sort($key, $position)" x-sort:config="{ delay: 200, delayOnTouchOnly: true }">
            <template x-for="(item, index) in items" :key="item.key">
                <li class="ap-upload__item" x-sort:item="item.key" x-bind:data-key="item.key">
                    <img class="ap-upload__image" x-bind:src="item.url" x-bind:alt="item.alt || label('image', index)" draggable="false">
                    @if ($multiple)
                        <span class="ap-upload__badge" x-show="index === 0">{{ $labels['cover'] }}</span>
                    @endif
                    <div class="ap-upload__actions">
                        @if ($multiple)
                            <button type="button" class="ap-upload__action" x-bind:disabled="index === 0" x-bind:aria-label="label('left', index)" x-on:click="move(index, -1, $event)">
                                <x-admin-panel::icon name="chevron-left" size="sm" />
                            </button>
                            <button type="button" class="ap-upload__action" x-bind:disabled="index === items.length - 1" x-bind:aria-label="label('right', index)" x-on:click="move(index, 1, $event)">
                                <x-admin-panel::icon name="chevron-right" size="sm" />
                            </button>
                        @endif
                        <button type="button" class="ap-upload__action ap-upload__action--danger" x-bind:aria-label="label('remove', index)" x-on:click="remove(index)">
                            <x-admin-panel::icon name="trash" size="sm" />
                        </button>
                    </div>
                </li>
            </template>
        </ul>

        <div class="ap-upload__drop" x-show="canAdd()">
            <x-admin-panel::icon name="image" size="lg" class="ap-upload__icon" />
            <button
                type="button"
                class="ap-btn ap-btn--outline ap-btn--sm"
                id="{{ $field->id }}"
                x-ref="choose"
                x-on:click="$refs.picker.click()"
                @if ($field->hasError() || $hint !== null)
                    aria-describedby="{{ collect([$field->hasError() ? $field->errorId() : null, $hint !== null ? $field->hintId() : null])->filter()->implode(' ') }}"
                @endif
            >
                <x-admin-panel::icon name="upload" size="sm" />
                {{ $multiple ? __('admin-panel::messages.upload_choose') : __('admin-panel::messages.upload_choose_single') }}
            </button>
            <span class="ap-upload__text">
                {{ __('admin-panel::messages.upload_drop') }}
                @if ($max)
                    · {{ __('admin-panel::messages.upload_limit', ['max' => $max]) }}
                @endif
            </span>
        </div>

        <div class="ap-sr-only" aria-live="polite" x-text="announcement"></div>
    </div>
</x-admin-panel::field>
@endif
