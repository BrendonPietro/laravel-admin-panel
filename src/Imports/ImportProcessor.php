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
 * created or updated. import() saves, in one of two modes:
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
        $counts = ['valid_rows' => 0, 'error_rows' => 0, 'created_rows' => 0, 'updated_rows' => 0];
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
                        $counts[$row['action'] === 'update' ? 'updated_rows' : 'created_rows']++;
                    }

                    if (count($preview) < $previewSize) {
                        $preview[] = ['row' => $number, 'values' => $row['display'], 'errors' => $row['errors'], 'action' => $row['action']];
                    }
                }

                $this->import->forceFill(['processed_rows' => $this->import->processed_rows + count($chunk)])->save();
            }
        } catch (Throwable $exception) {
            $this->fail($exception);

            throw $exception;
        }

        $this->storeErrors($errors);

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
            'message' => null,
        ])->save();

        $this->seenKeys = [];
        $counts = ['created_rows' => 0, 'updated_rows' => 0, 'error_rows' => 0, 'valid_rows' => 0];
        $errors = [];

        try {
            if ($mode === Import::MODE_ALL_OR_NOTHING) {
                DB::transaction(function () use (&$counts, &$errors) {
                    $this->saveRows($counts, $errors, true);

                    if ($errors !== []) {
                        throw new ImportAborted;
                    }
                });
            } else {
                $this->saveRows($counts, $errors, false);
            }
        } catch (ImportAborted) {
            $this->storeErrors($errors);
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
     */
    private function saveRows(array &$counts, array &$errors, bool $allOrNothing): void
    {
        foreach ($this->chunks() as $chunk) {
            $evaluated = $this->evaluateChunk($chunk);

            DB::transaction(function () use ($evaluated, &$counts, &$errors) {
                foreach ($evaluated as $number => $row) {
                    if ($row['errors'] !== []) {
                        $errors[$number] = $row['errors'];
                        $counts['error_rows']++;

                        // All-or-nothing goes on checking, to list every error, and rolls back at the end.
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
     * @return array<int, array{data: array<string, mixed>, display: array<string, string>, errors: list<string>, action: string|null, blank: list<string>}>
     */
    private function evaluateChunk(array $chunk): array
    {
        $rows = [];

        foreach ($chunk as $number => $values) {
            $rows[$number] = $this->evaluate($number, $values);
        }

        $field = $this->importer->uniqueBy();
        $keys = [];

        if ($field !== null) {
            foreach ($rows as $row) {
                if ($row['errors'] === [] && ($row['data'][$field] ?? null) !== null) {
                    $keys[] = $row['data'][$field];
                }
            }
        }

        $existing = array_flip($this->importer->existingKeys(array_values(array_unique($keys))));

        foreach ($rows as $number => $row) {
            if ($row['errors'] === []) {
                $key = $field !== null ? ($row['data'][$field] ?? null) : null;
                $rows[$number]['action'] = $key !== null && isset($existing[(string) $key]) ? 'update' : 'create';
            }
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $values
     * @return array{data: array<string, mixed>, display: array<string, string>, errors: list<string>, action: string|null, blank: list<string>}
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

        $field = $this->importer->uniqueBy();

        if ($errors === [] && $field !== null && ($data[$field] ?? null) !== null) {
            $key = mb_strtolower((string) $data[$field]);

            if (isset($this->seenKeys[$key])) {
                $errors[] = (string) __('admin-panel::messages.import_error_duplicate', [
                    'column' => $columns[$field]->label(),
                    'row' => $this->seenKeys[$key],
                ]);
            } else {
                $this->seenKeys[$key] = $number;
            }
        }

        if ($errors === []) {
            foreach ($data as $name => $value) {
                $data[$name] = $columns[$name]->transform($value, $data);
            }
        }

        return ['data' => $data, 'display' => $display, 'errors' => $errors, 'action' => null, 'blank' => $blank];
    }

    // Bookkeeping -------------------------------------------------------------------------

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
            'error_rows' => $this->import->error_rows,
        ]);
    }
}
