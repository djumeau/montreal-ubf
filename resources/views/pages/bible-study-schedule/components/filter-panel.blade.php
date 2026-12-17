@props([
    'view', // week | list
    'start', // Sunday of the week shown (Carbon)
    'previous', // Sunday of the previous / next week (Carbon)
    'next',
    'rangeLabel', // e.g. "27 sept. – 3 oct. 2026"
    'overlap' => true, // Pull up over the page banner; false where there is none (Manage Schedule dashboard)
    'manage' => false, // Manage Schedule dashboard: "Reset" instead of "Today", and the date button opens the week modal
    'type' => null, // studies | events: shows the "Bible Studies" / "Events and Conferences" radio buttons; null = none (Manage Schedule shows everything)
])

@php
    // Toolbar links keep the current view and type (left out of the URL when it is the default); "Today" / "Reset" drops the date
    $pageUrl = request()->url();
    $typeQuery = $type && $type !== 'studies' ? ['type' => $type] : [];
    $linkTo = fn (array $query) => $pageUrl . '?' . http_build_query($query + $typeQuery);
    $buttonClass = 'inline-flex items-center justify-center gap-2 px-3 py-2 leading-tight border border-slate-500 bg-slate-900 hover:bg-slate-700 text-sm rounded-sm';
@endphp

