{{-- What is said about rows that are not errors: $title, $rows (row number => text or texts). --}}
@if ($rows !== [])
    <div class="ap-import__errors">
        <h3 class="ap-import__subtitle">{{ $title }}</h3>
        <ul class="ap-import__error-list">
            @foreach ($rows as $row => $messages)
                <li wire:key="{{ $key }}-{{ $row }}">
                    <strong>{{ isset($notes['titles'][$row]) ? __('admin-panel::messages.import_row_named', ['row' => $row, 'name' => $notes['titles'][$row]]) : __('admin-panel::messages.import_row_number', ['row' => $row]) }}</strong>
                    {{ implode(' · ', (array) $messages) }}
                </li>
            @endforeach
        </ul>
    </div>
@endif
