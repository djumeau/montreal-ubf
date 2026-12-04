@php
    $locale = session('locale', app()->getLocale());
    $locale = substr($locale, 0, 2);

    // Link previews: the passage and series, the study's downloads in the current language (question sheets are open
    // to everyone, lectures need a User account: see StudyAttachmentController), then what the study pages offer;
    // the study's desktop image (16:9). Out of search engines while the page shows only the title (a near-empty
    // page counts against the site)
    $downloadTypes = $biblestudy->attachments()
        ->where('locale', app()->getLocale() === 'fr_CA' ? 'fr_CA' : 'en_CA')
        ->pluck('type');

    $seoDescription = collect([
        collect([$biblestudy->display_passage, $biblestudy->series?->current_name])->filter()->implode(' · '),
        collect([
            $downloadTypes->contains('question_sheet') ? __('seo.study_downloads.public') : null,
            $downloadTypes->contains('lecture') ? __('seo.study_downloads.restricted') : null,
        ])->filter()->implode(' '),
        __('seo.pages.bible_studies'),
    ])->filter()->implode(' — ');
@endphp

<x-layout class="bg-slate-900" textColor="text-white"
    :description="$seoDescription"
    :image="$biblestudy->imageUrl('desktop')"
    noindex>

    <x-slot name="title">{{ $biblestudy->current_title }}</x-slot>

    <h1 class='text-right text-4xl font-bold pb-8 pt-18'>{{ $biblestudy->current_title }}</h1>

</x-layout>
