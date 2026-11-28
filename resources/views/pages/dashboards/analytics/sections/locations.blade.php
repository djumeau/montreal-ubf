@props(['report'])

{{-- Visitor locations: approximate countries, regions and cities (small places grouped as "Other") --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $countries = $report->locations('country');
@endphp

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <x-analytics::bar-list :title="$text('by_country')" :rows="$countries['rows']">
        <p class="mt-3 text-xs text-slate-400">{{ trans_choice('dashboard/analytics/index.unknown_places', $countries['unknown'], ['count' => number_format($countries['unknown'])]) }}</p>
    </x-analytics::bar-list>

    <x-analytics::bar-list :title="$text('downloads_by_country')" color="#00a888" :rows="$report->locations('country', 'downloads')['rows']" />

    <x-analytics::bar-list :title="$text('by_region')" :rows="$report->locations('region')['rows']" />

    <x-analytics::bar-list :title="$text('by_city')" :rows="$report->locations('city')['rows']" />
</div>

<!-- GeoLite2 licence: attribution -->
<p class="text-xs text-slate-400">
    {{ $text('maxmind') }} <a href="https://www.maxmind.com" target="_blank" rel="noopener" class="text-sky-400 hover:text-sky-300 hover:underline">www.maxmind.com</a>.
</p>
