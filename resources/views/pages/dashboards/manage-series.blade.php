@php
    // Current locale's name first, the other locale's name underneath in parentheses
    $isFrench = app()->getLocale() === 'fr_CA';

    // Row data handed to the Edit / Delete modals, keyed by series id
    $rowData = $seriesList->getCollection()->mapWithKeys(fn ($series) => [
        $series->id => [
            'id' => $series->id,
            'name' => $isFrench ? $series->name_fr : $series->name_en,
            'name_en' => $series->name_en,
            'name_fr' => $series->name_fr,
            'book_id' => (string) ($series->book_id ?? ''), // String: Alpine matches <option> values strictly
            'dates' => $series->dates ?? '',
            'studies' => $series->bible_studies_count,
            'studies_kept' => trans_choice('dashboard/manage-series/index.delete_series_studies_kept', $series->bible_studies_count, ['count' => $series->bible_studies_count]),
            // Current images shown at the top of the Edit modal (series call the square one "thumbnail")
            'previews' => ['desktop' => $series->imageUrl('desktop'), 'mobile' => $series->imageUrl('mobile'), 'square' => $series->imageUrl('thumbnail')],
            'images' => $series->images ?? [], // Current file names: desktop, mobile, thumbnail
            'update_url' => route('series.update', $series),
            'destroy_url' => route('series.destroy', $series),
        ],
    ]);

    // Add form state; refilled from old input only after a failed create
    $failedCreate = $errors->createSeries->any();
    $addSeries = [
        'name_en' => $failedCreate ? old('name_en', '') : '',
        'name_fr' => $failedCreate ? old('name_fr', '') : '',
        'book_id' => $failedCreate ? (string) old('book_id', '') : '',
        'dates' => $failedCreate ? old('dates', '') : '',
    ];

    // Edit form state; after a failed update, reopen for the same series with the old input
    $failedUpdateId = $errors->updateSeries->any() ? (int) old('series_id') : null;
    $editSeries = [
        'id' => $failedUpdateId,
        'name_en' => $failedUpdateId ? old('name_en', '') : '',
        'name_fr' => $failedUpdateId ? old('name_fr', '') : '',
        'book_id' => $failedUpdateId ? (string) old('book_id', '') : '',
        'dates' => $failedUpdateId ? old('dates', '') : '',
        'previews' => $failedUpdateId ? $rowData[$failedUpdateId]['previews'] ?? null : null,
        'images' => $failedUpdateId ? $rowData[$failedUpdateId]['images'] ?? [] : [],
        'update_url' => $failedUpdateId ? route('series.update', $failedUpdateId) : '',
    ];

    // Image slots, in the order shown in the Add / Edit modals (same order as Manage Studies);
    // the square one is stored as "thumbnail" for series
    $imageTypes = ['desktop' => 'image_desktop', 'mobile' => 'image_mobile', 'thumbnail' => 'image_square'];

    // Related Book select: empty option means multiple books, then books grouped by testament
    $bookOptions = ['' => __('dashboard/manage-series/index.multiple')];
    foreach (['ot' => 'old_testament', 'nt' => 'new_testament'] as $testament => $groupKey) {
        $bookOptions[__('dashboard/index.' . $groupKey)] = $books->where('testament', $testament)
            ->mapWithKeys(fn ($book) => [$book->id => $book->current_name])
            ->all();
    }
@endphp

