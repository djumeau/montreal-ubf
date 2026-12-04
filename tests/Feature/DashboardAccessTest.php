<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    // Management pages, English and French routes
    private const MANAGEMENT_PAGES = [
        '/manage-users', '/gerer-utilisateurs',
        '/manage-series', '/gerer-serie',
        '/manage-studies', '/gerer-etudes',
        '/manage-schedule', '/gerer-horaire',
    ];

    public function test_management_pages_are_refused_below_the_management_roles(): void
    {
        foreach ([Role::GUEST, Role::USER, Role::MEMBER, Role::LEADER] as $role) {
            $user = User::factory()->create(['role' => $role]);

            foreach (self::MANAGEMENT_PAGES as $page) {
                $this->actingAs($user)->get($page)->assertForbidden();
            }
        }
    }

    public function test_management_pages_open_for_admin_and_elder(): void
    {
        foreach ([Role::ADMIN, Role::ELDER] as $role) {
            $user = User::factory()->create(['role' => $role]);

            foreach (self::MANAGEMENT_PAGES as $page) {
                $this->actingAs($user)->get($page)->assertOk();
            }
        }
    }

    public function test_management_pages_send_visitors_to_the_login(): void
    {
        // To the login page in the language of the address: /login from /manage-users, /connexion from /gerer-utilisateurs
        foreach (self::MANAGEMENT_PAGES as $page) {
            $this->get($page)->assertRedirect(route(str_starts_with($page, '/gerer') ? 'connexion' : 'login'));
        }
    }

    public function test_clear_all_needs_a_signed_in_user(): void
    {
        // Not run for real: it would clear this machine's caches and compiled views
        Artisan::shouldReceive('call')->once()->with('optimize:clear');

        $this->get('/clear-all')->assertRedirect(route('connexion')); // One address: the login page of the default language (French)

        $this->actingAs(User::factory()->create(['role' => Role::USER]))
            ->get('/clear-all')
            ->assertOk()
            ->assertSee('All caches and compiled views have been cleared!');
    }
}
