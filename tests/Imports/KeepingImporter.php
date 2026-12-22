<?php

namespace BrendonPietro\AdminPanel\Tests\Imports;

use Illuminate\Database\Eloquent\Model;

/**
 * An importer that keeps what exists unless asked to update it.
 */
class KeepingImporter extends ItemImporter
{
    public static function key(): string
    {
        return 'kept-items';
    }

    public function skipsExisting(): bool
    {
        return true;
    }

    public function skipsExampleRows(): bool
    {
        return true;
    }

    public function permission(): string
    {
        return 'items.import';
    }

    public function updateProblem(array $data, Model $existing): ?string
    {
        return $existing->getAttribute('kind') === 'service' ? 'Services are changed on screen.' : null;
    }

    public function warnings(array $data, ?Model $existing): array
    {
        $similar = $existing === null && Item::query()->where('name', 'like', substr((string) ($data['name'] ?? ''), 0, 4).'%')->exists();

        return $similar ? ['There is an item with a similar name.'] : [];
    }
}
