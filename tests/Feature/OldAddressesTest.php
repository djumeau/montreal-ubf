<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Addresses of earlier versions of the site, still known to Google and in old links (routes/web.php).
 */
class OldAddressesTest extends TestCase
{
    use RefreshDatabase;

    public static function movedPages(): array
    {
        return [
            'French home' => ['/fr', '/'],
            'index.html' => ['/index.html', '/'],
            'index_fr.html' => ['/index_fr.html', '/'],
            'about.html' => ['/about.html', '/about'],
            'English about' => ['/en/about', '/about'],
            'English events' => ['/en/event/list', '/events'],
            'French events' => ['/event/list', '/evenements'],
            'French privacy policy' => ['/fr/privacy', '/confidentialite'],
            'French giving' => ['/donnez', '/donner'],
        ];
    }

    #[DataProvider('movedPages')]
    public function test_an_old_address_leads_for_good_to_todays_page(string $old, string $current): void
    {
        $this->get($old)->assertStatus(301)->assertRedirect($current); // 301, not 302: Google then replaces the address

        $this->get($current)->assertOk(); // Straight to a page that works, not to another redirect
    }

    public static function gonePages(): array
    {
        return [
            'news item' => ['/en/news/show/2'],
            'news list' => ['/fr/news/list'],
            'old document address' => ['/view-pdf/nt/john_2026/jn_11.01-16.q.fr.docx'],
            'registration' => ['/register'],
        ];
    }

    #[DataProvider('gonePages')]
    public function test_an_old_page_with_no_equivalent_stays_not_found(string $old): void
    {
        $this->get($old)->assertNotFound(); // Not sent to the home page: Google treats that as an error too
    }
}
