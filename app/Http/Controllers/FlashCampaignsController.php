<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Catalog\ProductCatalog;
use App\Services\FlashSales\Campaigns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FlashCampaignsController
{
    private function user(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    public function index(Request $request, Campaigns $campaigns): JsonResponse
    {
        $actor = $this->user($request);
        $input = $request->validate(['approval' => ['sometimes', 'in:DRAFT,PENDING,APPROVED,REJECTED']]);
        $query = DB::table('flash_campaigns as c')->join('shops as s', 's.id', '=', 'c.shop_id');
        if (! $actor->hasRole('ADMIN')) {
            $query->where('s.owner_user_id', $actor->id);
        }
        if (isset($input['approval'])) {
            $query->where('c.approval_status', $input['approval']);
        }
        $page = $query->select('c.*', 's.shop_name')->orderByDesc('c.created_at')->orderBy('c.id')->paginate(20);
        $page->getCollection()->transform(fn ($campaign) => $campaigns->present($campaign));

        return ApiResponse::success('Chiến dịch Flash Sale.', $page);
    }

    public function shops(Request $request): JsonResponse
    {
        $actor = $this->user($request);
        $query = DB::table('shops')->where('status', 'ACTIVE');
        if (! $actor->hasRole('ADMIN')) {
            $query->where('owner_user_id', $actor->id);
        }

        return ApiResponse::success('Cửa hàng.', $query->orderBy('shop_name')->paginate(50, ['id', 'shop_name']));
    }

    public function variants(Request $request, Campaigns $campaigns, ProductCatalog $catalog): JsonResponse
    {
        $input = $request->validate(['shopId' => ['required', 'uuid'], 'q' => ['sometimes', 'string', 'max:100']]);
        $campaigns->authorize($this->user($request), $input['shopId']);
        $query = $catalog->listed()->join('product_variants as v', 'v.product_id', '=', 'products.id')->where('products.shop_id', $input['shopId'])->where('v.status', 'ACTIVE')->where('v.price', '>', 0);
        if (isset($input['q']) && $input['q'] !== '') {
            $query->where(fn ($q) => $q->whereLike('products.name', '%'.$input['q'].'%')->orWhereLike('v.sku', '%'.$input['q'].'%'));
        }

        return ApiResponse::success('Biến thể.', $query->orderBy('products.name')->orderBy('v.id')->paginate(50, ['v.id', 'v.sku', 'v.price', 'products.name as product_name']));
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate(['shopId' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:150'], 'startAt' => ['required', 'date'], 'endAt' => ['required', 'date', 'after:startAt'],
            'revision' => ['sometimes', 'integer', 'min:1'], 'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variantId' => ['required', 'uuid', 'distinct'], 'items.*.salePrice' => ['required', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/'],
            'items.*.quota' => ['required', 'integer', 'between:1,100000000'], 'items.*.perCustomerLimit' => ['required', 'integer', 'between:1,100000000']]);
    }

    public function store(Request $request, Campaigns $campaigns): JsonResponse
    {
        return ApiResponse::success('Đã lưu bản nháp.', ['id' => $campaigns->save($this->user($request), $this->input($request))], 201);
    }

    public function update(Request $request, string $campaign, Campaigns $campaigns): JsonResponse
    {
        return ApiResponse::success('Đã cập nhật bản nháp.', ['id' => $campaigns->save($this->user($request), $this->input($request), $campaign)]);
    }

    public function decide(Request $request, string $campaign, Campaigns $campaigns): JsonResponse
    {
        $input = $request->validate(['action' => ['required', 'in:submit,approve,reject,withdraw,end'], 'revision' => ['required', 'integer', 'min:1'], 'note' => ['required_if:action,reject', 'nullable', 'string', 'max:1000']]);
        $campaigns->decide($this->user($request), $campaign, $input['action'], (int) $input['revision'], $input['note'] ?? null);

        return ApiResponse::success('Đã cập nhật chiến dịch.');
    }
}
