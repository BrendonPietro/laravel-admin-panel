<?php

namespace BrendonPietro\AdminPanel\Imports;

/**
 * A cell that does not fit its column type, with the message for the user.
 */
final class ParseError
{
    public readonly string $message;

    public function __construct(mixed $message)
    {
        $this->message = (string) $message;
    }
}
