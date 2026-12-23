<?php

namespace BrendonPietro\AdminPanel\Livewire\Imports;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Imports\Importer;
use BrendonPietro\AdminPanel\Imports\ImporterRegistry;
use BrendonPietro\AdminPanel\Imports\ImportProcessor;
use BrendonPietro\AdminPanel\Imports\SpreadsheetReader;
use BrendonPietro\AdminPanel\Imports\UnreadableSpreadsheet;
use BrendonPietro\AdminPanel\Jobs\ProcessImport;
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;
use BrendonPietro\AdminPanel\Models\Import;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * The import screen of one importer, in steps: send the file, match its
 * columns, check the rows, import. Large files are analyzed and imported in
 * the queue while the screen shows the progress.
 */
class ImportWizard extends Component
{
    use InteractsWithFeedback;
    use WithFileUploads;

    #[Locked]
    public string $importerKey = '';

    #[Locked]
    public ?int $importId = null;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array<string, string> field => header index ('' = not imported) */
    public array $mapping = [];

    public string $mode = Import::MODE_VALID_ONLY;

    /** Importers that keep what exists: update it anyway. */
    public bool $updateExisting = false;

    public function mount(string $importer): void
    {
        $this->importerKey = $importer;
        Gate::authorize($this->importer()->permission());

        // Coming back to the page picks up the import left unfinished (e.g. running in the queue).
        $user = AdminPanel::user();
        $unfinished = $user === null ? null : Import::query()
            ->where('importer', $importer)
            ->where('user_id', (string) $user->getAuthIdentifier())
            ->whereIn('status', [Import::UPLOADED, Import::ANALYZING, Import::ANALYZED, Import::IMPORTING])
            ->where('updated_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        if ($unfinished !== null) {
            $this->importId = $unfinished->id;
            $this->mapping = array_map(fn (?int $index) => $index === null ? '' : (string) $index, $unfinished->mapping ?? []);
            $this->mode = $unfinished->mode ?? Import::MODE_VALID_ONLY;
        }
    }

    // Step 1: upload ------------------------------------------------------------------------

    // Not "upload": $wire.upload() is Livewire's own file upload helper in the browser.
    public function submitFile(): void
    {
        $this->authorizeImporter();

        $this->validate([
            'file' => ['required', 'file', 'max:'.(int) config('admin-panel.imports.max_file_size_kb', 10240), function ($attribute, $value, $fail) {
                if (! $value instanceof TemporaryUploadedFile || SpreadsheetReader::formatOf($value->getClientOriginalName()) === null) {
                    $fail(__('admin-panel::messages.import_error_file_type'));
                }
            }],
        ], attributes: ['file' => __('admin-panel::messages.import_file')]);

        $format = (string) SpreadsheetReader::formatOf($this->file->getClientOriginalName());
        $disk = (string) config('admin-panel.imports.disk', 'local');
        $directory = trim((string) config('admin-panel.imports.directory', 'admin-panel/imports'), '/').'/'.Str::uuid();

        $this->file->storeAs($directory, 'source.'.$format, $disk);

        $user = AdminPanel::user();
        $import = Import::query()->create([
            'importer' => $this->importerKey,
            'user_id' => $user?->getAuthIdentifier() === null ? null : (string) $user->getAuthIdentifier(),
            'user_name' => $user ? ($user->name ?? $user->email ?? null) : null,
            'file_name' => mb_substr($this->file->getClientOriginalName(), 0, 255),
            'disk' => $disk,
            'directory' => $directory,
            'format' => $format,
            'status' => Import::UPLOADED,
        ]);

        try {
            $reader = SpreadsheetReader::open($import->sourcePath(), $format);
            $headers = $reader->headers();
            $total = $headers === [] ? 0 : $reader->countDataRows();
        } catch (Throwable $exception) {
            // A file refused for what it says of itself is not an error of the system.
            $refused = $exception instanceof UnreadableSpreadsheet;

            if (! $refused) {
                report($exception);
            }

            $import->deleteFiles();
            $import->delete();
            $this->addError('file', $refused ? $exception->getMessage() : __('admin-panel::messages.import_error_unreadable'));

            return;
        }

        if ($total === 0) {
            $import->deleteFiles();
            $import->delete();
            $this->addError('file', __('admin-panel::messages.import_error_empty'));

            return;
        }

        $mapping = ImportProcessor::guessMapping($this->importer(), $headers);
        $import->forceFill(['total_rows' => $total, 'mapping' => $mapping])->save();

        $this->importId = $import->id;
        $this->mapping = array_map(fn (?int $index) => $index === null ? '' : (string) $index, $mapping);
        $this->reset('file');
    }

