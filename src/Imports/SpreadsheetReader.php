<?php

namespace BrendonPietro\AdminPanel\Imports;

use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Reads the first sheet of an .xlsx file or a .csv file row by row, without
 * loading it all in memory. CSV separator (; , tab) and encoding (UTF-8 or
 * Windows-1252/Latin-1, as saved by Excel) are detected. An .xlsx that says it
 * is larger than Excel allows is refused (XlsxLimits).
 */
final class SpreadsheetReader
{
    private function __construct(private readonly string $path, private readonly string $format) {}

    /**
     * @param  string  $format  xlsx or csv
     */
    public static function open(string $path, string $format): self
    {
        $format = strtolower($format);

        if (! in_array($format, ['xlsx', 'csv'], true)) {
            throw new RuntimeException("Unsupported spreadsheet format [{$format}].");
        }

        return new self($path, $format);
    }

    /**
     * The format of a file by its extension (txt counts as csv).
     */
    public static function formatOf(string $fileName): ?string
    {
        return match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'xlsx' => 'xlsx',
            'csv', 'txt' => 'csv',
            default => null,
        };
    }

    /**
     * Rows keyed by their number in the spreadsheet (1 = header), as lists of
     * cell values. Empty rows are skipped but keep the numbering.
     *
     * @return Generator<int, list<mixed>>
     *
     * @throws UnreadableSpreadsheet
     */
    public function rows(): Generator
    {
        if ($this->format === 'xlsx') {
            XlsxLimits::check($this->path);
        }

        $reader = $this->reader();
        $reader->open($this->path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $number++;
                    $values = array_map(fn ($cell) => is_string($cell) ? trim($cell) : $cell, $row->toArray());

                    // Trailing empty cells (and rows with nothing at all) are dropped.
                    while ($values !== [] && ImportColumn::isBlank(end($values))) {
                        array_pop($values);
                    }

                    if ($values !== []) {
                        yield $number => $values;
                    }
                }

                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * The header row (the first row with content) as strings.
     *
     * @return list<string>
     */
    public function headers(): array
    {
        foreach ($this->rows() as $values) {
            return array_map(fn ($value) => trim((string) ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value)), $values);
        }

        return [];
    }

    /**
     * Data rows (after the header) keyed by row number.
     *
     * @return Generator<int, list<mixed>>
     */
    public function dataRows(): Generator
    {
        $first = true;

        foreach ($this->rows() as $number => $values) {
            if ($first) {
                $first = false;

                continue;
            }

            yield $number => $values;
        }
    }

    public function countDataRows(): int
    {
        $count = 0;

        foreach ($this->dataRows() as $values) {
            $count++;
        }

        return $count;
    }

    private function reader(): ReaderInterface
    {
        if ($this->format === 'xlsx') {
            return new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        }

        [$delimiter, $encoding] = self::sniffCsv($this->path);

        return new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: $delimiter, ENCODING: $encoding));
    }

    /**
     * Separator and encoding of a CSV file, from its first lines.
     *
     * @return array{0: string, 1: string}
     */
    public static function sniffCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        $sample = $handle ? (string) fread($handle, 64 * 1024) : '';

        if ($handle) {
            fclose($handle);
        }

        $encoding = str_starts_with($sample, "\xEF\xBB\xBF") || mb_check_encoding(self::trimPartialCharacter($sample), 'UTF-8')
            ? 'UTF-8'
            : 'WINDOWS-1252';

        // Count separators outside quotes in the first lines; the most frequent wins.
        $lines = array_slice(preg_split('/\r\n|\r|\n/', $sample) ?: [], 0, 10);
        $best = ';';
        $bestScore = -1;

        foreach ([';', ',', "\t", '|'] as $delimiter) {
            $counts = array_map(fn (string $line) => substr_count((string) preg_replace('/"[^"]*"/', '', $line), $delimiter), array_filter($lines, fn ($line) => trim($line) !== ''));
            $score = $counts === [] ? 0 : min($counts) * 100 + array_sum($counts);

            if ($score > $bestScore) {
                [$best, $bestScore] = [$delimiter, $score];
            }
        }

        return [$best, $encoding];
    }

    /**
     * The sample may end in the middle of a multi-byte character.
     */
    private static function trimPartialCharacter(string $sample): string
    {
        for ($i = 0; $i < 4 && $sample !== '' && ! mb_check_encoding($sample, 'UTF-8'); $i++) {
            $sample = substr($sample, 0, -1);
        }

        return $sample;
    }
}
