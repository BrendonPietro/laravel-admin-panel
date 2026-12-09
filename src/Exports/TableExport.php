<?php

namespace BrendonPietro\AdminPanel\Exports;

use InvalidArgumentException;

/**
 * Turns on the "Export" menu of a table:
 *
 *     protected function exporting(): ?TableExport
 *     {
 *         return TableExport::make('products.export')->title(__('products.title'));
 *     }
 *
 * The export has the table's search, filters, sort and visible columns of
 * the moment. Declare the permission in the app (->actions(['export'])).
 */
final class TableExport
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    private ?string $title = null;

    /** @var list<string> */
    private array $formats = self::FORMATS;

    private ?string $fileName = null;

    private ?int $landscapeAfter = null;

    private function __construct(private readonly string $permission) {}

    public static function make(string $permission): self
    {
        return new self($permission);
    }

    public function permission(): string
    {
        return $this->permission;
    }

    /**
     * Title of the PDF and of the Excel sheet (and the file name, unless set).
     */
    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    /**
     * @param  list<string>  $formats  among xlsx, csv and pdf
     */
    public function formats(array $formats): self
    {
        foreach ($formats as $format) {
            if (! in_array($format, self::FORMATS, true)) {
                throw new InvalidArgumentException("Unknown export format [{$format}].");
            }
        }

        $this->formats = array_values(array_unique($formats));

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getFormats(): array
    {
        return $this->formats;
    }

    /**
     * File name without extension; the date and time are added.
     */
    public function fileName(string $fileName): self
    {
        $this->fileName = $fileName;

        return $this;
    }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    /**
     * PDFs with more columns than this are landscape (default: config).
     */
    public function landscapeAfter(int $columns): self
    {
        $this->landscapeAfter = $columns;

        return $this;
    }

    public function getLandscapeAfter(): int
    {
        return $this->landscapeAfter ?? (int) config('admin-panel.exports.pdf_landscape_after_columns', 6);
    }
}
