<?php

namespace BrendonPietro\AdminPanel\Tables;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Exports\TableExport;
use BrendonPietro\AdminPanel\Exports\TableExportWriter;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Jobs\GenerateExport;
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use BrendonPietro\AdminPanel\Models\Export;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\Filter;
use BrendonPietro\AdminPanel\Tables\Filters\SearchSelectFilter;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use LogicException;

/**
 * Livewire data table: search, filters, sorting, pagination, row and bulk
 * actions, and columns the user can show or hide.
 *
 *     class ProductsTable extends TableComponent
 *     {
 *         protected ?string $defaultSort = 'name';
 *
 *         protected function query(): Builder
 *         {
 *             return Product::query()->with('category');
 *         }
 *
 *         protected function columns(): array
 *         {
 *             return [
 *                 Column::make('name', __('products.name'))->searchable()->sortable(),
 *                 Column::make('price', __('products.price'))->money()->sortable(),
 *             ];
 *         }
 *     }
 *
 * The search, sort, filters and page live in the URL; everything read from it
 * is checked against the declared columns and filters before it reaches the query.
 */
abstract class TableComponent extends Component
{
    use InteractsWithFeedback;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $sort = '';

    #[Url(as: 'dir', except: '')]
    public string $direction = '';

    /** @var array<string, mixed> */
    #[Url(except: [])]
    public array $filters = [];

    #[Url(as: 'per_page', except: 0)]
    public int $perPage = 0;

    /** @var list<string> */
    public array $selected = [];

    public bool $selectsAllMatching = false;

    /** @var list<string> */
    public array $hiddenColumns = [];

    /** @var list<int> Exports of this user being written in the queue. */
    #[Locked]
    public array $pendingExports = [];

    /**
     * Shows the filters above the table at all times, instead of behind the
     * "Filters" button; null follows admin-panel.tables.filters_in_sight. See
     * Filter::primary() for phones.
     */
    protected ?bool $filtersInSight = null;

    /** Column sorted when the user has not chosen one. */
    protected ?string $defaultSort = null;

    protected string $defaultDirection = 'asc';

    /** @var list<int> The first one is the default. */
    protected array $perPageOptions = [15, 30, 50, 100];

    protected int $searchMaxLength = 100;

    /** @var array<string, Column>|null */
    private ?array $columnCache = null;

    /** @var array<string, Filter>|null */
    private ?array $filterCache = null;

    // To implement --------------------------------------------------------------

    abstract protected function query(): Builder;

    /**
     * @return list<Column>
     */
    abstract protected function columns(): array;

    /**
     * On phones, a compact card per record instead of the list of label and value
     * pairs. Each entry is a line of the card, its values spread from start to
     * end; a value is the name of a column, or a Column made only for the card.
     * The first line is the headline. Off with an empty list, the default.
     *
     *     return [
     *         ['name', 'price'],
     *         ['status', Column::make('stock', __('products.stock'))->number()],
     *     ];
     *
     * What goes on the card is the table's choice: the columns menu, which
     * phones then don't offer, only changes the table.
     *
     * @return list<list<string|Column>>
     */
    protected function compactCard(): array
    {
        return [];
    }

    /**
     * @return list<Filter>
     */
    protected function filters(): array
    {
        return [];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [];
    }

    /**
     * @return list<BulkAction>
     */
    protected function bulkActions(): array
    {
        return [];
    }

    /**
     * Links shown in the toolbar and in the empty state, e.g. "New product".
     * Their url() closures receive no record.
     *
     * @return list<Action>
     */
    protected function headerActions(): array
    {
        return [];
    }

    /**
     * Accessible name of the table (a visually hidden caption).
     */
    /**
     * Turns on the Export menu (Excel, CSV, PDF): return TableExport::make('products.export').
     */
    protected function exporting(): ?TableExport
    {
        return null;
    }

    protected function label(): ?string
    {
        return null;
    }

    /**
     * What the search looks for, e.g. "Name or e-mail". Null: "Search…".
     */
    protected function searchPlaceholder(): ?string
    {
        return null;
    }

    /**
     * Name of an order that is not one column (no $defaultSort, the order set by
     * filteredQuery()): offered in the small-screen sort select, to go back to it.
     */
    protected function defaultSortLabel(): ?string
    {
        return null;
    }

    protected function emptyStateTitle(): string
    {
        return (string) __('admin-panel::messages.table_empty_title');
    }

