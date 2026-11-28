<?php

namespace App\Console\Commands;

use App\Support\Analytics\MonthlySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Run daily by the scheduler (routes/console.php): closes every finished month that isn't closed yet, then deletes
 * the raw rows of closed months (keeping ANALYTICS_KEEP_CLOSED_MONTHS of them). Safe to run any number of times;
 * missed days or months are caught up on the next run.
 */
class CloseAnalyticsMonth extends Command
{
    protected $signature = 'analytics:close-month';

    protected $description = 'Summarize finished analytics months, then delete their detailed rows';

    public function handle(MonthlySummary $summary): int
    {
        try {
            $months = $summary->pendingMonths();

            foreach ($months as $month) {
                $closed = $summary->close($month);
                $this->info(sprintf('Closed %s: %d page views, %d visitor-days, %d downloads, %d countries.',
                    $month->format('Y-m'), $closed->page_views, $closed->visitor_days, $closed->document_downloads, $closed->countries));
            }

            if ($months->isEmpty()) {
                $this->info('No finished month to close.');
            }

            $deleted = $summary->purge();
            $this->info("Deleted {$deleted} detailed rows of closed months.");

            Log::info('Analytics: close-month', ['closed' => $months->map->format('Y-m')->all(), 'deleted_rows' => $deleted]);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Analytics close-month failed: ' . $exception->getMessage());

            return self::FAILURE;
        }
    }
}
