@php

    $isFrench = app()->getLocale() === 'fr_CA';

@endphp

<x-layout :description="__('seo.pages.privacy')" class="bg-slate-900" textColor="text-ink">

    <x-slot name="title">{{ __('nav.confidentiality.title') }}</x-slot>

    <x-slot name="hero">
        <x-page-banner
        :title="__('nav.confidentiality.title')"
        desktop='storage/images/home/confidentiality_policy-desktop.jpg'
        mobile='storage/images/home/confidentiality_policy-mobile.jpg' />
    </x-slot>

    {{-- Date of the current version, in the page's language: "Last updated: December 9, 2026" / "Dernière mise à jour : le 9 décembre 2026".
         Change it (config/site-features.php, privacy_policy_updated) with every edit of the policy: it also clears the
         "update needed" flags on the dashboard's Maintenance page (editing the text shows the consent banner again, see compliance-requirement) --}}
    @php($lastUpdated = \App\Support\SiteFeatures::privacyPolicyUpdated()->locale(app()->getLocale()))
    <p class="text-xs italic text-slate-100 mb-2">
        {{ __('home/index.privacy.last_updated', ['date' => $lastUpdated->isoFormat($isFrench ? 'D MMMM YYYY' : 'MMMM D, YYYY')]) }}
    </p>

    {{-- Intro Statement --}}
    <p class="text-xl leading-relaxed px-8 pt-4 mb-8 text-ink">
        {{ __('home/index.privacy.intro') }}
    </p>

    {{-- Dynamic Sections Loop --}}
    <div class="space-y-8 px-8">
        @foreach (__('home/index.privacy.sections') as $section)
            <section class="space-y-2">
                <h2 class="text-lg font-bold text-ink">
                    {{ $section['title'] }}
                </h2>
                <p class="text-sm leading-relaxed text-slate-200">
                    {{ $section['text'] }}
                </p>
                {{-- Optional bulleted list under the paragraph --}}
                @if (!empty($section['items']))
                    <ul class="list-disc pl-5 space-y-1 text-sm leading-relaxed text-slate-200">
                        @foreach ($section['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>

    {{-- Officer --}}
    <p class="text-base leading-relaxed pt-8 mb-2 text-ink">
        <span class="font-medium">{{ __('home/index.privacy.contact') }}
            @if ($isFrench)
            : @else:
            @endif
        </span>
        <span class="italic">{{ __('home/index.privacy.name') }}</span>
    </p>

    {{-- Email --}}
    <p class="text-base leading-relaxed mb-2 text-ink">
        <i class="fa-solid fa-envelope"></i> <a href="mailto:{{ __('home/index.privacy.email') }}"
            class="hover:underline">{{ __('home/index.privacy.email') }}</a>
    </p>

</x-layout>
