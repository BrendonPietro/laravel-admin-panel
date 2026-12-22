<?php

namespace BrendonPietro\AdminPanel\Imports;

use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Models\Import;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * Reads an import's spreadsheet in chunks, converts and validates each row
 * with the importer's columns, and saves the valid ones.
 *
 * analyze() only checks: how many rows are valid, have errors, will be
 * created or updated, and are left out (with why). import() saves, in one of two modes:
 * - valid_only: valid rows are saved, rows with errors are skipped;
 * - all_or_nothing: everything in one transaction; any error saves nothing.
 */
final class ImportProcessor
{
    /** @var array<string, int> unique key => first row number it appeared in */
    private array $seenKeys = [];

    public function __construct(private readonly Import $import, private readonly Importer $importer) {}

    public static function for(Import $import): self
    {
        return new self($import, app(ImporterRegistry::class)->make($import->importer));
    }

    /**
     * Matches spreadsheet headers to the importer's columns by name (label,
     * field or alias; case, accents and punctuation ignored).
     *
     * @param  list<string>  $headers
     * @return array<string, int|null> field => header index
     */
    public static function guessMapping(Importer $importer, array $headers): array
    {
        $normalized = array_map(fn (string $header) => ImportColumn::normalizeHeader($header), $headers);
        $mapping = [];
        $used = [];

        foreach ($importer->columns() as $column) {
            $mapping[$column->field] = null;

            foreach ($column->matchNames() as $name) {
                foreach ($normalized as $index => $header) {
                    if ($header === $name && ! in_array($index, $used, true)) {
                        $mapping[$column->field] = $index;
                        $used[] = $index;

                        break 2;
                    }
                }
            }
        }

        return $mapping;
    }

    // Analysis --------------------------------------------------------------------------

    public function analyze(): void
    {
        $this->import->forceFill([
            'status' => Import::ANALYZING,
            'processed_rows' => 0,
            'message' => null,
        ])->save();

        $errors = [];
        $preview = [];
        $counts = ['valid_rows' => 0, 'error_rows' => 0, 'created_rows' => 0, 'updated_rows' => 0, 'skipped_rows' => 0];
        $notes = self::noNotes();
        $previewSize = (int) config('admin-panel.imports.preview_rows', 10);
        $this->seenKeys = [];

        try {
            foreach ($this->chunks() as $chunk) {
                foreach ($this->evaluateChunk($chunk) as $number => $row) {
                    if ($row['errors'] !== []) {
                        $errors[$number] = $row['errors'];
                        $counts['error_rows']++;
                    } else {
                        $counts['valid_rows']++;
                        $counts[match ($row['action']) {
                            'update' => 'updated_rows',
                            'skip' => 'skipped_rows',
                            default => 'created_rows',
                        }]++;
                        $this->note($notes, $number, $row);
                    }

                    if (count($preview) < $previewSize) {
                        $preview[] = ['row' => $number, 'values' => $row['display'], 'errors' => $row['errors'], 'action' => $row['action'], 'skip' => $row['skip']];
                    }
                }

                $this->import->forceFill(['processed_rows' => $this->import->processed_rows + count($chunk)])->save();
            }
        } catch (Throwable $exception) {
            $this->fail($exception);

            throw $exception;
        }

        $this->storeErrors($errors);
        $this->storeNotes($notes);

        $this->import->forceFill([
            ...$counts,
            'preview' => $preview,
            'total_rows' => $counts['valid_rows'] + $counts['error_rows'],
            'status' => Import::ANALYZED,
        ])->save();
    }

    // Import ---------------------------------------------------------------------------

