@props([
    'summary',      // App\Support\Analytics\SummaryReport of a year's closed months
    'summaryYear',  // 2026
])

{{-- Yearly Summary: the closed months of a year added up, month by month --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $withVisitors = fn ($rows) => $rows->map(fn ($row) => $row + ['note' => $row['note'] ?? trans_choice('dashboard/analytics/index.visitors_count', $row['visitors'], ['count' => $row['visitors']])]);
@endphp

@if ($summary->isEmpty())
    <p class="p-4 border border-dashed border-slate-600 rounded-sm text-sm italic text-slate-400">{{ $text('no_summary') }}</p>
@else
    @php
        $totals = $summary->totals();
        $monthly = $summary->monthly($summaryYear);
    @endphp

    <p class="text-sm text-slate-300">
        {{ trans_choice('dashboard/analytics/index.year_of', $summary->months->count(), ['year' => $summaryYear, 'count' => $summary->months->count()]) }}
    </p>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
        <x-analytics::stat-tile :label="$text('page_views')" :value="number_format($totals['page_views'])" icon="fa-eye" color="#338ced" />
        <x-analytics::stat-tile :label="$text('visitors')" :value="number_format($totals['visitor_days'])" icon="fa-user" color="#e76624"
            :hint="$text('visitors_hint', ['average' => number_format($totals['average_daily_visitors'], 1)])" />
        <x-analytics::stat-tile :label="$text('downloads')" :value="number_format($totals['downloads'])" icon="fa-file-arrow-down" color="#00a888" />
        <x-analytics::stat-tile :label="$text('countries')" :value="number_format($totals['countries'])" icon="fa-earth-americas" color="#94a3b8"
            :hint="$text('countries_hint')" />
    </div>

    <x-analytics::line-chart :title="$text('chart_traffic_monthly')" :days="$monthly['months']" :labels="$monthly['labels']" :axisTitle="$text('month')" :series="[
        ['name' => $text('page_views'), 'color' => '#338ced', 'values' => $monthly['page_views']],
        ['name' => $text('visitors'), 'color' => '#e76624', 'values' => $monthly['visitor_days']],
    ]" />

    <x-analytics::line-chart :title="$text('chart_downloads_monthly')" :days="$monthly['months']" :labels="$monthly['labels']" :axisTitle="$text('month')" :series="[
        ['name' => $text('downloads'), 'color' => '#00a888', 'values' => $monthly['downloads']],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-analytics::bar-list :title="$text('top_pages')" :rows="$withVisitors($summary->rows('page', 15))" />
        <x-analytics::bar-list :title="$text('top_documents')" color="#00a888" :rows="$withVisitors($summary->rows('document', 15))" />
        <x-analytics::bar-list :title="$text('top_studies')" color="#00a888" :rows="$withVisitors($summary->rows('study', 10))" />
        <x-analytics::bar-list :title="$text('by_country')" :rows="$summary->rows('country')" />
        <x-analytics::bar-list :title="$text('by_region')" :rows="$summary->rows('region')" />
        <x-analytics::bar-list :title="$text('by_city')" :rows="$summary->rows('city')" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <x-analytics::bar-list :title="$text('devices_title')" :rows="$summary->rows('device')" />
        <x-analytics::bar-list :title="$text('browsers')" :rows="$summary->rows('browser')" />
        <x-analytics::bar-list :title="$text('languages_title')" :rows="$summary->rows('locale')" />
    </div>
@endif
