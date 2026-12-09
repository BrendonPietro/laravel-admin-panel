<?php

namespace BrendonPietro\AdminPanel\Audit;

use BrendonPietro\AdminPanel\Tables\Column;
use Closure;

/**
 * Formats a logged value for the audit screens, like a table cell:
 * money, weight, number, boolean, date, datetime or a closure.
 */
class ValueFormatter
{
    public static function format(mixed $value, string|Closure|null $format = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($format instanceof Closure) {
            return (string) $format($value);
        }

        $column = Column::make('value');

        return match ($format) {
            'money' => $column->money()->text(['value' => $value]),
            'weight' => $column->weight()->text(['value' => $value]),
            'number' => $column->number(is_numeric($value) && is_float($value + 0) ? 2 : 0)->text(['value' => $value]),
            'boolean' => $column->boolean()->text(['value' => (bool) $value]),
            'date' => $column->date()->text(['value' => $value]),
            'datetime' => $column->dateTime()->text(['value' => $value]),
            default => static::plain($value),
        };
    }

    public static function plain(mixed $value): string
    {
        return match (true) {
            is_bool($value) => (string) __($value ? 'admin-panel::messages.yes' : 'admin-panel::messages.no'),
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }
}
