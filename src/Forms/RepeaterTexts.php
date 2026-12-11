<?php

namespace BrendonPietro\AdminPanel\Forms;

/**
 * The texts of a repeater: the package defaults, with the ones the app passes
 * (the `labels` prop, or the older itemLabel / addLabel) taking their place.
 */
final class RepeaterTexts
{
    /**
     * @param  array<string, string|null>  $labels
     * @return array<string, string>
     */
    public static function make(array $labels = [], ?string $itemLabel = null, ?string $addLabel = null): array
    {
        return array_merge([
            'item' => $itemLabel ?? __('admin-panel::messages.repeater_item', ['number' => ':number']),
            'add' => $addLabel ?? __('admin-panel::messages.repeater_add'),
            'remove' => __('admin-panel::messages.repeater_remove', ['number' => ':number']),
            'up' => __('admin-panel::messages.repeater_move_up', ['number' => ':number']),
            'down' => __('admin-panel::messages.repeater_move_down', ['number' => ':number']),
            'empty' => __('admin-panel::messages.repeater_empty'),
            'added' => __('admin-panel::messages.repeater_added'),
            'removed' => __('admin-panel::messages.repeater_removed'),
            'moved' => __('admin-panel::messages.moved_to', ['position' => ':position']),
        ], array_filter($labels, fn ($text) => $text !== null && $text !== ''));
    }

    /**
     * A text with the row position in place of ":number".
     */
    public static function fill(string $text, int $index): string
    {
        return str_replace(':number', (string) ($index + 1), $text);
    }
}
