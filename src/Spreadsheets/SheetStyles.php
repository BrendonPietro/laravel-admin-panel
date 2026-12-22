<?php

namespace BrendonPietro\AdminPanel\Spreadsheets;

use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Shared look of the spreadsheets the panel writes: highlighted header,
 * frozen first row, column widths from the content.
 */
final class SheetStyles
{
    public static function header(): Style
    {
        return (new Style)
            ->setFontBold()
            ->setFontColor(Color::WHITE)
            ->setBackgroundColor(self::color('header_background', '334155'))
            ->setShouldWrapText()
            ->setBorder(new Border(new BorderPart(Border::BOTTOM, self::color('header_border', '1E293B'), Border::WIDTH_THIN)));
    }

    public static function error(): Style
    {
        return (new Style)->setBackgroundColor(self::color('error_background', 'FDE8E8'))->setShouldWrapText();
    }

    /** The template's example rows: to read, not to keep. */
    public static function example(): Style
    {
        return (new Style)->setFontItalic()->setFontColor(self::color('example_text', '64748B'));
    }

    public static function wrap(): Style
    {
        return (new Style)->setShouldWrapText();
    }

    /**
     * Freezes the header row of the current sheet.
     */
    public static function freezeHeader(Writer $writer): void
    {
        $writer->getCurrentSheet()->setSheetView((new SheetView)->setFreezeRow(2));
    }

    /**
     * Sets each column's width from the longest text seen (header and sample rows).
     *
     * @param  list<list<mixed>>  $rows
     */
    public static function fitColumns(Writer $writer, array $rows, int $min = 8, int $max = 60): void
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $text = is_scalar($value) ? (string) $value : ($value instanceof \DateTimeInterface ? '00/00/0000' : '');
                $longest = max(array_map('mb_strlen', explode("\n", $text)) ?: [0]);
                $widths[$index] = max($widths[$index] ?? 0, $longest);
            }
        }

        foreach ($widths as $index => $width) {
            $writer->getCurrentSheet()->setColumnWidth((float) min($max, max($min, $width + 2)), $index + 1);
        }
    }

    /**
     * A color from admin-panel.spreadsheets.colors, as RRGGBB.
     */
    private static function color(string $name, string $default): string
    {
        return strtoupper(ltrim((string) config("admin-panel.spreadsheets.colors.{$name}", $default), '#'));
    }
}
