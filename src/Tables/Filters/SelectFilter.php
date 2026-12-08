<?php

namespace BrendonPietro\AdminPanel\Tables\Filters;

use BrendonPietro\AdminPanel\Forms\Field;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pick one (or several, with multiple()) of the given options.
 *
 *     SelectFilter::make('status', __('orders.status'))->options(OrderStatus::options()),
 *     SelectFilter::make('category_id', __('products.category'))->options($categories)->searchable(),
 *     SelectFilter::make('tags')->options($tags)->multiple()
 *         ->query(fn ($query, array $ids) => $query->whereHas('tags', fn ($query) => $query->whereKey($ids))),
 */
class SelectFilter extends Filter
{
    /** @var list<array{value: string, label: string, disabled: bool}> */
    protected array $options = [];

    protected bool $multiple = false;

    protected bool $searchable = false;

    /**
     * @param  iterable<mixed>  $options  value => label map, or a list of ['value' => …, 'label' => …]
     */
    public function options(iterable $options): static
    {
        $this->options = Field::options($options);

        return $this;
    }

    public function multiple(bool $multiple = true): static
    {
        $this->multiple = $multiple;

        return $this;
    }

    public function searchable(bool $searchable = true): static
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * @return string|list<string>
     */
    public function normalize(mixed $value): string|array
    {
        if (! $this->multiple && is_array($value)) {
            return '';
        }

        $allowed = array_column($this->options, 'value');
        $values = array_values(array_filter(
            array_map(fn ($item) => is_scalar($item) ? (string) $item : null, is_array($value) ? $value : [$value]),
            fn (?string $item) => $item !== null && in_array($item, $allowed, true),
        ));

        return $this->multiple ? array_values(array_unique($values)) : ($values[0] ?? '');
    }

    public function isActive(mixed $value): bool
    {
        return $value !== '' && $value !== [];
    }

    protected function applyDefault(Builder $query, mixed $value): void
    {
        $this->multiple
            ? $query->whereIn($this->qualifiedColumn($query), $value)
            : $query->where($this->qualifiedColumn($query), $value);
    }

    public function view(): string
    {
        return 'admin-panel::tables.filters.select';
    }

    public function describe(mixed $value): string
    {
        $labels = array_column($this->options, 'label', 'value');

        return implode(', ', array_map(fn (string $item) => $labels[$item] ?? $item, (array) $value));
    }
}
