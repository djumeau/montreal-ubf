<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\SiteFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Maintenance dashboard page: only Administrators can clear the caches and run the migrations. The migrate button is
 * disabled when every migration has run. Artisan is mocked where a real run would clear this machine's caches.
 */
class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_only_administrators_can_open_or_use_it(): void
    {
        $this->get('/maintenance')->assertRedirect(); // Signed out: to the login page
        $this->post('/maintenance/clear-caches')->assertRedirect();

        foreach ([Role::ELDER, Role::LEADER, Role::MEMBER, Role::GUEST] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->get('/maintenance')->assertForbidden();
            $this->actingAs($user)->post('/maintenance/clear-caches')->assertForbidden();
            $this->actingAs($user)->post('/maintenance/migrate')->assertForbidden();
        }
    }

    public function test_the_sidebar_link_is_shown_to_administrators_only(): void
    {
        $this->actingAs($this->user(Role::ADMIN))->get('/dashboard')->assertSee('/maintenance', false);
        $this->actingAs($this->user(Role::ELDER))->get('/dashboard')->assertDontSee('/maintenance', false);
    }

    public function test_the_migrate_button_is_disabled_when_every_migration_has_run(): void
    {
        $this->actingAs($this->user(Role::ADMIN))->get('/maintenance')
            ->assertOk()
            ->assertSee('data-test="no-pending-migrations"', false)
            ->assertDontSee('data-test="pending-migrations"', false)
            ->assertSeeInOrder(['data-test="run-migrations-button"', 'disabled'], false);
    }

    public function test_a_new_migration_file_is_listed_and_enables_the_button(): void
    {
        $path = database_path('migrations/2999_01_01_000000_maintenance_test_pending.php');
        File::put($path, "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\n\nreturn new class extends Migration {\n    public function up(): void {}\n};\n");

        try {
            $response = $this->actingAs($this->user(Role::ADMIN))->get('/maintenance');
        } finally {
            File::delete($path);
        }

        $response->assertOk()
            ->assertSee('data-test="pending-migrations"', false)
            ->assertSee('2999_01_01_000000_maintenance_test_pending')
            ->assertDontSee('data-test="no-pending-migrations"', false);

        $this->assertDoesNotMatchRegularExpression('/data-test="run-migrations-button"\s+disabled/', $response->getContent());
    }

    public function test_clear_caches_runs_optimize_clear_and_shows_its_output(): void
    {
        Artisan::shouldReceive('call')->once()->with('optimize:clear');
        Artisan::shouldReceive('output')->once()->andReturn('Caches cleared.');

        $this->actingAs($this->user(Role::ADMIN))
            ->post('/maintenance/clear-caches')
            ->assertRedirect(route('maintenance'))
            ->assertSessionHas('maintenance-output', 'Caches cleared.');
    }

    public function test_a_feature_live_after_the_privacy_policy_date_is_flagged_on_the_page_and_in_the_sidebar(): void
    {
        config([
            'site-features.privacy_policy_updated' => '2026-12-13',
            'site-features.features' => [
                'contact-form' => ['area' => 'public', 'status' => 'live', 'live_since' => '2026-09-18', 'personal_data' => true],
                'seo' => ['area' => 'technical', 'status' => 'live', 'live_since' => '2026-12-14', 'personal_data' => false],
                'calendar-import' => ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-17', 'personal_data' => true],
            ],
        ]);

        $features = SiteFeatures::all()->keyBy('key');
        $this->assertSame(SiteFeatures::COVERED, $features['contact-form']['privacy']);
        $this->assertSame(SiteFeatures::NOT_NEEDED, $features['seo']['privacy']); // After the policy, but no personal data
        $this->assertSame(SiteFeatures::UPDATE_NEEDED, $features['calendar-import']['privacy']);

        $admin = $this->user(Role::ADMIN);

        $this->actingAs($admin)->get('/maintenance')
            ->assertOk()
            ->assertSee('data-test="privacy-update-needed"', false)
            ->assertSee('data-feature="calendar-import"', false)
            ->assertSee('data-test="privacy-badge"', false);

        $this->actingAs($admin)->get('/dashboard')->assertSee('data-test="privacy-badge"', false);
    }

    public function test_updating_the_policy_date_or_reviewing_the_feature_clears_the_flag(): void
    {
        $calendarImport = ['area' => 'dashboard', 'status' => 'live', 'live_since' => '2026-12-17', 'personal_data' => true];

        config(['site-features.privacy_policy_updated' => '2026-12-17', 'site-features.features' => ['calendar-import' => $calendarImport]]);
        $this->assertSame(SiteFeatures::COVERED, SiteFeatures::all()->first()['privacy']);

        config(['site-features.privacy_policy_updated' => '2026-12-13', 'site-features.features' => [
            'calendar-import' => $calendarImport + ['privacy_reviewed' => '2026-12-20'],
        ]]);
        $this->assertSame(SiteFeatures::REVIEWED, SiteFeatures::all()->first()['privacy']);

        $this->actingAs($this->user(Role::ADMIN))->get('/maintenance')
            ->assertSee('data-test="privacy-ok"', false)
            ->assertDontSee('data-test="privacy-update-needed"', false)
            ->assertDontSee('data-test="privacy-badge"', false);
    }

    public function test_the_privacy_policy_page_shows_the_date_from_the_config(): void
    {
        config(['site-features.privacy_policy_updated' => '2027-01-05']);

        $this->withCookie('locale', 'en_CA')->get('/confidentiality')->assertSee('Last updated: January 5, 2027');
    }

    public function test_every_feature_has_a_name_and_description_in_both_languages(): void
    {
        foreach (array_keys(config('site-features.features')) as $key) {
            foreach (['en_CA', 'fr_CA'] as $locale) {
                foreach (['name', 'description'] as $field) {
                    $line = "dashboard/maintenance/features.{$key}.{$field}";
                    $this->assertNotSame($line, trans($line, [], $locale), "Missing {$locale} {$field} of {$key}");
                }
            }
        }
    }

    public function test_administrators_download_the_feature_summary_as_a_word_document(): void
    {
        $this->actingAs($this->user(Role::ELDER))->get('/maintenance/features.docx')->assertForbidden();

        $response = $this->actingAs($this->user(Role::ADMIN))->withCookie('locale', 'en_CA')->get('/maintenance/features.docx');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringContainsString('.docx', $response->headers->get('Content-Disposition'));

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertNotFalse(simplexml_load_string($xml), 'document.xml is not valid XML');
        $this->assertStringContainsString('Google Calendar import', $xml);
        $this->assertStringContainsString('Privacy Policy', $xml);
    }

    public function test_migrate_does_nothing_when_every_migration_has_run(): void
    {
        Artisan::shouldReceive('call')->never();

        $this->actingAs($this->user(Role::ADMIN))
            ->post('/maintenance/migrate')
            ->assertRedirect(route('maintenance'))
            ->assertSessionHas('maintenance-output', __('dashboard/maintenance/index.no_migrations_to_run'));
    }
}
