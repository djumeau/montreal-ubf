<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use App\Support\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Images uploaded on the dashboards are made light for the pages (ImageOptimizer): turned upright, shrunk to fit their
 * slot and saved as WebP.
 */
class ImageOptimizerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('PHP GD without WebP support');
        }
    }

    /**
     * Upload of a photo-like image (noise, so it doesn't compress to nothing) in a format GD writes.
     */
    private function upload(int $width, int $height, string $format = 'jpeg', int $quality = 95): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 4) {
                imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'img');
        $format === 'png' ? imagepng($image, $path) : imagejpeg($image, $path, $quality);

        return new UploadedFile($path, "photo.{$format}", "image/{$format}", null, true);
    }

    /**
     * [width, height, mime] of a stored file.
     */
    private function stored(string $path): array
    {
        $info = getimagesizefromstring(Storage::disk('public')->get($path));

        return [$info[0], $info[1], $info['mime']];
    }

    public function test_a_large_photo_is_shrunk_to_its_slot_and_saved_as_webp(): void
    {
        $name = ImageOptimizer::store($this->upload(3000, 2000), 'images/test', 'desktop-1', 'public', 'desktop');

        $this->assertSame('desktop-1.webp', $name);
        $this->assertSame([1920, 1280, 'image/webp'], $this->stored('images/test/desktop-1.webp'));
    }

    public function test_each_slot_has_its_own_size_and_a_portrait_photo_keeps_its_proportions(): void
    {
        ImageOptimizer::store($this->upload(2000, 3000), 'images/test', 'mobile', 'public', 'mobile');
        ImageOptimizer::store($this->upload(1500, 1500), 'images/test', 'square', 'public', 'square');

        $this->assertSame([853, 1280, 'image/webp'], $this->stored('images/test/mobile.webp'));
        $this->assertSame([1080, 1080, 'image/webp'], $this->stored('images/test/square.webp'));
    }

    public function test_a_png_photo_becomes_webp_and_a_transparent_image_stays_transparent(): void
    {
        ImageOptimizer::store($this->upload(800, 600, 'png'), 'images/test', 'photo', 'public', 'desktop');
        $this->assertSame([800, 600, 'image/webp'], $this->stored('images/test/photo.webp'));

        // A logo: transparent background, opaque square in the middle
        $logo = imagecreatetruecolor(400, 400);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
        imagefilledrectangle($logo, 100, 100, 300, 300, imagecolorallocatealpha($logo, 200, 30, 30, 0));
        $path = tempnam(sys_get_temp_dir(), 'img');
        imagepng($logo, $path);

        ImageOptimizer::store(new UploadedFile($path, 'logo.png', 'image/png', null, true), 'images/test', 'logo', 'public', 'image');

        $result = imagecreatefromstring(Storage::disk('public')->get('images/test/logo.webp'));
        $this->assertSame(127, (imagecolorat($result, 10, 10) >> 24) & 0x7F, 'The corner is no longer transparent');
        $this->assertSame(0, (imagecolorat($result, 200, 200) >> 24) & 0x7F, 'The middle is no longer opaque');
    }

    public function test_a_phone_photo_taken_sideways_is_turned_upright(): void
    {
        if (!function_exists('exif_read_data')) {
            $this->markTestSkipped('PHP without its EXIF extension');
        }

        // 600 × 400 as stored, with the EXIF rotation of a phone held upright (6: turn 90° clockwise to view)
        $upload = $this->upload(600, 400);
        $jpeg = file_get_contents($upload->getRealPath());
        $tiff = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x01" . "\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00" . "\x00\x00\x00\x00";
        $exif = "Exif\x00\x00" . $tiff;
        file_put_contents($upload->getRealPath(), "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));

        ImageOptimizer::store($upload, 'images/test', 'phone', 'public', 'desktop');

        $this->assertSame([400, 600, 'image/webp'], $this->stored('images/test/phone.webp'));
    }

    public function test_an_image_already_light_and_small_enough_is_kept_as_it_came(): void
    {
        $upload = $this->upload(400, 300, 'jpeg', 30);

        $name = ImageOptimizer::store($upload, 'images/test', 'small', 'public', 'desktop');

        $this->assertSame('small.jpg', $name); // Extension from the file's content
        $this->assertSame(file_get_contents($upload->getRealPath()), Storage::disk('public')->get('images/test/small.jpg'));
    }

    public function test_an_event_image_uploaded_on_manage_schedule_is_stored_as_webp(): void
    {
        $event = Event::create([
            'title_en' => 'Christmas 2026',
            'category' => EventCategory::EVENT,
            'minimum_profile' => Role::GUEST,
            'start_date' => now()->addWeek(),
        ]);

        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]))
            ->post(route('event-images.store', $event), ['desktop' => $this->upload(2400, 1350)])
            ->assertSessionHasNoErrors();

        $filename = $event->fresh()->images['desktop'];

        $this->assertStringEndsWith('.webp', $filename);
        $this->assertSame([1920, 1080, 'image/webp'], $this->stored($event->imageDirectory() . '/' . $filename));
    }

    public function test_uploads_up_to_10_mb_are_accepted_unless_php_accepts_less(): void
    {
        $this->assertLessThanOrEqual(10240, ImageOptimizer::maxKilobytes());

        if ($request = ImageOptimizer::maxRequestKilobytes()) {
            $this->assertLessThanOrEqual($request, ImageOptimizer::maxKilobytes()); // One file always fits in a form
        }

        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]))
            ->get(route('manage-series'))
            ->assertSee('max ' . ImageOptimizer::maxMegabytes() . ' MB', false);
    }

    public function test_upload_forms_know_how_much_the_server_accepts_at_once(): void
    {
        if (!$request = ImageOptimizer::maxRequestKilobytes()) {
            $this->markTestSkipped('PHP without a post_max_size limit');
        }

        // Read by the upload script, which refuses files larger together before sending them (app.js)
        $this->actingAs(User::factory()->create(['role' => Role::ADMIN]))
            ->get(route('manage-series'))
            ->assertSee('data-max-request-bytes="' . $request * 1024 . '"', false)
            ->assertSee('The images sent together are larger than ' . round($request / 1024, 1) . ' MB.', false);
    }
}
