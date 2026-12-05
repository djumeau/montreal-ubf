<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use App\Support\HeroImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * images:optimize makes the images already on the site light: WebP for those the database names (record updated) and
 * the slides, the same format and name for the others; originals kept in image-backups.
 */
class OptimizeImagesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Storage::fake(HeroImages::DISK);

        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('PHP GD without WebP support');
        }
    }

    /**
     * A heavy photo-like JPEG (noise, quality 95), well over the 150 KB the command starts at.
     */
    private function heavyJpeg(int $width = 2400, int $height = 1350): string
    {
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y += 3) {
            for ($x = 0; $x < $width; $x += 3) {
                imagefilledrectangle($image, $x, $y, $x + 2, $y + 2, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
            }
        }

        ob_start();
        imagejpeg($image, null, 95);

        return ob_get_clean();
    }

    private function event(): Event
    {
        return Event::create([
            'title_en' => 'Christmas 2026',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => '2026-12-13 11:00:00',
            'images' => ['desktop' => 'desktop-1.jpg'],
        ]);
    }

    public function test_without_apply_it_only_reports(): void
    {
        $event = $this->event();
        Storage::disk('public')->put($event->imageDirectory() . '/desktop-1.jpg', $original = $this->heavyJpeg());

        $this->artisan('images:optimize')
            ->expectsOutputToContain('1 image(s) to optimize')
            ->expectsOutputToContain('to WebP')
            ->expectsOutputToContain('nothing was changed')
            ->assertSuccessful();

        $this->assertSame($original, Storage::disk('public')->get($event->imageDirectory() . '/desktop-1.jpg'));
        $this->assertSame('desktop-1.jpg', $event->fresh()->images['desktop']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_image_the_database_names_becomes_webp_and_its_record_follows(): void
    {
        $event = $this->event();
        $directory = $event->imageDirectory();
        Storage::disk('public')->put("{$directory}/desktop-1.jpg", $original = $this->heavyJpeg());

        $this->artisan('images:optimize', ['--apply' => true])->assertSuccessful();

        $this->assertSame('desktop-1.webp', $event->fresh()->images['desktop']);
        Storage::disk('public')->assertMissing("{$directory}/desktop-1.jpg");

        $info = getimagesizefromstring(Storage::disk('public')->get("{$directory}/desktop-1.webp"));
        $this->assertSame([1920, 1080, 'image/webp'], [$info[0], $info[1], $info['mime']]);

        // The original is kept
        $this->assertSame($original, Storage::disk('local')->get("image-backups/public/{$directory}/desktop-1.jpg"));
    }

    public function test_an_image_named_in_the_page_code_keeps_its_name_and_format(): void
    {
        Storage::disk('public')->put('images/events/events-desktop.jpg', $original = $this->heavyJpeg());

        $this->artisan('images:optimize', ['--apply' => true])->assertSuccessful();

        $optimized = Storage::disk('public')->get('images/events/events-desktop.jpg');
        $info = getimagesizefromstring($optimized);

        $this->assertSame([1920, 1080, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
        $this->assertLessThan(strlen($original), strlen($optimized));
    }

    public function test_a_slide_becomes_webp_and_the_link_preview_copy_is_made_again(): void
    {
        Storage::disk(HeroImages::DISK)->put('home/sunset-desktop.jpg', $this->heavyJpeg());
        Storage::disk(HeroImages::DISK)->put('home/sunset-mobile.jpg', $this->heavyJpeg(1600, 1200));
        HeroImages::setShareSlug('sunset');
        Storage::disk(HeroImages::DISK)->delete(HeroImages::SHARE_IMAGE); // To see it made again

        $this->artisan('images:optimize', ['--apply' => true])->assertSuccessful();

        Storage::disk(HeroImages::DISK)->assertExists(['home/sunset-desktop.webp', 'home/sunset-mobile.webp', HeroImages::SHARE_IMAGE]);
        Storage::disk(HeroImages::DISK)->assertMissing(['home/sunset-desktop.jpg', 'home/sunset-mobile.jpg']);

        // Still one complete slide on the home page
        $slide = HeroImages::all()->sole();
        $this->assertTrue($slide['complete']);
        $this->assertSame('sunset-desktop.webp', $slide['desktop']['name']);
    }

    public function test_mobile_slides_done_before_their_size_was_made_smaller_are_done_once_more(): void
    {
        // Done at the earlier size (1080 px, the manifest recording no size), and an image done that fits its slot
        Storage::disk(HeroImages::DISK)->put('home/sunset-mobile.webp', $this->webp($this->heavyJpeg(1080, 1080)));
        Storage::disk('public')->put('images/banners/a-desktop.jpg', $banner = $this->heavyJpeg(1920, 1080));
        Storage::disk('local')->put('image-backups/manifest.json', json_encode([
            'private:home/sunset-mobile.webp' => ['action' => 'kept', 'file' => 'home/sunset-mobile.webp', 'before' => 1, 'after' => 1],
            'public:images/banners/a-desktop.jpg' => ['action' => 'same', 'file' => 'images/banners/a-desktop.jpg', 'before' => 1, 'after' => 1],
        ]));

        $this->artisan('images:optimize', ['--apply' => true])
            ->expectsOutputToContain('1 image(s) to optimize')
            ->expectsOutputToContain('All images are optimized')
            ->assertSuccessful();

        $info = getimagesizefromstring(Storage::disk(HeroImages::DISK)->get('home/sunset-mobile.webp'));
        $this->assertSame([900, 900], [$info[0], $info[1]]);
        $this->assertSame($banner, Storage::disk('public')->get('images/banners/a-desktop.jpg')); // Left alone

        // Recorded with its size: not done again
        $this->artisan('images:optimize')->expectsOutputToContain('0 image(s) to optimize');
    }

    private function webp(string $jpeg): string
    {
        ob_start();
        imagewebp(imagecreatefromstring($jpeg), null, 95);

        return ob_get_clean();
    }

    public function test_it_goes_a_few_at_a_time_and_never_does_an_image_twice(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            Storage::disk('public')->put("images/banners/{$name}-desktop.jpg", $this->heavyJpeg(2000, 1000));
        }
        Storage::disk('public')->put('images/banners/small.jpg', str_repeat('x', 1000)); // Under 150 KB: left alone

        $this->artisan('images:optimize', ['--apply' => true, '--limit' => 2])
            ->expectsOutputToContain('1 image(s) left')
            ->assertSuccessful();

        $this->artisan('images:optimize', ['--apply' => true, '--limit' => 2])
            ->expectsOutputToContain('1 image(s) to optimize')
            ->expectsOutputToContain('All images are optimized')
            ->assertSuccessful();

        $this->artisan('images:optimize')->expectsOutputToContain('0 image(s) to optimize, 0 KB in all; 3 already done.');

        $this->assertCount(3, json_decode(Storage::disk('local')->get('image-backups/manifest.json'), true));
    }

    public function test_the_web_route_is_for_admins_and_only_reports_without_apply(): void
    {
        Storage::disk('public')->put('images/events/events-desktop.jpg', $original = $this->heavyJpeg());

        $this->get('/optimize-images')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => Role::ELDER]))->get('/optimize-images')->assertForbidden();

        $admin = User::factory()->create(['role' => Role::ADMIN]);

        $this->actingAs($admin)->get('/optimize-images')->assertOk()->assertSee('nothing was changed');
        $this->assertSame($original, Storage::disk('public')->get('images/events/events-desktop.jpg'));

        $this->actingAs($admin)->get('/optimize-images?apply=1')->assertOk()->assertSee('All images are optimized');
        $this->assertNotSame($original, Storage::disk('public')->get('images/events/events-desktop.jpg'));
    }
}
