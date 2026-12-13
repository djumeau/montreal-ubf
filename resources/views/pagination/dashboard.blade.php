{{-- Dashboard pagination: transparent bar with the standard sky-blue buttons. Usage: $paginator->links('pagination.dashboard') --}}
@php
    // Light mode (light:): navy buttons, pale blue for the current page
    $button = 'inline-flex items-center justify-center min-w-9 px-3 py-1.5 text-xs font-medium rounded outline-1 outline-btn-line';
    $link = $button . ' bg-sky-900 hover:bg-sky-950 light:bg-sky-950 light:hover:bg-sky-800 text-white hover:outline-2 focus:shadow-outline cursor-pointer';
    $current = $button . ' bg-sky-950 text-white light:bg-sky-200 light:text-sky-950 outline-2';
    $disabled = $button . ' bg-btn-off text-slate-400 outline-slate-500 cursor-not-allowed';

    // "&laquo; Précédent" -> "Précédent", for aria-labels on the arrow buttons
    $previousLabel = trim(html_entity_decode(strip_tags(__('pagination.previous'))), " «»");
    $nextLabel = trim(html_entity_decode(strip_tags(__('pagination.next'))), " «»");

    // Mobile: one compact line of at most 7 slots, e.g. "1 2 3 … 33 34 35" near either end,
    // "1 … 16 17 18 … 35" in the middle. A gap of a single page shows that page instead of "…".
    $currentPage = $paginator->currentPage();
    $lastPage = $paginator->lastPage();
    if ($lastPage <= 7) {
        $shown = range(1, $lastPage);
    } elseif ($currentPage <= 3 || $currentPage >= $lastPage - 2) {
        $shown = [1, 2, 3, $lastPage - 2, $lastPage - 1, $lastPage];
    } else {
        $shown = [1, $currentPage - 1, $currentPage, $currentPage + 1, $lastPage];
    }
    $mobilePages = [];
    $previous = 0;
    foreach ($shown as $page) {
        if ($page - $previous === 2) {
            $mobilePages[] = $page - 1;
        } elseif ($page - $previous > 2) {
            $mobilePages[] = '...';
        }
        $mobilePages[] = $page;
        $previous = $page;
    }

    // Smaller buttons on mobile so the whole line fits on narrow screens
    $mobileButton = 'inline-flex items-center justify-center min-w-6 h-7 px-1 text-xs font-medium rounded outline-1 outline-btn-line';
    $mobileLink = $mobileButton . ' bg-sky-900 hover:bg-sky-950 light:bg-sky-950 light:hover:bg-sky-800 text-white hover:outline-2 focus:shadow-outline cursor-pointer';
    $mobileCurrent = $mobileButton . ' bg-sky-950 text-white light:bg-sky-200 light:text-sky-950 outline-2';
    $mobileDisabled = $mobileButton . ' bg-btn-off text-slate-400 outline-slate-500 cursor-not-allowed';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}"
        class="flex flex-col sm:flex-row items-center justify-between gap-3">

        <p class="text-sm text-slate-300">
            {{ __('Showing') }} {{ $paginator->firstItem() }} {{ __('to') }} {{ $paginator->lastItem() }}
            {{ __('of') }} {{ $paginator->total() }} {{ __('results') }}
        </p>

        {{-- Mobile: Previous 1 2 3 … 33 34 35 Next, on one line --}}
        <div class="flex sm:hidden flex-nowrap items-center justify-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="{{ $mobileDisabled }}" aria-disabled="true" aria-label="{{ $previousLabel }}">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $mobileLink }}" aria-label="{{ $previousLabel }}">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </a>
            @endif

            @foreach ($mobilePages as $page)
                @if ($page === '...')
                    <span class="px-0.5 text-slate-400" aria-disabled="true">…</span>
                @elseif ($page == $currentPage)
                    <span class="{{ $mobileCurrent }}" aria-current="page">{{ $page }}</span>
                @else
                    <a href="{{ $paginator->url($page) }}" class="{{ $mobileLink }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $mobileLink }}" aria-label="{{ $nextLabel }}">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            @else
                <span class="{{ $mobileDisabled }}" aria-disabled="true" aria-label="{{ $nextLabel }}">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            @endif
        </div>

        {{-- Tablet and up: the full list of page links --}}
        <div class="hidden sm:flex flex-wrap items-center gap-2">
            {{-- Previous --}}
            @if ($paginator->onFirstPage())
                <span class="{{ $disabled }}" aria-disabled="true" aria-label="{{ $previousLabel }}">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}" aria-label="{{ $previousLabel }}">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </a>
            @endif

            {{-- Page numbers ("..." separators come through as strings) --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-1 text-slate-400" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="{{ $current }}" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="{{ $link }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}" aria-label="{{ $nextLabel }}">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            @else
                <span class="{{ $disabled }}" aria-disabled="true" aria-label="{{ $nextLabel }}">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            @endif
        </div>
    </nav>
@endif
