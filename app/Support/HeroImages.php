<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Images of the home page hero, kept in private storage (storage/app/private/home) and served by the private.home route.
 * A slide is a pair of files sharing a name: "montreal-sunset-desktop.jpg" and "montreal-sunset-mobile.jpg".
 * No table: the folder is the list, so files copied there by hand show up too.
 */
class HeroImages
{
    public const DISK = 'private';
    public const DIRECTORY = 'home';

    // File name endings, one image of each per slide
    public const TYPES = ['desktop', 'mobile'];

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public const MAX_KILOBYTES = 5120; // 5 MB, unless the server accepts less (see maxKilobytes)

    // Slide chosen on Manage Home Page as the image of link previews (Facebook, WhatsApp, …): {"slug": "montreal-sunset"}
    public const SHARE_FILE = self::DIRECTORY . '/share-image.json';

    // Copy of that slide's desktop image made for link previews: their own size (1.91:1), cropped from the center and light
    // enough for WhatsApp, which drops the picture of a preview when the image is much heavier than about 300 KB
    public const SHARE_IMAGE = self::DIRECTORY . '/share-image.jpg';
    public const SHARE_WIDTH = 1200;
    public const SHARE_HEIGHT = 630;
    public const SHARE_QUALITY = 80;

    /**
     * Slides of the folder, newest first: ['slug', 'complete', 'uploaded_at', 'desktop' => image|null, 'mobile' => image|null],
     * an image being ['name', 'url', 'uploaded_at'].
     */
    public static function all(): Collection
    {
        $disk = Storage::disk(self::DISK);
        $slides = [];

        foreach ($disk->files(self::DIRECTORY) as $path) {
            $name = basename($path);

            if (!$parts = self::parse($name)) {
                continue; // Not named "...-desktop" / "...-mobile", or not an image
            }

            $modified = $disk->lastModified($path);

            $slides[$parts['slug']][$parts['type']] = [
                'name' => $name,
                'url' => route('private.home', $name) . '?v=' . $modified, // A replaced image is not shown from the browser's cache
                'uploaded_at' => Carbon::createFromTimestamp($modified, config('app.timezone')),
            ];
        }

        return collect($slides)
            ->map(fn (array $images, string $slug) => [
                'slug' => $slug,
                'desktop' => $images['desktop'] ?? null,
                'mobile' => $images['mobile'] ?? null,
                'complete' => count($images) === count(self::TYPES),
                'uploaded_at' => collect($images)->max('uploaded_at'),
            ])
            ->sortByDesc('uploaded_at')
            ->values();
    }

    /**
     * "montreal-sunset-desktop.jpg" gives ['slug' => 'montreal-sunset', 'type' => 'desktop']; null for any other file.
     */
    public static function parse(string $name): ?array
    {
        $pattern = '/^([a-z0-9][a-z0-9-]*)-(' . implode('|', self::TYPES) . ')\.(' . implode('|', self::EXTENSIONS) . ')$/i';

        return preg_match($pattern, $name, $matches)
            ? ['slug' => strtolower($matches[1]), 'type' => strtolower($matches[2])]
            : null;
    }

    /**
     * Files of a slide: both types, or only the one given.
     */
    public static function files(string $slug, ?string $type = null): array
    {
        return array_values(array_filter(
            Storage::disk(self::DISK)->files(self::DIRECTORY),
            function (string $path) use ($slug, $type) {
                $parts = self::parse(basename($path));

                return $parts && $parts['slug'] === $slug && ($type === null || $parts['type'] === $type);
            },
        ));
    }

