@php
    $registry = app(\BrendonPietro\AdminPanel\Dashboard\WidgetRegistry::class);
    $widgets = $registry->visible();
    $userName = auth()->user()?->name;
@endphp

<x-admin-panel::layout :title="__('admin-panel::messages.dashboard')">
    <h1 class="ap-sr-only">{{ __('admin-panel::messages.dashboard') }}</h1>

    @if ($widgets !== [])
        <div class="ap-grid ap-dashboard">
            @foreach ($widgets as $widget)
                <div class="{{ $widget::gridClasses() }}" wire:key="widget-{{ $widget::key() }}">
                    @livewire($widget, $widget::isLazy() ? ['lazy' => true] : [], key('widget-'.$widget::key()))
                </div>
            @endforeach
        </div>
    @else
        <div class="ap-grid">
            <x-admin-panel::card class="ap-col-12 ap-col-xl-8">
                <x-admin-panel::empty-state
                    icon="layout-dashboard"
                    :title="$userName ? __('admin-panel::messages.welcome_title', ['name' => $userName]) : __('admin-panel::messages.welcome_guest')"
                    :description="$registry->all() === [] ? __('admin-panel::messages.dashboard_empty') : __('admin-panel::messages.dashboard_empty_permissions')"
                />
            </x-admin-panel::card>
        </div>
    @endif
</x-admin-panel::layout>
