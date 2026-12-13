{{-- Dark / light mode switch of the header: a pill whose knob slides from the moon (dark, the default) to the sun (light).
     What it shows follows data-theme on the <html> tag through the dark: classes, so it is right before any JavaScript
     loads; the click is handled in resources/js/app.js.
     Usage: <x-theme-toggle /> --}}

{{-- role="switch": screen readers say "Light mode, off / on". aria-checked is kept up to date by app.js --}}
<button type="button" role="switch" aria-checked="false" data-theme-toggle
    aria-label="{{ __('header.light_mode') }}" title="{{ __('header.light_mode') }}"
    {{ $attributes->class('inline-flex shrink-0 items-center rounded-full cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 outline-white') }}>

    <!-- Track -->
    <span class="flex h-7 w-13 shrink-0 items-center rounded-full border border-white bg-sky-700 px-0.5 transition-colors duration-200 motion-reduce:transition-none dark:bg-slate-700"
        aria-hidden="true">

        <!-- Knob: on the left in dark mode, slides to the right in light mode -->
        <span class="flex size-5.5 translate-x-6 items-center justify-center rounded-full bg-white text-xs transition-transform duration-200 motion-reduce:transition-none dark:translate-x-0">
            {{-- Shown or hidden on a span: Font Awesome sets the display of its own icons, which would win over "hidden" --}}
            <span class="hidden text-slate-800 dark:block"><i class="fa-solid fa-moon"></i></span>
            <span class="text-amber-600 dark:hidden"><i class="fa-solid fa-sun"></i></span>
        </span>

    </span>

</button>