    protected function emptyStateDescription(): ?string
    {
        return null;
    }

    protected function emptyStateIcon(): string
    {
        return 'inbox';
    }

    /**
     * Identifies the table in the session (shown columns).
     */
    protected function tableKey(): string
    {
        return Str::slug(str_replace('\\', '-', static::class));
    }

    protected function recordKey(mixed $record): string
    {
        return (string) $record->getKey();
    }

    // Lifecycle -------------------------------------------------------------------

    public function mount(): void
    {
        $this->hiddenColumns = $this->sanitizeHiddenColumns(
            session()->get($this->sessionKey('hidden_columns'), $this->defaultHiddenColumns()),
        );

        $this->cleanState();
    }

    public function updatedSearch(): void
    {
        $this->search = Str::limit(trim($this->search), $this->searchMaxLength, '');
        $this->selectsAllMatching = false;
        $this->resetPage();
    }

    public function updatedFilters(): void
    {
        $this->filters = $this->activeFilterValues();
        $this->selectsAllMatching = false;
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, $this->perPageOptions, true) && $this->perPage !== $this->perPageOptions[0] ? $this->perPage : 0;
        $this->resetPage();
    }

    public function updatedSelected(): void
    {
        $this->selected = array_values(array_unique(array_filter(array_map('strval', $this->selected), fn (string $key) => $key !== '')));
        $this->selectsAllMatching = false;
    }

    // Actions called from the view ----------------------------------------------------

    public function sortBy(string $name): void
    {
        $column = $this->sortableColumn($name);

        if ($column === null) {
            return;
        }

        [$current, $direction] = $this->currentSort();
        $direction = $current === $name && $direction === 'asc' ? 'desc' : 'asc';

        $this->applySort($name, $direction);
    }

    /**
     * From the small-screen sort select: "name:desc".
     */
    public function sortUsing(string $value): void
    {
        // Back to the order of a table that names it (defaultSortLabel()).
        if ($value === '') {
            $this->sort = '';
            $this->direction = '';
            $this->resetPage();

            return;
        }

        [$name, $direction] = array_pad(explode(':', $value, 2), 2, 'asc');

        if ($this->sortableColumn($name) !== null) {
            $this->applySort($name, $direction === 'desc' ? 'desc' : 'asc');
        }
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->updatedSearch();
    }

    public function clearFilters(): void
    {
        $this->filters = [];
        $this->updatedFilters();
    }

    public function removeFilter(string $name): void
    {
        unset($this->filters[$name]);
        $this->updatedFilters();
    }

    public function clearSearchAndFilters(): void
    {
        $this->search = '';
        $this->clearFilters();
    }

    /**
     * A shortcut of a date range ("this week"); the one in use clears it.
     */
    public function applyFilterShortcut(string $name, string $shortcut): void
    {
        $filter = $this->filterMap()[$name] ?? null;
        $range = $filter instanceof DateRangeFilter ? ($filter->getShortcuts()[$shortcut] ?? null) : null;

        if ($range === null) {
            return;
        }

        if ($filter->normalize($this->filters[$name] ?? null) === $range) {
            $this->removeFilter($name);

            return;
        }

        $this->filters[$name] = $range;
        $this->updatedFilters();
    }

    /**
     * Options of a SearchSelectFilter for what the user typed.
     *
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    #[Renderless]
    public function searchFilterOptions(string $name, string $term = ''): array
    {
        $filter = $this->filterMap()[$name] ?? null;

        abort_unless($filter instanceof SearchSelectFilter, 404);

        return $filter->options($term);
    }

    public function toggleColumn(string $name): void
    {
        $column = $this->columnMap()[$name] ?? null;

        if ($column === null || ! $column->isToggleable()) {
            return;
        }

        $hidden = in_array($name, $this->hiddenColumns, true)
            ? array_diff($this->hiddenColumns, [$name])
            : [...$this->hiddenColumns, $name];

        $this->storeHiddenColumns($hidden);
    }

    public function resetColumns(): void
    {
        $this->storeHiddenColumns($this->defaultHiddenColumns());
    }

    /**
     * Selects (or, when all are selected, deselects) the rows of the current page.
     */
    public function togglePage(): void
    {
        $keys = $this->pageKeys();
        $allSelected = $keys !== [] && array_diff($keys, $this->selected) === [];

        $this->selected = $allSelected
            ? array_values(array_diff($this->selected, $keys))
            : array_values(array_unique([...$this->selected, ...$keys]));
        $this->selectsAllMatching = false;
    }

    public function selectAllMatching(): void
    {
        $this->selectsAllMatching = true;
        $this->selected = $this->pageKeys();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectsAllMatching = false;
    }

    public function runAction(string $name, string $key): void
    {
        $action = $this->findAction($this->actions(), $name);

        // Only rows the table's query can see; visibility is checked again here.
        $record = $this->query()->whereKey($key)->first();

        abort_if($record === null || ! $action->hasHandler() || ! $action->isVisible($record), 403);

        $action->run($record);
    }

    public function runBulkAction(string $name): void
    {
        $action = $this->findAction($this->bulkActions(), $name);

        abort_if(! $action->hasHandler() || ! $action->isVisible(), 403);

        $records = $this->selectedRecords();

        if ($records->isNotEmpty()) {
            $action->run($records);
        }

        $this->clearSelection();
    }

    // Export --------------------------------------------------------------------------

    /**
     * Downloads the rows of the current search, filters and sort, with the
     * visible columns. Large exports go to the queue; the file downloads
     * when it is ready (see checkExports()).
     */
    public function export(string $format): mixed
    {
        $options = $this->exportOptionsFor($format);
        $total = $this->exportQuery()->count();

        if ($total === 0) {
            $this->toast('warning', __('admin-panel::messages.export_empty'));

            return null;
        }

        $pdfLimit = (int) config('admin-panel.exports.pdf_max_rows', 2000);

        if ($format === 'pdf' && $total > $pdfLimit) {
            $this->toast('error', __('admin-panel::messages.export_pdf_too_many', ['max' => number_format($pdfLimit, 0, '', (string) __('admin-panel::messages.thousands_separator'))]));

            return null;
        }

        $user = AdminPanel::user();

        if ($total > (int) config('admin-panel.exports.queue_after_rows', 1000)) {
            $export = Export::query()->create([
                'user_id' => $user?->getAuthIdentifier() === null ? null : (string) $user->getAuthIdentifier(),
                'user_name' => $this->exportUserName(),
                'title' => mb_substr($this->exportTitle($options), 0, 255),
                'format' => $format,
                'file_name' => $this->exportFileName($options, $format),
                'disk' => (string) config('admin-panel.exports.disk', 'local'),
                'status' => Export::PENDING,
                'total_rows' => $total,
            ]);

            app(Dispatcher::class)->dispatch(new GenerateExport($export, static::class, $this->exportState()));

            $this->pendingExports[] = $export->id;
            $this->toast('info', __('admin-panel::messages.export_queued'));

            return null;
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'ap-export');
        $writer = $this->exportWriter($options);
        $rows = $writer->write($format, $path);
        $this->auditExport($writer, $format, $rows);

        return response()->download($path, $this->exportFileName($options, $format))->deleteFileAfterSend();
    }

    /**
     * Polled while exports run in the queue: downloads the one that is ready.
     */
    public function checkExports(): mixed
    {
        if ($this->pendingExports === []) {
            return null;
        }

        $user = AdminPanel::user();
        $exports = Export::query()
            ->whereKey($this->pendingExports)
            ->where('user_id', $user ? (string) $user->getAuthIdentifier() : null)
            ->get();

        $this->pendingExports = array_values($exports->filter(fn (Export $export) => $export->isRunning())->modelKeys());

        foreach ($exports as $export) {
            if ($export->status === Export::FAILED) {
                $this->toast('error', $export->message ?? __('admin-panel::messages.export_failed'));
            }
        }

        $ready = $exports->first(fn (Export $export) => $export->status === Export::COMPLETED);

        if ($ready !== null) {
            $this->toast('success', __('admin-panel::messages.export_ready', ['name' => $ready->file_name]));
            $this->redirect(route('admin-panel.exports.download', $ready));
        }

        return null;
    }

    /**
     * Writes a queued export (called by the GenerateExport job).
     */
    protected function generateQueuedExport(Export $export): void
    {
        $options = $this->exporting() ?? throw new LogicException(static::class.' has no exporting() options.');
        $path = (string) tempnam(sys_get_temp_dir(), 'ap-export');

        try {
            $writer = $this->exportWriter($options);
            $rows = $writer->write($export->format, $path);

            $stored = trim((string) config('admin-panel.exports.directory', 'admin-panel/exports'), '/').'/'.Str::uuid().'/'.$export->file_name;
            $stream = fopen($path, 'r');
            Storage::disk($export->disk)->put($stored, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            @unlink($path);
        }

        $export->forceFill([
            'status' => Export::COMPLETED,
            'path' => $stored,
            'total_rows' => $rows,
            'finished_at' => now(),
        ])->save();

        $this->auditExport($writer, $export->format, $rows);
    }

    /**
     * The filtered query in a stable order, read in chunks by exports.
     */
    protected function exportQuery(): Builder
    {
        $query = $this->filteredQuery();

        if (empty($query->getQuery()->orders)) {
            $query->orderBy($query->getModel()->getQualifiedKeyName());
        }

        return $query;
    }

    protected function exportWriter(TableExport $options): TableExportWriter
    {
        return new TableExportWriter(
            title: $this->exportTitle($options),
            columns: array_values(array_filter($this->visibleColumns(), fn (Column $column) => $column->isExportable())),
            records: $this->exportQuery()->lazy(max(1, (int) config('admin-panel.exports.chunk_size', 500))),
            criteria: $this->exportCriteria(),
            generatedBy: $this->exportUserName(),
            generatedAt: now(),
            landscapeAfter: $options->getLandscapeAfter(),
        );
    }

    /**
     * The search and filters in use, as text ("Status: Active").
     *
     * @return list<string>
     */
    protected function exportCriteria(): array
    {
        $criteria = [];
        $term = $this->searchTerm();

        if ($term !== '') {
            $criteria[] = (string) __('admin-panel::messages.export_criteria_search', ['term' => $term]);
        }

        foreach ($this->activeFilterValues() as $name => $value) {
            $filter = $this->filterMap()[$name];
            $criteria[] = $filter->label().': '.$filter->describe($value);
        }

        return $criteria;
    }

    /**
     * @return list<string> formats the signed-in user can export
     */
    protected function exportFormats(): array
    {
        $options = $this->exporting();

        return $options !== null && Gate::allows($options->permission()) ? $options->getFormats() : [];
    }

    private function exportOptionsFor(string $format): TableExport
    {
        $options = $this->exporting();

        abort_if($options === null || ! in_array($format, $options->getFormats(), true), 404);

        Gate::authorize($options->permission());

        return $options;
    }

    private function exportTitle(TableExport $options): string
    {
        return $options->getTitle() ?? $this->label() ?? (string) __('admin-panel::messages.export_default_title');
    }

    private function exportFileName(TableExport $options, string $format): string
    {
        $name = Str::slug($options->getFileName() ?? $this->exportTitle($options)) ?: 'export';

        return $name.'-'.now()->format('Y-m-d-His').'.'.$format;
    }

    private function exportUserName(): ?string
    {
        $user = AdminPanel::user();

        return $user ? ($user->name ?? $user->email ?? null) : null;
    }

    /**
     * The table's state for the queued export (search, filters, sort, columns and any public property of the table).
     *
     * @return array<string, mixed>
     */
    private function exportState(): array
    {
        return array_diff_key($this->all(), array_flip(['selected', 'selectsAllMatching', 'pendingExports', 'paginators']));
    }

    private function auditExport(TableExportWriter $writer, string $format, int $rows): void
    {
        // The "Record" column of the audit list: "Products · PDF · 14 rows".
        $label = trans_choice('admin-panel::messages.export_audit_label', $rows, [
            'table' => $writer->title,
            'format' => (string) __('admin-panel::messages.export_format_short_'.$format),
            'count' => Number::format($rows, locale: app()->getLocale()),
        ]);

        app(Auditor::class)->record('exported', properties: array_filter([
            'table' => $writer->title,
            'format' => (string) __('admin-panel::messages.export_format_'.$format),
            'rows' => $rows,
            'criteria' => $writer->criteria === [] ? null : implode(' · ', $writer->criteria),
        ], fn ($value) => $value !== null), label: $label);
    }

    // Query -------------------------------------------------------------------------

    /**
     * The table's query with the current search, filters and sort, unpaginated
     * (e.g. for exports).
     */
    protected function filteredQuery(): Builder
    {
        $query = $this->query();
        $term = $this->searchTerm();
        $searchable = array_filter($this->columnMap(), fn (Column $column) => $column->isSearchable());

        if ($term !== '' && $searchable !== []) {
            $query->where(function (Builder $query) use ($searchable, $term) {
                foreach ($searchable as $column) {
                    $column->applySearch($query, $term);
                }
            });
        }

        foreach ($this->activeFilterValues() as $name => $value) {
            $this->filterMap()[$name]->apply($query, $value);
        }

        [$sort, $direction] = $this->currentSort();

        if ($sort !== null) {
            $this->columnMap()[$sort]->applySort($query, $direction);

            // Ties (e.g. entries of the same second) keep a stable order across pages.
            $query->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
        }

        return $query;
    }

    protected function selectedRecords(): Collection
    {
        if ($this->selectsAllMatching) {
            return $this->filteredQuery()->get();
        }

        return $this->selected === [] ? $this->query()->getModel()->newCollection() : $this->query()->whereKey($this->selected)->get();
    }

    /**
     * @return list<Column>
     */
    protected function visibleColumns(): array
    {
        return array_values(array_filter($this->columnMap(), fn (Column $column) => ! in_array($column->name, $this->hiddenColumns, true)));
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    protected function currentSort(): array
    {
        if ($this->sortableColumn($this->sort) !== null) {
            return [$this->sort, $this->direction === 'desc' ? 'desc' : 'asc'];
        }

        if ($this->defaultSort !== null && $this->sortableColumn($this->defaultSort) !== null) {
            return [$this->defaultSort, $this->defaultDirection === 'desc' ? 'desc' : 'asc'];
        }

        return [null, 'asc'];
    }

    protected function currentPerPage(): int
    {
        return in_array($this->perPage, $this->perPageOptions, true) ? $this->perPage : $this->perPageOptions[0];
    }

    protected function searchTerm(): string
    {
        return Str::limit(trim($this->search), $this->searchMaxLength, '');
    }

    /**
     * Valid, active filter values keyed by filter name.
     *
     * @return array<string, mixed>
     */
    protected function activeFilterValues(): array
    {
        $values = [];

        foreach ($this->filterMap() as $name => $filter) {
            $value = $filter->normalize($this->filters[$name] ?? null);

            if ($filter->isActive($value)) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    // Rendering -----------------------------------------------------------------------

    public function render(): View
    {
        $records = $this->paginate();
        $keys = $records->getCollection()->map(fn ($record) => $this->recordKey($record))->all();
        $activeFilters = $this->activeFilterValues();
        [$sort, $direction] = $this->currentSort();

        return view('admin-panel::tables.table', [
            'records' => $records,
            'columns' => $this->visibleColumns(),
            'cardLines' => $this->cardLines(),
            'allColumns' => array_values($this->columnMap()),
            'sortableColumns' => array_values(array_filter($this->columnMap(), fn (Column $column) => $column->isSortable())),
            'sortColumn' => $sort,
            'sortDirection' => $direction,
            'filterList' => array_values($this->filterMap()),
            'activeFilters' => $activeFilters,
            'searchable' => array_filter($this->columnMap(), fn (Column $column) => $column->isSearchable()) !== [],
            'actions' => $this->actions(),
            'bulkActions' => array_values(array_filter($this->bulkActions(), fn (BulkAction $action) => $action->isVisible())),
            'headerActions' => array_values(array_filter($this->headerActions(), fn (Action $action) => $action->isVisible())),
            'pageKeys' => $keys,
            'pageSelected' => $keys !== [] && array_diff($keys, $this->selected) === [],
            'pagePartiallySelected' => array_intersect($keys, $this->selected) !== [] && array_diff($keys, $this->selected) !== [],
            'selectedCount' => $this->selectsAllMatching ? $records->total() : count($this->selected),
            'isFiltered' => $this->searchTerm() !== '' || $activeFilters !== [],
            'filtersInSight' => $this->filtersInSight ?? (bool) config('admin-panel.tables.filters_in_sight'),
            'filtersOnPhones' => (string) config('admin-panel.tables.filters_on_phones', 'primary'),
            'searchPlaceholder' => $this->searchPlaceholder(),
            'defaultSortLabel' => $this->defaultSortLabel(),
            'perPageOptions' => $this->perPageOptions,
            'currentPerPage' => $this->currentPerPage(),
            'tableLabel' => $this->label(),
            'tableId' => 'ap-table-'.$this->getId(),
            'emptyTitle' => $this->emptyStateTitle(),
            'emptyDescription' => $this->emptyStateDescription(),
            'emptyIcon' => $this->emptyStateIcon(),
            'exportFormats' => $this->exportFormats(),
            'exportsPending' => $this->pendingExports !== [],
            'recordKey' => fn ($record) => $this->recordKey($record),
        ]);
    }

    protected function paginate(): LengthAwarePaginator
    {
        $records = $this->filteredQuery()->paginate($this->currentPerPage());

        // The page emptied (rows deleted, or a stale link): show the last one with rows.
        if ($records->isEmpty() && $records->currentPage() > 1 && $records->total() > 0) {
            $this->setPage($records->lastPage());
            $records = $this->filteredQuery()->paginate($this->currentPerPage());
        }

        return $records;
    }

    // Internals -----------------------------------------------------------------------

    /**
     * @return array<string, Column>
     */
    protected function columnMap(): array
    {
        return $this->columnCache ??= collect($this->columns())->keyBy(fn (Column $column) => $column->name)->all();
    }

    /**
     * compactCard() with each name turned into its column.
     *
     * @return list<list<Column>>
     */
    private function cardLines(): array
    {
        return array_values(array_map(fn (array $line) => array_values(array_map(
            fn (string|Column $value) => $value instanceof Column ? $value : ($this->columnMap()[$value]
                ?? throw new LogicException(static::class." has no column [{$value}] for its compact card.")),
            $line,
        )), $this->compactCard()));
    }

    /**
     * @return array<string, Filter>
     */
    protected function filterMap(): array
    {
        return $this->filterCache ??= collect($this->filters())->keyBy(fn (Filter $filter) => $filter->name)->all();
    }

    protected function sortableColumn(?string $name): ?Column
    {
        $column = $name !== null ? ($this->columnMap()[$name] ?? null) : null;

        return $column?->isSortable() ? $column : null;
    }

    /**
     * @return list<string>
     */
    protected function pageKeys(): array
    {
        return $this->paginate()->getCollection()->map(fn ($record) => $this->recordKey($record))->values()->all();
    }

    /**
     * @template T of Action
     *
     * @param  list<T>  $actions
     * @return T
     */
    private function findAction(array $actions, string $name): Action
    {
        foreach ($actions as $action) {
            if ($action->name === $name) {
                return $action;
            }
        }

        abort(404);
    }

    private function applySort(string $name, string $direction): void
    {
        [$defaultSort, $defaultDirection] = [$this->defaultSort, $this->defaultDirection === 'desc' ? 'desc' : 'asc'];

        // The default sort keeps the URL clean.
        $isDefault = $name === $defaultSort && $direction === $defaultDirection;

        $this->sort = $isDefault ? '' : $name;
        $this->direction = $isDefault || $direction === 'asc' ? '' : 'desc';
        $this->resetPage();
    }

    /**
     * Drops values from the URL that do not match the declared table.
     */
    private function cleanState(): void
    {
        $this->search = $this->searchTerm();
        $this->filters = $this->activeFilterValues();

        if ($this->sortableColumn($this->sort) === null) {
            $this->sort = '';
        }

        if ($this->sort === '' || $this->direction !== 'desc') {
            $this->direction = '';
        }

        if (! in_array($this->perPage, $this->perPageOptions, true) || $this->perPage === $this->perPageOptions[0]) {
            $this->perPage = 0;
        }
    }

    /**
     * @return list<string>
     */
    private function defaultHiddenColumns(): array
    {
        return array_values(array_map(
            fn (Column $column) => $column->name,
            array_filter($this->columnMap(), fn (Column $column) => $column->isHiddenByDefault()),
        ));
    }

    /**
     * @return list<string>
     */
    private function sanitizeHiddenColumns(mixed $hidden): array
    {
        $toggleable = array_keys(array_filter($this->columnMap(), fn (Column $column) => $column->isToggleable()));

        return array_values(array_intersect($toggleable, is_array($hidden) ? $hidden : []));
    }

    /**
     * @param  array<int, string>  $hidden
     */
    private function storeHiddenColumns(array $hidden): void
    {
        $this->hiddenColumns = $this->sanitizeHiddenColumns($hidden);

        session()->put($this->sessionKey('hidden_columns'), $this->hiddenColumns);
    }

    private function sessionKey(string $name): string
    {
        return 'admin-panel.tables.'.$this->tableKey().'.'.$name;
    }
}
