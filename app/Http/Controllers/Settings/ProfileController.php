<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ShopStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Jobs\DeleteChatAttachments;
use Illuminate\Container\Attributes\Storage;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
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
            $previousAvatarPath = $user->getConnection()->transaction(function () use ($request, $user, $avatarPath): ?string {
                $profile = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $previousAvatarPath = $profile->avatarStoragePath();

                $profile->fill($request->safe()->only(['name', 'email']));

                if ($profile->isDirty('email')) {
                    $profile->email_verified_at = null;
                }

                if ($avatarPath !== null) {
                    $profile->avatar_url = $avatarPath;
                }

                $profile->save();

                return $previousAvatarPath;
            });
        } catch (Throwable $exception) {
            if ($avatarPath !== null) {
                $disk->delete($avatarPath);
            }

            throw $exception;
        }

        if ($avatarPath !== null && $previousAvatarPath !== null) {
            $disk->delete($previousAvatarPath);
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

        $avatarPath = $user->getConnection()->transaction(function () use ($user): ?string {
            $profile = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $avatarPath = $profile->avatarStoragePath();

            // Lock the parent rows before collecting both participants' files for the cascade.
            $db = $profile->getConnection();
            $threads = $db->table('conversations')->where('customer_id', $profile->getKey())
                ->lockForUpdate()->pluck('id');
            $db->table('messages')->whereIn('conversation_id', $threads)
                ->whereIn('message_type', ['IMAGE', 'VIDEO'])->lockForUpdate()
                ->chunkById(100, function ($messages): void {
                    $paths = [];
                    foreach ($messages as $message) {
                        if (! is_string($message->content)) {
                            throw new RuntimeException('Missing chat attachment path.');
                        }
                        $paths[] = $message->content;
                    }
                    DeleteChatAttachments::dispatch($paths)->afterCommit();
                }, 'sequence');

            // Đóng shop nhưng giữ các ID được dùng trong lịch sử giao dịch và đánh giá.
            $profile->shop()->update([
                'owner_user_id' => null,
                'status' => ShopStatus::Closed->value,
                'phone' => null,
                'email' => null,
                'address' => null,
                'address_province' => null,
                'address_ward' => null,
                'address_detail' => null,
            ]);

            if (! $profile->delete()) {
                throw new RuntimeException('Unable to delete the account.');
            }

            $profile->terminateSessions();

            return $avatarPath;
        }, 3); // Chạy lại khi deadlock: User::deleting còn khóa và giảm followers_count của các shop đang theo dõi.

        // Không quay vòng remember_token trên model đã xóa: save() có thể tạo lại tài khoản.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($avatarPath !== null) {
            $user->getConnection()->afterCommit(function () use ($disk, $avatarPath): void {
                try {
                    if (! $disk->delete($avatarPath)) {
                        throw new RuntimeException('Unable to delete the account avatar.');
                    }
                } catch (Throwable $exception) {
                    report($exception);

                    Inertia::flash('toast', [
                        'type' => 'warning',
                        'message' => __('Tài khoản đã được xóa. Có lỗi khi dọn ảnh đại diện.'),
                    ]);
                }
            });
        }

        return redirect('/');
    }
}
