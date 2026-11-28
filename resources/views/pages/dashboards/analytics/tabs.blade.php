@props(['filters'])

{{-- Sections of the Analytics page; switching keeps the period and filters --}}
<nav class="px-4 pb-4 flex flex-wrap gap-2" aria-label="{{ __('dashboard/analytics/index.title') }}">
    @foreach (\App\Support\Analytics\AnalyticsFilters::SECTIONS as $section)
        @php($active = $filters->section === $section)
        <a href="{{ url()->current() . '?' . http_build_query($filters->query(['section' => $section])) }}"
            @if ($active) aria-current="page" @endif
            @class([
                'px-3 py-1.5 rounded border border-white text-sm font-medium transition-colors',
                'bg-slate-100 text-slate-900 cursor-default' => $active,
                'bg-sky-900 hover:bg-sky-950 text-white' => !$active,
            ])>
            {{ __('dashboard/analytics/index.sections.' . $section) }}
        </a>
    @endforeach
</nav>
