<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The app ran in UTC until config/app.php switched to Montreal time (America/Toronto). Timestamps Laravel wrote itself
 * (created_at, read_at, occurred_at...) were saved in UTC, so they're converted here to Montreal time, daylight saving
 * included, to read correctly from now on. Event start / end dates are not touched: they were always typed in Montreal time.
 *
 * Run it right after deploying the timezone change: a row written in between is already in Montreal time
 * and would be moved back a second time.
 */
return new class extends Migration
{
    // Timestamp columns written by Laravel in UTC, per table (only those that exist are converted)
    private const COLUMNS = [
        'users' => ['email_verified_at', 'created_at', 'updated_at'],
        'password_reset_tokens' => ['created_at'],
        'failed_jobs' => ['failed_at'],
        'bible_books' => ['created_at', 'updated_at'],
        'study_series' => ['created_at', 'updated_at'],
        'bible_studies' => ['created_at', 'updated_at'],
        'study_attachments' => ['created_at', 'updated_at'],
        'inquiries' => ['created_at', 'updated_at'],
        'manage_inquiries' => ['read_at', 'answered_at', 'created_at', 'updated_at'],
        'events' => ['created_at', 'updated_at'],
        'event_attachments' => ['created_at', 'updated_at'],
        'prayer_topics' => ['created_at', 'updated_at'],
        'analytics_locations' => ['created_at', 'updated_at'],
        'analytics_page_views' => ['occurred_at'],
        'analytics_document_events' => ['occurred_at'],
        'analytics_months' => ['closed_at', 'created_at', 'updated_at'],
        'personal_access_tokens' => ['last_used_at', 'expires_at', 'created_at', 'updated_at'],
        'api_clients' => ['created_at', 'updated_at'],
    ];

    public function up(): void
    {
        $this->convert('UTC', 'America/Toronto');
    }

    public function down(): void
    {
        $this->convert('America/Toronto', 'UTC');
    }

    /**
     * Rewrite every listed timestamp from one timezone's clock time to the other's, row by row (by id).
     */
    private function convert(string $from, string $to): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $columns = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
            $key = Schema::hasColumn($table, 'id') ? 'id' : null;

            if ($columns === [] || $key === null) {
                continue; // e.g. password_reset_tokens (keyed by email): short-lived rows, nothing to keep right
            }

            DB::table($table)->select(array_merge([$key], $columns))->orderBy($key)
                ->chunkById(500, function ($rows) use ($table, $columns, $key, $from, $to) {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $column) {
                            if ($row->$column !== null) {
                                $changes[$column] = Carbon::parse($row->$column, $from)->setTimezone($to)->format('Y-m-d H:i:s');
                            }
                        }
                        if ($changes !== []) {
                            DB::table($table)->where($key, $row->$key)->update($changes);
                        }
                    }
                }, $key);
        }
    }
};
