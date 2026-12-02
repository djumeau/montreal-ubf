@props([
    'title',
    'days',    // ['2026-11-01', ...]
    'series',  // [['name' => 'Page views', 'color' => '#338ced', 'values' => [3, 0, 5, ...]], ...] (one y-axis: same unit)
    'labels' => null,     // Instead of the days' dates, e.g. months: ['Jan 2026', ...]
    'axisTitle' => null,  // First column of the table, "Day" by default
])

{{-- Line chart drawn on the server (inline SVG, no chart library), with a crosshair and tooltip on hover and the same
     figures as a table. Lines keep a 2px stroke however wide the chart is (vector-effect); markers are HTML so they stay round --}}
@php
    $count = count($days);
    $largest = max(1, ...array_merge(...array_map(fn ($line) => $line['values'], $series)));

    // Round top of the scale: 1, 2, 2.5 or 5 times a power of ten, with 4 gridlines when they fall on whole numbers
    $magnitude = 10 ** floor(log10($largest));
    $top = collect([1, 2, 2.5, 5, 10])->map(fn ($step) => $step * $magnitude)->first(fn ($value) => $value >= $largest);
    $top = max($top, 4);
    $ticks = fmod($top, 4) == 0 ? [0, $top / 4, $top / 2, $top * 3 / 4, $top] : [0, $top / 2, $top];

    $x = fn (int $index) => $count === 1 ? 50 : $index / ($count - 1) * 100; // Percent across
    $y = fn (int|float $value) => 100 - $value / $top * 100;                  // Percent down

    $dayLabels = $labels ?? array_map(fn ($day) => \Carbon\Carbon::parse($day)->isoFormat('ll'), $days);
    $axisLabels = array_unique([0, intdiv($count - 1, 2), $count - 1]); // First, middle and last day under the chart
@endphp

<figure x-data="{
    hover: null,
    count: {{ $count }},
    pick(event) {
        const box = event.currentTarget.getBoundingClientRect();
        const index = Math.round((event.clientX - box.left) / box.width * (this.count - 1));
        this.hover = Math.max(0, Math.min(this.count - 1, index));
    },
    x(index) { return this.count === 1 ? 50 : index / (this.count - 1) * 100; },
}" class="border border-slate-600 rounded-sm p-3">

    <figcaption class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex flex-wrap items-center gap-3">
            <h4 class="font-bold text-slate-100">{{ $title }}</h4>

            {{-- Optional buttons next to the title, e.g. <x-slot:actions><x-analytics::period-toggle ... /></x-slot:actions> --}}
            {{ $actions ?? '' }}
        </div>

        {{-- Legend from two series up; a single series is named by the title --}}
        @if (count($series) > 1)
            <ul class="flex flex-wrap gap-4 text-xs text-slate-300">
                @foreach ($series as $line)
                    <li class="flex items-center gap-1.5">
                        <span class="inline-block w-4 h-0.5 rounded-full" style="background: {{ $line['color'] }}"></span>
                        {{ $line['name'] }}
                    </li>
                @endforeach
            </ul>
        @endif
    </figcaption>

    <div class="flex gap-2">

        <!-- Y axis: values of the gridlines -->
        <div class="relative w-8 h-48 shrink-0 text-right text-xs text-slate-400 tabular-nums" aria-hidden="true">
            @foreach ($ticks as $tick)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y($tick) }}%">{{ number_format($tick, fmod($tick, 1) ? 1 : 0) }}</span>
            @endforeach
        </div>

        <!-- Plot: hovering anywhere picks the nearest day -->
        <div class="relative flex-1 h-48" @mousemove="pick($event)" @mouseleave="hover = null">

            <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible" aria-hidden="true">
                @foreach ($ticks as $tick)
                    <line x1="0" x2="100" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}" vector-effect="non-scaling-stroke"
                        stroke="{{ $tick == 0 ? '#64748b' : '#334155' }}" stroke-width="1" />
                @endforeach

                @foreach ($series as $line)
                    <polyline fill="none" stroke="{{ $line['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"
                        vector-effect="non-scaling-stroke"
                        points="{{ collect($line['values'])->map(fn ($value, $index) => $x($index) . ',' . $y($value))->implode(' ') }}" />
                @endforeach
            </svg>

            {{-- A single day has no line: its points are shown --}}
            @if ($count === 1)
                @foreach ($series as $line)
                    <span class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-slate-900"
                        style="left: 50%; top: {{ $y($line['values'][0]) }}%; background: {{ $line['color'] }}"></span>
                @endforeach
            @endif

            <!-- Hover: crosshair, a marker on each line, and the day's figures -->
            <div x-show="hover !== null" x-cloak class="absolute inset-y-0 w-px bg-slate-400 pointer-events-none" :style="`left: ${x(hover)}%`"></div>

            @foreach ($series as $index => $line)
                <span x-show="hover !== null" x-cloak
                    class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-slate-900 pointer-events-none"
                    :style="`background: {{ $line['color'] }}; left: ${x(hover)}%; top: ${100 - @js($line['values'])[hover] / {{ $top }} * 100}%`"></span>
            @endforeach

            <div x-show="hover !== null" x-cloak
                class="absolute top-0 z-10 min-w-36 px-2 py-1.5 rounded-sm border border-slate-600 bg-slate-950 text-xs shadow-lg pointer-events-none"
                :style="`left: ${x(hover)}%; transform: translateX(${x(hover) > 65 ? 'calc(-100% - 8px)' : '8px'})`">
                <div class="mb-1 font-bold text-slate-100" x-text="@js($dayLabels)[hover]"></div>
                @foreach ($series as $line)
                    <div class="flex items-center justify-between gap-3 text-slate-300">
                        <span class="flex items-center gap-1.5">
                            <span class="inline-block size-2 rounded-full" style="background: {{ $line['color'] }}"></span>{{ $line['name'] }}
                        </span>
                        <span class="font-bold text-slate-100 tabular-nums" x-text="@js($line['values'])[hover]"></span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- X axis: first, middle and last day -->
    <div class="relative h-5 ml-10 mt-1 text-xs text-slate-400" aria-hidden="true">
        @foreach ($axisLabels as $index)
            <span class="absolute whitespace-nowrap {{ $count === 1 ? '-translate-x-1/2' : ($index === 0 ? '' : ($index === $count - 1 ? '-translate-x-full' : '-translate-x-1/2')) }}"
                style="left: {{ $x($index) }}%">{{ $dayLabels[$index] }}</span>
        @endforeach
    </div>

    <!-- The same figures as a table (screen readers, exact values) -->
    <details class="mt-2 text-xs text-slate-300">
        <summary class="cursor-pointer text-sky-400 hover:text-sky-300">{{ __('dashboard/analytics/index.show_table') }}</summary>

        <div class="mt-2 max-h-64 overflow-y-auto">
            <table class="w-full text-left tabular-nums">
                <thead class="sticky top-0 bg-slate-900 text-slate-100">
                    <tr>
                        <th class="py-1 pr-3 font-bold">{{ $axisTitle ?? __('dashboard/analytics/index.day') }}</th>
                        @foreach ($series as $line)
                            <th class="py-1 pr-3 font-bold text-right">{{ $line['name'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($days as $index => $day)
                        <tr class="border-t border-slate-700">
                            <td class="py-1 pr-3">{{ $dayLabels[$index] }}</td>
                            @foreach ($series as $line)
                                <td class="py-1 pr-3 text-right">{{ number_format($line['values'][$index]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>

</figure>
