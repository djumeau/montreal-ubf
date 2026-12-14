<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsMonth;
use App\Models\AnalyticsMonthlyStat;
use App\Models\AnalyticsPageView;
use App\Models\BibleStudy;
use App\Models\Event;
use App\Models\StudyAttachment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Analytics dashboard's figures for the current filters, from the raw rows (the current month, and the previous
 * one when it is kept as a backup). Each method runs only when its section is shown.
 *
 * "Visitors" are visitor-days: each day's unique visitors added up, since the visitor key changes every day.
 */
class AnalyticsReport
{
    private array $memo = [];

    public function __construct(public readonly AnalyticsFilters $filters)
    {
    }

    /**
     * Page views of the range, narrowed by page and country.
     */
    public function pageViews(): Builder
    {
        return AnalyticsPageView::query()
            ->whereBetween('occurred_on', [$this->filters->from->toDateString(), $this->filters->to->toDateString()])
            ->when($this->filters->page, fn ($query, $page) => $query->where('page_key', $page))
            ->when($this->filters->country, fn ($query, $country) => $this->inCountry($query, $country));
    }

    /**
     * Document downloads of the range, narrowed by study, document and country.
     */
    public function downloads(): Builder
    {
        return AnalyticsDocumentEvent::query()
            ->where('event_type', AnalyticsDocumentEvent::DOWNLOAD)
            ->whereBetween('occurred_on', [$this->filters->from->toDateString(), $this->filters->to->toDateString()])
            ->when($this->filters->study, fn ($query, $study) => $query->where('bible_study_id', $study))
            ->when($this->filters->document, fn ($query, $document) => $query->where('study_attachment_id', $document))
            ->when($this->filters->country, fn ($query, $country) => $this->inCountry($query, $country));
    }

    private function inCountry(Builder $query, string $country): void
    {
        $query->whereIn('location_id', AnalyticsLocation::where('country_code', $country)->select('id'));
    }

    /**
     * Overview figures: ['page_views', 'visitor_days', 'average_daily_visitors', 'downloads', 'countries'].
     * Added up from daily(), so finished months count too. Visitor keys change daily, so each day's unique
     * visitors added up are the visitor-days.
     */
    public function totals(): array
    {
        return $this->memo[__FUNCTION__] ??= (function () {
            $daily = $this->daily();
            $visitorDays = array_sum($daily['visitors']);

            return [
                'page_views' => array_sum($daily['page_views']),
                'visitor_days' => $visitorDays,
                'average_daily_visitors' => round($visitorDays / $this->filters->dayCount(), 1),
                'downloads' => array_sum($daily['downloads']),
                'countries' => $this->countryCodes()->count(),
            ];
        })();
    }

    /**
     * Countries that visits or downloads came from: the details' places, plus the finished months' "country_day" and
     * "download_country_day" lines. Months closed before those lines were kept give their whole month's countries.
     * Summaries don't say which page or document a country's visits were for, so with those filters only the details count.
     */
    private function countryCodes(): Collection
    {
        $codes = AnalyticsLocation::query()
            ->whereIn('id', $this->pageViews()->whereNotNull('location_id')->select('location_id'))
            ->orWhereIn('id', $this->downloads()->whereNotNull('location_id')->select('location_id'))
            ->distinct()
            ->pluck('country_code');

        $daily = $this->daily();
        $summarizedDays = array_slice($daily['days'], 0, $daily['summarized']); // The range's first days, before the details

        if (!$summarizedDays || $this->filters->page || $this->filters->study || $this->filters->document) {
            return $codes->unique()->values();
        }

        [$first, $last] = [$summarizedDays[0], end($summarizedDays)];

        $months = AnalyticsMonth::query()
            ->whereBetween('month', [substr($first, 0, 7) . '-01', $last])
            ->with(['stats' => fn ($query) => $query->whereIn('dimension', ['country_day', 'download_country_day', 'country', 'download_country'])])
            ->get();

        foreach ($months as $month) {
            $days = $month->stats->filter(fn ($stat) => str_ends_with($stat->dimension, '_day'));

            $codes = $codes->merge($days->isNotEmpty()
                ? $days->filter(fn ($stat) => substr($stat->item, -10) >= $first && substr($stat->item, -10) <= $last) // "CA|2026-11-03"
                    ->map(fn ($stat) => explode('|', $stat->item)[0])
                : $month->stats->pluck('item')); // Closed before the day lines were kept: the whole month's countries
        }

        return $codes
            ->when($this->filters->country, fn ($codes, $country) => $codes->intersect([$country]))
            ->unique()
            ->values();
    }

