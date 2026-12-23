<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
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

    public function test_migrate_does_nothing_when_every_migration_has_run(): void
    {
        Artisan::shouldReceive('call')->never();

        $this->actingAs($this->user(Role::ADMIN))
            ->post('/maintenance/migrate')
            ->assertRedirect(route('maintenance'))
            ->assertSessionHas('maintenance-output', __('dashboard/maintenance/index.no_migrations_to_run'));
    }
}
