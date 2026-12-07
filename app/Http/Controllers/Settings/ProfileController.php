<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Container\Attributes\Storage;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(
        ProfileUpdateRequest $request,
        #[Storage('public')] FilesystemAdapter $disk,
    ): RedirectResponse {
        $user = $request->user();
        $avatarDirectory = 'avatars/'.$user->getKey();
        $avatar = $request->file('avatar');
        $avatarPath = null;

        if ($avatar instanceof UploadedFile) {
            $avatarPath = $avatar->storePublicly($avatarDirectory, 'public');

            if ($avatarPath === false) {
                throw ValidationException::withMessages([
                    'avatar' => __('Không thể lưu ảnh đại diện. Vui lòng thử lại.'),
                ]);
            }
        }

        try {
            $previousAvatarUrl = DB::transaction(function () use ($request, $user, $disk, $avatarPath): ?string {
                $profile = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $previousAvatarUrl = $profile->avatar_url;

                $profile->fill($request->safe()->only(['name', 'email']));

                if ($profile->isDirty('email')) {
                    $profile->email_verified_at = null;
                }

                if ($avatarPath !== null) {
                    $profile->avatar_url = $disk->url($avatarPath);
                }

                $profile->save();

                return $previousAvatarUrl;
            });
        } catch (Throwable $exception) {
            if ($avatarPath !== null) {
                $disk->delete($avatarPath);
            }

            throw $exception;
        }

        if ($avatarPath !== null && $previousAvatarUrl !== null) {
            $previousAvatarPath = $avatarDirectory.'/'.basename($previousAvatarUrl);

            if ($previousAvatarUrl === $disk->url($previousAvatarPath)) {
                $disk->delete($previousAvatarPath);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(
        ProfileDeleteRequest $request,
        #[Storage('public')] FilesystemAdapter $disk,
    ): RedirectResponse {
        $user = $request->user();
        // Hỗ trợ cả tài khoản chưa có ảnh và schema chưa bổ sung trường avatar_url.
        $avatarUrl = $user->getRawOriginal('avatar_url');
        $avatarPath = is_string($avatarUrl)
            ? 'avatars/'.$user->getKey().'/'.basename($avatarUrl)
            : null;

        $user->getConnection()->transaction(function () use ($user): void {
            if (! $user->delete()) {
                throw new RuntimeException('Unable to delete the account.');
            }

            $user->terminateSessions();
        });

        // Không quay vòng remember_token trên model đã xóa: save() có thể tạo lại tài khoản.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($avatarPath !== null) {
            try {
                if ($avatarUrl === $disk->url($avatarPath) && ! $disk->delete($avatarPath)) {
                    throw new RuntimeException('Unable to delete the account avatar.');
                }
            } catch (Throwable $exception) {
                report($exception);

                Inertia::flash('toast', [
                    'type' => 'warning',
                    'message' => __('Tài khoản đã được xóa. Có lỗi khi dọn ảnh đại diện.'),
                ]);
            }
        }

        return redirect('/');
    }
}
