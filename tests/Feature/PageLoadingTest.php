<?php

namespace Tests\Feature;

use App\Support\HeroImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The first image of a page (home page hero, page banners) is fetched early from the <head>, one per screen size; the
 * home page's other slides are not in the page's styles, so they are fetched one at a time (heroCarousel, in app.js).
 */
class PageLoadingTest extends TestCase
{
    use RefreshDatabase;

    // The <head> of a page
    private function headOf(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        return substr($html, 0, strpos($html, '</head>'));
    }

    private function preload(string $url, string $media): string
    {
        return '<link rel="preload" as="image" href="' . e($url) . '" media="' . $media . '" fetchpriority="high">';
    }

    public function test_the_home_page_fetches_the_first_slide_early_and_the_others_later(): void
    {
        Storage::fake(HeroImages::DISK);

        foreach (['sunset', 'snow'] as $slug) {
            Storage::disk(HeroImages::DISK)->put("home/{$slug}-desktop.webp", 'image');
            Storage::disk(HeroImages::DISK)->put("home/{$slug}-mobile.webp", 'image');
        }

        $slides = HeroImages::all()->where('complete', true)->values();
        $html = $this->get(route('home'))->assertOk()->getContent(); // One visit: the first slide is picked at random
        $head = substr($html, 0, strpos($html, '</head>'));

        $this->assertSame(2, substr_count($head, 'rel="preload" as="image"'));

        // One slide preloaded (picked at random for each visit): its images; the other waits in data-image
        $first = $slides->first(fn (array $slide) => str_contains($head, e($slide['desktop']['url'])));
        $this->assertNotNull($first);
        $this->assertStringContainsString($this->preload($first['mobile']['url'], '(max-width: 767.98px)'), $head);
        $this->assertStringContainsString($this->preload($first['desktop']['url'], '(min-width: 768px)'), $head);

        $other = $slides->first(fn (array $slide) => $slide !== $first);
        $this->assertStringNotContainsString(e($other['desktop']['url']), $head);
        $this->assertStringContainsString('data-image="' . e($other['desktop']['url']) . '"', $html);
        $this->assertStringContainsString('data-image="' . e($other['mobile']['url']) . '"', $html);
    }

    public function test_without_slides_the_home_page_fetches_the_skyline_early(): void
    {
        Storage::fake(HeroImages::DISK);

        $head = $this->headOf(route('home'));

        $this->assertStringContainsString($this->preload(asset('images/montreal_skyline-mobile.jpg'), '(max-width: 767.98px)'), $head);
        $this->assertStringContainsString($this->preload(asset('images/montreal_skyline-desktop.jpg'), '(min-width: 768px)'), $head);
    }

    public function test_a_page_banner_is_fetched_early(): void
    {
        $head = $this->headOf(route('evenements'));

        $this->assertStringContainsString($this->preload(asset('storage/images/events/events_01-mobile.jpg'), '(max-width: 767.98px)'), $head);
        $this->assertStringContainsString($this->preload(asset('storage/images/events/events_01-desktop.jpg'), '(min-width: 768px)'), $head);
        $this->assertSame(2, substr_count($head, 'rel="preload" as="image"'));
    }

    public function test_the_page_has_one_stylesheet_of_its_own(): void
    {
        $this->assertStringNotContainsString('css/styles.css', $this->headOf(route('home')));
    }
}