    // Step 2: mapping -----------------------------------------------------------------------

    public function confirmMapping(): void
    {
        $import = $this->currentImport();
        $headers = $this->headers($import);
        $columns = $this->importer()->columnMap();
        $rules = [];
        $attributes = [];

        foreach ($columns as $field => $column) {
            $rules['mapping.'.$field] = [$column->isRequired() ? 'required' : 'nullable', Rule::in(array_map('strval', array_keys($headers)))];
            $attributes['mapping.'.$field] = $column->label();
        }

        $this->withValidator(fn ($validator) => $validator->after(function ($validator) use ($headers) {
            // One spreadsheet column can fill only one field.
            $chosen = array_map('strval', array_filter($this->mapping, fn ($index) => $index !== '' && $index !== null));

            foreach (array_count_values($chosen) as $index => $count) {
                if ($count > 1) {
                    foreach (array_keys($chosen, (string) $index, true) as $field) {
                        $validator->errors()->add('mapping.'.$field, __('admin-panel::messages.import_error_mapping_duplicate', ['header' => $headers[$index] ?? '']));
                    }
                }
            }
        }))->validate($rules, ['mapping.*.required' => __('admin-panel::messages.import_error_mapping_required')], $attributes);

        $import->forceFill([
            'mapping' => array_map(fn ($index) => $index === '' || $index === null ? null : (int) $index, array_intersect_key($this->mapping, $columns)),
        ])->save();

        $this->run($import, 'analyze');
    }

    public function backToUpload(): void
    {
        $import = $this->currentImport();

        if ($import->status !== Import::COMPLETED) {
            $import->deleteFiles();
            $import->delete();
        }

        $this->reset('importId', 'mapping', 'file', 'mode', 'updateExisting');
    }

    public function backToMapping(): void
    {
        $import = $this->currentImport();

        abort_if($import->isRunning() || $import->status === Import::COMPLETED, 403);

        $import->forceFill(['status' => Import::UPLOADED])->save();
    }

    // Step 3: preview and import --------------------------------------------------------------

    public function startImport(): void
    {
        $import = $this->currentImport();

        $this->validate(['mode' => ['required', Rule::in([Import::MODE_VALID_ONLY, Import::MODE_ALL_OR_NOTHING])]]);

        abort_unless($import->status === Import::ANALYZED, 403);

        if ($import->valid_rows === 0) {
            $this->toast('error', __('admin-panel::messages.import_nothing_valid'));

            return;
        }

        if ($this->mode === Import::MODE_ALL_OR_NOTHING && $import->error_rows > 0) {
            $this->addError('mode', __('admin-panel::messages.import_all_or_nothing_blocked'));

            return;
        }

        $update = $this->updateExisting && $this->importer()->skipsExisting();

        // The choice is only offered to who may edit; asking for it anyway is refused.
        abort_if($update && ! $this->canUpdate(), 403);

        $import->forceFill(['update_existing' => $update])->save();
        $this->run($import, 'import', $this->mode);

        $import->refresh();

        if ($import->status === Import::COMPLETED) {
            $this->toast('success', __('admin-panel::messages.import_done'));
        }
    }

