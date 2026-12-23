<?php

namespace BrendonPietro\AdminPanel\Tables\Filters;

use BrendonPietro\AdminPanel\Forms\Field;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use LogicException;

/**
 * Pick one record among many: the options are searched on the server as the
 * user types, so the whole list is never sent to the browser.
 *
 *     SearchSelectFilter::make('customer', __('orders.customer'))
 *         ->column('customer_id')
 *         ->search(fn (string $term) => Customer::query()->whereLike('name', "%{$term}%")
 *             ->orderBy('name')->limit(20)->pluck('name', 'id'))
 *         ->selectedLabel(fn (string $id) => Customer::query()->whereKey($id)->value('name')),
 *
 * The value comes from the URL: selectedLabel() says whether it exists, and a
 * value it returns null for never reaches the query.
 */
class SearchSelectFilter extends Filter
{
    private const MAX_LENGTH = 100;

    protected ?Closure $search = null;

    protected ?Closure $selectedLabel = null;

    protected int $limit = 20;

    /** @var array<string, string|null> */
    private array $labels = [];

    /**
     * @param  Closure(string): iterable<mixed>  $search  the options for what was typed ('' when the list opens):
     *                                                    a value => label map, or a list of ['value' => …, 'label' => …]
     */
    public function search(Closure $search): static
    {
        $this->search = $search;

        return $this;
    }

    /**
     * @param  Closure(string): ?string  $label  the label of a value, or null when there is no such option
     */
    public function selectedLabel(Closure $label): static
    {
        $this->selectedLabel = $label;
        $this->labels = [];

        return $this;
    }

    /**
     * How many options a search shows at most.
     */
    public function limit(int $limit): static
    {
        $this->limit = max(1, $limit);

        return $this;
    }

    /**
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    public function options(string $term): array
    {
        $search = $this->search ?? throw new LogicException("The filter [{$this->name}] needs search().");

        return array_slice(Field::options($search(Str::limit(trim($term), self::MAX_LENGTH, ''))), 0, $this->limit);
    }

    /**
     * The chosen option alone, which is all the screen is sent.
     *
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    public function selectedOptions(mixed $value): array
    {
        $value = $this->normalize($value);

        return $value === '' ? [] : Field::options([$value => $this->labelOf($value)]);
    }

    public function normalize(mixed $value): string
    {
        $value = is_int($value) || is_string($value) ? (string) $value : '';

        return $value !== '' && strlen($value) <= self::MAX_LENGTH && $this->labelOf($value) !== null ? $value : '';
    }

    public function isActive(mixed $value): bool
    {
        return $value !== '';
    }

    protected function applyDefault(Builder $query, mixed $value): void
    {
        $query->where($this->qualifiedColumn($query), $value);
    }

    public function view(): string
    {
        return 'admin-panel::tables.filters.search-select';
    }

    public function describe(mixed $value): string
    {
        return $this->labelOf((string) $value) ?? '';
    }

    private function labelOf(string $value): ?string
    {
        $label = $this->selectedLabel ?? throw new LogicException("The filter [{$this->name}] needs selectedLabel().");

        // Asked for several times in a request: looked up once.
        if (! array_key_exists($value, $this->labels)) {
            $this->labels[$value] = $label($value);
        }

        return $this->labels[$value];
    }
}
