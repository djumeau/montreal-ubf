<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsDocumentEvent;
use App\Models\AnalyticsLocation;
use App\Models\AnalyticsPageView;
use App\Models\BibleStudy;
use App\Models\Event;
use App\Models\StudyAttachment;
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
     */
    public function totals(): array
    {
        return $this->memo[__FUNCTION__] ??= (function () {
            $pageViews = $this->pageViews()->count();
            $visitorDays = $this->pageViews()->distinct()->count('visitor_key'); // Keys change daily: distinct keys = visitor-days

            $countries = AnalyticsLocation::query()
                ->whereIn('id', $this->pageViews()->whereNotNull('location_id')->select('location_id'))
                ->orWhereIn('id', $this->downloads()->whereNotNull('location_id')->select('location_id'))
                ->distinct()
                ->count('country_code');

            return [
                'page_views' => $pageViews,
                'visitor_days' => $visitorDays,
                'average_daily_visitors' => round($visitorDays / $this->filters->dayCount(), 1),
                'downloads' => $this->downloads()->count(),
                'countries' => $countries,
            ];
        })();
    }

    /**
     * Day by day, every day of the range (0 on days without any): ['days' => [...], 'page_views' => [...], 'visitors' => [...], 'downloads' => [...]].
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

            return [
                'days' => $days,
                'page_views' => array_map(fn ($day) => (int) ($views[$day]->total ?? 0), $days),
                'visitors' => array_map(fn ($day) => (int) ($views[$day]->visitors ?? 0), $days),
                'downloads' => array_map(fn ($day) => (int) ($downloads[$day]->total ?? 0), $days),
            ];
        })();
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
            $shown->push(['label' => __('dashboard/analytics/index.other_places', ['count' => $small->count()]), 'code' => null, 'total' => (int) $small->sum('total'), 'other' => true]);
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
