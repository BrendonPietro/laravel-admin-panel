<?php

namespace BrendonPietro\AdminPanel\Livewire\Concerns;

use BrendonPietro\AdminPanel\Livewire\Attributes\Repeater;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use Livewire\Component;
use LogicException;
use ReflectionClass;
use ReflectionProperty;

/**
 * Rows of an <x-admin-panel::repeater model="…"> kept in an array property.
 *
 *     use WithRepeaters;
 *
 *     #[Repeater(min: 1, blank: ['item' => '', 'quantity' => null])]
 *     public array $items = [];
 *
 *     // Called when a field of a row changes (and with $field = null for a new row).
 *     protected function updatedRepeaterRow(string $repeater, string $key, ?string $field): void
 *     {
 *         $this->items[$key]['cost'] = …;
 *     }
 *
 * The rows are keyed by a UUID ([key => row], in display order), so the paths
 * bound with wire:model ("items.{key}.quantity") and the validation errors stay
 * on their row when rows are added, removed or reordered. repeaterRows('items')
 * gives the plain list.
 *
 * @mixin Component
 */
trait WithRepeaters
{
    /** @var array<class-string, array<string, Repeater>> */
    private static array $repeaterDefinitions = [];

    /**
     * The repeaters of this component: property name => its #[Repeater] attribute.
     *
     * @return array<string, Repeater>
     */
    public static function repeaterDefinitions(): array
    {
        return self::$repeaterDefinitions[static::class] ??= collect((new ReflectionClass(static::class))->getProperties(ReflectionProperty::IS_PUBLIC))
            ->mapWithKeys(function (ReflectionProperty $property) {
                $attribute = $property->getAttributes(Repeater::class)[0] ?? null;

                return $attribute ? [$property->getName() => $attribute->newInstance()] : [];
            })
            ->all();
    }

    public function repeaterDefinition(string $property): Repeater
    {
        $definition = static::repeaterDefinitions()[$property] ?? null;

        abort_if($definition === null, 404);

        return $definition;
    }

    /**
     * Runs after the component's mount(): rows filled there (a plain list) get their keys.
     */
    public function mountWithRepeaters(): void
    {
        foreach (static::repeaterDefinitions() as $property => $definition) {
            if ($this->keyedRows($property) === [] && $definition->initialRow) {
                $this->{$property} = $this->withBlankRow([], $definition);
            }
        }

        $this->normalizeRepeaters();
    }

    /**
     * Rows replaced by the app in an action get their keys before the view reads them.
     */
    public function renderingWithRepeaters($view = null, $data = null): void
    {
        $this->normalizeRepeaters();
    }

    public function dehydrateWithRepeaters(): void
    {
        $this->normalizeRepeaters();
    }

    /**
     * The browser changes fields of existing rows only: never the whole list, a
     * whole row or a row that isn't there (rows come and go through the actions).
     */
    public function updatingWithRepeaters($path, $value = null): void
    {
        $segments = explode('.', (string) $path);

        if (! isset(static::repeaterDefinitions()[$segments[0]])) {
            return;
        }

        if (count($segments) < 3 || ! array_key_exists($segments[1], (array) $this->{$segments[0]})) {
            throw new LogicException("The rows of [{$segments[0]}] are added, removed and reordered by the repeater actions only.");
        }
    }

    /**
     * A field of a row was changed on the client (wire:model="items.{key}.quantity").
     */
    public function updatedWithRepeaters($path, $value = null): void
    {
        $segments = explode('.', (string) $path);

        if (count($segments) >= 3 && isset(static::repeaterDefinitions()[$segments[0]])) {
            // The browser sends strings: the field gets its declared type before the app sees it.
            if (isset($this->{$segments[0]}[$segments[1]])) {
                $this->{$segments[0]}[$segments[1]] = static::repeaterDefinitions()[$segments[0]]->cast((array) $this->{$segments[0]}[$segments[1]]);
            }

            $this->callRepeaterRowHook($segments[0], $segments[1], implode('.', array_slice($segments, 2)));
        }
    }

    public function repeaterAdd(string $property): void
    {
        $definition = $this->repeaterDefinition($property);
        $rows = $this->keyedRows($property);

        if ($definition->max !== null && count($rows) >= $definition->max) {
            return;
        }

        $rows = $this->withBlankRow($rows, $definition);
        $this->{$property} = $rows;

        $this->callRepeaterRowHook($property, (string) array_key_last($rows), null);
    }

    public function repeaterRemove(string $property, string $key): void
    {
        $definition = $this->repeaterDefinition($property);
        $rows = $this->keyedRows($property);

        if (! array_key_exists($key, $rows) || count($rows) <= $definition->min) {
            return;
        }

        unset($rows[$key]);
        $this->{$property} = $rows;

        // Its errors go with it.
        $prefix = $property.'.'.$key.'.';
        $this->setErrorBag(array_filter(
            $this->getErrorBag()->getMessages(),
            fn (string $field) => ! str_starts_with($field, $prefix),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    public function repeaterMove(string $property, string $key, int $step): void
    {
        $this->repeaterDefinition($property);
        $index = array_search($key, array_keys($this->keyedRows($property)), true);

        if ($index !== false) {
            $this->repeaterSort($property, $key, $index + $step);
        }
    }

    /**
     * Puts a row at a position (drag and drop, wire:sort).
     */
    public function repeaterSort(string $property, string $key, int $position): void
    {
        $this->repeaterDefinition($property);
        $rows = $this->keyedRows($property);
        $keys = array_keys($rows);
        $index = array_search($key, $keys, true);

        if ($index === false || $position < 0 || $position >= count($keys) || $position === $index) {
            return;
        }

        array_splice($keys, $index, 1);
        array_splice($keys, $position, 0, [$key]);

        $sorted = [];

        foreach ($keys as $rowKey) {
            $sorted[$rowKey] = $rows[$rowKey];
        }

        $this->{$property} = $sorted;
    }

    /**
     * The rows as the app saves them: a plain list, in display order.
     *
     * @return list<array<string, mixed>>
     */
    public function repeaterRows(string $property): array
    {
        $this->repeaterDefinition($property);

        return array_values($this->keyedRows($property));
    }

    /**
     * Rows are keyed by a UUID, their fields have the declared types and there are at least `min` of them.
     */
    protected function normalizeRepeaters(): void
    {
        foreach (static::repeaterDefinitions() as $property => $definition) {
            $rows = $this->keyedRows($property);

            while (count($rows) < $definition->min) {
                $rows = $this->withBlankRow($rows, $definition);
            }

            $this->{$property} = $rows;
        }
    }

    /**
     * The rows keyed by their key, with the declared casts; rows without one (a plain list) get a new UUID.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function keyedRows(string $property): array
    {
        $rows = [];
        $definition = static::repeaterDefinitions()[$property] ?? null;

        foreach ((array) ($this->{$property} ?? []) as $key => $row) {
            $row = $row instanceof Arrayable ? $row->toArray() : (array) $row;
            $row = $definition ? $definition->cast($row) : $row;
            $key = is_string($key) && preg_match('/^[A-Za-z0-9-]{8,}$/', $key) && ! ctype_digit($key) ? $key : (string) Str::uuid();

            $rows[$key] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    protected function withBlankRow(array $rows, Repeater $definition): array
    {
        $rows[(string) Str::uuid()] = $definition->blank;

        return $rows;
    }

    private function callRepeaterRowHook(string $property, string $key, ?string $field): void
    {
        if (method_exists($this, 'updatedRepeaterRow') && isset($this->{$property}[$key])) {
            $this->updatedRepeaterRow($property, $key, $field);
        }
    }
}
