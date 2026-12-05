{{-- Rich text field for the dashboards (e.g. an event's description): a toolbar and an editing area that writes the
     HTML the public pages show (paragraphs, bold, italic, underline, h3 headings, lists, links; see App\Support\SafeHtml,
     which also cleans it on the server). The HTML is sent in a hidden field named $name. Pasted text comes in as
     plain text, without the styles of Word or a web page. Alpine code: richText, in resources/js/app.js.
     Usage: <x-inputs.rich-text name="description_en" :label="__('...')" :value="$event->description_en" />
     In an Alpine form whose text changes (a modal shared by several events): model="form.description_en" --}}
@props([
    'name',
    'label',
    'value' => '', // HTML shown first
    'model' => null, // Alpine expression the HTML is bound to, both ways (x-model), instead of $value
    'error' => null, // Message shown under the field (e.g. from a named error bag)
])

@php
    $id = 'rich_text_' . str_replace(['.', '[', ']'], '_', $name) . '_' . \Illuminate\Support\Str::random(4);

    // Toolbar: Alpine call, Font Awesome icon and name (title and screen readers) of each button
    $buttons = [
        ['command(\'bold\')', 'fa-bold', 'bold', 'bold'],
        ['command(\'italic\')', 'fa-italic', 'italic', 'italic'],
        ['command(\'underline\')', 'fa-underline', 'underline', 'underline'],
        ['heading()', 'fa-heading', 'heading', 'heading'],
        ['command(\'insertUnorderedList\')', 'fa-list-ul', 'bulleted_list', 'insertUnorderedList'],
        ['command(\'insertOrderedList\')', 'fa-list-ol', 'numbered_list', 'insertOrderedList'],
        ['link()', 'fa-link', 'link', null],
        ['clear()', 'fa-eraser', 'clear', null],
    ];
@endphp

<div {{ $attributes->merge(['class' => 'w-full']) }}
    x-data="richText(@js((string) $value))"
    @if ($model) x-modelable="html" x-model="{{ $model }}" @endif
    data-link-prompt="{{ __('dashboard/index.rich_text.link_prompt') }}">

    <span id="{{ $id }}_label" class="block text-sm font-medium text-slate-100 mb-1.5">{{ $label }}</span>

    <div class="border rounded-sm bg-slate-900 focus-within:border-white {{ $error ? 'border-red-500' : 'border-slate-500' }}">

        <!-- Toolbar: mousedown.prevent keeps the selection in the text while a button is clicked -->
        <div role="toolbar" aria-labelledby="{{ $id }}_label" class="flex flex-wrap gap-1 p-1.5 border-b border-slate-600">
            @foreach ($buttons as [$call, $icon, $key, $state])
                <button type="button" @mousedown.prevent @click="{{ $call }}"
                    title="{{ __('dashboard/index.rich_text.' . $key) }}" aria-label="{{ __('dashboard/index.rich_text.' . $key) }}"
                    @if ($state) :aria-pressed="active['{{ $state }}'] ? 'true' : 'false'"
                        :class="active['{{ $state }}'] ? 'bg-blue-700' : 'bg-slate-800 hover:bg-slate-700'" @endif
                    class="size-8 inline-flex items-center justify-center text-white text-xs border border-white rounded-sm cursor-pointer {{ $state ? '' : 'bg-slate-800 hover:bg-slate-700' }}">
                    <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                </button>
            @endforeach
        </div>

        <!-- Editing area: the list, heading and link styles of the event page (Tailwind resets them) -->
        <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="{{ $id }}_label"
            @input="sync()" @paste.prevent="paste($event)" @focus="ready()" @keyup="update()" @mouseup="update()"
            class="min-h-40 max-h-96 overflow-y-auto px-3 py-2 text-sm text-slate-100 leading-relaxed focus:outline-none space-y-2
                [&_ul]:list-disc [&_ol]:list-decimal [&_ul]:pl-6 [&_ol]:pl-6 [&_h3]:text-base [&_h3]:font-semibold
                [&_a]:text-sky-400 [&_a]:underline"></div>
    </div>

    <input type="hidden" name="{{ $name }}" :value="html">

    @if ($error)
        <p class="text-xs text-red-500 mt-1">{{ $error }}</p>
    @endif

</div>
