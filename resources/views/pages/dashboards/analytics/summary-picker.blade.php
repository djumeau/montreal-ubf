@props([
    'filters',
    'summaryMonth',  // "2026-11" shown (Monthly Summary)
    'summaryYear',   // 2026 shown (Yearly Summary)
    'closedMonths',  // Collection of "Y-m", newest first
    'years',         // Collection of years with a closed month, newest first
])

{{-- Monthly / Yearly Summary: pick a closed month or a year (applies at once), and download its figures --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $isMonthly = $filters->section === 'monthly';

    $monthOptions = $closedMonths->mapWithKeys(fn ($month) => [$month => \Carbon\Carbon::parse($month . '-01')->isoFormat('MMMM YYYY')])->all();
    $yearOptions = $years->mapWithKeys(fn ($year) => [$year => $year])->all() ?: [$summaryYear => $summaryYear];
@endphp

<form action="{{ url()->current() }}" method="GET" @change="$el.submit()"
    class="px-4 pb-2 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-x-3 items-end">

    <input type="hidden" name="section" value="{{ $filters->section }}">

    @if ($isMonthly)
        @if ($monthOptions)
            <x-inputs.select id="analytics_month" name="month" :value="$summaryMonth" :options="$monthOptions" :label="$text('month')" />
        @endif
    @else
        <x-inputs.select id="analytics_year" name="year" :value="$summaryYear" :options="$yearOptions" :label="$text('year')" />
    @endif

</form>

<div class="px-4 pb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
    <span>{{ $text('summary_hint') }}</span>

    <x-analytics::export-button :filters="$filters" :query="$isMonthly ? ['month' => $summaryMonth] : ['year' => $summaryYear]" />
</div>
