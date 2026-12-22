@if ($rowErrors !== [])
    <div class="ap-import__errors">
        <div class="ap-import__errors-header">
            <h3 class="ap-import__subtitle">{{ trans_choice('admin-panel::messages.import_errors_title', $import->error_rows, ['count' => $import->error_rows]) }}</h3>
        </div>
        <ul class="ap-import__error-list">
            @foreach ($rowErrors as $row => $messages)
                <li wire:key="error-{{ $row }}">
                    <strong>{{ __('admin-panel::messages.import_row_number', ['row' => $row]) }}</strong>
                    {{ implode(' · ', $messages) }}
                </li>
            @endforeach
        </ul>
        @if ($import->error_rows > count($rowErrors))
            <p class="ap-text-muted">{{ __('admin-panel::messages.import_errors_more', ['count' => $import->error_rows - count($rowErrors)]) }}</p>
        @endif
    </div>
@endif
