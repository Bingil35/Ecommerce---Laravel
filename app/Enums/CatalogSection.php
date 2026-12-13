<?php

namespace App\Enums;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

enum CatalogSection: string
{
    case Categories = 'categories';
    case Brands = 'brands';
    case Banners = 'banners';
    case Tags = 'product_tags';

    public function table(): string
    {
        return $this === self::Banners ? 'systembanners' : $this->value;
    }

    public function imageColumn(): ?string
    {
        return match ($this) {
            self::Brands => 'logo_url',
            self::Tags => null,
            default => 'image_url',
        };
    }

    public function nameColumn(): string
    {
        return $this === self::Banners ? 'title' : 'name';
    }

    public function sortColumn(): string
    {
        return $this === self::Banners ? 'priority' : 'sort_order';
    }

    /**
     * Đổi tên trường của form admin (name, sort_order, image_url) sang tên cột.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function columns(array $data): array
    {
        $map = ['name' => $this->nameColumn(), 'sort_order' => $this->sortColumn(), 'image_url' => $this->imageColumn()];
        $columns = [];
        foreach ($data as $key => $value) {
            $columns[$map[$key] ?? $key] = $value;
        }

        return $columns;
    }

    /** Dữ liệu theo tên trường của form admin. */
    public function form(): Builder
    {
        $select = ['id', 'status', 'created_at', 'updated_at',
            $this->nameColumn().' as name', $this->sortColumn().' as sort_order'];
        if ($this !== self::Banners) {
            $select[] = 'slug';
        }
        if ($this === self::Categories) {
            $select[] = 'parent_id';
        }
        if ($this->imageColumn() !== null) {
            $select[] = $this->imageColumn().' as image_url';
        }

        return $this->ordered()->select($select);
    }

    public function image(stdClass $row): ?string
    {
        $column = $this->imageColumn();

        return $column === null ? null : $row->{$column} ?? null;
    }

    public function ordered(): Builder
    {
        return DB::table($this->table())->orderBy($this->sortColumn())->orderBy($this->nameColumn())->orderBy('id');
    }
}
