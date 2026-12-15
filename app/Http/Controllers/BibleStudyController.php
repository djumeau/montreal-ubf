<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use Illuminate\View\View;

use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudyAttachment;
use App\Models\StudySeries;
use App\Support\ImageOptimizer;

class BibleStudyController extends Controller
{
    // Image slots stored in the "image_links" JSON column (shared by EN and FR)
    private const IMAGE_TYPES = ['square', 'desktop', 'mobile'];

    // @desc Show the study series as cards (most recent first); a series, book or search shows Bible study cards instead (view only)
    // @route GET /bible-studies
    public function index(Request $request): View
    {
        // Optional ?series={id} and ?book={id} filters; ignored if they don't exist
        $currentSeries = StudySeries::find($request->integer('series')) ?: null;
        $currentBook = BibleBook::allCached()->find($request->integer('book'));

        // Optional ?q= search (see BibleStudy::scopeFilter)
        $search = trim($request->string('q'));

        // Study counts show next to each name in the filter dropdowns, e.g. "The Gospel of John (7)"
        $seriesList = StudySeries::with('book')->withCount('bibleStudies')->newestFirst()->get();
        $books = BibleBook::withCount('bibleStudies')->orderBy('id')->get(); // Canonical order

        // Banner: the filtered series' desktop image, else the default series image
        $heroImage = $currentSeries?->imageUrl('desktop') ?? asset('storage/images/study-series/default-desktop.jpg');

        // No filter yet: start from the series (only those with studies), most recent first
        if (!$currentSeries && !$currentBook && $search === '') {
            $seriesCards = $seriesList->where('bible_studies_count', '>', 0)->values();
            $studies = null;

            return view('pages.bible-studies.index', compact('studies', 'seriesCards', 'currentSeries', 'currentBook', 'search', 'seriesList', 'books', 'heroImage'));
        }

        // Files in the current language only; question sheets for everyone, every type from the User role up
        $locale = app()->getLocale() === 'fr_CA' ? 'fr_CA' : 'en_CA';
        $allTypes = (bool) $request->user()?->canViewAllAttachments();

        $studies = BibleStudy::with([
                'series.book',
                'book',
                'attachments' => fn ($query) => $query->where('locale', $locale)
                    ->when(!$allTypes, fn ($query) => $query->whereIn('type', StudyAttachment::PUBLIC_TYPES))
                    ->orderBy('filename')
                    ->orderBy('extension'),
            ])
            ->filter($currentSeries, $currentBook, $search)
            ->orderBy('id')
            ->paginate(12) // 3 rows of 4 cards
            ->withQueryString(); // Keep ?series=, ?book= and ?q= on the pagination links

        $seriesCards = null;

        return view('pages.bible-studies.index', compact('studies', 'seriesCards', 'currentSeries', 'currentBook', 'search', 'seriesList', 'books', 'heroImage'));
    }

    // @desc Show a Bible study: its passage, series, downloads in the page's language, and the previous / next study of its series
    // @route GET /bible-studies/{id}
    public function show(Request $request, int $id): View
    {
        // Files in the page's language, with the library's rules: question sheets for everyone, every type from the
        // User role up (see index)
        $locale = app()->getLocale() === 'fr_CA' ? 'fr_CA' : 'en_CA';
        $allTypes = (bool) $request->user()?->canViewAllAttachments();

        $biblestudy = BibleStudy::with([
                'series.book',
                'book',
                'attachments' => fn ($query) => $query->where('locale', $locale)
                    ->when(!$allTypes, fn ($query) => $query->whereIn('type', StudyAttachment::PUBLIC_TYPES))
                    ->orderBy('filename')
                    ->orderBy('extension'),
            ])
            ->findOrFail($id);

        // Files of this language the visitor can't open yet (lectures...): the page says a User account opens them
        $hiddenFiles = $allTypes ? 0 : $biblestudy->attachments()->where('locale', $locale)
            ->whereNotIn('type', StudyAttachment::PUBLIC_TYPES)->count();

        // Previous and next studies of the series, in the library's order (by id)
        $siblings = $biblestudy->study_series_id
            ? BibleStudy::with('book')->where('study_series_id', $biblestudy->study_series_id)->orderBy('id')->get()
            : collect();
        $previous = $siblings->where('id', '<', $biblestudy->id)->last();
        $next = $siblings->firstWhere('id', '>', $biblestudy->id);

        return view('pages.bible-studies.show', compact('biblestudy', 'hiddenFiles', 'previous', 'next'));
    }

