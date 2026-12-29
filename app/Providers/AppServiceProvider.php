<?php

namespace App\Providers;

use App\Models\Delivery;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\Payroll;
use App\Models\User;
use App\Models\WorkLog;
use App\Observers\PhotoEvidenceObserver;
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
        Expense::observe(PhotoEvidenceObserver::class);
        WorkLog::observe(PhotoEvidenceObserver::class);
        FundRequest::observe(PhotoEvidenceObserver::class);
        Delivery::observe(PhotoEvidenceObserver::class);
        DeliveryOrderPayment::observe(PhotoEvidenceObserver::class);
        OtherIncome::observe(PhotoEvidenceObserver::class);
        Payroll::observe(PhotoEvidenceObserver::class);

        Gate::define('review-finance', fn (User $user): bool => $user->canReviewFinance());
        Gate::define('approve-expenses', fn (User $user): bool => $user->canApproveExpenses());
        Gate::define('view-business-reports', fn (User $user): bool => $user->canViewBusinessReports());
        Gate::define('manage-delivery-orders', fn (User $user): bool => $user->role === 'finance');
        Gate::define('manage-customer-payments', fn (User $user): bool => $user->role === 'finance');
        Gate::define('manage-customer-invoices', fn (User $user): bool => $user->role === 'finance');
        Gate::define('manage-field-assets', fn (User $user): bool => $user->role === 'finance');
        Gate::define('view-delivery-orders', fn (User $user): bool => $user->role === 'finance');
        Gate::define('view-operational-records', fn (User $user): bool => $user->role === 'finance');
        Gate::define('submit-work-logs', fn (User $user): bool => false);
        Gate::define('submit-deliveries', fn (User $user): bool => false);
        Gate::define('submit-expenses', fn (User $user): bool => in_array($user->role, ['finance', 'owner'], true));
        Gate::define('view-expenses', fn (User $user): bool => in_array($user->role, ['finance', 'owner'], true));
        Gate::define('view-other-incomes', fn (User $user): bool => $user->role === 'finance');
        Gate::define('submit-other-incomes', fn (User $user): bool => $user->role === 'finance');
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'finance');
        Gate::define('manage-payroll', fn (User $user): bool => $user->role === 'finance');
        Gate::define('view-payroll-summary', fn (User $user): bool => $user->role === 'owner');
        Gate::define('request-operational-funds', fn (User $user): bool => $user->role === 'owner');
        Gate::define('view-fund-requests', fn (User $user): bool => in_array($user->role, ['finance', 'owner'], true));
        Gate::define('view-lpj', fn (User $user): bool => in_array($user->role, ['finance', 'owner'], true));
        Gate::define('approve-lpj', fn (User $user): bool => $user->role === 'owner');
        Gate::define('record-vehicle-visits', fn (User $user): bool => $user->role === 'operator');
        Gate::define('view-operator-history', fn (User $user): bool => $user->role === 'finance');
        Gate::define('view-vehicle-history', fn (User $user): bool => in_array($user->role, ['operator', 'finance'], true));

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
