@props([
    'title',
    'rows',                 // [['label' => 'About', 'total' => 42, 'note' => '30 visitors' (optional), 'other' => true (optional)], ...]
    'color' => '#338ced',   // Page views blue; downloads aqua
    'href' => null,         // Optional "See all" link
    'empty' => null,
])

{{-- Ranked list with a thin bar per row (length = share of the largest), the figure and its share of the total in text --}}
@php
    $rows = collect($rows);
    $largest = max(1, $rows->max('total') ?? 0);
    $sum = max(1, $rows->sum('total'));
@endphp

<section {{ $attributes->merge(['class' => 'border border-slate-600 rounded-sm p-3']) }}>

    <div class="flex items-center justify-between gap-2 mb-3">
        <h4 class="font-bold text-slate-100">{{ $title }}</h4>
        @if ($href)
            <a href="{{ $href }}" class="text-xs text-sky-400 hover:text-sky-300 hover:underline">{{ __('dashboard/analytics/index.see_all') }}</a>
        @endif
    </div>

    @if ($rows->isEmpty())
        <p class="text-sm italic text-slate-400">{{ $empty ?? __('dashboard/analytics/index.empty') }}</p>
    @else
        <ol class="space-y-2.5">
            @foreach ($rows as $row)
                @php($percent = round($row['total'] / $sum * 100))
                <li title="{{ $row['label'] }}: {{ number_format($row['total']) }} ({{ __('dashboard/analytics/index.share', ['percent' => $percent]) }})">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="min-w-0 truncate {{ !empty($row['other']) ? 'italic text-slate-400' : 'text-slate-200' }}">{{ $row['label'] }}</span>
                        <span class="shrink-0 tabular-nums text-slate-100">
                            {{ number_format($row['total']) }}
                            <span class="ml-1 text-xs text-slate-400">{{ __('dashboard/analytics/index.share', ['percent' => $percent]) }}</span>
                        </span>
                    </div>
                    @if (!empty($row['note']))
                        <div class="text-xs text-slate-400">{{ $row['note'] }}</div>
                    @endif
                    <div class="mt-1 h-1.5 rounded-full bg-slate-700/60">
                        <div class="h-full rounded-full" style="width: {{ max(1, $row['total'] / $largest * 100) }}%; background: {{ !empty($row['other']) ? '#64748b' : $color }}"></div>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    {{ $slot }}

</section>
