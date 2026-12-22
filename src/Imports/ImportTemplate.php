<?php

namespace BrendonPietro\AdminPanel\Imports;

use BrendonPietro\AdminPanel\Spreadsheets\Cells;
use BrendonPietro\AdminPanel\Spreadsheets\SheetStyles;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The template spreadsheet of an importer: a data sheet with the headers and
 * example rows, and an instructions sheet with each column's type, whether
 * it is required and its hint.
 */
final class ImportTemplate
{
    public function __construct(private readonly Importer $importer) {}

    public function fileName(): string
    {
        return $this->importer->templateName().'.xlsx';
    }

    /**
     * Writes the template to a file.
     */
    public function write(string $path): void
    {
        $columns = $this->importer->columns();
        $writer = new Writer;
        $writer->openToFile($path);

        // Data sheet
        $writer->getCurrentSheet()->setName($this->sheetName(__('admin-panel::messages.import_sheet_data')));
        $headers = array_map(fn (ImportColumn $column) => $column->label().($column->isRequired() ? ' *' : ''), $columns);
        $examples = $this->exampleRows($columns);

        SheetStyles::fitColumns($writer, [$headers, ...$examples], 12);
        SheetStyles::freezeHeader($writer);
        $writer->addRow(Cells::row($headers, SheetStyles::header()));

        foreach ($examples as $example) {
            $writer->addRow(Cells::row($example, $this->importer->skipsExampleRows() ? SheetStyles::example() : null));
        }

        // Instructions sheet
        $writer->addNewSheetAndMakeItCurrent()->setName($this->sheetName(__('admin-panel::messages.import_sheet_instructions')));

        $instructionHeaders = [
            __('admin-panel::messages.import_instructions_column'),
            __('admin-panel::messages.import_instructions_type'),
            __('admin-panel::messages.import_instructions_required'),
            __('admin-panel::messages.import_instructions_example'),
            __('admin-panel::messages.import_instructions_hint'),
        ];

        $instructions = array_map(fn (ImportColumn $column) => [
            $column->label(),
            $column->typeDescription(),
            (string) __($column->isRequired() ? 'admin-panel::messages.yes' : 'admin-panel::messages.no'),
            $column->getExample(),
            (string) $column->getHint(),
        ], $columns);

        $notes = [
            [],
            [(string) __('admin-panel::messages.import_instructions_notes')],
            [(string) __('admin-panel::messages.import_instructions_note_header')],
            [(string) __('admin-panel::messages.import_instructions_note_required')],
            ...$this->existingNotes(),
        ];

        if ($this->importer->skipsExampleRows()) {
            $notes[] = [(string) __('admin-panel::messages.import_instructions_note_example')];
        }

        SheetStyles::fitColumns($writer, [$instructionHeaders, ...$instructions], 12, 70);
        SheetStyles::freezeHeader($writer);
        $writer->addRow(Cells::row(array_map('strval', $instructionHeaders), SheetStyles::header()));

        foreach ($instructions as $row) {
            $writer->addRow(Cells::row($row, SheetStyles::wrap()));
        }

        foreach ($notes as $row) {
            $writer->addRow(Cells::row($row));
        }

        // Open on the data sheet.
        $writer->setCurrentSheet($writer->getSheets()[0]);
        $writer->close();
    }

    /**
     * What happens to a record that already exists.
     *
     * @return list<list<string>>
     */
    private function existingNotes(): array
    {
        if ($this->importer->skipsExisting()) {
            return [
                [(string) __('admin-panel::messages.import_instructions_note_skip')],
                [(string) __('admin-panel::messages.import_instructions_note_blank')],
            ];
        }

        $field = $this->importer->uniqueBy();

        if ($field === null) {
            return [[(string) __('admin-panel::messages.import_instructions_note_create')]];
        }

        return [
            [(string) __('admin-panel::messages.import_instructions_note_update', ['column' => ($this->importer->columnMap()[$field] ?? null)?->label() ?? ''])],
            [(string) __('admin-panel::messages.import_instructions_note_blank')],
        ];
    }

    /**
     * One or two example rows, from the columns' examples.
     *
     * @param  list<ImportColumn>  $columns
     * @return list<list<string>>
     */
    private function exampleRows(array $columns): array
    {
        $count = max([0, ...array_map(fn (ImportColumn $column) => $column->exampleCount(), $columns)]);
        $rows = [];

        for ($index = 0; $index < $count; $index++) {
            $rows[] = array_map(fn (ImportColumn $column) => $column->getExample($index), $columns);
        }

        return $rows;
    }

    /**
     * Sheet names: at most 31 characters, no []:*?/\.
     */
    private function sheetName(mixed $name): string
    {
        return mb_substr((string) preg_replace('/[\[\]:*?\/\\\\]/', '', (string) $name), 0, 31);
    }
}
