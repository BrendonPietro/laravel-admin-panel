<?php

namespace BrendonPietro\AdminPanel\Imports;

use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Spreadsheets\Cells;
use BrendonPietro\AdminPanel\Spreadsheets\SheetStyles;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The rows with errors of the spreadsheet that was sent, with an "Errors"
 * column saying what is wrong in each one, to fix and send again. A second
 * sheet, when there is something to say, lists the rows left out and the warnings.
 */
final class ErrorReport
{
    public function __construct(private readonly Import $import) {}

    public function fileName(): string
    {
        return pathinfo($this->import->file_name, PATHINFO_FILENAME).'-'.__('admin-panel::messages.import_errors_file_suffix').'.xlsx';
    }

    public function write(string $path): void
    {
        $errors = $this->import->errors();
        $reader = SpreadsheetReader::open($this->import->sourcePath(), $this->import->format);
        $headers = $reader->headers();
        $errorColumn = count($headers);

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(mb_substr((string) __('admin-panel::messages.import_sheet_data'), 0, 31));

        // Only the rows with errors: sending the fixed report again must not repeat the rows already imported.
        $rows = function () use ($reader, $errors, $errorColumn) {
            foreach ($reader->dataRows() as $number => $values) {
                if (! isset($errors[$number])) {
                    continue;
                }

                $values = array_pad($values, $errorColumn, null);
                $values[$errorColumn] = implode("\n", $errors[$number]);

                yield array_map(fn ($value) => is_bool($value) ? (int) $value : $value, $values);
            }
        };

        $sample = [[...$headers, (string) __('admin-panel::messages.import_errors_column')]];

        foreach ($rows() as $values) {
            $sample[] = $values;

            if (count($sample) > 200) {
                break;
            }
        }

        SheetStyles::fitColumns($writer, $sample, 10, 60);
        SheetStyles::freezeHeader($writer);
        $writer->addRow(Cells::row($sample[0], SheetStyles::header()));

        foreach ($rows() as $values) {
            $writer->addRow(Cells::row($values, SheetStyles::error()));
        }

        $this->writeNotes($writer);
        $writer->close();
    }

    private function writeNotes(Writer $writer): void
    {
        $notes = $this->import->notes();
        $rows = [];

        foreach ($notes['skipped'] as $number => $reason) {
            $rows[] = [$number, (string) __('admin-panel::messages.import_row_skip'), $reason];
        }

        foreach ($notes['warnings'] as $number => $warnings) {
            $rows[] = [$number, (string) __('admin-panel::messages.import_warning'), implode("\n", $warnings)];
        }

        if ($rows === []) {
            return;
        }

        usort($rows, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $header = [(string) __('admin-panel::messages.import_row'), (string) __('admin-panel::messages.import_status'), (string) __('admin-panel::messages.import_report_note')];

        $writer->addNewSheetAndMakeItCurrent()->setName(mb_substr((string) __('admin-panel::messages.import_report_sheet'), 0, 31));
        SheetStyles::fitColumns($writer, [$header, ...$rows], 8, 70);
        SheetStyles::freezeHeader($writer);
        $writer->addRow(Cells::row($header, SheetStyles::header()));

        foreach ($rows as $row) {
            $writer->addRow(Cells::row($row, SheetStyles::wrap()));
        }
    }
}
