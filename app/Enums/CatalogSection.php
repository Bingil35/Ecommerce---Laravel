<?php

namespace App\Enums;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

enum CatalogSection: string
{
    case Categories = 'categories';
    case Brands = 'brands';
    case Banners = 'banners';
    case Tags = 'product_tags';

    public function ordered(): Builder
    {
        return DB::table($this->value)->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }
}
