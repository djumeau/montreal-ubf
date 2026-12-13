@props([
    'themeToggle' => true, // The dark / light switch; false on the pages that are always dark
])

@php
    use Illuminate\Support\Str;

    $locale = app()->getLocale();
    $isFrench = ($locale === 'fr_CA');
    $newLocale = ($locale === 'en_CA' ? 'fr_CA' : 'en_CA');

    // Language switch: straight to the same page's address in the other language (/apropos <-> /about, with the same
    // event and search), which sets the language; pages with one address only change the language cookie.
    // Except to the French home page: "/" sends a visitor whose cookie still says English on to "/en" (SetLocale),
    // so that switch goes through the language route, which saves French first and then goes to "/"
    $switchesToFrenchHome = \App\Support\LocalizedRoutes::nameIn(request()->route()?->getName(), $newLocale) === 'home';

    $switchUrl = $switchesToFrenchHome
        ? route('locale', $newLocale)
        : (\App\Support\LocalizedRoutes::url(request()->route(), $newLocale, request()->query()) ?? route('locale', $newLocale));

    $logoFilePath = 'images/icons/logo_ubf_white.svg';

    $homeActive = request()->routeIs('home', 'home.en');
    $aboutActive = request()->routeIs('about') || request()->routeIs('apropos');
    $eventsActive = request()->routeIs('events', 'evenements'); // List page only, so the link stays clickable on event details pages
    $bibleStudiesActive = request()->routeIs('bible-studies', 'etudes-bibliques');
    $scheduleActive = request()->routeIs('bible-study-schedule', 'horaire-etudes-bibliques');
    $givingActive =request()->routeIs('giving') || request()->routeIs('donner');
    $privacyActive = request()->routeIs('confidentiality') || request()->routeIs('confidentialite');
    $contactActive = request()->routeIs('contact', 'nous-joindre');

    if ($locale === 'fr_CA') {
        $logoFilePath = 'images/icons/logo_cbu_white.svg';
    }

@endphp

