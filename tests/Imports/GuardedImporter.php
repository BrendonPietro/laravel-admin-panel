<?php

namespace BrendonPietro\AdminPanel\Tests\Imports;

/**
 * Keeps what exists, and changing it takes a permission of its own.
 */
class GuardedImporter extends KeepingImporter
{
    public static function key(): string
    {
        return 'guarded-items';
    }

    public function updatePermission(): ?string
    {
        return 'items.update';
    }
}
