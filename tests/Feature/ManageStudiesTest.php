<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManageStudiesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private BibleBook $john;
    private StudySeries $series;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->admin = User::factory()->create(['role' => Role::ADMIN]);
        $this->john = BibleBook::create(['name_en' => 'John', 'abbreviation_en' => 'Jn', 'name_fr' => 'Jean', 'abbreviation_fr' => 'Jn', 'testament' => 'nt', 'chapters' => 21]);
        $this->series = StudySeries::create(['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $this->john->id]);
    }

    private function studyWithImages(): BibleStudy
    {
        $study = BibleStudy::create([
            'study_series_id' => $this->series->id,
            'book_id' => $this->john->id,
            'bible_passage' => '3:1-21',
            'title_en' => 'For God So Loved the World',
            'title_fr' => 'Car Dieu a tant aimé le monde',
            'image_links' => ['square' => 'sq.jpg', 'desktop' => 'dt.jpg', 'mobile' => 'mb.jpg'],
        ]);

        foreach ($study->image_links as $file) {
            Storage::disk('public')->put($study->imageDirectory() . '/' . $file, 'x');
        }

        return $study;
    }

    public function test_page_lists_studies_with_add_edit_and_delete_modals(): void
    {
        $study = $this->studyWithImages();

        $this->actingAs($this->admin)->get('/manage-studies')
            ->assertOk()
            ->assertSee($study->title_en)
            ->assertSee('openEdit(JSON.parse', false) // Row data (with the update / destroy URLs) is JSON-escaped by @js
            ->assertSee('openDelete(JSON.parse', false)
            ->assertSee(':action="deleteStudy.destroy_url"', false)
            ->assertSee('id="add_study_series_id"', false);
    }

    public function test_series_studies_button_opens_manage_studies_filtered_by_that_series(): void
    {
        // Localized route (/manage-studies or /gerer-etudes), as the button builds it
        $url = route(__('nav.manage-studies.name'), ['series' => $this->series->id]);

        $this->actingAs($this->admin)->get('/gerer-serie') // The French address, as the button's address is built in French
            ->assertOk()
            ->assertSee('href="' . e($url) . '"', false);

        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertSee('<option value="' . $this->series->id . '" selected', false);
    }

    public function test_add_modal_book_follows_the_series_book(): void
    {
        $multiple = StudySeries::create(['name_en' => 'Psalms and Proverbs', 'name_fr' => 'Psaumes et Proverbes']); // "Multiple": no book
        // "book_id":"{id}" as @js writes it in the page (quotes escaped), without the surrounding braces
        $bookId = fn ($id) => \Illuminate\Support\Str::between((string) \Illuminate\Support\Js::from(['book_id' => (string) $id]), '{', '}');

        // Filtered by a series with a book: Add starts on that book, and the series -> book map drives later changes
        $this->actingAs($this->admin)->get(route(__('nav.manage-studies.name'), ['series' => $this->series->id]))
            ->assertOk()
            ->assertSee($bookId($this->john->id), false)
            ->assertSee('seriesBooks: ' . \Illuminate\Support\Js::from((object) [$this->series->id => (string) $this->john->id, $multiple->id => '']), false)
            ->assertSee("x-on:change=\"addStudy.book_id = seriesBooks[\$event.target.value] ?? ''\"", false);

        // Filtered by a "Multiple" series: "Select a book" (empty)
        $this->actingAs($this->admin)->get(route(__('nav.manage-studies.name'), ['series' => $multiple->id]))
            ->assertOk()
            ->assertDontSee($bookId($this->john->id), false);
    }

    public function test_update_saves_fields_and_replaces_only_uploaded_images(): void
    {
        $study = $this->studyWithImages();

        $this->actingAs($this->admin)
            ->from('/manage-studies')
            ->put(route('study.update', $study), [
                'study_series_id' => $this->series->id,
                'book_id' => $this->john->id,
                'bible_passage' => '3:1-15',
                'title_en' => 'New title',
                'title_fr' => '',
                'square' => UploadedFile::fake()->image('new.jpg'),
            ])
            ->assertRedirect('/manage-studies')
            ->assertSessionHas('status');

        $study->refresh();
        $this->assertSame('3:1-15', $study->bible_passage);
        $this->assertSame('New title', $study->title_en);
        $this->assertNull($study->title_fr); // Optional field cleared
        $this->assertSame('new.webp', $study->image_links['square']); // Uploaded name kept, saved as WebP (see ImageOptimizer)
        $this->assertSame('dt.jpg', $study->image_links['desktop']); // Not uploaded, kept

        $disk = Storage::disk('public');
        $disk->assertMissing($study->imageDirectory() . '/sq.jpg'); // Replaced file removed
        $disk->assertExists($study->imageDirectory() . '/new.webp');
    }

    public function test_uploaded_image_names_are_kept_made_safe_and_never_shared_between_slots(): void
    {
        $study = $this->studyWithImages();

        $this->actingAs($this->admin)
            ->from('/manage-studies')
            ->put(route('study.update', $study), [
                'study_series_id' => $this->series->id,
                'book_id' => $this->john->id,
                'bible_passage' => '3:1-21',
                'desktop' => UploadedFile::fake()->image('Jean 3 (Été).JPG'),
                'mobile' => UploadedFile::fake()->image('Jean 3 (Été).JPG'), // Same name as the desktop upload
                'square' => UploadedFile::fake()->image('sq.jpg'), // Same name as the file it replaces
            ])
            ->assertSessionHasNoErrors();

        $study->refresh();
        // Saved as WebP (see ImageOptimizer)
        $this->assertSame('jean_3_ete.webp', $study->image_links['desktop']);
        $this->assertSame('jean_3_ete-mobile.webp', $study->image_links['mobile']); // Desktop's file isn't overwritten
        $this->assertSame('sq.webp', $study->image_links['square']);

        $disk = Storage::disk('public');
        foreach (['jean_3_ete.webp', 'jean_3_ete-mobile.webp', 'sq.webp'] as $file) {
            $disk->assertExists($study->imageDirectory() . '/' . $file);
        }
        foreach (['dt.jpg', 'mb.jpg', 'sq.jpg'] as $file) {
            $disk->assertMissing($study->imageDirectory() . '/' . $file); // Replaced files removed
        }

        // The URL carries a version, so browsers fetch a replaced image even when its name didn't change
        $this->assertStringEndsWith('sq.webp?v=' . $study->updated_at->timestamp, $study->imageUrl('square'));
    }

    public function test_replacing_an_image_with_the_same_file_name_changes_its_url_version(): void
    {
        $study = $this->studyWithImages();
        $study->update(['image_links' => ['square' => 'sq.webp'] + $study->image_links]);
        $before = $study->imageUrl('square');

        $this->travel(5)->minutes();

        // Same name as before and no other change: image_links stays the same, yet the URL must change
        $this->actingAs($this->admin)
            ->from('/manage-studies')
            ->put(route('study.update', $study), [
                'study_series_id' => $this->series->id,
                'book_id' => $this->john->id,
                'bible_passage' => '3:1-21',
                'title_en' => $study->title_en,
                'title_fr' => $study->title_fr,
                'square' => UploadedFile::fake()->image('sq.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame($before, $study->refresh()->imageUrl('square'));
    }

    public function test_update_with_all_fields_empty_is_allowed(): void
    {
        $study = $this->studyWithImages();

        $this->actingAs($this->admin)
            ->put(route('study.update', $study), [])
            ->assertSessionHasNoErrors();

        $study->refresh();
        $this->assertNull($study->study_series_id);
        $this->assertNull($study->title_en);
    }

    public function test_changing_series_moves_the_image_and_document_folders(): void
    {
        $study = $this->studyWithImages();
        $attachment = $study->attachments()->create(['locale' => 'fr_CA', 'type' => 'lecture', 'filename' => 'jn_03.lec.fr', 'extension' => 'pdf']);
        Storage::disk('local')->put($attachment->storage_path, 'x');
        $oldDocumentPath = $attachment->storage_path;
        $oldDirectory = $study->imageDirectory();
        $otherSeries = StudySeries::create(['name_en' => 'Joshua', 'name_fr' => 'Josué']);

        $this->actingAs($this->admin)
            ->put(route('study.update', $study), ['study_series_id' => $otherSeries->id, 'book_id' => $this->john->id, 'bible_passage' => '3:1-21'])
            ->assertSessionHasNoErrors();

        $study->refresh();
        $disk = Storage::disk('public');
        $this->assertSame("images/joshua/jn_03.01-21", $study->imageDirectory());
        $disk->assertExists($study->imageDirectory() . '/sq.jpg');
        $disk->assertExists($study->imageDirectory() . '/mb.jpg');
        $this->assertFalse($disk->directoryExists($oldDirectory));

        // Documents follow, so the attachment still finds its file
        Storage::disk('local')->assertExists($attachment->fresh()->storage_path);
        Storage::disk('local')->assertMissing($oldDocumentPath);
        $this->assertSame("documents/joshua/jn_03.01-21/jn_03.lec.fr.pdf", $attachment->fresh()->storage_path);
    }

    public function test_documents_live_in_series_and_passage_folders(): void
    {
        $this->series->update(['dates' => '2026-04-01 to present']);
        $study = BibleStudy::create(['study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '4:43-5:15']);

        $this->assertSame('documents/john_2026/jn_04.43-05.15', $study->documentDirectory());
    }

    public function test_a_series_cannot_get_a_second_study_of_the_same_passage(): void
    {
        $existing = BibleStudy::create(['study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4-25']);

        // Same passage written differently: same folder, so refused
        $this->actingAs($this->admin)
            ->post(route('study.store'), ['study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4 - 25'])
            ->assertSessionHasErrors('bible_passage', null, 'createStudy');
        $this->assertSame(1, BibleStudy::count());

        // Another series is fine
        $otherSeries = StudySeries::create(['name_en' => '9-Step', 'name_fr' => '9 étapes']);
        $this->actingAs($this->admin)
            ->post(route('study.store'), ['study_series_id' => $otherSeries->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4-25'])
            ->assertSessionHasNoErrors();

        // Moving that study into the first series is refused too; saving the existing study unchanged is fine
        $other = BibleStudy::latest('id')->first();
        $this->actingAs($this->admin)
            ->put(route('study.update', $other), ['study_id' => $other->id, 'study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4-25'])
            ->assertSessionHasErrors('bible_passage', null, 'updateStudy');
        $this->actingAs($this->admin)
            ->put(route('study.update', $existing), ['study_id' => $existing->id, 'study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4-25'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_series_is_not_deleted_when_a_study_without_series_has_the_same_passage(): void
    {
        BibleStudy::create(['book_id' => $this->john->id, 'bible_passage' => '2:4-25']);
        BibleStudy::create(['study_series_id' => $this->series->id, 'book_id' => $this->john->id, 'bible_passage' => '2:4-25']);

        $this->actingAs($this->admin)
            ->delete(route('series.destroy', $this->series))
            ->assertSessionHas('error');

        $this->assertModelExists($this->series);
    }

    public function test_changing_series_dates_moves_the_image_and_document_folders(): void
    {
        $study = $this->studyWithImages();
        $attachment = $study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);
        Storage::disk('local')->put($attachment->storage_path, 'x');
        $this->series->update(['images' => ['desktop' => 'series-dt.jpg']]);
        Storage::disk('public')->put('images/john/series-dt.jpg', 'x');

        $this->actingAs($this->admin)
            ->put(route('series.update', $this->series), ['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $this->john->id, 'dates' => '2026-04-01 to present'])
            ->assertSessionHasNoErrors();

        Storage::disk('local')->assertExists('documents/john_2026/jn_03.01-21/jn_03.q.pdf');
        $this->assertFalse(Storage::disk('local')->directoryExists('documents/john'));
        Storage::disk('public')->assertExists('images/john_2026/series-dt.jpg');
        Storage::disk('public')->assertExists('images/john_2026/jn_03.01-21/sq.jpg');
        $this->assertFalse(Storage::disk('public')->directoryExists('images/john'));
    }

    public function test_invalid_update_uses_the_update_error_bag(): void
    {
        $study = $this->studyWithImages();

        $this->actingAs($this->admin)
            ->put(route('study.update', $study), ['book_id' => 999, 'study_id' => $study->id])
            ->assertSessionHasErrors('book_id', null, 'updateStudy');
    }

    public function test_store_creates_a_study_with_images(): void
    {
        $this->actingAs($this->admin)
            ->post(route('study.store'), [
                'study_series_id' => $this->series->id,
                'book_id' => $this->john->id,
                'bible_passage' => '4:1-26',
                'title_en' => 'The Woman at the Well',
                'desktop' => UploadedFile::fake()->image('d.png'),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $study = BibleStudy::firstOrFail();
        $this->assertSame('4:1-26', $study->bible_passage);
        $this->assertArrayNotHasKey('square', $study->image_links);
        Storage::disk('public')->assertExists($study->imageDirectory() . '/' . $study->image_links['desktop']);
    }

    public function test_invalid_store_uses_the_create_error_bag(): void
    {
        $this->actingAs($this->admin)
            ->post(route('study.store'), ['square' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('square', null, 'createStudy');

        $this->assertSame(0, BibleStudy::count());
    }

    public function test_destroy_deletes_study_attachments_and_images(): void
    {
        $study = $this->studyWithImages();
        $attachment = $study->attachments()->create(['locale' => 'en_CA', 'type' => 'lecture', 'filename' => 'jn_03', 'extension' => 'pdf']);
        Storage::disk('local')->put($attachment->storage_path, 'x');
        $documentDirectory = $study->documentDirectory();
        $directory = $study->imageDirectory();

        $this->actingAs($this->admin)
            ->delete(route('study.destroy', $study))
            ->assertSessionHas('status');

        $this->assertModelMissing($study);
        $this->assertDatabaseCount('study_attachments', 0);
        $this->assertFalse(Storage::disk('public')->directoryExists($directory));
        $this->assertFalse(Storage::disk('local')->directoryExists($documentDirectory));
    }

    public function test_deleting_a_series_moves_its_study_images_and_documents_to_no_series(): void
    {
        $study = $this->studyWithImages();
        $attachment = $study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);
        Storage::disk('local')->put($attachment->storage_path, 'x');

        $this->actingAs($this->admin)
            ->delete(route('series.destroy', $this->series))
            ->assertSessionHas('status');

        $study->refresh();
        $this->assertNull($study->study_series_id);

        $disk = Storage::disk('public');
        $disk->assertExists("images/no_series/jn_03.01-21/sq.jpg");
        $this->assertFalse($disk->directoryExists("images/john"));
        Storage::disk('local')->assertExists("documents/no_series/jn_03.01-21/jn_03.q.pdf");
        $this->assertFalse(Storage::disk('local')->directoryExists("documents/john"));
    }

    public function test_non_managers_cannot_change_studies(): void
    {
        $study = $this->studyWithImages();
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->actingAs($member)->put(route('study.update', $study), ['title_en' => 'Hacked'])->assertForbidden();
        $this->actingAs($member)->delete(route('study.destroy', $study))->assertForbidden();
        $this->actingAs($member)->post(route('study.store'), [])->assertForbidden();

        $this->assertSame('For God So Loved the World', $study->fresh()->title_en);
    }
}
