<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Edition;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Edition::class, fn ($app) => Edition::detect(
            $app->bound('request') ? $app['request'] : null
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('*', fn ($view) => $view->with('edition', Edition::current()));

        // e.g. ->middleware('can:use,multiplayer') or @can('use', 'messaging')
        Gate::define('use', fn (User $user, string $feature) => $user->canUse($feature));
    }
}
