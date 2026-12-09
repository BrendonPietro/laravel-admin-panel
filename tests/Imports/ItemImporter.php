<?php

namespace BrendonPietro\AdminPanel\Tests\Imports;

use BrendonPietro\AdminPanel\Imports\ImportColumn;
use BrendonPietro\AdminPanel\Imports\Importer;

class ItemImporter extends Importer
{
    public static function key(): string
    {
        return 'items';
    }

    public function label(): string
    {
        return 'Items';
    }

    public function model(): ?string
    {
        return Item::class;
    }

    public function uniqueBy(): ?string
    {
        return 'sku';
    }

    public function columns(): array
    {
        return [
            ImportColumn::make('sku', 'Code')->required()->rules('max:20')->example('A-100', 'A-200')->hint('Unique code; an existing code updates the item.'),
            ImportColumn::make('name', 'Name')->required()->rules('max:100')->example('Blue mug', 'Red plate')->aliases(['Description']),
            ImportColumn::make('price', 'Price')->money()->required()->rules('min:0')->example(123456, 990),
            ImportColumn::make('weight', 'Weight')->weight()->example(1500),
            ImportColumn::make('active', 'Active')->boolean()->default(true)->example(true, false),
            ImportColumn::make('available_on', 'Available on')->date()->example('2026-03-05'),
            ImportColumn::make('kind', 'Kind')->select(['goods' => 'Goods', 'service' => 'Service'])->default('goods'),
        ];
    }

    public function validateRow(array $data): array
    {
        if (($data['kind'] ?? null) === 'service' && ($data['weight'] ?? null) !== null) {
            return ['weight' => 'A service has no weight.'];
        }

        return [];
    }
}
