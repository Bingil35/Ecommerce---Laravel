<?php

namespace App\Http\Controllers\Admin;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CouponRestrictionController
{
    public function index(Request $request): Response|JsonResponse|RedirectResponse
    {
        return $this->listing($request, false);
    }

    public function audits(Request $request): Response|JsonResponse|RedirectResponse
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $history): Response|JsonResponse|RedirectResponse
    {
        $filters = $request->validate(['search' => 'nullable|string|max:100', 'page' => 'sometimes|integer|min:1', 'userId' => 'nullable|integer|min:1']);
        $search = trim($filters['search'] ?? '');
        $query = $history
            ? DB::table('coupon_restriction_audits as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
                ->select('a.*', 'u.name', 'u.email')->orderByDesc('a.id')
            : DB::table('users as u')->where('u.coupon_restricted', true)
                ->select('u.id', 'u.id as user_id', 'u.name', 'u.email', 'u.coupon_restriction_reason as reason', 'u.coupon_restricted_at as restricted_at', 'u.coupon_restricted_by as restricted_by')
                ->orderByDesc('u.coupon_restricted_at')->orderByDesc('u.id');
        if (isset($filters['userId'])) {
            $query->where($history ? 'a.user_id' : 'u.id', $filters['userId']);
        }
        if ($search !== '') {
            $query->where(fn ($q) => $q->whereLike('u.email', '%'.$search.'%')->orWhereLike('u.name', '%'.$search.'%'));
        }
        $rows = $query->paginate(20)->withQueryString();
        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiResponse::success('Danh sách hạn chế voucher.', $rows);
        }
        if ($rows->currentPage() > $rows->lastPage()) {
            return redirect()->to($rows->url($rows->lastPage()));
        }

        return Inertia::render('admin/coupon-restrictions', compact('rows', 'history', 'search'));
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $input = $request->validate([
            'email' => 'required|string|email|max:255',
            'reason' => 'required|string|max:500',
        ]);
        DB::transaction(function () use ($request, $input) {
            $target = User::query()->where('email', $input['email'])->lockForUpdate()->first();
            if (! $target || ! $target->hasRole('CUSTOMER') || $target->hasRole('ADMIN')) {
                throw ValidationException::withMessages(['email' => 'Không tìm thấy tài khoản khách hàng phù hợp.']);
            }
            if ($target->coupon_restricted) {
                throw ValidationException::withMessages(['email' => 'Tài khoản này đang bị hạn chế voucher.']);
            }
            $target->forceFill([
                'coupon_restricted' => true,
                'coupon_restricted_at' => now(),
                'coupon_restricted_by' => $request->user()->getKey(),
                'coupon_restriction_reason' => $input['reason'],
                'coupon_restriction_reviewed_at' => null,
                'coupon_restriction_reviewed_by' => null,
            ])->save();
        }, 3);

        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiResponse::success('Đã hạn chế sử dụng voucher.');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã hạn chế sử dụng voucher.']);

        return to_route('admin.coupon-restrictions.index');
    }

    public function release(Request $request, int $user): JsonResponse|RedirectResponse
    {
        $admin = $request->user()->getKey();
        DB::transaction(function () use ($user, $admin) {
            $target = DB::table('users')->where('id', $user)->lockForUpdate()->firstOrFail();
            if (! $target->coupon_restricted) {
                throw ValidationException::withMessages(['restriction' => 'Tài khoản đã được gỡ hạn chế.']);
            }
            $now = now();
            DB::table('coupon_restriction_audits')->insert([
                'user_id' => $user, 'reason' => $target->coupon_restriction_reason, 'restricted_by' => $target->coupon_restricted_by,
                'restricted_at' => $target->coupon_restricted_at, 'reviewed_by' => $admin, 'reviewed_at' => $now,
            ]);
            DB::table('users')->where('id', $user)->update([
                'coupon_restricted' => false, 'coupon_restriction_reviewed_at' => $now, 'coupon_restriction_reviewed_by' => $admin,
            ]);
        }, 3);

        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiResponse::success('Đã gỡ hạn chế voucher.');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã gỡ hạn chế voucher.']);

        return back();
    }
}
