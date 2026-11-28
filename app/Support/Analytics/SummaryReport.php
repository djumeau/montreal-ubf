<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsLocation;
use App\Models\AnalyticsMonth;
use App\Models\AnalyticsMonthlyStat;
use App\Models\BibleStudy;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures of closed months (Monthly Summary: one month; Yearly Summary: the closed months of a year added up),
 * from analytics_months and analytics_monthly_stats. Labels are shown in the page's language; studies and events
 * that still exist show their current title, deleted ones the label kept when the month was closed.
 */
class SummaryReport
{
    /** @param Collection<int, AnalyticsMonth> $months */
    public function __construct(public readonly Collection $months)
    {
    }

    public static function forMonth(?string $month): self
    {
        return new self(AnalyticsMonth::where('month', $month . '-01')->get());
    }

    public static function forYear(int $year): self
    {
        return new self(AnalyticsMonth::whereBetween('month', ["{$year}-01-01", "{$year}-12-31"])->orderBy('month')->get());
    }

    public function isEmpty(): bool
    {
        return $this->months->isEmpty();
    }

    /**
     * ['page_views', 'visitor_days', 'average_daily_visitors', 'downloads', 'countries'] of the months together.
     * Countries are counted again across the months (a country seen in two months counts once).
     */
    public function totals(): array
    {
        $days = $this->months->sum(fn ($month) => $month->month->daysInMonth);

        $countries = $this->months->count() > 1
            ? $this->stats()->whereIn('dimension', ['country', 'download_country'])->distinct()->count('item')
            : (int) $this->months->sum('countries');

        return [
            'page_views' => (int) $this->months->sum('page_views'),
            'visitor_days' => (int) $this->months->sum('visitor_days'),
            'average_daily_visitors' => $days ? round($this->months->sum('visitor_days') / $days, 1) : 0,
            'downloads' => (int) $this->months->sum('document_downloads'),
            'countries' => $countries,
        ];
    }

    /**
     * One month, day by day: ['days', 'page_views', 'visitors', 'downloads'], 0 on days without any.
     */
    public function daily(): array
    {
        $month = $this->months->first()->month;
        $days = array_map(fn ($day) => $month->addDays($day)->toDateString(), range(0, $month->daysInMonth - 1));

        $views = $this->stats()->where('dimension', 'day')->get()->keyBy('item');
        $downloads = $this->stats()->where('dimension', 'download_day')->get()->keyBy('item');

        return [
            'days' => $days,
            'page_views' => array_map(fn ($day) => (int) ($views[$day]->total ?? 0), $days),
            'visitors' => array_map(fn ($day) => (int) ($views[$day]->visitors ?? 0), $days),
            'downloads' => array_map(fn ($day) => (int) ($downloads[$day]->total ?? 0), $days),
        ];
    }

    /**
     * A year, month by month (January to December): ['labels', 'months', 'page_views', 'visitor_days', 'downloads'].
     */
    public function monthly(int $year): array
    {
        $byMonth = $this->months->keyBy(fn ($month) => $month->month->month);
        $numbers = range(1, 12);

        return [
            'labels' => array_map(fn ($number) => CarbonImmutable::create($year, $number)->isoFormat('MMM YYYY'), $numbers),
            'months' => array_map(fn ($number) => CarbonImmutable::create($year, $number)->isoFormat('MMMM YYYY'), $numbers),
            'page_views' => array_map(fn ($number) => (int) ($byMonth[$number]->page_views ?? 0), $numbers),
            'visitor_days' => array_map(fn ($number) => (int) ($byMonth[$number]->visitor_days ?? 0), $numbers),
            'downloads' => array_map(fn ($number) => (int) ($byMonth[$number]->document_downloads ?? 0), $numbers),
        ];
    }

