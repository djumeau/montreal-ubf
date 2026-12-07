<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\BibleStudy;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /sitemap.xml: the pages search engines may index, in both languages, each with its other language version.
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::create(array_merge([
            'title_en' => 'Conference',
            'title_fr' => 'Conférence',
            'category' => EventCategory::CONFERENCE,
            'minimum_profile' => Role::GUEST,
            'start_date' => now()->addWeek(),
        ], $attributes));
    }

    public function test_the_sitemap_is_valid_xml_listing_the_public_pages_in_both_languages(): void
    {
        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($response->getContent()), 'The sitemap is not valid XML');

        foreach (['home', 'home.en', 'apropos', 'about', 'evenements', 'events', 'nous-joindre', 'contact'] as $name) {
            $response->assertSee('<loc>' . route($name) . '</loc>', false);
        }

        // Each page gives its other language version, French being the default one
        $response->assertSee('<xhtml:link rel="alternate" hreflang="en-CA" href="' . route('about') . '"/>', false)
            ->assertSee('<xhtml:link rel="alternate" hreflang="x-default" href="' . route('apropos') . '"/>', false);
    }

    public function test_public_events_are_listed_in_both_languages_and_the_others_are_not(): void
    {
        $public = $this->event();
        $membersOnly = $this->event(['minimum_profile' => Role::MEMBER]);
        $groupStudy = $this->event(['category' => EventCategory::GBS_IN_PERSON]); // No public page

        $this->get('/sitemap.xml')
            ->assertSee('<loc>' . route('evenements.show', $public) . '</loc>', false)
            ->assertSee('<loc>' . route('events.show', $public) . '</loc>', false)
            ->assertSee('<lastmod>' . $public->updated_at->toAtomString() . '</lastmod>', false)
            ->assertDontSee(route('events.show', $membersOnly) . '<', false)
            ->assertDontSee(route('events.show', $groupStudy) . '<', false);
    }

    public function test_bible_studies_with_a_question_sheet_are_listed_in_both_languages(): void
    {
        $study = BibleStudy::create(['title_en' => 'A New Birth', 'title_fr' => 'Une nouvelle naissance']);
        $study->attachments()->create(['locale' => 'fr_CA', 'type' => 'question_sheet', 'filename' => 'jn_03.q.fr', 'extension' => 'pdf']);

        $this->get('/sitemap.xml')
            ->assertSee('<loc>' . route('etudes-bibliques.visionner', $study->id) . '</loc>', false)
            ->assertSee('<loc>' . route('bible-studies.show', $study->id) . '</loc>', false)
            ->assertSee('<xhtml:link rel="alternate" hreflang="en-CA" href="' . route('bible-studies.show', $study->id) . '"/>', false)
            ->assertSee('<lastmod>' . $study->updated_at->toAtomString() . '</lastmod>', false);
    }

    public function test_pages_kept_out_of_search_engines_are_not_listed(): void
    {
        $titleOnly = BibleStudy::create(['title_en' => 'In Him was life']);
        $lectureOnly = BibleStudy::create(['title_en' => 'The Word became flesh']);
        $lectureOnly->attachments()->create(['locale' => 'en_CA', 'type' => 'lecture', 'filename' => 'jn_01.lec', 'extension' => 'pdf']);

        // Study pages stay noindex without a question sheet: nothing there a visitor could open
        $this->get('/sitemap.xml')
            ->assertDontSee(route('bible-studies.show', $titleOnly->id) . '<', false)
            ->assertDontSee(route('bible-studies.show', $lectureOnly->id) . '<', false)
            ->assertDontSee(route('login'), false)
            ->assertDontSee(route('dashboard'), false);
    }
}
