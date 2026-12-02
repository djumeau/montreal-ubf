<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsMonth;
use App\Models\AnalyticsMonthlyStat;
use App\Models\AnalyticsPageView;
use App\Models\BibleStudy;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Month-end close-out (analytics:close-month): each finished month's raw rows are tabulated once into analytics_months
 * (totals) and analytics_monthly_stats (breakdowns), then the raw rows are deleted, keeping
 * config('analytics.keep_closed_months') closed months of them as a backup.
 *
 * Breakdowns kept per month (dimension => item):
 *   day / download_day => "2026-11-03";  page_day => "about|2026-11-03";  country_day / download_country_day => "CA|2026-11-03";  page => "about" or "bible-study:12";  referrer, locale, browser, os, device;
 *   country, region ("CA|QC"), city ("CA|QC|Sherbrooke"), download_country;  document => attachment id;  study => study id;
 *   download_format, download_type, download_locale, download_audience (role, or "anonymous").
 */
class MonthlySummary
{
    /**
     * Finished months (before the current Montreal month) with raw rows and no summary yet, oldest first.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function pendingMonths(): Collection
    {
        $currentMonth = $this->currentMonth()->toDateString();
        $closed = AnalyticsMonth::pluck('month')->map(fn ($month) => $month->toDateString())->all();

        return collect([AnalyticsPageView::class, AnalyticsDocumentEvent::class])
            ->flatMap(fn ($model) => $model::where('occurred_on', '<', $currentMonth)->distinct()->pluck('occurred_on'))
            ->map(fn ($day) => substr((string) $day, 0, 7) . '-01')
            ->unique()
            ->reject(fn ($month) => in_array($month, $closed, true))
            ->sort()
            ->map(fn ($month) => CarbonImmutable::parse($month))
            ->values();
    }

    /**
     * Tabulate one finished month. Written in one transaction; a month already closed is returned as it is.
     */
    public function close(CarbonImmutable $month): AnalyticsMonth
    {
        $month = $month->startOfMonth();
        $range = [$month->toDateString(), $month->endOfMonth()->toDateString()];

        return DB::transaction(function () use ($month, $range) {
            if ($existing = AnalyticsMonth::where('month', $month->toDateString())->first()) {
                return $existing;
            }

            $views = fn () => AnalyticsPageView::whereBetween('occurred_on', $range);
            $downloads = fn () => AnalyticsDocumentEvent::whereBetween('occurred_on', $range);

            $summary = AnalyticsMonth::create([
                'month' => $month,
                'page_views' => $views()->count(),
                'visitor_days' => $views()->distinct()->count('visitor_key'), // Keys change daily: distinct keys = visitor-days
                'document_downloads' => $downloads()->count(),
                'countries' => DB::table('analytics_locations')
                    ->whereIn('id', $views()->whereNotNull('location_id')->select('location_id'))
                    ->orWhereIn('id', $downloads()->whereNotNull('location_id')->select('location_id'))
                    ->distinct()->count('country_code'),
                'closed_at' => now(),
            ]);

            $stats = collect()
                ->merge($this->days($views(), 'day', withVisitors: true))
                ->merge($this->days($downloads(), 'download_day'))
                ->merge($this->daysBy($views(), 'page_day', 'page_key'))
                ->merge($this->daysBy($views(), 'country_day', 'country_code'))
                ->merge($this->daysBy($downloads(), 'download_country_day', 'country_code'))
                ->merge($this->pages($views()))
                ->merge($this->column($views()->whereNotNull('referrer_domain'), 'referrer', 'referrer_domain'))
                ->merge($this->column($views(), 'locale', 'locale'))
                ->merge($this->column($views(), 'browser', 'browser'))
                ->merge($this->column($views(), 'os', 'os'))
                ->merge($this->column($views(), 'device', 'device_type'))
                ->merge($this->places($views(), 'country'))
                ->merge($this->places($views(), 'region'))
                ->merge($this->places($views(), 'city'))
                ->merge($this->places($downloads(), 'country', 'download_country'))
                ->merge($this->documents($downloads()))
                ->merge($this->studies($downloads()))
                ->merge($this->column($downloads(), 'download_format', 'document_format'))
                ->merge($this->column($downloads(), 'download_type', 'document_type'))
                ->merge($this->column($downloads(), 'download_locale', 'document_locale'))
                ->merge($this->column($downloads(), 'download_audience', 'viewer_role'));

            foreach ($stats->chunk(500) as $chunk) {
                AnalyticsMonthlyStat::insert($chunk->map(fn ($stat) => $stat + [
                    'analytics_month_id' => $summary->id,
                    'label' => null,
                    'visitors' => 0,
                ])->values()->all());
            }

            return $summary;
        });
    }