    /**
     * A breakdown of the months together, most first, labelled: [['label', 'total', 'visitors', 'note'?, 'other'?], ...].
     * Regions and cities below config('analytics.min_location_count') are added up as "Other".
     */
    public function rows(string $dimension, ?int $limit = null): Collection
    {
        $rows = $this->stats()
            ->where('dimension', $dimension)
            ->select('item', DB::raw('MAX(label) AS label'), DB::raw('SUM(total) AS total'), DB::raw('SUM(visitors) AS visitors'))
            ->groupBy('item')
            ->orderByDesc('total')
            ->toBase()->get()
            ->map(fn ($row) => ['item' => $row->item, 'label' => $row->label, 'total' => (int) $row->total, 'visitors' => (int) $row->visitors]);

        $small = collect();
        if (in_array($dimension, ['region', 'city'], true)) {
            [$rows, $small] = $rows->partition(fn ($row) => $row['total'] >= config('analytics.min_location_count'));
        }

        $rows = $rows->values();
        if ($limit) {
            $rows = $rows->take($limit);
        }

        $rows = $this->label($dimension, $rows);

        if ($small->isNotEmpty()) {
            $rows->push([
                'label' => trans_choice('dashboard/analytics/index.other_places', $small->count(), ['count' => $small->count()]),
                'total' => (int) $small->sum('total'),
                'visitors' => 0,
                'other' => true,
            ]);
        }

        return $rows;
    }

    private function stats()
    {
        return AnalyticsMonthlyStat::whereIn('analytics_month_id', $this->months->pluck('id'));
    }

    /**
     * Labels in the page's language for one dimension's rows.
     */
    private function label(string $dimension, Collection $rows): Collection
    {
        $text = fn (string $key, array $replace = []) => __('dashboard/analytics/index.' . $key, $replace);

        // Studies and events that still exist show their current title
        $ids = fn (string $prefix) => $rows->pluck('item')
            ->map(fn ($item) => str_starts_with($item, $prefix) ? (int) substr($item, strlen($prefix)) : null)->filter();

        $studies = match ($dimension) {
            'page' => BibleStudy::with('book')->findMany($ids('bible-study:'))->keyBy('id'),
            'study' => BibleStudy::with('book')->findMany($rows->pluck('item')->filter(fn ($item) => ctype_digit($item)))->keyBy('id'),
            default => collect(),
        };
        $events = $dimension === 'page' ? Event::findMany($ids('event:'))->keyBy('id') : collect();

        $studyName = fn (?BibleStudy $study, ?string $kept) => $study
            ? trim($study->display_passage . ' – ' . $study->current_title, ' –')
            : trim(($kept ?: '?') . ' ' . $text('deleted'));

        return $rows->map(function ($row) use ($dimension, $text, $studies, $events, $studyName) {
            [$item, $kept] = [$row['item'], $row['label']];

            $row['label'] = match ($dimension) {
                'page' => (function () use ($item, $kept, $text, $studies, $events, $studyName) {
                    [$key, $subject] = array_pad(explode(':', $item, 2), 2, null);
                    $name = $text('page_names.' . $key);

                    return match (true) {
                        $subject === null => $name,
                        $key === 'bible-study' => $name . ': ' . $studyName($studies[(int) $subject] ?? null, $kept),
                        $key === 'event' => $name . ': ' . ($events[(int) $subject]?->current_title ?? trim(($kept ?: '#' . $subject) . ' ' . $text('deleted'))),
                        default => $name,
                    };
                })(),
                'study' => $studyName(ctype_digit($item) ? $studies[(int) $item] ?? null : null, $kept),
                'document' => explode('|', (string) $kept, 2)[0],
                'country', 'download_country' => AnalyticsLocation::countryName($item),
                'region' => (function () use ($item, $kept, $text) {
                    [$country] = explode('|', $item);

                    return ($kept ?: $text('unknown_region')) . ', ' . AnalyticsLocation::countryName($country);
                })(),
                'city' => (function () use ($item, $kept, $text) {
                    [$country, $region] = array_pad(explode('|', $item), 3, '');

                    return ($kept ?: $text('unknown_city')) . ($region !== '' ? ", {$region}" : '') . ', ' . AnalyticsLocation::countryName($country);
                })(),
                'locale', 'download_locale' => $text('languages.' . $item),
                'device' => $text('devices.' . $item),
                'download_format' => strtoupper($item),
                'download_type' => __('dashboard/manage-studies/index.attachment_' . $item),
                'download_audience' => $item === 'anonymous' ? $text('not_signed_in') : __('enums/role.' . $item),
                default => $item, // referrer, browser, os
            };

            if ($dimension === 'document') {
                $row['note'] = explode('|', (string) $kept, 2)[1] ?? null; // The study's passage
            }

            return $row;
        });
    }
}
