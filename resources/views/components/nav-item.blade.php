@props(['item', 'gate', 'request'])

@php
    $active = $item->isActive($request);
    $badge = $item->getBadge();
@endphp

<li class="ap-nav__item">
    @if ($item->hasChildren())
        <div x-data="{ open: @js($active) }">
            <button
                type="button"
                @class(['ap-nav__link', 'is-active' => $active])
                x-on:click="open = ! open"
                x-bind:aria-expanded="open.toString()"
                aria-expanded="{{ $active ? 'true' : 'false' }}"
            >
                @if ($item->getIcon())
                    <x-admin-panel::icon :name="$item->getIcon()" />
                @endif
                <span class="ap-nav__label">{{ $item->label() }}</span>
                @if ($badge !== null)
                    <span class="ap-nav__badge">{{ $badge }}</span>
                @endif
                <x-admin-panel::icon name="chevron-down" size="sm" class="ap-nav__chevron" />
            </button>

            <ul class="ap-nav__list ap-nav__sublist" role="list" x-show="open" @unless ($active) x-cloak @endunless>
                @foreach ($item->visibleChildren($gate) as $child)
                    <x-admin-panel::nav-item :item="$child" :gate="$gate" :request="$request" />
                @endforeach
            </ul>
        </div>
    @else
        <a
            href="{{ $item->getUrl() }}"
            @class(['ap-nav__link', 'is-active' => $active])
            @if ($active) aria-current="page" @endif
            {{-- Menu entries only show a page, so they can be fetched before the click. --}}
            @if (\BrendonPietro\AdminPanel\Navigation\PageNavigation::covers($item->getUrl())) wire:navigate.hover @endif
        >
            @if ($item->getIcon())
                <x-admin-panel::icon :name="$item->getIcon()" />
            @endif
            <span class="ap-nav__label">{{ $item->label() }}</span>
            @if ($badge !== null)
                <span class="ap-nav__badge">{{ $badge }}</span>
            @endif
        </a>
    @endif
</li>
