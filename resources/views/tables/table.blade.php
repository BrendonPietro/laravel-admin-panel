@php
    $hasBulk = $bulkActions !== [];
    $hasActions = $actions !== [];
    $toggleable = array_values(array_filter($allColumns, fn ($column) => $column->isToggleable()));
    $colspan = count($columns) + ($hasBulk ? 1 : 0) + ($hasActions ? 1 : 0);
    $firstColumn = $columns[0] ?? null;
    $filterMap = collect($filterList)->keyBy('name');
    $inSight = $filtersInSight && $filterList !== [];
    // On phones: all the filters behind a "Filters" button, or those not marked
    // primary() under "More filters".
    $behindButton = $inSight && $filtersOnPhones === 'button';
    $hasPrimary = $inSight && ! $behindButton && array_filter($filterList, fn ($filter) => $filter->isPrimary()) !== [];
    $secondary = $hasPrimary ? array_values(array_filter($filterList, fn ($filter) => ! $filter->isPrimary())) : [];
    $activeSecondary = count(array_filter($secondary, fn ($filter) => array_key_exists($filter->name, $activeFilters)));
    // The secondary actions fold under "More" on phones, when there are a few.
    $isMain = fn ($action) => in_array($action->getVariant(), ['ghost', 'primary'], true);
    $mainActions = array_values(array_filter($headerActions, $isMain));
    $otherActions = array_values(array_filter($headerActions, fn ($action) => ! $isMain($action)));
    $folds = (count($toggleable) > 0) + ($exportFormats !== []) + count($otherActions) > 1;
@endphp

