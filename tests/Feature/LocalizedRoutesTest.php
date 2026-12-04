<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages with an English and a French address (config/localized-routes.php): the address sets the language,
 * the visitor's choice is remembered, and the language switch goes to the same page in the other language.
 */
class LocalizedRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_listed_pair_names_two_existing_routes_of_the_same_page(): void
    {
        $routes = app('router')->getRoutes();

        foreach (config('localized-routes.pairs') as $english => $french) {
            $this->assertNotNull($routes->getByName($english), "No route named {$english}");
            $this->assertNotNull($routes->getByName($french), "No route named {$french}");
            $this->assertSame(
                $routes->getByName($english)->getActionName(),
                $routes->getByName($french)->getActionName(),
                "{$english} and {$french} show different pages",
            );
        }
    }

    public function test_the_address_sets_the_language_whatever_the_cookie_says(): void
    {
        $this->withCookie('locale', 'fr_CA')->get('/about')
            ->assertOk()
            ->assertSee('<html lang="en-CA">', false)
            ->assertCookie('locale', 'en_CA'); // Remembered for the pages with one address

        $this->withCookie('locale', 'en_CA')->get('/apropos')
            ->assertOk()
            ->assertSee('<html lang="fr-CA">', false)
            ->assertCookie('locale', 'fr_CA');
    }

    public function test_pages_with_one_address_follow_the_cookie(): void
    {
        // /clear-all has one address: a visitor without an account goes to the login page of the cookie's language
        $this->withCookie('locale', 'en_CA')->get('/clear-all')
            ->assertRedirect(route('login'))
            ->assertCookieMissing('locale'); // Nothing new to remember

        $this->withCookie('locale', 'fr_CA')->get('/clear-all')->assertRedirect(route('connexion'));
        $this->withCookie('locale', 'xx_XX')->get('/clear-all')->assertRedirect(route('connexion')); // Not a language of the site: the default one
    }

    public function test_the_home_page_is_french_at_slash_and_english_at_en(): void
    {
        $this->get('/')->assertOk()->assertSee('<html lang="fr-CA">', false); // Search engines: no cookie
        $this->get('/en')->assertOk()->assertSee('<html lang="en-CA">', false);

        // A visitor who chose English goes on from "/" to "/en"; one who chose French stays
        $this->withCookie('locale', 'en_CA')->get('/')->assertRedirect(route('home.en'));
        $this->withCookie('locale', 'fr_CA')->get('/')->assertOk();
    }

    public function test_the_language_switch_goes_from_the_english_home_page_to_the_french_one(): void
    {
        // "/" sends a visitor whose cookie says English on to "/en": the switch must save French before going to "/"
        $switch = route('locale', 'fr_CA');

        $this->withCookie('locale', 'en_CA')->get('/en')->assertSee('href="' . $switch . '"', false);

        $this->withCookie('locale', 'en_CA')->from(url('/en'))->get($switch)
            ->assertRedirect(route('home'))
            ->assertCookie('locale', 'fr_CA');

        $this->withCookie('locale', 'fr_CA')->get('/')->assertOk()->assertSee('<html lang="fr-CA">', false); // Stays in French

        // And back: straight to "/en"
        $this->withCookie('locale', 'fr_CA')->get('/')->assertSee('href="' . route('home.en') . '"', false);
    }

    public function test_the_contact_page_is_english_at_contact_and_french_at_nous_joindre(): void
    {
        $this->get('/contact')->assertOk()->assertSee('<html lang="en-CA">', false);
        $this->get('/nous-joindre')->assertOk()->assertSee('<html lang="fr-CA">', false)
            ->assertSee('href="/nous-joindre"', false); // The French menu links to it
    }

    public function test_the_language_switch_links_to_the_same_page_in_the_other_language(): void
    {
        $this->get('/apropos')->assertSee('href="' . url('/about') . '"', false);
        $this->get('/about')->assertSee('href="' . url('/apropos') . '"', false);

        // The search and page of the list are kept, written once for HTML ("&amp;")
        $this->get('/evenements?search=noel&page=2')
            ->assertSee('href="' . url('/events') . '?search=noel&amp;page=2"', false);
    }

    public function test_pages_tell_search_engines_where_their_other_language_version_is(): void
    {
        $this->get('/about')
            ->assertSee('<link rel="alternate" hreflang="fr-CA" href="' . url('/apropos') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="en-CA" href="' . url('/about') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="' . url('/apropos') . '">', false); // French, the default

        // Only the page number is kept, as in the canonical address
        $this->get('/evenements?search=noel&page=2')
            ->assertSee('hreflang="en-CA" href="' . url('/events') . '?page=2"', false);

        // The home page: "/" and "/en"
        $this->get('/en')
            ->assertSee('<link rel="alternate" hreflang="fr-CA" href="' . route('home') . '">', false)
            ->assertSee('<link rel="alternate" hreflang="en-CA" href="' . route('home.en') . '">', false);

        // None for a page kept out of search engines
        $this->get('/connexion')->assertDontSee('hreflang', false);
    }

    public function test_the_language_route_goes_to_the_previous_page_in_that_language(): void
    {
        $this->from(url('/apropos'))->get('/language/en_CA')
            ->assertRedirect(url('/about'))
            ->assertCookie('locale', 'en_CA');

        $this->from(url('/nous-joindre'))->get('/language/en_CA')
            ->assertRedirect(url('/contact'));
    }

    public function test_the_language_route_never_sends_visitors_to_another_site(): void
    {
        // To the home page instead, in the language chosen
        $this->from('https://elsewhere.example/apropos')->get('/language/en_CA')
            ->assertRedirect(route('home.en'));

        $this->from(url('/') . '.elsewhere.example/page')->get('/language/fr_CA') // Starts like this site's address
            ->assertRedirect(route('home'));
    }

    public function test_visitors_without_an_account_log_in_in_the_language_of_the_address(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/tableau')->assertRedirect(route('connexion'));
    }
}
