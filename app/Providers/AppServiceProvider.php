<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Analytics\GeoLocator;
use App\Support\Analytics\MaxMindGeoLocator;
use App\Support\Analytics\MaxMindNetworkLookup;
use App\Support\Analytics\NetworkLookup;
use App\Support\Analytics\TrackingEligibility;
use App\Support\Analytics\VisitorKey;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Analytics: one of each per request (the page-to-route map and the GeoLite2 reader are loaded once)
        $this->app->singleton(TrackingEligibility::class);
        $this->app->singleton(VisitorKey::class);
        $this->app->singleton(GeoLocator::class, fn () => new MaxMindGeoLocator(config('analytics.geoip.database')));
        $this->app->singleton(NetworkLookup::class, fn () => new MaxMindNetworkLookup(config('analytics.geoip.asn_database')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 2. Add this line right here:
        Schema::defaultStringLength(191);

        // Analytics dashboard: the management roles (Admin, Elder), like the other management pages
        Gate::define('view-analytics', fn (User $user) => $user->canManageRoles());

        // API Access (tokens for partner websites reading the JSON API): Administrators only
        Gate::define('manage-api-clients', fn (User $user) => $user->isAdmin());

        // Maintenance page (clear the caches, run the migrations after a deploy): Administrators only
        Gate::define('use-maintenance', fn (User $user) => $user->isAdmin());

        // Components kept with the Analytics dashboard page, e.g. <x-analytics::bar-list :rows="$rows" />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/analytics'), 'analytics');

        // Components kept with the Bible Study Schedule page, e.g. <x-study-schedule::week-head />
        Blade::anonymousComponentPath(resource_path('views/pages/bible-study-schedule/components'), 'study-schedule');

        // Components kept with the Events pages, e.g. <x-events::back-button />
        Blade::anonymousComponentPath(resource_path('views/pages/events/components'), 'events');

        // Components shared by the dashboard pages, e.g. <x-dashboards::toggle-chevron />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/components'), 'dashboards');

        // Components kept with the Manage Inquiries dashboard page, e.g. <x-inquiry-items::inquiry-item :inquiry="$inquiry" />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/inquiry-items'), 'inquiry-items');

        // Components kept with the Manage Users dashboard page, e.g. <x-manage-users::reset-password-button :user="$user" />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/manage-users'), 'manage-users');

        // Components kept with the Manage Schedule dashboard page, e.g. <x-manage-schedule::files-modal />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/manage-schedule'), 'manage-schedule');

        // Components kept with the Manage Prayer Topics dashboard page, e.g. <x-manage-prayer-topics::list.table-head />
        Blade::anonymousComponentPath(resource_path('views/pages/dashboards/manage-prayer-topics'), 'manage-prayer-topics');
    }
}
