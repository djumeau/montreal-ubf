@props([
    'filters',
    'query' => [], // Extra values, e.g. the summary month shown
])

{{-- CSV of the section shown, with the same period and filters (English or French route like the page) --}}
@php
    $route = app()->getLocale() === 'fr_CA' ? 'analytique.exporter' : 'analytics.export';
@endphp

<a href="{{ route($route, $filters->query($query)) }}"
    class="inline-flex items-center gap-2 px-3 py-1.5 bg-sky-900 hover:bg-sky-950 text-white text-sm font-medium rounded border border-white">
    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>{{ __('dashboard/analytics/index.export_csv') }}
</a>
