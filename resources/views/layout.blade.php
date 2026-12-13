@props([
    'bgSolid' => 'bg-gray-800',
    'bgGradient' => null,
    'textColor' => 'text-black',

    // Search engines and link previews (see the seo component)
    'title' => null,
    'description' => null,
    'image' => null,
    'ogType' => 'website',
    'noindex' => false,
    'structuredData' => null,

    // A page without light colours yet (the dashboards): always dark, without the dark / light switch
    'darkOnly' => false,
])

@php

    // Gather all backgrounds passed down via props or direct 'class=""' attributes
    $customClasses = $attributes->get('class', '');
    $combinedBg = implode(' ', array_filter([$bgSolid, $bgGradient, $customClasses]));

    // Set fallback layout background if none was passed anywhere
    $hasBgClass = preg_match('/\bbg-/', $combinedBg);
    $fallbackBg = !$hasBgClass ? 'bg-gray-100' : '';

    // Featured study (BibleStudy id) shown under the hero on mobile and desktop, headed "Our study this Sunday":
    // the Bible study of the next Sunday worship service (events of the Manage Schedule dashboard), only when that
    // service is this coming Sunday (today on a Sunday until it ends). A service without a study, or none this
    // Sunday, features nothing, rather than a later study under "this Sunday" (see the study component).
    // Home page only, where it is shown.
    $nextService = request()->routeIs('home', 'home.en')
        ? \App\Models\Event::where('category', \App\Enums\EventCategory::SUNDAY_SERVICE)
            ->upcoming()
            ->where('start_date', '<=', now()->isSunday() ? now()->endOfDay() : now()->next(\Carbon\CarbonInterface::SUNDAY)->endOfDay())
            ->orderBy('start_date')
            ->first()
        : null;

    $featuredStudyId = $nextService?->bible_study_id;

    // The featured study is held on the day of that service
    $studyDate = $nextService?->start_date;

    // Hero slides uploaded on Manage Home Page (those with both a desktop and a mobile image), newest first.
    // Home page only; without any, the hero keeps its skyline image
    $heroSlides = request()->routeIs('home', 'home.en')
        ? \App\Support\HeroImages::all()->where('complete', true)->values()
        : collect();

    // Each visit starts on a slide picked at random (the same one for the mobile and the desktop hero)
    $heroStart = $heroSlides->isNotEmpty() ? random_int(0, $heroSlides->count() - 1) : 0;

    // Home page: its first image (that slide, or the skyline without slides) is fetched as soon as the page arrives,
    // not once the CSS is ready (it is a background); each screen size fetches only its own (see preload-images)
    $heroPreload = request()->routeIs('home', 'home.en')
        ? ($heroSlides->isNotEmpty()
            ? ['mobile' => $heroSlides[$heroStart]['mobile']['url'], 'desktop' => $heroSlides[$heroStart]['desktop']['url']]
            : ['mobile' => asset('images/montreal_skyline-mobile.jpg'), 'desktop' => asset('images/montreal_skyline-desktop.jpg')])
        : null;

@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">

    {{-- Dark is the default; a visitor who chose light mode (theme-toggle component) gets it here, before anything is drawn,
         so the page never flashes dark first. try: some browsers refuse localStorage in private mode --}}
    @unless ($darkOnly)
    <script>
        try { if (localStorage.getItem('theme') === 'light') document.documentElement.dataset.theme = 'light' } catch (e) {}
    </script>
    @endunless

    <link rel="icon" type="image/svg+xml" href="{{ asset('logo_ubf_favicon.svg') }}">

    {{-- The first image the page shows, fetched early: the home page's hero here, a page banner's from the banner --}}
    @if ($heroPreload)
        <x-preload-images :mobile="$heroPreload['mobile']" :desktop="$heroPreload['desktop']" />
    @endif
    @stack('preload')

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <x-seo :title="$title" :description="$description" :image="$image" :type="$ogType" :noindex="$noindex" :structured-data="$structuredData" />

</head>

{{-- Merge classes while cleanly isolating variables to prevent style duplication conflicts --}}
<body
    {{ $attributes->merge(['class' => implode(' ', array_filter([$fallbackBg, $bgSolid, $bgGradient, $textColor, 'min-h-screen']))]) }}
>

    <x-header :themeToggle="!$darkOnly" />

    @if(request()->routeIs('home', 'home.en'))

        <!-- Mobile Hero -->
        <div class='block md:hidden'>

            <x-hero
                image="./images/montreal_skyline-mobile.jpg"
                :slides="$heroSlides->pluck('mobile.url')->all()" :start="$heroStart"
                subtitle="{{__('home/hero.subtitle')}}"
                cat_1="{{__('home/hero.cat_1')}}" cat_1_time="9h00"
                cat_2="{{__('home/hero.cat_2')}}" cat_2_time="11h00"
                social_media="{{__('home/hero.social_media')}}"
                image_2="{{ __('home/hero.image_2') }}">
                {{__('home/hero.welcome')}}
            </x-hero>

            <!-- QR Code (Bible Study site) placed under the hero on mobile. Its caption is white: in light mode it needs the navy
                 background around it (the same colour as the page in dark mode, so it doesn't show there) -->
            <div class="flex justify-center pt-6 mb-4">
                <a href="https://startbiblestudy.org/montreal-ubf" target="_blank"
                    class="theme-fixed cursor-pointer rounded-sm bg-slate-900 ring-8 ring-slate-900">
                    <img src="{{ asset(__('home/hero.image_2')) }}" alt="{{ __('home/hero.image_2_alt_text') }}" class="w-40 h-40"
                        width="160" height="160" loading="lazy">
                </a>
            </div>

            <!-- A 4px gap between each featured event and the Bible study (none added when there is no featured event) -->
            <div class="flex flex-col gap-1">

                <!-- Upcoming events ticked "Featured on Home Page" on Manage Schedule (nothing shows without any) -->
                <x-featured-on-home-page />

                <x-study
                    heading="{{ __('home/study.upcoming_sunday') }}"
                    :studyId="$featuredStudyId"
                    :date="$studyDate">
                </x-study>

            </div>

        </div>

        <!-- Desktop Hero -->
        <!-- A gap between the hero, each featured event and the Bible study (none added when there is no featured event) -->
        <div class='hidden md:flex md:flex-col md:gap-1'>

            <x-hero
                image="./images/montreal_skyline-desktop.jpg"
                :slides="$heroSlides->pluck('desktop.url')->all()" :start="$heroStart"
                subtitle="{{__('home/hero.subtitle')}}"
                cat_1="{{__('home/hero.cat_1')}}" cat_1_time="9h00"
                cat_2="{{__('home/hero.cat_2')}}" cat_2_time="11h00"
                social_media="{{__('home/hero.social_media')}}"
                image_2="{{ __('home/hero.image_2') }}">
                {{__('home/hero.welcome')}}
            </x-hero>

            <!-- Upcoming events ticked "Featured on Home Page" on Manage Schedule (nothing shows without any) -->
            <x-featured-on-home-page />

            <x-study
                :studyId="$featuredStudyId"
                :date="$studyDate"
                heading="{{ __('home/study.upcoming_sunday') }}">
            </x-study>

        </div>

    @endif

    {{-- Optional full-width banner from the top of the page, behind the fixed header (e.g. Bible Studies) --}}
    {{ $hero ?? '' }}

    <main class="container mx-auto p-4 mt-4">
        {{ $slot }}
    </main>

    <x-footer />

    {{-- theme-fixed is set here, not in the banner: any change to that file asks every visitor for their consent again --}}
    <div class="theme-fixed">
        <x-compliance-requirement />
    </div>

</body>

</html>
