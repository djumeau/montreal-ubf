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

    public function test_studies_with_a_question_sheet_are_open_to_search_engines(): void
    {
        $noindex = '<meta name="robots" content="noindex, nofollow">';

        // Nothing to open yet: kept out of search engines
        $this->get('/bible-studies/' . $this->study->id)->assertSee($noindex, false);

        // A lecture opens only with an account: still kept out
        $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'lecture', 'filename' => 'jn_03.lec', 'extension' => 'pdf']);
        $this->get('/bible-studies/' . $this->study->id)->assertSee($noindex, false);

        // A question sheet in either language opens both pages (they name each other in hreflang)
        $this->study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q.fr', 'extension' => 'pdf']);
        $this->get('/bible-studies/' . $this->study->id)->assertDontSee($noindex, false);
        $this->get('/etudes-bibliques/' . $this->study->id)->assertDontSee($noindex, false);
    }

    public function test_its_search_description_gives_the_passage_series_and_sheet_languages(): void
    {
        $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);

        $this->get('/bible-studies/' . $this->study->id)
            ->assertSee('<meta name="description" content="' . e('Bible study on 3:1–21 from the series The Gospel of John. Question sheet to download, in English. Montreal UBF.') . '"', false);

        $this->study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q.fr', 'extension' => 'pdf']);

        $this->get('/etudes-bibliques/' . $this->study->id)
            ->assertSee('<meta name="description" content="' . e("Étude biblique sur 3.1–21, série L'évangile de Jean. Feuille de questions à télécharger, en français et en anglais. CBU Montréal.") . '"', false);

        // No passage: its title
        $untitledPassage = BibleStudy::create(['title_en' => 'Be Strong']);
        $this->get('/bible-studies/' . $untitledPassage->id)
            ->assertSee('content="' . e(__('seo.study_description.title', ['title' => 'Be Strong'], 'en_CA')), false);
    }

    public function test_its_breadcrumb_trail_is_given_to_search_engines_once_it_is_indexable(): void
    {
        $jsonLd = function (string $url): ?array {
            $html = $this->get($url)->getContent();

            return preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match)
                ? json_decode($match[1], true)
                : null;
        };

        // Kept out of search engines: no breadcrumbs either
        $this->assertNull($jsonLd('/bible-studies/' . $this->study->id));

        $this->study->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q', 'extension' => 'pdf']);

        $this->assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Bible Studies', 'item' => route('bible-studies')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'The Gospel of John', 'item' => route('bible-studies', ['series' => $this->series->id])],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'A New Birth'],
            ],
        ], $jsonLd('/bible-studies/' . $this->study->id));

        // In French at the French address
        $french = $jsonLd('/etudes-bibliques/' . $this->study->id)['itemListElement'];
        $this->assertSame(['Études bibliques', "L'évangile de Jean", 'Une nouvelle naissance'], array_column($french, 'name'));
        $this->assertSame(route('etudes-bibliques', ['series' => $this->series->id]), $french[1]['item']);

        // A study without a series: the library, then the study
        $alone = BibleStudy::create(['title_en' => 'Be Strong']);
        $alone->attachments()->create(['locale' => 'en_CA', 'type' => 'question_sheet', 'filename' => 'be_strong.q', 'extension' => 'pdf']);
        $this->assertSame(['Bible Studies', 'Be Strong'], array_column($jsonLd('/bible-studies/' . $alone->id)['itemListElement'], 'name'));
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
        $this->travelTo('2026-12-08 10:00'); // A Tuesday: the study of this Sunday's service is featured

        Event::create([
            'category' => EventCategory::SUNDAY_SERVICE,
            'minimum_profile' => Role::GUEST,
            'bible_study_id' => $this->study->id,
            'start_date' => '2026-12-13 11:00',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="' . route('etudes-bibliques.visionner', $this->study->id) . '" class="hover:underline">Une nouvelle naissance</a>', false);
    }
}
