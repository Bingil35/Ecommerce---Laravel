<?php

namespace App\Services\Catalog;

class CatalogSheet
{
    public const HEADERS = ['slug', 'name', 'category', 'description', 'sku', 'price', 'stock', 'options'];

    public const MAX_ROWS = 1000;

    public const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public static function escapeCsvCell(string $value): string
    {
        return preg_match('/\A(?:[\t\r\n]|\s*[=+@-])/u', $value) === 1 ? "'".$value : $value;
    }
}
