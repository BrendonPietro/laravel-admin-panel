<?php

namespace BrendonPietro\AdminPanel\Livewire\Attributes;

use Attribute;
use InvalidArgumentException;

/**
 * Marks an array property of a Livewire component as the rows of an
 * <x-admin-panel::repeater model="…">. Used with the WithRepeaters trait.
 *
 *     #[Repeater(min: 1, max: 20, blank: ['item' => '', 'quantity' => null], casts: ['quantity' => 'int'])]
 *     public array $items = [];
 *
 * Fields sent by the browser arrive as strings ("2500"); a cast keeps the type
 * of a field the same whether it was edited or not.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Repeater
{
    /**
     * @param  int  $min  Fewest rows: blank rows are added up to it and rows can't be removed below it.
     * @param  int|null  $max  Most rows (null: no limit).
     * @param  array<string, mixed>  $blank  Values of a new row.
     * @param  bool  $initialRow  Start with one blank row when the list is empty on mount.
     * @param  array<string, string>  $casts  Field => int, float, string or bool. An empty value becomes null;
     *                                        a value that can't be read as the type is kept as it is, for validation to refuse.
     */
    public function __construct(
        public readonly int $min = 0,
        public readonly ?int $max = null,
        public readonly array $blank = [],
        public readonly bool $initialRow = false,
        public readonly array $casts = [],
    ) {
        foreach ($casts as $field => $cast) {
            if (! in_array($cast, self::CASTS, true)) {
                throw new InvalidArgumentException("Unknown repeater cast [{$cast}] for [{$field}]: use one of ".implode(', ', self::CASTS).'.');
            }
        }
    }

    public const CASTS = ['int', 'float', 'string', 'bool'];

    /**
     * The row with its fields cast.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function cast(array $row): array
    {
        foreach ($this->casts as $field => $cast) {
            if (array_key_exists($field, $row)) {
                $row[$field] = self::castValue($row[$field], $cast);
            }
        }

        return $row;
    }

    public static function castValue(mixed $value, string $cast): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === null || ($value === '' && $cast !== 'string')) {
            return null;
        }

        return match ($cast) {
            'int' => match (true) {
                is_int($value) => $value,
                is_float($value) && floor($value) === $value => (int) $value,
                is_string($value) && preg_match('/^-?\d+$/', $value) === 1 => (int) $value,
                default => $value,
            },
            'float' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)) ? (float) $value : $value,
            'bool' => is_bool($value) ? $value : (filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $value),
            'string' => is_scalar($value) ? (string) $value : $value,
        };
    }
}
