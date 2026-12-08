{{-- Footer of the table: result range, rows per page and page links. Expects $records, $tableId, $perPageOptions, $currentPerPage. --}}
@if ($records->total() > 0)
    @php
        $current = $records->currentPage();
        $last = $records->lastPage();
        // First, last and the pages around the current one; null marks a gap.
        $pages = collect([1, $current - 1, $current, $current + 1, $last])
            ->filter(fn ($page) => $page >= 1 && $page <= $last)
            ->unique()
            ->sort()
            ->values()
            ->reduce(function ($carry, $page) {
                $previous = end($carry);

                if ($previous !== false && $page - $previous > 1) {
                    $carry[] = $page - $previous === 2 ? $page - 1 : null;
                }

                $carry[] = $page;

                return $carry;
            }, []);
    @endphp

    <div class="ap-table-footer">
        <p class="ap-table-footer__summary">
            {{ __('admin-panel::messages.table_showing', ['from' => $records->firstItem(), 'to' => $records->lastItem(), 'total' => $records->total()]) }}
        </p>

        @if ($records->total() > $perPageOptions[0])
            <div class="ap-table-footer__per-page">
                <label for="{{ $tableId }}-per-page">{{ __('admin-panel::messages.table_per_page') }}</label>
                <select id="{{ $tableId }}-per-page" class="ap-input ap-select ap-select--sm" wire:model.live="perPage">
                    @foreach ($perPageOptions as $option)
                        <option value="{{ $loop->first ? 0 : $option }}" @selected($option === $currentPerPage)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if ($last > 1)
            <nav class="ap-pagination" aria-label="{{ __('admin-panel::messages.table_pagination') }}">
                <button type="button" class="ap-pagination__link" wire:click="previousPage" @disabled($current === 1) aria-label="{{ __('admin-panel::messages.table_previous') }}">
                    <x-admin-panel::icon name="chevron-left" size="sm" />
                </button>

                <span class="ap-pagination__compact">{{ __('admin-panel::messages.table_page_of', ['page' => $current, 'last' => $last]) }}</span>

                <ul class="ap-pagination__pages">
                    @foreach ($pages as $page)
                        <li>
                            @if ($page === null)
                                <span class="ap-pagination__gap" aria-hidden="true">…</span>
                            @elseif ($page === $current)
                                <span class="ap-pagination__link is-current" aria-current="page" aria-label="{{ __('admin-panel::messages.table_page', ['page' => $page]) }}">{{ $page }}</span>
                            @else
                                <button type="button" class="ap-pagination__link" wire:click="gotoPage({{ $page }})" aria-label="{{ __('admin-panel::messages.table_page', ['page' => $page]) }}">{{ $page }}</button>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <button type="button" class="ap-pagination__link" wire:click="nextPage" @disabled($current === $last) aria-label="{{ __('admin-panel::messages.table_next') }}">
                    <x-admin-panel::icon name="chevron-right" size="sm" />
                </button>
            </nav>
        @endif
    </div>
@endif
