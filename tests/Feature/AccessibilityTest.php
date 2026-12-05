<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What screen readers (and PageSpeed's Accessibility and SEO scores) need on the public pages: every image has an alt
 * (empty for a decorative one), every button and link a name (its text, an aria-label, or the alt of its image).
 */
class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'home (French)' => ['home'],
            'home (English)' => ['home.en'],
            'giving' => ['donner'],
            'events' => ['evenements'],
        ];
    }

    private function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);

        return new \DOMXPath($dom);
    }

    // Name a screen reader gives an element: aria-label, else its text and the alt of its images
    private function accessibleName(\DOMElement $element): string
    {
        $name = trim($element->getAttribute('aria-label'));

        if ($name === '') {
            $name = trim($element->textContent);

            foreach ($element->getElementsByTagName('img') as $image) {
                $name .= $image->getAttribute('alt');
            }
        }

        return trim($name);
    }

    #[DataProvider('pages')]
    public function test_images_have_alt_and_buttons_and_links_have_names(string $route): void
    {
        $xpath = $this->dom($this->get(route($route))->assertOk()->getContent());

        foreach ($xpath->query('//img') as $image) {
            $this->assertTrue($image->hasAttribute('alt'), 'Image without alt: ' . $image->getAttribute('src'));
        }

        foreach ($xpath->query('//button | //a[@href]') as $element) {
            $this->assertNotSame('', $this->accessibleName($element),
                "<{$element->nodeName}> without a name: " . $element->ownerDocument->saveHTML($element));
        }
    }

    public function test_an_event_page_too(): void
    {
        $event = Event::create([
            'title_en' => 'Christmas 2026',
            'title_fr' => 'Noël 2026',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => now()->addWeek(),
        ]);

        $xpath = $this->dom($this->get(route('evenements.show', $event))->assertOk()->getContent());

        foreach ($xpath->query('//img') as $image) {
            $this->assertTrue($image->hasAttribute('alt'), 'Image without alt: ' . $image->getAttribute('src'));
        }

        foreach ($xpath->query('//button | //a[@href]') as $element) {
            $this->assertNotSame('', $this->accessibleName($element),
                "<{$element->nodeName}> without a name: " . $element->ownerDocument->saveHTML($element));
        }
    }

    public function test_the_menu_button_says_whether_the_menu_is_open(): void
    {
        $button = $this->dom($this->get(route('home'))->getContent())->query('//button[@id="hamburger"]')->item(0);

        $this->assertSame('Menu', $button->getAttribute('aria-label'));
        $this->assertSame('mobile-menu', $button->getAttribute('aria-controls'));
        $this->assertSame('false', $button->getAttribute('aria-expanded'));
    }
}
