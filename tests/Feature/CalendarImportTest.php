<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Manage Schedule's Import Calendar Events modal: lists a week of the ministry's Google Calendar and adds its events to
 * the site. Google is never called: its answers are faked.
 */
class CalendarImportTest extends TestCase
{
    use RefreshDatabase;

    // Only signs the tests' sign-in requests (Http::fake answers them)
    private static ?array $keys = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-17 10:00'); // A Thursday: next week is December 20 to 26
        $this->withCredentials()->withCookie('locale', 'en_CA'); // withCredentials: JSON requests send the cookie too

        Storage::fake('local');
        config(['services.google_calendar' => ['id' => 'ministry@group.calendar.google.com', 'credentials' => 'google/calendar.json']]);

        self::$keys ??= $this->newKeys();
        Storage::disk('local')->put('google/calendar.json', json_encode(['client_email' => 'robot@example.com', 'private_key' => self::$keys['private']]));
    }

    private function newKeys(): array
    {
        // PHP on Windows needs to be told where an OpenSSL configuration is
        $config = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($config, "[req]\ndistinguished_name = dn\n[dn]\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $private, null, $options);
        unlink($config);

        return ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
    }

    private function google(array $items, int $status = 200): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'the-token']),
            'www.googleapis.com/*' => Http::response(['items' => $items], $status),
        ]);
    }

    private function entry(array $attributes = []): array
    {
        return array_merge([
            'id' => 'worship_20261220T160000Z',
            'status' => 'confirmed',
            'summary' => 'Sunday Worship Service',
            'start' => ['dateTime' => '2026-12-20T11:00:00-05:00'],
            'end' => ['dateTime' => '2026-12-20T13:00:00-05:00'],
        ], $attributes);
    }

    private function user(Role $role = Role::ELDER): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function add(string $id = 'worship_20261220T160000Z', array $data = [])
    {
        return $this->postJson(route('calendar-import.store'), $data + ['google_event_id' => $id, 'date' => '2026-12-20', 'minimum_profile' => 'elder']);
    }

    public function test_only_elders_and_administrators_use_it(): void
    {
        $this->google([$this->entry()]);
        $event = Event::create(['google_event_id' => 'x', 'category' => EventCategory::EVENT, 'start_date' => '2026-12-20 11:00']);

        $requests = [
            fn () => $this->getJson(route('calendar-import.index')),
            fn () => $this->add(),
            fn () => $this->deleteJson(route('calendar-import.destroy', $event), ['date' => '2026-12-20']),
        ];

        foreach ($requests as $request) {
            $request()->assertUnauthorized();
        }

        $this->actingAs($this->user(Role::LEADER));
        foreach ($requests as $request) {
            $request()->assertForbidden();
        }
        Http::assertNothingSent();
        $this->assertSame(1, Event::count());

        foreach ([Role::ELDER, Role::ADMIN] as $role) {
            $this->actingAs($this->user($role))->getJson(route('calendar-import.index'))->assertOk();
        }
    }

    public function test_the_button_and_the_modal_are_on_manage_schedule_but_not_on_the_public_schedule(): void
    {
        $this->actingAs($this->user())->get(route('manage-schedule'))->assertOk()
            ->assertSee('Import Calendar Events')->assertSee('importCalendar(', false)->assertSee("\$dispatch('open-import')", false);

        $this->get(route('bible-study-schedule'))->assertOk()->assertDontSee('open-import');
    }

    public function test_next_week_is_listed_with_the_calendar_read_as_the_service_account(): void
    {
        $this->google([
            $this->entry(['id' => 'before', 'start' => ['dateTime' => '2026-12-19T22:00:00-05:00'], 'end' => ['dateTime' => '2026-12-20T01:00:00-05:00']]),
            $this->entry(),
            $this->entry(['id' => 'gone', 'status' => 'cancelled']),
            $this->entry(['id' => 'party', 'summary' => 'Christmas Celebration', 'start' => ['date' => '2026-12-20'], 'end' => ['date' => '2026-12-21']]),
        ]);

        $this->actingAs($this->user())->getJson(route('calendar-import.index'))->assertOk()
            ->assertJsonPath('week.start', '2026-12-20')
            ->assertJsonPath('week.next', '2026-12-27')
            ->assertJsonPath('rows.*.google_event_id', ['party', 'worship_20261220T160000Z'])
            ->assertJsonPath('rows.0.time', 'All day')
            ->assertJsonPath('rows.1.day', 'Sunday, December 20th, 2026')
            ->assertJsonPath('rows.1.time', '11:00 AM – 1:00 PM')
            ->assertJsonPath('rows.1.added', false)
            ->assertJsonPath('rows.1.conflicts', []);

        // Signed in with a statement Google can check with the public key
        Http::assertSent(function (Request $request) {
            if (!str_starts_with($request->url(), 'https://oauth2.googleapis.com/token')) {
                return false;
            }
            $decode = fn (string $text) => base64_decode(strtr($text, '-_', '+/'));
            [$header, $claims, $signature] = explode('.', $request['assertion']);

            return openssl_verify("{$header}.{$claims}", $decode($signature), self::$keys['public'], OPENSSL_ALGO_SHA256) === 1
                && json_decode($decode($claims), true)['iss'] === 'robot@example.com';
        });
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'ministry%40group.calendar.google.com/events')
            && $request->hasHeader('Authorization', 'Bearer the-token')
            && $request['timeMin'] === '2026-12-20T00:00:00-05:00' && $request['timeMax'] === '2026-12-27T00:00:00-05:00');
    }

    public function test_google_is_asked_once_until_the_list_is_refreshed(): void
    {
        $this->google([$this->entry()]);
        $this->actingAs($this->user());

        $this->getJson(route('calendar-import.index'));
        $this->add()->assertOk();
        Http::assertSentCount(2); // Sign-in and list

        $this->getJson(route('calendar-import.index', ['refresh' => 1]))->assertOk();
        Http::assertSentCount(4);
    }

    public function test_an_event_is_added_once_and_hidden_below_the_chosen_profile(): void
    {
        $this->google([$this->entry()]);
        $this->actingAs($this->user());

        $this->add()->assertOk()->assertJsonPath('rows.0.added', true);
        $this->add()->assertOk();

        $event = Event::sole();
        $this->assertSame('Sunday Worship Service', $event->title_en);
        $this->assertSame(EventCategory::SUNDAY_SERVICE, $event->category);
        $this->assertSame(Role::ELDER, $event->minimum_profile);
        $this->assertSame('2026-12-20 11:00', $event->start_date->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 13:00', $event->end_date->format('Y-m-d H:i'));
        $this->assertTrue($event->has_end_date);
        $this->assertFalse($event->recurring);
    }

    public function test_times_given_in_another_zone_become_montreal_times(): void
    {
        $this->google([$this->entry(['start' => ['dateTime' => '2026-12-22T00:30:00Z'], 'end' => ['dateTime' => '2026-12-22T01:30:00Z']])]);
        $this->actingAs($this->user());
        $this->add()->assertOk();

        $this->assertSame('2026-12-21 19:30', Event::sole()->start_date->format('Y-m-d H:i'));
    }

    public function test_an_all_day_event_starts_at_nine_and_can_be_changed_afterwards(): void
    {
        $this->google([
            $this->entry(['id' => 'party', 'summary' => 'Christmas Celebration', 'start' => ['date' => '2026-12-20'], 'end' => ['date' => '2026-12-21']]),
            $this->entry(['id' => 'camp', 'summary' => 'Winter camp', 'start' => ['date' => '2026-12-22'], 'end' => ['date' => '2026-12-25']]),
        ]);
        $this->actingAs($this->user());
        $this->add('party')->assertOk();
        $this->add('camp')->assertOk();

        $party = Event::firstWhere('google_event_id', 'party');
        $this->assertSame('2026-12-20 09:00', $party->start_date->format('Y-m-d H:i'));
        $this->assertNull($party->end_date);
        $this->assertSame('2026-12-24 17:00', Event::firstWhere('google_event_id', 'camp')->end_date->format('Y-m-d H:i'));

        $this->put(route('schedule.update', $party), ['category' => 'event', 'title_en' => 'Christmas Celebration', 'date' => '2026-12-20',
            'start_time' => '14:00', 'end_time' => '17:00', 'minimum_profile' => 'guest'])->assertSessionHasNoErrors();

        $party->refresh();
        $this->assertSame('2026-12-20 14:00', $party->start_date->format('Y-m-d H:i'));
        $this->assertSame('party', $party->google_event_id); // Still known as imported
    }

    #[DataProvider('places')]
    public function test_places_and_types(array $entry, string $category, ?string $location): void
    {
        $this->google([$this->entry($entry)]);
        $this->actingAs($this->user());
        $this->add()->assertOk()->assertDontSee('pwd=', false);

        $event = Event::sole();
        $this->assertSame($category, $event->category->value);
        $this->assertSame($location, $event->location);
        $this->assertNull($event->description_en);
    }

    public static function places(): array
    {
        $link = 'https://us02web.zoom.us/j/123?pwd=abc';
        $html = 'Zoom<br><a href="' . $link . '" target="_blank">https://us02web.zoom.us/j/<wbr />123?pwd=<wbr />abc</a>';

        return [
            'zoom, link in the description' => [['summary' => 'Weekly Bible study', 'location' => 'zoom', 'description' => $html], 'gbs_online', $link],
            'zoom meeting' => [['summary' => 'Prayer', 'location' => 'Zoom meeting', 'description' => "zoom\n{$link}"], 'event', $link],
            'link as the location' => [['summary' => 'French Bible study', 'location' => $link], 'gbs_online', $link],
            'a real place' => [['summary' => 'Group Bible Study', 'location' => 'Webster Library, Concordia'], 'gbs_in_person', 'Webster Library, Concordia'],
            'no location, link in the description' => [['description' => $html], 'sunday_service', null],
            'worship service on another day' => [['start' => ['dateTime' => '2026-12-24T19:00:00-05:00'], 'end' => ['dateTime' => '2026-12-24T20:00:00-05:00']], 'event', null],
        ];
    }

    public function test_conflicts_name_the_events_of_the_site_and_do_not_block(): void
    {
        $this->google([
            $this->entry(['id' => 'party', 'start' => ['date' => '2026-12-20'], 'end' => ['date' => '2026-12-21']]),
            $this->entry(),
            $this->entry(['id' => 'lunch', 'start' => ['dateTime' => '2026-12-20T13:00:00-05:00'], 'end' => ['dateTime' => '2026-12-20T14:00:00-05:00']]),
        ]);
        Event::create(['title_en' => 'Service', 'category' => EventCategory::SUNDAY_SERVICE, 'start_date' => '2026-12-20 11:30']);
        $this->actingAs($this->user());

        $conflict = ['Service (11:30 AM – 1:00 PM)'];
        $this->getJson(route('calendar-import.index'))
            ->assertJsonPath('rows.0.conflicts', $conflict) // All day: the same day
            ->assertJsonPath('rows.1.conflicts', $conflict)
            ->assertJsonPath('rows.2.conflicts', []); // Starts when the service ends

        $this->add()->assertOk()->assertJsonPath('rows.1.added', true);
    }

    public function test_an_imported_event_is_removed_but_not_one_made_by_hand(): void
    {
        $this->google([$this->entry()]);
        $this->actingAs($this->user());
        $url = $this->add()->json('rows.0.destroy_url');

        $this->deleteJson($url, ['date' => '2026-12-20'])->assertOk()->assertJsonPath('rows.0.added', false);
        $this->assertSame(0, Event::count());

        $byHand = Event::create(['category' => EventCategory::EVENT, 'start_date' => '2026-12-20 11:00']);
        $this->deleteJson(route('calendar-import.destroy', $byHand), ['date' => '2026-12-20'])->assertNotFound();
        $this->assertModelExists($byHand);
    }

    public function test_an_event_no_longer_in_the_calendar_is_not_added(): void
    {
        $this->google([]);
        $this->actingAs($this->user());

        $this->add()->assertNotFound()->assertJsonPath('message', 'This event is no longer in Google Calendar. Refresh the list.');
        $this->add(data: ['minimum_profile' => 'nobody'])->assertUnprocessable();
        $this->assertSame(0, Event::count());
    }

    public function test_google_refusing_or_not_set_up_is_said_and_changes_nothing(): void
    {
        $this->google([], 403);
        $this->actingAs($this->user());
        $event = Event::create(['google_event_id' => 'x', 'category' => EventCategory::EVENT, 'start_date' => '2026-12-20 11:00']);

        $this->getJson(route('calendar-import.index'))->assertStatus(502)->assertJsonPath('message', 'Google Calendar could not be reached.');
        $this->deleteJson(route('calendar-import.destroy', $event), ['date' => '2026-12-20'])->assertStatus(502);
        $this->assertModelExists($event);

        Storage::disk('local')->delete('google/calendar.json');
        $this->getJson(route('calendar-import.index'))->assertStatus(502)
            ->assertJsonPath('message', "Google Calendar isn't connected to the website yet.");
    }

    public function test_copying_an_imported_event_to_the_next_week_makes_one_by_hand(): void
    {
        $event = Event::create(['google_event_id' => 'x', 'category' => EventCategory::EVENT, 'start_date' => '2026-12-20 11:00', 'recurring' => true]);

        $this->actingAs($this->user())->post(route('schedule.copy-week', ['date' => '2026-12-20']))->assertSessionHasNoErrors();

        $this->assertNull(Event::whereKeyNot($event->id)->sole()->google_event_id);
    }
}
