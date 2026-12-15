<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ChangeStatusRequest;
use App\Http\Requests\Admin\ManagementIndexRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Admin\AccountShopManagement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController
{
    public function index(ManagementIndexRequest $request, AccountShopManagement $management): Response|JsonResponse|RedirectResponse
    {
        $filters = $request->safe()->only(['search', 'status', 'role']);
        $search = (string) ($filters['search'] ?? '');
        $query = User::query()->with('roles')->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($filters['role'] ?? null), fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $filters['role'])));
        $users = $query->orderByDesc('created_at')->orderBy('id')->paginate(20)->withQueryString()
            ->through(fn (User $user) => $management->userData($user));

        if ($redirect = $request->redirectIfOutOfRange($users)) {
            return $redirect;
        }

        return $request->expectsJson() || $request->is('api/*')
            ? ApiResponse::success('Lấy danh sách tài khoản thành công.', $users)
            : Inertia::render('admin/users', ['users' => $users, 'filters' => $filters]);
    }

    public function status(ChangeStatusRequest $request, int $user, AccountShopManagement $management): RedirectResponse|JsonResponse
    {
        $target = $management->userStatus($request->user(), $user, $request->string('status')->toString(),
            $request->string('version')->toString(), $request->validated('note'));
        if ($request->expectsJson() || $request->is('api/*')) {
            return ApiResponse::success('Cập nhật trạng thái tài khoản thành công.', $management->userData($target));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Đã cập nhật trạng thái tài khoản.']);

        return back();
    }
}
