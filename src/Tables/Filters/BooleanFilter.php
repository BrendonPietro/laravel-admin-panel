<?php

namespace BrendonPietro\AdminPanel\Tables\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * All / yes / no.
 *
 *     BooleanFilter::make('active', __('products.active')),
 *     BooleanFilter::make('paid')->labels(__('orders.paid'), __('orders.unpaid'))
 *         ->query(fn ($query, bool $paid) => $paid ? $query->whereNotNull('paid_at') : $query->whereNull('paid_at')),
 */
class BooleanFilter extends Filter
{
    protected ?string $trueLabel = null;

    protected ?string $falseLabel = null;

    public function labels(string $true, string $false): static
    {
        $this->trueLabel = $true;
        $this->falseLabel = $false;

        return $this;
    }

    /**
     * @return array<string, string> '' (all), '1' and '0' => label
     */
    public function getOptions(): array
    {
        return [
            '' => (string) __('admin-panel::messages.table_filter_all'),
            '1' => $this->trueLabel ?? (string) __('admin-panel::messages.yes'),
            '0' => $this->falseLabel ?? (string) __('admin-panel::messages.no'),
        ];
    }

    public function normalize(mixed $value): string
    {
        $value = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : '');

        return in_array($value, ['1', '0'], true) ? $value : '';
    }

    public function isActive(mixed $value): bool
    {
        return $value !== '';
    }

    public function apply(Builder $query, mixed $value): void
    {
        $value = $this->normalize($value);

        if (! $this->isActive($value)) {
            return;
        }

        // Custom queries get a real boolean.
        $this->query ? ($this->query)($query, $value === '1') : $this->applyDefault($query, $value);
    }

    protected function applyDefault(Builder $query, mixed $value): void
    {
        $query->where($this->qualifiedColumn($query), $value === '1');
    }

    public function view(): string
    {
        return 'admin-panel::tables.filters.boolean';
    }

    public function describe(mixed $value): string
    {
        return $this->getOptions()[$value] ?? '';
    }
}
