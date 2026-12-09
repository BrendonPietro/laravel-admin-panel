<?php

namespace BrendonPietro\AdminPanel\Tables;

use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use BrendonPietro\AdminPanel\Tables\Filters\Filter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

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
    protected function label(): ?string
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
            'perPageOptions' => $this->perPageOptions,
            'currentPerPage' => $this->currentPerPage(),
            'tableLabel' => $this->label(),
            'tableId' => 'ap-table-'.$this->getId(),
            'emptyTitle' => $this->emptyStateTitle(),
            'emptyDescription' => $this->emptyStateDescription(),
            'emptyIcon' => $this->emptyStateIcon(),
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
