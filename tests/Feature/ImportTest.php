<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Imports\ErrorReport;
use BrendonPietro\AdminPanel\Imports\ImportColumn;
use BrendonPietro\AdminPanel\Imports\ImporterRegistry;
use BrendonPietro\AdminPanel\Imports\ImportProcessor;
use BrendonPietro\AdminPanel\Imports\ImportTemplate;
use BrendonPietro\AdminPanel\Imports\ParseError;
use BrendonPietro\AdminPanel\Imports\SpreadsheetReader;
use BrendonPietro\AdminPanel\Jobs\ProcessImport;
use BrendonPietro\AdminPanel\Livewire\Imports\ImportWizard;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Imports\Item;
use BrendonPietro\AdminPanel\Tests\Imports\ItemImporter;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class ImportTest extends TestCase
{
    private const HEADER = "Code;Name;Price;Weight;Active;Available on;Kind\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        (require __DIR__.'/../../database/migrations/2026_01_01_000500_create_imports_table.php')->up();
        (require __DIR__.'/../../database/migrations/2026_01_01_000700_add_existing_choice_to_imports_table.php')->up();

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->integer('price');
            $table->integer('weight')->nullable();
            $table->boolean('active')->default(true);
            $table->date('available_on')->nullable();
            $table->string('kind')->default('goods');
            $table->timestamps();
        });

        Storage::fake('local');
        AdminPanel::importer(ItemImporter::class);
    }

    protected function tearDown(): void
    {
        foreach (glob(sys_get_temp_dir().'/ap-test-*') ?: [] as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function importerUser(array $permissions = ['items.import']): User
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Staff', $permissions)]);

        return $user;
    }

    private function temporaryFile(string $extension, string $contents = ''): string
    {
        $path = sys_get_temp_dir().'/ap-test-'.Str::random(8).'.'.$extension;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $path = $this->temporaryFile('xlsx');
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    /**
     * @return array<string, list<list<mixed>>> sheet name => rows
     */
    private function readXlsx(string $path): array
    {
        $reader = new XlsxReader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }

        $reader->close();

        return $sheets;
    }

    /**
     * An import of a file, as the wizard leaves it after the upload.
     */
    private function makeImport(string $contents, string $format = 'csv', ?User $user = null, ?array $mapping = null): Import
    {
        $directory = 'admin-panel/imports/'.Str::uuid();
        Storage::disk('local')->put($directory.'/source.'.$format, $contents);

        $import = Import::query()->create([
            'importer' => 'items',
            'user_id' => $user ? (string) $user->getKey() : null,
            'user_name' => $user?->name,
            'file_name' => 'items.'.$format,
            'disk' => 'local',
            'directory' => $directory,
            'format' => $format,
            'status' => Import::UPLOADED,
        ]);

        $reader = SpreadsheetReader::open($import->sourcePath(), $format);
        $import->forceFill([
            'total_rows' => $reader->countDataRows(),
            'mapping' => $mapping ?? ImportProcessor::guessMapping(new ItemImporter, $reader->headers()),
        ])->save();

        return $import;
    }

    private function sampleCsv(): string
    {
        return self::HEADER
            ."A-1;Blue mug;12.50;0.35;yes;03/05/2026;Goods\n"     // row 2: valid, new
            ."A-2;;abc;;maybe;31/02/2026;Food\n"                 // row 3: name required, bad price, boolean, date, kind
            ."A-3;Consulting;1,000.00;2;no;;service\n"            // row 4: service with weight (validateRow)
            ."A-1;Blue mug again;10;;;;\n"                        // row 5: repeated code
            ."B-9;Old plate;7;;no;;\n";                           // row 6: valid, updates the existing B-9
    }

    // Template ------------------------------------------------------------------------------

    public function test_template_has_a_data_sheet_with_examples_and_an_instructions_sheet(): void
    {
        $path = $this->temporaryFile('xlsx');
        (new ImportTemplate(new ItemImporter))->write($path);
        $sheets = $this->readXlsx($path);

        $this->assertSame(['Data', 'Instructions'], array_keys($sheets));
        $this->assertSame(['Code *', 'Name *', 'Price *', 'Weight', 'Active', 'Available on', 'Kind'], $sheets['Data'][0]);
        $this->assertSame(['A-100', 'Blue mug', '1,234.56', '1.5', 'Yes', '03/05/2026', ''], $sheets['Data'][1]);
        $this->assertSame(['A-200', 'Red plate', '9.90', '', 'No', '', ''], array_pad($sheets['Data'][2], 7, ''));
        $this->assertCount(3, $sheets['Data']);

        $instructions = $sheets['Instructions'];
        $this->assertSame(['Column', 'How to fill', 'Required', 'Example', 'Hint'], $instructions[0]);
        $this->assertSame(['Code', 'Text', 'Yes', 'A-100', 'Unique code; an existing code updates the item.'], $instructions[1]);
        $this->assertSame(['Price', 'Amount, e.g. 1,234.56', 'Yes', '1,234.56', ''], $instructions[3]);
        $this->assertSame(['Weight', 'Weight in kg, e.g. 1.5', 'No', '1.5', ''], $instructions[4]);
        $this->assertSame(['Active', 'Yes or No', 'No', 'Yes', ''], $instructions[5]);
        $this->assertSame(['Available on', 'Date (mm/dd/yyyy)', 'No', '03/05/2026', ''], $instructions[6]);
        $this->assertSame(['Kind', 'One of: Goods, Service', 'No', '', ''], $instructions[7]);
        $this->assertContains('• Rows with a Code that already exists update that record; the others are created.', array_column($instructions, 0));
        $this->assertContains('• When a row updates a record, blank cells keep what the record already has.', array_column($instructions, 0));
    }

    public function test_template_follows_the_locale(): void
    {
        app()->setLocale('pt_BR');
        $path = $this->temporaryFile('xlsx');
        (new ImportTemplate(new ItemImporter))->write($path);
        $sheets = $this->readXlsx($path);

        $this->assertSame(['Dados', 'Instruções'], array_keys($sheets));
        $this->assertSame(['A-100', 'Blue mug', '1.234,56', '1,5', 'Sim', '05/03/2026', ''], $sheets['Dados'][1]);
        $this->assertSame(['Price', 'Valor em R$, ex.: 1.234,56', 'Sim', '1.234,56', ''], $sheets['Instruções'][3]);
        $this->assertSame(['Available on', 'Data (dd/mm/aaaa)', 'Não', '05/03/2026', ''], $sheets['Instruções'][6]);
    }

    public function test_template_download_requires_the_import_permission(): void
    {
        $this->actingAs($this->createUser(['email' => 'nobody@example.com']));
        $this->get(route('admin-panel.imports.template', 'items'))->assertForbidden();
        $this->get(route('admin-panel.imports.show', 'items'))->assertForbidden();

        $this->actingAs($this->importerUser());
        $response = $this->get(route('admin-panel.imports.template', 'items'));
        $response->assertOk();
        $this->assertStringContainsString('items-template.xlsx', (string) $response->headers->get('content-disposition'));

        $this->get(route('admin-panel.imports.template', 'unknown'))->assertNotFound();
    }

    // Conversions --------------------------------------------------------------------------

    public function test_cells_are_converted_to_the_app_types_in_portuguese(): void
    {
        app()->setLocale('pt_BR');

        $money = ImportColumn::make('price')->money();
        $this->assertSame(123456, $money->parse('1.234,56'));
        $this->assertSame(123456, $money->parse('R$ 1.234,56'));
        $this->assertSame(1050, $money->parse('10,5'));
        $this->assertSame(123400, $money->parse('1.234'));
        $this->assertSame(1250, $money->parse(12.5));
        $this->assertSame(-500, $money->parse('-5,00'));
        $this->assertInstanceOf(ParseError::class, $money->parse('abc'));

        $weight = ImportColumn::make('weight')->weight();
        $this->assertSame(1500, $weight->parse('1,5'));
        $this->assertSame(250, $weight->parse('0,25'));
        $this->assertSame(2000, $weight->parse(2));
        $this->assertSame(1500, ImportColumn::make('weight')->weight('g')->parse('1500'));

        $boolean = ImportColumn::make('active')->boolean();
        $this->assertTrue($boolean->parse('Sim'));
        $this->assertTrue($boolean->parse('s'));
        $this->assertFalse($boolean->parse('não'));
        $this->assertFalse($boolean->parse('NAO'));
        $this->assertTrue($boolean->parse(1));
        $this->assertInstanceOf(ParseError::class, $boolean->parse('talvez'));

        $date = ImportColumn::make('day')->date();
        $this->assertSame('2026-03-05', $date->parse('05/03/2026'));
        $this->assertSame('2026-03-05', $date->parse('5/3/2026'));
        $this->assertSame('2026-03-05', $date->parse('2026-03-05'));
        $this->assertSame('2026-03-05', $date->parse(new \DateTimeImmutable('2026-03-05 10:00')));
        $this->assertSame('2026-03-05', $date->parse(46086));
        $this->assertInstanceOf(ParseError::class, $date->parse('31/02/2026'));
        $this->assertSame('deve ser uma data (dd/mm/aaaa)', $date->parse('ontem')->message);
    }

    public function test_cells_are_converted_in_english(): void
    {
        $this->assertSame(123456, ImportColumn::make('price')->money()->parse('1,234.56'));
        $this->assertSame(150, ImportColumn::make('price')->money()->parse('1,5'));
        $this->assertSame('2026-03-05', ImportColumn::make('day')->date()->parse('03/05/2026'));
        $this->assertSame(12, ImportColumn::make('qty')->integer()->parse('12'));
        $this->assertInstanceOf(ParseError::class, ImportColumn::make('qty')->integer()->parse('1.5'));
        $this->assertSame(1234.5, ImportColumn::make('rate')->number()->parse('1,234.5'));
        $this->assertSame('service', ImportColumn::make('kind')->select(['goods' => 'Goods', 'service' => 'Service'])->parse('SERVICE'));
        $this->assertSame('A-100', ImportColumn::make('sku')->parse('  A-100 '));
        $this->assertSame('42', ImportColumn::make('sku')->parse(42.0));
        $this->assertSame('goods', ImportColumn::make('kind')->default('goods')->parse(''));
    }

    // Reading files --------------------------------------------------------------------------

    public function test_csv_separator_and_encoding_are_detected(): void
    {
        $semicolon = $this->temporaryFile('csv', "Code;Name\nA-1;\"Mug; blue\"\n");
        $this->assertSame(['Code', 'Name'], SpreadsheetReader::open($semicolon, 'csv')->headers());
        $this->assertSame([2 => ['A-1', 'Mug; blue']], iterator_to_array(SpreadsheetReader::open($semicolon, 'csv')->dataRows()));

        $comma = $this->temporaryFile('csv', "\u{FEFF}Code,Name,Price\nA-1,Café,\"1,50\"\n");
        $this->assertSame(['Code', 'Name', 'Price'], SpreadsheetReader::open($comma, 'csv')->headers());
        $this->assertSame([2 => ['A-1', 'Café', '1,50']], iterator_to_array(SpreadsheetReader::open($comma, 'csv')->dataRows()));

        $latin = $this->temporaryFile('csv', mb_convert_encoding("Código;Descrição\nA-1;Coleção de verão\n", 'Windows-1252', 'UTF-8'));
        $this->assertSame(['Código', 'Descrição'], SpreadsheetReader::open($latin, 'csv')->headers());
        $this->assertSame([2 => ['A-1', 'Coleção de verão']], iterator_to_array(SpreadsheetReader::open($latin, 'csv')->dataRows()));
    }

    public function test_empty_rows_are_skipped_but_keep_their_numbers(): void
    {
        $path = $this->xlsx([['Code', 'Name'], ['A-1', 'Mug'], [], ['', ''], ['A-2', 'Plate']]);

        $this->assertSame([2 => ['A-1', 'Mug'], 5 => ['A-2', 'Plate']], iterator_to_array(SpreadsheetReader::open($path, 'xlsx')->dataRows()));
        $this->assertSame(2, SpreadsheetReader::open($path, 'xlsx')->countDataRows());
    }

    // Mapping ----------------------------------------------------------------------------------

    public function test_columns_are_matched_by_header_name_in_any_order(): void
    {
        $mapping = ImportProcessor::guessMapping(new ItemImporter, ['Notes', 'PRICE', 'description', 'code *', 'Available-on', 'Other']);

        $this->assertSame([
            'sku' => 3,
            'name' => 2,
            'price' => 1,
            'weight' => null,
            'active' => null,
            'available_on' => 4,
            'kind' => null,
        ], $mapping);
    }

    // Analysis ---------------------------------------------------------------------------------

    public function test_analysis_validates_each_row_and_counts_what_will_happen(): void
    {
        Item::query()->create(['sku' => 'B-9', 'name' => 'Plate', 'price' => 500]);
        $import = $this->makeImport($this->sampleCsv());

        ImportProcessor::for($import)->analyze();
        $import->refresh();

        $this->assertSame(Import::ANALYZED, $import->status);
        $this->assertSame(5, $import->total_rows);
        $this->assertSame(2, $import->valid_rows);
        $this->assertSame(3, $import->error_rows);
        $this->assertSame(1, $import->created_rows);
        $this->assertSame(1, $import->updated_rows);

        $errors = $import->errors();
        $this->assertSame([3, 4, 5], array_keys($errors));
        $this->assertSame([
            'Price: must be an amount, e.g. 1,234.56',
            'Active: must be Yes or No',
            'Available on: must be a date (mm/dd/yyyy)',
            'Kind: must be one of: Goods, Service',
            'The Name field is required.',
        ], $errors[3]);
        $this->assertSame(['A service has no weight.'], $errors[4]);
        $this->assertSame(['Code repeated in the spreadsheet (first in row 2)'], $errors[5]);

        $this->assertSame(['row' => 2, 'values' => [
            'sku' => 'A-1', 'name' => 'Blue mug', 'price' => '12.50', 'weight' => '0.35', 'active' => 'Yes', 'available_on' => '03/05/2026', 'kind' => 'Goods',
        ], 'errors' => [], 'action' => 'create', 'skip' => null], $import->preview[0]);
        $this->assertSame('update', $import->preview[4]['action']);

        // Nothing was saved yet.
        $this->assertSame(1, Item::query()->count());
    }

    public function test_size_rules_compare_numbers_in_numeric_columns(): void
    {
        $import = $this->makeImport(self::HEADER."C-1;Refund;-5.00;;;;\nC-2;Free;0;;;;\n");

        ImportProcessor::for($import)->analyze();

        $this->assertSame([2 => ['The Price field must be at least 0.']], $import->refresh()->errors());
        $this->assertSame(['numeric'], ImportColumn::make('price')->money()->typeRules());
        $this->assertSame([], ImportColumn::make('name')->typeRules());
    }

    // Import modes -------------------------------------------------------------------------------

    public function test_valid_only_mode_saves_the_valid_rows_and_skips_the_others(): void
    {
        $user = $this->importerUser();
        $this->actingAs($user);
        Item::query()->create(['sku' => 'B-9', 'name' => 'Plate', 'price' => 500]);
        $import = $this->makeImport($this->sampleCsv(), user: $user);

        ImportProcessor::for($import)->analyze();
        ImportProcessor::for($import->refresh())->import(Import::MODE_VALID_ONLY);
        $import->refresh();

        $this->assertSame(Import::COMPLETED, $import->status);
        $this->assertSame(Import::MODE_VALID_ONLY, $import->mode);
        $this->assertSame([1, 1, 3], [$import->created_rows, $import->updated_rows, $import->error_rows]);
        $this->assertNotNull($import->finished_at);

        $mug = Item::query()->where('sku', 'A-1')->firstOrFail();
        $this->assertSame(['Blue mug', 1250, 350, true, '2026-03-05', 'goods'], [$mug->name, $mug->price, $mug->weight, $mug->active, $mug->available_on, $mug->kind]);
        $plate = Item::query()->where('sku', 'B-9')->firstOrFail();
        $this->assertSame(['Old plate', 700, false], [$plate->name, $plate->price, $plate->active]);
        $this->assertSame(2, Item::query()->count());

        $log = AuditLog::query()->where('event', 'import_completed')->firstOrFail();
        $this->assertSame((string) $user->getKey(), $log->user_id);
        $this->assertSame(Import::class, $log->auditable_type);
        $this->assertSame('items.csv', $log->auditable_label);
        $this->assertSame(['importer' => 'Items', 'file' => 'items.csv', 'mode' => 'Only the valid rows', 'created_rows' => 1, 'updated_rows' => 1, 'error_rows' => 3], $log->properties);
    }

    public function test_blank_cells_keep_the_values_of_records_being_updated(): void
    {
        Item::query()->create(['sku' => 'B-9', 'name' => 'Plate', 'price' => 500, 'weight' => 900, 'active' => false, 'available_on' => '2026-01-02', 'kind' => 'goods']);
        $import = $this->makeImport(self::HEADER.'B-9;Big plate;6;;;;
B-10;New plate;7;;;;
');

        ImportProcessor::for($import)->import(Import::MODE_VALID_ONLY);

        $updated = Item::query()->where('sku', 'B-9')->firstOrFail();
        $this->assertSame(['Big plate', 600, 900, false, '2026-01-02'], [$updated->name, $updated->price, $updated->weight, $updated->active, $updated->available_on]);

        // New records take the defaults.
        $created = Item::query()->where('sku', 'B-10')->firstOrFail();
        $this->assertSame([null, true, 'goods'], [$created->weight, $created->active, $created->kind]);
    }

    public function test_all_or_nothing_mode_saves_nothing_when_a_row_has_errors(): void
    {
        $import = $this->makeImport($this->sampleCsv());

        ImportProcessor::for($import)->import(Import::MODE_ALL_OR_NOTHING);
        $import->refresh();

        $this->assertSame(Import::FAILED, $import->status);
        $this->assertSame(0, Item::query()->count());
        $this->assertSame([0, 0, 3], [$import->created_rows, $import->updated_rows, $import->error_rows]);
        $this->assertSame('Nothing was saved: some rows have errors (all or nothing).', $import->message);
        $this->assertSame([3, 4, 5], array_keys($import->errors()));
        $this->assertTrue(AuditLog::query()->where('event', 'import_failed')->exists());
    }

    public function test_all_or_nothing_mode_saves_every_row_when_all_are_valid(): void
    {
        $import = $this->makeImport(self::HEADER."A-1;Mug;1;;;;\nA-2;Plate;2;;;;\n");

        ImportProcessor::for($import)->import(Import::MODE_ALL_OR_NOTHING);

        $this->assertSame(Import::COMPLETED, $import->refresh()->status);
        $this->assertSame(2, $import->created_rows);
        $this->assertSame(['A-1', 'A-2'], Item::query()->orderBy('sku')->pluck('sku')->all());
    }

    public function test_rows_are_processed_in_chunks(): void
    {
        config(['admin-panel.imports.chunk_size' => 2]);
        Item::query()->create(['sku' => 'A-5', 'name' => 'Old', 'price' => 1]);

        $csv = self::HEADER;
        foreach (range(1, 7) as $number) {
            $csv .= "A-{$number};Item {$number};{$number};;;;\n";
        }

        $import = $this->makeImport($csv);
        ImportProcessor::for($import)->analyze();
        $this->assertSame([7, 6, 1], [$import->refresh()->valid_rows, $import->created_rows, $import->updated_rows]);
        $this->assertSame(7, $import->processed_rows);

        ImportProcessor::for($import)->import(Import::MODE_VALID_ONLY);
        $this->assertSame(7, Item::query()->count());
        $this->assertSame('Item 5', Item::query()->where('sku', 'A-5')->value('name'));
    }

    public function test_xlsx_cells_with_numbers_and_dates_are_imported(): void
    {
        $path = $this->xlsx([
            ['Code', 'Name', 'Price', 'Weight', 'Active', 'Available on'],
            [100, 'Mug', 12.5, 1.25, true, new \DateTimeImmutable('2026-07-01')],
        ]);

        $import = $this->makeImport((string) file_get_contents($path), 'xlsx');
        ImportProcessor::for($import)->import(Import::MODE_VALID_ONLY);

        $item = Item::query()->firstOrFail();
        $this->assertSame(['100', 1250, 1250, true, '2026-07-01'], [$item->sku, $item->price, $item->weight, $item->active, $item->available_on]);
    }

    // Error report -----------------------------------------------------------------------------

    public function test_error_report_has_the_rows_with_errors_and_an_errors_column(): void
    {
        $user = $this->importerUser();
        $import = $this->makeImport($this->sampleCsv(), user: $user);
        ImportProcessor::for($import)->analyze();
        $import->refresh();

        $path = $this->temporaryFile('xlsx');
        (new ErrorReport($import))->write($path);
        $rows = $this->readXlsx($path)['Data'];

        // Only rows 3, 4 and 5: sending the fixed report again does not repeat the valid rows.
        $this->assertSame(['Code', 'Name', 'Price', 'Weight', 'Active', 'Available on', 'Kind', 'Errors'], $rows[0]);
        $this->assertCount(4, $rows);
        $this->assertSame(['A-2', 'A-3', 'A-1'], array_column(array_slice($rows, 1), 0));
        $this->assertStringContainsString("Price: must be an amount, e.g. 1,234.56\nActive: must be Yes or No", $rows[1][7]);
        $this->assertSame(['A-3', 'Consulting', '1,000.00', '2', 'no', '', 'service', 'A service has no weight.'], $rows[2]);
        $this->assertSame('Code repeated in the spreadsheet (first in row 2)', $rows[3][7]);
        $this->assertSame('items-errors.xlsx', (new ErrorReport($import))->fileName());

        $this->actingAs($user);
        $response = $this->get(route('admin-panel.imports.errors', $import));
        $response->assertOk();
        $this->assertStringContainsString('items-errors.xlsx', (string) $response->headers->get('content-disposition'));

        $this->actingAs($this->createUser(['email' => 'other@example.com']));
        $this->get(route('admin-panel.imports.errors', $import))->assertForbidden();
    }

    // Wizard -------------------------------------------------------------------------------------

    public function test_the_wizard_goes_from_upload_to_import(): void
    {
        $user = $this->importerUser();
        $this->actingAs($user);
        Item::query()->create(['sku' => 'B-9', 'name' => 'Plate', 'price' => 500]);

        $this->get(route('admin-panel.imports.show', 'items'))
            ->assertOk()
            ->assertSee('Import Items')
            ->assertSee('Download template');

        $component = Livewire::test(ImportWizard::class, ['importer' => 'items'])
            ->set('file', UploadedFile::fake()->createWithContent('my items.csv', "Description;Code;Price;Extra\nMug;A-1;10;x\n;A-2;20;y\nNew plate;B-9;30;z\n"))
            ->call('submitFile')
            ->assertHasNoErrors()
            ->assertSee('my items.csv · 3 rows')
            ->assertSet('mapping', ['sku' => '1', 'name' => '0', 'price' => '2', 'weight' => '', 'active' => '', 'available_on' => '', 'kind' => '']);

        $import = Import::query()->sole();
        $this->assertSame([Import::UPLOADED, 3, (string) $user->getKey(), 'Ada Lovelace'], [$import->status, $import->total_rows, $import->user_id, $import->user_name]);
        Storage::disk('local')->assertExists($import->directory.'/source.csv');

        // A required field without a column, and one column used twice.
        $component->set('mapping.sku', '')->set('mapping.weight', '2')->call('confirmMapping')
            ->assertHasErrors(['mapping.sku' => 'required', 'mapping.price', 'mapping.weight']);

        $component->set('mapping.sku', '1')->set('mapping.weight', '')->call('confirmMapping')
            ->assertHasNoErrors()
            ->assertSee('Check before importing')
            ->assertSee('1 row with errors')
            ->assertSee('Row 3:')
            ->assertSee('Import 2 rows');

        $this->assertSame([2, 1, 1, 1], [$import->refresh()->valid_rows, $import->error_rows, $import->created_rows, $import->updated_rows]);

        // All or nothing is refused while there are errors, and the button says why.
        $component->set('mode', Import::MODE_ALL_OR_NOTHING)
            ->assertSee('Fix the row with errors to import')
            ->assertDontSee('Import 2 rows')
            ->call('startImport')->assertHasErrors('mode');
        $this->assertSame(1, Item::query()->count());

        $component->set('mode', Import::MODE_VALID_ONLY)->call('startImport')
            ->assertHasNoErrors()
            ->assertSee('Import completed')
            ->assertSee('Recent imports');

        $this->assertSame(Import::COMPLETED, $import->refresh()->status);
        $this->assertSame(['A-1', 'B-9'], Item::query()->orderBy('sku')->pluck('sku')->all());
        $this->assertSame('New plate', Item::query()->where('sku', 'B-9')->value('name'));

        $component->call('newImport')->assertSee('Send the spreadsheet');
    }

    public function test_the_wizard_resumes_the_users_unfinished_import(): void
    {
        $user = $this->importerUser();
        $other = $this->createUser(['email' => 'other@example.com']);
        $other->syncRoles($user->roles);
        $import = $this->makeImport(self::HEADER."A-1;Mug;1;;;;\n", user: $user);
        ImportProcessor::for($import)->analyze();

        $this->actingAs($user);
        Livewire::test(ImportWizard::class, ['importer' => 'items'])
            ->assertSet('importId', $import->id)
            ->assertSet('mapping.sku', '0')
            ->assertSee('Check before importing');

        // Not someone else's, and not a finished one.
        $this->actingAs($other);
        Livewire::test(ImportWizard::class, ['importer' => 'items'])->assertSet('importId', null)->assertSee('Send the spreadsheet');

        $import->forceFill(['status' => Import::COMPLETED])->save();
        $this->actingAs($user);
        Livewire::test(ImportWizard::class, ['importer' => 'items'])->assertSet('importId', null);
    }

    public function test_the_wizard_rejects_unsupported_and_empty_files(): void
    {
        $this->actingAs($this->importerUser());

        Livewire::test(ImportWizard::class, ['importer' => 'items'])
            ->set('file', UploadedFile::fake()->createWithContent('items.pdf', 'x'))
            ->call('submitFile')
            ->assertHasErrors('file');

        Livewire::test(ImportWizard::class, ['importer' => 'items'])
            ->set('file', UploadedFile::fake()->createWithContent('items.csv', "Code;Name\n"))
            ->call('submitFile')
            ->assertHasErrors('file')
            ->assertSee('The spreadsheet has no rows below the header.');

        $this->assertSame(0, Import::query()->count());
    }

    public function test_the_wizard_requires_the_importer_permission(): void
    {
        $this->actingAs($this->importerUser(['items.view']));

        Livewire::test(ImportWizard::class, ['importer' => 'items'])->assertForbidden();
    }

    public function test_the_import_being_worked_on_cannot_be_swapped(): void
    {
        $owner = $this->importerUser();
        $import = $this->makeImport(self::HEADER."A-1;Mug;1;;;;\n", user: $owner);
        $other = $this->createUser(['email' => 'other@example.com']);
        $other->syncRoles($owner->roles);

        $this->actingAs($other);

        // The import id can't be changed from the browser…
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(ImportWizard::class, ['importer' => 'items'])->set('importId', $import->id);
    }

    // Queue --------------------------------------------------------------------------------------

    public function test_large_files_are_analyzed_and_imported_in_the_queue_with_progress(): void
    {
        Queue::fake();
        config(['admin-panel.imports.queue_after_rows' => 2]);
        $user = $this->importerUser();
        $this->actingAs($user);

        $component = Livewire::test(ImportWizard::class, ['importer' => 'items'])
            ->set('file', UploadedFile::fake()->createWithContent('items.csv', self::HEADER."A-1;Mug;1;;;;\nA-2;Plate;2;;;;\nA-3;Bowl;3;;;;\n"))
            ->call('submitFile')
            ->call('confirmMapping')
            ->assertSee('Checking the rows…')
            ->assertSee('0 of 3 rows');

        $import = Import::query()->sole();
        $this->assertSame(Import::ANALYZING, $import->status);
        Queue::assertPushed(ProcessImport::class, fn (ProcessImport $job) => $job->import->is($import) && $job->phase === 'analyze');

        // The worker runs the job.
        auth()->forgetGuards();
        (new ProcessImport($import, 'analyze'))->handle();
        $this->actingAs($user);

        $component->call('refreshProgress')->assertSee('Import 3 rows');

        $component->call('startImport')->assertSee('Importing…');
        Queue::assertPushed(ProcessImport::class, fn (ProcessImport $job) => $job->phase === 'import' && $job->mode === Import::MODE_VALID_ONLY);

        auth()->forgetGuards();
        (new ProcessImport($import->refresh(), 'import', Import::MODE_VALID_ONLY))->handle();
        $this->actingAs($user);

        $component->call('refreshProgress')->assertSee('Import completed');
        $this->assertSame(3, Item::query()->count());
        $this->assertSame((string) $user->getKey(), AuditLog::query()->where('event', 'import_completed')->value('user_id'));
    }

    // Registry ----------------------------------------------------------------------------------

    public function test_importers_are_registered_by_key(): void
    {
        $registry = app(ImporterRegistry::class);

        $this->assertTrue($registry->has('items'));
        $this->assertInstanceOf(ItemImporter::class, $registry->make('items'));
        $this->assertSame('items.import', $registry->make('items')->permission());
        $this->assertSame(url('admin/import/items'), AdminPanel::importUrl(ItemImporter::class));
        $this->assertSame(url('admin/import/items'), AdminPanel::importUrl('items'));

        // The importer declares its permission; a label the app gives the module wins.
        $permissions = app(PermissionRegistry::class);
        $this->assertTrue($permissions->has('items.import'));
        $this->assertSame('Import · items', $permissions->label('items.import'));
        AdminPanel::permissions(fn (PermissionRegistry $registry) => $registry->module('items', 'Stock items')->crud());
        $this->assertSame('Import · Stock items', $permissions->label('items.import'));
        $this->assertTrue($permissions->has('items.view'));

        $this->expectException(\InvalidArgumentException::class);
        AdminPanel::importer(Item::class);
    }
}
