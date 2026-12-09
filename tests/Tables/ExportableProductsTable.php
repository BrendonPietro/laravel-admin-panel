<?php

namespace BrendonPietro\AdminPanel\Tests\Tables;

use BrendonPietro\AdminPanel\Exports\TableExport;

class ExportableProductsTable extends ProductsTable
{
    /** @var list<string> */
    public static array $formats = TableExport::FORMATS;

    protected function exporting(): ?TableExport
    {
        return TableExport::make('products.export')->title('Product list')->formats(static::$formats);
    }
}
