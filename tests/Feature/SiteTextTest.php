<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use App\Support\HeroImages;
use App\Support\SiteText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Words of search results and link previews: the home page's title and the site's description written on Manage Home
 * Page, and the next event named in the Events page's description.
 */
class SiteTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(HeroImages::DISK);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::ADMIN]);
    }

    private function description(string $text): string
    {
        return '<meta name="description" content="' . e($text) . '">';
    }

    private function event(array $attributes): Event
    {
        return Event::create([
            'title_en' => 'Christmas Worship',
            'title_fr' => 'Culte de Noël',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => now()->addDays(10)->setTime(11, 0),
            ...$attributes,
        ]);
    }

    public function test_without_texts_the_home_page_keeps_the_sites_own(): void
    {
        $this->get(route('home.en'))
            ->assertSee('<title>Montreal UBF</title>', false)
            ->assertSee('<meta property="og:title" content="Montreal UBF">', false)
            ->assertSee($this->description(__('seo.default_description', [], 'en_CA')), false);
    }

    public function test_the_texts_saved_show_on_the_home_page_in_each_language(): void
    {
        $this->actingAs($this->admin())
            ->put(route('site-text.update'), [
                'title_en' => "Bible study  for <b>students</b>\n",
                'title_fr' => "Étude biblique pour l'étudiant",
                'description_en' => 'Study the Bible with us.',
                'description_fr' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->get(route('home.en'))
            ->assertSee('<title>Montreal UBF | Bible study for students</title>', false)
            ->assertSee('<meta property="og:title" content="Montreal UBF | Bible study for students">', false)
            ->assertSee($this->description('Study the Bible with us.'), false)
            ->assertSee('<meta property="og:description" content="Study the Bible with us.">', false);

        // The French description was left empty: the site's own text
        $this->get(route('home'))
            ->assertSee('<title>' . e("CBU Montréal | Étude biblique pour l'étudiant") . '</title>', false)
            ->assertSee($this->description(__('seo.default_description', [], 'fr_CA')), false);

        // Pages with their own title and description keep them
        $this->get(route('about'))
            ->assertDontSee('Bible study for students')
            ->assertSee($this->description(__('seo.pages.about', [], 'en_CA')), false);

        // Partner websites receive the description too
        $this->getJson('/api/site')->assertJsonPath('data.description', [
            'en' => 'Study the Bible with us.',
            'fr' => __('seo.default_description', [], 'fr_CA'),
        ]);

        // And the form shows what was saved
        $this->get(route('manage-home-page'))->assertOk()->assertSee('Study the Bible with us.');
    }

    public function test_the_link_preview_image_is_described_until_it_changes(): void
    {
        $alt = fn (string $text) => '<meta property="og:image:alt" content="' . e($text) . '">';
        $disk = Storage::disk(HeroImages::DISK);

        // No slide chosen: the church photo, in each language
        $this->get(route('home.en'))->assertSee($alt(__('seo.default_image_alt', [], 'en_CA')), false);
        $this->get(route('home'))->assertSee($alt(__('seo.default_image_alt', [], 'fr_CA')), false);

        foreach (['wheel', 'church'] as $slug) {
            foreach (HeroImages::TYPES as $type) {
                $disk->put("home/{$slug}-{$type}.jpg", UploadedFile::fake()->image('slide.jpg', 1200, 675)->getContent());
            }
        }

        // A slide nobody has described: no tag
        $this->actingAs($this->admin())->post(route('hero-images.share', 'wheel'))->assertSessionHasNoErrors();
        $this->get(route('home.en'))->assertDontSee('og:image:alt', false);

        $texts = ['title_en' => 'Bible study', 'image_en' => 'Friends by the "big" wheel', 'image_fr' => "Des amis devant la roue, l'été"];
        $this->put(route('site-text.update'), $texts)->assertSessionHasNoErrors();
        $this->get(route('home.en'))->assertSee($alt($texts['image_en']), false);
        $this->get(route('home'))->assertSee($alt($texts['image_fr']), false);
        $this->get(route('manage-home-page'))->assertOk()->assertSee('site_image_en', false);

        // An event's page shows the event's own image, not this one
        $this->get(route('events.show', $this->event([])))->assertOk()->assertDontSee('og:image:alt', false);

        // Same slide chosen again: kept. Its desktop image replaced, or another slide chosen: cleared, the title stays
        $this->post(route('hero-images.share', 'wheel'));
        $this->assertSame($texts['image_en'], SiteText::all()['image_en']);

        $this->post(route('hero-images.store'), ['desktop' => UploadedFile::fake()->image('wheel-desktop.jpg', 1200, 675)])->assertSessionHasNoErrors();
        $this->assertNull(SiteText::all()['image_en']);

        $this->put(route('site-text.update'), $texts);
        $this->post(route('hero-images.share', 'church'));
        $this->assertNull(SiteText::all()['image_en']);
        $this->assertNull(SiteText::all()['image_fr']);
        $this->assertSame('Bible study', SiteText::all()['title_en']);
    }

    public function test_texts_too_long_are_refused(): void
    {
        $this->actingAs($this->admin())
            ->put(route('site-text.update'), [
                'title_en' => str_repeat('a', SiteText::MAX['title'] + 1),
                'description_fr' => str_repeat('é', SiteText::MAX['description'] + 1),
                'description_en' => str_repeat('é', SiteText::MAX['description']),
            ])
            ->assertSessionHasErrorsIn('saveSiteText', ['title_en', 'description_fr'])
            ->assertSessionDoesntHaveErrors('description_en', null, 'saveSiteText');

        Storage::disk(HeroImages::DISK)->assertMissing(SiteText::FILE);
    }

    public function test_only_management_roles_save_them(): void
    {
        $this->put(route('site-text.update'), ['title_en' => 'Hello'])->assertRedirect();

        $this->actingAs(User::factory()->create(['role' => Role::MEMBER]))
            ->put(route('site-text.update'), ['title_en' => 'Hello'])
            ->assertForbidden();

        Storage::disk(HeroImages::DISK)->assertMissing(SiteText::FILE);
    }

    public function test_the_events_page_description_names_the_next_event_open_to_everyone(): void
    {
        Event::query()->delete();
        $this->get(route('events'))->assertSee($this->description(__('seo.pages.events', [], 'en_CA')), false);

        // Sooner, but left out: past, members only, the weekly service, a group Bible study
        $this->event(['title_en' => 'Past', 'start_date' => now()->subDays(3)]);
        $this->event(['title_en' => 'Members', 'minimum_profile' => Role::MEMBER, 'start_date' => now()->addDay()]);
        $this->event(['title_en' => 'Service', 'category' => EventCategory::SUNDAY_SERVICE, 'start_date' => now()->addDay()]);
        $this->event(['title_en' => 'Group', 'category' => EventCategory::GBS_ONLINE, 'start_date' => now()->addDay()]);
        $this->get(route('events'))->assertSee($this->description(__('seo.pages.events', [], 'en_CA')), false);

        $this->event(['title_en' => 'Later', 'start_date' => now()->addDays(20)]);
        $next = $this->event([]);

        $this->get(route('events'))->assertSee($this->description(
            'Next event: Christmas Worship, ' . $next->start_date->locale('en_CA')->isoFormat('MMM D, YYYY')
            . '. Upcoming and past events of Montreal UBF: worship services, conferences and activities.'), false);

        // Same whatever the filters, and in French
        $this->get(route('events', ['show' => 'past']))->assertSee('Next event: Christmas Worship');
        $this->get(route('evenements'))->assertSee('Prochain événement : Culte de Noël, ' . $next->start_date->locale('fr_CA')->isoFormat('D MMM YYYY'));
    }
}
