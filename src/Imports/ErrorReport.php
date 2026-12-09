<?php

namespace BrendonPietro\AdminPanel\Imports;

use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Spreadsheets\SheetStyles;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The rows with errors of the spreadsheet that was sent, with an "Errors"
 * column saying what is wrong in each one, to fix and send again.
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
        $writer->addRow(Row::fromValues($sample[0], SheetStyles::header()));

        foreach ($rows() as $values) {
            $writer->addRow(Row::fromValues($values, SheetStyles::error()));
        }

        $writer->close();
    }
}