    /**
     * Day by day, every day of the range (0 on days without any):
     * ['days' => [...], 'page_views' => [...], 'visitors' => [...], 'downloads' => [...], 'summarized' => 12].
     *
     * Days before the details kept (finished months) come from their monthly summaries: the whole site's, one page's
     * or one country's day lines. "summarized": how many days of the range are before the details kept;
     * "unfiltered": true when a filter can't be applied to them, so they stay at 0 (for the note under the charts).
     */
    public function daily(): array
    {
        return $this->memo[__FUNCTION__] ??= (function () {
            $views = $this->pageViews()
                ->select('occurred_on', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
                ->groupBy('occurred_on')
                ->toBase()->get()
                ->keyBy(fn ($row) => substr((string) $row->occurred_on, 0, 10));

            $downloads = $this->downloads()
                ->select('occurred_on', DB::raw('COUNT(*) AS total'))
                ->groupBy('occurred_on')
                ->toBase()->get()
                ->keyBy(fn ($row) => substr((string) $row->occurred_on, 0, 10));

            $days = $this->filters->days();

            // Days without details: all of them before the first day kept, or every day when nothing is kept yet
            $firstDetailed = $this->earliestDay();
            $summarizedDays = array_values(array_filter($days, fn ($day) => $firstDetailed === null || $day < $firstDetailed));

            $unfiltered = false; // A filter the summaries can't apply (finished months then stay at 0)

            if ($summarizedDays) {
                $viewSummary = $this->summarizedDays('page_views', $summarizedDays[0], end($summarizedDays));
                $downloadSummary = $this->summarizedDays('downloads', $summarizedDays[0], end($summarizedDays));

                $views = $views->union($viewSummary ?? []); // union(): adds the summarized days next to the detailed ones
                $downloads = $downloads->union($downloadSummary ?? []);
                $unfiltered = $viewSummary === null || $downloadSummary === null;
            }

            return [
                'days' => $days,
                'page_views' => array_map(fn ($day) => (int) ($views[$day]->total ?? 0), $days),
                'visitors' => array_map(fn ($day) => (int) ($views[$day]->visitors ?? 0), $days),
                'downloads' => array_map(fn ($day) => (int) ($downloads[$day]->total ?? 0), $days),
                'summarized' => count($summarizedDays),
                'unfiltered' => $unfiltered,
            ];
        })();
    }

    /**
     * The days added up per week (Sunday to Saturday) or per month, as the filters ask ("by"), for the charts:
     * ['periods' => ['2026-11-29', ...], 'labels' => ['Week of Nov 29', ...], 'page_views' => [...], 'visitors' => [...],
     * 'downloads' => [...], 'summarized' => 12, 'unfiltered' => false]. Visitors are visitor-days, so they add up too.
     * The first and last periods can be partial: a week or month is cut at the range's ends.
     */
    public function series(): array
    {
        return $this->memo[__FUNCTION__] ??= (function () {
            $daily = $this->daily();
            $byMonth = $this->filters->by === 'month';
            $totals = ['page_views' => [], 'visitors' => [], 'downloads' => []];

            foreach ($daily['days'] as $index => $day) {
                $date = CarbonImmutable::parse($day);
                $start = ($byMonth ? $date->startOfMonth() : $date->startOfWeek(CarbonInterface::SUNDAY))->toDateString();

                foreach (array_keys($totals) as $series) {
                    $totals[$series][$start] = ($totals[$series][$start] ?? 0) + $daily[$series][$index];
                }
            }

            $periods = array_keys($totals['page_views']);
            $locale = app()->getLocale();

            return [
                'periods' => $periods,
                'labels' => array_map(fn ($start) => $byMonth
                    ? CarbonImmutable::parse($start)->locale($locale)->isoFormat('MMM YYYY') // "Nov 2026", "nov. 2026"
                    : __('dashboard/analytics/index.week_of', [ // "Week of Nov 29", "Semaine du 29 nov."
                        'date' => CarbonImmutable::parse($start)->locale($locale)->isoFormat(__('dashboard/analytics/index.week_date_format')),
                    ]),
                    $periods),
                'page_views' => array_values($totals['page_views']),
                'visitors' => array_values($totals['visitors']),
                'downloads' => array_values($totals['downloads']),
                'summarized' => $daily['summarized'],
                'unfiltered' => $daily['unfiltered'],
            ];
        })();
    }

    /**
     * Finished months' days from their summaries, keyed by day ("2026-11-03" => row with total and visitors): the whole
     * site's, one page's ("page_day") or one country's ("country_day"). Null when the filters ask for more than the
     * summaries keep: a page and a country together, or a study or document.
     */
    private function summarizedDays(string $source, string $first, string $last): ?Collection
    {
        $filters = $this->filters;

        [$dimension, $key] = match (true) {
            $source === 'page_views' && !$filters->page && !$filters->country => ['day', null],
            $source === 'page_views' && !$filters->country => ['page_day', $filters->page],
            $source === 'page_views' && !$filters->page => ['country_day', $filters->country],
            $source === 'downloads' && !$filters->study && !$filters->document && !$filters->country => ['download_day', null],
            $source === 'downloads' && !$filters->study && !$filters->document => ['download_country_day', $filters->country],
            default => [null, null],
        };

        if ($dimension === null) {
            return null;
        }

        $prefix = $key === null ? '' : "{$key}|"; // "about|2026-11-03": same prefix, so the text still sorts like dates

        return AnalyticsMonthlyStat::query()
            ->where('dimension', $dimension)
            ->whereBetween('item', [$prefix . $first, $prefix . $last])
            ->get(['item', 'total', 'visitors'])
            ->keyBy(fn ($row) => substr($row->item, -10));
    }

    /**
     * Most viewed pages; details pages count per study or event: [['label', 'page_key', 'total', 'visitors'], ...].
     */
    public function topPages(int $limit = 10): Collection
    {
        $rows = $this->pageViews()
            ->select('page_key', 'subject_id', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('page_key', 'subject_id')
            ->orderByDesc('total')
            ->limit($limit)
            ->toBase()->get();

        $studies = BibleStudy::with('book')->findMany($rows->where('page_key', 'bible-study')->pluck('subject_id')->filter())->keyBy('id');
        $events = Event::findMany($rows->where('page_key', 'event')->pluck('subject_id')->filter())->keyBy('id');

        return $rows->map(function ($row) use ($studies, $events) {
            $label = __('dashboard/analytics/index.page_names.' . $row->page_key);

            $subject = match ($row->page_key) {
                'bible-study' => ($study = $studies[$row->subject_id] ?? null) ? trim($study->display_passage . ' – ' . $study->current_title, ' –') : null,
                'event' => $events[$row->subject_id]?->current_title ?? null,
                default => null,
            };

            if ($row->subject_id) {
                $label .= ': ' . ($subject ?? '#' . $row->subject_id);
            }

            return ['label' => $label, 'page_key' => $row->page_key, 'total' => (int) $row->total, 'visitors' => (int) $row->visitors];
        });
    }

    /**
     * Other sites visitors came from, most first, and the visits without one (typed, bookmarked, or within the site).
     */
    public function referrers(int $limit = 10): array
    {
        return [
            'sites' => $this->countBy($this->pageViews()->whereNotNull('referrer_domain'), 'referrer_domain', $limit)
                ->map(fn ($row) => ['label' => $row['item'], 'total' => $row['total']]),
            'direct' => $this->pageViews()->whereNull('referrer_domain')->count(),
        ];
    }

    /**
     * Page views by language shown.
     */
    public function languages(): Collection
    {
        return $this->countBy($this->pageViews(), 'locale')
            ->map(fn ($row) => ['label' => __('dashboard/analytics/index.languages.' . $row['item']), 'total' => $row['total']]);
    }

    /**
     * Page views (or downloads) by browser, operating system or device type.
     */
    public function technology(string $column, string $source = 'page_views'): Collection
    {
        abort_unless(in_array($column, ['browser', 'os', 'device_type'], true), 500);

        $query = $source === 'downloads' ? $this->downloads() : $this->pageViews();

        return $this->countBy($query, $column)->map(fn ($row) => [
            'label' => $column === 'device_type' ? __('dashboard/analytics/index.devices.' . $row['item']) : $row['item'],
            'total' => $row['total'],
        ]);
    }

    /**
     * Page views (or downloads) by country, region or city, most first. Regions and cities with fewer than
     * config('analytics.min_location_count') are added up as "Other"; visits without a known place are counted apart.
     *
     * @return array{rows: Collection, unknown: int}
     */
    public function locations(string $level, string $source = 'page_views'): array
    {
        $columns = match ($level) {
            'country' => ['country_code'],
            'region' => ['country_code', 'region_code', 'region_name'],
            'city' => ['country_code', 'region_code', 'city_name'],
        };

        $query = $source === 'downloads' ? $this->downloads() : $this->pageViews();
        $table = $query->getModel()->getTable();

        $rows = (clone $query)
            ->join('analytics_locations', 'analytics_locations.id', '=', "{$table}.location_id")
            ->select(array_map(fn ($column) => "analytics_locations.{$column}", $columns))
            ->addSelect(DB::raw('COUNT(*) AS total'))
            ->groupBy(array_map(fn ($column) => "analytics_locations.{$column}", $columns))
            ->orderByDesc('total')
            ->toBase()->get();

        $minimum = $level === 'country' ? 1 : config('analytics.min_location_count');
        [$shown, $small] = $rows->partition(fn ($row) => $row->total >= $minimum);

        $shown = $shown->map(function ($row) use ($level) {
            $country = AnalyticsLocation::countryName($row->country_code);

            $label = match ($level) {
                'country' => $country,
                'region' => trim(($row->region_name ?: __('dashboard/analytics/index.unknown_region')) . ', ' . $country),
                'city' => trim(($row->city_name ?: __('dashboard/analytics/index.unknown_city')) . ($row->region_code ? ", {$row->region_code}" : '') . ', ' . $country),
            };

            return ['label' => $label, 'code' => $row->country_code, 'total' => (int) $row->total];
        })->values();

        if ($small->isNotEmpty()) {
            $shown->push(['label' => trans_choice('dashboard/analytics/index.other_places', $small->count(), ['count' => $small->count()]), 'code' => null, 'total' => (int) $small->sum('total'), 'other' => true]);
        }

        return ['rows' => $shown, 'unknown' => (clone $query)->whereNull('location_id')->count()];
    }

    /**
     * Most downloaded documents, with their study: [['label', 'study', 'format', 'locale', 'type', 'total', 'visitors', 'attachment_id'], ...].
     */
    public function topDocuments(int $limit = 15): Collection
    {
        $rows = $this->downloads()
            ->select('study_attachment_id', 'bible_study_id', 'document_name', 'document_format', 'document_locale', 'document_type', 'study_label',
                DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('study_attachment_id', 'bible_study_id', 'document_name', 'document_format', 'document_locale', 'document_type', 'study_label')
            ->orderByDesc('total')
            ->limit($limit)
            ->toBase()->get();

        $studies = BibleStudy::with('book')->findMany($rows->pluck('bible_study_id')->filter())->keyBy('id');

        return $rows->map(fn ($row) => [
            'label' => $row->document_name,
            'study' => $this->studyName($studies[$row->bible_study_id] ?? null, $row->study_label),
            'format' => strtoupper($row->document_format),
            'locale' => __('dashboard/analytics/index.languages.' . $row->document_locale),
            'type' => __('dashboard/manage-studies/index.attachment_' . $row->document_type),
            'total' => (int) $row->total,
            'visitors' => (int) $row->visitors,
            'attachment_id' => $row->study_attachment_id,
            'deleted' => $row->study_attachment_id === null,
        ]);
    }

    /**
     * Most downloaded Bible studies (all their files together).
     */
    public function topStudies(int $limit = 10): Collection
    {
        $rows = $this->downloads()
            ->select('bible_study_id', 'study_label', DB::raw('COUNT(*) AS total'), DB::raw('COUNT(DISTINCT visitor_key) AS visitors'))
            ->groupBy('bible_study_id', 'study_label')
            ->orderByDesc('total')
            ->limit($limit)
            ->toBase()->get();

        $studies = BibleStudy::with('book')->findMany($rows->pluck('bible_study_id')->filter())->keyBy('id');

        return $rows->map(fn ($row) => [
            'label' => $this->studyName($studies[$row->bible_study_id] ?? null, $row->study_label),
            'study_id' => $row->bible_study_id,
            'total' => (int) $row->total,
            'visitors' => (int) $row->visitors,
        ]);
    }

    /**
     * Downloads by format (PDF / DOCX), type (question sheet, lecture...), language, and visitor (not signed in, or by role).
     */
    public function downloadBreakdown(string $by): Collection
    {
        return match ($by) {
            'format' => $this->countBy($this->downloads(), 'document_format')->map(fn ($row) => ['label' => strtoupper($row['item']), 'total' => $row['total']]),
            'type' => $this->countBy($this->downloads(), 'document_type')->map(fn ($row) => ['label' => __('dashboard/manage-studies/index.attachment_' . $row['item']), 'total' => $row['total']]),
            'locale' => $this->countBy($this->downloads(), 'document_locale')->map(fn ($row) => ['label' => __('dashboard/analytics/index.languages.' . $row['item']), 'total' => $row['total']]),
            'audience' => $this->countBy($this->downloads(), 'viewer_role')->map(fn ($row) => [
                'label' => $row['item'] === null ? __('dashboard/analytics/index.not_signed_in') : __('enums/role.' . $row['item']),
                'total' => $row['total'],
            ]),
        };
    }

    /**
     * Choices for the filter selects: pages, countries seen, and studies / documents downloaded in the range.
     */
    public function filterOptions(): array
    {
        $range = [$this->filters->from->toDateString(), $this->filters->to->toDateString()];

        $countryCodes = AnalyticsLocation::query()
            ->whereIn('id', AnalyticsPageView::whereBetween('occurred_on', $range)->whereNotNull('location_id')->select('location_id'))
            ->orWhereIn('id', AnalyticsDocumentEvent::whereBetween('occurred_on', $range)->whereNotNull('location_id')->select('location_id'))
            ->distinct()->pluck('country_code');

        $studyRows = AnalyticsDocumentEvent::whereBetween('occurred_on', $range)->whereNotNull('bible_study_id')
            ->select('bible_study_id', 'study_label')->distinct()->toBase()->get();
        $studies = BibleStudy::with('book')->findMany($studyRows->pluck('bible_study_id'))->keyBy('id');

        $documents = AnalyticsDocumentEvent::whereBetween('occurred_on', $range)->whereNotNull('study_attachment_id')
            ->when($this->filters->study, fn ($query, $study) => $query->where('bible_study_id', $study))
            ->select('study_attachment_id', 'document_name')->distinct()->orderBy('document_name')->toBase()->get();

        return [
            'pages' => collect(array_keys(config('analytics.pages')))
                ->mapWithKeys(fn ($key) => [$key => __('dashboard/analytics/index.page_names.' . $key)])->sort($this->alphabetical())->all(),
            'countries' => $countryCodes->mapWithKeys(fn ($code) => [$code => AnalyticsLocation::countryName($code)])->sort($this->alphabetical())->all(),
            'studies' => $studyRows->mapWithKeys(fn ($row) => [$row->bible_study_id => $this->studyName($studies[$row->bible_study_id] ?? null, $row->study_label)])->sort($this->alphabetical())->all(),
            'documents' => $documents->pluck('document_name', 'study_attachment_id')->all(),
        ];
    }

    /**
     * The first day with details kept (finished months are summarized, then their details deleted), or null when there are none.
     */
    public function earliestDay(): ?string
    {
        $days = array_filter([AnalyticsPageView::min('occurred_on'), AnalyticsDocumentEvent::min('occurred_on')]);

        return $days ? substr((string) min($days), 0, 10) : null;
    }

    /**
     * "Jn 1:1–18 – The Word" in the page's language while the study exists; the label kept with the download once it's deleted.
     */
    private function studyName(?BibleStudy $study, ?string $label): string
    {
        if ($study) {
            return trim($study->display_passage . ' – ' . $study->current_title, ' –');
        }

        return ($label ?: '?') . ' ' . __('dashboard/analytics/index.deleted');
    }

    /**
     * Comparison in the page's alphabetical order, accents included ("À propos" with the A's in French).
     */
    private function alphabetical(): callable
    {
        $collator = class_exists(\Collator::class) ? new \Collator(app()->getLocale()) : null;

        return fn (string $a, string $b) => $collator ? $collator->compare($a, $b) : strnatcasecmp($a, $b);
    }

    /**
     * COUNT(*) per value of a column, most first: [['item' => 'Firefox', 'total' => 12], ...].
     */
    private function countBy(Builder $query, string $column, ?int $limit = null): Collection
    {
        return $query
            ->select($column . ' AS item', DB::raw('COUNT(*) AS total'))
            ->groupBy($column)
            ->orderByDesc('total')
            ->when($limit, fn ($query, $limit) => $query->limit($limit))
            ->toBase()->get()
            ->map(fn ($row) => ['item' => $row->item, 'total' => (int) $row->total]);
    }
}