    // @desc Create bible study lesson
    // @route GET /bible-studies/create
    public function create(): View
    {
        return view('pages.bible-studies.create');
    }

    // @desc Create a new Bible study
    // @route POST /manage-studies
    public function store(Request $request): RedirectResponse
    {
        // Double layer check at the controller endpoint (?-> because the public /bible-studies/store route has no auth)
        if (!$request->user()?->canManageRoles()) {
            abort(403, __('home/index.unauthorized'));
        }

        // Named error bag so validation errors reopen the Add modal (not the Edit modal)
        $validated = $request->validateWithBag('createStudy', $this->rules());
        $this->ensureOwnFolder($this->studyFields($validated), null, 'createStudy');

        // Save first so the study has an id for its image folder when it has no passage (images/{series}/study_{id})
        $study = BibleStudy::create($this->studyFields($validated));

        $study->update([
            'image_links' => $this->storeImages($request, $study),
        ]);

        return back()->with('status', __('dashboard/manage-studies/index.study_created', ['name' => $this->displayName($study)]));
    }

    // @desc Update an existing Bible study
    // @route PUT /manage-studies/{study}
    public function update(Request $request, BibleStudy $study): RedirectResponse
    {
        // Double layer check at the controller endpoint
        if (!$request->user()->canManageRoles()) {
            abort(403, __('home/index.unauthorized'));
        }

        $validated = $request->validateWithBag('updateStudy', $this->rules());
        $this->ensureOwnFolder($this->studyFields($validated), $study, 'updateStudy');

        // Images live under the series folder and documents under the series / passage folder, so changing those means moving them
        $oldDirectory = $study->imageDirectory();
        $oldDocumentDirectory = $study->documentDirectory();
        $study->fill($this->studyFields($validated));
        $study->moveImagesFrom($oldDirectory);
        $study->moveDocumentsFrom($oldDocumentDirectory);

        $study->image_links = $this->storeImages($request, $study);

        // A replacement with the same file name leaves image_links unchanged, so nothing would be saved and
        // updated_at (the "?v=" in imageUrl()) would stay put: browsers would keep showing the old image
        if (collect(self::IMAGE_TYPES)->contains(fn ($type) => $request->hasFile($type))) {
            $study->updated_at = $study->freshTimestamp();
        }

        $study->save();

        return back()->with('status', __('dashboard/manage-studies/index.study_updated', ['name' => $this->displayName($study)]));
    }

    // @desc Delete a Bible study with its image and document folders
    // @route DELETE /manage-studies/{study}
    public function destroy(Request $request, BibleStudy $study): RedirectResponse
    {
        // Double layer check at the controller endpoint
        if (!$request->user()->canManageRoles()) {
            abort(403, __('home/index.unauthorized'));
        }

        // Attachment rows go with it (cascadeOnDelete on study_attachments.bible_study_id); their files don't
        $study->deleteFiles();

        $name = $this->displayName($study);
        $study->delete();

        return back()->with('status', __('dashboard/manage-studies/index.study_deleted', ['name' => $name]));
    }

    /**
     * A series holds one study per passage: its files live in {series}/{book}_{passage}, so a second study there would
     * share that folder (and deleting one would take the other's files). Different series are fine: genesis_2024/gn_02.04-25
     * and 9_step_2024/gn_02.04-25. Studies without a passage get study_{id}, their own folder anyway.
     */
    private function ensureOwnFolder(array $fields, ?BibleStudy $study, string $errorBag): void
    {
        if (blank($fields['bible_passage'])) {
            return;
        }

        $folder = (new BibleStudy($fields))->documentDirectory();

        $taken = BibleStudy::with(['series', 'book'])
            ->where('study_series_id', $fields['study_series_id'])
            ->where('book_id', $fields['book_id'])
            ->when($study, fn ($query) => $query->whereKeyNot($study->id))
            ->get()
            ->contains(fn (BibleStudy $other) => $other->documentDirectory() === $folder);

        if ($taken) {
            throw ValidationException::withMessages([
                'bible_passage' => __('dashboard/manage-studies/index.passage_taken'),
            ])->errorBag($errorBag);
        }
    }

