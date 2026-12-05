@php
    use App\Support\LocalizedRoutes;

    $isFrench = app()->getLocale() === 'fr_CA';

    // Title in the current language, else the other one, else "#id" (as on the library's cards)
    $title = $biblestudy->current_title ?: ($biblestudy->title_en ?: ($biblestudy->title_fr ?: "#{$biblestudy->id}"));
    $seriesName = $biblestudy->series?->current_name;

    // Library links: the whole library, and this study's series in it
    $libraryRoute = __('nav.bible_studies.name');
    $seriesUrl = $biblestudy->series ? route($libraryRoute, ['series' => $biblestudy->series->id]) : null;

    // Files as on the library's cards: question sheets first, then by name (see the study-card component)
    $files = $biblestudy->attachments
        ->sortBy(fn ($attachment) => [array_search($attachment->type, \App\Models\StudyAttachment::TYPES), $attachment->isGroupStudy()])
        ->values();

    // This study's page in the other language, where its other files are
    $otherLanguageUrl = route(LocalizedRoutes::nameIn('bible-studies.show', $isFrench ? 'en_CA' : 'fr_CA'), $biblestudy->id);

    // Previous / next study of the series: "John 2:13–25", else its title
    $studyLabel = fn ($study) => $study->display_passage ?: ($study->current_title ?: "#{$study->id}");

    // Link previews: the passage and series, the study's downloads in the current language (question sheets are open
    // to everyone, lectures need a User account: see StudyAttachmentController), then what the study pages offer;
    // the study's desktop image (16:9). Out of search engines while the page shows only the title (a near-empty
    // page counts against the site)
    $downloadTypes = $biblestudy->attachments()
        ->where('locale', $isFrench ? 'fr_CA' : 'en_CA')
        ->pluck('type');

    $seoDescription = collect([
        collect([$biblestudy->display_passage, $seriesName])->filter()->implode(' · '),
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

    <x-slot name="title">{{ $title }}</x-slot>

    {{-- Banner: the study's image (its series' when it has none), mobile below md, desktop from md up --}}
    <x-slot name="hero">
        <x-page-banner :title="$title" :subtitle="$biblestudy->display_passage ?: null"
            :desktop="$biblestudy->imageUrl('desktop')" :mobile="$biblestudy->imageUrl('mobile')" />
    </x-slot>

    <div class="max-w-4xl mx-auto">

        <!-- Back to the library, the series, and the passage in Bible Gateway (NIV / SG21) -->
        <nav class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
            <a href="{{ route($libraryRoute) }}" class="inline-flex items-center gap-2 text-sky-400 hover:text-sky-300 hover:underline">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>{{ __('bible-study/index.back_to_library') }}
            </a>

            @if ($seriesUrl)
                <a href="{{ $seriesUrl }}" class="inline-flex items-center gap-2 text-sky-400 hover:text-sky-300 hover:underline">
                    <i class="fa-solid fa-layer-group" aria-hidden="true"></i>{{ __('bible-study/index.series_label', ['name' => $seriesName]) }}
                </a>
            @endif

            @if ($biblestudy->display_passage && $biblestudy->book)
                <a href="{{ $biblestudy->bible_gateway_url }}" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-2 text-sky-400 hover:text-sky-300 hover:underline">
                    <i class="fa-solid fa-book-bible" aria-hidden="true"></i>{{ __('bible-study/index.read_passage', ['passage' => $biblestudy->display_passage]) }}
                    <i class="fa-solid fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i>
                </a>
            @endif
        </nav>

        <!-- Downloads in the page's language: PDF previews in a new tab, DOCX downloads -->
        <section class="mt-8 bg-slate-800/60 border border-slate-700 rounded-sm p-4">
            <h2 class="border-l-4 border-blue-600 pl-3 text-2xl font-bold">{{ __('bible-study/index.downloads') }}</h2>

            @if ($files->isNotEmpty())
                <ul class="mt-4 space-y-2">
                    @foreach ($files as $file)
                        @php
                            $isPdf = $file->extension === 'pdf';
                            $label = $file->name_with_extension . ' (' . $file->type_code . ')';
                        @endphp
                        <li>
                            <a href="{{ route('attachments.show', $file) }}" @if ($isPdf) target="_blank" rel="noopener" @endif
                                class="flex items-center gap-3 px-3 py-3 text-slate-100 border border-slate-600 rounded-sm bg-slate-900/50 hover:bg-sky-950 hover:border-slate-400 transition-colors">
                                <i class="fa-solid {{ $isPdf ? 'fa-file-pdf text-red-400' : 'fa-file-word text-sky-400' }} text-xl" aria-hidden="true"></i>
                                <span class="flex-1 min-w-0 truncate">{{ $label }}</span>
                                <i class="fa-solid fa-download text-sky-400" aria-hidden="true"></i>
                                <span class="sr-only">{{ $isPdf ? __('dashboard/index.preview_attachment') : __('dashboard/index.download_attachment') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-4 text-slate-300">
                    {{ __('bible-study/index.no_files') }}
                    <a href="{{ $otherLanguageUrl }}" class="text-sky-400 hover:text-sky-300 hover:underline">{{ __('bible-study/index.other_language') }}</a>
                </p>
            @endif

            @if ($hiddenFiles > 0)
                <p class="mt-3 text-sm text-slate-400">
                    <i class="fa-solid fa-lock mr-1" aria-hidden="true"></i>{{ trans_choice('bible-study/index.hidden_files', $hiddenFiles) }}
                </p>
            @endif
        </section>

        <!-- Previous / next study of the series -->
        @if ($previous || $next)
            <nav aria-label="{{ __('bible-study/index.study_navigation') }}" class="mt-8 grid grid-cols-1 sm:grid-cols-2 gap-3">
                @if ($previous)
                    <a href="{{ $previous->page_url }}"
                        class="flex items-center gap-3 p-3 border border-slate-600 rounded-sm bg-slate-800/60 hover:border-slate-400">
                        <i class="fa-solid fa-chevron-left text-sky-400" aria-hidden="true"></i>
                        <span class="min-w-0">
                            <span class="block text-xs uppercase tracking-wider text-slate-400">{{ __('bible-study/index.previous_study') }}</span>
                            <span class="block truncate">{{ $studyLabel($previous) }}</span>
                        </span>
                    </a>
                @endif

                @if ($next)
                    <a href="{{ $next->page_url }}"
                        class="flex items-center justify-end gap-3 p-3 text-right border border-slate-600 rounded-sm bg-slate-800/60 hover:border-slate-400 sm:col-start-2">
                        <span class="min-w-0">
                            <span class="block text-xs uppercase tracking-wider text-slate-400">{{ __('bible-study/index.next_study') }}</span>
                            <span class="block truncate">{{ $studyLabel($next) }}</span>
                        </span>
                        <i class="fa-solid fa-chevron-right text-sky-400" aria-hidden="true"></i>
                    </a>
                @endif
            </nav>
        @endif

    </div>

</x-layout>
