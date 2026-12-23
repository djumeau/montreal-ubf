@php

    $isProfileActive = request()->routeIs('dashboard') || request()->routeIs('tableau');
    $profileName = __('nav.dashboard.name');

    $isManageUsersActive = request()->routeIs('manage-users') || request()->routeIs('gerer-utilisateurs');
    $manageUsersName = __('nav.manage-users.name');

    $isManageSeriesActive = request()->routeIs('manage-series') || request()->routeIs('gerer-serie');
    $manageSeriesName = __('nav.manage-series.name');

    $isManageStudiesActive = request()->routeIs('manage-studies') || request()->routeIs('gerer-etudes');
    $manageSeriesName = __('nav.manage-studies.name');

    $isManageScheduleActive = request()->routeIs('manage-schedule') || request()->routeIs('gerer-horaire');

    $isManageInquiriesActive = request()->routeIs('manage-inquiries') || request()->routeIs('gerer-demandes');

    $isManagePrayerTopicsActive = request()->routeIs('manage-prayer-topics') || request()->routeIs('gerer-sujets-de-priere');

    $isManageHomePageActive = request()->routeIs('manage-home-page') || request()->routeIs('gerer-page-accueil');

    $isAnalyticsActive = request()->routeIs('analytics') || request()->routeIs('analytique');

    $isApiAccessActive = request()->routeIs('api-access', 'api-access.*', 'acces-api');

    $isMaintenanceActive = request()->routeIs('maintenance', 'maintenance.*');

    // Manage Inquiries button: "(total - N new)"; new = not read yet (no follow-up, or one without a read date)
    if (auth()->user()->canManageRoles()) {
        $inquiryCount = \App\Models\Inquiry::count();
        $newInquiryCount = \App\Models\Inquiry::whereDoesntHave('management', fn ($query) => $query->whereNotNull('read_at'))->count();
    }

@endphp

<!-- Context Dynamic Links -->
<nav id="features">

    <x-feature-button :url="__('nav.update-profile.url')" :isActive="$isProfileActive"
        icon="fa-user-cog">{{ __('nav.update-profile.title') }}</x-feature-button>

    @if (auth()->user()->canManageRoles())

        <x-feature-button :url="__('nav.manage-home-page.url')" :isActive="$isManageHomePageActive"
            icon="fa-house">{{ __('nav.manage-home-page.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.manage-users.url')" :isActive="$isManageUsersActive"
            icon="fa-users-cog">{{ __('nav.manage-users.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.manage-series.url')" :isActive="$isManageSeriesActive"
            icon="fa-list">{{ __('nav.manage-series.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.manage-studies.url')" :isActive="$isManageStudiesActive"
            icon="fa-bible">{{ __('nav.manage-studies.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.manage-schedule.url')" :isActive="$isManageScheduleActive"
            icon="fa-calendar-alt">{{ __('nav.manage-schedule.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.manage-inquiries.url')" :isActive="$isManageInquiriesActive"
            icon="fa-envelope">{{ __('nav.manage-inquiries.title') }} ({{ $inquiryCount }} - {{ __('dashboard/index.inquiries_new_count', ['count' => $newInquiryCount]) }})</x-feature-button>

        <x-feature-button :url="__('nav.manage-prayer-topics.url')" :isActive="$isManagePrayerTopicsActive"
            icon="fa-hands-praying">{{ __('nav.manage-prayer-topics.title') }}</x-feature-button>

        <x-feature-button :url="__('nav.analytics.url')" :isActive="$isAnalyticsActive"
            icon="fa-chart-line">{{ __('nav.analytics.title') }}</x-feature-button>

    @endif

    <!-- Administrators only: tokens of the partner websites reading the JSON API -->
    @can('manage-api-clients')
        <x-feature-button :url="__('nav.api-access.url')" :isActive="$isApiAccessActive"
            icon="fa-key">{{ __('nav.api-access.title') }}</x-feature-button>
    @endcan

    <!-- Administrators only: clear the caches and run the migrations after a deploy -->
    @can('use-maintenance')
        <!-- Badge: live features handling personal data that the Privacy Policy doesn't describe yet (config/site-features.php) -->
        @php($privacyFlags = \App\Support\SiteFeatures::needingPrivacyUpdate()->count())
        <x-feature-button :url="__('nav.maintenance.url')" :isActive="$isMaintenanceActive"
            icon="fa-screwdriver-wrench">{{ __('nav.maintenance.title') }}@if ($privacyFlags > 0)
                <span class="ml-1 px-1.5 py-0.5 rounded-sm bg-amber-400 text-slate-900 text-xs font-bold" data-test="privacy-badge"
                    title="{{ __('dashboard/maintenance/index.sidebar_badge') }}"><i class="fa-solid fa-shield-halved mr-0.5"></i>{{ $privacyFlags }}</span>
            @endif</x-feature-button>
    @endcan

</nav>
