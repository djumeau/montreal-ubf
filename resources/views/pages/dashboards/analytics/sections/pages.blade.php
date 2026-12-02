@props(['report'])

{{-- Pages: views over time, the most viewed pages, where visitors came from, and the language shown --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $referrers = $report->referrers();
@endphp

<x-analytics::trend-chart :report="$report" kind="traffic" />
<x-analytics::trend-notes :report="$report" />

<x-analytics::bar-list :title="$text('top_pages')"
    :rows="$report->topPages(15)->map(fn ($row) => $row + ['note' => trans_choice('dashboard/analytics/index.visitors_count', $row['visitors'], ['count' => $row['visitors']])])" />

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <x-analytics::bar-list :title="$text('referrers')" :rows="$referrers['sites']">
        <p class="mt-3 text-xs text-slate-400">{{ $text('direct', ['count' => number_format($referrers['direct'])]) }}</p>
    </x-analytics::bar-list>

    <x-analytics::bar-list :title="$text('languages_title')" :rows="$report->languages()" />
</div>
