@php
    $stepNames = ['upload', 'mapping', 'preview', 'result'];
    $current = array_search($step, $stepNames, true);
    $running = $import?->isRunning() ?? false;
@endphp

<div class="ap-import" @if ($running) wire:poll.2s="refreshProgress" @endif>
    <ol class="ap-import__steps" aria-label="{{ __('admin-panel::messages.import_steps') }}">
        @foreach ($stepNames as $index => $name)
            <li @class(['ap-import__step', 'is-current' => $index === $current, 'is-done' => $index < $current]) @if ($index === $current) aria-current="step" @endif>
                <span class="ap-import__step-number" aria-hidden="true">{{ $index + 1 }}</span>
                <span>{{ __('admin-panel::messages.import_step_'.$name) }}</span>
            </li>
        @endforeach
    </ol>

    {{-- 1. Upload --}}
    @if ($step === 'upload')
        <x-admin-panel::card :title="__('admin-panel::messages.import_upload_title')" :description="__('admin-panel::messages.import_upload_description')">
            <x-slot:header>
                <x-admin-panel::button variant="outline" icon="download" :href="route('admin-panel.imports.template', $importer::key())">
                    {{ __('admin-panel::messages.import_template') }}
                </x-admin-panel::button>
            </x-slot:header>

            <form wire:submit="submitFile" class="ap-import__upload" novalidate>
                <label class="ap-import__dropzone" for="ap-import-file">
                    <x-admin-panel::icon name="file-spreadsheet" size="lg" />
                    <span class="ap-import__dropzone-title">{{ __('admin-panel::messages.import_choose_file') }}</span>
                    <span class="ap-text-muted">{{ __('admin-panel::messages.import_file_types', ['size' => (int) round(config('admin-panel.imports.max_file_size_kb', 10240) / 1024)]) }}</span>
                    <input
                        id="ap-import-file"
                        type="file"
                        wire:model="file"
                        accept=".xlsx,.csv,.txt"
                        class="ap-import__file-input"
                        @error('file') aria-invalid="true" aria-describedby="ap-import-file-error" @enderror
                    >
                </label>

                <div wire:loading wire:target="file" class="ap-text-muted">{{ __('admin-panel::messages.import_uploading') }}</div>

                @if ($file)
                    <p class="ap-import__file-name">
                        <x-admin-panel::icon name="file-spreadsheet" size="sm" />
                        {{ $file->getClientOriginalName() }}
                    </p>
                @endif

                @error('file')
                    <p class="ap-field__error" id="ap-import-file-error">{{ $message }}</p>
                @enderror

                <div class="ap-import__actions">
                    <x-admin-panel::button type="submit" icon="arrow-right" wire:target="submitFile" :disabled="! $file">
                        {{ __('admin-panel::messages.import_continue') }}
                    </x-admin-panel::button>
                </div>
            </form>
        </x-admin-panel::card>
    @endif

    {{-- 2. Mapping --}}
    @if ($step === 'mapping')
        <x-admin-panel::card :title="__('admin-panel::messages.import_mapping_title')" :description="__('admin-panel::messages.import_mapping_description', ['file' => $import->file_name, 'count' => $import->total_rows])">
            <form wire:submit="confirmMapping" novalidate>
                <div class="ap-import__table">
                    <table class="ap-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin-panel::messages.import_mapping_field') }}</th>
                                <th scope="col">{{ __('admin-panel::messages.import_mapping_header') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($columns as $column)
                                <tr wire:key="map-{{ $column->field }}">
                                    <th scope="row">
                                        {{ $column->label() }}
                                        @if ($column->isRequired())
                                            <span class="ap-field__required" aria-hidden="true">*</span>
                                            <span class="ap-sr-only">({{ __('admin-panel::messages.required') }})</span>
                                        @endif
                                        <span class="ap-import__type">{{ $column->typeDescription() }}</span>
                                    </th>
                                    <td>
                                        <x-admin-panel::select
                                            :name="'mapping['.$column->field.']'"
                                            :id="'ap-map-'.$column->field"
                                            wire:model="mapping.{{ $column->field }}"
                                            :options="collect($headers)->mapWithKeys(fn ($header, $index) => [(string) $index => $header !== '' ? $header : __('admin-panel::messages.import_mapping_untitled', ['number' => $index + 1])])->all()"
                                            :placeholder="__('admin-panel::messages.import_mapping_ignore')"
                                            :aria-label="__('admin-panel::messages.import_mapping_select', ['field' => $column->label()])"
                                        />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="ap-import__actions">
                    <x-admin-panel::button variant="outline" icon="chevron-left" wire:click="backToUpload">{{ __('admin-panel::messages.import_back') }}</x-admin-panel::button>
                    <x-admin-panel::button type="submit" icon="arrow-right" wire:target="confirmMapping">{{ __('admin-panel::messages.import_check_rows') }}</x-admin-panel::button>
                </div>
            </form>
        </x-admin-panel::card>
    @endif

    {{-- Progress (queue) --}}
    @if ($running)
        <x-admin-panel::card>
            <div class="ap-import__progress" role="status">
                <p>
                    {{ __($import->status === \BrendonPietro\AdminPanel\Models\Import::ANALYZING ? 'admin-panel::messages.import_analyzing' : 'admin-panel::messages.import_importing') }}
                </p>
                @if ($import->status === \BrendonPietro\AdminPanel\Models\Import::IMPORTING && $import->mode === \BrendonPietro\AdminPanel\Models\Import::MODE_ALL_OR_NOTHING)
                    <div class="ap-import__bar is-indeterminate" aria-hidden="true"><span></span></div>
                @else
                    <div class="ap-import__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $import->progress() }}" aria-label="{{ __('admin-panel::messages.import_progress') }}">
                        <span style="transform: scaleX({{ $import->progress() / 100 }})"></span>
                    </div>
                    <p class="ap-text-muted">{{ __('admin-panel::messages.import_progress_rows', ['done' => number_format($import->processed_rows, 0, ',', '.'), 'total' => number_format($import->total_rows, 0, ',', '.')]) }}</p>
                @endif
                <p class="ap-text-muted">{{ __('admin-panel::messages.import_running_hint') }}</p>
            </div>
        </x-admin-panel::card>
    @endif

    {{-- 3. Preview --}}
    @if ($step === 'preview' && ! $running)
        @php
            $updating = $importer->skipsExisting() && $canUpdate && $updateExisting;
            $keepsExisting = $importer->skipsExisting() && ! $updating;
            // Rows that will be written with the choice made.
            $writes = $import->created_rows + ($keepsExisting ? 0 : $import->updated_rows);
        @endphp
        <x-admin-panel::card :title="__('admin-panel::messages.import_preview_title')" :description="$import->file_name">
            <dl class="ap-import__stats">
                <div><dt>{{ __('admin-panel::messages.import_stat_total') }}</dt><dd>{{ $import->total_rows }}</dd></div>
                <div class="is-success"><dt>{{ __('admin-panel::messages.import_stat_valid') }}</dt><dd>{{ $import->valid_rows }}</dd></div>
                <div @class(['is-danger' => $import->error_rows > 0])><dt>{{ __('admin-panel::messages.import_stat_errors') }}</dt><dd>{{ $import->error_rows }}</dd></div>
                <div><dt>{{ __('admin-panel::messages.import_stat_to_create') }}</dt><dd>{{ $import->created_rows }}</dd></div>
                <div><dt>{{ __($keepsExisting ? 'admin-panel::messages.import_stat_existing' : 'admin-panel::messages.import_stat_to_update') }}</dt><dd>{{ $import->updated_rows + ($keepsExisting ? $unchanged : 0) }}</dd></div>
                @if (! $keepsExisting && $unchanged > 0)
                    <div><dt>{{ __('admin-panel::messages.import_stat_unchanged') }}</dt><dd>{{ $unchanged }}</dd></div>
                @endif
                @if ($import->skipped_rows > 0)
                    <div><dt>{{ __('admin-panel::messages.import_stat_ignored') }}</dt><dd>{{ $import->skipped_rows }}</dd></div>
                @endif
            </dl>

            @if ($importer->skipsExisting() && $canUpdate && $import->updated_rows > 0)
                <label class="ap-import__choice">
                    <input type="checkbox" wire:model.live="updateExisting">
                    <span>
                        <strong>{{ __('admin-panel::messages.import_update_existing', ['count' => $import->updated_rows]) }}</strong>
                        <span class="ap-text-muted">{{ __('admin-panel::messages.import_update_existing_hint') }}</span>
                    </span>
                </label>
            @endif

            {{-- Before the choice there is only something to say here when no row can be updated: why. --}}
            @if ($updating || ($importer->skipsExisting() && $canUpdate && $import->updated_rows === 0))
                @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_changes_title'), 'rows' => $notes['changes'], 'key' => 'change'])
            @endif

            @include('admin-panel::livewire.imports.partials.preview-table')
            @include('admin-panel::livewire.imports.partials.errors')
            @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_warnings_title'), 'rows' => $notes['warnings'], 'key' => 'warning'])
            @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_skipped_title'), 'rows' => $notes['skipped'], 'key' => 'skipped'])
            @if ($import->hasReport())
                <x-admin-panel::button variant="outline" size="sm" icon="download" :href="route('admin-panel.imports.errors', $import)">
                    {{ __('admin-panel::messages.import_error_report') }}
                </x-admin-panel::button>
            @endif

            <form wire:submit="startImport" class="ap-import__mode" novalidate>
                <fieldset>
                    <legend>{{ __('admin-panel::messages.import_mode') }}</legend>
                    <label class="ap-import__choice">
                        <input type="radio" name="mode" value="{{ \BrendonPietro\AdminPanel\Models\Import::MODE_VALID_ONLY }}" wire:model.live="mode">
                        <span>
                            <strong>{{ __('admin-panel::messages.import_mode_valid_only') }}</strong>
                            <span class="ap-text-muted">{{ __('admin-panel::messages.import_mode_valid_only_hint') }}</span>
                        </span>
                    </label>
                    <label class="ap-import__choice">
                        <input type="radio" name="mode" value="{{ \BrendonPietro\AdminPanel\Models\Import::MODE_ALL_OR_NOTHING }}" wire:model.live="mode">
                        <span>
                            <strong>{{ __('admin-panel::messages.import_mode_all_or_nothing') }}</strong>
                            <span class="ap-text-muted">{{ __('admin-panel::messages.import_mode_all_or_nothing_hint') }}</span>
                        </span>
                    </label>
                    @error('mode')
                        <p class="ap-field__error">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div class="ap-import__actions">
                    <x-admin-panel::button variant="outline" icon="chevron-left" wire:click="backToMapping">{{ __('admin-panel::messages.import_back') }}</x-admin-panel::button>
                    @php
                        // All or nothing can't run while rows have errors: the button says so instead.
                        $blocked = $mode === \BrendonPietro\AdminPanel\Models\Import::MODE_ALL_OR_NOTHING && $import->error_rows > 0;
                    @endphp
                    <x-admin-panel::button type="submit" :icon="$blocked ? 'circle-x' : 'upload'" wire:target="startImport" :disabled="$import->valid_rows === 0 || $blocked">
                        {{ match (true) {
                            $blocked => trans_choice('admin-panel::messages.import_fix_errors_first', $import->error_rows, ['count' => $import->error_rows]),
                            // Still worth recording: the report says why.
                            $writes === 0 && $import->valid_rows > 0 => __('admin-panel::messages.import_finish_nothing'),
                            default => trans_choice('admin-panel::messages.import_start', $writes, ['count' => $writes]),
                        } }}
                    </x-admin-panel::button>
                </div>
            </form>
        </x-admin-panel::card>
    @endif

    {{-- 4. Result --}}
    @if ($step === 'result' && ! $running)
        <x-admin-panel::card :title="__($import->status === \BrendonPietro\AdminPanel\Models\Import::COMPLETED ? 'admin-panel::messages.import_result_done' : 'admin-panel::messages.import_result_failed')" :description="$import->file_name">
            @if ($import->message)
                <div class="ap-alert ap-alert--danger" role="alert">
                    <x-admin-panel::icon name="circle-x" size="sm" />
                    <span>{{ $import->message }}</span>
                </div>
            @endif

            <dl class="ap-import__stats">
                <div class="is-success"><dt>{{ __('admin-panel::messages.import_stat_created') }}</dt><dd>{{ $import->created_rows }}</dd></div>
                <div class="is-success"><dt>{{ __('admin-panel::messages.import_stat_updated') }}</dt><dd>{{ $import->updated_rows }}</dd></div>
                @if ($import->skipped_rows > 0)
                    <div><dt>{{ __('admin-panel::messages.import_stat_ignored') }}</dt><dd>{{ $import->skipped_rows }}</dd></div>
                @endif
                <div @class(['is-danger' => $import->error_rows > 0])><dt>{{ __('admin-panel::messages.import_stat_skipped') }}</dt><dd>{{ $import->error_rows }}</dd></div>
            </dl>

            @include('admin-panel::livewire.imports.partials.errors')
            @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_changes_title'), 'rows' => $notes['changes'], 'key' => 'change'])
            @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_warnings_title'), 'rows' => $notes['warnings'], 'key' => 'warning'])
            @include('admin-panel::livewire.imports.partials.notes', ['title' => __('admin-panel::messages.import_skipped_title'), 'rows' => $notes['skipped'], 'key' => 'skipped'])
            @if ($import->hasReport())
                <x-admin-panel::button variant="outline" size="sm" icon="download" :href="route('admin-panel.imports.errors', $import)">
                    {{ __('admin-panel::messages.import_error_report') }}
                </x-admin-panel::button>
            @endif

            <div class="ap-import__actions">
                <x-admin-panel::button icon="plus" wire:click="newImport">{{ __('admin-panel::messages.import_new') }}</x-admin-panel::button>
            </div>
        </x-admin-panel::card>
    @endif

    {{-- History --}}
    @if ($history->isNotEmpty())
        <x-admin-panel::card :title="__('admin-panel::messages.import_history')">
            <div class="ap-import__table">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin-panel::messages.audit_when') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.audit_who') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.import_file') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.import_status') }}</th>
                            <th scope="col" class="ap-table__cell--end">{{ __('admin-panel::messages.import_stat_created') }}</th>
                            <th scope="col" class="ap-table__cell--end">{{ __('admin-panel::messages.import_stat_updated') }}</th>
                            <th scope="col" class="ap-table__cell--end">{{ __('admin-panel::messages.import_stat_errors') }}</th>
                            <th scope="col"><span class="ap-sr-only">{{ __('admin-panel::messages.table_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $past)
                            <tr wire:key="history-{{ $past->id }}">
                                <td>{{ $past->created_at->translatedFormat(__('admin-panel::messages.datetime_format')) }}</td>
                                <td>{{ $past->user_name ?? __('admin-panel::messages.audit_actor_system') }}</td>
                                <td class="ap-import__break">{{ $past->file_name }}</td>
                                <td>
                                    <span @class(['ap-badge', 'ap-badge--success' => $past->status === \BrendonPietro\AdminPanel\Models\Import::COMPLETED, 'ap-badge--danger' => $past->status !== \BrendonPietro\AdminPanel\Models\Import::COMPLETED])>
                                        {{ __('admin-panel::messages.import_status_'.$past->status) }}
                                    </span>
                                </td>
                                <td class="ap-table__cell--end">{{ $past->created_rows }}</td>
                                <td class="ap-table__cell--end">{{ $past->updated_rows }}</td>
                                <td class="ap-table__cell--end">{{ $past->error_rows }}</td>
                                <td class="ap-table__cell--end">
                                    @if ($past->hasReport())
                                        <x-admin-panel::button variant="ghost" size="sm" icon="download" :href="route('admin-panel.imports.errors', $past)">
                                            {{ __('admin-panel::messages.import_error_report') }}
                                        </x-admin-panel::button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin-panel::card>
    @endif
</div>
