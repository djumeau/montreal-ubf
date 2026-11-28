@props(['report'])

{{-- Devices & browsers: families only, from page views --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
@endphp

<p class="text-sm text-slate-300">{{ $text('technology_hint') }}</p>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <x-analytics::bar-list :title="$text('devices_title')" :rows="$report->technology('device_type')" />
    <x-analytics::bar-list :title="$text('browsers')" :rows="$report->technology('browser')" />
    <x-analytics::bar-list :title="$text('systems')" :rows="$report->technology('os')" />
</div>