    public function import(string $mode): void
    {
        if (! in_array($mode, [Import::MODE_VALID_ONLY, Import::MODE_ALL_OR_NOTHING], true)) {
            throw new RuntimeException("Unknown import mode [{$mode}].");
        }

        $this->import->forceFill([
            'status' => Import::IMPORTING,
            'mode' => $mode,
            'processed_rows' => 0,
            'created_rows' => 0,
            'updated_rows' => 0,
            'skipped_rows' => 0,
            'message' => null,
        ])->save();

        $this->seenKeys = [];
        $counts = ['created_rows' => 0, 'updated_rows' => 0, 'skipped_rows' => 0, 'error_rows' => 0, 'valid_rows' => 0];
        $errors = [];
        $notes = self::noNotes();

        try {
            if ($mode === Import::MODE_ALL_OR_NOTHING) {
                DB::transaction(function () use (&$counts, &$errors, &$notes) {
                    $this->saveRows($counts, $errors, $notes, true);

                    if ($errors !== []) {
                        throw new ImportAborted;
                    }
                });
            } else {
                $this->saveRows($counts, $errors, $notes, false);
            }
        } catch (ImportAborted) {
            $this->storeErrors($errors);
            $this->storeNotes(self::noNotes());
            $this->import->forceFill([
                'status' => Import::FAILED,
                'error_rows' => count($errors),
                'created_rows' => 0,
                'updated_rows' => 0,
                'message' => (string) __('admin-panel::messages.import_failed_all_or_nothing'),
                'finished_at' => now(),
            ])->save();
            $this->audit('import_failed');

            return;
        } catch (Throwable $exception) {
            $this->fail($exception);

            throw $exception;
        }

        $this->storeErrors($errors);
        $this->storeNotes($notes);
        $this->import->forceFill([
            ...$counts,
            'status' => Import::COMPLETED,
            'finished_at' => now(),
        ])->save();
        $this->audit('import_completed');
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<int, list<string>>  $errors
     * @param  array<string, array<int, mixed>>  $notes
     */
    private function saveRows(array &$counts, array &$errors, array &$notes, bool $allOrNothing): void
    {
        foreach ($this->chunks() as $chunk) {
            $evaluated = $this->evaluateChunk($chunk);

            DB::transaction(function () use ($evaluated, &$counts, &$errors, &$notes) {
                foreach ($evaluated as $number => $row) {
                    if ($row['errors'] !== []) {
                        $errors[$number] = $row['errors'];
                        $counts['error_rows']++;

                        // All-or-nothing goes on checking, to list every error, and rolls back at the end.
                        continue;
                    }

                    // Existing records stay unless updating them was chosen.
                    if ($row['action'] === 'update' && $this->importer->skipsExisting() && ! $this->import->update_existing) {
                        $row['action'] = 'skip';
                        $row['skip'] = (string) __('admin-panel::messages.import_skip_existing');
                    } elseif ($row['action'] === 'update' && $row['problem'] !== null) {
                        $row['action'] = 'skip';
                        $row['skip'] = $row['problem'];
                    }

                    if ($row['action'] === 'skip') {
                        $counts['valid_rows']++;
                        $counts['skipped_rows']++;
                        $this->note($notes, $number, [...$row, 'warnings' => [], 'changes' => []]);

                        continue;
                    }

                    try {
                        // A savepoint per row: a row that fails to save does not undo the others.
                        $created = DB::transaction(function () use ($row) {
                            $existing = $this->importer->find($row['data']);
                            // Blank cells do not erase what an existing record already has.
                            $data = $existing === null ? $row['data'] : array_diff_key($row['data'], array_flip($row['blank']));
                            $this->importer->save($data, $existing);

                            return $existing === null;
                        });
                    } catch (Throwable $exception) {
                        report($exception);
                        $errors[$number] = [(string) __('admin-panel::messages.import_error_save')];
                        $counts['error_rows']++;

                        continue;
                    }

                    $counts['valid_rows']++;
                    $counts[$created ? 'created_rows' : 'updated_rows']++;
                    $this->note($notes, $number, [...$row, 'changes' => $created ? [] : $row['changes']]);
                }
            });

            if (! $allOrNothing) {
                // In all-or-nothing mode the import row is inside the transaction; progress shows after it.
                $this->import->forceFill(['processed_rows' => $this->import->processed_rows + count($chunk)])->save();
            }
        }
    }

    // Rows -------------------------------------------------------------------------------

    /**
     * @return \Generator<int, array<int, list<mixed>>>
     */
    private function chunks(): \Generator
    {
        $size = max(1, $this->importer->chunkSize());
        $chunk = [];

        foreach (SpreadsheetReader::open($this->import->sourcePath(), $this->import->format)->dataRows() as $number => $values) {
            $chunk[$number] = $values;

            if (count($chunk) >= $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    /**
     * Converts and validates a chunk of rows and tells which would update an existing record.
     *
     * @param  array<int, list<mixed>>  $chunk
     * @return array<int, array{data: array<string, mixed>, display: array<string, string>, errors: list<string>, action: string|null, blank: list<string>, skip: string|null, problem: string|null, warnings: list<string>, changes: list<string>}>
     */
    private function evaluateChunk(array $chunk): array
    {
        $rows = [];

        foreach ($chunk as $number => $values) {
            $rows[$number] = $this->evaluate($number, $values);
        }

        return $this->importer->skipsExisting() ? $this->match($rows) : $this->matchByUniqueField($rows);
    }

    /**
     * Importers that update by their unique field: one query for the chunk.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function matchByUniqueField(array $rows): array
    {
        $field = $this->importer->uniqueBy();
        $keys = [];

        if ($field !== null) {
            foreach ($rows as $row) {
                if ($row['errors'] === [] && $row['skip'] === null && ($row['data'][$field] ?? null) !== null) {
                    $keys[] = $row['data'][$field];
                }
            }
        }

        $existing = array_flip($this->importer->existingKeys(array_values(array_unique($keys))));

        foreach ($rows as $number => $row) {
            if ($row['errors'] !== []) {
                continue;
            }

            $key = $field !== null ? ($row['data'][$field] ?? null) : null;
            $rows[$number]['action'] = match (true) {
                $row['skip'] !== null => 'skip',
                $key !== null && isset($existing[(string) $key]) => 'update',
                default => 'create',
            };

            if ($row['skip'] === null) {
                $rows[$number]['warnings'] = $this->importer->warnings($row['data'], null);
            }
        }

        return $rows;
    }

    /**
     * Importers that keep what exists: each row looks for its record, to say
     * what would change and what deserves a look.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function match(array $rows): array
    {
        foreach ($rows as $number => $row) {
            if ($row['errors'] !== []) {
                continue;
            }

            if ($row['skip'] !== null) {
                $rows[$number]['action'] = 'skip';

                continue;
            }

            $existing = $this->importer->find($row['data']);
            $rows[$number]['action'] = $existing === null ? 'create' : 'update';
            $rows[$number]['warnings'] = $this->importer->warnings($row['data'], $existing);

            if ($existing === null) {
                continue;
            }

            $filled = array_diff_key($row['data'], array_flip($row['blank']));
            $problem = $this->importer->updateProblem($filled, $existing);

            // It exists all the same; the reason matters only if updating is chosen.
            if ($problem !== null) {
                $rows[$number]['problem'] = $problem;
                $rows[$number]['changes'] = [$problem];

                continue;
            }

            foreach ($this->importer->changes($filled, $existing) as $label => [$before, $after]) {
                $rows[$number]['changes'][] = (string) __('admin-panel::messages.import_change_line', [
                    'field' => $label,
                    'before' => $before === '' ? '—' : $before,
                    'after' => $after === '' ? '—' : $after,
                ]);
            }
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $values
     * @return array{data: array<string, mixed>, display: array<string, string>, errors: list<string>, action: string|null, blank: list<string>, skip: string|null, problem: string|null, warnings: list<string>, changes: list<string>}
     */
    private function evaluate(int $number, array $values): array
    {
        $columns = $this->importer->columnMap();
        $data = [];
        $display = [];
        $blank = [];
        $errors = [];
        $rules = [];
        $attributes = [];

        foreach ($this->import->mapping ?? [] as $field => $index) {
            $column = $columns[$field] ?? null;

            if ($column === null || $index === null) {
                continue;
            }

            $raw = $values[$index] ?? null;

            if (ImportColumn::isBlank($raw)) {
                $blank[] = $field;
            }
            $value = $column->parse($raw);

            if ($value instanceof ParseError) {
                $errors[] = $column->label().': '.$value->message;
                $display[$field] = $raw instanceof \DateTimeInterface ? $raw->format('Y-m-d') : (string) ($raw ?? '');

                continue;
            }

            $data[$field] = $value;
            $display[$field] = $column->display($value);
            $rules[$field] = [$column->isRequired() ? 'required' : 'nullable', ...$column->typeRules(), ...$column->getRules()];
            $attributes[$field] = $column->label();
        }

        $row = ['data' => $data, 'display' => $display, 'errors' => [], 'action' => null, 'blank' => $blank, 'skip' => null, 'problem' => null, 'warnings' => [], 'changes' => []];

        // Before any rule: an example row need not be valid to be left out.
        if ($this->importer->skipsExampleRows() && $this->isExample($data)) {
            return [...$row, 'skip' => (string) __('admin-panel::messages.import_skip_example')];
        }

        if ($rules !== []) {
            $validator = Validator::make($data, $rules, [], $attributes);

            foreach ($validator->errors()->all() as $message) {
                $errors[] = $message;
            }
        }

        if ($errors === []) {
            foreach ($this->importer->validateRow($data) as $message) {
                $errors[] = (string) $message;
            }
        }

        if ($errors === []) {
            foreach ($this->importer->rowKeys($data) as $key) {
                if (isset($this->seenKeys[$key])) {
                    $field = $this->importer->uniqueBy();
                    $errors[] = $field !== null && isset($columns[$field])
                        ? (string) __('admin-panel::messages.import_error_duplicate', ['column' => $columns[$field]->label(), 'row' => $this->seenKeys[$key]])
                        : (string) __('admin-panel::messages.import_error_repeated', ['row' => $this->seenKeys[$key]]);

                    break;
                }
            }

            if ($errors === []) {
                foreach ($this->importer->rowKeys($data) as $key) {
                    $this->seenKeys[$key] = $number;
                }
            }
        }

        if ($errors === []) {
            foreach ($data as $name => $value) {
                $data[$name] = $columns[$name]->transform($value, $data);
            }
        }

        return [...$row, 'data' => $data, 'errors' => $errors];
    }

    /**
     * Whether every mapped cell says what one of the template's examples says.
     *
     * @param  array<string, mixed>  $data
     */
    private function isExample(array $data): bool
    {
        $columns = $this->importer->columnMap();
        $count = max([0, ...array_map(fn (ImportColumn $column) => $column->exampleCount(), $columns)]);

        for ($index = 0; $index < $count; $index++) {
            $matches = $data !== [];

            foreach ($data as $field => $value) {
                $example = $columns[$field]->getExample($index);
                $expected = $columns[$field]->parse($example);

                if ($value !== $expected && ! (is_string($value) && is_string($expected) && mb_strtolower($value) === mb_strtolower($expected))) {
                    $matches = false;

                    break;
                }
            }

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    // Bookkeeping -------------------------------------------------------------------------

    /**
     * @return array{skipped: array<int, string>, warnings: array<int, list<string>>, changes: array<int, list<string>>}
     */
    private static function noNotes(): array
    {
        return ['skipped' => [], 'warnings' => [], 'changes' => []];
    }

    /**
     * @param  array<string, array<int, mixed>>  $notes
     * @param  array<string, mixed>  $row
     */
    private function note(array &$notes, int $number, array $row): void
    {
        if ($row['action'] === 'skip') {
            $notes['skipped'][$number] = $row['skip'];
        }

        if ($row['warnings'] !== []) {
            $notes['warnings'][$number] = $row['warnings'];
        }

        if ($row['changes'] !== []) {
            $notes['changes'][$number] = $row['changes'];
        }
    }

    /**
     * @param  array<string, array<int, mixed>>  $notes
     */
    private function storeNotes(array $notes): void
    {
        Storage::disk($this->import->disk)->put($this->import->notesPath(), (string) json_encode($notes, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<int, list<string>>  $errors
     */
    private function storeErrors(array $errors): void
    {
        Storage::disk($this->import->disk)->put($this->import->errorsPath(), (string) json_encode($errors, JSON_UNESCAPED_UNICODE));
    }

    private function fail(Throwable $exception): void
    {
        report($exception);

        $this->import->forceFill([
            'status' => Import::FAILED,
            'message' => (string) __('admin-panel::messages.import_failed_unexpected'),
            'finished_at' => now(),
        ])->save();
    }

    private function audit(string $event): void
    {
        app(Auditor::class)->record($event, $this->import, properties: [
            'importer' => $this->importer->label(),
            'file' => $this->import->file_name,
            'mode' => (string) __('admin-panel::messages.import_mode_'.$this->import->mode),
            'created_rows' => $this->import->created_rows,
            'updated_rows' => $this->import->updated_rows,
            ...($this->import->skipped_rows > 0 ? ['skipped_rows' => $this->import->skipped_rows] : []),
            'error_rows' => $this->import->error_rows,
        ]);
    }
}
