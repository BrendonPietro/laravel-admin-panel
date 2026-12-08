@props([
    // Each item: ['label' => string, 'url' => ?string]. The last one is the current page.
    'items' => [],
    'home' => true,
])

@php
    $crumbs = collect($items)->map(fn ($item) => is_string($item) ? ['label' => $item, 'url' => null] : $item)->values();

    if ($home && Route::has('admin-panel.dashboard')) {
        $crumbs->prepend(['label' => __('admin-panel::messages.home'), 'url' => route('admin-panel.dashboard'), 'home' => true]);
    }
@endphp

@if ($crumbs->isNotEmpty())
    <nav {{ $attributes->class('ap-breadcrumbs') }} aria-label="{{ __('admin-panel::messages.breadcrumbs') }}">
        <ol class="ap-breadcrumbs__list" role="list">
            @foreach ($crumbs as $crumb)
                <li class="ap-breadcrumbs__item">
                    @if (! $loop->first)
                        <x-admin-panel::icon name="chevron-right" size="xs" class="ap-breadcrumbs__separator" />
                    @endif

                    @if ($loop->last)
                        <span aria-current="page">{{ $crumb['label'] }}</span>
                    @elseif (! empty($crumb['url']))
                        <a href="{{ $crumb['url'] }}">
                            @if (! empty($crumb['home']))
                                <x-admin-panel::icon name="house" size="sm" />
                            @endif
                            {{ $crumb['label'] }}
                        </a>
                    @else
                        <span>{{ $crumb['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
