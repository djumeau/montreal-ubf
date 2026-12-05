<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Event pages give search engines the event's details as JSON-LD (Event::structuredData(), printed by the seo
 * component): dates in Montreal time, the place, images and description. Public events only.
 */
class EventStructuredDataTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::create(array_merge([
            'title_en' => 'Christmas 2026',
            'title_fr' => 'Noël 2026',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => '2026-12-13 11:00:00',
            'location' => 'Montreal UBF, 2627 rue Ryde, Montréal, QC, H3K 1R7',
        ], $attributes));
    }

    /**
     * The page's JSON-LD block, decoded; null when the page has none.
     */
    private function structuredData(TestResponse $response): ?array
    {
        $found = preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $matches);

        return $found ? json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR) : null;
    }

    public function test_a_public_event_page_gives_its_dates_in_montreal_time_and_its_place(): void
    {
        $event = $this->event(['has_end_date' => true, 'end_date' => '2026-12-13 15:00:00']);

        $data = $this->structuredData($this->get(route('evenements.show', $event))->assertOk());

        $this->assertSame('Event', $data['@type']);
        $this->assertSame('Noël 2026', $data['name']);
        $this->assertSame('2026-12-13T11:00:00-05:00', $data['startDate']); // As entered, winter time
        $this->assertSame('2026-12-13T15:00:00-05:00', $data['endDate']);
        $this->assertSame('https://schema.org/OfflineEventAttendanceMode', $data['eventAttendanceMode']);
        $this->assertSame(
            ['@type' => 'Place', 'name' => 'Montreal UBF', 'address' => '2627 rue Ryde, Montréal, QC, H3K 1R7'],
            $data['location'],
        );
        $this->assertSame(route('evenements.show', $event), $data['url']);
        $this->assertSame('CBU Montréal', $data['organizer']['name']);
        $this->assertSame([ // No images of its own: the default events images, in each size
            asset('storage/images/events/events-desktop.jpg'),
            asset('storage/images/events/events-mobile.jpg'),
            asset('storage/images/events/events-square.jpg'),
        ], $data['image']);
    }

    public function test_the_english_page_gives_the_english_name_and_summer_time(): void
    {
        $event = $this->event([
            'title_en' => 'CBFE 2026 - Jesus is the Answer',
            'category' => EventCategory::CONFERENCE,
            'start_date' => '2026-07-23 19:00:00',
            'has_end_date' => true,
            'end_date' => '2026-07-26 13:00:00',
        ]);

        $data = $this->structuredData($this->get(route('events.show', $event))->assertOk());

        $this->assertSame('CBFE 2026 - Jesus is the Answer', $data['name']);
        $this->assertSame('2026-07-23T19:00:00-04:00', $data['startDate']);
        $this->assertSame('2026-07-26T13:00:00-04:00', $data['endDate']);
        $this->assertSame('Montreal UBF', $data['organizer']['name']);
        $this->assertSame(route('events.show', $event), $data['url']);
    }

    public function test_an_event_without_an_end_time_gives_no_end(): void
    {
        $data = $this->structuredData($this->get(route('evenements.show', $this->event())));

        $this->assertArrayNotHasKey('endDate', $data); // Not the schedule's default length
    }

    public function test_an_event_without_a_location_takes_place_at_the_church(): void
    {
        $event = $this->event(['location' => null]);

        $this->assertSame(
            ['@type' => 'Place', 'name' => 'CBU Montréal', 'address' => '2627 rue Ryde, Montréal, QC, H3K 1R7'],
            $this->structuredData($this->get(route('evenements.show', $event)))['location'],
        );
        $this->assertSame('Montreal UBF', $this->structuredData($this->get(route('events.show', $event)))['location']['name']);
    }

    public function test_an_event_on_zoom_is_online_and_never_gives_its_link(): void
    {
        $event = $this->event(['location' => 'https://us02web.zoom.us/j/1234567890']);

        $response = $this->get(route('events.show', $event));
        $data = $this->structuredData($response);

        $this->assertSame('https://schema.org/OnlineEventAttendanceMode', $data['eventAttendanceMode']);
        $this->assertSame(['@type' => 'VirtualLocation', 'url' => route('events.show', $event)], $data['location']);
        $this->assertStringNotContainsString('zoom.us', json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    public function test_the_description_is_plain_text_and_cannot_end_the_block(): void
    {
        $event = $this->event(['description_en' => '<p>Carols &amp; <strong>lunch</strong></p></script><script>alert(1)</script>']);

        $response = $this->get(route('events.show', $event));

        // SafeHtml or strip_tags removes the tags; whatever is left, the page holds a single, valid JSON-LD block
        $this->assertSame(1, substr_count($response->getContent(), 'application/ld+json'));
        $this->assertStringStartsWith('Carols & lunch', $this->structuredData($response)['description']);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_an_event_for_members_only_gives_no_details(): void
    {
        $event = $this->event(['minimum_profile' => Role::MEMBER]);

        $response = $this->actingAs(User::factory()->create(['role' => Role::MEMBER]))
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->assertNull($this->structuredData($response));
    }

    public function test_other_pages_give_no_details(): void
    {
        $this->event();

        $this->assertNull($this->structuredData($this->get(route('events'))->assertOk()));
        $this->assertNull($this->structuredData($this->get(route('home'))->assertOk()));
    }
}