    public function newImport(): void
    {
        $this->reset('importId', 'mapping', 'file', 'mode', 'updateExisting');
    }

    /**
     * Called by wire:poll while the queue works.
     */
    public function refreshProgress(): void
    {
        if ($this->importId !== null) {
            $before = $this->currentImport()->status;

            if ($before === Import::COMPLETED) {
                $this->toast('success', __('admin-panel::messages.import_done'));
            }
        }
    }

    // Helpers ----------------------------------------------------------------------------------

    private function run(Import $import, string $phase, ?string $mode = null): void
    {
        $queued = $import->total_rows > (int) config('admin-panel.imports.queue_after_rows', 1000);

        if ($queued) {
            $import->forceFill([
                'status' => $phase === 'analyze' ? Import::ANALYZING : Import::IMPORTING,
                'mode' => $mode ?? $import->mode,
                'processed_rows' => 0,
            ])->save();

            app(Dispatcher::class)->dispatch(new ProcessImport($import, $phase, $mode));

            return;
        }

        try {
            $processor = ImportProcessor::for($import);
            $phase === 'analyze' ? $processor->analyze() : $processor->import((string) $mode);
        } catch (Throwable) {
            $this->toast('error', __('admin-panel::messages.import_failed_unexpected'));
        }
    }

    private function importer(): Importer
    {
        $registry = app(ImporterRegistry::class);

        abort_unless($registry->has($this->importerKey), 404);

        return $registry->make($this->importerKey);
    }

    private function canUpdate(): bool
    {
        $ability = $this->importer()->updatePermission();

        return $ability === null || Gate::allows($ability);
    }

    private function authorizeImporter(): void
    {
        Gate::authorize($this->importer()->permission());
    }

    /**
     * The import of this screen, sent by the signed-in user.
     */
    private function currentImport(): Import
    {
        $this->authorizeImporter();

        $user = AdminPanel::user();
        $import = $this->importId === null ? null : Import::query()
            ->whereKey($this->importId)
            ->where('importer', $this->importerKey)
            ->where('user_id', $user ? (string) $user->getAuthIdentifier() : null)
            ->first();

        abort_if($import === null, 404);

        return $import;
    }

    /**
     * @return list<string>
     */
    private function headers(Import $import): array
    {
        return SpreadsheetReader::open($import->sourcePath(), $import->format)->headers();
    }

    public function render(): View
    {
        $importer = $this->importer();
        $import = $this->importId === null ? null : $this->currentImport();

        $step = match (true) {
            $import === null => 'upload',
            $import->status === Import::UPLOADED => 'mapping',
            in_array($import->status, [Import::ANALYZING, Import::ANALYZED], true) => 'preview',
            default => 'result',
        };

        $user = AdminPanel::user();

        $limit = (int) config('admin-panel.imports.listed_errors', 50);
        $analyzed = $import !== null && in_array($import->status, [Import::ANALYZED, Import::COMPLETED, Import::FAILED], true);

        $notes = $analyzed ? $import->notes() : ['skipped' => [], 'warnings' => [], 'changes' => [], 'titles' => [], 'unchanged' => []];
        $listed = fn (array $rows) => array_slice($rows, 0, $limit, true);

        return view('admin-panel::livewire.imports.wizard', [
            'importer' => $importer,
            'canUpdate' => $this->canUpdate(),
            'notes' => ['skipped' => $listed($notes['skipped']), 'warnings' => $listed($notes['warnings']), 'changes' => $listed($notes['changes']), 'titles' => $notes['titles']],
            'unchanged' => count($notes['unchanged']),
            'columns' => $importer->columns(),
            'import' => $import,
            'step' => $step,
            'headers' => $step === 'mapping' ? $this->headers($import) : [],
            'rowErrors' => $analyzed ? array_slice($import->errors(), 0, $limit, true) : [],
            'history' => Import::query()
                ->where('importer', $this->importerKey)
                ->whereIn('status', [Import::COMPLETED, Import::FAILED])
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }
}
