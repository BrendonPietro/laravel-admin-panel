<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Models\Export;
use BrendonPietro\AdminPanel\Models\Import;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Deletes the files of old imports (the record of each import stays) and old
 * queued exports. Schedule it in routes/console.php:
 *
 *     Schedule::command('admin-panel:spreadsheets-prune')->daily();
 */
#[AsCommand(name: 'admin-panel:spreadsheets-prune')]
class PruneSpreadsheetsCommand extends Command
{
    protected $signature = 'admin-panel:spreadsheets-prune';

    protected $description = 'Delete the files of old imports and exports';

    public function handle(): int
    {
        $importDays = (int) config('admin-panel.imports.keep_files_days', 30);
        $exportDays = (int) config('admin-panel.exports.keep_days', 7);
        $imports = 0;
        $exports = 0;

        if ($importDays > 0) {
            Import::query()
                ->where('created_at', '<', now()->subDays($importDays))
                ->where('directory', '!=', '')
                ->eachById(function (Import $import) use (&$imports) {
                    $import->deleteFiles();
                    $import->forceFill(['directory' => ''])->save();
                    $imports++;
                });
        }

        if ($exportDays > 0) {
            Export::query()
                ->where('created_at', '<', now()->subDays($exportDays))
                ->eachById(function (Export $export) use (&$exports) {
                    $export->deleteFile();
                    $export->delete();
                    $exports++;
                });
        }

        $this->components->info(__('admin-panel::messages.spreadsheets_pruned', ['imports' => $imports, 'exports' => $exports]));

        return self::SUCCESS;
    }
}
