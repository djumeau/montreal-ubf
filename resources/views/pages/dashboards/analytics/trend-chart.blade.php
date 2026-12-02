@props([
    'report',
    'kind', // "traffic" (page views and visitors) or "downloads"
])

{{-- The Overview, Pages and Documents chart: the period's figures per week or per month (AnalyticsReport::series()),
     with the Week | Month buttons in its header --}}
@php
    $text = fn (string $key) => __('dashboard/analytics/index.' . $key);
    $series = $report->series();
    $by = $report->filters->by; // "week" or "month"

    $lines = $kind === 'traffic'
        ? [
            ['name' => $text('page_views'), 'color' => '#338ced', 'values' => $series['page_views']],
            ['name' => $text('visitors'), 'color' => '#e76624', 'values' => $series['visitors']],
        ]
        : [
            ['name' => $text('downloads'), 'color' => '#00a888', 'values' => $series['downloads']],
        ];
@endphp

<x-analytics::line-chart :title="$text('chart_' . $kind . ($by === 'week' ? '_weekly' : '_monthly'))"
    :days="$series['periods']" :labels="$series['labels']" :axisTitle="$text('groupings.' . $by)" :series="$lines">
    <x-slot:actions><x-analytics::period-toggle :filters="$report->filters" /></x-slot:actions>
</x-analytics::line-chart>
