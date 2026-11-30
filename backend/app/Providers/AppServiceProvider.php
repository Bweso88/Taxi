<?php

namespace App\Providers;

use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\DriverAccount\Policies\TransactionPolicy;
use App\Modules\Expense\Models\Expense;
use App\Modules\Expense\Policies\ExpensePolicy;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Policies\BusinessDebtPolicy;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Policies\FleetPolicy;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Policies\PayrollPolicy;
use App\Modules\Revenue\Models\DailyRevenue;
use App\Modules\Revenue\Policies\RevenuePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // En développement : détecte les requêtes N+1 (chargement paresseux).
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Vehicle::class, FleetPolicy::class);
        Gate::policy(Driver::class, FleetPolicy::class);
        Gate::policy(DailyRevenue::class, RevenuePolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(DriverTransaction::class, TransactionPolicy::class);
        Gate::policy(DriverPayroll::class, PayrollPolicy::class);
        Gate::policy(BusinessDebt::class, BusinessDebtPolicy::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by('auth-ip:'.$request->ip()),
            Limit::perMinute(5)->by('auth-id:'.mb_strtolower((string) $request->input('identifier'))),
        ]);
    }
}
