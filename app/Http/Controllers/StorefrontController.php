<?php

namespace App\Http\Controllers;

use App\Enums\CatalogSection;
use App\Models\Shop;
use App\Services\Catalog\ProductCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class StorefrontController extends Controller
{
    public function __invoke(Request $request, ProductCatalog $catalog): Response
    {
        $categories = $catalog->categories();
        $brands = CatalogSection::Brands->ordered()->where('status', 'ACTIVE')->get(['id', 'name', 'slug', 'image_url']);
        $brandsById = $brands->keyBy('id');
        $category = $request->query('category') ?? '';
        $brand = $request->query('brand') ?? '';
        abort_unless(is_string($category) && is_string($brand), 404);
        $selected = $categories->firstWhere('slug', '===', $category);
        $selectedBrand = $brands->firstWhere('slug', '===', $brand);
        abort_if(($category !== '' && ! $selected) || ($brand !== '' && ! $selectedBrand), 404);

        $products = DB::table('products')
            ->select('id', 'name', 'category_id', 'brand_id')
            ->where('status', 'ACTIVE')
            ->whereIn('shop_id', Shop::query()->openForSales()->select('id'))
            ->where(function (Builder $query) use ($categories, $selected) {
                if (! $selected) {
                    $query->whereNull('category_id');
                }
                $query->orWhereIn('category_id', $categories
                    ->filter(fn ($item) => ! $selected || in_array($selected->id, $item->path, true))->pluck('id'));
            })
            ->when($selectedBrand, fn (Builder $query) => $query->where('brand_id', $selectedBrand->id))
            ->orderByDesc('created_at')->orderBy('id')->paginate(24)
            ->appends(['category' => $selected?->slug, 'brand' => $selectedBrand?->slug])
            ->through(function (stdClass $product) use ($brandsById) {
                $product->brand_id = $brandsById->get($product->brand_id)?->id;

                return $product;
            });

        $tags = DB::table('product_tags as t')
            ->join('product_tag_mappings as m', 'm.product_tag_id', '=', 't.id')
            ->whereIn('m.product_id', $products->pluck('id'))->where('t.status', 'ACTIVE')
            ->orderBy('t.sort_order')->orderBy('t.name')->orderBy('t.id')
            ->get(['m.product_id', 't.name'])->groupBy('product_id')->map->pluck('name');

        return Inertia::render('welcome', [
            'covers' => DB::table('product_media')->whereIn('product_id', $products->pluck('id'))
                ->where('is_cover', true)->pluck('id', 'product_id'),
            'prices' => DB::table('product_variants')->whereIn('product_id', $products->pluck('id'))
                ->where('status', 'ACTIVE')->where('price', '>', 0)->orderBy('price')->orderBy('id')
                ->get(['product_id', 'price', 'compare_at_price'])->unique('product_id')->keyBy('product_id'),
            'categories' => $categories,
            'brands' => $brands,
            'banners' => CatalogSection::Banners->ordered()->where('status', 'ACTIVE')->get(['id', 'name', 'image_url']),
            'products' => $products,
            'tags' => $tags,
            'filters' => ['category' => $category, 'brand' => $brand],
        ]);
    }
}