<x-layout noindex darkOnly class="bg-slate-900" textColor="text-white">

    <!-- dashboard/index.blade.php -->

    <x-slot name="title">{{ __('dashboard/index.title') }}</x-slot>

    <h2 class='text-right text-2xl font-bold pt-18 pb-6'>{{ __('dashboard/index.welcome', ['name' => $user->name]) }}
    </h2>

    <!-- UI - Left sidebar with main area -->
    <div x-data="{
        sidebarOpen: true,
        showAddSeriesModal: {{ $failedCreate ? 'true' : 'false' }},
        showEditSeriesModal: {{ $failedUpdateId ? 'true' : 'false' }},
        showDeleteSeriesModal: false,
        addSeries: @js($addSeries),
        editSeries: @js($editSeries),
        deleteSeries: {},
        openEdit(series) {
            // Clear file inputs left over from a previously edited row (change event resets the shown file name)
            this.$refs.editSeriesForm.querySelectorAll('input[type=file]').forEach(input => {
                input.value = '';
                input.dispatchEvent(new Event('change'));
            });
            this.editSeries = { ...series };
            this.showEditSeriesModal = true;
        },
        openDelete(series) {
            this.deleteSeries = { ...series };
            this.showDeleteSeriesModal = true;
        },
    }" class="flex min-h-screen text-white">

        <x-dashboards::left-column />

        <!-- Right Column: Interactive Work Space Context -->
        <main :class="sidebarOpen ? 'hidden md:block' : 'block'" class="flex-1 pl-6 overflow-y-auto">

            <!-- UI Segment: Manage Study Series -->
            @if (auth()->user()->canManageRoles())

                <div class="w-full border rounded-sm border-slate-100">

                    <div class="p-4 flex items-center justify-between">
                        <h2 class="text-lg font-bold text-slate-100">{{ __('dashboard/manage-series/index.manage-series') }}
                        </h2>

                        <button type="button" @click="showAddSeriesModal = true"
                            class="px-4 py-2 bg-sky-900 hover:bg-sky-950 text-white font-medium rounded outline-1 outline-white hover:outline-2 focus:shadow-outline cursor-pointer">
                            <i class="fas fa-plus mr-1"></i>{{ __('dashboard/manage-series/index.add-series') }}
                        </button>
                    </div>

                    <!-- Display Success Notifications -->
                    @if (session('status'))
                        <div class="flex items-center justify-left ml-4 mb-4">
                            <div class="w-fit p-2 border rounded-sm border-emerald-600 text-emerald-400 text-sm">
                                {{ __(session('status')) }}
                            </div>
                        </div>
                    @endif

                    <!-- Series that couldn't be deleted (StudySeriesController::destroy) -->
                    @if (session('error'))
                        <div class="flex items-center justify-left ml-4 mb-4">
                            <div role="alert" class="w-fit p-2 border rounded-sm border-red-600 text-red-400 text-sm">
                                {{ session('error') }}
                            </div>
                        </div>
                    @endif

                    <!-- List paginated study series (10) -->

                    <!-- Desktop: Table Layout -->
                    <div class="hidden md:block overflow-x-auto px-4 pb-4">

                        <table class="w-full text-center text-sm">
                            <thead>
                                <tr class="border-b border-slate-100 text-slate-300 uppercase text-xs tracking-wider">
                                    <th class="py-2 px-2">#</th>
                                    <th class="py-2 px-2">{{ __('dashboard/index.image') }}</th>
                                    <th class="py-2 px-2">{{ __('dashboard/index.name') }}</th>
                                    <th class="py-2 px-2">{{ __('dashboard/manage-series/index.related_book') }}</th>
                                    <th class="py-2 px-2">{{ __('dashboard/manage-series/index.studies') }}</th>
                                    <th class="py-2 px-2">{{ __('dashboard/manage-series/index.dates') }}</th>
                                    <th class="py-2 px-2">{{ __('dashboard/index.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($seriesList as $series)
                                    <x-manage-series.series-list-item :series="$series" :row-data="$rowData[$series->id]" :striped="$loop->odd" />
                                @empty
                                    <tr>
                                        <td colspan="7" class="py-6 text-center text-slate-400">
                                            {{ __('dashboard/manage-series/index.no_series') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile: Stacked Card Layout -->
                    <div class="md:hidden px-4 pb-4 space-y-3">
                        @forelse ($seriesList as $series)
                            <x-manage-series.series-card-item :series="$series" :row-data="$rowData[$series->id]" />
                        @empty
                            <div class="py-6 text-center text-slate-400">{{ __('dashboard/manage-series/index.no_series') }}</div>
                        @endforelse
                    </div>

                    @if ($seriesList->hasPages())
                        <div class="px-4 pb-4">
                            {{ $seriesList->links('pagination.dashboard') }}
                        </div>
                    @endif

                </div>

            @endif

            <!-- END UI Segment: Manage Study Series -->

        </main>

        <!-- AlpineJS Modal for Adding a New Study Series -->
        <div x-show="showAddSeriesModal" x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs transition-opacity"
            x-transition>

            <div @click.away="if (!$store.upload.uploading) showAddSeriesModal = false"
                class="bg-slate-800 rounded-sm max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 shadow-xl border dark:border-slate-700">

                <h3 class="text-lg font-bold mb-4">{{ __('dashboard/manage-series/index.add-series') }}</h3>

                <!-- Sent by the page to show its progress (see the upload-progress component); buttons wait until it's done -->
                <form class="w-full" action="{{ route('series.store') }}" method="POST" enctype="multipart/form-data"
                    @submit.prevent="$store.upload.send($el)">
                    @csrf

                    <!-- Names (EN / FR) and Dates; errors come from the "createSeries" bag -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-3 mb-3">
                        <x-inputs.text id="add_name_en" name="name_en" bag="createSeries" model="addSeries.name_en"
                            :label="__('dashboard/manage-series/index.name_en')" />

                        <x-inputs.text id="add_name_fr" name="name_fr" bag="createSeries" model="addSeries.name_fr"
                            :label="__('dashboard/manage-series/index.name_fr')" />
                    </div>

                    <x-inputs.select class="mb-3" id="add_book_id" name="book_id" bag="createSeries" model="addSeries.book_id"
                        :options="$bookOptions" :label="__('dashboard/manage-series/index.related_book')" />

                    <x-inputs.text class="mb-4" id="add_dates" name="dates" bag="createSeries" model="addSeries.dates"
                        :label="__('dashboard/manage-series/index.dates')" :placeholder="__('dashboard/manage-series/index.dates_placeholder')" />

                    <!-- Optional images; any slot left empty uses the default image -->
                    <p class="text-xs text-slate-400 mb-2">{{ __('dashboard/index.images_hint', ['size' => \App\Support\ImageOptimizer::maxMegabytes()]) }}</p>

                    @foreach ($imageTypes as $type => $typeLabelKey)
                        <x-inputs.file :id="'add_' . $type" :name="$type" bag="createSeries" accept="image/jpeg,image/png,image/webp"
                            :label="__('dashboard/index.' . $typeLabelKey)" />
                    @endforeach

                    <!-- Modal Action Controls -->
                    <div class="flex justify-end space-x-3">
                        <button type="button" @click="showAddSeriesModal = false" :disabled="$store.upload.uploading"
                            class="px-4 py-2 bg-sky-900/50 text-slate-100 border rounded-sm hover:bg-sky-950/50 transition-colors hover:outline-2 cursor-pointer disabled:opacity-50 disabled:cursor-wait">
                            {{ __('dashboard/index.cancel') }}
                        </button>

                        <x-submit x-bind:disabled="$store.upload.uploading">
                            {{ __('dashboard/index.create') }}
                        </x-submit>
                    </div>

                    <x-upload-progress />
                </form>
            </div>
        </div>

        <!-- AlpineJS Modal for Editing a Study Series (one shared modal, filled by openEdit()) -->
        <div x-show="showEditSeriesModal" x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs transition-opacity"
            x-transition>

            <div @click.away="if (!$store.upload.uploading) showEditSeriesModal = false"
                class="bg-slate-800 rounded-sm max-w-lg w-full max-h-[90vh] overflow-y-auto p-6 shadow-xl border dark:border-slate-700">

                <h3 class="text-lg font-bold mb-4">
                    {{ __('dashboard/manage-series/index.edit_series') }} <span class="text-slate-400 font-normal" x-text="'#' + editSeries.id"></span>
                </h3>

                <!-- Sent by the page to show its progress (see the upload-progress component); buttons wait until it's done -->
                <form x-ref="editSeriesForm" class="w-full" :action="editSeries.update_url" method="POST" enctype="multipart/form-data"
                    @submit.prevent="$store.upload.send($el)">
                    @csrf
                    @method('PUT')

                    <!-- Lets the page reopen this modal for the same series after a failed update -->
                    <input type="hidden" name="series_id" :value="editSeries.id">

                    <!-- Names (EN / FR) and Dates; errors come from the "updateSeries" bag -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-3 mb-3">
                        <x-inputs.text id="edit_name_en" name="name_en" bag="updateSeries" model="editSeries.name_en"
                            :label="__('dashboard/manage-series/index.name_en')" />

                        <x-inputs.text id="edit_name_fr" name="name_fr" bag="updateSeries" model="editSeries.name_fr"
                            :label="__('dashboard/manage-series/index.name_fr')" />
                    </div>

                    <x-inputs.select class="mb-3" id="edit_book_id" name="book_id" bag="updateSeries" model="editSeries.book_id"
                        :options="$bookOptions" :label="__('dashboard/manage-series/index.related_book')" />

                    <x-inputs.text class="mb-4" id="edit_dates" name="dates" bag="updateSeries" model="editSeries.dates"
                        :label="__('dashboard/manage-series/index.dates')" :placeholder="__('dashboard/manage-series/index.dates_placeholder')" />

                    <!-- Current images (Desktop, Mobile, Square), for reference while replacing them -->
                    <x-image-previews model="editSeries.previews" />

                    <!-- Optional replacements; slots left empty keep their current image -->
                    <p class="text-xs text-slate-400 mb-2">{{ __('dashboard/index.images_replace_hint', ['size' => \App\Support\ImageOptimizer::maxMegabytes()]) }}</p>

                    @foreach ($imageTypes as $type => $typeLabelKey)
                        <x-inputs.file :id="'edit_' . $type" :name="$type" bag="updateSeries"
                            :current="'editSeries.images?.' . $type" accept="image/jpeg,image/png,image/webp"
                            :label="__('dashboard/index.' . $typeLabelKey)" />
                    @endforeach

                    <!-- Modal Action Controls -->
                    <div class="flex justify-end space-x-3">
                        <button type="button" @click="showEditSeriesModal = false" :disabled="$store.upload.uploading"
                            class="px-4 py-2 bg-sky-900/50 text-slate-100 border rounded-sm hover:bg-sky-950/50 transition-colors hover:outline-2 cursor-pointer disabled:opacity-50 disabled:cursor-wait">
                            {{ __('dashboard/index.cancel') }}
                        </button>

                        <x-submit x-bind:disabled="$store.upload.uploading">
                            {{ __('dashboard/index.update') }}
                        </x-submit>
                    </div>

                    <x-upload-progress />
                </form>
            </div>
        </div>

        <!-- AlpineJS Modal for Deleting a Study Series (filled by openDelete()) -->
        <div x-show="showDeleteSeriesModal" x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs transition-opacity"
            x-transition>

            <div @click.away="showDeleteSeriesModal = false"
                class="bg-slate-800 rounded-sm max-w-md w-full p-6 shadow-xl border dark:border-slate-700 text-center whitespace-normal">

                <h3 class="text-lg font-bold mb-2">{{ __('dashboard/manage-series/index.delete_series_confirm') }}</h3>
                <p class="text-slate-100 mb-2" x-text="deleteSeries.name"></p>

                <!-- Studies are kept; the foreign key sets their study_series_id to null -->
                <p class="text-sm text-amber-300 mb-4" x-show="deleteSeries.studies > 0"
                    x-text="deleteSeries.studies_kept"></p>

                <form :action="deleteSeries.destroy_url" method="POST">
                    @csrf
                    @method('DELETE')

                    <div class="flex justify-center space-x-3">
                        <button type="button" @click="showDeleteSeriesModal = false"
                            class="px-4 py-2 bg-sky-900/50 text-slate-100 border rounded-sm hover:bg-sky-950/50 transition-colors cursor-pointer">
                            {{ __('dashboard/index.no') }}
                        </button>
                        <button type="submit"
                            class="px-4 py-2 bg-red-700 hover:bg-red-800 text-white font-medium rounded-sm transition-colors cursor-pointer">
                            {{ __('dashboard/index.yes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

</x-layout>
