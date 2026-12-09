<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 28px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #1f2937; }
        .header { width: 100%; border-bottom: 1px solid #cbd5e1; padding-bottom: 8px; margin-bottom: 10px; }
        .header td { vertical-align: top; }
        .brand { font-size: 10px; color: #475569; }
        .brand img { max-height: 32px; max-width: 160px; }
        h1 { margin: 4px 0 0; font-size: 15px; }
        .meta { text-align: right; color: #475569; line-height: 1.5; }
        .criteria { margin: 0 0 10px; color: #475569; }
        .criteria strong { color: #1f2937; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #334155; color: #fff; text-align: left; font-weight: bold; padding: 5px 4px; }
        table.data td { padding: 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data .end { text-align: right; white-space: nowrap; }
        table.data .center { text-align: center; }
        .empty { padding: 16px; text-align: center; color: #64748b; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="brand">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="{{ $brand }}">
                    @else
                        {{ $brand }}
                    @endif
                </div>
                <h1>{{ $title }}</h1>
            </td>
            <td class="meta">
                @if ($generatedAt)
                    {{ __('admin-panel::messages.export_pdf_generated_at', ['date' => $generatedAt]) }}<br>
                @endif
                @if ($generatedBy)
                    {{ __('admin-panel::messages.export_pdf_generated_by', ['name' => $generatedBy]) }}<br>
                @endif
                {{ trans_choice('admin-panel::messages.export_pdf_rows', count($rows), ['count' => number_format(count($rows), 0, __('admin-panel::messages.decimal_separator'), __('admin-panel::messages.thousands_separator'))]) }}
            </td>
        </tr>
    </table>

    <p class="criteria">
        <strong>{{ __('admin-panel::messages.export_pdf_criteria') }}</strong>
        {{ $criteria === [] ? __('admin-panel::messages.export_pdf_no_criteria') : implode(' · ', $criteria) }}
    </p>

    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @class(['end' => $column->align() === 'end', 'center' => $column->align() === 'center'])>{{ $column->label() }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $index => $value)
                        <td @class(['end' => $columns[$index]->align() === 'end', 'center' => $columns[$index]->align() === 'center'])>{{ $value }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ count($columns) }}">{{ __('admin-panel::messages.export_pdf_empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
