@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);

    // First day with details kept: finished months are summarized, then their details are deleted
    $earliestDay = $report->earliestDay();
@endphp

<x-layout class="bg-slate-900" textColor="text-white">

    <!-- dashboards/analytics.blade.php -->

    <x-slot name="title">{{ __('header.name') }} - {{ $text('title') }}</x-slot>

    <h2 class='text-right text-2xl font-bold pt-18 pb-6'>{{ __('dashboard/index.welcome', ['name' => $user->name]) }}
    </h2>

    <!-- UI - Left sidebar with main area -->
    <div x-data="{ sidebarOpen: true }" class="flex min-h-screen text-white">

        <x-dashboards::left-column />

        <!-- Right Column: Interactive Work Space Context -->
        <main :class="sidebarOpen ? 'hidden md:block' : 'block'" class="flex-1 min-w-0 pl-6 overflow-y-auto">

            <!-- UI Segment: Analytics -->
            <div class="w-full border rounded-sm border-slate-100">

                <div class="p-4">
                    <h2 class="text-lg font-bold text-slate-100">{{ $text('title') }}</h2>
                    <p class="mt-1 text-sm text-slate-300">{{ $text('intro') }}</p>
                    <p class="mt-1 text-xs text-slate-400">
                        {{ $earliestDay ? $text('details_from', ['date' => \Carbon\Carbon::parse($earliestDay)->isoFormat('ll')]) : $text('nothing_yet') }}
                    </p>
                </div>

                <x-analytics::tabs :filters="$filters" />

                @if ($filters->isSummary())
                    <x-analytics::summary-picker :filters="$filters" :summaryMonth="$summaryMonth" :summaryYear="$summaryYear"
                        :closedMonths="$closedMonths" :years="$years" />
                @else
                    <x-analytics::filters :filters="$filters" :options="$report->filterOptions()" />
                @endif

                <section id="analytics-{{ $filters->section }}" class="px-4 pb-4 space-y-4">

                    @switch ($filters->section)
                        @case ('monthly')
                            <x-analytics::sections.monthly :summary="$summary" :summaryMonth="$summaryMonth" />
                            @break
                        @case ('yearly')
                            <x-analytics::sections.yearly :summary="$summary" :summaryYear="$summaryYear" />
                            @break
                        @default
                            <x-dynamic-component :component="'analytics::sections.' . $filters->section" :report="$report" />
                    @endswitch

                    <x-analytics::notes />

                </section>

            </div>
            <!-- END UI Segment: Analytics -->

        </main>

    </div>

</x-layout>
