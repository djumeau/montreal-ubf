@props(['report'])

{{-- Notes under the charts, only when they apply:
     - the first or last week / month is cut at the period's dates, so it counts fewer days;
     - finished months (summaries) can't follow the filters chosen, so they show 0;
     - the lists below only cover the days with details, not the finished months --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $filters = $report->filters;
    $series = $report->series();
    $format = fn (string $day) => \Carbon\CarbonImmutable::parse($day)->locale(app()->getLocale())->isoFormat('ll');

    $lastStart = \Carbon\CarbonImmutable::parse(end($series['periods']));
    $lastEnd = $filters->by === 'week' ? $lastStart->addDays(6) : $lastStart->endOfMonth();
    $partial = $series['periods'][0] < $filters->from->toDateString() || $lastEnd->toDateString() > $filters->to->toDateString();

    $firstDetailed = $report->earliestDay();

    $notes = array_filter([
        $partial ? $text('note_partial_' . $filters->by, ['from' => $format($filters->from->toDateString()), 'to' => $format($filters->to->toDateString())]) : null,
        $series['unfiltered'] ? $text('note_unfiltered') : null,
        $series['summarized'] > 0 ? ($firstDetailed ? $text('note_lists_from', ['date' => $format($firstDetailed)]) : $text('note_lists_none')) : null,
    ]);
@endphp

@if ($notes)
    <ul class="space-y-1 text-xs text-slate-400">
        @foreach ($notes as $note)
            <li class="flex gap-1.5"><i class="fa-solid fa-circle-info mt-0.5" aria-hidden="true"></i><span>{{ $note }}</span></li>
        @endforeach
    </ul>
@endif
