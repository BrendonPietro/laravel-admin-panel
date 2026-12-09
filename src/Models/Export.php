<?php

namespace BrendonPietro\AdminPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A table export made in the queue: the file waits on `disk` until the user
 * downloads it (and is pruned after a few days).
 *
 * @property string|null $user_id
 * @property string|null $user_name
 * @property string $title
 * @property string $format xlsx | csv | pdf
 * @property string $file_name
 * @property string $disk
 * @property string|null $path
 * @property string $status
 * @property int $total_rows
 * @property string|null $message
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
class Export extends Model
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
        ];
    }

    public function isReady(): bool
    {
        return $this->status === self::COMPLETED && $this->path !== null && Storage::disk($this->disk)->exists($this->path);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::PENDING, self::PROCESSING], true);
    }

    public function deleteFile(): void
    {
        if ($this->path !== null) {
            Storage::disk($this->disk)->delete($this->path);
        }
    }
}
