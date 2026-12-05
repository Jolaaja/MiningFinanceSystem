<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        Gate::define('review-finance', fn (User $user): bool => $user->canReviewFinance());
        Gate::define('view-business-reports', fn (User $user): bool => $user->canViewBusinessReports());
        Gate::define('manage-delivery-orders', fn (User $user): bool => in_array($user->role, ['admin', 'finance'], true));
        Gate::define('view-delivery-orders', fn (User $user): bool => $user->canViewDeliveryOrders());
        Gate::define('view-operational-records', fn (User $user): bool => $user->canViewOperationalRecords());
        Gate::define('submit-work-logs', fn (User $user): bool => $user->canSubmitWorkLogs());
        Gate::define('submit-deliveries', fn (User $user): bool => in_array($user->role, ['admin', 'operator'], true));
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');
        Gate::define('request-operational-funds', fn (User $user): bool => $user->role === 'operator');
        Gate::define('view-fund-requests', fn (User $user): bool => in_array($user->role, ['admin', 'finance', 'operator'], true));
        Gate::define('view-operator-history', fn (User $user): bool => in_array($user->role, ['admin', 'finance'], true));

        View::composer('layouts.app', function (ViewContract $view): void {
            $user = Auth::user();

            $view->with(
                'unreadNotificationCount',
                $user instanceof User ? $user->unreadNotifications()->count() : 0,
            );
        });

        RateLimiter::for('login', function (Request $request): array {
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));
            $ipAddress = $request->ip() ?? 'unknown';

            return [
                Limit::perMinute(5)->by($email.'|'.$ipAddress),
                Limit::perMinute(30)->by($ipAddress),
            ];
        });
    }
}
