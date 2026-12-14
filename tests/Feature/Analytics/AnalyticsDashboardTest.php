<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsPageView;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use App\Models\User;
use App\Support\Analytics\AnalyticsFilters;
use App\Support\Analytics\AnalyticsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private AnalyticsLocation $sherbrooke;
    private AnalyticsLocation $paris;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 12:00', 'America/Toronto'));

        $this->admin = User::factory()->create(['role' => Role::ADMIN]);
        $this->sherbrooke = AnalyticsLocation::create(['country_code' => 'CA', 'region_code' => 'QC', 'region_name' => 'Quebec', 'city_name' => 'Sherbrooke']);
        $this->paris = AnalyticsLocation::create(['country_code' => 'FR', 'region_code' => 'IDF', 'region_name' => 'Île-de-France', 'city_name' => 'Paris']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pageView(string $day, string $page = 'about', string $visitor = 'aaaaaaaaaaaaaaaa', array $extra = []): AnalyticsPageView
    {
        return AnalyticsPageView::create($extra + [
            'occurred_at' => Carbon::parse("{$day} 10:00", 'America/Toronto'),
            'occurred_on' => $day,
            'page_key' => $page,
            'route_name' => $page,
            'path' => "/{$page}",
            'locale' => 'en_CA',
            'visitor_key' => $visitor,
            'browser' => 'Firefox',
            'os' => 'Windows',
            'device_type' => 'desktop',
            'location_id' => $this->sherbrooke->id,
        ]);
    }

    private function download(string $day, ?BibleStudy $study = null, array $extra = []): AnalyticsDocumentEvent
    {
        return AnalyticsDocumentEvent::create($extra + [
            'occurred_at' => Carbon::parse("{$day} 10:00", 'America/Toronto'),
            'occurred_on' => $day,
            'bible_study_id' => $study?->id,
            'document_name' => 'jn_01.01-18.q.fr.pdf',
            'document_locale' => 'fr_CA',
            'document_type' => 'question_sheet',
            'document_format' => 'pdf',
            'study_label' => 'Jn 1:1-18',
            'visitor_key' => 'aaaaaaaaaaaaaaaa',
            'browser' => 'Chrome',
            'os' => 'Android',
            'device_type' => 'mobile',
            'location_id' => $this->paris->id,
        ]);
    }

    private function study(): BibleStudy
    {
        $book = BibleBook::create(['name_en' => 'John', 'abbreviation_en' => 'Jn', 'name_fr' => 'Jean', 'abbreviation_fr' => 'Jn', 'testament' => 'nt', 'chapters' => 21]);
        $series = StudySeries::create(['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $book->id]);

        return BibleStudy::create(['study_series_id' => $series->id, 'book_id' => $book->id, 'bible_passage' => '1:1-18', 'title_en' => 'The Word', 'title_fr' => 'La Parole']);
    }

    private function report(array $query = []): AnalyticsReport
    {
        return new AnalyticsReport(AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', $query)));
    }

    public function test_only_admin_and_elder_can_open_analytics(): void
    {
        $this->get('/analytics')->assertRedirect(route('login'));

        foreach ([Role::GUEST, Role::USER, Role::MEMBER, Role::LEADER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/analytics')->assertForbidden();
            $this->actingAs($user)->get('/analytique')->assertForbidden();
        }

        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/analytics')->assertOk();
            $this->actingAs($user)->get('/analytique')->assertOk();
        }
    }

    public function test_the_sidebar_shows_analytics_to_managers_only(): void
    {
        $this->withCookie('locale', 'en_CA');

        $this->actingAs($this->admin)->get('/dashboard')->assertSee('href="/analytics"', false);
        $this->actingAs(User::factory()->create(['role' => Role::MEMBER]))->get('/dashboard')->assertDontSee('href="/analytics"', false);

        $this->withCookie('locale', 'fr_CA');
        $this->actingAs($this->admin)->get('/tableau')->assertSee('href="/analytique"', false);
    }

    public function test_every_section_opens_with_and_without_figures_in_both_languages(): void
    {
        foreach ([false, true] as $withFigures) {
            if ($withFigures) {
                $study = $this->study();
                $this->pageView('2026-11-18');
                $this->pageView('2026-11-19', 'bible-study', 'bbbbbbbbbbbbbbbb', ['subject_id' => $study->id, 'referrer_domain' => 'www.google.com']);
                $this->download('2026-11-19', $study);
            }

            foreach (['en_CA' => '/analytics', 'fr_CA' => '/analytique'] as $locale => $path) {
                foreach (AnalyticsFilters::SECTIONS as $section) {
                    $this->actingAs($this->admin)->withCookie('locale', $locale)
                        ->get("{$path}?section={$section}")
                        ->assertOk()
                        ->assertSee(__('dashboard/analytics/index.notes_title', [], $locale));
                }
            }
        }
    }

    public function test_overview_figures(): void
    {
        $this->pageView('2026-11-18', 'about', 'aaaaaaaaaaaaaaaa');
        $this->pageView('2026-11-18', 'giving', 'aaaaaaaaaaaaaaaa');  // Same visitor, same day
        $this->pageView('2026-11-19', 'about', 'cccccccccccccccc');  // Next day: a new key
        $this->pageView('2026-11-19', 'about', 'dddddddddddddddd');
        $this->download('2026-11-19');

        $this->assertSame([
            'page_views' => 4,
            'visitor_days' => 3,
            'average_daily_visitors' => 0.2, // 3 visitor-days over November 1-20
            'downloads' => 1,
            'countries' => 2,                // Canada (page views), France (download)
        ], $this->report()->totals());

        $daily = $this->report(['range' => '7d'])->daily();
        $this->assertSame(['2026-11-14', '2026-11-15', '2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20'], $daily['days']);
        $this->assertSame([0, 0, 0, 0, 2, 2, 0], $daily['page_views']);
        $this->assertSame([0, 0, 0, 0, 1, 2, 0], $daily['visitors']);
        $this->assertSame([0, 0, 0, 0, 0, 1, 0], $daily['downloads']);

        $this->actingAs($this->admin)->get('/analytics')->assertOk()->assertSeeInOrder([__('dashboard/analytics/index.page_views'), '4']);
    }

    public function test_periods_and_filters_narrow_the_figures(): void
    {
        $this->pageView('2026-11-02');
        $this->pageView('2026-11-20', 'giving');
        $this->pageView('2026-11-20', 'about', 'bbbbbbbbbbbbbbbb', ['location_id' => $this->paris->id]);

        $this->assertSame(3, $this->report()->totals()['page_views']);                                          // This month
        $this->assertSame(2, $this->report(['range' => 'today'])->totals()['page_views']);
        $this->assertSame(2, $this->report(['page' => 'about'])->totals()['page_views']);
        $this->assertSame(1, $this->report(['country' => 'fr'])->totals()['page_views']);
        $this->assertSame(1, $this->report(['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-05'])->totals()['page_views']);
    }

    public function test_invalid_filters_fall_back_to_their_defaults(): void
    {
        $filters = AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', [
            'section' => 'secrets', 'range' => 'forever', 'page' => 'dashboard', 'country' => 'Canada', 'study' => '-3',
        ]));

        $this->assertSame(['overview', 'month', null, null, null], [$filters->section, $filters->range, $filters->page, $filters->country, $filters->study]);
        $this->assertSame('2026-11-01', $filters->from->toDateString());

        // Future dates stop at today; "from" after "to" becomes "to"
        $custom = AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', ['range' => 'custom', 'from' => '2026-12-25', 'to' => '2027-01-10']));
        $this->assertSame(['2026-11-20', '2026-11-20'], [$custom->from->toDateString(), $custom->to->toDateString()]);

        $this->actingAs($this->admin)->get('/analytics?section=secrets&range=forever&from=nonsense&study=abc')->assertOk();
    }

    public function test_small_cities_are_grouped_as_other(): void
    {
        app()->setLocale('en_CA');

        foreach (range(1, 5) as $i) {
            $this->pageView('2026-11-18', 'about', str_repeat((string) $i, 16));                  // Sherbrooke: 5
        }
        $this->pageView('2026-11-18', 'about', 'ffffffffffffffff', ['location_id' => $this->paris->id]); // Paris: 1

        $cities = $this->report()->locations('city');

        $this->assertSame(['Sherbrooke, QC, Canada', 'Other (1 place)'], $cities['rows']->pluck('label')->all());
        $this->assertSame([5, 1], $cities['rows']->pluck('total')->all());

        // Countries are never grouped
        $this->assertSame(['Canada', 'France'], $this->report()->locations('country')['rows']->pluck('label')->all());
    }

    public function test_the_other_label_is_singular_or_plural_in_both_languages(): void
    {
        $this->pageView('2026-11-18'); // Sherbrooke: 1, so grouped

        // Written out, not built with trans_choice: the test must see what the reader sees
        foreach (['en_CA' => 'Other (1 place)', 'fr_CA' => 'Autres (1 lieu)'] as $locale => $label) {
            app()->setLocale($locale);
            $this->assertSame([$label], $this->report()->locations('city')['rows']->pluck('label')->all());
        }

        $this->pageView('2026-11-18', 'about', 'ffffffffffffffff', ['location_id' => $this->paris->id]);

        foreach (['en_CA' => ['/analytics', 'Other (2 places)'], 'fr_CA' => ['/analytique', 'Autres (2 lieux)']] as $locale => [$url, $label]) {
            $this->withCookie('locale', $locale)->actingAs($this->admin)->get("{$url}?section=locations")
                ->assertOk()->assertSee($label)->assertDontSee('[2,*]', false);
        }
    }

    public function test_documents_show_the_study_and_survive_its_deletion(): void
    {
        app()->setLocale('en_CA');

        $study = $this->study();
        $this->download('2026-11-19', $study);
        $this->download('2026-11-19', $study, ['visitor_key' => 'bbbbbbbbbbbbbbbb', 'viewer_role' => 'member', 'is_authenticated' => true]);

        $document = $this->report()->topDocuments()->sole();
        $this->assertSame(['jn_01.01-18.q.fr.pdf', 'John 1:1–18 – The Word', 2, 2], [$document['label'], $document['study'], $document['total'], $document['visitors']]);

        $this->assertEqualsCanonicalizing(
            [__('dashboard/analytics/index.not_signed_in'), __('enums/role.member')],
            $this->report()->downloadBreakdown('audience')->pluck('label')->all(),
        );

        $study->delete();

        $this->assertSame('Jn 1:1-18 ' . __('dashboard/analytics/index.deleted'), $this->report()->topStudies()->sole()['label']);
        $this->actingAs($this->admin)->get('/analytics?section=documents')->assertOk()->assertSee('jn_01.01-18.q.fr.pdf');
    }

    public function test_the_privacy_policy_describes_the_visit_statistics(): void
    {
        $this->withCookie('locale', 'en_CA')->get('/confidentiality')->assertOk()->assertSee('GeoLite2')->assertSee('without cookies');
        $this->withCookie('locale', 'fr_CA')->get('/confidentialite')->assertOk()->assertSee('GeoLite2')->assertSee('sans témoins');
    }
}
