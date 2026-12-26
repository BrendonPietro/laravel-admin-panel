{{--
    Livewire mode of <x-admin-panel::image-upload model="photos">: the images live
    in an array property of the component (WithImageUploads). Files go up one at a
    time ($wire.upload), each with its own progress bar and error message.
--}}
@use('BrendonPietro\AdminPanel\Forms\Field')

@php
    $component = \Livewire\Livewire::current();

    throw_unless(
        $component !== null && method_exists($component, 'imageUploadDefinition'),
        new \LogicException('<x-admin-panel::image-upload model="'.$model.'"> needs a Livewire component using '.\BrendonPietro\AdminPanel\Livewire\Concerns\WithImageUploads::class.'.'),
    );

    $definition = $component->imageUploadDefinition($model);
    $multiple = $definition->multiple();
    $items = array_values(array_filter((array) data_get($component, $model, []), fn ($item) => is_array($item) && isset($item['key'])));
    $count = count($items);
    $full = $multiple ? $definition->max !== null && $count >= $definition->max : $count >= 1;
    $messages = ($errors ?? null)?->get($model) ?? [];

    $field = Field::make($name ?? $model, $id);
    $mimes = array_map('strtolower', $definition->mimes);

    $labels = [
        'image' => __('admin-panel::messages.upload_image', ['number' => ':number']),
        'removed' => __('admin-panel::messages.upload_removed'),
        'added' => __('admin-panel::messages.upload_added', ['count' => ':count']),
        'moved' => __('admin-panel::messages.moved_to', ['position' => ':position']),
        'type' => __('admin-panel::messages.upload_error_type', ['name' => ':name', 'types' => \Illuminate\Support\Str::upper(implode(', ', $mimes))]),
        'size' => __('admin-panel::messages.upload_error_size', ['name' => ':name', 'size' => \Illuminate\Support\Number::fileSize($definition->maxSize * 1024)]),
        'count' => __('admin-panel::messages.upload_error_count', ['name' => ':name', 'max' => $definition->max ?? 0]),
        'failed' => __('admin-panel::messages.upload_error_failed', ['name' => ':name']),
        'uploading' => __('admin-panel::messages.upload_uploading', ['name' => ':name']),
    ];

    // Optional attributes are built here rather than with Blade conditionals inside a tag, which break Livewire's morph markers.
    $bag = fn (array $attributes) => new \Illuminate\View\ComponentAttributeBag(array_filter($attributes, fn ($value) => $value !== null && $value !== false));

    $preview = function (array $item): ?string {
        if (isset($item['url'])) {
            return $item['url'];
        }

        $file = $item['file'] ?? null;

        try {
            return $file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && $file->isPreviewable() ? $file->temporaryUrl() : null;
        } catch (\Throwable) {
            return null;
        }
    };
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    <div
        class="ap-upload"
        data-ap-upload="{{ $model }}"
        x-data="apLivewireImageUpload({
            model: @js($model),
            multiple: @js($multiple),
            max: @js($multiple ? $definition->max : 1),
            maxSize: @js($definition->maxSize * 1024),
            mimes: @js($mimes),
            labels: @js($labels),
        })"
        x-bind:class="{ 'is-dragging': dragging }"
        x-on:dragover.prevent="dragging = true"
        x-on:dragleave.self="dragging = false"
        x-on:drop.prevent="drop($event)"
        {{ $attributes->except('class') }}
    >
        <input type="file" x-ref="picker" accept="{{ $definition->accept() }}" {{ $bag(['multiple' => $multiple]) }} hidden x-on:change="pick($event)">

        @if ($count)
            <ul class="ap-upload__grid" {{ $bag($multiple ? ['x-sort' => 'sort($key, $position)', 'x-sort:config' => '{ delay: 200, delayOnTouchOnly: true }'] : []) }}>
                @foreach ($items as $index => $item)
                    @php($url = $preview($item))
                    <li {{ $bag(['class' => 'ap-upload__item', 'wire:key' => 'ap-upload-'.$model.'-'.$item['key'], 'x-sort:item' => $multiple ? \Illuminate\Support\Js::from($item['key'])->toHtml() : null, 'data-key' => $item['key']]) }}>
                        @if ($url)
                            <img class="ap-upload__image" src="{{ $url }}" alt="{{ ($item['alt'] ?? '') !== '' ? $item['alt'] : __('admin-panel::messages.upload_image', ['number' => $index + 1]) }}" draggable="false">
                        @else
                            <span class="ap-upload__placeholder" role="img" aria-label="{{ __('admin-panel::messages.upload_image', ['number' => $index + 1]) }}">
                                <x-admin-panel::icon name="image" size="lg" />
                            </span>
                        @endif
                        @if ($multiple && $index === 0)
                            <span class="ap-upload__badge">{{ __('admin-panel::messages.upload_cover') }}</span>
                        @endif
                        <div class="ap-upload__actions">
                            @if ($multiple)
                                <button type="button" class="ap-upload__action" data-action="left" @disabled($index === 0) aria-label="{{ __('admin-panel::messages.upload_move_left', ['number' => $index + 1]) }}" x-on:click="move(@js($item['key']), -1, 'left')">
                                    <x-admin-panel::icon name="chevron-left" size="sm" />
                                </button>
                                <button type="button" class="ap-upload__action" data-action="right" @disabled($index === $count - 1) aria-label="{{ __('admin-panel::messages.upload_move_right', ['number' => $index + 1]) }}" x-on:click="move(@js($item['key']), 1, 'right')">
                                    <x-admin-panel::icon name="chevron-right" size="sm" />
                                </button>
                            @endif
                            <button type="button" class="ap-upload__action ap-upload__action--danger" data-action="remove" aria-label="{{ __('admin-panel::messages.upload_remove', ['number' => $index + 1]) }}" x-on:click="remove(@js($item['key']))">
                                <x-admin-panel::icon name="trash" size="sm" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Files on their way up: drawn by Alpine, left alone by Livewire. --}}
        <ul class="ap-upload__grid ap-upload__pending" wire:ignore x-show="uploads.length" x-cloak>
            <template x-for="upload in uploads" :key="upload.id">
                <li class="ap-upload__item is-uploading">
                    <img class="ap-upload__image" x-bind:src="upload.url" alt="" draggable="false">
                    <div class="ap-upload__progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="upload.progress" x-bind:aria-label="fill(labels.uploading, { name: upload.name })">
                        <span class="ap-upload__progress-bar" x-bind:style="`transform: scaleX(${upload.progress / 100})`"></span>
                    </div>
                </li>
            </template>
        </ul>

        <div class="ap-upload__drop" {{ $bag(['hidden' => $full]) }} x-show="! full()">
            <x-admin-panel::icon name="image" size="lg" class="ap-upload__icon" />
            <button
                type="button"
                class="ap-btn ap-btn--outline ap-btn--sm"
                id="{{ $field->id }}"
                x-ref="choose"
                x-on:click="$refs.picker.click()"
                {{ $bag(['aria-invalid' => $messages ? 'true' : null]) }}
                aria-describedby="{{ collect([$field->errorId(), $hint !== null ? $field->hintId() : null])->filter()->implode(' ') }}"
            >
                <x-admin-panel::icon name="upload" size="sm" />
                {{ $multiple ? __('admin-panel::messages.upload_choose') : __('admin-panel::messages.upload_choose_single') }}
            </button>
            <span class="ap-upload__text">
                {{ __('admin-panel::messages.upload_drop') }}
                @if ($multiple && $definition->max)
                    · {{ __('admin-panel::messages.upload_limit', ['max' => $definition->max]) }}
                @endif
                · {{ __('admin-panel::messages.upload_size_limit', ['size' => \Illuminate\Support\Number::fileSize($definition->maxSize * 1024)]) }}
            </span>
        </div>

        <div id="{{ $field->errorId() }}" class="ap-upload__errors">
            @if ($messages)
                <ul class="ap-upload__error-list" role="alert">
                    @foreach ($messages as $message)
                        <li data-server-error>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
            <ul class="ap-upload__error-list" wire:ignore x-show="errors.length" x-cloak role="alert">
                <template x-for="(error, index) in errors" :key="index">
                    <li x-text="error"></li>
                </template>
            </ul>
        </div>

        <div class="ap-sr-only" aria-live="polite" wire:ignore x-text="announcement"></div>
    </div>
</x-admin-panel::field>
