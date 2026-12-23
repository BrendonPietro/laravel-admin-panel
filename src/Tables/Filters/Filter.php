<?php

namespace BrendonPietro\AdminPanel\Tables\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A table filter. The value comes from the URL, so every filter sanitizes it
 * (normalize) before it reaches the query.
 */
abstract class Filter
{
    protected ?Closure $query = null;

    protected ?string $column = null;

    protected bool $primary = false;

    final protected function __construct(
        public readonly string $name,
        protected readonly ?string $label,
    ) {}

    /**
     * @param  string  $name  key in the URL; also the column filtered unless column() or query() says otherwise
     */
    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    public function label(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    /**
     * The column to filter, when it differs from the name.
     */
    public function column(string $column): static
    {
        $this->column = $column;

        return $this;
    }

    /**
     * Custom query: fn (Builder $query, mixed $value) => …, called only when the filter is active.
     */
    public function query(Closure $query): static
    {
        $this->query = $query;

        return $this;
    }

    /**
     * With filters always in sight (TableComponent::$filtersInSight), a primary
     * filter stays in sight on phones; the others go under "More filters". With
     * no filter marked, all of them stay in sight.
     */
    public function primary(bool $primary = true): static
    {
        $this->primary = $primary;

        return $this;
    }

    public function isPrimary(): bool
    {
        return $this->primary;
    }

    public function apply(Builder $query, mixed $value): void
    {
        $value = $this->normalize($value);

        if (! $this->isActive($value)) {
            return;
        }

        if ($this->query) {
            ($this->query)($query, $value);

            return;
        }

        $this->applyDefault($query, $value);
    }

    /**
     * Turns the raw value (from the URL or the form) into a valid value, or the empty one.
     */
    abstract public function normalize(mixed $value): mixed;

    abstract public function isActive(mixed $value): bool;

    abstract protected function applyDefault(Builder $query, mixed $value): void;

    /**
     * Blade view that renders the control; it receives `$filter`, `$model` (the wire:model path) and `$id`.
     */
    abstract public function view(): string;

    /**
     * Human-readable value for the active filter chips.
     */
    abstract public function describe(mixed $value): string;

    protected function qualifiedColumn(Builder $query): string
    {
        return $query->qualifyColumn($this->column ?? $this->name);
    }
}
