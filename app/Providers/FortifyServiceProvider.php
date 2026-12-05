<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordResetLinkRequestedResponse;
use App\Http\Responses\RegisterResponse;
use App\Http\Responses\TooManyAttemptsResponse;
use App\Http\Responses\VerifyEmailResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse as FailedPasswordResetLinkRequestResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse as SuccessfulPasswordResetLinkRequestResponseContract;
use Laravel\Fortify\Contracts\VerifyEmailResponse as VerifyEmailResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        $this->app->singleton(VerifyEmailResponseContract::class, VerifyEmailResponse::class);

        // Quên mật khẩu: thành công hay thất bại đều trả về cùng một phản hồi.
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponseContract::class, PasswordResetLinkRequestedResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponseContract::class, PasswordResetLinkRequestedResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Quy tắc đăng nhập.
     *
     * - Sai email hoặc sai mật khẩu: trả null để Fortify ném lỗi chung "auth.failed".
     *   Fortify bọc callback này trong Timebox nên thời gian phản hồi cũng không lộ email.
     * - Đúng mật khẩu nhưng tài khoản không ACTIVE: báo "auth.inactive" và KHÔNG tạo phiên.
     *   Chỉ người đã biết mật khẩu mới thấy thông báo này nên không lộ email tồn tại.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::where('email', Str::lower((string) $request->input(Fortify::username())))->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if (! $user->isActive()) {
                throw ValidationException::withMessages([
                    Fortify::username() => [trans('auth.inactive')],
                ]);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Giới hạn tần suất cho các route xác thực.
     *
     * - login:          5 lần/phút theo email + IP (gắn qua config fortify.limiters.login)
     * - register:       5 lần/10 phút theo IP (routes/auth.php)
     * - password-email: 3 lần/phút theo email + IP và 10 lần/phút theo IP (routes/auth.php)
     * - password-reset: 5 lần/phút theo IP cho POST /reset-password (routes/auth.php)
     * - verification:   6 lần/phút theo người dùng cho gửi lại và mở link xác minh
     *                   (gắn qua config fortify.limiters.verification)
     *
     * Khi vượt giới hạn: 429 + Retry-After, thông báo tiếng Việt (xem TooManyAttemptsResponse).
     */
    private function configureRateLimiting(): void
    {
        $respond = fn (string $field) => fn (Request $request, array $headers) => TooManyAttemptsResponse::make($request, $headers, $field);

        RateLimiter::for('login', function (Request $request) use ($respond) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey)->response($respond(Fortify::username()));
        });

        RateLimiter::for('register', fn (Request $request) => Limit::perMinutes(10, 5)
            ->by('register|'.$request->ip())
            ->response($respond('email')));

        RateLimiter::for('password-email', fn (Request $request) => [
            Limit::perMinute(3)
                ->by('password-email|'.Str::lower((string) $request->input(Fortify::email())).'|'.$request->ip())
                ->response($respond(Fortify::email())),
            Limit::perMinute(10)
                ->by('password-email|'.$request->ip())
                ->response($respond(Fortify::email())),
        ]);

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)
            ->by('password-reset|'.$request->ip())
            ->response($respond(Fortify::email())));

        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(6)
            ->by('verification|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response($respond('email')));
    }
}
