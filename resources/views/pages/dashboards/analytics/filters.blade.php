@props([
    'filters',  // App\Support\Analytics\AnalyticsFilters
    'options',  // AnalyticsReport::filterOptions()
])

{{-- One row of filters above the figures. A select change applies at once; custom dates apply with the button --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $section = $filters->section;

    $ranges = collect(\App\Support\Analytics\AnalyticsFilters::RANGES)->mapWithKeys(fn ($range) => [$range => $text('ranges.' . $range)])->all();

    // Each section shows the filters that narrow its figures
    $showPage = in_array($section, ['overview', 'pages', 'locations', 'technology']);
    $showDocuments = in_array($section, ['overview', 'documents']);
@endphp

<form action="{{ url()->current() }}" method="GET" x-data="{ range: @js($filters->range) }"
    @change="if ($event.target.tagName === 'SELECT' && range !== 'custom') $el.submit()"
    class="px-4 pb-2 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-x-3 items-end">

    <input type="hidden" name="section" value="{{ $section }}">

    <x-inputs.select id="analytics_range" name="range" :value="$filters->range" :options="$ranges" :label="$text('period')"
        model="range" />

    <div x-show="range === 'custom'" x-cloak class="sm:col-span-2 xl:col-span-1 grid grid-cols-[1fr_1fr_auto] gap-2 mb-4 items-end">
        <label class="text-sm font-medium text-slate-100">
            <span class="block mb-1.5">{{ $text('from') }}</span>
            <input type="date" name="from" value="{{ $filters->from->toDateString() }}" max="{{ now(config('analytics.timezone'))->toDateString() }}"
                :disabled="range !== 'custom'"
                class="w-full shadow border border-slate-300 rounded py-1.5 px-2 text-sm bg-slate-900 scheme-dark">
        </label>
        <label class="text-sm font-medium text-slate-100">
            <span class="block mb-1.5">{{ $text('to') }}</span>
            <input type="date" name="to" value="{{ $filters->to->toDateString() }}" max="{{ now(config('analytics.timezone'))->toDateString() }}"
                :disabled="range !== 'custom'"
                class="w-full shadow border border-slate-300 rounded py-1.5 px-2 text-sm bg-slate-900 scheme-dark">
        </label>
        <button type="submit"
            class="px-3 py-2 bg-sky-900 hover:bg-sky-950 text-white text-sm font-medium rounded border border-white cursor-pointer">
            {{ $text('apply') }}
        </button>
    </div>

    @if ($showPage)
        <x-inputs.select id="analytics_page" name="page" :value="$filters->page"
            :options="['' => $text('all_pages')] + $options['pages']" :label="$text('page')" />
    @endif

    <x-inputs.select id="analytics_country" name="country" :value="$filters->country"
        :options="['' => $text('all_countries')] + $options['countries']" :label="$text('country')" />

    @if ($showDocuments)
        <x-inputs.select id="analytics_study" name="study" :value="$filters->study"
            :options="['' => $text('all_studies')] + $options['studies']" :label="$text('study')" />

        @if ($section === 'documents')
            <x-inputs.select id="analytics_document" name="document" :value="$filters->document"
                :options="['' => $text('all_documents')] + $options['documents']" :label="$text('document')" />
        @endif
    @endif

</form>

<div class="px-4 pb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
    <span>
        {{ $text('showing', ['from' => $filters->from->isoFormat('ll'), 'to' => $filters->to->isoFormat('ll')]) }}
    </span>

    <div class="flex flex-wrap items-center gap-4">
        @if ($filters->narrowed() || $filters->range !== 'month')
            <a href="{{ url()->current() }}?section={{ $section }}" class="text-sm text-sky-400 hover:text-sky-300 hover:underline">
                {{ $text('clear_filters') }}
            </a>
        @endif

        <x-analytics::export-button :filters="$filters" />
    </div>
</div>
