@php
    $text = fn (string $key, array $replace = []) => __('dashboard/maintenance/index.' . $key, $replace);
    $nothingPending = $pendingMigrations === [];
    $flagged = $features->where('privacy', \App\Support\SiteFeatures::UPDATE_NEEDED);
    $formatDate = fn ($date) => $date->copy()->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'fr_CA' ? 'D MMMM YYYY' : 'MMMM D, YYYY');

    // Colour of each Privacy Policy status
    $privacyBadge = [
        \App\Support\SiteFeatures::UPDATE_NEEDED => 'border-amber-400 bg-amber-950/60 text-amber-200 font-bold',
        \App\Support\SiteFeatures::COVERED => 'border-emerald-600 text-emerald-300',
        \App\Support\SiteFeatures::REVIEWED => 'border-emerald-600 text-emerald-300',
        \App\Support\SiteFeatures::NOT_NEEDED => 'border-slate-500 text-slate-400',
        \App\Support\SiteFeatures::NOT_LIVE => 'border-sky-600 text-sky-300',
    ];
@endphp

<x-layout noindex darkOnly class="bg-slate-900" textColor="text-white">

    <!-- dashboards/maintenance.blade.php (Administrators only) -->

    <x-slot name="title">{{ $text('title') }}</x-slot>

    <h2 class='text-right text-2xl font-bold pt-18 pb-6'>{{ __('dashboard/index.welcome', ['name' => $user->name]) }}
    </h2>

    <!-- UI - Left sidebar with main area -->
    <div x-data="{ sidebarOpen: true }" class="flex min-h-screen text-white">

        <x-dashboards::left-column />

        <!-- Right Column: Interactive Work Space Context -->
        <main :class="sidebarOpen ? 'hidden md:block' : 'block'" class="flex-1 min-w-0 pl-6 overflow-y-auto space-y-6">

            <!-- UI Segment: Maintenance actions -->
            <div class="w-full border rounded-sm border-slate-100 p-4">
                <h2 class="text-lg font-bold text-slate-100">{{ $text('title') }}</h2>
                <p class="mt-1 text-sm text-slate-300">{{ $text('intro') }}</p>

                <div class="mt-4 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('maintenance.clear-caches') }}">
                        @csrf
                        <button type="submit" data-test="clear-caches-button"
                            class="px-4 py-2 bg-sky-900 hover:bg-sky-950 text-white text-sm font-medium rounded outline-1 outline-white hover:outline-2 cursor-pointer">
                            <i class="fa-solid fa-rotate mr-1"></i>{{ $text('clear_caches') }}
                        </button>
                    </form>

                    <form method="POST" action="{{ route('maintenance.migrate') }}"
                        @submit="if (!confirm(@js($text('migrate_confirm')))) $event.preventDefault()">
                        @csrf
                        <button type="submit" data-test="run-migrations-button" @disabled($nothingPending)
                            class="px-4 py-2 bg-emerald-800 hover:bg-emerald-900 text-white text-sm font-medium rounded outline-1 outline-white hover:outline-2 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-emerald-800 disabled:hover:outline-1">
                            <i class="fa-solid fa-database mr-1"></i>{{ $text('run_migrations') }}
                        </button>
                    </form>
                </div>

                @if ($nothingPending)
                    <p class="mt-3 text-sm text-slate-400" data-test="no-pending-migrations">{{ $text('up_to_date') }}</p>
                @else
                    <div class="mt-3" data-test="pending-migrations">
                        <p class="text-sm text-amber-300">{{ $text('waiting_to_run') }}</p>
                        <ul class="mt-1 text-sm font-mono text-slate-200">
                            @foreach ($pendingMigrations as $migration)
                                <li>{{ $migration }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <!-- Result of the last action -->
            @if ($output !== '')
                <div class="w-full border rounded-sm border-emerald-600 p-4">
                    <h3 class="text-base font-bold text-slate-100 mb-2">{{ $text('result') }}</h3>
                    <pre class="overflow-x-auto p-3 text-sm bg-slate-950 rounded-sm" data-test="maintenance-output">{{ $output }}</pre>
                </div>
            @endif

            <!-- Site features (config/site-features.php) and the Privacy Policy -->
            <div class="w-full border rounded-sm border-slate-100 p-4" id="features">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="max-w-3xl">
                        <h2 class="text-lg font-bold text-slate-100">{{ $text('features_title') }}</h2>
                        <p class="mt-1 text-sm text-slate-300">{{ $text('features_intro') }}</p>
                    </div>
                    <a href="{{ route('maintenance.features') }}" data-test="download-features"
                        class="px-4 py-2 bg-sky-900 hover:bg-sky-950 text-white text-sm font-medium rounded outline-1 outline-white hover:outline-2 cursor-pointer">
                        <i class="fa-solid fa-file-word mr-1"></i>{{ $text('download_word') }}
                    </a>
                </div>

                <!-- Indicator: live features handling personal data that the Privacy Policy doesn't describe yet -->
                @if ($flagged->isNotEmpty())
                    <div class="mt-4 p-3 border-2 rounded-sm border-amber-400 bg-amber-950/40" data-test="privacy-update-needed">
                        <p class="font-bold text-amber-200">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>{{ trans_choice('dashboard/maintenance/index.privacy_update_needed', $flagged->count(), ['features' => $flagged->pluck('name')->join(', ')]) }}
                        </p>
                        <p class="mt-1 text-sm text-amber-100">{{ $text('privacy_update_how') }}</p>
                        <p class="mt-2 text-sm text-amber-100">
                            {{ $text('privacy_policy_date', ['date' => $formatDate($privacyPolicyUpdated)]) }} ·
                            <a href="{{ __('nav.confidentiality.url') }}" target="_blank" class="underline hover:text-white">{{ $text('open_privacy_page') }}</a>
                        </p>
                    </div>
                @else
                    <p class="mt-4 w-fit p-2 border rounded-sm border-emerald-600 text-emerald-400 text-sm" data-test="privacy-ok">
                        <i class="fa-solid fa-check mr-1"></i>{{ $text('privacy_ok') }}
                        {{ $text('privacy_policy_date', ['date' => $formatDate($privacyPolicyUpdated)]) }}
                    </p>
                @endif

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-300 uppercase text-xs tracking-wider">
                                <th class="py-2 px-2">{{ $text('feature') }}</th>
                                <th class="py-2 px-2">{{ $text('area_heading') }}</th>
                                <th class="py-2 px-2">{{ $text('status_heading') }}</th>
                                <th class="py-2 px-2">{{ $text('live_since') }}</th>
                                <th class="py-2 px-2">{{ $text('personal_data') }}</th>
                                <th class="py-2 px-2">{{ $text('privacy_heading') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($features as $feature)
                                <tr @class(['border-b border-slate-700 align-top', 'bg-amber-950/30' => $feature['privacy'] === \App\Support\SiteFeatures::UPDATE_NEEDED])
                                    data-feature="{{ $feature['key'] }}">
                                    <td class="py-2 px-2">
                                        <span class="font-medium">{{ $feature['name'] }}</span>
                                        <span class="block text-xs text-slate-400">{{ $feature['description'] }}</span>
                                    </td>
                                    <td class="py-2 px-2 whitespace-nowrap">{{ $text('area.' . $feature['area']) }}</td>
                                    <td class="py-2 px-2 whitespace-nowrap">{{ $text('status.' . $feature['status']) }}</td>
                                    <td class="py-2 px-2 whitespace-nowrap">{{ $feature['live_since'] ? $formatDate($feature['live_since']) : '—' }}</td>
                                    <td class="py-2 px-2">{{ $feature['personal_data'] ? $text('yes') : $text('no') }}</td>
                                    <td class="py-2 px-2">
                                        <span class="inline-block whitespace-nowrap px-2 py-0.5 border rounded-sm text-xs {{ $privacyBadge[$feature['privacy']] }}">
                                            {{ $text('privacy.' . $feature['privacy']) }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Migration status (migrate:status) -->
            <div class="w-full border rounded-sm border-slate-100 p-4">
                <h3 class="text-base font-bold text-slate-100 mb-2">{{ $text('migration_status') }}</h3>
                <pre class="overflow-x-auto p-3 text-sm bg-slate-950 rounded-sm">{{ $migrationStatus }}</pre>
            </div>

        </main>
    </div>

</x-layout>
