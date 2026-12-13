<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_pages_start_dark_and_have_the_switch(): void
    {
        foreach (['/', '/en', '/about', '/events', '/bible-studies', '/bible-study-schedule', '/giving', '/contact', '/confidentiality', '/login'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('data-theme="dark"', false)
                ->assertSee('data-theme-toggle', false)
                ->assertSee("localStorage.getItem('theme')", false); // The saved choice, applied before the page is drawn
        }
    }

    public function test_the_dashboards_stay_dark_without_the_switch(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]));

        foreach (['/manage-studies', '/gerer-horaire', '/manage-users'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('data-theme="dark"', false)
                ->assertDontSee('data-theme-toggle', false)
                ->assertDontSee("localStorage.getItem('theme')", false);
        }
    }

    /** A colour changed in light mode but not put back by .theme-fixed would leak into the header, footer and photos */
    public function test_theme_fixed_puts_back_every_colour_light_mode_changes(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $colours = function (string $selector) use ($css): array {
            $this->assertSame(1, preg_match('/^' . preg_quote($selector, '/') . ' \{(.*?)^\}/ms', $css, $block));
            preg_match_all('/(--color-[\w-]+):/', $block[1], $names);

            return $names[1];
        };

        $this->assertNotEmpty($colours('[data-theme="light"]'));
        $this->assertSame($colours('[data-theme="light"]'), $colours('.theme-fixed'));
    }
}
