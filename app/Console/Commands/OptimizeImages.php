<?php

namespace App\Console\Commands;

use App\Models\BibleStudy;
use App\Models\Event;
use App\Models\PrayerTopic;
use App\Models\StudySeries;
use App\Support\HeroImages;
use App\Support\ImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Makes the images already on the site light, as uploads now are (see ImageOptimizer): storage/app/public/images and
 * the home page slides (storage/app/private/home). Logos and icons (SVG, in public/) are not touched.
 * - Images the database names (events, studies, series, prayer topics) and the slides: saved as WebP, and their
 *   records updated to the new name.
 * - Other images (banners and default images named in the page code): compressed again in their own format, under
 *   the same name, so nothing that refers to them changes.
 * Each original is kept in storage/app/private/image-backups first. Without --apply it only reports. With it, the
 * heaviest images go first, --limit at a time (a web request has little time on the server): run it again until
 * nothing is left. Images done are listed in image-backups/manifest.json and skipped afterwards, until the size of
 * their slot changes (e.g. the slides' mobile images, made smaller later): they are done once more.
 */
class OptimizeImages extends Command
{
    protected $signature = 'images:optimize
                            {--apply : Change the images (without it, only a report)}
                            {--limit=15 : Most images changed per run}';

    protected $description = 'Make the images already on the site light: WebP for uploads and slides, same format for the others';

    // Lighter images are left as they are
    private const MIN_KILOBYTES = 150;

    private const BACKUP_DIRECTORY = 'image-backups';
    private const MANIFEST = self::BACKUP_DIRECTORY . '/manifest.json';

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $limit = max(1, (int) $this->option('limit'));

        $manifest = $this->manifest();
        $references = $this->references();

        $files = $this->files($references)
            ->reject(fn (array $file) => $this->done($file, $manifest[$file['key']] ?? null))
            ->filter(fn (array $file) => $file['size'] >= self::MIN_KILOBYTES * 1024)
            ->sortByDesc('size')
            ->values();

        $this->line(sprintf(
            '%d image(s) to optimize, %s in all; %d already done.',
            $files->count(), $this->kilobytes($files->sum('size')), count($manifest),
        ));

        if (! $apply) {
            foreach ($files as $file) {
                $this->line(sprintf('  %8s  %-9s  %s', $this->kilobytes($file['size']), $file['webp'] ? 'to WebP' : 'same name', $file['key']));
            }

            $this->line('Report only: nothing was changed. Run with --apply to optimize them, ' . $limit . ' at a time.');

            return self::SUCCESS;
        }

        [$before, $after] = [0, 0];

        foreach ($files->take($limit) as $file) {
            $result = $this->optimize($file, $references[$file['key']] ?? []);
            $manifest[$file['key']] = $result;
            $this->saveManifest($manifest); // After each image: a run stopped halfway doesn't do it again

            $before += $result['before'];
            $after += $result['after'];

            $this->line(sprintf('  %8s -> %8s  %s%s', $this->kilobytes($result['before']), $this->kilobytes($result['after']),
                $file['key'], $result['file'] !== $file['path'] ? " -> {$result['file']}" : ($result['action'] === 'kept' ? ' (kept: nothing to gain)' : '')));
        }

        $left = max(0, $files->count() - $limit);
        $this->line(sprintf('Done: %s -> %s. %s', $this->kilobytes($before), $this->kilobytes($after),
            $left ? "{$left} image(s) left: run it again." : 'All images are optimized.'));

        return self::SUCCESS;
    }

    /**
     * Optimize one image and return what was done: ['action' => 'webp'|'same'|'kept', 'file', 'before', 'after',
     * 'box' (size of its slot, to do it again if that changes)].
     */
    private function optimize(array $file, array $references): array
    {
        $disk = Storage::disk($file['disk']);
        $original = $disk->get($file['path']);
        $result = ImageOptimizer::optimize($original, $disk->path($file['path']), ImageOptimizer::SIZES[$file['slot']], ! $file['webp']);

        $box = ImageOptimizer::SIZES[$file['slot']];
        $kept = ['action' => 'kept', 'file' => $file['path'], 'before' => strlen($original), 'after' => strlen($original), 'box' => $box];

        if (! $result) {
            return $kept;
        }

        [$bytes, $extension] = $result;
        $newPath = preg_replace('/\.[a-z0-9]+$/i', '.' . $extension, $file['path']);

        // Another image already has the new name (e.g. "photo.jpg" and "photo.png" side by side): left as it is
        if ($newPath !== $file['path'] && $disk->exists($newPath)) {
            return $kept;
        }

        // The original, kept once (a later run never overwrites it)
        $backup = self::BACKUP_DIRECTORY . '/' . $file['disk'] . '/' . $file['path'];
        if (! Storage::disk('local')->exists($backup)) {
            Storage::disk('local')->put($backup, $original);
        }

        $disk->put($newPath, $bytes);

        if ($newPath !== $file['path']) {
            foreach ($references as [$model, $attribute, $key]) {
                $this->rename($model, $attribute, $key, basename($newPath));
            }

            $disk->delete($file['path']);
        }

        // New desktop image of the slide chosen for link previews: their copy is made again from it
        if ($file['disk'] === HeroImages::DISK && ($slide = HeroImages::parse(basename($newPath)))
            && $slide['type'] === 'desktop' && $slide['slug'] === HeroImages::shareSlug()) {
            HeroImages::makeShareImage();
        }

        return ['action' => $newPath !== $file['path'] ? 'webp' : 'same', 'file' => $newPath, 'before' => strlen($original), 'after' => strlen($bytes), 'box' => $box];
    }

    /**
     * Images to look at: ['key' => "disk:path", 'disk', 'path', 'size', 'slot' (size of ImageOptimizer::SIZES),
     * 'webp' (true when it may change name: named by the database, or a slide)].
     */
    private function files(array $references): Collection
    {
        $public = Storage::disk('public');
        $private = Storage::disk(HeroImages::DISK);
        $files = [];

        foreach ($public->allFiles('images') as $path) {
            if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                $key = "public:{$path}";
                $slot = $references[$key][0][2] ?? $this->slotFromName($path);
                $files[] = ['key' => $key, 'disk' => 'public', 'path' => $path, 'size' => $public->size($path),
                    'slot' => $slot, 'webp' => isset($references[$key])];
            }
        }

        // Slides only: not the copy made for link previews (share-image.jpg), which is made light already
        foreach ($private->files(HeroImages::DIRECTORY) as $path) {
            if ($slide = HeroImages::parse(basename($path))) {
                $files[] = ['key' => HeroImages::DISK . ":{$path}", 'disk' => HeroImages::DISK, 'path' => $path,
                    'size' => $private->size($path), 'slot' => $slide['type'] === 'mobile' ? 'slide-mobile' : $slide['type'], 'webp' => true];
            }
        }

        return collect($files);
    }

    /**
     * Images the database names, by "public:path": a list of [model, attribute, slot] each (events of the same day
     * may share an image). The slot is the key in the attribute's array, or "image" for a prayer topic's single image.
     */
    private function references(): array
    {
        $references = [];

        $add = function (Model $model, string $directory, string $attribute, ?array $images) use (&$references) {
            foreach ($images ?? [] as $slot => $name) {
                if ($name) {
                    $references["public:{$directory}/{$name}"][] = [$model, $attribute, $slot];
                }
            }
        };

        Event::all()->each(fn (Event $event) => $add($event, $event->imageDirectory(), 'images', $event->images));
        BibleStudy::with('series')->get()->each(fn (BibleStudy $study) => $add($study, $study->imageDirectory(), 'image_links', $study->image_links));
        StudySeries::all()->each(fn (StudySeries $series) => $add($series, $series->imageDirectory(), 'images', $series->images));
        PrayerTopic::whereNotNull('image')->get()
            ->each(fn (PrayerTopic $topic) => $add($topic, PrayerTopic::IMAGE_DIRECTORY, 'image', ['image' => $topic->image]));

        return $references;
    }

    /**
     * Give a record the new name of its image.
     */
    private function rename(Model $model, string $attribute, string $slot, string $name): void
    {
        if ($attribute === 'image') {
            $model->image = $name;
        } else {
            $model->{$attribute} = array_merge($model->{$attribute} ?? [], [$slot => $name]);
        }

        $model->save(); // Its updated_at changes too: study image URLs carry it, so browsers fetch the new file
    }

    /**
     * Whether an image is done: listed in the manifest for the size its slot has now. After a slot is made smaller
     * (e.g. the slides' mobile images), its images are done once more. Those done before sizes were recorded are
     * done when they fit their slot.
     */
    private function done(array $file, ?array $entry): bool
    {
        if ($entry === null) {
            return false;
        }

        if (isset($entry['box'])) {
            return $entry['box'] === ImageOptimizer::SIZES[$file['slot']];
        }

        $info = @getimagesize(Storage::disk($file['disk'])->path($file['path']));
        [$width, $height] = ImageOptimizer::SIZES[$file['slot']];

        return !$info || ($info[0] <= $width && $info[1] <= $height);
    }

    // Slot from a name like "events-mobile.jpg" or "joshua_01-square.jpg"; desktop otherwise
    private function slotFromName(string $path): string
    {
        foreach (['mobile', 'square', 'thumbnail'] as $slot) {
            if (str_contains(strtolower(basename($path)), $slot)) {
                return $slot;
            }
        }

        return 'desktop';
    }

    private function manifest(): array
    {
        return json_decode((string) Storage::disk('local')->get(self::MANIFEST), true) ?? [];
    }

    private function saveManifest(array $manifest): void
    {
        Storage::disk('local')->put(self::MANIFEST, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function kilobytes(int $bytes): string
    {
        return number_format($bytes / 1024) . ' KB';
    }
}
