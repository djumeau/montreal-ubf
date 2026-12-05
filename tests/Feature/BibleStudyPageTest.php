<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Bible study's own page (/bible-studies/{id}, /etudes-bibliques/{id}): its banner, passage and series, its downloads
 * in the page's language with the library's rules, and the previous / next study of its series.
 */
class BibleStudyPageTest extends TestCase
{
    use RefreshDatabase;

    private StudySeries $series;

    private BibleStudy $study;

    protected function setUp(): void
    {
        parent::setUp();

        $this->series = StudySeries::create(['name_en' => 'The Gospel of John', 'name_fr' => "L'évangile de Jean"]);
        $this->study = $this->study('3:1-21', 'A New Birth', 'Une nouvelle naissance');
    }

    private function study(string $passage, string $titleEn, string $titleFr): BibleStudy
    {
        return BibleStudy::create(['study_series_id' => $this->series->id, 'bible_passage' => $passage, 'title_en' => $titleEn, 'title_fr' => $titleFr]);
    }

    public function test_it_shows_the_study_its_series_and_a_way_back(): void
    {
        $this->get('/bible-studies/' . $this->study->id)
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('A New Birth')
            ->assertSee('3:1–21')
            ->assertSee('Series: The Gospel of John')
            ->assertSee('/bible-studies?series=' . $this->series->id, false)
            ->assertSee(route('bible-studies'), false);

        // In French at the French address
        $this->get('/etudes-bibliques/' . $this->study->id)
            ->assertOk()
            ->assertSee('Une nouvelle naissance')
            ->assertSee('/etudes-bibliques?series=' . $this->series->id, false);
    }

    public function test_downloads_are_those_of_the_page_language(): void
    {
        $english = $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);
        $french = $this->study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q.fr', 'extension' => 'docx']);

        $this->get('/bible-studies/' . $this->study->id)
            ->assertSee('Downloads')
            ->assertSee(route('attachments.show', $english), false)
            ->assertDontSee(route('attachments.show', $french), false);

        $this->get('/etudes-bibliques/' . $this->study->id)
            ->assertSee('Téléchargements')
            ->assertSee(route('attachments.show', $french), false)
            ->assertDontSee(route('attachments.show', $english), false);
    }

    public function test_lectures_open_from_the_user_role_up_and_visitors_are_told_so(): void
    {
        $sheet = $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);
        $lecture = $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'lecture', 'filename' => 'jn_03.lec', 'extension' => 'pdf']);

        $this->get('/bible-studies/' . $this->study->id)
            ->assertSee(route('attachments.show', $sheet), false)
            ->assertDontSee(route('attachments.show', $lecture), false)
            ->assertSee('1 more file (lecture or other) opens with a User account.');

        $this->actingAs(User::factory()->create(['role' => Role::USER]))
            ->get('/bible-studies/' . $this->study->id)
            ->assertSee(route('attachments.show', $lecture), false)
            ->assertDontSee('opens with a User account');
    }

    public function test_without_files_in_its_language_it_points_to_the_other_language(): void
    {
        $this->study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q.fr', 'extension' => 'pdf']);

        $this->get('/bible-studies/' . $this->study->id)
            ->assertSee('No files in English for this study yet.')
            ->assertSee('/etudes-bibliques/' . $this->study->id, false);
    }

    public function test_previous_and_next_studies_of_the_series(): void
    {
        $next = $this->study('3:22-36', 'More of Him', 'Plus de lui');
        $other = StudySeries::create(['name_en' => 'Joshua', 'name_fr' => 'Josué']);
        $elsewhere = BibleStudy::create(['study_series_id' => $other->id, 'title_en' => 'Be Strong']);

        // First of its series: a Next link only
        $this->get('/bible-studies/' . $this->study->id)
            ->assertSee('Next')
            ->assertSee('/bible-studies/' . $next->id, false)
            ->assertDontSee('fa-chevron-left')
            ->assertDontSee('/bible-studies/' . $elsewhere->id, false);

        // Last of its series: a Previous link only, in the page's language
        $this->get('/etudes-bibliques/' . $next->id)
            ->assertSee('Précédente')
            ->assertSee('/etudes-bibliques/' . $this->study->id, false)
            ->assertDontSee('fa-chevron-right');
    }

    public function test_its_banner_image_is_fetched_early_and_an_unknown_study_is_not_found(): void
    {
        $html = $this->get('/bible-studies/' . $this->study->id)->getContent();
        $head = substr($html, 0, strpos($html, '</head>'));

        $this->assertStringContainsString('rel="preload" as="image" href="' . e($this->study->imageUrl('mobile')) . '"', $head);

        $this->get('/bible-studies/999999')->assertNotFound();
    }

    public function test_library_cards_link_to_the_study_page(): void
    {
        $html = $this->get('/bible-studies?series=' . $this->series->id)->assertOk()->getContent();

        // The title, and the image (out of the keyboard order: the title is the same link)
        $this->assertSame(2, substr_count($html, 'href="' . route('bible-studies.show', $this->study->id) . '"'));
        $this->assertStringContainsString('href="' . route('bible-studies.show', $this->study->id) . '" tabindex="-1" aria-hidden="true"', $html);

        $this->get('/etudes-bibliques?series=' . $this->series->id)
            ->assertSee('href="' . route('etudes-bibliques.visionner', $this->study->id) . '"', false);
    }

    public function test_the_home_page_study_links_to_its_page(): void
    {
        Event::create([
            'category' => EventCategory::SUNDAY_SERVICE,
            'minimum_profile' => Role::GUEST,
            'bible_study_id' => $this->study->id,
            'start_date' => now()->addDays(3)->setTime(11, 0),
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="' . route('etudes-bibliques.visionner', $this->study->id) . '" class="hover:underline">Une nouvelle naissance</a>', false);
    }
}
