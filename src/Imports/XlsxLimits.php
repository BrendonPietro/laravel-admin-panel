<?php

namespace BrendonPietro\AdminPanel\Imports;

use XMLReader;
use ZipArchive;

/**
 * Refuses an .xlsx that says it is larger than Excel allows, before it is read.
 * A file of 1 KB can name a row 20,000,000, and the reader would hand out every
 * empty row on the way there.
 *
 * Only what each worksheet declares is looked at (its dimension and the number
 * and span of each row), passing over the cells.
 */
final class XlsxLimits
{
    public const MAX_ROWS = 1_048_576;

    public const MAX_COLUMNS = 16_384;

    /**
     * @throws UnreadableSpreadsheet
     */
    public static function check(string $path): void
    {
        $zip = new ZipArchive;

        // Not a zip at all: the reader says so.
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return;
        }

        $names = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $names[] = (string) $zip->getNameIndex($index);
        }

        $zip->close();

        // Parts that are not XML (pictures) are passed over in silence.
        $errors = libxml_use_internal_errors(true);

        try {
            foreach ($names as $name) {
                self::checkPart("zip://{$path}#{$name}");
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }

    /**
     * A worksheet, wherever the file keeps it; any other part is left alone.
     */
    private static function checkPart(string $uri): void
    {
        $xml = new XMLReader;

        if (! @$xml->open($uri, null, LIBXML_NONET)) {
            return;
        }

        try {
            do {
                $more = $xml->read();
            } while ($more && $xml->nodeType !== XMLReader::ELEMENT);

            if (! $more || $xml->localName !== 'worksheet') {
                return;
            }

            $row = 0;
            $more = $xml->read();

            while ($more) {
                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'dimension') {
                    self::checkDimension($xml->getAttribute('ref'));
                }

                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'row') {
                    // Numbered as the reader numbers it.
                    $number = $xml->getAttribute('r');
                    $row = $number === null ? $row + 1 : (int) $number;
                    self::within($row, (int) (explode(':', (string) $xml->getAttribute('spans'))[1] ?? 0));

                    // Past its cells.
                    $more = $xml->next();

                    continue;
                }

                $more = $xml->read();
            }
        } finally {
            $xml->close();
        }
    }

    /**
     * "A1" or "A1:M13": the last cell is the largest.
     */
    private static function checkDimension(?string $ref): void
    {
        if (preg_match('/^(?:\$?[A-Z]{1,3}\$?\d+:)?\$?([A-Z]{1,3})\$?(\d+)$/', (string) $ref, $last) !== 1) {
            throw UnreadableSpreadsheet::damaged();
        }

        $column = array_reduce(str_split($last[1]), fn (int $index, string $letter) => $index * 26 + ord($letter) - 64, 0);

        self::within((int) $last[2], $column);
    }

    private static function within(int $row, int $column): void
    {
        if ($row > self::MAX_ROWS) {
            throw UnreadableSpreadsheet::tooManyRows();
        }

        if ($column > self::MAX_COLUMNS) {
            throw UnreadableSpreadsheet::tooManyColumns();
        }
    }
}
