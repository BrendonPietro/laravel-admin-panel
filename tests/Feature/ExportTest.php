<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Audit\AuditPresenter;
use BrendonPietro\AdminPanel\Exports\TableExport;
use BrendonPietro\AdminPanel\Exports\TableExportWriter;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Jobs\GenerateExport;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Export;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Tables\Category;
use BrendonPietro\AdminPanel\Tests\Tables\ExportableProductsTable;
use BrendonPietro\AdminPanel\Tests\Tables\Product;
use BrendonPietro\AdminPanel\Tests\Tables\ProductsTable;
use BrendonPietro\AdminPanel\Tests\TestCase;
use DateTimeInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use ZipArchive;

class ExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        (require __DIR__.'/../../database/migrations/2026_01_01_000500_create_imports_table.php')->up();
        (require __DIR__.'/../../database/migrations/2026_01_01_000700_add_existing_choice_to_imports_table.php')->up();
        (require __DIR__.'/../../database/migrations/2026_01_01_000600_create_exports_table.php')->up();

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('category_id')->nullable();
            $table->integer('price')->nullable();
            $table->integer('weight')->nullable();
            $table->boolean('active')->default(false);
            $table->string('status')->default('draft');
            $table->date('released_on')->nullable();
            $table->timestamps();
        });

        $mugs = Category::create(['name' => 'Mugs']);
        $plates = Category::create(['name' => 'Plates']);

        Product::create(['name' => 'Blue mug', 'category_id' => $mugs->id, 'price' => 123456, 'weight' => 1500, 'active' => true, 'status' => 'published', 'released_on' => '2026-01-10']);
        Product::create(['name' => 'Flat plate', 'category_id' => $plates->id, 'price' => 900, 'weight' => 250, 'active' => false, 'status' => 'draft', 'released_on' => '2026-03-05']);
        Product::create(['name' => 'Big mug', 'category_id' => $mugs->id, 'price' => 4500, 'active' => false, 'status' => 'published', 'released_on' => null]);
        Product::create(['name' => 'Old bowl', 'category_id' => $plates->id, 'price' => 100, 'active' => false, 'status' => 'archived']);

        AdminPanel::permissions(fn (PermissionRegistry $permissions) => $permissions->module('products', 'Products')->crud()->actions(['export']));
        ExportableProductsTable::$formats = TableExport::FORMATS;
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach (glob(sys_get_temp_dir().'/ap-test-*') ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function exporter(array $permissions = ['products.view', 'products.export']): User
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Staff', $permissions)]);
        $this->actingAs($user);

        return $user;
    }

    /**
     * @return array{name: string, path: string}
     */
    private function downloaded(Testable $component): array
    {
        $download = data_get($component->effects, 'download');
        $this->assertNotNull($download, 'Nothing was downloaded.');

        $path = sys_get_temp_dir().'/ap-test-'.Str::random(8).'.'.pathinfo($download['name'], PATHINFO_EXTENSION);
        file_put_contents($path, base64_decode($download['content']));

        return ['name' => $download['name'], 'path' => $path];
    }

    /**
     * @return list<list<mixed>>
     */
    private function xlsxRows(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            break;
        }

        $reader->close();

        return $rows;
    }

    private function xlsxPart(string $path, string $part): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $content = (string) $zip->getFromName($part);
        $zip->close();

        return $content;
    }

    // Excel -------------------------------------------------------------------------------

    public function test_excel_export_has_the_filtered_rows_and_visible_columns_with_real_numbers(): void
    {
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->set('filters.status', 'published')
            ->call('toggleColumn', 'category.name')
            ->call('toggleColumn', 'weight')
            ->call('sortBy', 'price')
            ->assertSee('Export')
            ->call('export', 'xlsx');

        $file = $this->downloaded($component);
        $this->assertMatchesRegularExpression('/^product-list-\d{4}-\d{2}-\d{2}-\d{6}\.xlsx$/', $file['name']);

        $rows = $this->xlsxRows($file['path']);
        $this->assertSame(['Name', 'Price', 'Weight', 'Active', 'Status', 'Released'], $rows[0]);
        $this->assertCount(3, $rows);

        [$big, $blue] = [$rows[1], $rows[2]];
        $this->assertSame('Big mug', $big[0]);
        $this->assertEquals(45, $big[1]);
        $this->assertIsNumeric($big[1]);
        $this->assertSame('', $big[2]);
        $this->assertSame(['No', 'Published', ''], array_slice($big, 3));
        $this->assertSame(['Blue mug', 1234.56, 1.5, 'Yes', 'Published'], array_slice($blue, 0, 5));
        $this->assertInstanceOf(DateTimeInterface::class, $blue[5]);
        $this->assertSame('2026-01-10', $blue[5]->format('Y-m-d'));

        // Number formats, bold header and fitted widths.
        $styles = $this->xlsxPart($file['path'], 'xl/styles.xml');
        $this->assertStringContainsString('formatCode="&quot;$ &quot;#,##0.00"', $styles);
        $this->assertStringContainsString('formatCode="#,##0.000&quot; kg&quot;"', $styles);
        $this->assertStringContainsString('formatCode="yyyy-mm-dd"', $styles);
        $this->assertStringContainsString('<b/>', $styles);
        $sheet = $this->xlsxPart($file['path'], 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<cols>', $sheet);
        $this->assertStringContainsString('ySplit="1"', $sheet);
    }

    public function test_search_is_applied_and_the_export_is_audited(): void
    {
        $user = $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->set('search', 'mug')
            ->set('filters.active', '1')
            ->call('export', 'csv');

        $lines = explode("\r\n", trim(substr((string) file_get_contents($this->downloaded($component)['path']), 3)));
        $this->assertCount(2, array_filter(explode("\n", str_replace("\r\n", "\n", implode("\n", $lines)))));

        $log = AuditLog::query()->where('event', 'exported')->sole();
        $this->assertSame((string) $user->getKey(), $log->user_id);
        $this->assertSame('Product list · CSV · 1 row', $log->auditable_label);
        $this->assertSame('Product list · CSV · 1 row', app(AuditPresenter::class)->subject($log));
        $this->assertSame([
            'table' => 'Product list',
            'format' => 'CSV (.csv)',
            'rows' => 1,
            'criteria' => 'Search: “mug” · Active: Yes',
        ], $log->properties);
    }

    // CSV ---------------------------------------------------------------------------------

    public function test_csv_export_uses_semicolons_and_a_utf8_bom(): void
    {
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->call('toggleColumn', 'weight')
            ->call('export', 'csv');

        $content = (string) file_get_contents($this->downloaded($component)['path']);
        $this->assertStringStartsWith("\u{FEFF}", $content);

        $lines = array_map('trim', explode("\n", trim(substr($content, 3))));
        $this->assertSame('Name;Category;Price;Weight;Active;Status;Released', $lines[0]);
        $this->assertSame('"Big mug";Mugs;45.00;;No;Published;', $lines[1]);
        $this->assertSame('"Blue mug";Mugs;1234.56;1.5;Yes;Published;2026-01-10', $lines[2]);
        $this->assertSame('"Flat plate";Plates;9.00;0.25;No;Draft;2026-03-05', $lines[3]);
        $this->assertCount(4, $lines);
    }

    public function test_csv_numbers_follow_the_locale(): void
    {
        app()->setLocale('pt_BR');
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->call('toggleColumn', 'weight')
            ->set('search', 'Blue')
            ->call('export', 'csv');

        $lines = array_map('trim', explode("\n", trim(substr((string) file_get_contents($this->downloaded($component)['path']), 3))));
        $this->assertSame('"Blue mug";Mugs;1234,56;1,5;Sim;Published;2026-01-10', $lines[1]);
    }

    // PDF ---------------------------------------------------------------------------------

    public function test_pdf_export_is_landscape_with_many_columns(): void
    {
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)->call('export', 'pdf');
        $file = $this->downloaded($component);
        $pdf = (string) file_get_contents($file['path']);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringEndsWith('.pdf', $file['name']);
        // 6 visible columns: portrait (A4 595 x 842).
        $this->assertMatchesRegularExpression('#/MediaBox \[0\.0+ 0\.0+ 595\.\d+ 841\.\d+\]#', $pdf);

        $component->call('toggleColumn', 'weight')->call('export', 'pdf');
        $pdf = (string) file_get_contents($this->downloaded($component)['path']);
        // 7 columns: landscape.
        $this->assertMatchesRegularExpression('#/MediaBox \[0\.0+ 0\.0+ 841\.\d+ 595\.\d+\]#', $pdf);
    }

    public function test_pdf_header_has_the_title_filters_date_and_author(): void
    {
        $this->travelTo(now()->setDate(2026, 5, 4)->setTime(9, 30));

        $writer = new TableExportWriter(
            title: 'Product list',
            columns: [Column::make('name', 'Name'), Column::make('price', 'Price')->money('$')],
            records: Product::query()->orderBy('name')->get(),
            criteria: ['Search: “mug”', 'Status: Published'],
            generatedBy: 'Ada Lovelace',
            generatedAt: now(),
        );

        $html = view('admin-panel::exports.pdf', [
            'title' => $writer->title,
            'brand' => 'Acme Admin',
            'logo' => null,
            'columns' => $writer->columns,
            'rows' => [['Blue mug', '$ 1,234.56']],
            'criteria' => $writer->criteria,
            'generatedBy' => $writer->generatedBy,
            'generatedAt' => now()->translatedFormat('m/d/Y g:i A'),
        ])->render();

        $this->assertStringContainsString('Acme Admin', $html);
        $this->assertStringContainsString('<h1>Product list</h1>', $html);
        $this->assertStringContainsString('Generated on 05/04/2026 9:30 AM', $html);
        $this->assertStringContainsString('By Ada Lovelace', $html);
        $this->assertStringContainsString('Search: “mug” · Status: Published', $html);
        $this->assertStringContainsString('1 row', $html);
        $this->assertStringContainsString('$ 1,234.56', $html);

        $path = sys_get_temp_dir().'/ap-test-'.Str::random(8).'.pdf';
        $this->assertSame(4, $writer->write('pdf', $path));
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($path));
    }

    public function test_pdf_is_refused_above_its_row_limit(): void
    {
        config(['admin-panel.exports.pdf_max_rows' => 2]);
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->call('export', 'pdf')
            ->assertDispatched('toast', type: 'error', message: 'PDFs are limited to 2 rows. Filter the table or export to Excel.');

        $this->assertNull(data_get($component->effects, 'download'));
    }

    // Permissions -----------------------------------------------------------------------------

    public function test_export_requires_the_module_export_permission(): void
    {
        $this->exporter(['products.view']);

        Livewire::test(ExportableProductsTable::class)
            ->assertDontSee('Excel (.xlsx)')
            ->call('export', 'xlsx')
            ->assertForbidden();

        $this->assertFalse(AuditLog::query()->where('event', 'exported')->exists());
    }

    public function test_only_the_declared_formats_are_offered(): void
    {
        ExportableProductsTable::$formats = ['xlsx'];
        $this->exporter();

        Livewire::test(ExportableProductsTable::class)
            ->assertSee('Excel (.xlsx)')
            ->assertDontSee('PDF (.pdf)')
            ->call('export', 'pdf')
            ->assertNotFound();

        $this->expectException(InvalidArgumentException::class);
        TableExport::make('products.export')->formats(['docx']);
    }

    public function test_tables_without_exporting_have_no_export_menu(): void
    {
        $this->exporter();

        Livewire::test(ProductsTable::class)
            ->assertDontSee('Excel (.xlsx)')
            ->call('export', 'xlsx')
            ->assertNotFound();
    }

    public function test_empty_results_are_not_exported(): void
    {
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->set('search', 'nothing like this')
            ->call('export', 'xlsx')
            ->assertDispatched('toast', type: 'warning');

        $this->assertNull(data_get($component->effects, 'download'));
    }

    // Large exports ---------------------------------------------------------------------------

    public function test_rows_are_read_in_chunks(): void
    {
        config(['admin-panel.exports.chunk_size' => 1]);
        $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)->call('export', 'xlsx');

        $this->assertCount(4, $this->xlsxRows($this->downloaded($component)['path']));
    }

    public function test_large_exports_run_in_the_queue_and_download_when_ready(): void
    {
        Queue::fake();
        config(['admin-panel.exports.queue_after_rows' => 1]);
        $user = $this->exporter();

        $component = Livewire::test(ExportableProductsTable::class)
            ->set('filters.category', [(string) Category::query()->where('name', 'Mugs')->value('id')])
            ->call('toggleColumn', 'category.name')
            ->call('export', 'xlsx')
            ->assertDispatched('toast', type: 'info');

        $this->assertNull(data_get($component->effects, 'download'));

        $export = Export::query()->sole();
        $this->assertSame([Export::PENDING, 'xlsx', 2, (string) $user->getKey(), 'Product list'], [$export->status, $export->format, $export->total_rows, $export->user_id, $export->title]);
        $this->assertCount(1, $component->get('pendingExports'));

        $job = null;
        Queue::assertPushed(GenerateExport::class, function (GenerateExport $pushed) use (&$job) {
            $job = $pushed;

            return true;
        });
        $this->assertSame(['category.name', 'weight'], $job->state['hiddenColumns'] ?? null);
        $this->assertArrayNotHasKey('pendingExports', $job->state);

        // Still running: nothing happens.
        $component->call('checkExports')->assertNoRedirect();

        // The worker runs the job, outside of any request.
        auth()->forgetGuards();
        $job->handle();
        $this->actingAs($user);

        $export->refresh();
        $this->assertSame(Export::COMPLETED, $export->status);
        $this->assertTrue($export->isReady());
        Storage::disk('local')->assertExists($export->path);

        $path = sys_get_temp_dir().'/ap-test-'.Str::random(8).'.xlsx';
        file_put_contents($path, Storage::disk('local')->get($export->path));
        $rows = $this->xlsxRows($path);
        $this->assertSame(['Name', 'Price', 'Active', 'Status', 'Released'], $rows[0]);
        $this->assertSame(['Big mug', 'Blue mug'], [$rows[1][0], $rows[2][0]]);

        $log = AuditLog::query()->where('event', 'exported')->sole();
        $this->assertSame((string) $user->getKey(), $log->user_id);
        $this->assertSame('Category: Mugs', $log->properties['criteria']);
        $this->assertSame('Product list · Excel · 2 rows', $log->auditable_label);

        $component->call('checkExports')
            ->assertRedirect(route('admin-panel.exports.download', $export))
            ->assertDispatched('toast', type: 'success')
            ->assertSet('pendingExports', []);

        $this->get(route('admin-panel.exports.index'))->assertOk()->assertSee('Product list')->assertSee('Ready');
        $this->get(route('admin-panel.exports.download', $export))->assertOk()->assertDownload($export->file_name);

        // Other users can't download it.
        $this->actingAs($this->createUser(['email' => 'other@example.com']));
        $this->get(route('admin-panel.exports.download', $export))->assertNotFound();
        $this->get(route('admin-panel.exports.index'))->assertOk()->assertDontSee('Product list');
    }

    public function test_failed_queued_exports_are_reported(): void
    {
        $user = $this->exporter();
        $export = Export::query()->create([
            'user_id' => (string) $user->getKey(), 'title' => 'Product list', 'format' => 'xlsx', 'file_name' => 'x.xlsx',
            'disk' => 'local', 'status' => Export::PENDING,
        ]);

        $job = new GenerateExport($export, 'App\\Missing\\Table', []);

        try {
            $job->handle();
            $this->fail('The job should have failed.');
        } catch (\Throwable) {
            // reported by the queue
        }

        $this->assertSame(Export::FAILED, $export->refresh()->status);
    }

    // Columns ---------------------------------------------------------------------------------

    public function test_columns_give_spreadsheet_values_and_formats(): void
    {
        $product = new Product(['price' => 123456, 'weight' => 1500, 'released_on' => '2026-01-10', 'name' => 'Mug']);

        $this->assertSame(1234.56, Column::make('price')->money()->spreadsheetValue($product));
        $this->assertSame('"R$ "#,##0.00', Column::make('price')->money('R$')->spreadsheetFormat());
        $this->assertSame(1.5, Column::make('weight')->weight()->spreadsheetValue($product));
        $this->assertSame(1500, Column::make('weight')->weight('g')->spreadsheetValue($product));
        $this->assertSame('#,##0" g"', Column::make('weight')->weight('g')->spreadsheetFormat());
        $this->assertSame('#,##0.0', Column::make('price')->number(1)->spreadsheetFormat());
        $this->assertSame('dd/mm/yyyy', Column::make('released_on')->date('d/m/Y')->spreadsheetFormat());
        $this->assertSame('mm/dd/yyyy h:mm AM/PM', Column::make('released_on')->dateTime()->spreadsheetFormat());
        $this->assertNull(Column::make('name')->spreadsheetFormat());
        $this->assertSame('MUG', Column::make('name')->format(fn ($value) => strtoupper($value))->spreadsheetValue($product));
        $this->assertNull(Column::make('missing')->money()->spreadsheetValue($product));
        $this->assertFalse(Column::make('name')->exportable(false)->isExportable());
    }

    // Pruning -----------------------------------------------------------------------------------

    public function test_old_import_and_export_files_are_pruned(): void
    {
        Storage::disk('local')->put('admin-panel/exports/old/a.xlsx', 'x');
        Storage::disk('local')->put('admin-panel/exports/new/b.xlsx', 'x');
        Storage::disk('local')->put('admin-panel/imports/old/source.csv', 'x');
        Storage::disk('local')->put('keep.txt', 'x');

        $old = Export::query()->create(['title' => 'A', 'format' => 'xlsx', 'file_name' => 'a.xlsx', 'disk' => 'local', 'path' => 'admin-panel/exports/old/a.xlsx', 'status' => Export::COMPLETED]);
        $old->forceFill(['created_at' => now()->subDays(8)])->save();
        Export::query()->create(['title' => 'B', 'format' => 'xlsx', 'file_name' => 'b.xlsx', 'disk' => 'local', 'path' => 'admin-panel/exports/new/b.xlsx', 'status' => Export::COMPLETED]);
        $import = Import::query()->create(['importer' => 'items', 'file_name' => 'a.csv', 'disk' => 'local', 'directory' => 'admin-panel/imports/old', 'format' => 'csv', 'status' => Import::COMPLETED]);
        $import->forceFill(['created_at' => now()->subDays(31)])->save();

        $this->artisan('admin-panel:spreadsheets-prune')->assertSuccessful();
        // A second run does not touch the pruned import (its directory is empty now).
        $this->artisan('admin-panel:spreadsheets-prune')->assertSuccessful();

        Storage::disk('local')->assertMissing('admin-panel/exports/old/a.xlsx');
        Storage::disk('local')->assertExists('admin-panel/exports/new/b.xlsx');
        Storage::disk('local')->assertMissing('admin-panel/imports/old/source.csv');
        Storage::disk('local')->assertExists('keep.txt');
        $this->assertSame(['B'], Export::query()->pluck('title')->all());
        $this->assertSame('', $import->refresh()->directory);
        $this->assertFalse($import->hasFiles());
    }
}
