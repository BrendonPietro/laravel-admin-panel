<?php

namespace BrendonPietro\AdminPanel\Feedback;

use InvalidArgumentException;

/**
 * A toast notification, as sent to the browser.
 */
final class Toast
{
    public const TYPES = ['success', 'error', 'warning', 'info'];

    /**
     * @param  int|null  $duration  Milliseconds before it closes; 0 keeps it open. Null uses the configured default for the type.
     */
    public function __construct(
        public readonly string $type,
        public readonly string $message,
        public readonly ?string $title = null,
        public readonly ?int $duration = null,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown toast type [{$type}]. Use one of: ".implode(', ', self::TYPES).'.');
        }
    }

    /**
     * @return array{type: string, message: string, title?: string, duration?: int}
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'message' => $this->message,
            'title' => $this->title,
            'duration' => $this->duration,
        ], fn ($value) => $value !== null);
    }
}