    /**
     * Slide chosen as the image of link previews; null when none is.
     */
    public static function shareSlug(): ?string
    {
        $disk = Storage::disk(self::DISK);

        if (!$disk->exists(self::SHARE_FILE)) {
            return null;
        }

        $slug = json_decode((string) $disk->get(self::SHARE_FILE), true)['slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * Choose the slide of link previews and make its copy (see makeShareImage), or choose none (null).
     */
    public static function setShareSlug(?string $slug): void
    {
        $disk = Storage::disk(self::DISK);

        if ($slug === null) {
            $disk->delete([self::SHARE_FILE, self::SHARE_IMAGE]);

            return;
        }

        $disk->put(self::SHARE_FILE, json_encode(['slug' => $slug]));
        self::makeShareImage();
    }

    /**
     * Make the copy of link previews from the desktop image of the slide chosen: cropped from the center to
     * SHARE_WIDTH × SHARE_HEIGHT, saved as a JPEG. Called when a slide is chosen and when its desktop image is replaced.
     * False when it can't be made (no slide chosen, no desktop image, or PHP without its GD image extension): link
     * previews then use the desktop image itself.
     */
    public static function makeShareImage(): bool
    {
        $disk = Storage::disk(self::DISK);
        $disk->delete(self::SHARE_IMAGE);

        $slug = self::shareSlug();
        $source = $slug ? (self::files($slug, 'desktop')[0] ?? null) : null;

        if (!$source || !function_exists('imagecreatefromstring')) {
            return false;
        }

        $image = @imagecreatefromstring((string) $disk->get($source));

        if (!$image) {
            return false;
        }

        $image = self::orient($image, $disk->path($source));

        // Largest centered area of the share proportions, scaled down (or up) to the share size
        [$width, $height] = [imagesx($image), imagesy($image)];
        $ratio = self::SHARE_WIDTH / self::SHARE_HEIGHT;

        [$cropWidth, $cropHeight] = $width / $height > $ratio
            ? [(int) round($height * $ratio), $height]
            : [$width, (int) round($width / $ratio)];

        $copy = imagecreatetruecolor(self::SHARE_WIDTH, self::SHARE_HEIGHT);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255)); // Transparent PNG / WebP areas turn white
        imagecopyresampled(
            $copy, $image,
            0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2),
            self::SHARE_WIDTH, self::SHARE_HEIGHT, $cropWidth, $cropHeight,
        );

        imageinterlace($copy, true); // Progressive JPEG: shows while it loads
        ob_start();
        imagejpeg($copy, null, self::SHARE_QUALITY);

        return $disk->put(self::SHARE_IMAGE, ob_get_clean());
    }

    /**
     * Image of link previews, ['url', 'width', 'height']: the copy made from the slide chosen, or its desktop image when
     * the copy couldn't be made. Null when no slide is chosen, or the slide chosen has no desktop image (it was deleted).
     */
    public static function shareImage(): ?array
    {
        if (!$slug = self::shareSlug()) {
            return null;
        }

        $disk = Storage::disk(self::DISK);

        $path = $disk->exists(self::SHARE_IMAGE) ? self::SHARE_IMAGE : (self::files($slug, 'desktop')[0] ?? null);

        if (!$path) {
            return null;
        }

        [$width, $height] = @getimagesize($disk->path($path)) ?: [null, null];

        return [
            'url' => route('private.home', basename($path)) . '?v=' . $disk->lastModified($path), // A new copy is fetched again
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Turn a photo upright: cameras and phones save it as taken and note its rotation in the JPEG's EXIF data, which
     * browsers follow but GD doesn't.
     */
    private static function orient(\GdImage $image, string $path): \GdImage
    {
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1;

        $angle = match ((int) $orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    /**
     * Largest image accepted, in kilobytes: PHP's own upload limit when it is lower than ours.
     */
    public static function maxKilobytes(): int
    {
        return (int) min(self::MAX_KILOBYTES, self::iniKilobytes('upload_max_filesize'));
    }

    // "2M" -> 2048; no limit (0 or unset) counts as ours
    private static function iniKilobytes(string $setting): int
    {
        $value = trim((string) ini_get($setting));
        $number = (float) $value;

        if ($number <= 0) {
            return self::MAX_KILOBYTES;
        }

        return (int) match (strtoupper(substr($value, -1))) {
            'G' => $number * 1024 * 1024,
            'M' => $number * 1024,
            'K' => $number,
            default => $number / 1024, // Bytes
        };
    }
}
