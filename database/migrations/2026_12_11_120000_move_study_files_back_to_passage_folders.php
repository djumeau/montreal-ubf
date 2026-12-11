<?php

use App\Models\BibleStudy;
use App\Support\StudyStorage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Undoes 2026_12_10_120000_move_study_files_to_their_own_folders: study folders go back from {series}/{book}_{passage}_{id}
 * to {series}/{book}_{passage} (e.g. documents/john_2026/jn_01.01-18_1 -> documents/john_2026/jn_01.01-18).
 * A series can no longer hold two studies of the same passage (checked when a study is saved), so that folder is the study's own.
 *
 * Every file in a numbered folder goes to the passage folder. When the passage folder already has a file of that name,
 * the most recent of the two is kept. The numbered folders are then removed. What happened is written to the log.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disks = ['public' => Storage::disk('public'), 'local' => Storage::disk('local')];
        $report = ['moved' => 0, 'kept_newer_passage_file' => 0, 'replaced_older_passage_file' => 0, 'not_removed' => []];

        foreach (BibleStudy::with(['series', 'book'])->get() as $study) {
            foreach (['public' => $study->imageDirectory(), 'local' => $study->documentDirectory()] as $diskName => $folder) {
                if (str_ends_with($folder, "/study_{$study->id}")) {
                    continue; // No passage: study_{id} never had a number added
                }

                $this->moveBack($disks[$diskName], "{$folder}_{$study->id}", $folder, $report);
            }
        }

        Log::info('Study files moved back to their passage folders', $report);
    }

    public function down(): void
    {
        // Nothing to undo: the numbered folders are no longer used by the code
    }

    private function moveBack(FilesystemAdapter $disk, string $numbered, string $folder, array &$report): void
    {
        if (! $disk->directoryExists($numbered)) {
            return;
        }

        foreach ($disk->allFiles($numbered) as $path) {
            $target = $folder . substr($path, strlen($numbered));

            if ($disk->exists($target)) {
                if ($disk->lastModified($target) > $disk->lastModified($path)) {
                    $report['kept_newer_passage_file']++;
                    $disk->delete($path);
                    continue;
                }

                $report['replaced_older_passage_file']++;
                $disk->delete($target);
            }

            $disk->move($path, $target);
            $report['moved']++;
        }

        $disk->deleteDirectory($numbered);

        if ($disk->directoryExists($numbered)) {
            $report['not_removed'][] = $numbered;
        }

        StudyStorage::deleteEmptyFolders($disk, dirname($numbered));
    }
};
