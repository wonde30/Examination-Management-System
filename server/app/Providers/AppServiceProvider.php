<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\AcademicRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Sanctum::getAccessTokenFromRequestUsing(fn () => '');
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventLazyLoading(! $this->app->isProduction());

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute((int) config('examination.api.rate_per_minute', 60))
                ->by($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown');
        });
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $identity = is_string($email) ? mb_strtolower(trim($email)) : 'invalid';

            return [
                Limit::perMinute(max(1, (int) config('examination.security.login_per_identity_per_minute')))
                    ->by('login:'.hash('sha256', ($request->ip() ?? 'unknown').'|'.$identity)),
                Limit::perMinute(max(1, (int) config('examination.security.login_per_ip_per_minute')))
                    ->by('login-ip:'.($request->ip() ?? 'unknown')),
            ];
        });

        foreach (AcademicRegistry::RESOURCES as $definition) {
            $model = $definition['model'];
            $policy = 'App\\Policies\\'.class_basename($model).'Policy';
            Gate::policy($model, $policy);
        }

        Gate::policy(User::class, UserPolicy::class);

    }
}
