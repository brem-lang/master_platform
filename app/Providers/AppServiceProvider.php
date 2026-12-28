<?php

namespace App\Providers;

use App\Jobs\SyncTradingClientJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureDefaults();
        $this->configureTrading();
    }

    /**
     * Configure access to, and the sync rate of, the trading data.
     */
    protected function configureTrading(): void
    {
        Gate::define('viewTrading', fn (User $user): bool => (bool) $user->is_admin);

        // A job makes about 8 API calls, so this is about 8 requests a second
        // to each platform.
        RateLimiter::for('trading-api', fn (SyncTradingClientJob $job): Limit => Limit::perMinute(60)->by((string) $job->platformId));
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
