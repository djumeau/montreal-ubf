@props(['filters'])

{{-- Week | Month buttons in a chart's header: the charts add the days up per week (Sunday to Saturday) or per month.
     Links like the section tabs, so the choice stays in the address and the other filters are kept --}}
<div class="flex gap-1" role="group" aria-label="{{ __('dashboard/analytics/index.group_by') }}">
    @foreach (\App\Support\Analytics\AnalyticsFilters::GROUPINGS as $grouping)
        @php($active = $filters->by === $grouping)
        <a href="{{ url()->current() . '?' . http_build_query($filters->query(['by' => $grouping === 'week' ? null : $grouping])) }}"
            @if ($active) aria-current="true" @endif
            @class([
                'px-2.5 py-1 rounded border border-white text-xs font-medium transition-colors',
                'bg-slate-100 text-slate-900 cursor-default' => $active,
                'bg-sky-900 hover:bg-sky-950 text-white' => !$active,
            ])>
            {{ __('dashboard/analytics/index.groupings.' . $grouping) }}
        </a>
    @endforeach
</div>
