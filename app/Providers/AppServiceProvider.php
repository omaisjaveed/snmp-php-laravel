<?php

namespace App\Providers;

use App\Models\Alert;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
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
        Paginator::useBootstrap();

        // Sidebar badge: unhandled (active + acknowledged) alert count.
        View::share('activeAlertCount', Alert::query()
            ->whereIn('state', ['active', 'acknowledged'])
            ->count());
    }
}
