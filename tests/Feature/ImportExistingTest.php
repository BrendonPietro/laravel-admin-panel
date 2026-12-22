<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Imports\ErrorReport;
use BrendonPietro\AdminPanel\Imports\ImportTemplate;
use BrendonPietro\AdminPanel\Imports\SpreadsheetReader;
use BrendonPietro\AdminPanel\Livewire\Imports\ImportWizard;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Spreadsheets\Cells;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\Imports\Item;
use BrendonPietro\AdminPanel\Tests\Imports\KeepingImporter;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Importers that keep what exists: skipped by default, updated on request,
 * examples left out, warnings, and text that stays text.
 */
class ImportExistingTest extends TestCase
{
    private ?User $importer = null;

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
        AdminPanel::importer(KeepingImporter::class);
        app()->setLocale('en');

        Item::query()->create(['sku' => 'B-9', 'name' => 'Old plate', 'price' => 500, 'kind' => 'goods']);
        Item::query()->create(['sku' => 'S-1', 'name' => 'Consulting', 'price' => 900, 'kind' => 'service']);
    }

    public function test_what_exists_is_left_alone_and_examples_are_never_imported(): void
    {
        $wizard = $this->upload(self::HEADER
            ."A-100;Blue mug;1,234.56;1.5;Yes;03/05/2026;Goods\n"   // the template's first example
            ."B-9;Old plate;7;;;;\n"
            ."A-1;Old pot;12.50;;;;\n"
            ."S-1;Consulting;10;;;;service\n");

        $import = Import::query()->sole();
        $this->assertSame([4, 1, 2, 1], [$import->valid_rows, $import->created_rows, $import->updated_rows, $import->skipped_rows]);
        $wizard->assertSee('Already there')
            ->assertSee('Example row of the template.')
            ->assertSee('There is an item with a similar name.')
            ->assertSee('Update the ones already there (2)')
            ->assertDontSee('What changes in the existing ones')
            ->assertSee('Import 1 row');

        $wizard->call('startImport')->assertHasNoErrors();

        $import->refresh();
        $this->assertSame([1, 0, 3], [$import->created_rows, $import->updated_rows, $import->skipped_rows]);
        $this->assertSame(500, Item::query()->firstWhere('sku', 'B-9')->price);
        $this->assertFalse(Item::query()->where('sku', 'A-100')->exists());
        $this->assertSame('Already there: left as it is.', $import->notes()['skipped'][3]);
        $this->assertTrue($import->hasReport());
    }

    public function test_updating_is_a_choice_that_shows_what_changes(): void
    {
        $wizard = $this->upload(self::HEADER."B-9;Old plate;7;;;;\nS-1;Consulting;10;;;;service\n");

        $wizard->set('updateExisting', true)
            ->assertSee('What changes in the existing ones')
            ->assertSee('Price: 5.00 → 7.00')
            ->assertSee('Services are changed on screen.')
            ->call('startImport')
            ->assertHasNoErrors();

        $import = Import::query()->sole();
        $this->assertSame([0, 1, 1], [$import->created_rows, $import->updated_rows, $import->skipped_rows]);
        $this->assertSame(700, Item::query()->firstWhere('sku', 'B-9')->price);
        $this->assertSame(900, Item::query()->firstWhere('sku', 'S-1')->price);
    }

    public function test_the_same_file_twice_creates_nothing_the_second_time(): void
    {
        $csv = self::HEADER."A-1;Green cup;12.50;;;;\n";
        $this->upload($csv)->call('startImport');
        $this->upload($csv)->assertSee('Finish (nothing new)')->call('startImport');

        $this->assertSame(1, Item::query()->where('sku', 'A-1')->count());
        $second = Import::query()->latest('id')->first();
        $this->assertSame([0, 0, 1], [$second->created_rows, $second->updated_rows, $second->skipped_rows]);
    }

    public function test_the_report_lists_what_was_left_out_and_the_warnings(): void
    {
        $this->upload(self::HEADER."B-9;Old plate;7;;;;\nA-1;Old pot;12.50;;;;\n")->call('startImport');
        $path = tempnam(sys_get_temp_dir(), 'report');
        (new ErrorReport(Import::query()->sole()))->write($path);

        $sheets = [];
        $reader = new XlsxReader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }

        $reader->close();
        unlink($path);

        $this->assertSame([
            ['Row', 'Status', 'Note'],
            [2, 'Left out', 'Already there: left as it is.'],
            [3, 'Warning', 'There is an item with a similar name.'],
        ], $sheets['Report']);
    }

    public function test_the_template_says_what_happens_to_existing_and_example_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        (new ImportTemplate(new KeepingImporter))->write($path);
        $text = [];
        $reader = new XlsxReader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $text[] = implode(' ', array_map('strval', $row->toArray()));
            }
        }

        $reader->close();
        unlink($path);

        $this->assertStringContainsString('The example row is ignored', implode("\n", $text));
        $this->assertStringContainsString('What already exists is left as it is', implode("\n", $text));
    }

    public function test_typed_text_never_becomes_a_formula(): void
    {
        $this->assertNotInstanceOf(FormulaCell::class, Cells::make('=1+1'));
        $this->assertSame("'=HYPERLINK(\"x\")", Cells::csv('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", Cells::csv('@SUM(A1)'));
        $this->assertSame("'-cmd|x", Cells::csv('-cmd|x'));
        // Numbers and phones are data.
        $this->assertSame('-5,50', Cells::csv('-5,50'));
        $this->assertSame('+55 (19) 97119-3794', Cells::csv('+55 (19) 97119-3794'));

        // Read from a file, a formula is the text that was typed.
        $path = tempnam(sys_get_temp_dir(), 'f').'.csv';
        file_put_contents($path, "Name\n=2+2\n");
        $this->assertSame([2 => ['=2+2']], iterator_to_array(SpreadsheetReader::open($path, 'csv')->dataRows()));
        unlink($path);
    }

    public function test_a_formula_is_no_number(): void
    {
        $this->upload(self::HEADER."A-1;=2+2;=1+1;=3;;;\n");

        $errors = Import::query()->sole()->errors()[2];
        $this->assertContains('Price: This cell holds a formula: type the value.', $errors);
        $this->assertContains('Weight: This cell holds a formula: type the value.', $errors);
        $this->assertCount(2, $errors);
    }

    private function upload(string $csv): Testable
    {
        $this->actingAs($this->userWithImport());
        $wizard = Livewire::test(ImportWizard::class, ['importer' => 'kept-items'])
            ->call('newImport')
            ->set('file', UploadedFile::fake()->createWithContent('items.csv', $csv))
            ->call('submitFile')
            ->call('confirmMapping')
            ->assertHasNoErrors();

        return $wizard;
    }

    private function userWithImport(): User
    {
        if ($this->importer === null) {
            $this->importer = $this->createUser(['email' => 'keep@example.com']);
            $this->importer->syncRoles([$this->createRole('Importer', ['items.import'])]);
        }

        return $this->importer;
    }
}
