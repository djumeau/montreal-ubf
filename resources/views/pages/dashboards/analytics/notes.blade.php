{{-- What the figures mean and don't mean: shown under every section --}}
<div class="p-3 rounded-sm bg-black/30 text-xs text-slate-300">
    <h5 class="mb-2 text-sm font-bold text-slate-100">
        <i class="fa-solid fa-circle-info mr-1 text-blue-400" aria-hidden="true"></i>{{ __('dashboard/analytics/index.notes_title') }}
    </h5>

    <ul class="space-y-1.5 list-disc pl-4 marker:text-blue-400">
        <li>{{ __('dashboard/analytics/index.note_visitors') }}</li>
        <li>{{ __('dashboard/analytics/index.note_locations', ['count' => config('analytics.min_location_count')]) }}</li>
        <li>{{ __('dashboard/analytics/index.note_downloads', ['minutes' => config('analytics.dedup_minutes')]) }}</li>
        <li>{{ __('dashboard/analytics/index.note_excluded') }}</li>
    </ul>
</div>
