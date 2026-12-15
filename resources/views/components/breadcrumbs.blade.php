@props([
    // Each item: ['label' => string, 'url' => ?string]. The last one is the current page.
    // Two items in a row with the same label (a menu group named like its page) show once.
    'items' => [],
    'home' => true,
])

@php
    $crumbs = collect($items)
        ->map(fn ($item) => is_string($item) ? ['label' => $item, 'url' => null] : $item)
        ->reduce(function ($crumbs, array $crumb) {
            $previous = $crumbs->last();

            if ($previous !== null && mb_strtolower(trim((string) $previous['label'])) === mb_strtolower(trim((string) $crumb['label']))) {
                $crumbs->pop();
                $crumb['url'] = ($crumb['url'] ?? null) ?: ($previous['url'] ?? null);
            }

            return $crumbs->push($crumb);
        }, collect());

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
