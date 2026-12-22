@if (! empty($import->preview))
    <h3 class="ap-import__subtitle">{{ __('admin-panel::messages.import_preview_rows', ['count' => count($import->preview)]) }}</h3>
    <div class="ap-import__table">
        <table class="ap-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin-panel::messages.import_row') }}</th>
                    <th scope="col">{{ __('admin-panel::messages.import_status') }}</th>
                    @foreach ($columns as $column)
                        @if (($import->mapping[$column->field] ?? null) !== null)
                            <th scope="col">{{ $column->label() }}</th>
                        @endif
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($import->preview as $row)
                    @php($kept = $row['action'] === 'update' && $keepsExisting)
                    <tr wire:key="preview-{{ $row['row'] }}" @class(['is-invalid' => $row['errors'] !== []])>
                        <td>{{ $row['row'] }}</td>
                        <td>
                            @if ($row['errors'] !== [])
                                <span class="ap-badge ap-badge--danger">{{ __('admin-panel::messages.import_row_error') }}</span>
                            @elseif ($row['action'] === 'skip')
                                <span class="ap-badge" title="{{ $row['skip'] ?? '' }}">{{ __('admin-panel::messages.import_row_skip') }}</span>
                            @elseif ($kept)
                                <span class="ap-badge">{{ __('admin-panel::messages.import_row_exists') }}</span>
                            @elseif ($row['unchanged'] ?? false)
                                <span class="ap-badge">{{ __('admin-panel::messages.import_row_unchanged') }}</span>
                            @elseif ($row['action'] === 'update')
                                <span class="ap-badge ap-badge--info">{{ __('admin-panel::messages.import_row_update') }}</span>
                            @else
                                <span class="ap-badge ap-badge--success">{{ __('admin-panel::messages.import_row_create') }}</span>
                            @endif
                        </td>
                        @foreach ($columns as $column)
                            @if (($import->mapping[$column->field] ?? null) !== null)
                                <td class="ap-import__value">{{ $row['values'][$column->field] ?? '' }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
