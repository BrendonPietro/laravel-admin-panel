@php
    $title = __('admin-panel::messages.export_my_exports');
@endphp

<x-admin-panel::layout :title="$title" :description="__('admin-panel::messages.export_my_exports_description', ['days' => $keepDays])" :breadcrumbs="[$title]">

    <x-admin-panel::card>
        @if ($exports->isEmpty())
            <x-admin-panel::empty-state icon="download" :title="__('admin-panel::messages.export_none')" />
        @else
            <div class="ap-import__table">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin-panel::messages.audit_when') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.export_title_column') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.export_format') }}</th>
                            <th scope="col" class="ap-table__cell--end">{{ __('admin-panel::messages.import_stat_total') }}</th>
                            <th scope="col">{{ __('admin-panel::messages.import_status') }}</th>
                            <th scope="col"><span class="ap-sr-only">{{ __('admin-panel::messages.table_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($exports as $export)
                            <tr>
                                <td>{{ $export->created_at->translatedFormat(__('admin-panel::messages.datetime_format')) }}</td>
                                <td class="ap-import__break">{{ $export->title }}</td>
                                <td>{{ __('admin-panel::messages.export_format_'.$export->format) }}</td>
                                <td class="ap-table__cell--end">{{ $export->total_rows }}</td>
                                <td>
                                    @php
                                        $status = $export->status === \BrendonPietro\AdminPanel\Models\Export::COMPLETED && ! $export->isReady() ? 'expired' : $export->status;
                                        $color = ['completed' => 'success', 'failed' => 'danger', 'expired' => 'secondary'][$status] ?? 'info';
                                    @endphp
                                    <span class="ap-badge ap-badge--{{ $color }}">{{ __('admin-panel::messages.export_status_'.$status) }}</span>
                                </td>
                                <td class="ap-table__cell--end">
                                    @if ($export->isReady())
                                        <x-admin-panel::button variant="ghost" size="sm" icon="download" :href="route('admin-panel.exports.download', $export)">
                                            {{ __('admin-panel::messages.export_download') }}
                                        </x-admin-panel::button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin-panel::card>
</x-admin-panel::layout>
