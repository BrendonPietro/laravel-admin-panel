<?php

namespace BrendonPietro\AdminPanel\Http\Controllers;

use BrendonPietro\AdminPanel\Imports\ErrorReport;
use BrendonPietro\AdminPanel\Imports\Importer;
use BrendonPietro\AdminPanel\Imports\ImporterRegistry;
use BrendonPietro\AdminPanel\Imports\ImportTemplate;
use BrendonPietro\AdminPanel\Models\Import;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The import screen of an importer, its template and the error reports.
 */
class ImportController
{
    public function show(string $importer): View
    {
        $instance = $this->importer($importer);

        return view('admin-panel::pages.imports.show', ['importer' => $instance]);
    }

    public function template(string $importer): BinaryFileResponse
    {
        $template = new ImportTemplate($this->importer($importer));
        $path = $this->temporaryPath();
        $template->write($path);

        return response()->download($path, $template->fileName())->deleteFileAfterSend();
    }

    public function errors(Import $import): BinaryFileResponse
    {
        $this->importer($import->importer);

        abort_unless($import->error_rows > 0 && $import->hasFiles(), 404);

        $report = new ErrorReport($import);
        $path = $this->temporaryPath();
        $report->write($path);

        return response()->download($path, $report->fileName())->deleteFileAfterSend();
    }

    private function importer(string $key): Importer
    {
        $registry = app(ImporterRegistry::class);

        abort_unless($registry->has($key), 404);

        $importer = $registry->make($key);

        Gate::authorize($importer->permission());

        return $importer;
    }

    private function temporaryPath(): string
    {
        return (string) tempnam(sys_get_temp_dir(), 'ap-xlsx');
    }
}
