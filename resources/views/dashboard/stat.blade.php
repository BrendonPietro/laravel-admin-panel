{{-- Stat widget: $stat (Dashboard\Stat), $delta (?Dashboard\Delta), $sparkline (?Dashboard\Chart). --}}
<x-admin-panel::widget :widget-key="$widgetKey" type="stat" :title="$title" :poll-every="$pollEvery">
    @if ($failed)
        @include('admin-panel::dashboard.partials.failed')
    @else
        @if ($stat->getIcon())
            <span class="ap-stat__icon" aria-hidden="true">
                <x-admin-panel::icon :name="$stat->getIcon()" />
            </span>
        @endif

        <p class="ap-stat__value">
            @if ($stat->getUrl())
                {{-- The whole card follows the link. --}}
                <a href="{{ $stat->getUrl() }}" class="ap-stat__link">{{ $stat->formatted() }}</a>
            @else
                {{ $stat->formatted() }}
            @endif
        </p>

        @if ($delta || $stat->getDescription())
            <p class="ap-stat__meta">
                @if ($delta)
                    @php
                        $spoken = $delta->isNew
                            ? $delta->description()
                            : $delta->description().' ('.__('admin-panel::messages.widget_delta_previous', ['value' => $stat->previousFormatted()]).')';
                    @endphp
                    <span class="ap-stat__delta ap-stat__delta--{{ $delta->tone() }}">
                        <x-admin-panel::icon :name="$delta->icon()" size="sm" />
                        <span aria-hidden="true">{{ $delta->label() }}</span>
                        <span class="ap-sr-only">{{ $spoken }}</span>
                    </span>
                @endif

                @if ($stat->getDescription())
                    <span class="ap-stat__description">{{ $stat->getDescription() }}</span>
                @endif
            </p>
        @endif

        @if ($sparkline)
            {{-- Decorative: the change is already told by the delta. --}}
            <div
                class="ap-chart ap-chart--sparkline"
                wire:key="sparkline-{{ md5((string) json_encode($sparkline->toArray())) }}"
                wire:ignore
                x-data="apChart(@js($sparkline->toArray()))"
                aria-hidden="true"
            >
                <canvas x-ref="canvas"></canvas>
            </div>
        @endif
    @endif
</x-admin-panel::widget>
