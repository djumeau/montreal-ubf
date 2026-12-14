<?php

namespace Tests\Feature\Api;

use App\Enums\EventCategory;
use App\Enums\PrayerCategory;
use App\Enums\Role;
use App\Models\ApiClient;
use App\Models\Event;
use App\Models\PrayerTopic;
use App\Support\HeroImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FeedApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $topic = fn (string $text, Role $role, array $attributes = []) => PrayerTopic::create(array_merge([
            'topic_en' => $text,
            'topic_fr' => "$text (fr)",
            'category' => PrayerCategory::GENERAL,
            'min_role' => $role,
        ], $attributes));

        $public = $topic('Public topic', Role::GUEST, ['position' => 1]);
        $topic('Public subtopic', Role::GUEST, ['parent_id' => $public->id]);
        $topic('User subtopic', Role::USER, ['parent_id' => $public->id]);
        $topic('User topic', Role::USER, ['position' => 5]);
        $topic('Member subtopic', Role::MEMBER, ['parent_id' => $public->id]);
        $topic('Member topic', Role::MEMBER, ['position' => 2]);
        $topic('Elder topic', Role::ELDER, ['position' => 3]);
        $topic('Admin topic', Role::ADMIN, ['position' => 4]);

        $event = fn (string $title, Role $role, array $attributes = []) => Event::create(array_merge([
            'title_en' => $title,
            'title_fr' => "$title (fr)",
            'category' => EventCategory::EVENT,
            'minimum_profile' => $role,
            'start_date' => now()->addWeek(),
        ], $attributes));

        $event('Public event', Role::GUEST, ['location' => 'Montreal UBF, 2627 rue Ryde', 'contact_email' => 'leader@example.com']);
        $event('Member event', Role::MEMBER);
        $event('Zoom event', Role::GUEST, ['location' => 'https://us02web.zoom.us/j/1234567890']);
        $event('Past event', Role::GUEST, ['start_date' => now()->subWeek()]);
        $event('Group Bible study', Role::GUEST, ['category' => EventCategory::GBS_IN_PERSON]);
    }

    /**
     * A client with that max role, and its token (sent as "Authorization: Bearer ...").
     */
    private function token(Role $maxRole): string
    {
        return ApiClient::create(['name' => 'www site', 'max_role' => $maxRole])->createToken('api')->plainTextToken;
    }

    private function topicTexts(TestResponse $response): array
    {
        return collect($response->json('data'))->pluck('topic.en')->all();
    }

    /**
     * Forget the client found by the previous request, so the next one is looked up again, as a separate request would be.
     */
    private function newRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_without_a_token_only_guest_content_is_sent(): void
    {
        $response = $this->getJson('/api/prayer-topics')->assertOk()->assertJsonPath('meta.role', 'guest');

        $this->assertSame(['Public topic'], $this->topicTexts($response));
        $this->assertSame(['Public subtopic'], collect($response->json('data.0.subtopics'))->pluck('topic.en')->all());
    }

    public function test_prayer_topics_are_only_public_ones_whatever_the_token(): void
    {
        // Only Guest topics: those for the User role and above stay within the church ministry
        $response = $this->withToken($this->token(Role::ADMIN))->getJson('/api/prayer-topics?role=admin')
            ->assertOk()
            ->assertJsonPath('meta.role', 'guest');

        $this->assertSame(['Public topic'], $this->topicTexts($response));
        $this->assertSame(['Public subtopic'], collect($response->json('data.0.subtopics'))->pluck('topic.en')->all());
        foreach (['User', 'Member', 'Elder', 'Admin'] as $level) {
            $this->assertStringNotContainsString($level, $response->getContent());
        }
    }

    public function test_a_token_receives_events_up_to_its_max_role(): void
    {
        $response = $this->withToken($this->token(Role::ELDER))->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('meta.role', 'elder');

        $this->assertContains('Member event', collect($response->json('data'))->pluck('title.en')->all());
    }

    public function test_asking_for_a_role_above_the_max_role_is_capped(): void
    {
        $this->withToken($this->token(Role::MEMBER))->getJson('/api/events?role=admin')
            ->assertJsonPath('meta.role', 'member');
    }

    public function test_a_token_can_ask_for_a_lower_role(): void
    {
        $response = $this->withToken($this->token(Role::ELDER))->getJson('/api/events?role=guest')
            ->assertJsonPath('meta.role', 'guest');

        $this->assertNotContains('Member event', collect($response->json('data'))->pluck('title.en')->all());
    }

    public function test_an_invalid_token_is_refused_instead_of_answered_as_guest(): void
    {
        $this->withToken('1|not-a-real-token')->getJson('/api/events')->assertUnauthorized();
    }

    public function test_a_revoked_client_is_refused(): void
    {
        $token = $this->token(Role::ELDER);

        Artisan::call('api-client:revoke', ['name' => 'www site']);

        $this->withToken($token)->getJson('/api/events')->assertUnauthorized();
    }

    public function test_creating_the_client_again_replaces_its_token(): void
    {
        Artisan::call('api-client:create', ['name' => 'www site', '--role' => 'elder']);
        $old = trim(collect(explode("\n", trim(Artisan::output())))->last());

        $this->withToken($old)->getJson('/api/events')->assertOk();
        $this->newRequest();

        Artisan::call('api-client:create', ['name' => 'www site', '--role' => 'member']);

        $this->assertSame(1, ApiClient::count());
        $this->assertSame(Role::MEMBER, ApiClient::first()->max_role);
        $this->withToken($old)->getJson('/api/events')->assertUnauthorized();
    }

    public function test_an_unknown_role_is_refused_by_the_command(): void
    {
        $this->assertSame(1, Artisan::call('api-client:create', ['name' => 'www site', '--role' => 'pastor']));
        $this->assertSame(0, ApiClient::count());
    }

    public function test_events_follow_the_role_and_the_events_page(): void
    {
        $guest = collect($this->getJson('/api/events')->assertOk()->json('data'))->pluck('title.en');
        $this->assertEqualsCanonicalizing(['Public event', 'Zoom event'], $guest->all()); // No past events, no group Bible studies

        $member = collect($this->withToken($this->token(Role::MEMBER))->getJson('/api/events')->json('data'))->pluck('title.en');
        $this->assertContains('Member event', $member->all());

        $this->newRequest();
        $past = collect($this->withoutToken()->getJson('/api/events?when=past')->json('data'))->pluck('title.en');
        $this->assertSame(['Past event'], $past->all());
    }

    public function test_events_never_send_contact_emails_or_zoom_links(): void
    {
        $response = $this->getJson('/api/events')->assertOk();

        $this->assertStringNotContainsString('leader@example.com', $response->getContent());
        $this->assertStringNotContainsString('zoom.us', $response->getContent());

        $zoom = collect($response->json('data'))->firstWhere('title.en', 'Zoom event');
        $this->assertTrue($zoom['online']);
        $this->assertNull($zoom['location']);
    }

    public function test_the_site_sends_its_name_home_pages_and_the_church_photo_when_no_image_is_chosen(): void
    {
        Storage::fake(HeroImages::DISK);

        $this->getJson('/api/site')
            ->assertOk()
            ->assertJsonPath('data.name', ['en' => 'Montreal UBF', 'fr' => 'CBU Montréal'])
            ->assertJsonPath('data.url', ['en' => route('home.en'), 'fr' => route('home')])
            ->assertJsonPath('data.image.url', asset(HeroImages::DEFAULT_IMAGE))
            ->assertJsonPath('meta.role', 'guest');
    }

    public function test_the_site_sends_the_image_chosen_for_link_previews(): void
    {
        Storage::fake(HeroImages::DISK);
        UploadedFile::fake()->image('sunset-desktop.jpg', 1920, 1080)->storeAs(HeroImages::DIRECTORY, 'sunset-desktop.jpg', HeroImages::DISK);
        HeroImages::setShareSlug('sunset');

        $image = $this->getJson('/api/site')->assertOk()->json('data.image');

        $this->assertStringContainsString('/private/home/share-image.jpg?v=', $image['url']);
        $this->assertSame([HeroImages::SHARE_WIDTH, HeroImages::SHARE_HEIGHT], [$image['width'], $image['height']]);

        // Open to anyone, and the same picture as the home page's link preview
        $this->get($image['url'])->assertOk();
        $this->get(route('home'))->assertSee('<meta property="og:image" content="' . $image['url'] . '">', false);
    }

    public function test_event_times_are_sent_as_montreal_clock_times(): void
    {
        Event::query()->delete();
        Event::create([
            'title_en' => 'Christmas',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => now()->addYear()->setMonth(12)->setDay(13)->setTime(11, 0),
        ]);

        $this->assertStringEndsWith('T11:00:00-05:00', $this->getJson('/api/events')->json('data.0.start'));
    }
}
