<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsPageView;
use App\Models\BibleBook;
use App\Models\BibleStudy;
use App\Models\StudySeries;
use App\Models\User;
use App\Support\Analytics\GeoLocation;
use App\Support\Analytics\GeoLocator;
use App\Support\Analytics\TrackingEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class PageTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders(['User-Agent' => self::FIREFOX, 'Accept-Language' => 'fr-CA,fr;q=0.9,en;q=0.8', 'Sec-Fetch-Mode' => 'navigate']); // What a real browser sends
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * What a browser does: loads the page, then, if the page holds the view signal, sends it after the seconds asked
     * (with the same headers, cookies and account). Returns the page's response.
     */
    private function visit(string $uri, int $seconds = 3): TestResponse
    {
        $page = $this->get($uri);

        if ($token = $this->tokenIn($page)) {
            $this->travel($seconds)->seconds();
            $this->signal($token);
        }

        return $page;
    }

    private function tokenIn(TestResponse $page): ?string
    {
        return preg_match('/data-view-token="([^"]+)"/', (string) $page->getContent(), $match) ? html_entity_decode($match[1]) : null;
    }

    private function signal(string $token): TestResponse
    {
        return $this->call('POST', route('analytics.view'), server: $this->transformHeadersToServerVars(['Content-Type' => 'text/plain']), content: $token);
    }

    public function test_a_view_counts_only_once_the_page_has_been_seen(): void
    {
        $page = $this->get('/about')->assertOk()->assertSee('data-view-seconds="3"', false);
        $token = $this->tokenIn($page);
        $this->assertDatabaseCount('analytics_page_views', 0); // Sent, not counted yet

        $this->travel(2)->seconds();
        $this->signal($token)->assertNoContent();
        $this->assertDatabaseCount('analytics_page_views', 0); // Too soon: no one reads a page in 2 seconds

        $this->travel(1)->seconds();
        $this->signal($token)->assertNoContent();
        $this->assertDatabaseCount('analytics_page_views', 1);

        $this->signal($token);                                  // The same signal again (back button, a script replaying it)
        $this->assertDatabaseCount('analytics_page_views', 1);
    }

    public function test_a_signal_that_is_late_made_up_or_from_someone_else_is_not_counted(): void
    {
        $token = $this->tokenIn($this->get('/about'));

        $this->travel(61)->minutes();
        $this->signal($token);                                                      // More than an hour later
        $this->signal('not-a-token');                                               // Made up
        $this->signal(encrypt(['page_key' => 'about']));                            // Encrypted, but not a view's token

        $other = $this->tokenIn($this->get('/giving'));
        $this->travel(5)->seconds();
        $this->withHeader('User-Agent', self::IPHONE)->signal($other);              // Another browser than the page was sent to

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_the_signal_needs_no_form_token(): void
    {
        // Laravel skips the form-token (CSRF) check in tests, so a POST here would pass anyway: check the route itself.
        // The script sends no form token; without this, every signal would be refused on the live site
        $this->assertContains(
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
            \Illuminate\Support\Facades\Route::getRoutes()->getByName('analytics.view')->excludedMiddleware(),
        );
    }

    public function test_the_signal_is_only_added_to_counted_pages(): void
    {
        $this->get('/about')->assertSee('data-view-token', false);
        $this->get('/login')->assertDontSee('data-view-token', false);                          // Not a counted page
        $this->withHeader('Sec-Fetch-Mode', '')->get('/about')->assertDontSee('data-view-token', false); // A script posing as Firefox
    }

    public function test_a_public_page_view_is_recorded_once(): void
    {
        $this->visit('/about')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 1);

        $view = AnalyticsPageView::first();
        $this->assertSame('about', $view->page_key);
        $this->assertSame('about', $view->route_name);
        $this->assertSame('/about', $view->path);
        $this->assertNull($view->subject_id);
        $this->assertSame(app()->getLocale(), $view->locale);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $view->visitor_key);
        $this->assertSame(['Firefox', 'Windows', 'desktop'], [$view->browser, $view->os, $view->device_type]);
        $this->assertFalse($view->is_authenticated);
        $this->assertNull($view->referrer_domain);
        $this->assertNull($view->location_id); // 127.0.0.1 has no place
    }

    public function test_english_and_french_pages_count_as_the_same_page_in_their_language(): void
    {
        $this->withCookie('locale', 'fr_CA')->visit('/apropos')->assertOk();

        $view = AnalyticsPageView::sole();
        $this->assertSame('about', $view->page_key);
        $this->assertSame('apropos', $view->route_name);
        $this->assertSame('fr_CA', $view->locale);
    }

    public function test_a_study_page_keeps_the_study_shown(): void
    {
        $book = BibleBook::create(['name_en' => 'John', 'abbreviation_en' => 'Jn', 'name_fr' => 'Jean', 'abbreviation_fr' => 'Jn', 'testament' => 'nt', 'chapters' => 21]);
        $series = StudySeries::create(['name_en' => "John's Gospel", 'name_fr' => "L'évangile de Jean", 'book_id' => $book->id]);
        $study = BibleStudy::create(['study_series_id' => $series->id, 'book_id' => $book->id, 'bible_passage' => '1:1-18', 'title_en' => 'The Word', 'title_fr' => 'La Parole']);

        $this->visit("/etudes-bibliques/{$study->id}")->assertOk();

        $view = AnalyticsPageView::sole();
        $this->assertSame('bible-study', $view->page_key);
        $this->assertSame($study->id, $view->subject_id);
    }

    public function test_the_query_string_is_not_kept(): void
    {
        $this->visit('/about?utm_source=newsletter&email=someone@example.com')->assertOk();

        $this->assertSame('/about', AnalyticsPageView::sole()->path);
    }

    public function test_only_the_domain_of_another_site_is_kept_as_referrer(): void
    {
        $this->withHeader('Referer', 'https://www.Google.com/search?q=bible+study+montreal')->visit('/about');
        $this->withHeader('Referer', url('/events'))->visit('/giving'); // Link within the site

        $this->assertSame(
            ['about' => 'www.google.com', 'giving' => null],
            AnalyticsPageView::pluck('referrer_domain', 'page_key')->all(),
        );
    }

    public function test_the_device_and_place_are_kept_but_not_the_ip_address(): void
    {
        $this->app->instance(GeoLocator::class, new class implements GeoLocator {
            public function locate(string $ip): ?GeoLocation
            {
                return $ip === '132.210.1.1' ? new GeoLocation('CA', 'QC', 'Quebec', 'Sherbrooke') : null;
            }
        });

        $this->withHeader('User-Agent', self::IPHONE)
            ->withServerVariables(['REMOTE_ADDR' => '132.210.1.1'])
            ->visit('/about');

        $view = AnalyticsPageView::with('location')->sole();
        $this->assertSame(['Safari', 'iOS', 'mobile'], [$view->browser, $view->os, $view->device_type]);
        $this->assertSame('Sherbrooke', $view->location->city_name);

        // Nowhere in the row
        $this->assertStringNotContainsString('132.210.1.1', json_encode($view->getAttributes()));
    }

    public function test_the_same_visitor_keeps_one_key_for_the_day(): void
    {
        $this->visit('/about');
        $this->visit('/giving');
        $this->withHeader('User-Agent', self::IPHONE)->visit('/about'); // Another browser

        $this->assertSame(2, AnalyticsPageView::distinct()->count('visitor_key'));
    }

    public function test_the_day_follows_montreal_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 03:30', 'UTC')); // 10:30 p.m. on November 30 in Montreal

        $this->visit('/about');

        $this->assertSame('2026-11-30', AnalyticsPageView::sole()->occurred_on->toDateString());
    }

    public function test_signed_in_visitors_are_counted_without_their_account(): void
    {
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->actingAs($member)->visit('/about');

        $view = AnalyticsPageView::sole();
        $this->assertTrue($view->is_authenticated);
        $this->assertArrayNotHasKey('user_id', $view->getAttributes());
    }

    public function test_admin_and_elder_visits_are_not_counted(): void
    {
        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->visit('/about')->assertOk();
        }

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_dashboard_login_errors_and_redirects_are_not_counted(): void
    {
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->visit('/login')->assertOk();
        $this->visit('/dashboard')->assertRedirect();      // Visitors are sent to the login
        $this->visit('/etudes-bibliques/999')->assertNotFound();
        $this->visit('/no-such-page')->assertNotFound();
        $this->actingAs($member)->visit('/dashboard')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_bots_prefetches_and_global_privacy_control_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->visit('/about')->assertOk();
        $this->withHeader('User-Agent', self::FIREFOX)->withHeader('Sec-Purpose', 'prefetch')->visit('/about')->assertOk();
        $this->withHeaders(['Sec-Purpose' => '', 'Sec-GPC' => '1'])->visit('/about')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_nothing_is_counted_when_analytics_is_off(): void
    {
        config(['analytics.enabled' => false]);

        $this->visit('/about')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_a_failure_while_counting_never_breaks_the_page(): void
    {
        $this->app->instance(TrackingEligibility::class, new class(app(\App\Support\Analytics\NetworkLookup::class)) extends TrackingEligibility {
            public function visitor(\Illuminate\Http\Request $request): bool
            {
                throw new RuntimeException('Analytics is broken');
            }
        });

        $this->visit('/about')->assertOk()->assertSee('</html>', false);

        $this->assertDatabaseCount('analytics_page_views', 0);
    }
}
