@php
    $title = __('admin-panel::messages.audit_entry');
    $empty = '<span aria-hidden="true">—</span><span class="ap-sr-only">'.e(__('admin-panel::messages.audit_empty_value')).'</span>';
@endphp

<x-admin-panel::layout
    :title="$title"
    :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([['label' => __('admin-panel::messages.audit'), 'url' => route('admin-panel.audit.index')], $title])"
>
    <x-slot:actions>
        <x-admin-panel::button variant="outline" icon="chevron-left" :href="route('admin-panel.audit.index')">
            {{ __('admin-panel::messages.audit_back') }}
        </x-admin-panel::button>
    </x-slot:actions>

    <div class="ap-audit">
        <x-admin-panel::card :title="$present->event($log)">
            <dl class="ap-audit__summary">
                <div>
                    <dt>{{ __('admin-panel::messages.audit_when') }}</dt>
                    <dd>{{ $log->created_at->translatedFormat(__('admin-panel::messages.datetime_format')) }}</dd>
                </div>
                <div>
                    <dt>{{ __('admin-panel::messages.audit_who') }}</dt>
                    <dd>{{ $present->actor($log) }}</dd>
                </div>
                <div>
                    <dt>{{ __('admin-panel::messages.audit_record') }}</dt>
                    <dd>{!! $present->subject($log) !== '' ? e($present->subject($log)) : $empty !!}</dd>
                </div>
                <div>
                    <dt>{{ __('admin-panel::messages.audit_ip') }}</dt>
                    <dd>{!! $log->ip_address ? e($log->ip_address) : $empty !!}</dd>
                </div>
                <div class="ap-audit__wide">
                    <dt>{{ __('admin-panel::messages.audit_url') }}</dt>
                    <dd class="ap-audit__break">{!! $log->url ? e($log->url) : $empty !!}</dd>
                </div>
                <div class="ap-audit__wide">
                    <dt>{{ __('admin-panel::messages.audit_user_agent') }}</dt>
                    <dd class="ap-audit__break">{!! $log->user_agent ? e($log->user_agent) : $empty !!}</dd>
                </div>
            </dl>
        </x-admin-panel::card>

        @if ($changes !== [])
            <x-admin-panel::card :title="__('admin-panel::messages.audit_changes')">
                <div class="ap-audit__table">
                    <table class="ap-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin-panel::messages.audit_field') }}</th>
                                <th scope="col">{{ __('admin-panel::messages.audit_before') }}</th>
                                <th scope="col">{{ __('admin-panel::messages.audit_after') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($changes as $change)
                                <tr>
                                    <th scope="row" data-label="{{ __('admin-panel::messages.audit_field') }}">{{ $change['label'] }}</th>
                                    @if ($change['list'] && ($change['before'] !== null && $change['after'] !== null))
                                        <td data-label="{{ __('admin-panel::messages.audit_before') }}">{!! $change['before'] !== '' ? e($change['before']) : $empty !!}</td>
                                        <td data-label="{{ __('admin-panel::messages.audit_after') }}">
                                            {!! $change['after'] !== '' ? e($change['after']) : $empty !!}
                                            @if ($change['added'] !== [] || $change['removed'] !== [])
                                                <div class="ap-audit__list">
                                                    @foreach ($change['added'] as $item)
                                                        <span class="ap-badge ap-badge--success">
                                                            <span class="ap-sr-only">{{ __('admin-panel::messages.audit_added') }}:</span>
                                                            <span aria-hidden="true">+</span><span>{{ $item }}</span>
                                                        </span>
                                                    @endforeach
                                                    @foreach ($change['removed'] as $item)
                                                        <span class="ap-badge ap-badge--danger">
                                                            <span class="ap-sr-only">{{ __('admin-panel::messages.audit_removed') }}:</span>
                                                            <span aria-hidden="true">−</span><span>{{ $item }}</span>
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                    @else
                                        <td data-label="{{ __('admin-panel::messages.audit_before') }}">{!! $change['before'] !== null && $change['before'] !== '' ? e($change['before']) : $empty !!}</td>
                                        <td data-label="{{ __('admin-panel::messages.audit_after') }}">{!! $change['after'] !== null && $change['after'] !== '' ? e($change['after']) : $empty !!}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin-panel::card>
        @endif

        @if ($properties !== [])
            <x-admin-panel::card :title="__('admin-panel::messages.audit_properties')">
                <dl class="ap-audit__summary">
                    @foreach ($properties as $property)
                        <div>
                            <dt>{{ $property['label'] }}</dt>
                            <dd class="ap-audit__break">{!! $property['value'] !== '' ? e($property['value']) : $empty !!}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-admin-panel::card>
        @endif
    </div>
</x-admin-panel::layout>
