<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Imports\SpreadsheetReader;
use BrendonPietro\AdminPanel\Imports\UnreadableSpreadsheet;
use BrendonPietro\AdminPanel\Livewire\Imports\ImportWizard;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Tests\Imports\ItemImporter;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

/**
 * Files of a few KB that say they are huge: refused before they are walked,
 * with a message for who sent them.
 */
class SpreadsheetLimitsTest extends TestCase
{
    /** Seconds and MB a refusal may take: far above what it needs, far below reading the file through. */
    private const SECONDS = 3.0;

    private const MEGABYTES = 32;

    /**
     * @return array<string, array{string, string, string}> dimension, rows and the message's key
     */
    public static function files(): array
    {
        $row = fn (string $number, string $attributes = '') => "<row r=\"{$number}\"{$attributes}><c r=\"A{$number}\" t=\"inlineStr\"><is><t>x</t></is></c></row>";
        $rows = $row('1').$row('2');

        return [
            'spans of five million columns, no dimension' => ['', $row('1', ' spans="1:5000000"'), 'import_error_too_many_columns'],
            'dimension up to ZZZ99999999' => ['<dimension ref="A1:ZZZ99999999"/>', $rows, 'import_error_too_many_rows'],
            'dimension of too many columns only' => ['<dimension ref="A1:ZZZ2"/>', $rows, 'import_error_too_many_columns'],
            'dimension that is no reference' => ['<dimension ref="abc"/>', $rows, 'import_error_damaged'],
            'dimension without a reference' => ['<dimension/>', $rows, 'import_error_damaged'],
            'a row at twenty million' => ['', $row('1').$row('20000000'), 'import_error_too_many_rows'],
            'a row past the last one' => ['', $row('1').$row('1048577'), 'import_error_too_many_rows'],
            'a row number no integer holds' => ['', $row('1').$row('99999999999999999999'), 'import_error_too_many_rows'],
        ];
    }

    #[DataProvider('files')]
    public function test_a_small_file_that_says_it_is_huge_is_refused_at_once(string $dimension, string $rows, string $message): void
    {
        $path = $this->workbook($dimension, $rows);
        $this->assertLessThan(10 * 1024, filesize($path));

        [$seconds, $megabytes] = $this->measure(function () use ($path, $message): void {
            try {
                iterator_to_array(SpreadsheetReader::open($path, 'xlsx')->rows());
                $this->fail('The file was read.');
            } catch (UnreadableSpreadsheet $exception) {
                $this->assertSame(__('admin-panel::messages.'.$message), $exception->getMessage());
            }
        });

        $this->assertLessThan(self::SECONDS, $seconds);
        $this->assertLessThan(self::MEGABYTES, $megabytes);
    }

    #[DataProvider('files')]
    public function test_the_import_screen_says_why_and_keeps_nothing(string $dimension, string $rows, string $message): void
    {
        $this->setUpImportScreen();
        Exceptions::fake();
        $file = UploadedFile::fake()->createWithContent('items.xlsx', (string) file_get_contents($this->workbook($dimension, $rows)));

        // Opened and the file sent first: only reading it is timed.
        $screen = Livewire::test(ImportWizard::class, ['importer' => 'items'])->set('file', $file);

        [$seconds, $megabytes] = $this->measure(fn () => $screen->call('submitFile'));

        $screen->assertHasErrors('file')
            ->assertSee(__('admin-panel::messages.'.$message))
            ->assertSet('importId', null);

        $this->assertSame(0, Import::query()->count());
        // The file's fault, not the system's: nothing to report.
        Exceptions::assertNothingReported();
        $this->assertLessThan(self::SECONDS, $seconds);
        $this->assertLessThan(self::MEGABYTES, $megabytes);
    }

    public function test_the_last_row_and_column_of_excel_are_still_read(): void
    {
        $path = $this->workbook(
            '<dimension ref="A1:XFD1048576"/>',
            '<row r="1" spans="1:16384"><c r="A1" t="inlineStr"><is><t>first</t></is></c></row><row r="1048576"><c r="A1048576" t="inlineStr"><is><t>last</t></is></c></row>',
        );

        $rows = iterator_to_array(SpreadsheetReader::open($path, 'xlsx')->rows());

        $this->assertSame([1 => ['first'], 1048576 => ['last']], $rows);
    }

    protected function tearDown(): void
    {
        foreach (glob(sys_get_temp_dir().'/ap-limits-*') ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function setUpImportScreen(): void
    {
        $this->createUsersTable();
        (require __DIR__.'/../../database/migrations/2026_01_01_000500_create_imports_table.php')->up();
        (require __DIR__.'/../../database/migrations/2026_01_01_000700_add_existing_choice_to_imports_table.php')->up();
        Storage::fake('local');
        AdminPanel::importer(ItemImporter::class);

        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Staff', ['items.import'])]);
        $this->actingAs($user);
    }

    /**
     * A real .xlsx whose first sheet is replaced by what is given.
     */
    private function workbook(string $dimension, string $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ap-limits-').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['x']));
        $writer->close();

        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$dimension.'<sheetData>'.$rows.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * @return array{0: float, 1: float} seconds taken and MB of memory added at the peak
     */
    private function measure(callable $work): array
    {
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $started = hrtime(true);
        $work();

        return [(hrtime(true) - $started) / 1e9, (memory_get_peak_usage() - $before) / 1048576];
    }
}
