<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ChangeStatusRequest;
use App\Http\Requests\Admin\ManagementIndexRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Shop;
use App\Services\Admin\AccountShopManagement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ShopManagementController
{
    public function index(ManagementIndexRequest $request, AccountShopManagement $management): Response|JsonResponse|RedirectResponse
    {
        $filters = $request->safe()->only(['search', 'status']);
        $search = (string) ($filters['search'] ?? '');
        $query = Shop::query()->with('owner')->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereLike('shop_name', '%'.$search.'%')->orWhereLike('slug', '%'.$search.'%')
            ->orWhereHas('owner', fn (Builder $owner) => $owner->whereLike('email', '%'.$search.'%')->orWhereLike('name', '%'.$search.'%'))))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']));
        $shops = $query->orderByDesc('created_at')->orderBy('id')->paginate(20)->withQueryString()
            ->through(fn (Shop $shop) => $management->shopData($shop));

        if ($redirect = $request->redirectIfOutOfRange($shops)) {
            return $redirect;
        }

        return $request->expectsJson() || $request->is('api/*')
            ? ApiResponse::success('Lấy danh sách cửa hàng thành công.', $shops)
            : Inertia::render('admin/shops', ['shops' => $shops, 'filters' => $filters]);
    }

    public function status(ChangeStatusRequest $request, string $shop, AccountShopManagement $management): RedirectResponse|JsonResponse
    {
        $target = $management->shopStatus($request->user(), $shop, $request->string('status')->toString(),
            $request->string('version')->toString(), $request->validated('note'));
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success('Cập nhật trạng thái cửa hàng thành công.', $management->shopData($target));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã cập nhật trạng thái cửa hàng.']);

        return back();
    }
}