<!-- Filter Panel: overlaps the bottom of the banner (pulled up past <main>'s top margin and padding) -->
<div {{ $attributes->merge(['class' => ($overlap ? '-mt-20 mx-2 md:mx-6 ' : '') . 'relative z-10 bg-slate-800 border border-slate-700 rounded-sm shadow-xl p-4
    flex flex-col md:flex-row md:items-center md:justify-between gap-3']) }}>

    <div class="space-y-3">

    <!-- Period: previous / date (opens a date picker, or the week modal on Manage Schedule) / next,
         then Today (Reset on Manage Schedule); previous / next are hidden on phones -->
    <div class="flex items-center gap-2">
        <a href="{{ $linkTo(['view' => $view, 'date' => $previous->toDateString()]) }}" class="{{ $buttonClass }} max-md:hidden"
            aria-label="{{ __('bible-study-schedule/index.previous') }}">
            <i class="fa-solid fa-chevron-left"></i>
        </a>

        @if ($manage)
            <!-- Week modal: a month at a time, one row per week (Sunday to Saturday); picking a row reloads the page on that week -->
            <div class="relative flex-1 md:flex-none" x-data="{
                open: false,
                current: @js($start->toDateString()), // Sunday of the week shown
                month: null, // First day of the month shown in the modal
                locale: @js(str_replace('_', '-', app()->getLocale())),
                iso(date) {
                    return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
                },
                show() {
                    const [year, month] = this.current.split('-').map(Number);
                    this.month = new Date(year, month - 1, 1);
                    this.open = true;
                },
                move(months) {
                    this.month = new Date(this.month.getFullYear(), this.month.getMonth() + months, 1);
                },
                get monthLabel() {
                    return this.month ? new Intl.DateTimeFormat(this.locale, { month: 'long', year: 'numeric' }).format(this.month) : '';
                },
                // Sunday to Saturday short names, from a week known to start on a Sunday (February 1, 2026)
                get weekdays() {
                    return [...Array(7).keys()].map(day => new Intl.DateTimeFormat(this.locale, { weekday: 'short' }).format(new Date(2026, 1, 1 + day)));
                },
                // Weeks touching the month: [{ start: 'YYYY-MM-DD', label, days: [{ day, inMonth, today }] }]
                get weeks() {
                    if (!this.month) return [];
                    const weeks = [];
                    const today = this.iso(new Date());
                    const cursor = new Date(this.month.getFullYear(), this.month.getMonth(), 1 - this.month.getDay());
                    const nextMonth = new Date(this.month.getFullYear(), this.month.getMonth() + 1, 1);
                    while (cursor < nextMonth) {
                        const start = new Date(cursor);
                        const days = [];
                        for (let day = 0; day < 7; day++) {
                            days.push({ day: cursor.getDate(), inMonth: cursor.getMonth() === this.month.getMonth(), today: this.iso(cursor) === today });
                            cursor.setDate(cursor.getDate() + 1);
                        }
                        weeks.push({
                            start: this.iso(start),
                            label: new Intl.DateTimeFormat(this.locale, { dateStyle: 'long' }).format(start),
                            days,
                        });
                    }
                    return weeks;
                },
                weekUrl(start) {
                    return @js($pageUrl) + '?view=' + @js($view) + '&date=' + start;
                },
            }">
                <button type="button" @click="show()" class="{{ $buttonClass }} w-full md:min-w-56 cursor-pointer"
                    aria-haspopup="dialog" aria-label="{{ __('bible-study-schedule/index.select_week') }}">
                    <i class="fa-regular fa-calendar"></i>
                    <span class="whitespace-nowrap">{{ $rangeLabel }}</span>
                </button>

                <!-- Teleported to <body> so it sits above the week grid's blocks -->
                <template x-teleport="body">
                    <div x-show="open" x-cloak @keydown.escape.window="open = false" x-transition
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs text-ink">

                        <div @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="week_modal_title"
                            class="bg-slate-900 rounded-lg max-w-sm w-full shadow-xl border border-slate-500">

                            <!-- Title and Close -->
                            <div class="flex items-center justify-between px-5 py-3 bg-slate-800 rounded-t-lg">
                                <h3 id="week_modal_title" class="text-lg font-bold">{{ __('bible-study-schedule/index.select_week') }}</h3>
                                <button type="button" @click="open = false" aria-label="{{ __('bible-study-schedule/index.close') }}"
                                    class="grid place-items-center size-8 text-slate-300 hover:text-ink cursor-pointer">
                                    <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div class="p-5 text-sm">
                                <!-- Month: previous / name / next -->
                                <div class="flex items-center justify-between mb-3">
                                    <button type="button" @click="move(-1)" class="{{ $buttonClass }} cursor-pointer"
                                        aria-label="{{ __('bible-study-schedule/index.previous_month') }}">
                                        <i class="fa-solid fa-chevron-left"></i>
                                    </button>
                                    <span class="text-base font-medium first-letter:uppercase" x-text="monthLabel" aria-live="polite"></span>
                                    <button type="button" @click="move(1)" class="{{ $buttonClass }} cursor-pointer"
                                        aria-label="{{ __('bible-study-schedule/index.next_month') }}">
                                        <i class="fa-solid fa-chevron-right"></i>
                                    </button>
                                </div>

                                <!-- Weekday names, then one link per week; the week shown is blue, today has a ring -->
                                <div class="grid grid-cols-7 text-center text-xs text-slate-400 mb-1" aria-hidden="true">
                                    <template x-for="weekday in weekdays" :key="weekday">
                                        <span class="py-1 first-letter:uppercase" x-text="weekday.replace('.', '')"></span>
                                    </template>
                                </div>

                                <div class="space-y-1">
                                    <template x-for="week in weeks" :key="week.start">
                                        <a :href="weekUrl(week.start)" :aria-current="week.start === current ? 'true' : null"
                                            :aria-label="@js(__('bible-study-schedule/index.week_of')) + ' ' + week.label"
                                            class="grid grid-cols-7 text-center rounded-sm border"
                                            :class="week.start === current ? 'bg-blue-600 border-blue-600 text-white' : 'border-slate-700 hover:bg-slate-700 hover:border-slate-500'">
                                            <template x-for="(day, index) in week.days" :key="index">
                                                <span class="py-2 rounded-sm" x-text="day.day"
                                                    :class="{ 'text-slate-500': !day.inMonth && week.start !== current, 'ring-1 ring-inset ring-ink font-bold': day.today }"></span>
                                            </template>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        @else
            <!-- GET form: picking a date reloads the page on the period holding it -->
            <form action="{{ $pageUrl }}" method="GET" x-data class="relative flex-1 md:flex-none">
                <input type="hidden" name="view" value="{{ $view }}">
                @if ($typeQuery)
                    <input type="hidden" name="type" value="{{ $type }}">
                @endif
                <input type="date" name="date" x-ref="picker" value="{{ $start->toDateString() }}"
                    @change="$el.form.submit()" class="absolute inset-0 opacity-0 pointer-events-none" tabindex="-1">

                <button type="button" @click="$refs.picker.showPicker()" class="{{ $buttonClass }} w-full md:min-w-56"
                    aria-label="{{ __('bible-study-schedule/index.pick_date') }}">
                    <i class="fa-regular fa-calendar"></i>
                    <span class="whitespace-nowrap">{{ $rangeLabel }}</span>
                </button>
            </form>
        @endif

        <a href="{{ $linkTo(['view' => $view, 'date' => $next->toDateString()]) }}" class="{{ $buttonClass }} max-md:hidden"
            aria-label="{{ __('bible-study-schedule/index.next') }}">
            <i class="fa-solid fa-chevron-right"></i>
        </a>

        <!-- Back to the current week: icon only, named for screen readers and on hover -->
        <a href="{{ $linkTo(['view' => $view]) }}" class="{{ $buttonClass }} ml-2"
            aria-label="{{ __('bible-study-schedule/index.' . ($manage ? 'reset' : 'today')) }}"
            title="{{ __('bible-study-schedule/index.' . ($manage ? 'reset' : 'today')) }}">
            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
        </a>

        @if ($manage)
            <!-- Copy the recurring events of the week shown to the following week, then shows that week.
                 The button opens a modal asking first; its "Copy" button submits this form -->
            <form id="copy_week_form" action="{{ route('schedule.copy-week', ['view' => $view, 'date' => $start->toDateString()]) }}"
                method="POST" x-data="{ open: false }">
                @csrf

                <button type="button" @click="open = true" class="{{ $buttonClass }} cursor-pointer" aria-haspopup="dialog"
                    aria-label="{{ __('dashboard/manage-study-schedule/index.copy_week') }}" title="{{ __('dashboard/manage-study-schedule/index.copy_week') }}">
                    <i class="fa-solid fa-copy" aria-hidden="true"></i>
                </button>

                <!-- Teleported to <body> so it sits above the week grid's blocks -->
                <template x-teleport="body">
                    <div x-show="open" x-cloak @keydown.escape.window="open = false" x-transition
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs text-ink">

                        <div @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="copy_week_modal_title"
                            class="bg-slate-900 rounded-lg max-w-md w-full shadow-xl border border-slate-500">

                            <!-- Title and Close -->
                            <div class="flex items-center justify-between px-5 py-3 bg-slate-800 rounded-t-lg">
                                <h3 id="copy_week_modal_title" class="text-lg font-bold">
                                    <i class="fa-solid fa-copy mr-2" aria-hidden="true"></i>{{ __('dashboard/manage-study-schedule/index.copy_week_title') }}
                                </h3>
                                <button type="button" @click="open = false" aria-label="{{ __('bible-study-schedule/index.close') }}"
                                    class="grid place-items-center size-8 text-slate-300 hover:text-ink cursor-pointer">
                                    <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
                                </button>
                            </div>

                            <div class="p-5">
                                <p class="mb-2">{{ __('dashboard/manage-study-schedule/index.copy_week_confirm') }}</p>
                                <p class="mb-5 text-sm text-slate-300">{{ $rangeLabel }}</p>

                                <div class="flex justify-end gap-3">
                                    <button type="button" @click="open = false"
                                        class="px-6 py-2 bg-slate-900 hover:bg-slate-700 text-ink font-medium border border-btn-line rounded-sm cursor-pointer">
                                        {{ __('dashboard/index.cancel') }}
                                    </button>

                                    <!-- Outside the form once teleported, so it names the form it submits -->
                                    <button type="submit" form="copy_week_form"
                                        class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium border border-btn-line rounded-sm cursor-pointer">
                                        {{ __('dashboard/manage-study-schedule/index.copy_week_button') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </form>

            <!-- Opens the Import Calendar Events modal of the page (manage-schedule::import-modal); icon only on phones -->
            <button type="button" x-data @click="$dispatch('open-import')" class="{{ $buttonClass }} border-white! cursor-pointer" aria-haspopup="dialog"
                aria-label="{{ __('dashboard/manage-study-schedule/index.import_events') }}" title="{{ __('dashboard/manage-study-schedule/index.import_events') }}">
                <i class="fa-solid fa-calendar-plus" aria-hidden="true"></i>
                <span class="max-lg:hidden">{{ __('dashboard/manage-study-schedule/index.import_events') }}</span>
            </button>
        @endif
    </div>

    @if ($type)
        <!-- Type: Bible Studies (default) / Events and Conferences. GET form: picking one reloads the page, keeping the view and the week -->
        <form action="{{ $pageUrl }}" method="GET" x-data @change="$el.submit()">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="hidden" name="date" value="{{ $start->toDateString() }}">

            <fieldset class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                <legend class="sr-only">{{ __('bible-study-schedule/index.type_label') }}</legend>
                @foreach (['events', 'studies'] as $option)
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="type" value="{{ $option }}" @checked($type === $option)
                            class="size-4 accent-blue-600 cursor-pointer">
                        {{ __('bible-study-schedule/index.type_' . $option) }}
                    </label>
                @endforeach
            </fieldset>
        </form>
    @endif

    </div>

    <!-- View: Week / List, keeping the date; hidden on phones, which always get the day list -->
    <div class="hidden md:flex border border-slate-500 rounded-sm overflow-hidden">
        @foreach (['week', 'list'] as $option)
            <a href="{{ $linkTo(['view' => $option, 'date' => $start->toDateString()]) }}"
                @if ($view === $option) aria-current="page" @endif
                class="px-4 py-2 leading-tight text-sm {{ $view === $option ? 'bg-blue-600 text-white' : 'bg-slate-900 text-slate-200 hover:bg-slate-700' }} {{ $loop->first ? '' : 'border-l border-slate-500' }}">
                {{ __('bible-study-schedule/index.view_' . $option) }}
            </a>
        @endforeach
    </div>
</div>
