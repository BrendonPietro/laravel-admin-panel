<?php

namespace BrendonPietro\AdminPanel\Exports;

use BrendonPietro\AdminPanel\Spreadsheets\Cells;
use BrendonPietro\AdminPanel\Spreadsheets\SheetStyles;
use BrendonPietro\AdminPanel\Tables\Column;
use Carbon\CarbonInterface;
use Dompdf\Dompdf;
use Dompdf\Options as PdfOptions;
use Iterator;
use IteratorAggregate;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as CsvOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Traversable;

/**
 * Writes the rows of a table to Excel, CSV or PDF. Records are read one at a
 * time from an iterator (e.g. a lazy query), so large exports do not load
 * everything in memory (PDFs are limited by the caller: the whole document
 * is built at once).
 */
final class TableExportWriter
{
    /** Rows read before writing, to size the Excel columns. */
    private const SAMPLE_ROWS = 200;

    /**
     * @param  list<Column>  $columns
     * @param  iterable<mixed>  $records
     * @param  list<string>  $criteria  applied search and filters, as text
     */
    public function __construct(
        public readonly string $title,
        public readonly array $columns,
        private readonly iterable $records,
        public readonly array $criteria = [],
        public readonly ?string $generatedBy = null,
        public readonly ?CarbonInterface $generatedAt = null,
        public readonly int $landscapeAfter = 6,
    ) {}

    /**
     * @return int rows written
     */
    public function write(string $format, string $path): int
    {
        return match ($format) {
            'xlsx' => $this->writeXlsx($path),
            'csv' => $this->writeCsv($path),
            'pdf' => $this->writePdf($path),
        };
    }

    private function writeXlsx(string $path): int
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(mb_substr((string) preg_replace('/[\[\]:*?\/\\\\]/', '', $this->title), 0, 31) ?: 'Sheet1');

        $styles = array_map(function (Column $column) {
            $format = $column->spreadsheetFormat();

            return $format === null ? null : (new Style)->setFormat($format);
        }, $this->columns);

        $iterator = $this->iterator();
        $iterator->rewind();
        $sample = [];

        while (count($sample) < self::SAMPLE_ROWS && $iterator->valid()) {
            $sample[] = $iterator->current();
            $iterator->next();
        }

        SheetStyles::fitColumns($writer, [
            $this->headers(),
            ...array_map(fn ($record) => array_map(fn (Column $column) => $column->text($record), $this->columns), $sample),
        ], 8, 60);
        SheetStyles::freezeHeader($writer);
        $writer->addRow(Cells::row($this->headers(), SheetStyles::header()));

        $count = 0;
        $addRow = function ($record) use ($writer, $styles, &$count) {
            $cells = [];

            foreach ($this->columns as $index => $column) {
                $cells[] = Cells::make($column->spreadsheetValue($record), $styles[$index]);
            }

            $writer->addRow(new Row($cells));
            $count++;
        };

        foreach ($sample as $record) {
            $addRow($record);
        }

        while ($iterator->valid()) {
            $addRow($iterator->current());
            $iterator->next();
        }

        $writer->close();

        return $count;
    }

    private function writeCsv(string $path): int
    {
        $options = new CsvOptions;
        $options->FIELD_DELIMITER = (string) config('admin-panel.exports.csv_delimiter', ';');
        $options->SHOULD_ADD_BOM = true;

        $writer = new CsvWriter($options);
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_map(Cells::csv(...), $this->headers())));
        $count = 0;

        foreach ($this->records as $record) {
            $writer->addRow(Row::fromValues(array_map(fn (Column $column) => Cells::csv($column->csvValue($record)), $this->columns)));
            $count++;
        }

        $writer->close();

        return $count;
    }

    private function writePdf(string $path): int
    {
        $rows = [];

        foreach ($this->records as $record) {
            $rows[] = array_map(fn (Column $column) => $column->text($record), $this->columns);
        }

        $landscape = count($this->columns) > $this->landscapeAfter;

        $html = view('admin-panel::exports.pdf', [
            'title' => $this->title,
            'brand' => (string) config('admin-panel.brand.name'),
            'logo' => $this->logoDataUri(),
            'columns' => $this->columns,
            'rows' => $rows,
            'criteria' => $this->criteria,
            'generatedBy' => $this->generatedBy,
            'generatedAt' => $this->generatedAt?->translatedFormat((string) __('admin-panel::messages.datetime_format')),
        ])->render();

        $options = new PdfOptions;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper((string) config('admin-panel.exports.pdf_paper', 'a4'), $landscape ? 'landscape' : 'portrait');
        $pdf->render();

        // "Page X of Y" at the bottom right of every page.
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $text = (string) __('admin-panel::messages.export_pdf_page', ['page' => '{PAGE_NUM}', 'pages' => '{PAGE_COUNT}']);
        $width = $pdf->getFontMetrics()->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], ['000', '000'], $text), $font, 8);
        $canvas->page_text($canvas->get_width() - $width - 28, $canvas->get_height() - 24, $text, $font, 8, [0.4, 0.4, 0.4]);

        file_put_contents($path, $pdf->output());

        return count($rows);
    }

    /**
     * @return list<string>
     */
    private function headers(): array
    {
        return array_map(fn (Column $column) => $column->label(), $this->columns);
    }

    private function iterator(): Iterator
    {
        $records = $this->records;

        while ($records instanceof IteratorAggregate) {
            $records = $records->getIterator();
        }

        if (is_array($records)) {
            return new \ArrayIterator($records);
        }

        /** @var Traversable<mixed> $records */
        return $records instanceof Iterator ? $records : new \IteratorIterator($records);
    }

    /**
     * The brand logo as a data URI, when it is a local image (Dompdf does not fetch remote files).
     */
    private function logoDataUri(): ?string
    {
        $logo = config('admin-panel.brand.logo');

        if (! is_string($logo) || $logo === '' || preg_match('#^(https?:)?//#', $logo)) {
            return null;
        }

        $path = is_file($logo) ? $logo : public_path(ltrim($logo, '/'));

        if (! is_file($path)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => null,
        };

        return $mime === null ? null : 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
