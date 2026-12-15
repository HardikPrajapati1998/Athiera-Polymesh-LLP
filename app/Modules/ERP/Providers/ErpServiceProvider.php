<?php

namespace App\Modules\ERP\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ErpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('erp', fn (Request $request): Limit => Limit::perMinute(300)->by($request->user()?->getKey() ?: $request->ip()));

        Route::middleware(['api', 'auth:sanctum', 'active', 'throttle:erp'])
            ->prefix('api/v1/erp')
            ->name('api.v1.erp.')
            ->group(__DIR__.'/../routes/api.php');
    }
}
