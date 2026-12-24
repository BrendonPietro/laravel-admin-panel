{{-- List widget: $items (list of Dashboard\ListItem), $viewAllUrl, $emptyMessage. --}}
<x-admin-panel::widget :widget-key="$widgetKey" type="list" :title="$title" :poll-every="$pollEvery">
    @php($metaLabel ??= null)
    @if ($metaLabel !== null && ! $failed && collect($items)->contains(fn ($item) => (bool) $item->getMeta()))
        <x-slot:actions>
            {{-- Screen readers hear it with each figure instead. --}}
            <span class="ap-widget__meta-label" aria-hidden="true">{{ $metaLabel }}</span>
        </x-slot:actions>
    @endif

    @if ($failed)
        @include('admin-panel::dashboard.partials.failed')
    @elseif ($items === [])
        <x-admin-panel::empty-state
            class="ap-empty-state--compact"
            icon="inbox"
            :title="$emptyMessage ?? __('admin-panel::messages.widget_list_empty')"
        />
    @else
        <ul class="ap-widget-list" role="list">
            @foreach ($items as $item)
                <li class="ap-widget-list__item" wire:key="item-{{ $loop->index }}">
                    <div class="ap-widget-list__main">
                        @if ($item->getUrl())
                            <a href="{{ $item->getUrl() }}" class="ap-widget-list__title ap-widget-list__link">{{ $item->title }}</a>
                        @else
                            <span class="ap-widget-list__title">{{ $item->title }}</span>
                        @endif

                        @if ($item->getSubtitle())
                            <span class="ap-widget-list__subtitle">{{ $item->getSubtitle() }}</span>
                        @endif
                    </div>

                    @if ($item->getBadge() || $item->getMeta())
                        <div class="ap-widget-list__aside">
                            @if ($item->getMeta())
                                <span class="ap-widget-list__meta">
                                    @if ($metaLabel !== null)
                                        <span class="ap-sr-only">{{ $metaLabel }}</span>
                                    @endif
                                    {{ $item->getMeta() }}
                                </span>
                            @endif

                            @if ($item->getBadge())
                                <span class="ap-badge ap-badge--{{ $item->getBadgeTone() }}">{{ $item->getBadge() }}</span>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($viewAllUrl && ! $failed)
        <x-slot:footer>
            <a href="{{ $viewAllUrl }}" class="ap-widget__view-all">
                {{ __('admin-panel::messages.widget_view_all') }}
                <x-admin-panel::icon name="arrow-right" size="sm" />
            </a>
        </x-slot:footer>
    @endif
</x-admin-panel::widget>
