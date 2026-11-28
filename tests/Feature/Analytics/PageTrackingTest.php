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

        $this->withHeader('User-Agent', self::FIREFOX);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_public_page_view_is_recorded_once(): void
    {
        $this->get('/about')->assertOk();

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
        $this->withCookie('locale', 'fr_CA')->get('/apropos')->assertOk();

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

        $this->get("/etudes-bibliques/{$study->id}")->assertOk();

        $view = AnalyticsPageView::sole();
        $this->assertSame('bible-study', $view->page_key);
        $this->assertSame($study->id, $view->subject_id);
    }

    public function test_the_query_string_is_not_kept(): void
    {
        $this->get('/about?utm_source=newsletter&email=someone@example.com')->assertOk();

        $this->assertSame('/about', AnalyticsPageView::sole()->path);
    }

    public function test_only_the_domain_of_another_site_is_kept_as_referrer(): void
    {
        $this->withHeader('Referer', 'https://www.Google.com/search?q=bible+study+montreal')->get('/about');
        $this->withHeader('Referer', url('/events'))->get('/giving'); // Link within the site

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
            ->get('/about');

        $view = AnalyticsPageView::with('location')->sole();
        $this->assertSame(['Safari', 'iOS', 'mobile'], [$view->browser, $view->os, $view->device_type]);
        $this->assertSame('Sherbrooke', $view->location->city_name);

        // Nowhere in the row
        $this->assertStringNotContainsString('132.210.1.1', json_encode($view->getAttributes()));
    }

    public function test_the_same_visitor_keeps_one_key_for_the_day(): void
    {
        $this->get('/about');
        $this->get('/giving');
        $this->withHeader('User-Agent', self::IPHONE)->get('/about'); // Another browser

        $this->assertSame(2, AnalyticsPageView::distinct()->count('visitor_key'));
    }

    public function test_the_day_follows_montreal_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 03:30', 'UTC')); // 10:30 p.m. on November 30 in Montreal

        $this->get('/about');

        $this->assertSame('2026-11-30', AnalyticsPageView::sole()->occurred_on->toDateString());
    }

    public function test_signed_in_visitors_are_counted_without_their_account(): void
    {
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->actingAs($member)->get('/about');

        $view = AnalyticsPageView::sole();
        $this->assertTrue($view->is_authenticated);
        $this->assertArrayNotHasKey('user_id', $view->getAttributes());
    }

    public function test_admin_and_elder_visits_are_not_counted(): void
    {
        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/about')->assertOk();
        }

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_dashboard_login_errors_and_redirects_are_not_counted(): void
    {
        $member = User::factory()->create(['role' => Role::MEMBER]);

        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect();      // Visitors are sent to the login
        $this->get('/etudes-bibliques/999')->assertNotFound();
        $this->get('/no-such-page')->assertNotFound();
        $this->actingAs($member)->get('/dashboard')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_bots_prefetches_and_global_privacy_control_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->get('/about')->assertOk();
        $this->withHeader('User-Agent', self::FIREFOX)->withHeader('Sec-Purpose', 'prefetch')->get('/about')->assertOk();
        $this->withHeaders(['Sec-Purpose' => '', 'Sec-GPC' => '1'])->get('/about')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_nothing_is_counted_when_analytics_is_off(): void
    {
        config(['analytics.enabled' => false]);

        $this->get('/about')->assertOk();

        $this->assertDatabaseCount('analytics_page_views', 0);
    }

    public function test_a_failure_while_counting_never_breaks_the_page(): void
    {
        $this->app->instance(TrackingEligibility::class, new class extends TrackingEligibility {
            public function visitor(\Illuminate\Http\Request $request): bool
            {
                throw new RuntimeException('Analytics is broken');
            }
        });

        $this->get('/about')->assertOk()->assertSee('</html>', false);

        $this->assertDatabaseCount('analytics_page_views', 0);
    }
}