    /**
     * Delete the raw rows of closed months, except the last config('analytics.keep_closed_months') of them.
     * Months not closed yet are never touched. Returns the number of rows deleted.
     */
    public function purge(): int
    {
        $keep = max(0, (int) config('analytics.keep_closed_months'));
        $cutoff = $this->currentMonth()->subMonthsNoOverflow($keep)->toDateString(); // Closed months before this go

        $deleted = 0;

        foreach (AnalyticsMonth::where('month', '<', $cutoff)->pluck('month') as $month) {
            $range = [$month->toDateString(), $month->endOfMonth()->toDateString()];

            $deleted += AnalyticsPageView::whereBetween('occurred_on', $range)->delete();
            $deleted += AnalyticsDocumentEvent::whereBetween('occurred_on', $range)->delete();
        }

        return $deleted;
    }

    private function currentMonth(): CarbonImmutable
    {
        return CarbonImmutable::now(config('analytics.timezone'))->startOfMonth()->startOfDay();
    }

    private function days(Builder $query, string $dimension, bool $withVisitors = false): Collection
    {
        return $query
            ->select('occurred_on', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('occurred_on')
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => $dimension,
                'item' => substr((string) $row->occurred_on, 0, 10),
                'total' => (int) $row->total,
                'visitors' => $withVisitors ? (int) $row->visitors : 0,
            ]);
    }

    /**
     * Each day's totals per page or per country, item "about|2026-11-03" or "CA|2026-11-03", so the dashboard's
     * Page and Country filters still work on finished months. Details pages count together under their page key.
     */
    private function daysBy(Builder $query, string $dimension, string $column): Collection
    {
        $table = $query->getModel()->getTable();

        if ($column === 'country_code') {
            $query->join('analytics_locations', 'analytics_locations.id', '=', "{$table}.location_id");
            $column = 'analytics_locations.country_code';
        }

        return $query
            ->select("{$table}.occurred_on", "{$column} AS grouped", DB::raw('COUNT(*) AS total'), DB::raw("COUNT(DISTINCT {$table}.visitor_key) AS visitors"))
            ->groupBy("{$table}.occurred_on", $column)
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => $dimension,
                'item' => $row->grouped . '|' . substr((string) $row->occurred_on, 0, 10),
                'total' => (int) $row->total,
                'visitors' => (int) $row->visitors,
            ]);
    }

    /**
     * Pages, details pages per study or event, with a label kept in case the study or event is deleted later.
     */
    private function pages(Builder $query): Collection
    {
        $rows = $query
            ->select('page_key', 'subject_id', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('page_key', 'subject_id')
            ->toBase()->get();

        $studies = BibleStudy::with('book')->findMany($rows->where('page_key', 'bible-study')->pluck('subject_id')->filter())->keyBy('id');
        $events = Event::findMany($rows->where('page_key', 'event')->pluck('subject_id')->filter())->keyBy('id');

        return $rows->map(fn ($row) => [
            'dimension' => 'page',
            'item' => $row->subject_id ? "{$row->page_key}:{$row->subject_id}" : $row->page_key,
            'label' => match (true) {
                $row->page_key === 'bible-study' && isset($studies[$row->subject_id]) => AnalyticsRecorder::studyLabel($studies[$row->subject_id]),
                $row->page_key === 'event' && isset($events[$row->subject_id]) => mb_substr((string) ($events[$row->subject_id]->title_en ?: $events[$row->subject_id]->title_fr), 0, 191),
                default => null,
            },
            'total' => (int) $row->total,
            'visitors' => (int) $row->visitors,
        ]);
    }

    private function column(Builder $query, string $dimension, string $column): Collection
    {
        return $query
            ->select($column . ' AS item', DB::raw('COUNT(*) AS total'))
            ->groupBy($column)
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => $dimension,
                'item' => mb_substr((string) ($row->item ?? 'anonymous'), 0, 191), // Null role: not signed in
                'total' => (int) $row->total,
            ]);
    }

    /**
     * Countries ("CA"), regions ("CA|QC", labelled "Quebec") or cities ("CA|QC|Sherbrooke"). Small places are kept here
     * and only grouped as "Other" when shown or exported.
     */
    private function places(Builder $query, string $level, ?string $dimension = null): Collection
    {
        $columns = match ($level) {
            'country' => ['country_code'],
            'region' => ['country_code', 'region_code', 'region_name'],
            'city' => ['country_code', 'region_code', 'city_name'],
        };

        $table = $query->getModel()->getTable();

        return $query
            ->join('analytics_locations', 'analytics_locations.id', '=', "{$table}.location_id")
            ->select(array_map(fn ($column) => "analytics_locations.{$column}", $columns))
            ->addSelect(DB::raw('COUNT(*) AS total'))
            ->groupBy(array_map(fn ($column) => "analytics_locations.{$column}", $columns))
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => $dimension ?? $level,
                'item' => mb_substr(match ($level) {
                    'country' => $row->country_code,
                    'region' => "{$row->country_code}|{$row->region_code}",
                    'city' => "{$row->country_code}|{$row->region_code}|{$row->city_name}",
                }, 0, 191),
                'label' => match ($level) {
                    'region' => $row->region_name ?: null,
                    'city' => $row->city_name ?: null,
                    default => null,
                },
                'total' => (int) $row->total,
            ])
            ->unique('item'); // Two regions with the same code but other names: the first one stands
    }

    /**
     * Documents by attachment id ("name:..." once deleted), labelled with the file name and, after a "|", the study.
     */
    private function documents(Builder $query): Collection
    {
        return $query
            ->select('study_attachment_id', 'document_name', 'study_label', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('study_attachment_id', 'document_name', 'study_label')
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => 'document',
                'item' => mb_substr($row->study_attachment_id ? (string) $row->study_attachment_id : 'name:' . $row->document_name, 0, 191),
                'label' => mb_substr($row->document_name . '|' . $row->study_label, 0, 191),
                'total' => (int) $row->total,
                'visitors' => (int) $row->visitors,
            ])
            ->groupBy('item') // A file renamed or moved within the month: one line, its first name
            ->map(fn ($group) => [...$group->first(), 'total' => $group->sum('total'), 'visitors' => $group->sum('visitors')])
            ->values();
    }

    private function studies(Builder $query): Collection
    {
        return $query
            ->select('bible_study_id', 'study_label', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('bible_study_id', 'study_label')
            ->toBase()->get()
            ->map(fn ($row) => [
                'dimension' => 'study',
                'item' => mb_substr($row->bible_study_id ? (string) $row->bible_study_id : 'label:' . $row->study_label, 0, 191),
                'label' => $row->study_label,
                'total' => (int) $row->total,
                'visitors' => (int) $row->visitors,
            ])
            ->groupBy('item')
            ->map(fn ($group) => [...$group->first(), 'total' => $group->sum('total'), 'visitors' => $group->sum('visitors')])
            ->values();
    }
}
