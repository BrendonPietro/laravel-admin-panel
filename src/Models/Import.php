<?php

namespace BrendonPietro\AdminPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One spreadsheet import: who sent which file to which importer, the column
 * mapping, its progress and totals. The file and the errors found stay in
 * `directory` on `disk` (for the error report).
 *
 * @property string $importer
 * @property string|null $user_id
 * @property string|null $user_name
 * @property string $file_name
 * @property string $disk
 * @property string $directory
 * @property string $format xlsx | csv
 * @property string $status
 * @property string|null $mode valid_only | all_or_nothing
 * @property array<string, int|null>|null $mapping field => spreadsheet column index
 * @property array<int, array<string, mixed>>|null $preview
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $valid_rows
 * @property int $error_rows
 * @property int $created_rows
 * @property int $updated_rows
 * @property string|null $message
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
class Import extends Model
{
    public const UPLOADED = 'uploaded';

    public const ANALYZING = 'analyzing';

    public const ANALYZED = 'analyzed';

    public const IMPORTING = 'importing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const MODE_VALID_ONLY = 'valid_only';

    public const MODE_ALL_OR_NOTHING = 'all_or_nothing';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'mapping' => 'array',
            'preview' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::ANALYZING, self::IMPORTING], true);
    }

    public function progress(): int
    {
        return $this->total_rows > 0 ? (int) min(100, floor($this->processed_rows * 100 / $this->total_rows)) : 0;
    }

    public function sourcePath(): string
    {
        return Storage::disk($this->disk)->path($this->directory.'/source.'.$this->format);
    }

    public function errorsPath(): string
    {
        return $this->directory.'/errors.json';
    }

    /**
     * Errors found in the last analysis or import, keyed by spreadsheet row number.
     *
     * @return array<int, list<string>>
     */
    public function errors(): array
    {
        $disk = Storage::disk($this->disk);

        if (trim($this->directory, '/') === '' || ! $disk->exists($this->errorsPath())) {
            return [];
        }

        $errors = json_decode((string) $disk->get($this->errorsPath()), true);

        return is_array($errors) ? $errors : [];
    }

    /**
     * Whether the file sent is still kept (old files are pruned).
     */
    public function hasFiles(): bool
    {
        return trim($this->directory, '/') !== '' && Storage::disk($this->disk)->exists($this->directory.'/source.'.$this->format);
    }

    public function deleteFiles(): void
    {
        if (trim($this->directory, '/') !== '') {
            Storage::disk($this->disk)->deleteDirectory($this->directory);
        }
    }
}
