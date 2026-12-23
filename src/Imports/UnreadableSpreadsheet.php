<?php

namespace BrendonPietro\AdminPanel\Imports;

use RuntimeException;

/**
 * A file that is not read, for a reason the person who sent it can act on: the
 * message is for them. It is the file's fault, not an error of the system.
 */
final class UnreadableSpreadsheet extends RuntimeException
{
    public static function tooManyRows(): self
    {
        return new self((string) __('admin-panel::messages.import_error_too_many_rows'));
    }

    public static function tooManyColumns(): self
    {
        return new self((string) __('admin-panel::messages.import_error_too_many_columns'));
    }

    public static function damaged(): self
    {
        return new self((string) __('admin-panel::messages.import_error_damaged'));
    }
}