<header
    id="main-header"
    class="theme-fixed bg-slate-900/95 fixed top-0 left-0 w-full z-50 text-white p-4">

    <div class="container mx-auto flex justify-between items-center gap-4">

        <div>

            <!-- Row 1: Logo and Site Name -->
            <div id="row 1" class="flex items-center">
                @if (request()->routeIs('home', 'home.en'))
                    <div class="mt-2 mb-0 inline-flex items-center">
                        <img src="{{ asset( $logoFilePath ) }}" style="width: 80px; height: 60px;" width="80" height="60"
                        alt="{{__('header.logo_alt')}}" />
                        <h1 class="text-xl md:text-lg lg:text-2xl font-bold whitespace-nowrap">{{__('header.name')}}</h1>
                    </div>
                @else
                    <a href="{{ route(__('nav.home.name')) }}" class="inline-flex items-center">
                        <img src="{{ asset( $logoFilePath ) }}" style="width: 80px; height: 60px;" width="80" height="60"
                        alt="{{__('header.logo_alt')}}" />
                        <h1 class="text-xl md:text-lg lg:text-2xl font-bold whitespace-nowrap">{{__('header.name')}}</h1>
                    </a>
                @endif
            </div>

            <!-- Row 2: Welcome Message -->
            <div id="row 2">

                @auth
                    @if($homeActive)
                            <i class="ml-3 fa fa-user p-0 mr-1"></i><span class="italic">{{ __('home/index.hello') }}, <a href="{{ route(__('nav.dashboard.name')) }}" id="msg" class="text-blue-300 hover:text-blue-500 underline">{{ Auth::User()->name }}</a>{{ $isFrench ? ' !' : '!' }}</span>
                    @endif
                @endauth

                 @if (session('success'))
                        <span class="p-3 italic text-emerald-600 text-sm">
                            {{ session('success') }}
                        </span>
                @endif

            </div>

        </div>

        <!-- Desktop Menu. fa-width-auto on its icons: without the empty space Font Awesome leaves around them, so the gaps between items look equal -->
        <nav class="hidden md:flex items-center space-x-3 text-sm lg:space-x-4 lg:text-base">

            <div class="relative inline-flex items-center" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">

                <button type="button" @click="open = !open"
                    class="inline-flex items-center text-white">
                    <i class="fa-solid fa-caret-right fa-width-auto mr-1.5 transition-transform duration-200" :class="{ 'rotate-90': open }"></i>
                    <span class="hover:underline">{{ __('nav.info.title') }}</span>
                </button>

                <!-- Each item of the dropdowns has a thin cross as its bullet (icon="cross", drawn in nav-link) -->
                <div x-show="open" x-transition x-cloak
                    class="absolute left-0 top-full mt-2 min-w-40 bg-slate-800 border border-white rounded shadow-lg py-1 z-50">

                    <div class="px-4 py-1">
                        <x-nav-link icon="cross" url="{{ __('nav.about_us.url') }}" :active="$aboutActive">{{__('nav.about_us.title')}}</x-nav-link>
                    </div>

                    <div class="px-4 py-1">
                        <x-nav-link icon="cross" url="{{ __('nav.events.url') }}" :active="$eventsActive" >{{__('nav.events.title')}}</x-nav-link>
                    </div>

                    <div class="px-4 py-1">
                        <x-nav-link icon="cross" url="{{ __('nav.confidentiality.url') }}" :active="$privacyActive">{{__('nav.confidentiality.title')}}</x-nav-link>
                    </div>

                </div>

            </div>

            <!-- Resources: same dropdown as Info -->
            <div class="relative inline-flex items-center" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">

                <button type="button" @click="open = !open"
                    class="inline-flex items-center text-white">
                    <i class="fa-solid fa-caret-right fa-width-auto mr-1.5 transition-transform duration-200" :class="{ 'rotate-90': open }"></i>
                    <span class="hover:underline">{{ __('nav.resources.title') }}</span>
                </button>

                <div x-show="open" x-transition x-cloak
                    class="absolute left-0 top-full mt-2 min-w-40 bg-slate-800 border border-white rounded shadow-lg py-1 z-50">

                    <div class="px-4 py-1 whitespace-nowrap">
                        <x-nav-link icon="cross" url="{{ __('nav.bible_studies.url') }}" :active="$bibleStudiesActive">{{__('nav.bible_studies.title')}}</x-nav-link>
                    </div>

                    <div class="px-4 py-1 whitespace-nowrap">
                        <x-nav-link icon="cross" url="{{ __('nav.study_schedule.url') }}" :active="$scheduleActive">{{__('nav.study_schedule.title')}}</x-nav-link>
                    </div>

                </div>

            </div>

            <x-nav-link url="{{ __('nav.giving.url') }}" :active="$givingActive" >{{__('nav.giving.title')}}</x-nav-link>

            <x-nav-link url="{{ __('nav.contact.url') }}" :active="$contactActive" >{{__('nav.contact.title')}}</x-nav-link>

            @if ($themeToggle)
                <x-theme-toggle />
            @endif

            <x-nav-link :url="$switchUrl" icon="globe">
                {{Str::upper(Str::before($newLocale, '_'))}}
            </x-nav-link>

            @auth

                <!-- Profile picture chosen on the dashboard's Profile page (default avatar until then); links to the dashboard -->
                <a href="{{ route(__('nav.dashboard.name')) }}" title="{{ Auth::user()->name }}" class="shrink-0">
                    <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}"
                        class="size-9 rounded-full object-cover border border-white hover:outline-2 outline-white">
                </a>

                <x-logout-button />

            @else

                <x-login-button />

            @endauth

        </nav>

        <button id="hamburger" type="button" class="text-white md:hidden flex items-center"
            aria-label="{{ __('header.menu') }}" aria-controls="mobile-menu" aria-expanded="false">
            <i class="fa fa-bars text-2xl" aria-hidden="true"></i>
        </button>

    </div>

    <!-- Mobile Menu -->
    <nav id="mobile-menu" class="hidden md:hidden text-white space-y-0.5">

        <div class="px-3 pt-2 pb-1 text-gray-300 font-semibold tracking-wide">{{ __('nav.info.title') }}</div>

        <div class="pl-6">
            <x-nav-link icon="cross" url="{{ __('nav.about_us.url') }}" :active="$aboutActive" :isMobile='true'>{{__('nav.about_us.title')}}</x-nav-link>
        </div>

        <div class="pl-6">
            <x-nav-link icon="cross" url="{{ __('nav.events.url') }}" :active="$eventsActive" :isMobile='true'>{{__('nav.events.title')}}</x-nav-link>
        </div>

        <div class="pl-6">
            <x-nav-link icon="cross" url="{{ __('nav.confidentiality.url') }}" :active="$privacyActive" :isMobile='true'>{{__('nav.confidentiality.title')}}</x-nav-link>
        </div>

        <div class="px-3 pt-2 pb-1 text-gray-300 font-semibold tracking-wide">{{ __('nav.resources.title') }}</div>

        <div class="pl-6">
            <x-nav-link icon="cross" url="{{ __('nav.bible_studies.url') }}" :active="$bibleStudiesActive" :isMobile='true'>{{__('nav.bible_studies.title')}}</x-nav-link>
        </div>

        <div class="pl-6">
            <x-nav-link icon="cross" url="{{ __('nav.study_schedule.url') }}" :active="$scheduleActive" :isMobile='true'>{{__('nav.study_schedule.title')}}</x-nav-link>
        </div>

        <x-nav-link url="{{ __('nav.giving.url') }}" :active="$givingActive" :isMobile='true'>{{__('nav.giving.title')}}</x-nav-link>

        <x-nav-link url="{{ __('nav.contact.url') }}" :active="$contactActive" :isMobile='true'>{{__('nav.contact.title')}}</x-nav-link>

        <!-- One line: dark / light switch on the left, language on the right -->
        <div class="flex items-center justify-between mb-2">
            @if ($themeToggle)
                <x-theme-toggle class="ml-3" />
            @endif

            <x-nav-link :url="$switchUrl" icon="globe" :isMobile='true'>
                {{Str::upper(Str::before($newLocale, '_'))}}
            </x-nav-link>
        </div>

        @auth

            <!-- Profile picture next to the Logout button, as on desktop -->
            <div class="flex items-center gap-3">
                <a href="{{ route(__('nav.dashboard.name')) }}" title="{{ Auth::user()->name }}" class="shrink-0">
                    <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}"
                        class="size-9 rounded-full object-cover border border-white">
                </a>

                <x-logout-button isMobile='true' />
            </div>

        @else

            <x-login-button isMobile='true' />

        @endauth

    </nav>

</header>
