<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * API Access dashboard page: only Administrators can see, create, replace or revoke partner-site tokens.
 */
class ApiAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    /**
     * The token shown on the page after a create (the read-only field's value).
     */
    private function tokenIn(string $html): string
    {
        $this->assertSame(1, preg_match('/id="issued_token"[^>]*value="([^"]+)"/', $html, $match), 'No token shown');

        return html_entity_decode($match[1]);
    }

    public function test_only_administrators_can_open_create_or_revoke(): void
    {
        $client = ApiClient::create(['name' => 'www site', 'max_role' => Role::GUEST]);

        $this->post('/api-access', ['name' => 'x', 'max_role' => 'admin'])->assertRedirect(); // Signed out: to the login page

        foreach ([Role::ELDER, Role::LEADER, Role::MEMBER, Role::GUEST] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->get('/api-access')->assertForbidden();
            $this->actingAs($user)->get('/acces-api')->assertForbidden();
            $this->actingAs($user)->post('/api-access', ['name' => 'x', 'max_role' => 'admin'])->assertForbidden();
            $this->actingAs($user)->delete(route('api-access.destroy', $client))->assertForbidden();
        }

        $this->assertSame(1, ApiClient::count());
        $this->assertSame(0, $client->tokens()->count());
    }

    public function test_the_sidebar_link_is_shown_to_administrators_only(): void
    {
        $this->actingAs($this->user(Role::ADMIN))->get('/dashboard')->assertSee('/api-access', false);
        $this->actingAs($this->user(Role::ELDER))->get('/dashboard')->assertDontSee('/api-access', false);
    }

    public function test_an_administrator_creates_a_token_shown_once_and_never_kept_in_the_session(): void
    {
        $admin = $this->user(Role::ADMIN);

        $response = $this->actingAs($admin)->post('/api-access', ['name' => 'www site', 'max_role' => 'member'])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $token = $this->tokenIn($response->getContent());
        $this->assertSame(Role::MEMBER, ApiClient::where('name', 'www site')->value('max_role'));

        // Not in the session, and not shown again
        $this->assertStringNotContainsString(explode('|', $token)[1], serialize(session()->all()));
        $this->actingAs($admin)->get('/api-access')->assertOk()->assertDontSee('issued_token', false)->assertSee('www site');

        // It works on the API, up to its role
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/events')->assertOk()->assertJsonPath('meta.role', 'member');
    }

    public function test_creating_again_replaces_the_token_and_revoking_cuts_access(): void
    {
        $admin = $this->user(Role::ADMIN);

        $old = $this->tokenIn($this->actingAs($admin)->post('/api-access', ['name' => 'www site', 'max_role' => 'elder'])->getContent());
        $new = $this->tokenIn($this->actingAs($admin)->post('/api-access', ['name' => 'www site', 'max_role' => 'guest'])->getContent());

        $this->assertSame(1, ApiClient::count());
        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/events')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($new)->getJson('/api/events')->assertOk()->assertJsonPath('meta.role', 'guest');

        $this->actingAs($admin)->delete(route('api-access.destroy', ApiClient::first()))
            ->assertRedirect(route(__('nav.api-access.name'))) // The page in the current language
            ->assertSessionHas('status');

        $this->assertSame(0, ApiClient::count());
        $this->app['auth']->forgetGuards();
        $this->withToken($new)->getJson('/api/events')->assertUnauthorized();
    }

    public function test_the_form_is_validated(): void
    {
        $this->actingAs($this->user(Role::ADMIN))->from('/api-access')
            ->post('/api-access', ['name' => '', 'max_role' => 'pastor'])
            ->assertRedirect('/api-access')
            ->assertSessionHasErrorsIn('apiClient', ['name', 'max_role']);

        $this->assertSame(0, ApiClient::count());
    }
}
