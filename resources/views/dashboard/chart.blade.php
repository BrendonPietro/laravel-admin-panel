{{-- Chart widget: $chart (Dashboard\Chart), $filters (value => label). --}}
@php
    $payload = $failed ? null : $chart->toArray();
    $format = $failed ? null : $chart->getFormat();
@endphp

<x-admin-panel::widget :widget-key="$widgetKey" type="chart" :title="$title" :poll-every="$pollEvery">
    @if ($filters !== [])
        <x-slot:actions>
            <label class="ap-sr-only" for="ap-widget-{{ $widgetKey }}-filter">{{ __('admin-panel::messages.widget_filter') }}</label>
            <select
                id="ap-widget-{{ $widgetKey }}-filter"
                class="ap-input ap-select ap-widget__filter"
                wire:model.live="filter"
            >
                @foreach ($filters as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </x-slot:actions>
    @endif

    @if ($failed)
        @include('admin-panel::dashboard.partials.failed')
    @elseif ($chart->isEmpty())
        <x-admin-panel::empty-state
            class="ap-empty-state--compact"
            icon="chart-column"
            :title="__('admin-panel::messages.widget_chart_empty')"
        />
    @else
        {{--
            A new key when the data changes makes Livewire replace the element: the old
            chart is destroyed with it and the new one is drawn. wire:ignore keeps
            Livewire from touching the canvas Chart.js draws on in between.
        --}}
        <div
            class="ap-chart ap-chart--{{ $chart->type }}"
            wire:key="chart-{{ md5((string) json_encode($payload)) }}"
            wire:ignore
            x-data="apChart(@js($payload))"
            wire:loading.class="is-updating"
            wire:target="filter"
        >
            <canvas
                x-ref="canvas"
                role="img"
                aria-label="{{ __('admin-panel::messages.widget_chart_label', ['title' => $title, 'type' => __('admin-panel::messages.widget_chart_type_'.$chart->type)]) }}"
            ></canvas>
        </div>

        {{-- The same data for screen readers (in a hidden box: a table ignores width: 1px). --}}
        <div class="ap-sr-only">
            <table>
                <caption>{{ $title }}</caption>
                @if ($chart->type === \BrendonPietro\AdminPanel\Dashboard\Chart::DOUGHNUT)
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin-panel::messages.widget_chart_category') }}</th>
                            @foreach ($chart->getDatasets() as $dataset)
                                <th scope="col">{{ $dataset['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($chart->getLabels() as $index => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($chart->getDatasets() as $dataset)
                                    <td>{{ $format->format($dataset['data'][$index] ?? null) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @else
                    <thead>
                        <tr>
                            <td></td>
                            @foreach ($chart->getLabels() as $label)
                                <th scope="col">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($chart->getDatasets() as $dataset)
                            <tr>
                                <th scope="row">{{ $dataset['label'] }}</th>
                                @foreach ($chart->getLabels() as $index => $label)
                                    <td>{{ $format->format($dataset['data'][$index] ?? null) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @endif
            </table>
        </div>
    @endif
</x-admin-panel::widget>
