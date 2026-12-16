<?php

namespace App\Providers;

use App\Core\Access\PermissionService;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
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
        $this->ignoreViteDevServerForRemoteHosts();

        ResetPasswordNotification::createUrlUsing(function (User $user, string $token): string {
            return URL::to('/reset-password').'?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });

        Gate::before(function (User $user, string $ability): ?bool {
            $permissionService = app(PermissionService::class);

            if (! $permissionService->isRegistered($ability)) {
                return null;
            }

            return $permissionService->allows($user, $ability);
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower($request->string('email')->toString());
            $key = Str::transliterate($email.'|'.$request->ip());

            return Limit::perMinute(5)->by($key);
        });
    }

    /**
     * The Vite dev server address in public/hot (localhost) is unreachable from other machines,
     * so any non-local host is served the built assets in public/build instead.
     */
    private function ignoreViteDevServerForRemoteHosts(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $host = request()->getHost();

        if (! in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            Vite::useHotFile(storage_path('framework/vite.hot.disabled'));
        }
    }
}
