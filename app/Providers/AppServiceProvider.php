<?php

namespace App\Providers;

use App\Events\CustomerReviewModerated;
use App\Events\SuborderTransitioned;
use App\Models\Shop;
use App\Models\User;
use App\Policies\ShopPolicy;
use App\Policies\UserPolicy;
use App\Services\FlashSales\FlashSales;
use App\Services\Points\KalaPoints;
use App\Services\ShopFollow\ShopFollows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(SuborderTransitioned::class, [FlashSales::class, 'order']);
        Event::listen(SuborderTransitioned::class, [KalaPoints::class, 'order']);
        Event::listen(CustomerReviewModerated::class, [KalaPoints::class, 'review']);
        $this->configureDefaults();
        Gate::policy(Shop::class, ShopPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::before(fn (User $user) => ! $user->isActive() ? false : ($user->hasRole('ADMIN') ? true : null));
        // Xóa tài khoản: khóa ngoại tự xóa dòng shopfollowers nhưng không giảm shops.followers_count (SCRUM-86/87).
        User::deleting(fn (User $user) => app(ShopFollows::class)->releaseUser($user));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Mọi môi trường: tối thiểu 8 ký tự, có chữ hoa, chữ thường và chữ số.
        // Production: tối thiểu 12 ký tự, thêm ký tự đặc biệt và kiểm tra rò rỉ (HIBP).
        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers(),
        );
    }
}
