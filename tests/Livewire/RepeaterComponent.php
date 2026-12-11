<?php

namespace BrendonPietro\AdminPanel\Tests\Livewire;

use BrendonPietro\AdminPanel\Livewire\Attributes\Repeater;
use BrendonPietro\AdminPanel\Livewire\Concerns\WithRepeaters;
use Livewire\Component;

class RepeaterComponent extends Component
{
    use WithRepeaters;

    #[Repeater(min: 1, max: 3, blank: ['item' => '', 'quantity' => null, 'price' => null, 'cost' => null], casts: ['quantity' => 'int', 'price' => 'int', 'cost' => 'int', 'item' => 'string'])]
    public array $items = [];

    #[Repeater(initialRow: true, blank: ['text' => ''])]
    public array $notes = [];

    #[Repeater(blank: ['text' => ''])]
    public array $tags = [];

    /** @var list<array{0: string, 1: string, 2: string|null}> */
    public array $hookCalls = [];

    public array $saved = [];

    public function mount(array $items = []): void
    {
        $this->items = $items;
    }

    protected function updatedRepeaterRow(string $repeater, string $key, ?string $field): void
    {
        $this->hookCalls[] = [$repeater, $key, $field];

        if ($repeater === 'items') {
            $row = $this->items[$key];
            $this->items[$key]['cost'] = is_numeric($row['quantity'] ?? null) && is_numeric($row['price'] ?? null)
                ? $row['quantity'] * $row['price']
                : null;
        }
    }

    public function total(): int|float
    {
        return array_sum(array_map(fn ($row) => $row['cost'] ?? 0, $this->items));
    }

    public function save(): void
    {
        $this->validate([
            'items.*.item' => ['required'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $this->saved = $this->repeaterRows('items');
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-admin-panel::repeater model="items" label="Items" :labels="['item' => 'Line :number', 'add' => 'Add line', 'remove' => 'Remove line :number']">
                    @foreach ($items as $key => $row)
                        <x-admin-panel::repeater.row :key="$key">
                            <x-admin-panel::input name="items.{{ $key }}.item" wire:model.blur="items.{{ $key }}.item" label="Item" />
                            <x-admin-panel::input name="items.{{ $key }}.quantity" wire:model.live="items.{{ $key }}.quantity" label="Quantity" />
                            <x-slot:summary>Line cost: {{ $row['cost'] ?? '—' }}</x-slot:summary>
                        </x-admin-panel::repeater.row>
                    @endforeach
                    <x-slot:footer>Total: {{ $this->total() }}</x-slot:footer>
                </x-admin-panel::repeater>

                <x-admin-panel::repeater model="tags" :sortable="false">
                    @foreach ($tags as $key => $tag)
                        <x-admin-panel::repeater.row :key="$key">
                            <x-admin-panel::input name="tags.{{ $key }}.text" wire:model="tags.{{ $key }}.text" label="Tag" />
                        </x-admin-panel::repeater.row>
                    @endforeach
                </x-admin-panel::repeater>
            </div>
            BLADE;
    }
}
