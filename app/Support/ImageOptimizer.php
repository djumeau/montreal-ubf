<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Images uploaded on the dashboards, made light for the pages: turned upright, shrunk to fit their slot (never
 * cropped or enlarged) and saved as WebP, or as JPEG / PNG when PHP can't write WebP. Uses PHP's GD extension;
 * without it, or for an image too large to open, the upload is stored as it came.
 * Logos and icons in public/ (SVG) are not uploads, and are never touched.
 */
class ImageOptimizer
{
    // Largest upload accepted, unless PHP accepts less (see maxKilobytes): the server shrinks it anyway
    public const MAX_KILOBYTES = 10240; // 10 MB

    public const QUALITY = 80; // WebP and JPEG, 0-100: no visible loss at this level

    // Largest box each slot fits in, width × height in pixels
    public const SIZES = [
        'desktop' => [1920, 1920],
        'mobile' => [1280, 1280],
        'square' => [1080, 1080],
        'thumbnail' => [1080, 1080], // Series' square image
        'image' => [1200, 1200], // Prayer topics
        'slide-mobile' => [900, 900], // Home slides on phones: under the hero's dark overlay, sharp enough and lighter
    ];

    // Images with more pixels than this are stored as they came: opening them could use more memory than PHP has
    public const MAX_PIXELS = 50_000_000;

    private const MEMORY = '512M'; // Memory asked for while an image is open (a 24-megapixel photo needs about 120 MB)

    /**
     * Store an uploaded image in a slot of SIZES, as "{$directory}/{$name}.{extension}" on the disk, and return the
     * file name. The extension is that of the format written: "webp" in general, the upload's own when it is stored
     * as it came (also when the upload was already lighter than what GD makes of it).
     * Usage: $filename = ImageOptimizer::store($file, $event->imageDirectory(), 'desktop-12-1765000000', 'public', 'desktop')
     */
    public static function store(UploadedFile $file, string $directory, string $name, string $disk, string $slot): string
    {
        $original = (string) file_get_contents($file->getRealPath());
        [$bytes, $extension] = self::optimize($original, $file->getRealPath(), self::SIZES[$slot] ?? self::SIZES['desktop'])
            ?? [$original, $file->extension()];

        $filename = "{$name}.{$extension}";
        Storage::disk($disk)->put("{$directory}/{$filename}", $bytes);

        return $filename;
    }

    /**
     * [bytes, extension] of the image made light, or null to keep the original: no GD, not an image, too large to
     * open, or nothing gained (already small enough and lighter than the result). $keepFormat writes the format the
     * image came in, for a file whose name can't change (see encode).
     */
    public static function optimize(string $original, string $path, array $box, bool $keepFormat = false): ?array
    {
        $info = @getimagesize($path);

        if (!$info || !function_exists('imagecreatefromstring') || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        // Same format asked for a WebP image, and PHP can't write WebP: nothing to do
        if ($keepFormat && $info['mime'] === 'image/webp' && !function_exists('imagewebp')) {
            return null;
        }

        self::raiseMemoryLimit();

        $image = @imagecreatefromstring($original);

        if (!$image) {
            return null;
        }

        $upright = self::orient($image, $path);
        $rotated = $upright !== $image;
        $image = $upright;

        // Shrink to fit the box, keeping the proportions
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $box[0] / $width, $box[1] / $height);

        if ($scale < 1) {
            $image = self::resize($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        }

        [$bytes, $extension] = self::encode($image, $info['mime'], $keepFormat);

        // Already the right size and lighter as it came (same format: at least 10 % lighter, or it isn't worth
        // compressing again): keep it
        $sameFormat = $keepFormat || in_array($info['mime'], ['image/jpeg', 'image/webp'], true);
        $notLighter = strlen($bytes) >= ($keepFormat ? 0.9 : 1) * strlen($original);

        if ($scale >= 1 && !$rotated && $sameFormat && $notLighter) {
            return null;
        }

        return [$bytes, $extension];
    }

    /**
     * The image as WebP; without WebP support in PHP, as PNG when it came as one (it may be transparent), else as JPEG.
     * With $keepFormat, in the format it came in (WebP, PNG, or JPEG for anything else), for files whose name can't change.
     */
    private static function encode(\GdImage $image, string $mime, bool $keepFormat = false): array
    {
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image); // 256-colour PNG / GIF: WebP and JPEG need full colour
        }

        imagesavealpha($image, true);
        ob_start();

        $webp = $keepFormat ? $mime === 'image/webp' : function_exists('imagewebp');

        if ($webp) {
            imagewebp($image, null, self::QUALITY);
            $extension = 'webp';
        } elseif ($mime === 'image/png') {
            imagepng($image, null, 9);
            $extension = 'png';
        } else {
            imageinterlace($image, true); // Progressive JPEG: shows while it loads
            imagejpeg($image, null, self::QUALITY);
            $extension = 'jpg';
        }

        return [ob_get_clean(), $extension];
    }

    /**
     * Resampled copy at the size given, transparency kept.
     */
    private static function resize(\GdImage $image, int $width, int $height): \GdImage
    {
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagefill($copy, 0, 0, imagecolorallocatealpha($copy, 0, 0, 0, 127));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $copy;
    }

    /**
     * Turn a photo upright: cameras and phones save it as taken and note its rotation in the JPEG's EXIF data, which
     * browsers follow but GD doesn't. Returns the same image when it is already upright.
     */
    public static function orient(\GdImage $image, string $path): \GdImage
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
     * Largest upload accepted, in kilobytes: PHP's own limits when they are lower than ours (one file, and everything a
     * form sends at once).
     * Usage: 'max:' . ImageOptimizer::maxKilobytes()
     */
    public static function maxKilobytes(): int
    {
        return (int) min(
            self::MAX_KILOBYTES,
            self::iniKilobytes('upload_max_filesize') ?? self::MAX_KILOBYTES,
            self::maxRequestKilobytes() ?? self::MAX_KILOBYTES,
        );
    }

    /**
     * Most a form can send at once, in kilobytes (PHP's post_max_size, e.g. 16 MB); null without a limit. Over it, the
     * server refuses the whole form (413), so the upload form checks it before sending (see the upload-progress component).
     */
    public static function maxRequestKilobytes(): ?int
    {
        return self::iniKilobytes('post_max_size');
    }

    /**
     * maxKilobytes() in megabytes for the forms' hints, e.g. 10 or 2.5.
     */
    public static function maxMegabytes(): float
    {
        return round(self::maxKilobytes() / 1024, 1);
    }

    // PHP setting in kilobytes: "2M" -> 2048; null without a limit (0, -1 or unset)
    private static function iniKilobytes(string $setting): ?int
    {
        $value = trim((string) ini_get($setting));
        $number = (float) $value;

        if ($number <= 0) {
            return null;
        }

        return (int) match (strtoupper(substr($value, -1))) {
            'G' => $number * 1024 * 1024,
            'M' => $number * 1024,
            'K' => $number,
            default => $number / 1024, // Bytes
        };
    }

    // More memory while an image is open, when PHP has a lower limit (the host may refuse: the image then may not open)
    private static function raiseMemoryLimit(): void
    {
        $current = self::iniKilobytes('memory_limit');

        if ($current !== null && $current < self::iniKilobytesOf(self::MEMORY)) {
            @ini_set('memory_limit', self::MEMORY);
        }
    }

    private static function iniKilobytesOf(string $value): int
    {
        return (int) ((float) $value * 1024); // "512M" -> 524288
    }
}
