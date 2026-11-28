<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsMonth;
use App\Models\AnalyticsPageView;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use App\Models\User;
use App\Support\Analytics\SummaryReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CloseMonthTest extends TestCase
{
    use RefreshDatabase;

    private AnalyticsLocation $sherbrooke;
    private AnalyticsLocation $paris;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en_CA');
        $this->sherbrooke = AnalyticsLocation::create(['country_code' => 'CA', 'region_code' => 'QC', 'region_name' => 'Quebec', 'city_name' => 'Sherbrooke']);
        $this->paris = AnalyticsLocation::create(['country_code' => 'FR', 'region_code' => 'IDF', 'region_name' => 'Île-de-France', 'city_name' => 'Paris']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function at(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'America/Toronto'));
    }

    private function pageView(string $day, string $page = 'about', string $visitor = 'aaaaaaaaaaaaaaaa', array $extra = []): void
    {
        AnalyticsPageView::create($extra + [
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

    private function download(string $day, ?BibleStudy $study = null, array $extra = []): void
    {
        AnalyticsDocumentEvent::create($extra + [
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

    public function test_a_finished_month_is_summarized_and_its_details_deleted(): void
    {
        $study = $this->study();

        $this->pageView('2026-10-30', 'about', 'aaaaaaaaaaaaaaaa');
        $this->pageView('2026-10-30', 'giving', 'aaaaaaaaaaaaaaaa', ['referrer_domain' => 'www.google.com']);
        $this->pageView('2026-10-31', 'bible-study', 'bbbbbbbbbbbbbbbb', ['subject_id' => $study->id]);
        $this->download('2026-10-31', $study);
        $this->pageView('2026-11-01', 'about', 'cccccccccccccccc'); // Current month: untouched

        $this->at('2026-11-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful()->expectsOutputToContain('Closed 2026-10');

        $october = AnalyticsMonth::sole();
        $this->assertSame('2026-10-01', $october->month->toDateString());
        $this->assertSame([3, 2, 1, 2], [$october->page_views, $october->visitor_days, $october->document_downloads, $october->countries]);

        // October's details are gone, November's stay
        $this->assertSame(['2026-11-01'], AnalyticsPageView::pluck('occurred_on')->map->toDateString()->all());
        $this->assertDatabaseCount('analytics_document_events', 0);

        // The breakdowns are kept
        $summary = SummaryReport::forMonth('2026-10');
        $this->assertSame([0, 0], array_slice($summary->daily()['page_views'], 0, 2));
        $this->assertSame([2, 1], array_slice($summary->daily()['page_views'], -2));
        $this->assertEqualsCanonicalizing(['About', 'Giving', 'Bible Study: John 1:1–18 – The Word'], $summary->rows('page')->pluck('label')->all());
        $this->assertSame(['www.google.com'], $summary->rows('referrer')->pluck('label')->all());
        $this->assertSame(['France'], $summary->rows('download_country')->pluck('label')->all());
        $this->assertSame([['label' => 'jn_01.01-18.q.fr.pdf', 'note' => 'Jn 1:1-18', 'total' => 1]],
            $summary->rows('document')->map(fn ($row) => ['label' => $row['label'], 'note' => $row['note'], 'total' => $row['total']])->all());
        $this->assertSame([__('dashboard/analytics/index.not_signed_in')], $summary->rows('download_audience')->pluck('label')->all());
    }

    public function test_the_current_month_is_never_closed_and_running_again_changes_nothing(): void
    {
        $this->pageView('2026-11-10');

        $this->at('2026-11-30 23:45');
        $this->artisan('analytics:close-month')->assertSuccessful()->expectsOutputToContain('No finished month to close');
        $this->assertDatabaseCount('analytics_months', 0);
        $this->assertDatabaseCount('analytics_page_views', 1);

        $this->at('2026-12-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();
        $this->artisan('analytics:close-month')->assertSuccessful();

        $this->assertDatabaseCount('analytics_months', 1);
        $this->assertSame(1, AnalyticsMonth::sole()->page_views);
    }

    public function test_missed_months_are_caught_up(): void
    {
        $this->pageView('2026-08-15');
        $this->pageView('2026-10-15');

        $this->at('2026-11-05 00:30'); // The server's cron didn't run for months

        $this->artisan('analytics:close-month')->assertSuccessful();

        $this->assertSame(['2026-08-01', '2026-10-01'], AnalyticsMonth::orderBy('month')->pluck('month')->map->toDateString()->all());
        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_the_last_closed_month_can_be_kept_as_a_backup(): void
    {
        config(['analytics.keep_closed_months' => 1]);

        $this->pageView('2026-09-15');
        $this->pageView('2026-10-15');

        $this->at('2026-11-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();

        $this->assertDatabaseCount('analytics_months', 2);
        $this->assertSame(['2026-10-15'], AnalyticsPageView::pluck('occurred_on')->map->toDateString()->all()); // October kept one more month

        $this->at('2026-12-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();
        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_summaries_stay_readable_after_the_study_is_deleted(): void
    {
        $study = $this->study();
        $this->pageView('2026-10-15', 'bible-study', 'aaaaaaaaaaaaaaaa', ['subject_id' => $study->id]);
        $this->download('2026-10-15', $study);

        $this->at('2026-11-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();

        $study->delete();

        $summary = SummaryReport::forMonth('2026-10');
        $deleted = __('dashboard/analytics/index.deleted');
        $this->assertSame(['Bible Study: Jn 1:1-18 ' . $deleted], $summary->rows('page')->pluck('label')->all());
        $this->assertSame(['Jn 1:1-18 ' . $deleted], $summary->rows('study')->pluck('label')->all());
    }

    public function test_small_cities_are_grouped_in_summaries(): void
    {
        foreach (range(1, 5) as $i) {
            $this->pageView('2026-10-15', 'about', str_repeat((string) $i, 16));
        }
        $this->pageView('2026-10-15', 'about', 'ffffffffffffffff', ['location_id' => $this->paris->id]);

        $this->at('2026-11-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();

        $cities = SummaryReport::forMonth('2026-10')->rows('city');
        $this->assertSame(['Sherbrooke, QC, Canada', trans_choice('dashboard/analytics/index.other_places', 1, ['count' => 1])], $cities->pluck('label')->all());
    }

    public function test_the_yearly_summary_adds_up_its_months(): void
    {
        $this->pageView('2026-09-15');
        $this->pageView('2026-10-15');
        $this->pageView('2026-10-16', 'about', 'bbbbbbbbbbbbbbbb');

        $this->at('2026-11-01 00:30');
        $this->artisan('analytics:close-month')->assertSuccessful();

        $year = SummaryReport::forYear(2026);
        $this->assertSame(3, $year->totals()['page_views']);
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0, 1, 2, 0, 0], $year->monthly(2026)['page_views']);
        $this->assertSame([['label' => 'About', 'total' => 3]], $year->rows('page')->map(fn ($row) => ['label' => $row['label'], 'total' => $row['total']])->all());
        $this->assertSame(1, $year->totals()['countries']);
    }

    public function test_monthly_and_yearly_sections_open_with_and_without_summaries(): void
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);
        $this->at('2026-11-20 12:00');

        foreach (['/analytics', '/analytique'] as $path) {
            $this->actingAs($admin)->get("{$path}?section=monthly")->assertOk();
            $this->actingAs($admin)->get("{$path}?section=yearly")->assertOk();
        }

        $this->pageView('2026-10-15');
        $this->download('2026-10-15');
        $this->artisan('analytics:close-month')->assertSuccessful();

        $this->withCookie('locale', 'en_CA');
        $this->actingAs($admin)->get('/analytics?section=monthly')->assertOk()->assertSee('October 2026');
        $this->actingAs($admin)->get('/analytics?section=monthly&month=2026-10')->assertOk()->assertSee('jn_01.01-18.q.fr.pdf');
        $this->actingAs($admin)->get('/analytics?section=yearly&year=2026')->assertOk()->assertSee('Oct 2026');
        $this->actingAs($admin)->get('/analytics?section=monthly&month=1999-01')->assertOk()->assertSee(__('dashboard/analytics/index.no_summary'));
    }
}
