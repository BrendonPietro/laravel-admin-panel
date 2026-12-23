<?php

namespace BrendonPietro\AdminPanel\Spreadsheets;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;

/**
 * Cells of the spreadsheets the panel writes. What someone typed stays text:
 * a name like "=HYPERLINK(…)" must not run when the file is opened.
 */
final class Cells
{
    /**
     * @param  list<mixed>  $values
     */
    public static function row(array $values, ?Style $style = null): Row
    {
        // A row has no style of its own: each of its cells takes it.
        return new Row(array_map(fn ($value) => self::make($value, $style), $values));
    }

    public static function make(mixed $value, ?Style $style = null): Cell
    {
        // OpenSpout takes any text starting with "=" for a formula.
        return is_string($value) && str_starts_with($value, '=') ? new StringCell($value, $style) : Cell::fromValue($value, $style);
    }

    /**
     * CSV has no cell types: an apostrophe keeps the spreadsheet from reading a
     * formula. Numbers and phones ("-5", "+55 19 9…") are left as they are.
     */
    public static function csv(string $value): string
    {
        return preg_match('/^(?:[=@\t\r]|[+\-](?![\d\s.,()\-]*$))/', $value) === 1 ? "'".$value : $value;
    }
}
