<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CatalogSection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCatalogItem;
use App\Services\Catalog\CatalogContent;
use App\Support\UploadLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __construct(private CatalogContent $content) {}

    public function index(Request $request): Response
    {
        $tab = $request->query('tab') ?? CatalogSection::Categories->value;
        $search = $request->query('search') ?? '';
        abort_unless(is_string($tab) && is_string($search), 404);
        abort_unless($tab === 'products' || CatalogSection::tryFrom($tab) !== null, 404);
        $search = mb_substr(trim($search), 0, 255);
        $products = DB::table('products as p')->join('shops as s', 's.id', '=', 'p.shop_id')
            ->where('p.status', '<>', 'ARCHIVED')
            ->select('p.id', 'p.name', 'p.slug', 'p.brand_id', 's.shop_name')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->whereLike('p.name', "%$search%")->orWhereLike('p.slug', "%$search%")->orWhereLike('s.shop_name', "%$search%");
            }))
            ->orderBy('p.name')->orderBy('p.id')->paginate(20)->withQueryString();

        return Inertia::render('admin/catalog', [
            'tab' => $tab,
            'sections' => collect(CatalogSection::cases())->mapWithKeys(fn (CatalogSection $section) => [
                $section->value => $section->ordered()->get(),
            ]),
            'products' => $products,
            'search' => $search,
            'maxUploadKiB' => UploadLimit::catalogKiB(),
            'assignments' => DB::table('product_tag_mappings')
                ->whereIn('product_id', $products->pluck('id'))
                ->get()->groupBy('product_id')->map->pluck('product_tag_id'),
        ]);
    }

    public function store(SaveCatalogItem $request, CatalogSection $section): RedirectResponse
    {
        return $this->update($request, $section, null);
    }

    public function update(SaveCatalogItem $request, CatalogSection $section, ?string $id): RedirectResponse
    {
        $this->content->save($section, $id, $request->safe()->except('image'), $request->validated('image'));

        return back();
    }

    public function status(Request $request, CatalogSection $section, string $id): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:ACTIVE,INACTIVE']]);
        $item = DB::table($section->value)->where('id', $id);
        abort_unless($item->exists(), 404);
        $item->update([...$data, 'updated_at' => now()]);

        return back();
    }

    public function destroy(CatalogSection $section, string $id): RedirectResponse
    {
        $this->content->delete($section, $id);

        return back();
    }
}
