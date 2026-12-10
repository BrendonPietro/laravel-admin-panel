{{--
    Skeleton of a lazy widget until it loads. It uses the loaded widget's own
    boxes (value, list rows, badge, filter) with grey bars inside, so it takes
    about the same height in any theme and the page does not jump.
--}}
<x-admin-panel::widget :widget-key="$widgetKey" :type="$type" :title="$title" busy>
    @if (($filters ?? []) !== [])
        <x-slot:actions>
            <select class="ap-input ap-select ap-widget__filter" disabled aria-hidden="true" tabindex="-1">
                <option>{{ reset($filters) }}</option>
            </select>
        </x-slot:actions>
    @endif

    <span class="ap-sr-only">{{ __('admin-panel::messages.loading') }}</span>

    @switch ($type)
        @case('stat')
            <div aria-hidden="true">
                <p class="ap-stat__value"><span class="ap-skeleton ap-widget__skeleton-text" style="width: 60%"></span></p>
                <p class="ap-stat__meta">
                    <span class="ap-stat__delta ap-skeleton ap-widget__skeleton-pill">&nbsp;</span>
                    <span class="ap-skeleton ap-widget__skeleton-text" style="width: 7rem"></span>
                </p>
                @if ($withSparkline ?? false)
                    <div class="ap-chart ap-chart--sparkline"><span class="ap-skeleton ap-widget__skeleton-fill"></span></div>
                @endif
            </div>
            @break

        @case('list')
            <ul class="ap-widget-list" aria-hidden="true">
                @for ($i = 0; $i < ($rows ?? 5); $i++)
                    <li class="ap-widget-list__item">
                        <div class="ap-widget-list__main">
                            <span class="ap-widget-list__title"><span class="ap-skeleton ap-widget__skeleton-text" style="width: {{ 70 - ($i % 3) * 12 }}%"></span></span>
                            <span class="ap-widget-list__subtitle"><span class="ap-skeleton ap-widget__skeleton-text" style="width: {{ 45 + ($i % 2) * 10 }}%"></span></span>
                        </div>
                        <div class="ap-widget-list__aside">
                            <span class="ap-widget-list__meta"><span class="ap-skeleton ap-widget__skeleton-text" style="width: 4rem"></span></span>
                            <span class="ap-badge ap-skeleton ap-widget__skeleton-pill">&nbsp;</span>
                        </div>
                    </li>
                @endfor
            </ul>
            @break

        @default
            <x-admin-panel::skeleton shape="rect" width="100%" class="ap-chart-skeleton" />
    @endswitch

    {{-- Shown by the panel's script if the request loading the widget fails (resources/js/widgets.js). --}}
    <template data-ap-widget-failed>
        @include('admin-panel::dashboard.partials.failed', ['lazy' => true])
    </template>

    @if ($viewAllUrl ?? null)
        <x-slot:footer>
            <span class="ap-widget__view-all" aria-hidden="true"><span class="ap-skeleton ap-widget__skeleton-text" style="width: 5rem"></span></span>
        </x-slot:footer>
    @endif
</x-admin-panel::widget>