{{-- The x-data must not change while the filters are in sight, or Alpine starts it over and a phone's open filters close. --}}
<div class="ap-table-card" id="{{ $tableId }}" x-data="{ filtersOpen: @js(! $inSight && $activeFilters !== []), more: false }" @if ($exportsPending) wire:poll.3s="checkExports" @endif>
    {{-- Toolbar: search, filters, columns, header actions --}}
    <div class="ap-table-toolbar">
        @if ($searchable)
            <div class="ap-table-search">
                <label for="{{ $tableId }}-search" class="ap-sr-only">{{ __('admin-panel::messages.table_search_label') }}</label>
                <x-admin-panel::icon name="search" size="sm" class="ap-table-search__icon" />
                <input
                    type="search"
                    id="{{ $tableId }}-search"
                    class="ap-input ap-table-search__input"
                    placeholder="{{ $searchPlaceholder ?? __('admin-panel::messages.table_search') }}"
                    autocomplete="off"
                    maxlength="100"
                    wire:model.live.debounce.400ms="search"
                >
            </div>
        @endif

        <div class="ap-table-toolbar__buttons">
            @if ($filterList !== [] && ! $inSight)
                <button
                    type="button"
                    class="ap-btn ap-btn--outline"
                    x-on:click="filtersOpen = ! filtersOpen"
                    x-bind:aria-expanded="filtersOpen.toString()"
                    aria-controls="{{ $tableId }}-filters"
                >
                    <x-admin-panel::icon name="funnel" size="sm" />
                    {{ __('admin-panel::messages.table_filters') }}
                    @if ($activeFilters !== [])
                        <span class="ap-table-count">{{ count($activeFilters) }}</span>
                    @endif
                </button>
            @endif

            @if ($behindButton)
                <button
                    type="button"
                    class="ap-btn ap-btn--outline ap-table-toolbar__filters"
                    x-on:click="more = ! more"
                    x-bind:aria-expanded="more.toString()"
                    aria-expanded="false"
                    aria-controls="{{ $tableId }}-filters"
                >
                    <x-admin-panel::icon name="funnel" size="sm" />
                    {{ __('admin-panel::messages.table_filters') }}
                    @if ($activeFilters !== [])
                        <span class="ap-table-count">{{ count($activeFilters) }}</span>
                    @endif
                </button>
            @endif

            <div @class(['ap-table-more', 'ap-table-more--folds' => $folds]) x-data="{ open: false }" x-on:keydown.escape="if (open) { open = false; $refs.toggle.focus() }">
            @if ($folds)
                <button
                    type="button"
                    class="ap-btn ap-btn--outline ap-table-more__toggle"
                    x-ref="toggle"
                    x-on:click="open = ! open"
                    x-bind:aria-expanded="open.toString()"
                    aria-expanded="false"
                    aria-controls="{{ $tableId }}-more"
                >
                    <x-admin-panel::icon name="ellipsis" size="sm" />
                    {{ __('admin-panel::messages.table_more') }}
                </button>
            @endif
            <div class="ap-table-more__panel" id="{{ $tableId }}-more" x-bind:class="{ 'is-open': open }">
            @if (count($toggleable) > 0)
                <div @class(['ap-popover', 'ap-table-columns-menu--wide' => $cardLines !== []]) x-data="{ open: false }" x-on:keydown.escape.stop="open = false; $refs.button.focus()" x-on:click.outside="open = false">
                    <button
                        type="button"
                        class="ap-btn ap-btn--outline"
                        x-ref="button"
                        x-on:click="open = ! open"
                        x-bind:aria-expanded="open.toString()"
                        aria-controls="{{ $tableId }}-columns"
                    >
                        <x-admin-panel::icon name="sliders-horizontal" size="sm" />
                        {{ __('admin-panel::messages.table_columns') }}
                    </button>
                    <div class="ap-popover__panel" id="{{ $tableId }}-columns" x-show="open" x-cloak x-transition:enter-start="ap-popover__panel--closed" x-transition:leave-end="ap-popover__panel--closed">
                        <fieldset class="ap-table-columns">
                            <legend class="ap-sr-only">{{ __('admin-panel::messages.table_columns') }}</legend>
                            @foreach ($toggleable as $column)
                                <label class="ap-check" wire:key="column-toggle-{{ $column->name }}">
                                    <input
                                        type="checkbox"
                                        class="ap-check__input"
                                        @checked(! in_array($column->name, $hiddenColumns, true))
                                        wire:click="toggleColumn(@js($column->name))"
                                    >
                                    <span>{{ $column->label() }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" wire:click="resetColumns">
                            {{ __('admin-panel::messages.table_reset_columns') }}
                        </button>
                    </div>
                </div>
            @endif

            @if ($exportFormats !== [])
                <div class="ap-popover" x-data="{ open: false }" x-on:keydown.escape.stop="open = false; $refs.button.focus()" x-on:click.outside="open = false">
                    <button
                        type="button"
                        class="ap-btn ap-btn--outline"
                        x-ref="button"
                        x-on:click="open = ! open"
                        x-bind:aria-expanded="open.toString()"
                        aria-controls="{{ $tableId }}-export"
                        wire:loading.attr="aria-busy"
                        wire:target="export"
                    >
                        <x-admin-panel::icon name="download" size="sm" wire:loading.remove wire:target="export" />
                        <x-admin-panel::spinner size="sm" decorative wire:loading wire:target="export" />
                        {{ __('admin-panel::messages.export') }}
                        @if ($exportsPending)
                            <span class="ap-table-count" title="{{ __('admin-panel::messages.export_in_progress') }}">…</span>
                        @endif
                    </button>
                    <div class="ap-popover__panel ap-table-export" id="{{ $tableId }}-export" x-show="open" x-cloak x-transition:enter-start="ap-popover__panel--closed" x-transition:leave-end="ap-popover__panel--closed">
                        <p class="ap-table-export__hint">{{ __('admin-panel::messages.export_hint') }}</p>
                        @foreach ($exportFormats as $format)
                            <button type="button" class="ap-table-export__option" wire:click="export(@js($format))" x-on:click="open = false" wire:loading.attr="disabled" wire:target="export">
                                <x-admin-panel::icon :name="$format === 'pdf' ? 'file-text' : 'file-spreadsheet'" size="sm" />
                                <span>{{ __('admin-panel::messages.export_format_'.$format) }}</span>
                            </button>
                        @endforeach
                        <a href="{{ route('admin-panel.exports.index') }}" class="ap-table-export__link">{{ __('admin-panel::messages.export_my_exports') }}</a>
                    </div>
                </div>
            @endif

            @foreach ($otherActions as $action)
                <x-admin-panel::button :href="$action->getUrl(null)" :variant="$action->getVariant()" :icon="$action->getIcon()">
                    {{ $action->label() }}
                </x-admin-panel::button>
            @endforeach
            </div>
            </div>

            @foreach ($mainActions as $action)
                <x-admin-panel::button :href="$action->getUrl(null)" variant="primary" :icon="$action->getIcon()">
                    {{ $action->label() }}
                </x-admin-panel::button>
            @endforeach
        </div>
    </div>

    {{-- Filters --}}
    @if ($inSight)
        <div @class(['ap-table-filterbar', 'ap-table-filterbar--behind' => $behindButton, 'is-filtered' => $isFiltered]) id="{{ $tableId }}-filters" x-bind:class="{ 'is-shown': more }">
            <div class="ap-table-filterbar__grid">
                @foreach ($filterList as $filter)
                    <div
                        @class([
                            'ap-table-filterbar__item',
                            'ap-table-filterbar__item--wide' => $filter instanceof \BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter,
                            'ap-table-filterbar__item--secondary' => in_array($filter, $secondary, true),
                        ])
                        x-bind:class="{ 'is-shown': more }"
                        wire:key="filter-{{ $filter->name }}"
                    >
                        @include($filter->view(), [
                            'filter' => $filter,
                            'model' => 'filters.'.$filter->name,
                            'id' => $tableId.'-filter-'.\Illuminate\Support\Str::slug($filter->name),
                            'value' => $activeFilters[$filter->name] ?? null,
                        ])
                    </div>
                @endforeach
            </div>

            @if ($secondary !== [] || $isFiltered)
                <div @class(['ap-table-filterbar__actions', 'ap-table-filterbar__actions--phones' => ! $isFiltered])>
                    @if ($secondary !== [])
                        <button type="button" class="ap-btn ap-btn--outline ap-btn--sm ap-table-filterbar__more" x-on:click="more = ! more" x-bind:aria-expanded="more.toString()" aria-controls="{{ $tableId }}-filters">
                            <x-admin-panel::icon name="funnel" size="sm" />
                            <span x-show="! more">{{ __('admin-panel::messages.table_more_filters') }}</span>
                            <span x-show="more" x-cloak>{{ __('admin-panel::messages.table_fewer_filters') }}</span>
                            @if ($activeSecondary > 0)
                                <span class="ap-table-count">{{ $activeSecondary }}</span>
                            @endif
                        </button>
                    @endif
                    @if ($isFiltered)
                        <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" wire:click="clearSearchAndFilters">
                            <x-admin-panel::icon name="x" size="sm" />
                            {{ __('admin-panel::messages.table_clear_filters') }}
                        </button>
                    @endif
                </div>
            @endif
        </div>
    @elseif ($filterList !== [])
        <div class="ap-table-filters" id="{{ $tableId }}-filters" x-show="filtersOpen" x-cloak>
            <div class="ap-grid">
                @foreach ($filterList as $filter)
                    <div class="ap-col-12 ap-col-md-6 ap-col-lg-4" wire:key="filter-{{ $filter->name }}">
                        @include($filter->view(), [
                            'filter' => $filter,
                            'model' => 'filters.'.$filter->name,
                            'id' => $tableId.'-filter-'.\Illuminate\Support\Str::slug($filter->name),
                            'value' => $activeFilters[$filter->name] ?? null,
                        ])
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- With the filters in sight, their values are on screen already. --}}
    @if ($activeFilters !== [] && ! $inSight)
        <div class="ap-table-chips">
            @foreach ($activeFilters as $name => $value)
                <span class="ap-chip" wire:key="filter-chip-{{ $name }}">
                    <span><span class="ap-table-chips__label">{{ $filterMap[$name]->label() }}:</span> {{ $filterMap[$name]->describe($value) }}</span>
                    <button
                        type="button"
                        class="ap-chip__remove"
                        wire:click="removeFilter(@js($name))"
                        aria-label="{{ __('admin-panel::messages.table_remove_filter', ['label' => $filterMap[$name]->label()]) }}"
                    >
                        <x-admin-panel::icon name="x" size="sm" />
                    </button>
                </span>
            @endforeach
            <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" wire:click="clearFilters">{{ __('admin-panel::messages.table_clear_filters') }}</button>
        </div>
    @endif

    {{-- Selection and bulk actions --}}
    @if ($hasBulk && $selectedCount > 0)
        <div class="ap-table-bulk" role="region" aria-label="{{ __('admin-panel::messages.table_bulk_actions') }}">
            <div class="ap-table-bulk__info">
                @if ($selectsAllMatching)
                    <strong>{{ __('admin-panel::messages.table_all_selected', ['count' => $records->total()]) }}</strong>
                @else
                    <strong>{{ trans_choice('admin-panel::messages.table_selected', $selectedCount, ['count' => $selectedCount]) }}</strong>
                    @if ($pageSelected && $records->total() > count($pageKeys))
                        <button type="button" class="ap-link-button" wire:click="selectAllMatching">
                            {{ __('admin-panel::messages.table_select_all_matching', ['count' => $records->total()]) }}
                        </button>
                    @endif
                @endif
                <button type="button" class="ap-link-button" wire:click="clearSelection">{{ __('admin-panel::messages.table_clear_selection') }}</button>
            </div>
            <div class="ap-table-bulk__actions">
                @foreach ($bulkActions as $action)
                    @php($confirmation = $action->getConfirmation($selectedCount, $selectsAllMatching))
                    <x-admin-panel::button
                        size="sm"
                        :variant="$action->getVariant()"
                        :icon="$action->getIcon()"
                        wire:click="runBulkAction({{ \Illuminate\Support\Js::from($action->name) }})"
                        wire:target="runBulkAction({{ \Illuminate\Support\Js::from($action->name) }})"
                        :data-confirm="$confirmation['message'] ?? null"
                        :data-confirm-title="$confirmation['title'] ?? null"
                        :data-confirm-button="$confirmation['button'] ?? null"
                        :data-confirm-variant="$confirmation ? ($action->isDanger() ? 'danger' : 'primary') : null"
                    >
                        {{ $action->label() }}
                    </x-admin-panel::button>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Small screens: sort select (the header is hidden there) --}}
    @if ($sortableColumns !== [] && $records->isNotEmpty())
        <div class="ap-table-mobile-sort">
            <label for="{{ $tableId }}-sort" class="ap-label">{{ __('admin-panel::messages.table_sort_by') }}</label>
            <select id="{{ $tableId }}-sort" class="ap-input ap-select" x-on:change="$wire.sortUsing($event.target.value)">
                @if ($defaultSortLabel !== null)
                    <option value="" @selected($sortColumn === null)>{{ $defaultSortLabel }}</option>
                @elseif ($sortColumn === null)
                    <option value="" selected>—</option>
                @endif
                @foreach ($sortableColumns as $column)
                    @foreach (['asc', 'desc'] as $direction)
                        <option value="{{ $column->name }}:{{ $direction }}" @selected($sortColumn === $column->name && $sortDirection === $direction)>
                            {{ __('admin-panel::messages.table_sort_'.$direction, ['label' => $column->label()]) }}
                        </option>
                    @endforeach
                @endforeach
            </select>
        </div>
    @endif

    {{-- Announces the result count after searching or filtering --}}
    <div class="ap-sr-only" role="status" aria-live="polite">{{ trans_choice('admin-panel::messages.table_results', $records->total(), ['count' => $records->total()]) }}</div>

    <div class="ap-table-wrap" x-ap-fit-table wire:loading.delay.class="ap-table-wrap--loading">
        @if ($records->isEmpty())
            @if ($isFiltered)
                <x-admin-panel::empty-state icon="search" :title="__('admin-panel::messages.table_no_results_title')" :description="__('admin-panel::messages.table_no_results_description')">
                    <x-slot:actions>
                        <x-admin-panel::button variant="outline" wire:click="clearSearchAndFilters">{{ __('admin-panel::messages.table_clear_search_and_filters') }}</x-admin-panel::button>
                    </x-slot:actions>
                </x-admin-panel::empty-state>
            @else
                <x-admin-panel::empty-state :icon="$emptyIcon" :title="$emptyTitle" :description="$emptyDescription">
                    @if ($headerActions !== [])
                        <x-slot:actions>
                            @foreach ($headerActions as $action)
                                <x-admin-panel::button :href="$action->getUrl(null)" :icon="$action->getIcon()">{{ $action->label() }}</x-admin-panel::button>
                            @endforeach
                        </x-slot:actions>
                    @endif
                </x-admin-panel::empty-state>
            @endif
        @else
            <table @class(['ap-table', 'ap-table--stack', 'ap-table--compact' => $cardLines !== []])>
                @if ($tableLabel)
                    <caption class="ap-sr-only">{{ $tableLabel }}</caption>
                @endif
                <thead>
                    <tr>
                        @if ($hasBulk)
                            <th scope="col" class="ap-table__select">
                                <input
                                    type="checkbox"
                                    class="ap-check__input"
                                    aria-label="{{ __('admin-panel::messages.table_select_page') }}"
                                    @checked($pageSelected)
                                    x-effect="$el.indeterminate = @js($pagePartiallySelected)"
                                    wire:click="togglePage"
                                >
                            </th>
                        @endif
                        @foreach ($columns as $column)
                            @php($sorted = $sortColumn === $column->name)
                            <th
                                scope="col"
                                class="{{ $column->cellClass() }}"
                                @if ($column->isSortable()) aria-sort="{{ $sorted ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif
                            >
                                @if ($column->isSortable())
                                    <button type="button" class="ap-table__sort" wire:click="sortBy(@js($column->name))">
                                        {{ $column->label() }}
                                        <x-admin-panel::icon :name="$sorted ? ($sortDirection === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down'" size="sm" class="ap-table__sort-icon" />
                                    </button>
                                @else
                                    {{ $column->label() }}
                                @endif
                            </th>
                        @endforeach
                        @if ($hasActions)
                            <th scope="col" class="ap-table__actions"><span class="ap-sr-only">{{ __('admin-panel::messages.table_actions') }}</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($records as $record)
                        @php($key = $recordKey($record))
                        <tr wire:key="row-{{ $key }}" @class(['is-selected' => $selectsAllMatching || in_array($key, $selected, true)])>
                            @if ($hasBulk)
                                <td class="ap-table__select">
                                    <input
                                        type="checkbox"
                                        class="ap-check__input"
                                        value="{{ $key }}"
                                        aria-label="{{ __('admin-panel::messages.table_select_row', ['label' => $firstColumn ? ($firstColumn->text($record) ?: $key) : $key]) }}"
                                        wire:model.live="selected"
                                        @disabled($selectsAllMatching)
                                    >
                                </td>
                            @endif
                            @foreach ($columns as $column)
                                <td class="{{ $column->cellClass() }}" data-label="{{ $column->label() }}">{{ $column->render($record) }}</td>
                            @endforeach
                            @if ($cardLines !== [])
                                {{-- Phones only: the cells above give way to these lines. --}}
                                <td class="ap-table__card">
                                    @foreach ($cardLines as $line)
                                        <div class="ap-table__card-line">
                                            @foreach ($line as $column)
                                                @php($content = $column->render($record)->toHtml())
                                                @continue(trim($content) === '')
                                                <span class="ap-table__card-item"><span class="ap-sr-only">{{ $column->label() }}: </span>{!! $content !!}</span>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </td>
                            @endif
                            @if ($hasActions)
                                <td class="ap-table__actions">
                                    <div class="ap-table__actions-group">
                                        @foreach ($actions as $action)
                                            @continue(! $action->isVisible($record))
                                            @php($url = $action->getUrl($record))
                                            @php($confirmation = $action->confirmationFor($record))
                                            @php($label = $action->labelFor($record))
                                            @php($icon = $action->iconFor($record))
                                            {{-- An icon alone, named for screen readers and in a tooltip; or with its text on the cards of a phone. --}}
                                            @php($labelled = $icon !== null && $action->showsTextOnPhones())
                                            @if ($url !== null)
                                                <a
                                                    href="{{ $url }}"
                                                    @class(['ap-btn', 'ap-btn--sm', 'ap-btn--'.$action->getVariant(), 'ap-btn--icon' => $icon !== null && ! $labelled, 'ap-table__labelled' => $labelled])
                                                    @if ($icon !== null) aria-label="{{ $label }}" title="{{ $label }}" @endif
                                                    @if ($action->opensInNewTab()) target="_blank" rel="noopener" @endif
                                                >
                                                    @if ($icon !== null)
                                                        <x-admin-panel::icon :name="$icon" size="sm" />
                                                    @endif
                                                    @if ($icon === null)
                                                        {{ $label }}
                                                    @elseif ($labelled)
                                                        <span class="ap-table__labelled-text">{{ $label }}</span>
                                                    @endif
                                                </a>
                                            @elseif ($action->hasHandler())
                                                <x-admin-panel::button
                                                    size="sm"
                                                    :variant="$action->getVariant()"
                                                    :icon="$icon"
                                                    :class="$labelled ? 'ap-table__labelled' : ''"
                                                    wire:click="runAction({{ \Illuminate\Support\Js::from($action->name) }}, {{ \Illuminate\Support\Js::from($key) }})"
                                                    wire:target="runAction({{ \Illuminate\Support\Js::from($action->name) }}, {{ \Illuminate\Support\Js::from($key) }})"
                                                    :aria-label="$icon !== null ? $label : null"
                                                    :title="$icon !== null ? $label : null"
                                                    :data-confirm="$confirmation['message'] ?? null"
                                                    :data-confirm-title="$confirmation['title'] ?? null"
                                                    :data-confirm-button="$confirmation['button'] ?? null"
                                                    :data-confirm-variant="$confirmation ? ($action->isDanger() ? 'danger' : 'primary') : null"
                                                >
                                                    @if ($icon === null)
                                                        {{ $label }}
                                                    @elseif ($labelled)
                                                        <span class="ap-table__labelled-text">{{ $label }}</span>
                                                    @endif
                                                </x-admin-panel::button>
                                            @endif
                                        @endforeach
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @include('admin-panel::tables.pagination')
</div>
