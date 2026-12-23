@php
    $text = fn (string $key, array $replace = []) => __('dashboard/maintenance/index.' . $key, $replace);
    $nothingPending = $pendingMigrations === [];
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

            <!-- Migration status (migrate:status) -->
            <div class="w-full border rounded-sm border-slate-100 p-4">
                <h3 class="text-base font-bold text-slate-100 mb-2">{{ $text('migration_status') }}</h3>
                <pre class="overflow-x-auto p-3 text-sm bg-slate-950 rounded-sm">{{ $migrationStatus }}</pre>
            </div>

        </main>
    </div>

</x-layout>
