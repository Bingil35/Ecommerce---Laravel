<?php

namespace App\Http\Controllers\ShopOwner;

use App\Enums\ShopStatus;
use App\Http\Requests\Shop\DisableVoucherRequest;
use App\Http\Requests\Shop\ListVoucherRequest;
use App\Http\Requests\Shop\SaveVoucherRequest;
use App\Http\Resources\ShopVoucherResource;
use App\Http\Responses\ApiResponse;
use App\Models\Coupon;
use App\Models\User;
use App\Services\Vouchers\ShopVouchers;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VoucherController
{
    public function index(ListVoucherRequest $request, ShopVouchers $service): JsonResponse|RedirectResponse|Response
    {
        $shop = $request->platform() ? null : $service->ownedShop($this->actor($request));
        $filters = $request->validated();
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';
        $query = Coupon::query()->where('shop_id', $shop?->id)->where('scope', $request->platform() ? 'PLATFORM' : 'SHOP');
        if ($search !== '') {
            // Treat SQL wildcard characters as text rather than a wider match.
            $query->whereRaw("code LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']);
        }
        if ($status === 'INACTIVE') {
            $query->where('status', 'INACTIVE');
        } elseif ($status !== '') {
            $at = now();
            $query->where('status', 'ACTIVE');
            if ($status === 'EXPIRED') {
                $query->where('end_at', '<=', $at);
            } else {
                $query->where(fn (Builder $q) => $q->whereNull('end_at')->orWhere('end_at', '>', $at));
                if ($status === 'EXHAUSTED') {
                    $query->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit');
                } else {
                    $query->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
                    $query->where(fn (Builder $q) => $status === 'SCHEDULED' ? $q->where('start_at', '>', $at)
                        : $q->whereNull('start_at')->orWhere('start_at', '<=', $at));
                }
            }
        }
        $coupons = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString()
            ->through(fn (Coupon $coupon) => (new ShopVoucherResource($coupon))->resolve($request));
        if ($request->expectsJson()) {
            return ApiResponse::success('Đã tải danh sách voucher.', $coupons);
        }
        if ($coupons->currentPage() > $coupons->lastPage()) {
            return redirect()->to($coupons->url($coupons->lastPage()));
        }

        return Inertia::render('shop-owner/vouchers', [
            'coupons' => $coupons, 'filters' => ['search' => $search, 'status' => $status],
            'shop' => $shop === null ? null : ['name' => $shop->shop_name, 'status' => $shop->status->value],
            'canManage' => $shop === null || $shop->status === ShopStatus::Active,
        ]);
    }

    public function store(SaveVoucherRequest $request, ShopVouchers $service): JsonResponse|RedirectResponse
    {
        return $this->change($request, fn () => $service->save($this->actor($request), $request->validated(), platform: $request->platform()), 'Đã tạo voucher.', 201);
    }

    public function update(SaveVoucherRequest $request, string $coupon, ShopVouchers $service): JsonResponse|RedirectResponse
    {
        return $this->change($request, fn () => $service->save($this->actor($request), $request->validated(), $coupon, $request->platform()), 'Đã cập nhật voucher.');
    }

    public function destroy(DisableVoucherRequest $request, string $coupon, ShopVouchers $service): JsonResponse|RedirectResponse
    {
        return $this->change($request, fn () => $service->disable($this->actor($request), $coupon, $request->integer('revision'), $request->platform()), 'Đã vô hiệu hóa voucher.');
    }

    /** @param Closure(): Coupon $action */
    private function change(Request $request, Closure $action, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        try {
            $coupon = $action();
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Vui lòng kiểm tra thông tin đã nhập.', 'errors' => $e->errors()], 422);
            }
            throw $e;
        }
        if ($request->expectsJson()) {
            return ApiResponse::success($message, (new ShopVoucherResource($coupon))->resolve($request), $status);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route($request->routeIs('admin.coupons.*') ? 'admin.coupons.index' : 'shop-owner.coupons.index');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403, 'Bạn cần đăng nhập để quản lý voucher.');

        return $actor;
    }
}
