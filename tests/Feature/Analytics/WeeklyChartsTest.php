<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsMonthlyStat;
use App\Models\AnalyticsPageView;
use App\Models\User;
use App\Support\Analytics\AnalyticsFilters;
use App\Support\Analytics\AnalyticsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Charts per week (Sunday to Saturday) or per month, the "Last 3 / 12 months" periods, and finished months
 * read from their summaries, with the Page and Country filters.
 *
 * The same visits in every test: November is closed (summarized, details deleted) on December 2; December keeps its details.
 *   Nov 3 (Tue):  "about" from Canada (visitor a), "home" from France (visitor b)
 *   Nov 28 (Sat): "about" from Canada (visitor a), and a download from France
 *   Dec 1 (Tue):  "about" from Canada (visitor c)
 *   Dec 2 (Wed):  "home" from France (visitor d), and a download from France
 */
class WeeklyChartsTest extends TestCase
{
    use RefreshDatabase;

    private AnalyticsLocation $sherbrooke;
    private AnalyticsLocation $paris;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en_CA');
        config(['analytics.keep_closed_months' => 0]); // As on the live site: a closed month's details are deleted

        $this->sherbrooke = AnalyticsLocation::create(['country_code' => 'CA', 'region_code' => 'QC', 'region_name' => 'Quebec', 'city_name' => 'Sherbrooke']);
        $this->paris = AnalyticsLocation::create(['country_code' => 'FR', 'region_code' => 'IDF', 'region_name' => 'Île-de-France', 'city_name' => 'Paris']);

        $this->pageView('2026-11-03', 'about', 'aaaaaaaaaaaaaaaa', $this->sherbrooke);
        $this->pageView('2026-11-03', 'home', 'bbbbbbbbbbbbbbbb', $this->paris);
        $this->pageView('2026-11-28', 'about', 'aaaaaaaaaaaaaaaa', $this->sherbrooke);
        $this->download('2026-11-28');

        Carbon::setTestNow(Carbon::parse('2026-12-02 12:00', 'America/Toronto'));
        $this->artisan('analytics:close-month')->assertSuccessful();

        $this->pageView('2026-12-01', 'about', 'cccccccccccccccc', $this->sherbrooke);
        $this->pageView('2026-12-02', 'home', 'dddddddddddddddd', $this->paris);
        $this->download('2026-12-02');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pageView(string $day, string $page, string $visitor, AnalyticsLocation $location): void
    {
        AnalyticsPageView::create([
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
            'location_id' => $location->id,
        ]);
    }

    private function download(string $day): void
    {
        AnalyticsDocumentEvent::create([
            'occurred_at' => Carbon::parse("{$day} 10:00", 'America/Toronto'),
            'occurred_on' => $day,
            'document_name' => 'jn_01.01-18.q.fr.pdf',
            'document_locale' => 'fr_CA',
            'document_type' => 'question_sheet',
            'document_format' => 'pdf',
            'study_label' => 'Jn 1:1-18',
            'visitor_key' => 'eeeeeeeeeeeeeeee',
            'browser' => 'Chrome',
            'os' => 'Android',
            'device_type' => 'mobile',
            'location_id' => $this->paris->id,
        ]);
    }

