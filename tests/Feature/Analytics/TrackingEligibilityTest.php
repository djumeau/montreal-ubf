<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use App\Support\Analytics\MaxMindNetworkLookup;
use App\Support\Analytics\NetworkLookup;
use App\Support\Analytics\TrackingEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrackingEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private TrackingEligibility $eligibility;

    protected function setUp(): void
    {
        parent::setUp();

        $this->eligibility = app(TrackingEligibility::class);
    }

    /**
     * A request to a path, matched to its route like the router does.
     */
    private function request(string $path, string $method = 'GET', array $headers = [], ?User $user = null): Request
    {
        $server = ['HTTP_USER_AGENT' => self::BROWSER, 'HTTP_ACCEPT_LANGUAGE' => 'en-CA,en;q=0.9', 'HTTP_SEC_FETCH_MODE' => 'navigate'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $request = Request::create($path, $method, server: $server);
        $route = Route::getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function html(int $status = 200): Response
    {
        return new Response('<html></html>', $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function test_a_browser_get_request_is_counted(): void
    {
        $this->assertTrue($this->eligibility->visitor($this->request('/about')));
    }

    public function test_scripts_copying_a_browsers_user_agent_without_its_headers_are_not_counted(): void
    {
        $firefox = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_8 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6 Mobile/15E148 Safari/604.1';
        $oldChrome = 'Mozilla/5.0 (Windows NT 6.1) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/70.0.3538.110 Safari/537.36';

        // No languages: no browser leaves this out
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['Accept-Language' => ''])));

        // Chrome and Firefox always send Sec-Fetch-Mode
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['Sec-Fetch-Mode' => ''])));
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['User-Agent' => $firefox, 'Sec-Fetch-Mode' => ''])));

        // Older iPhones and old Chrome versions don't send it: still counted with their languages
        $this->assertTrue($this->eligibility->visitor($this->request('/about', headers: ['User-Agent' => $iphone, 'Sec-Fetch-Mode' => ''])));
        $this->assertTrue($this->eligibility->visitor($this->request('/about', headers: ['User-Agent' => $oldChrome, 'Sec-Fetch-Mode' => ''])));

        // The check can be turned off (ANALYTICS_REQUIRE_BROWSER_HEADERS=false)
        config(['analytics.require_browser_headers' => false]);
        $this->assertTrue($this->eligibility->visitor($this->request('/about', headers: ['Accept-Language' => '', 'Sec-Fetch-Mode' => ''])));
    }

    public function test_visits_from_hosting_companies_are_not_counted(): void
    {
        // A fake lookup: 3.x.x.x is a cloud (like Amazon's), anything else isn't
        $eligibility = new TrackingEligibility(new class implements NetworkLookup {
            public function isHosting(string $ip): bool
            {
                return str_starts_with($ip, '3.');
            }
        });

        $from = function (string $ip) {
            $request = $this->request('/about');
            $request->server->set('REMOTE_ADDR', $ip);

            return $request;
        };

        $this->assertFalse($eligibility->visitor($from('3.15.20.1')));   // Cloud
        $this->assertTrue($eligibility->visitor($from('132.210.1.1')));  // University network
        $this->assertTrue($eligibility->visitor($from('192.168.1.20'))); // Private network: not looked up

        config(['analytics.hosting_networks.enabled' => false]);         // ANALYTICS_EXCLUDE_HOSTING=false
        $this->assertTrue($eligibility->visitor($from('3.15.20.1')));
    }

    public function test_the_asn_database_recognizes_clouds_but_not_ordinary_networks(): void
    {
        $database = storage_path('app/geoip/GeoLite2-ASN.mmdb');
        if (!is_file($database)) {
            $this->markTestSkipped('GeoLite2 ASN database not downloaded to ' . $database);
        }

        $lookup = new MaxMindNetworkLookup($database);

        $this->assertTrue($lookup->isHosting('8.8.8.8'));      // Google
        $this->assertTrue($lookup->isHosting('52.94.236.248')); // Amazon (AWS)
        $this->assertFalse($lookup->isHosting('132.210.1.1'));  // Université de Sherbrooke
        $this->assertFalse($lookup->isHosting('24.48.0.1'));    // Videotron (home internet in Quebec)
        $this->assertFalse($lookup->isHosting('127.0.0.1'));    // Not public: never looked up
    }

    public function test_without_the_asn_database_visits_are_counted_as_before(): void
    {
        $this->assertFalse((new MaxMindNetworkLookup('/nowhere/GeoLite2-ASN.mmdb'))->isHosting('8.8.8.8'));
    }

    public function test_bots_scripts_and_missing_user_agents_are_not_counted(): void
    {
        foreach ([
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'curl/8.5.0',
            'python-requests/2.32.3',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36',
            'UptimeRobot/2.0',
            '',
        ] as $userAgent) {
            $this->assertTrue($this->eligibility->isBot($userAgent), $userAgent);
        }

        $this->assertFalse($this->eligibility->isBot(self::BROWSER));
    }

    public function test_head_and_post_requests_prefetches_and_global_privacy_control_are_not_counted(): void
    {
        $this->assertFalse($this->eligibility->visitor($this->request('/about', 'HEAD')));
        $this->assertFalse($this->eligibility->visitor($this->request('/contact', 'POST')));
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['Sec-Purpose' => 'prefetch'])));
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['Purpose' => 'prefetch'])));
        $this->assertFalse($this->eligibility->visitor($this->request('/about', headers: ['Sec-GPC' => '1'])));
    }

    public function test_admin_and_elder_are_not_counted_but_other_accounts_are(): void
    {
        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertFalse($this->eligibility->visitor($this->request('/about', user: $user)), $role->value);
        }

        foreach ([Role::GUEST, Role::USER, Role::MEMBER, Role::LEADER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertTrue($this->eligibility->visitor($this->request('/about', user: $user)), $role->value);
        }
    }

    public function test_nothing_is_counted_when_analytics_is_off(): void
    {
        config(['analytics.enabled' => false]);

        $this->assertFalse($this->eligibility->visitor($this->request('/about')));
    }

    public function test_english_and_french_routes_count_as_one_page(): void
    {
        $this->assertSame(
            ['key' => 'about', 'route' => 'about', 'subject_id' => null],
            $this->eligibility->page($this->request('/about'), $this->html()),
        );
        $this->assertSame(
            ['key' => 'about', 'route' => 'apropos', 'subject_id' => null],
            $this->eligibility->page($this->request('/apropos'), $this->html()),
        );
    }

    public function test_details_pages_keep_the_study_or_event_shown(): void
    {
        $this->assertSame(
            ['key' => 'bible-study', 'route' => 'etudes-bibliques.visionner', 'subject_id' => 12],
            $this->eligibility->page($this->request('/etudes-bibliques/12'), $this->html()),
        );

        // Bound to its model by the time the page is shown
        $request = $this->request('/events/7');
        $request->route()->setParameter('event', (new Event)->forceFill(['id' => 7]));

        $this->assertSame(
            ['key' => 'event', 'route' => 'events.show', 'subject_id' => 7],
            $this->eligibility->page($request, $this->html()),
        );
    }

    public function test_dashboard_login_documents_and_other_routes_are_not_pages(): void
    {
        foreach (['/dashboard', '/manage-studies', '/login', '/connexion', '/documents/1', '/language/fr_CA', '/bible-studies/create'] as $path) {
            $this->assertNull($this->eligibility->page($this->request($path), $this->html()), $path);
        }
    }

    public function test_errors_redirects_and_non_html_responses_are_not_counted(): void
    {
        $this->assertNull($this->eligibility->page($this->request('/about'), $this->html(404)));
        $this->assertNull($this->eligibility->page($this->request('/about'), $this->html(500)));
        $this->assertNull($this->eligibility->page($this->request('/about'), new Response('', 302, ['Location' => '/'])));
        $this->assertNull($this->eligibility->page($this->request('/about'), new Response('{}', 200, ['Content-Type' => 'application/json'])));
    }
}
