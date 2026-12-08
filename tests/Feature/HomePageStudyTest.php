<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\BibleStudy;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The home page's "Our study this Sunday" section: only the study of this coming Sunday's service, never a later one.
 */
class HomePageStudyTest extends TestCase
{
    use RefreshDatabase;

    private function service(string $startDate, ?BibleStudy $study = null): Event
    {
        return Event::create([
            'title_en' => 'Sunday Worship Service',
            'category' => EventCategory::SUNDAY_SERVICE,
            'minimum_profile' => Role::GUEST,
            'bible_study_id' => $study?->id,
            'start_date' => $startDate,
        ]);
    }

    private function study(string $title): BibleStudy
    {
        return BibleStudy::create(['title_en' => $title, 'title_fr' => $title]);
    }

    public function test_features_the_study_of_this_sundays_service(): void
    {
        $this->travelTo('2026-12-08 10:00'); // Tuesday
        $this->service('2026-12-13 11:00', $this->study('This Sunday Study'));

        $this->get(route('home'))->assertOk()->assertSee('This Sunday Study');
    }

    public function test_a_later_study_is_not_shown_when_this_sundays_service_has_none(): void
    {
        $this->travelTo('2026-12-08 10:00');
        $this->service('2026-12-13 11:00'); // This Sunday: no study linked
        $this->service('2026-12-20 11:00', $this->study('Study In Two Weeks'));

        $this->get(route('home'))->assertOk()->assertDontSee('Study In Two Weeks');
    }

    public function test_a_later_study_is_not_shown_when_there_is_no_service_this_sunday(): void
    {
        $this->travelTo('2026-12-08 10:00');
        $this->service('2026-12-20 11:00', $this->study('Study In Two Weeks'));

        $this->get(route('home'))->assertOk()->assertDontSee('Study In Two Weeks');
    }

    public function test_on_sunday_the_study_of_todays_service_is_featured(): void
    {
        $this->travelTo('2026-12-13 08:00'); // Sunday morning, before the service
        $this->service('2026-12-13 11:00', $this->study('Today Study'));
        $this->service('2026-12-20 11:00', $this->study('Next Week Study'));

        $this->get(route('home'))->assertOk()->assertSee('Today Study')->assertDontSee('Next Week Study');
    }
}
