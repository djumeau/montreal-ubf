@props(['report'])

{{-- Documents: downloads over time, the most downloaded files and studies, and who downloads what --}}
@php
    $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);
    $daily = $report->daily();
    $documents = $report->topDocuments(20);
@endphp

<x-analytics::line-chart :title="$text('chart_downloads')" :days="$daily['days']" :series="[
    ['name' => $text('downloads'), 'color' => '#00a888', 'values' => $daily['downloads']],
]" />

<!-- Most downloaded documents: a table, since each file has several facts -->
<section class="border border-slate-600 rounded-sm p-3">
    <h4 class="mb-3 font-bold text-slate-100">{{ $text('top_documents') }}</h4>

    @if ($documents->isEmpty())
        <p class="text-sm italic text-slate-400">{{ $text('empty') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-slate-300">
                    <tr class="border-b border-slate-600">
                        <th class="py-2 pr-3 font-bold">{{ $text('column_document') }}</th>
                        <th class="py-2 pr-3 font-bold">{{ $text('column_study') }}</th>
                        <th class="py-2 pr-3 font-bold">{{ $text('column_type') }}</th>
                        <th class="py-2 pr-3 font-bold">{{ $text('column_language') }}</th>
                        <th class="py-2 pr-3 font-bold">{{ $text('column_format') }}</th>
                        <th class="py-2 pr-3 font-bold text-right">{{ $text('column_downloads') }}</th>
                        <th class="py-2 font-bold text-right">{{ $text('column_visitors') }}</th>
                    </tr>
                </thead>
                <tbody class="text-slate-200">
                    @foreach ($documents as $document)
                        <tr class="border-b border-slate-700">
                            <td class="py-2 pr-3 break-all">
                                {{ $document['label'] }}
                                @if ($document['deleted'])
                                    <span class="text-xs italic text-slate-400">{{ $text('deleted') }}</span>
                                @endif
                            </td>
                            <td class="py-2 pr-3">{{ $document['study'] }}</td>
                            <td class="py-2 pr-3 whitespace-nowrap">{{ $document['type'] }}</td>
                            <td class="py-2 pr-3 whitespace-nowrap">{{ $document['locale'] }}</td>
                            <td class="py-2 pr-3">{{ $document['format'] }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums font-bold text-slate-100">{{ number_format($document['total']) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ number_format($document['visitors']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<x-analytics::bar-list :title="$text('top_studies')" color="#00a888"
    :rows="$report->topStudies()->map(fn ($row) => $row + ['note' => trans_choice('dashboard/analytics/index.visitors_count', $row['visitors'], ['count' => $row['visitors']])])" />

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <x-analytics::bar-list :title="$text('by_format')" color="#00a888" :rows="$report->downloadBreakdown('format')" />
    <x-analytics::bar-list :title="$text('by_type')" color="#00a888" :rows="$report->downloadBreakdown('type')" />
    <x-analytics::bar-list :title="$text('by_language')" color="#00a888" :rows="$report->downloadBreakdown('locale')" />
    <x-analytics::bar-list :title="$text('by_audience')" color="#00a888" :rows="$report->downloadBreakdown('audience')" />
</div>
