<?php

namespace App\Providers;

use App\Models\Business;
use App\Models\Sale;
use App\Models\Supply;
use App\Policies\BusinessPolicy;
use App\Support\SalesCache;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        Gate::policy(Business::class, BusinessPolicy::class);

        // Cached sales figures are dropped whenever a sale or supply changes.
        foreach ([Sale::class, Supply::class] as $model) {
            $model::saved(fn ($row) => SalesCache::flush($row->business_id));
            $model::deleted(fn ($row) => SalesCache::flush($row->business_id));
        }

        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->input('email');

            return Limit::perMinute(5)->by($email ?: $request->ip());
        });

        RateLimiter::for('analyze-image', function (Request $request) {
            // Keep in step with READ_BATCH_SIZE in the frontend's src/lib/meterReads.js.
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });
    }
}