    /**
     * Validation rules shared by store() and update(); every field is optional.
     */
    private function rules(): array
    {
        $rules = [
            'study_series_id' => ['nullable', 'integer', 'exists:study_series,id'], // Empty = no series
            'book_id' => ['nullable', 'integer', 'exists:bible_books,id'],
            'bible_passage' => ['nullable', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'title_fr' => ['nullable', 'string', 'max:255'],
        ];

        foreach (self::IMAGE_TYPES as $type) {
            $rules[$type] = ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:' . ImageOptimizer::maxKilobytes()];
        }

        return $rules;
    }

    /**
     * Study columns from validated input; missing optional fields become null.
     */
    private function studyFields(array $validated): array
    {
        return collect(['study_series_id', 'book_id', 'bible_passage', 'title_en', 'title_fr'])
            ->mapWithKeys(fn ($field) => [$field => $validated[$field] ?? null])
            ->all();
    }

    /**
     * Save any uploaded images to storage/app/public/images/{series}/{book}_{passage}
     * and return the merged "image_links" array. Slots without an upload keep their current file.
     */
    private function storeImages(Request $request, BibleStudy $study): array
    {
        $images = $study->image_links ?? [];
        $disk = Storage::disk('public');

        foreach (self::IMAGE_TYPES as $type) {
            if (!$request->hasFile($type)) {
                continue;
            }

            // Files keep their uploaded name (made safe); the three slots share a folder, so a name
            // already used by another slot gets the slot added: "jn_01.jpg" -> "jn_01-mobile.webp"
            $file = $request->file($type);
            $name = pathinfo($this->safeImageName($file, $type), PATHINFO_FILENAME);

            $otherSlots = array_map(fn ($other) => pathinfo($other, PATHINFO_FILENAME), array_diff_key($images, [$type => true]));
            if (in_array($name, $otherSlots, true)) {
                $name .= "-{$type}";
            }

            // Made light for the page (usually WebP); the extension comes from the format written.
            // Browsers still get the new image when the name doesn't change: imageUrl() adds a version to the URL
            $filename = ImageOptimizer::store($file, $study->imageDirectory(), $name, 'public', $type);

            // Remove the file being replaced to keep storage clean (a file with the same name was simply overwritten)
            if (!empty($images[$type]) && $images[$type] !== $filename) {
                $disk->delete($study->imageDirectory() . '/' . $images[$type]);
            }

            $images[$type] = $filename;
        }

        return $images;
    }

    /**
     * Uploaded image name, lower case and safe for any file system (like study attachments):
     * "Jean 1 Desktop.JPG" becomes "jean_1_desktop.jpg". A name with nothing usable left falls back to the slot, e.g. "desktop.jpg".
     */
    private function safeImageName(UploadedFile $file, string $type): string
    {
        $extension = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension())); // "photo. JPG" -> "jpg"
        $name = strtolower(Str::ascii(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))); // "Leçon" -> "lecon"

        $name = preg_replace('/\s+/', '_', $name);          // Spaces become underscores
        $name = preg_replace('/[^a-z0-9._-]/', '', $name);  // Drop anything else (brackets, quotes...)
        $name = preg_replace('/_{2,}/', '_', $name);        // "a _ b" -> "a_b", not "a___b"
        $name = trim($name, '_-.');

        return ($name !== '' ? $name : $type) . '.' . $extension;
    }

    /**
     * Name used in status messages: the title in the current locale, else the other one, else "#id".
     */
    private function displayName(BibleStudy $study): string
    {
        return $study->current_title ?: ($study->title_en ?: ($study->title_fr ?: "#{$study->id}"));
    }

}
