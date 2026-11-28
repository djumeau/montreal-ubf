@props([
    'summary',       // App\Support\Analytics\SummaryReport of one closed month
    'summaryMonth',  // "2026-11"
])

{{-- Monthly Summary: a closed month, from its summary (its details are deleted once it is closed) --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $withVisitors = fn ($rows) => $rows->map(fn ($row) => $row + ['note' => $row['note'] ?? trans_choice('dashboard/analytics/index.visitors_count', $row['visitors'], ['count' => $row['visitors']])]);
@endphp

@if ($summary->isEmpty())
    <p class="p-4 border border-dashed border-slate-600 rounded-sm text-sm italic text-slate-400">{{ $text('no_summary') }}</p>
@else
    @php
        $totals = $summary->totals();
        $daily = $summary->daily();
        $month = $summary->months->first();
    @endphp

    <p class="text-sm text-slate-300">
        {{ $text('summary_of', ['month' => $month->month->isoFormat('MMMM YYYY'), 'date' => $month->closed_at->isoFormat('ll')]) }}
    </p>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
        <x-analytics::stat-tile :label="$text('page_views')" :value="number_format($totals['page_views'])" icon="fa-eye" color="#338ced" />
        <x-analytics::stat-tile :label="$text('visitors')" :value="number_format($totals['visitor_days'])" icon="fa-user" color="#e76624"
            :hint="$text('visitors_hint', ['average' => number_format($totals['average_daily_visitors'], 1)])" />
        <x-analytics::stat-tile :label="$text('downloads')" :value="number_format($totals['downloads'])" icon="fa-file-arrow-down" color="#00a888" />
        <x-analytics::stat-tile :label="$text('countries')" :value="number_format($totals['countries'])" icon="fa-earth-americas" color="#94a3b8"
            :hint="$text('countries_hint')" />
    </div>

    <x-analytics::line-chart :title="$text('chart_traffic')" :days="$daily['days']" :series="[
        ['name' => $text('page_views'), 'color' => '#338ced', 'values' => $daily['page_views']],
        ['name' => $text('visitors'), 'color' => '#e76624', 'values' => $daily['visitors']],
    ]" />

    <x-analytics::line-chart :title="$text('chart_downloads')" :days="$daily['days']" :series="[
        ['name' => $text('downloads'), 'color' => '#00a888', 'values' => $daily['downloads']],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <x-analytics::bar-list :title="$text('top_pages')" :rows="$withVisitors($summary->rows('page', 15))" />
        <x-analytics::bar-list :title="$text('top_documents')" color="#00a888" :rows="$withVisitors($summary->rows('document', 15))" />
        <x-analytics::bar-list :title="$text('top_studies')" color="#00a888" :rows="$withVisitors($summary->rows('study', 10))" />
        <x-analytics::bar-list :title="$text('referrers')" :rows="$summary->rows('referrer', 10)" />
        <x-analytics::bar-list :title="$text('by_country')" :rows="$summary->rows('country')" />
        <x-analytics::bar-list :title="$text('downloads_by_country')" color="#00a888" :rows="$summary->rows('download_country')" />
        <x-analytics::bar-list :title="$text('by_region')" :rows="$summary->rows('region')" />
        <x-analytics::bar-list :title="$text('by_city')" :rows="$summary->rows('city')" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <x-analytics::bar-list :title="$text('devices_title')" :rows="$summary->rows('device')" />
        <x-analytics::bar-list :title="$text('browsers')" :rows="$summary->rows('browser')" />
        <x-analytics::bar-list :title="$text('systems')" :rows="$summary->rows('os')" />
        <x-analytics::bar-list :title="$text('languages_title')" :rows="$summary->rows('locale')" />
        <x-analytics::bar-list :title="$text('by_format')" color="#00a888" :rows="$summary->rows('download_format')" />
        <x-analytics::bar-list :title="$text('by_audience')" color="#00a888" :rows="$summary->rows('download_audience')" />
    </div>
@endif
