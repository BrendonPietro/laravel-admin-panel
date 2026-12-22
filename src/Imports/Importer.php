<?php

namespace BrendonPietro\AdminPanel\Imports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Imports one kind of record from a spreadsheet. The app declares the
 * columns and how each row is saved, and registers the importer:
 *
 *     class ProductImporter extends Importer
 *     {
 *         public static function key(): string { return 'products'; }
 *
 *         public function label(): string { return __('products.title'); }
 *
 *         public function model(): ?string { return Product::class; }
 *
 *         public function uniqueBy(): ?string { return 'code'; }   // create or update by code
 *
 *         public function columns(): array
 *         {
 *             return [
 *                 ImportColumn::make('code', 'products.code')->required(),
 *                 ImportColumn::make('name', 'products.name')->required()->rules(['max:100']),
 *                 ImportColumn::make('price', 'products.price')->money()->required(),
 *             ];
 *         }
 *     }
 *
 *     AdminPanel::importer(ProductImporter::class);
 *
 * The screen is at route('admin-panel.imports.show', 'products') and needs
 * the permission "products.import" (see permission()).
 */
abstract class Importer
{
    /**
     * Identifies the importer in URLs, permissions and the imports log.
     */
    abstract public static function key(): string;

    abstract public function label(): string;

    /**
     * @return list<ImportColumn>
     */
    abstract public function columns(): array;

    /**
     * The model the default find() and save() work with.
     *
     * @return class-string<Model>|null
     */
    public function model(): ?string
    {
        return null;
    }

    /**
     * Field that identifies an existing record: rows whose value matches one
     * are updated, the others are created. Null creates every row.
     */
    public function uniqueBy(): ?string
    {
        return null;
    }

    /**
     * Ability needed to import (a permission declared by the app).
     */
    public function permission(): string
    {
        return static::key().'.import';
    }

    /**
     * Ability needed, on top of permission(), to change existing records from a
     * spreadsheet. Null: being allowed to import is enough. Without it the choice
     * is not offered, and asking for it anyway is refused.
     */
    public function updatePermission(): ?string
    {
        return null;
    }

    /**
     * How a row is called in what is said about it, next to its number.
     *
     * @param  array<string, mixed>  $data
     */
    public function rowTitle(array $data, ?Model $existing): ?string
    {
        $field = $this->uniqueBy();
        $value = $field === null ? null : ($existing?->getAttribute($field) ?? $data[$field] ?? null);

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * The values of the unique field that already exist, among the given ones.
     *
     * @param  list<mixed>  $values
     * @return list<string>
     */
    public function existingKeys(array $values): array
    {
        $field = $this->uniqueBy();

        if ($field === null || $values === []) {
            return [];
        }

        return $this->newQuery()->whereIn($field, $values)->pluck($field)->map(fn ($value) => (string) $value)->all();
    }

    /**
     * The record a row updates (by the unique field), or null to create one.
     *
     * @param  array<string, mixed>  $data
     */
    public function find(array $data): ?Model
    {
        $field = $this->uniqueBy();

        if ($field === null || ($data[$field] ?? null) === null) {
            return null;
        }

        return $this->newQuery()->where($field, $data[$field])->first();
    }

    /**
     * Saves one valid row. $data has the converted values keyed by field
     * (only the columns mapped to the spreadsheet).
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?Model $existing): Model
    {
        $model = $existing ?? $this->newModel();
        $model->forceFill($data)->save();

        return $model;
    }

    // What the person is told before anything is written --------------------------------

    /**
     * Whether existing records are left as they are unless the person asks, on
     * the preview, to update them (which then shows what changes). False: rows
     * matching a record update it.
     */
    public function skipsExisting(): bool
    {
        return false;
    }

    /**
     * Whether a row identical to one of the template's examples is left out.
     */
    public function skipsExampleRows(): bool
    {
        return false;
    }

    /**
     * Why this row can't update the existing record (null: it can).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProblem(array $data, Model $existing): ?string
    {
        return null;
    }

    /**
     * What deserves a look without stopping the row (e.g. a similar name).
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function warnings(array $data, ?Model $existing): array
    {
        return [];
    }

    /**
     * What makes two rows of one file the same record; the second is an error.
     * Default: the unique field.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function rowKeys(array $data): array
    {
        $field = $this->uniqueBy();
        $value = $field === null ? null : ($data[$field] ?? null);

        return $value === null ? [] : [mb_strtolower((string) $value)];
    }

    /**
     * What updating would change, as people read it. $data holds only the
     * filled cells. Nothing returned: the row changes nothing and is not counted
     * as an update.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{string, string}|string> label => [now, after], or a line to show as it is
     */
    public function changes(array $data, Model $existing): array
    {
        $changes = [];

        foreach ($this->columnMap() as $field => $column) {
            if (! array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            $before = $column->display($existing->getAttribute($field));
            $after = $column->display($data[$field]);

            if ($before !== $after) {
                $changes[$column->label()] = [$before, $after];
            }
        }

        return $changes;
    }

    /**
     * Extra validation messages for the row, after the column rules
     * (e.g. checks between columns). Return field => message.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function validateRow(array $data): array
    {
        return [];
    }

    /**
     * Rows read, validated and saved at a time.
     */
    public function chunkSize(): int
    {
        return (int) config('admin-panel.imports.chunk_size', 500);
    }

    /**
     * File name of the template, without extension.
     */
    public function templateName(): string
    {
        return static::key().'-template';
    }

    /**
     * @return array<string, ImportColumn>
     */
    final public function columnMap(): array
    {
        $map = [];

        foreach ($this->columns() as $column) {
            $map[$column->field] = $column;
        }

        return $map;
    }

    protected function newModel(): Model
    {
        $class = $this->model() ?? throw new LogicException(static::class.' must return a model() or override find(), existingKeys() and save().');

        return new $class;
    }

    /**
     * @return Builder<Model>
     */
    protected function newQuery()
    {
        return $this->newModel()->newQuery();
    }
}
