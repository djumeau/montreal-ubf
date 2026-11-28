@props([
    'label',
    'value',
    'icon',
    'hint' => null,
    'color' => '#338ced', // Matches the figure's colour in the charts
])

<div class="border border-slate-600 rounded-sm p-3">
    <div class="flex items-center gap-2 text-sm text-slate-300">
        <i class="fa-solid {{ $icon }} w-4 text-center" style="color: {{ $color }}" aria-hidden="true"></i>
        {{ $label }}
    </div>
    <div class="mt-1 text-3xl font-bold text-slate-100 tabular-nums">{{ $value }}</div>
    @if ($hint)
        <div class="mt-1 text-xs text-slate-400">{{ $hint }}</div>
    @endif
</div>
