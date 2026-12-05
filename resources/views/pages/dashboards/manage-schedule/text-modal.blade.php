@props([
    'bag', // Errors of the last save (the "saveText" bag): the modal then reopens with what was typed
])

@php
    // One tab per language, each with the event's description and its post-event summary (rich text, see
    // the inputs.rich-text component); the tab first shown is the page's language, or the one with an error
    $languages = ['en' => 'English', 'fr' => 'Français'];
    $errorTab = collect(array_keys($languages))->first(fn ($language) => $bag->hasAny(["description_{$language}", "post_event_summary_{$language}"]));
    $firstTab = $errorTab ?? (app()->getLocale() === 'fr_CA' ? 'fr' : 'en');
@endphp

<!-- AlpineJS Modal for an event's Description and Summary, English and French (filled by openText() on the Manage
     Schedule page, which holds showTextModal and textEvent). Saved to ScheduleController::updateText -->
<div x-show="showTextModal" x-cloak @keydown.escape.window="showTextModal = false"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs transition-opacity"
    x-transition>

    <div @click.away="showTextModal = false" role="dialog" aria-modal="true" aria-labelledby="text_modal_title"
        x-data="{ tab: @js($firstTab) }"
        class="flex flex-col bg-slate-900 rounded-lg max-w-3xl w-full max-h-[90vh] overflow-hidden shadow-xl border border-slate-500">

        <!-- Title, the event, and Close -->
        <div class="shrink-0 flex items-start justify-between gap-4 px-5 py-3 bg-slate-800 rounded-t-lg">
            <div>
                <h3 id="text_modal_title" class="text-lg font-bold">{{ __('dashboard/manage-study-schedule/index.text_modal_title') }}</h3>
                <p class="text-sm text-slate-300">
                    <span x-text="textEvent.name"></span>
                    <span class="text-slate-400" x-text="'· ' + textEvent.when"></span>
                </p>
            </div>
            <button type="button" @click="showTextModal = false" aria-label="{{ __('dashboard/index.close') }}"
                class="grid place-items-center size-8 text-slate-300 hover:text-white cursor-pointer">
                <i class="fa-solid fa-xmark text-lg" aria-hidden="true"></i>
            </button>
        </div>

        <form class="flex flex-col min-h-0 text-sm" :action="textEvent.text_url" method="POST">
            @csrf
            @method('PUT')

            <!-- Lets the page reopen this modal for the same event after a failed save -->
            <input type="hidden" name="text_event_id" :value="textEvent.id">

            <div class="flex-1 min-h-0 overflow-y-auto px-5 py-4">

                <p class="mb-4 text-slate-300">
                    <i class="fa-solid fa-circle-info mr-1" aria-hidden="true"></i><em>{{ __('dashboard/manage-study-schedule/index.text_hint') }}</em>
                </p>

                <!-- Language tabs: both stay in the form (hidden, not removed), so both languages are saved -->
                <div role="tablist" class="flex gap-1 border-b border-slate-600 mb-4">
                    @foreach ($languages as $language => $languageName)
                        <button type="button" role="tab" id="text_tab_{{ $language }}" aria-controls="text_panel_{{ $language }}"
                            @click="tab = '{{ $language }}'" :aria-selected="tab === '{{ $language }}' ? 'true' : 'false'"
                            :class="tab === '{{ $language }}' ? 'bg-blue-600' : 'bg-slate-800 hover:bg-slate-700'"
                            class="px-4 py-2 -mb-px text-white font-medium border border-white rounded-t-sm cursor-pointer">
                            {{ $languageName }}
                            @if ($errorTab === $language)
                                <i class="fa-solid fa-triangle-exclamation ml-1 text-amber-300" aria-hidden="true"></i>
                            @endif
                        </button>
                    @endforeach
                </div>

                @foreach ($languages as $language => $languageName)
                    <div x-show="tab === '{{ $language }}'" role="tabpanel" id="text_panel_{{ $language }}"
                        aria-labelledby="text_tab_{{ $language }}" class="space-y-5">

                        <x-inputs.rich-text name="description_{{ $language }}" model="textEvent.description_{{ $language }}"
                            :label="__('dashboard/manage-study-schedule/index.text_description')"
                            :error="$bag->first('description_' . $language) ?: null" />

                        <x-inputs.rich-text name="post_event_summary_{{ $language }}" model="textEvent.post_event_summary_{{ $language }}"
                            :label="__('dashboard/manage-study-schedule/index.text_summary')"
                            :error="$bag->first('post_event_summary_' . $language) ?: null" />

                    </div>
                @endforeach

            </div>

            <!-- Save. No Cancel button: the X at the top, Escape or a click outside closes without saving -->
            <div class="shrink-0 flex justify-end px-5 py-4 border-t border-slate-500 bg-slate-800 rounded-b-lg">
                <button type="submit" title="{{ __('dashboard/index.save') }}" aria-label="{{ __('dashboard/index.save') }}"
                    class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-medium border border-white rounded-sm cursor-pointer">
                    <i class="fa-solid fa-floppy-disk fa-lg" aria-hidden="true"></i> {{ __('dashboard/index.save') }}
                </button>
            </div>

        </form>

    </div>

</div>
