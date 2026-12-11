<?php

use App\Models\BibleStudy;
use App\Support\StudyStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Undone by 2026_12_11_120000_move_study_files_back_to_passage_folders: a series now holds one study per passage instead.
 * Since the code no longer adds the id to folder names, this migration does nothing when run again.
 *
 * Each Bible study gets its own folder: {series}/{book}_{passage} becomes {series}/{book}_{passage}_{id}
 * (e.g. documents/genesis_2024/gn_02.04-25 -> documents/genesis_2024/gn_02.04-25_62), for its images and its documents.
 * Before, two studies of the same passage in one series shared a folder, and deleting one took the other's files.
 * Files are copied first and the old copies deleted afterwards, so studies that shared a folder each get their own copy.
 * Files missing from the old folder are skipped (and logged). Studies without a passage (study_{id}) don't change.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->moveAll(toOwnFolders: true);
    }

    public function down(): void
    {
        $this->moveAll(toOwnFolders: false);
    }

    private function moveAll(bool $toOwnFolders): void
    {
        $disks = ['public' => Storage::disk('public'), 'local' => Storage::disk('local')];
        $copied = ['public' => [], 'local' => []]; // Old paths copied, deleted once every study is done
        $missing = [];

        foreach (BibleStudy::with(['series', 'book', 'attachments'])->get() as $study) {
            $folders = [
                'public' => [$study->imageDirectory(), array_values($study->image_links ?? [])],
                'local' => [$study->documentDirectory(), $study->attachments->map(fn ($attachment) => $attachment->name_with_extension)->all()],
            ];

            foreach ($folders as $diskName => [$ownFolder, $names]) {
                $sharedFolder = preg_replace('/_' . $study->id . '$/', '', $ownFolder);
                if ($sharedFolder === $ownFolder) {
                    continue; // No passage: study_{id} was already its own folder
                }

                [$from, $to] = $toOwnFolders ? [$sharedFolder, $ownFolder] : [$ownFolder, $sharedFolder];

                foreach ($names as $name) {
                    $this->copy($disks[$diskName], "{$from}/{$name}", "{$to}/{$name}", $copied[$diskName], $missing);
                }
            }
        }

        foreach ($copied as $diskName => $paths) {
            $disk = $disks[$diskName];
            foreach (array_unique($paths) as $path) {
                $disk->delete($path);
            }
            foreach (array_unique(array_map('dirname', $paths)) as $folder) {
                StudyStorage::deleteEmptyFolders($disk, $folder);
            }
        }

        if ($missing) {
            Log::warning('Study files not found while moving them to their own folders (upload them again)', $missing);
        }
    }

    private function copy(FilesystemAdapter $disk, string $from, string $to, array &$copied, array &$missing): void
    {
        if ($disk->exists($to)) {
            if ($disk->exists($from)) {
                $copied[] = $from;
            }
            return;
        }

        if (! $disk->exists($from)) {
            $missing[] = $to;
            return;
        }

        $disk->copy($from, $to);
        $copied[] = $from;
    }
};
