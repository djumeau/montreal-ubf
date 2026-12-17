@props([
    'view', // week | list: kept when the page reloads on the imported week
])

@php
    $text = fn (string $key) => __('dashboard/manage-study-schedule/index.' . $key);
    $buttonClass = 'inline-flex items-center justify-center gap-2 px-3 py-2 leading-tight text-white border border-white rounded-sm cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed';

    $config = [
        'url' => route('calendar-import.index'), // GET lists a week, POST adds an event
        'token' => csrf_token(),
        'view' => $view,
        'profile' => \App\Enums\Role::ELDER->value, // Until opened to others: the calendar also holds internal meetings
        'text' => ['failed' => $text('import_failed'), 'expired' => $text('import_expired')],
    ];
@endphp

<!-- AlpineJS Modal importing events of the ministry's Google Calendar (importCalendar in app.js, CalendarImportController).
     Opened by the toolbar's Import Calendar Events button (open-import); the rows come from the server once it is open -->
<div x-data="importCalendar(@js($config))" @open-import.window="show()" @keydown.escape.window="close()">
    <div x-show="open" x-cloak x-transition
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs transition-opacity">

        <div @click.outside="close()" role="dialog" aria-modal="true" aria-labelledby="import_modal_title" :aria-busy="loading || busy !== null"
            class="flex flex-col bg-slate-900 rounded-lg max-w-3xl w-full max-h-[90vh] overflow-hidden shadow-xl border border-slate-500 text-sm">

            <!-- Title and Close -->
            <div class="shrink-0 flex items-center justify-between px-5 py-3 bg-slate-800 rounded-t-lg">
                <h3 id="import_modal_title" class="text-lg font-bold">
                    <i class="fa-solid fa-calendar-plus mr-2" aria-hidden="true"></i>{{ $text('import_events') }}
                </h3>
                <button type="button" x-ref="close" @click="close()" aria-label="{{ __('dashboard/index.close') }}"
                    class="grid place-items-center size-8 text-slate-300 hover:text-white cursor-pointer">
                    <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Week (previous / name / next, Refresh), and who sees the events added -->
            <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-slate-700">
                <div class="flex items-center gap-2 max-sm:w-full">
                    <button type="button" @click="load(week.previous)" :disabled="!week || loading || busy !== null"
                        aria-label="{{ __('bible-study-schedule/index.previous') }}" class="{{ $buttonClass }} bg-slate-900 hover:bg-slate-700">
                        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                    </button>
                    <span class="flex-1 min-w-0 sm:min-w-44 text-center font-medium" x-text="week?.label ?? '…'" aria-live="polite"></span>
                    <button type="button" @click="load(week.next)" :disabled="!week || loading || busy !== null"
                        aria-label="{{ __('bible-study-schedule/index.next') }}" class="{{ $buttonClass }} bg-slate-900 hover:bg-slate-700">
                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </button>
                    <button type="button" @click="load(date, true)" :disabled="loading || busy !== null"
                        aria-label="{{ $text('import_refresh') }}" title="{{ $text('import_refresh') }}"
                        class="{{ $buttonClass }} bg-slate-900 hover:bg-slate-700">
                        <i class="fa-solid fa-arrows-rotate" :class="loading && 'fa-spin'" aria-hidden="true"></i>
                    </button>
                </div>

                <label class="flex items-center gap-2" title="{{ $text('minimum_profile_hint') }}">
                    {{ $text('import_visible_to') }}
                    <select x-model="profile" class="bg-slate-900 border border-slate-500 rounded-sm px-3 py-2 focus:outline-none focus:border-white">
                        @foreach (\App\Models\Event::MINIMUM_PROFILES as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="flex-1 min-h-40 overflow-y-auto px-5 py-4">

                <div x-show="loading" role="status" class="flex items-center justify-center gap-2 py-8">
                    <i class="fa-solid fa-arrows-rotate fa-spin" aria-hidden="true"></i>{{ $text('import_loading') }}
                </div>

                <!-- The week could not be read -->
                <div x-show="!loading && error" role="alert" class="py-8 text-center">
                    <p class="text-red-400"><i class="fa-solid fa-circle-exclamation mr-1" aria-hidden="true"></i><span x-text="error"></span></p>
                    <button type="button" @click="load(date, true)" class="{{ $buttonClass }} mt-4 bg-blue-600 hover:bg-blue-700">{{ $text('import_retry') }}</button>
                </div>

                <p x-show="!loading && !error && !rows.length" class="py-8 text-center text-slate-300">{{ $text('import_none') }}</p>

                <!-- The week's events, by day -->
                <div x-show="!loading && !error" class="space-y-5">
                    <template x-for="day in days" :key="day.name">
                        <section>
                            <h4 class="pb-1 font-bold text-slate-300 border-b border-slate-600" x-text="day.name"></h4>
                            <ul>
                                <template x-for="row in day.rows" :key="row.google_event_id">
                                    <li class="flex items-start gap-3 py-3 border-b border-slate-800">
                                        <div class="flex-1 min-w-0 sm:grid sm:grid-cols-[11rem_1fr] sm:gap-x-3">
                                            <div class="text-slate-300" x-text="row.time"></div>
                                            <div class="min-w-0">
                                                <p class="font-medium break-words" x-text="row.title"></p>
                                                <p class="text-slate-400 break-words" x-text="[row.type, row.place].filter(Boolean).join(' · ')"></p>

                                                <p x-show="row.all_day" class="mt-1 text-sky-300">
                                                    <i class="fa-regular fa-clock mr-1" aria-hidden="true"></i>{{ $text('import_set_time') }}
                                                </p>

                                                <!-- Conflict: events of the site at the same time (a warning, it can still be added) -->
                                                <p x-show="row.conflicts.length" class="mt-1 text-amber-300">
                                                    <i class="fa-solid fa-triangle-exclamation mr-1" aria-hidden="true"></i><span
                                                        x-text="(row.all_day ? @js($text('import_same_day')) : @js($text('import_same_time'))) + ' ' + row.conflicts.join(', ')"></span>
                                                </p>

                                                <p x-show="failed?.id === row.google_event_id" role="alert" class="mt-1 text-red-400" x-text="failed?.message"></p>
                                            </div>
                                        </div>

                                        <!-- Already on the site: trash can (asks first); otherwise "+" -->
                                        <div class="shrink-0 flex flex-wrap items-center justify-end gap-2 max-w-40 sm:max-w-none">
                                            <span x-show="row.added && confirming !== row.google_event_id" class="text-emerald-400">
                                                <i class="fa-solid fa-check mr-1" aria-hidden="true"></i>{{ $text('import_added') }}
                                            </span>

                                            <button type="button" x-show="!row.added" @click="add(row)" :disabled="busy !== null"
                                                :aria-label="@js($text('import_add')) + ' ' + row.title" title="{{ $text('import_add') }}"
                                                class="{{ $buttonClass }} bg-blue-600 hover:bg-blue-700">
                                                <i class="fa-solid" :class="busy === row.google_event_id ? 'fa-arrows-rotate fa-spin' : 'fa-plus'" aria-hidden="true"></i>
                                            </button>

                                            <button type="button" x-show="row.added && confirming !== row.google_event_id" @click="confirming = row.google_event_id"
                                                :disabled="busy !== null" :aria-label="@js($text('import_remove')) + ' ' + row.title" title="{{ $text('import_remove') }}"
                                                class="{{ $buttonClass }} bg-red-700 hover:bg-red-800">
                                                <i class="fa-solid" :class="busy === row.google_event_id ? 'fa-arrows-rotate fa-spin' : 'fa-trash'" aria-hidden="true"></i>
                                            </button>

                                            <div x-show="row.added && confirming === row.google_event_id" role="alert" class="flex flex-wrap items-center justify-end gap-2">
                                                <span class="text-amber-300">{{ $text('import_remove_confirm') }}</span>
                                                <button type="button" @click="confirming = null" class="{{ $buttonClass }} bg-slate-900 hover:bg-slate-700">{{ __('dashboard/index.no') }}</button>
                                                <button type="button" @click="remove(row)" class="{{ $buttonClass }} bg-red-700 hover:bg-red-800">{{ __('dashboard/index.yes') }}</button>
                                            </div>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </section>
                    </template>
                </div>
            </div>

            <!-- Closing after a change reloads the page on that week, where a click on an event edits it -->
            <div class="shrink-0 flex items-center justify-between gap-3 px-5 py-4 border-t border-slate-500 bg-slate-800 rounded-b-lg">
                <p class="text-slate-300"><i class="fa-solid fa-circle-info mr-1" aria-hidden="true"></i><em>{{ $text('import_hint') }}</em></p>
                <button type="button" @click="close()" :disabled="busy !== null" class="{{ $buttonClass }} bg-slate-900 hover:bg-slate-700">{{ __('dashboard/index.close') }}</button>
            </div>
        </div>
    </div>
</div>
