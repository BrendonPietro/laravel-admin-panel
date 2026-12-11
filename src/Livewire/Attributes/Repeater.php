<?php

namespace BrendonPietro\AdminPanel\Livewire\Attributes;

use Attribute;

/**
 * Marks an array property of a Livewire component as the rows of an
 * <x-admin-panel::repeater model="…">. Used with the WithRepeaters trait.
 *
 *     #[Repeater(min: 1, max: 20, blank: ['item' => '', 'quantity' => null])]
 *     public array $items = [];
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Repeater
{
    /**
     * @param  int  $min  Fewest rows: blank rows are added up to it and rows can't be removed below it.
     * @param  int|null  $max  Most rows (null: no limit).
     * @param  array<string, mixed>  $blank  Values of a new row.
     * @param  bool  $initialRow  Start with one blank row when the list is empty on mount.
     */
    public function __construct(
        public readonly int $min = 0,
        public readonly ?int $max = null,
        public readonly array $blank = [],
        public readonly bool $initialRow = false,
    ) {}
}
