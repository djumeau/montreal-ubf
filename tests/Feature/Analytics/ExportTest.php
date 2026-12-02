<?php

namespace Tests\Feature\Analytics;

use App\Enums\Role;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsPageView;
use App\Models\User;
use App\Support\Analytics\AnalyticsFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 12:00', 'America/Toronto'));
        $this->admin = User::factory()->create(['role' => Role::ADMIN]);

        $sherbrooke = AnalyticsLocation::create(['country_code' => 'CA', 'region_code' => 'QC', 'region_name' => 'Quebec', 'city_name' => 'Sherbrooke']);

        foreach (['aaaaaaaaaaaaaaaa', 'bbbbbbbbbbbbbbbb'] as $visitor) {
            AnalyticsPageView::create([
                'occurred_at' => now(), 'occurred_on' => '2026-11-20', 'page_key' => 'about', 'route_name' => 'about', 'path' => '/about',
                'locale' => 'en_CA', 'visitor_key' => $visitor, 'browser' => 'Firefox', 'os' => 'Windows', 'device_type' => 'desktop',
                'location_id' => $sherbrooke->id,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * The CSV's lines without the byte-order mark, split into cells.
     */
    private function csv(string $content, string $separator = ','): array
    {
        $lines = array_filter(explode("\n", str_replace("\r", '', substr($content, 3))));

        return array_map(fn ($line) => str_getcsv($line, $separator, escape: ''), array_values($lines));
    }

    public function test_only_admin_and_elder_can_export(): void
    {
        $this->get('/analytics/export')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => Role::MEMBER]))->get('/analytics/export')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::ELDER]))->get('/analytics/export')->assertOk();
    }

    public function test_every_section_exports_a_csv(): void
    {
        foreach (AnalyticsFilters::SECTIONS as $section) {
            $response = $this->actingAs($this->admin)->get("/analytics/export?section={$section}")->assertOk();

            $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('attachment; filename=analytics_', $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith("\xEF\xBB\xBF", $response->streamedContent(), $section);
        }
    }

    public function test_the_export_holds_totals_only(): void
    {
        $this->withCookie('locale', 'en_CA');

        $response = $this->actingAs($this->admin)->get('/analytics/export?section=pages');
        $response->assertDownload('analytics_pages_2026-11-01_2026-11-20.csv');

        $this->assertSame([['Page', 'Page views', 'Visitors'], ['About', '2', '2']], $this->csv($response->streamedContent()));

        // No visitor keys, no addresses
        $this->assertStringNotContainsString('aaaaaaaaaaaaaaaa', $response->streamedContent());

        $places = $this->csv($this->actingAs($this->admin)->get('/analytics/export?section=locations')->streamedContent());
        $this->assertSame(['Country', 'Canada', '2'], $places[1]);
    }

    public function test_french_exports_use_semicolons(): void
    {
        $content = $this->withCookie('locale', 'fr_CA')->actingAs($this->admin)->get('/analytique/exporter?section=overview')->streamedContent();

        $this->assertSame(['Semaine', 'Pages vues', 'Visiteurs', 'Téléchargements'], $this->csv($content, ';')[0]);
        $this->assertContains(['2026-11-15', '2', '2', '0'], $this->csv($content, ';')); // Friday Nov 20 is in the week starting Sunday Nov 15
    }

    public function test_exports_are_logged(): void
    {
        Log::spy();

        $this->actingAs($this->admin)->get('/analytics/export?section=technology')->assertOk();

        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => $message === 'Analytics: CSV export'
            && $context['user_id'] === $this->admin->id && str_starts_with($context['file'], 'analytics_devices_'));
    }
}
