@props(['report'])

{{-- Overview: the headline figures, both charts, and the top pages and documents --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $totals = $report->totals();
    $daily = $report->daily();
    $sectionLink = fn (string $section) => url()->current() . '?' . http_build_query($report->filters->query(['section' => $section]));
@endphp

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
    <x-analytics::bar-list :title="$text('top_pages')" :href="$sectionLink('pages')"
        :rows="$report->topPages(5)->map(fn ($row) => $row + ['note' => trans_choice('dashboard/analytics/index.visitors_count', $row['visitors'], ['count' => $row['visitors']])])" />

    <x-analytics::bar-list :title="$text('top_documents')" :href="$sectionLink('documents')" color="#00a888"
        :rows="$report->topDocuments(5)->map(fn ($row) => $row + ['note' => $row['study']])" />
</div>
