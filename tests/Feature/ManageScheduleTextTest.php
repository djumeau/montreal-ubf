<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manage Schedule's Description and summary modal saves an event's description and post-event summary (English and
 * French) as rich text, cleaned to the tags the event page shows.
 */
class ManageScheduleTextTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::create(array_merge([
            'title_en' => 'Christmas 2026',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => '2026-12-13 11:00',
        ], $attributes));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::ADMIN]);
    }

    public function test_the_four_texts_are_saved(): void
    {
        $event = $this->event();

        $this->actingAs($this->admin())
            ->put(route('schedule.text.update', $event), [
                'description_en' => '<p>A <strong>Christmas</strong> service, then lunch.</p><ul><li>Choir</li><li>Lunch</li></ul>',
                'description_fr' => '<p>Un culte de <em>Noël</em>, puis un dîner.</p>',
                'post_event_summary_en' => '<p>Thank you for coming!</p>',
                'post_event_summary_fr' => '<p>Merci d’être venus !</p>',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Description et résumé de Christmas 2026 enregistrés.'); // French: the site's default language

        $event->refresh();
        $this->assertSame('<p>A <strong>Christmas</strong> service, then lunch.</p><ul><li>Choir</li><li>Lunch</li></ul>', $event->description_en);
        $this->assertSame('<p>Un culte de <em>Noël</em>, puis un dîner.</p>', $event->description_fr);
        $this->assertSame('<p>Thank you for coming!</p>', $event->post_event_summary_en);
        $this->assertSame('<p>Merci d’être venus !</p>', $event->post_event_summary_fr);
    }

    public function test_tags_the_event_page_does_not_show_are_removed_when_saved(): void
    {
        $event = $this->event();

        $this->actingAs($this->admin())->put(route('schedule.text.update', $event), [
            'description_en' => '<p style="color:red" onclick="steal()">Hello <a href="https://ubf.org" target="_blank">UBF</a></p>'
                . '<script>alert(1)</script><div>Welcome</div>',
        ])->assertSessionHasNoErrors();

        // Links open in a new tab, as SafeHtml makes them
        $this->assertSame('<p>Hello <a href="https://ubf.org" target="_blank" rel="noopener noreferrer">UBF</a></p>Welcome',
            $event->refresh()->description_en);
    }

    public function test_an_empty_editor_saves_no_text(): void
    {
        $event = $this->event(['description_en' => '<p>Old text</p>', 'post_event_summary_fr' => '<p>Ancien résumé</p>']);

        // What a browser editor holds once emptied, and an untouched empty field
        $this->actingAs($this->admin())->put(route('schedule.text.update', $event), [
            'description_en' => '<p><br></p>',
            'description_fr' => "<p>&nbsp;</p>",
            'post_event_summary_en' => '',
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertNull($event->description_en);
        $this->assertNull($event->description_fr);
        $this->assertNull($event->post_event_summary_en);
        $this->assertNull($event->post_event_summary_fr);
    }

    public function test_only_the_texts_change(): void
    {
        $event = $this->event(['location' => 'Montreal UBF']);

        $this->actingAs($this->admin())->put(route('schedule.text.update', $event), [
            'description_en' => '<p>New</p>',
            'title_en' => 'Changed title',
            'location' => 'Elsewhere',
        ]);

        $event->refresh();
        $this->assertSame('Christmas 2026', $event->title_en);
        $this->assertSame('Montreal UBF', $event->location);
    }

    public function test_a_text_too_long_is_refused_with_its_name(): void
    {
        $event = $this->event();

        $this->actingAs($this->admin())
            ->put(route('schedule.text.update', $event), ['post_event_summary_fr' => str_repeat('a', 20001)])
            ->assertSessionHasErrors(['post_event_summary_fr'], null, 'saveText');

        $this->assertStringContainsString('Résumé (français)', session('errors')->getBag('saveText')->first('post_event_summary_fr'));
        $this->assertNull($event->refresh()->post_event_summary_fr);
    }

    // Events of the week as the page hands them to Alpine: studyRows: JSON.parse('...') (see @js)
    private function studyRows(string $html): array
    {
        preg_match("/studyRows: JSON\.parse\('(.*?)'\)/s", $html, $match);

        return json_decode(json_decode('"' . $match[1] . '"'), true);
    }

    public function test_manage_schedule_has_the_modal_and_each_event_its_texts(): void
    {
        $event = $this->event(['description_en' => '<p>A <strong>Christmas</strong> service</p>']);

        $html = $this->actingAs($this->admin())
            ->get(route('manage-schedule', ['date' => '2026-12-13']))
            ->assertOk()
            ->getContent();

        // The modal, its two language tabs and four editors, and the button opening it from the Event modal
        $this->assertStringContainsString('id="text_modal_title"', $html);
        $this->assertStringContainsString('@click="openText(form.id)"', $html);
        foreach (['description_en', 'description_fr', 'post_event_summary_en', 'post_event_summary_fr'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
            $this->assertStringContainsString('x-model="textEvent.' . $field . '"', $html);
        }

        // The event's data (what openText() puts in the modal): its texts as stored, whether it has any, where to save
        $row = $this->studyRows($html)[$event->id];
        $this->assertSame('<p>A <strong>Christmas</strong> service</p>', $row['description_en']);
        $this->assertSame('', $row['post_event_summary_fr']);
        $this->assertTrue($row['has_text']);
        $this->assertSame(route('schedule.text.update', $event), $row['text_url']);
    }

    public function test_after_a_failed_save_the_modal_reopens_with_what_was_typed(): void
    {
        $event = $this->event();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('manage-schedule', ['date' => '2026-12-13']))
            ->put(route('schedule.text.update', $event), [
                'text_event_id' => $event->id,
                'description_en' => '<p>Kept while I fix the summary</p>',
                'post_event_summary_fr' => str_repeat('a', 20001),
            ])
            ->assertRedirect(route('manage-schedule', ['date' => '2026-12-13']));

        $html = $this->actingAs($admin)->get(route('manage-schedule', ['date' => '2026-12-13']))->assertOk()->getContent();

        $this->assertStringContainsString("showTextModal: true", $html);
        $this->assertStringContainsString('Kept while I fix the summary', $html);
        $this->assertStringContainsString('Résumé (français)', $html); // The error, under its field
        $this->assertStringContainsString("x-data=\"{ tab: 'fr' }\"", $html); // On the French tab, where the error is
        $this->assertNull($event->refresh()->description_en); // Nothing saved
    }

    public function test_only_elders_and_admins_can_save(): void
    {
        $event = $this->event();

        $this->put(route('schedule.text.update', $event), ['description_en' => '<p>Hi</p>'])->assertRedirect();

        foreach ([Role::MEMBER, Role::LEADER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->put(route('schedule.text.update', $event), ['description_en' => '<p>Hi</p>'])
                ->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role' => Role::ELDER]))
            ->put(route('schedule.text.update', $event), ['description_en' => '<p>Hi</p>'])
            ->assertSessionHasNoErrors();

        $this->assertSame('<p>Hi</p>', $event->refresh()->description_en);
    }
}