    private function report(array $query = []): AnalyticsReport
    {
        return new AnalyticsReport(AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', $query)));
    }

    /**
     * One week or month's figures: ['2026-11-01' => [page views, visitors, downloads], ...] for the periods asked.
     */
    private function figures(array $query, array $periods): array
    {
        $series = $this->report($query)->series();

        return collect($periods)->mapWithKeys(function ($start) use ($series) {
            $index = array_search($start, $series['periods'], true);

            return [$start => [$series['page_views'][$index], $series['visitors'][$index], $series['downloads'][$index]]];
        })->all();
    }

    public function test_closing_a_month_keeps_each_days_totals_per_page_and_per_country(): void
    {
        $lines = AnalyticsMonthlyStat::whereIn('dimension', ['page_day', 'country_day', 'download_country_day'])
            ->orderBy('dimension')->orderBy('item')
            ->get()
            ->map(fn ($line) => "{$line->dimension} {$line->item} {$line->total}/{$line->visitors}")
            ->all();

        $this->assertSame([
            'country_day CA|2026-11-03 1/1',
            'country_day CA|2026-11-28 1/1',
            'country_day FR|2026-11-03 1/1',
            'download_country_day FR|2026-11-28 1/1',
            'page_day about|2026-11-03 1/1',
            'page_day about|2026-11-28 1/1',
            'page_day home|2026-11-03 1/1',
        ], $lines);

        $this->assertSame(0, AnalyticsPageView::where('occurred_on', '<', '2026-12-01')->count()); // November's details are gone
    }

    public function test_the_new_periods_start_on_the_first_of_a_month(): void
    {
        $threeMonths = AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', ['range' => '3m']));
        $this->assertSame(['2026-10-01', '2026-12-02'], [$threeMonths->from->toDateString(), $threeMonths->to->toDateString()]);

        $twelveMonths = AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', ['range' => '12m']));
        $this->assertSame(['2026-01-01', '2026-12-02'], [$twelveMonths->from->toDateString(), $twelveMonths->to->toDateString()]);
    }

    public function test_charts_group_by_week_by_default_and_an_unknown_grouping_falls_back_to_it(): void
    {
        $this->assertSame('week', AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET'))->by);
        $this->assertSame('week', AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', ['by' => 'day']))->by);

        $byMonth = AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET', ['by' => 'month']));
        $this->assertSame('month', $byMonth->by);
        $this->assertSame('month', $byMonth->query()['by']);                                                    // Kept in links
        $this->assertArrayNotHasKey('by', AnalyticsFilters::fromRequest(Request::create('/analytics', 'GET'))->query()); // The default isn't
    }

    public function test_weeks_run_from_sunday_to_saturday_and_include_the_finished_months(): void
    {
        $series = $this->report(['range' => '3m'])->series();

        $this->assertSame('2026-09-27', $series['periods'][0]);  // Thursday Oct 1 is in the week starting Sunday Sep 27
        $this->assertSame('2026-11-29', end($series['periods'])); // Wednesday Dec 2: the week starting Sunday Nov 29
        $this->assertSame('Week of Nov 29', end($series['labels']));

        $this->assertSame([
            '2026-11-01' => [2, 2, 0], // Nov 3, from November's summary
            '2026-11-22' => [1, 1, 1], // Saturday Nov 28, from the summary
            '2026-11-29' => [2, 2, 1], // Dec 1-2: from the details
        ], $this->figures(['range' => '3m'], ['2026-11-01', '2026-11-22', '2026-11-29']));
    }

    public function test_months_add_up_their_days(): void
    {
        $series = $this->report(['range' => '3m', 'by' => 'month'])->series();

        $this->assertSame(['2026-10-01', '2026-11-01', '2026-12-01'], $series['periods']);
        $this->assertSame(['Oct 2026', 'Nov 2026', 'Dec 2026'], $series['labels']);
        $this->assertSame([0, 3, 2], $series['page_views']);
        $this->assertSame([0, 3, 2], $series['visitors']);  // Visitor-days: visitor a on Nov 3 and Nov 28 counts twice
        $this->assertSame([0, 1, 1], $series['downloads']);
        $this->assertFalse($series['unfiltered']);
    }

    public function test_french_labels(): void
    {
        app()->setLocale('fr_CA');

        $this->assertSame('Semaine du 29 nov.', end($this->report(['range' => '3m'])->series()['labels']));
        $this->assertSame('nov. 2026', $this->report(['range' => '3m', 'by' => 'month'])->series()['labels'][1]);
    }

    public function test_the_page_and_country_filters_apply_to_finished_months(): void
    {
        $months = ['2026-11-01', '2026-12-01'];

        $this->assertSame(['2026-11-01' => [2, 2, 1], '2026-12-01' => [1, 1, 1]], $this->figures(['range' => '3m', 'by' => 'month', 'page' => 'about'], $months));
        $this->assertSame(['2026-11-01' => [1, 1, 1], '2026-12-01' => [1, 1, 1]], $this->figures(['range' => '3m', 'by' => 'month', 'country' => 'FR'], $months));
        $this->assertSame(['2026-11-01' => [0, 0, 0], '2026-12-01' => [0, 0, 0]], $this->figures(['range' => '3m', 'by' => 'month', 'country' => 'US'], $months));

        $this->assertFalse($this->report(['range' => '3m', 'page' => 'about'])->series()['unfiltered']);
        $this->assertFalse($this->report(['range' => '3m', 'country' => 'FR'])->series()['unfiltered']);
    }

    public function test_filters_the_summaries_cant_apply_leave_finished_months_at_zero(): void
    {
        // A page and a country together: not kept for finished months
        $report = $this->report(['range' => '3m', 'by' => 'month', 'page' => 'home', 'country' => 'FR']);
        $this->assertSame([0, 0, 1], $report->series()['page_views']);
        $this->assertSame([0, 1, 1], $report->series()['downloads']); // Downloads only follow the country
        $this->assertTrue($report->series()['unfiltered']);

        // A document: November's downloads can't be split by document
        $report = $this->report(['range' => '3m', 'by' => 'month', 'document' => '99']); // Text, as in an address
        $this->assertSame([0, 0, 0], $report->series()['downloads']);
        $this->assertSame([0, 3, 2], $report->series()['page_views']); // Page views don't follow the document
        $this->assertTrue($report->series()['unfiltered']);
    }

    public function test_totals_include_the_finished_months(): void
    {
        $this->assertSame([
            'page_views' => 5,
            'visitor_days' => 5,
            'average_daily_visitors' => 0.1, // 5 visitor-days over Oct 1 - Dec 2 (63 days)
            'downloads' => 2,
            'countries' => 2,                // Canada and France, from November's summary and December's details
        ], $this->report(['range' => '3m'])->totals());

        $this->assertSame(['page_views' => 2, 'downloads' => 2, 'countries' => 1], array_intersect_key(
            $this->report(['range' => '3m', 'country' => 'FR'])->totals(), array_flip(['page_views', 'downloads', 'countries'])));

        $this->assertSame(['page_views' => 0, 'downloads' => 0, 'countries' => 0], array_intersect_key(
            $this->report(['range' => '3m', 'country' => 'US'])->totals(), array_flip(['page_views', 'downloads', 'countries'])));

        // Page filter: November's countries can't be split by page, so only December's details count ("home": France)
        $this->assertSame(['page_views' => 2, 'countries' => 1], array_intersect_key(
            $this->report(['range' => '3m', 'page' => 'home'])->totals(), array_flip(['page_views', 'countries'])));
    }

    public function test_the_dashboard_shows_the_toggle_and_notes(): void
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $this->actingAs($admin)->withCookie('locale', 'en_CA')->get('/analytics?range=3m')
            ->assertOk()
            ->assertSee('Page views and visitors per week')
            ->assertSee('Week of Nov 29')
            ->assertSee('range=3m&amp;by=month', false)                // The Month button keeps the period
            ->assertSee('Weeks run from Sunday to Saturday')
            ->assertSee('the lists below only cover Dec 1, 2026 onward')
            ->assertDontSee('with these filters, they show 0');

        $this->actingAs($admin)->withCookie('locale', 'en_CA')->get('/analytics?range=3m&by=month&page=home&country=FR')
            ->assertOk()
            ->assertSee('Page views and visitors per month')
            ->assertSee('with these filters, they show 0');

        // This month only: no finished month, so no note about them
        $this->actingAs($admin)->withCookie('locale', 'en_CA')->get('/analytics')
            ->assertOk()
            ->assertDontSee('the lists below only cover');
    }

    public function test_the_overview_export_follows_the_grouping(): void
    {
        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $response = $this->actingAs($admin)->withCookie('locale', 'en_CA')->get('/analytics/export?section=overview&range=3m&by=month');

        $this->assertStringContainsString('analytics_monthly_2026-10-01_2026-12-02.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame(
            ['Month,"Page views",Visitors,Downloads', '2026-10,0,0,0', '2026-11,3,3,1', '2026-12,2,2,1'],
            array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', $response->streamedContent()))))
        );
    }
}
