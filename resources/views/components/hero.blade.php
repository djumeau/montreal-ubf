@props([
    'image' => 'images/montreal_skyline-mobile.jpg',
    'subtitle' => 'Adoration les dimanches',
    'cat_1' => 'Jeunes: ',
    'cat_1_time' => '9h00',
    'cat_2' => 'Générale: ',
    'cat_2_time' => '11h00',
    'social_media' => 'Réseaux sociaux',
    'image_2' => "images/ig_qr_code_fr.png",
    'slides' => [], // Image URLs of the slides uploaded on Manage Home Page: shown as a carousel in place of $image
    'start' => 0, // Slide shown first (its position in $slides); the carousel goes on from there
])

@php
    $slides = array_values($slides);
    $start = $slides ? $start % count($slides) : 0;
@endphp

<!-- Hero Section: $image as its background, unless there are slides (the carousel is heroCarousel, in resources/js/app.js) -->
<section {{ $attributes->merge(['class' => 'relative bg-cover bg-center bg-no-repeat h-145 md:h-165 flex items-center pt-12']) }}
    data-hero
    @if ($slides)
        x-data="heroCarousel({{ count($slides) }}, {{ $start }})"
    @else
        style="background-image: url('{{ asset($image) }}')"
    @endif>

    @if ($slides)
        <!-- Slides: one layer each, stacked; the one shown first comes with the page (fetched early: see the layout's preload),
             the others one at a time, a turn before they are shown (heroCarousel) -->
        <div x-ref="slides" class="absolute inset-0 overflow-hidden" aria-hidden="true">
            @foreach ($slides as $slide)
                <div class="absolute inset-0 bg-cover bg-center bg-no-repeat"
                    @if ($loop->index === $start)
                        style="background-image: url('{{ $slide }}')"
                    @else
                        style="opacity: 0" data-image="{{ $slide }}"
                    @endif></div>
            @endforeach
        </div>
    @endif

    <!-- Overlay and heading start hidden: when the page loads, the overlay fades in and the heading appears letter by letter
         (animateHero, in resources/js/app.js). Without JavaScript, both simply show -->
    <noscript><style>[data-hero-overlay] { opacity: 1 !important; } [data-hero-title] { visibility: visible !important; }</style></noscript>

    <div class="overlay bg-black/60" data-hero-overlay style="opacity: 0"></div>

    @if (count($slides) > 1)
        <!-- Pill indicators (no arrows): the current slide's is longer and brighter; a click shows that slide -->
        <div class="absolute inset-x-0 bottom-4 z-10 flex justify-center gap-2">
            @foreach ($slides as $slide)
                <button type="button" @click="go({{ $loop->index }})"
                    aria-label="{{ __('home/hero.show_slide', ['number' => $loop->iteration]) }}"
                    :aria-current="slide === {{ $loop->index }} ? 'true' : null"
                    :class="slide === {{ $loop->index }} ? 'w-8 bg-white' : 'w-5 bg-white/40 hover:bg-white/70'"
                    class="h-1.5 rounded-full transition-all duration-500 cursor-pointer"></button>
            @endforeach
        </div>
    @endif

    <div class="container mx-auto text-center z-10">

        <div class="flex flex-col">

            <!-- top row - Heading -->
            <div class="mb-8 mx-4 pt-22 md:pt-25">
                <h1 class="hero-title text-2xl md:text-4xl text-white font-bold" data-hero-title style="visibility: hidden">{{ $slot }}</h1>
            </div>

            <!-- Middle Row + QR code -->
            <div class="flex flex-col md:flex-row items-center justify-center gap-12">

                <div id="GeneralInfo" class="text-white italic">

                    <!-- Worship Times -->
                    <p class="mb-2">{{ $subtitle }}</p>

                    <div class="flex items-center justify-center gap-6">

                        <!-- First column: Right Justified -->
                        <div class="flex items-center justify-end text-right">
                            <i class="fas fa-clock text-white pr-2"></i> <span class="text-white">{{ $cat_1 . ' ' . $cat_1_time }}</span>
                        </div>

                        <!-- Second column: Left Justified -->
                        <div class="flex items-center justify-start text-left">
                            <i class="fas fa-clock text-white pr-2"></i> <span class="text-white">{{ $cat_2 . ' ' . $cat_2_time }}</span>
                        </div>

                    </div>

                    <!-- Social Media -->
                    <div class="col-span-2 text-center text-white pt-2 pb-2">
                        <p class="text-white italic">{{ $social_media }}</p>
                    </div>

                    <div id="socialMediaIcons" class="flex justify-center gap-4 ">

                        <a href="https://facebook.com/montrealubf" aria-label="Facebook" target="_blank">
                            <i class="fa-brands fa-facebook text-white text-3xl"></i>
                        </a>

                        <a href="https://instagram.com/montrealubf" aria-label="Instagram" target="_blank">
                            <i class="fa-brands fa-instagram text-white text-3xl"></i>
                        </a>

                        <!-- <a href="https://x.com/montrealubf" aria-label="X (formerly Twitter)" target="_blank">
                            <i class="fa-brands fa-x-twitter text-white text-3xl"></i>
                        </a> -->

                    </div>

                </div>

                <!-- Side Image for QR Code Alt Bible Study site -->

                <!-- Desktop only: on phones the QR code is under the hero (layout), and an empty link would stay here -->
                <div id="SideImage" class="hidden md:block">
                    <a href="https://startbiblestudy.org/montreal-ubf"
                    target="_blank" class="cursor-pointer"><img src="{{ asset($image_2) }}" alt="{{ __('home/hero.image_2_alt_text') }}"
                    class="w-40 h-40" width="160" height="160" loading="lazy"></a>
                </div>

            </div>

        </div>

    </div>

</section>
